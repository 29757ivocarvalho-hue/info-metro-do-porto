(() => {
  const root = document.documentElement;
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const pointer = matchMedia('(hover: hover) and (pointer: fine)');
  const lightweight = navigator.hardwareConcurrency > 0 && navigator.hardwareConcurrency <= 4;
  const motionControl = document.querySelector('[data-motion-toggle]');
  let motionOff = false;
  try { motionOff = localStorage.getItem('metro-motion') === 'off'; } catch {}
  const showMotion = () => !motionOff && !reduced.matches && !lightweight;
  const syncMotion = () => {
    root.dataset.motion = showMotion() ? 'on' : 'off';
    if (motionControl) motionControl.setAttribute('aria-pressed', String(!showMotion()));
    document.dispatchEvent(new Event('metro-motion'));
  };
  syncMotion();
  reduced.addEventListener('change', syncMotion);
  if (motionControl) {
    motionControl.hidden = false;
    motionControl.addEventListener('click', () => {
      motionOff = !motionOff;
      try { localStorage.setItem('metro-motion', motionOff ? 'off' : 'on'); } catch {}
      syncMotion();
    });
  }
  document.addEventListener('visibilitychange', () => root.toggleAttribute('data-paused', document.hidden));

  const header = document.querySelector('[data-portal-header]');
  const menu = header?.querySelector('[data-menu-toggle]');
  if (menu) {
    menu.hidden = false;
    header.setAttribute('data-menu-ready', '');
    const setMenu = (open, returnFocus = false) => {
      header.toggleAttribute('data-menu-open', open);
      menu.setAttribute('aria-expanded', String(open));
      menu.setAttribute('aria-label', open ? 'Fechar menu' : 'Abrir menu');
      if (returnFocus) menu.focus();
    };
    menu.addEventListener('click', () => setMenu(menu.getAttribute('aria-expanded') === 'false'));
    header.addEventListener('click', event => {
      if (event.target.closest('a') && menu.getAttribute('aria-expanded') === 'true') setMenu(false);
    });
    document.addEventListener('keydown', event => {
      if (event.key === 'Escape' && menu.getAttribute('aria-expanded') === 'true') setMenu(false, true);
    });
    const navLinks = [...header.querySelectorAll('[data-nav-section]')];
    const updateSection = () => {
      if (!document.body.classList.contains('portal-home')) return;
      const hash = location.hash.slice(1);
      const active = navLinks.find(link => link.dataset.navSection === hash) || navLinks[0];
      for (const link of navLinks) {
        if (link === active) link.setAttribute('aria-current', hash ? 'location' : 'page');
        else link.removeAttribute('aria-current');
      }
    };
    updateSection();
    addEventListener('hashchange', updateSection);
  }

  if (pointer.matches && showMotion()) {
    for (const tile of document.querySelectorAll('[data-spotlight]')) {
      let frame = 0;
      tile.addEventListener('pointermove', event => {
        if (frame || !showMotion()) return;
        frame = requestAnimationFrame(() => {
          const bounds = tile.getBoundingClientRect();
          tile.style.setProperty('--spot-x', (event.clientX - bounds.left) + 'px');
          tile.style.setProperty('--spot-y', (event.clientY - bounds.top) + 'px');
          frame = 0;
        });
      }, { passive: true });
    }

    const title = document.querySelector('[data-title-motion]');
    if (title) {
      const label = title.textContent;
      const accessible = document.createElement('span');
      accessible.className = 'sr-only';
      accessible.textContent = label;
      const letters = [...label].map(letter => {
        const span = document.createElement('span');
        span.textContent = letter === ' ' ? '\u00a0' : letter;
        span.setAttribute('aria-hidden', 'true');
        return span;
      });
      title.replaceChildren(accessible, ...letters);
      let frame = 0;
      title.addEventListener('pointermove', event => {
        if (frame || !showMotion()) return;
        frame = requestAnimationFrame(() => {
          const bounds = title.getBoundingClientRect();
          letters.forEach((letter, index) => {
            const distance = Math.abs(event.clientX - bounds.left - (index + .5) * bounds.width / letters.length);
            letter.style.setProperty('--letter-shift', -4 * Math.max(0, 1 - distance / 86) + 'px');
          });
          frame = 0;
        });
      }, { passive: true });
      title.addEventListener('pointerleave', () => letters.forEach(letter => letter.style.removeProperty('--letter-shift')));
    }
  }

  const slot = document.querySelector('[data-specular-src]');
  if (slot && pointer.matches && showMotion() && 'IntersectionObserver' in window) {
    const observer = new IntersectionObserver(entries => {
      if (!entries.some(entry => entry.isIntersecting)) return;
      observer.disconnect();
      const enhance = () => {
        if (!showMotion() || slot.contains(document.activeElement)) return;
        const css = document.createElement('link');
        css.rel = 'stylesheet';
        css.href = slot.dataset.specularCss;
        css.onload = () => {
          if (!showMotion() || slot.contains(document.activeElement)) return;
          const script = document.createElement('script');
          script.src = slot.dataset.specularSrc;
          document.head.append(script);
        };
        document.head.append(css);
      };
      if ('requestIdleCallback' in window) requestIdleCallback(enhance, { timeout: 1200 });
      else setTimeout(enhance, 250);
    });
    observer.observe(slot);
  }

  const guide = document.getElementById('portal-guide');
  if (guide) {
    const slides = [...guide.querySelectorAll('[data-guide-slide]')];
    const previous = guide.querySelector('[data-guide-prev]');
    const next = guide.querySelector('[data-guide-next]');
    const progress = guide.querySelector('[data-guide-progress]');
    const stage = guide.querySelector('[data-guide-stage]');
    let position = 0;
    let start = null;
    const show = index => {
      const target = Math.max(0, Math.min(slides.length - 1, index));
      const restoreFocus = slides[position].contains(document.activeElement);
      position = target;
      slides.forEach((slide, step) => { slide.hidden = step !== position; });
      previous.disabled = position === 0;
      next.disabled = position === slides.length - 1;
      progress.textContent = (position + 1) + ' de ' + slides.length;
      if (restoreFocus) slides[position].querySelector('a')?.focus();
    };
    document.addEventListener('click', event => {
      if (event.target.closest('[data-open-guide]') && !guide.open) {
        show(0);
        guide.showModal();
      }
    });
    guide.addEventListener('click', event => {
      if (event.target.closest('[data-guide-close], [data-guide-link]')) guide.close();
    });
    previous.addEventListener('click', () => show(position - 1));
    next.addEventListener('click', () => show(position + 1));
    guide.addEventListener('keydown', event => {
      if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
        event.preventDefault();
        show(position + (event.key === 'ArrowRight' ? 1 : -1));
      }
    });
    stage.addEventListener('touchstart', event => {
      if (event.touches.length === 1) start = event.touches[0];
    }, { passive: true });
    stage.addEventListener('touchcancel', () => { start = null; });
    stage.addEventListener('touchend', event => {
      if (!start || !event.changedTouches.length) return;
      const end = event.changedTouches[0];
      const delta = end.clientX - start.clientX;
      const vertical = Math.abs(end.clientY - start.clientY);
      if (Math.abs(delta) > 48 && Math.abs(delta) > vertical * 1.35) show(position + (delta < 0 ? 1 : -1));
      start = null;
    }, { passive: true });
  }

  document.addEventListener('submit', event => {
    const form = event.target;
    if (event.defaultPrevented || form.method !== 'post' || form.id === 'metro-chat-form') return;
    form.setAttribute('aria-busy', 'true');
    form.setAttribute('data-submit-pending', '');
    event.submitter?.setAttribute('data-submit-button', '');
  });
  addEventListener('pageshow', () => {
    document.querySelectorAll('[data-submit-pending]').forEach(form => {
      form.removeAttribute('aria-busy');
      form.removeAttribute('data-submit-pending');
      form.querySelector('[data-submit-button]')?.removeAttribute('data-submit-button');
    });
  });
})();