const assert = require('node:assert/strict');
const path = require('node:path');
const modules = process.env.METRO_BROWSER_MODULES || '';
const { chromium } = require(path.join(modules, 'playwright-core'));
const axe = require.resolve(path.join(modules, 'axe-core', 'axe.min.js'));
const base = process.env.METRO_BROWSER_URL || 'http://localhost/metro/';
const browserPath = process.env.METRO_BROWSER_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';

async function viewportFits(page) {
  const dimensions = await page.evaluate(() => [document.documentElement.clientWidth, document.documentElement.scrollWidth]);
  assert.equal(dimensions[0], dimensions[1], 'a página cabe na largura disponível');
}

async function run() {
  const browser = await chromium.launch({ executablePath: browserPath, headless: true });
  try {
    const desktop = await browser.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 1 });
    const errors = [];
    desktop.on('pageerror', error => errors.push(error.message));
    await desktop.addInitScript(() => {
      const metrics = window.portalMetrics = { lcp: 0, cls: 0 };
      new PerformanceObserver(list => {
        for (const entry of list.getEntries()) metrics.lcp = entry.startTime;
      }).observe({ type: 'largest-contentful-paint', buffered: true });
      new PerformanceObserver(list => {
        for (const entry of list.getEntries()) if (!entry.hadRecentInput) metrics.cls += entry.value;
      }).observe({ type: 'layout-shift', buffered: true });
    });
    const loaded = await desktop.goto(base, { waitUntil: 'domcontentloaded' });
    assert.equal(loaded.status(), 200);
    await desktop.locator('.portal-hero-visual img').evaluate(image => image.decode());
    assert.equal(await desktop.locator('.feature-grid a').count(), 6);
    assert.equal(await desktop.getByText('Feed oficial de notícias', { exact: false }).count(), 0);
    await viewportFits(desktop);
    await desktop.addScriptTag({ path: axe });
    const accessibility = await desktop.evaluate(() => window.axe.run({ runOnly: { type: 'tag', values: ['wcag2a','wcag2aa','wcag22aa'] } }));
    console.log(JSON.stringify({ accessibility: accessibility.violations.map(v => ({ id: v.id, nodes: v.nodes.map(n => n.target).slice(0,12) })),
      metrics: await desktop.evaluate(() => window.portalMetrics) }));
    await desktop.screenshot({ path: 'previews/home-desktop.png', animations: 'disabled' });
    await desktop.locator('[data-specular-slot] canvas').waitFor({ state: 'attached', timeout: 5000 });
    await desktop.getByRole('button', { name: 'Guia do portal' }).click();
    const guide = desktop.getByRole('dialog', { name: 'Guia do portal' });
    assert.ok(await guide.isVisible());
    const next = guide.getByRole('button', { name: 'Passo seguinte' });
    await next.click();
    assert.ok(await guide.getByText('2 de').isVisible());
    await desktop.keyboard.press('ArrowRight');
    assert.ok(await guide.getByText('3 de').isVisible());
    await desktop.screenshot({ path: 'previews/guia.png', animations: 'disabled' });
    await desktop.keyboard.press('Escape');
    assert.ok(await guide.isHidden());
    await desktop.locator('[data-line-filter="D"]').click();
    assert.equal(await desktop.locator('#f').inputValue(), 'D');
    assert.ok(await desktop.locator('#t tr[data-l="D"]').first().isVisible());
    await desktop.getByRole('button', { name: 'Reduzir movimento' }).click();
    assert.equal(await desktop.locator('html').getAttribute('data-motion'), 'off');
    await desktop.reload({ waitUntil: 'domcontentloaded' });
    assert.equal(await desktop.locator('html').getAttribute('data-motion'), 'off');

    for (const width of [768, 390, 320]) {
      const mobile = await browser.newPage({ viewport: { width, height: 920 }, isMobile: true, hasTouch: true,
        reducedMotion: 'reduce', deviceScaleFactor: 1 });
      mobile.on('pageerror', error => errors.push(error.message));
      await mobile.goto(base, { waitUntil: 'domcontentloaded' });
      await mobile.locator('.portal-hero-visual img').evaluate(image => image.decode());
      await viewportFits(mobile);
      assert.equal(await mobile.locator('.hero-train').evaluate(train => getComputedStyle(train).animationName), 'none');
      const menu = mobile.getByRole('button', { name: 'Abrir menu' });
      await menu.click();
      assert.ok(await mobile.getByRole('navigation', { name: 'Navegação principal' }).isVisible());
      await mobile.keyboard.press('Escape');
      assert.equal(await menu.getAttribute('aria-expanded'), 'false');
      if (width === 390) {
        await mobile.screenshot({ path: 'previews/home-mobile.png', animations: 'disabled' });
        await mobile.getByRole('button', { name: 'Guia do portal' }).click();
        const stage = mobile.locator('[data-guide-stage]');
        await stage.evaluate(element => {
          const origin = new Touch({ identifier: 1, target: element, clientX: 245, clientY: 180 });
          const end = new Touch({ identifier: 1, target: element, clientX: 105, clientY: 182 });
          element.dispatchEvent(new TouchEvent('touchstart', { touches: [origin] }));
          element.dispatchEvent(new TouchEvent('touchend', { changedTouches: [end] }));
        });
        assert.ok(await mobile.getByText('2 de').isVisible());
      }
      await mobile.close();
    }

    if (process.env.METRO_BROWSER_USER) {
      await desktop.goto(base + 'login.php', { waitUntil: 'domcontentloaded' });
      await desktop.getByLabel('Email').fill(process.env.METRO_BROWSER_USER);
      await desktop.getByLabel('Palavra-passe').fill(process.env.METRO_BROWSER_PASSWORD);
      await desktop.getByRole('button', { name: 'Entrar', exact: true }).click();
      await desktop.waitForURL('**/dashboard.php');
      await viewportFits(desktop);
      assert.equal(await desktop.locator('.dashboard-metrics div').count(), 4);
      await desktop.screenshot({ path: 'previews/dashboard.png', animations: 'disabled' });
      const chat = desktop.locator('#metro-chat-form');
      await chat.getByRole('textbox').fill('Que veículos existem na frota?');
      const result = desktop.waitForResponse(response => response.url().includes('chat_api.php') && response.request().method() === 'POST');
      await chat.getByRole('button', { name: 'Enviar' }).click();
      const response = await result;
      const answer = await response.json();
      assert.equal(response.status(), 200);
      assert.match(answer.reply, /Eurotram/);
      await desktop.locator('#metro-chat-messages strong').filter({ hasText: 'Eurotram' }).waitFor();
      console.log('Dashboard e chat autenticado: HTTP 200, fonte ' + answer.source + ', Markdown apresentado.');
    }
    assert.deepEqual(errors, [], 'sem exceções de JavaScript durante as verificações');
    console.log('Chrome: responsividade, teclado, toque, filtros e preferência de movimento.');
  } finally {
    await browser.close();
  }
}

run().catch(error => { console.error(error); process.exitCode = 1; });