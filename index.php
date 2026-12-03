<?php
require_once __DIR__ . '/inc.php';
require_once __DIR__ . '/api_metro.php';

$h = rows(q('SELECT linha, percurso, primeiro, ultimo, frequencia FROM horarios ORDER BY linha'));
$initialNews = getRealTimeNews(6, false);
$linesStatus = getLinesStatus();
$fleetData = getFleetData();
$viewer = metro_current_user();
$chatEnabled = metro_env('METRO_CHAT_ENABLED', '1') === '1';
$lineLabels = array_values(array_unique(array_column($h, 'linha')));
$specular = is_file(__DIR__ . '/assets/specular.js') && is_file(__DIR__ . '/assets/specular.css');
head('Rede, horários e frota');
?>

<section class="portal-hero" id="top">
    <div class="hero-rail-art" aria-hidden="true">
        <svg viewBox="0 0 530 420" preserveAspectRatio="xMidYMid slice" fill="none">
            <path d="M-80 122H224L343 241H625M-32 144H215L334 263H610M53 409l110-110h141l94 94h240M53 431l122-110h120l94 94h249"/>
            <circle cx="165" cy="144" r="5"/><circle cx="343" cy="241" r="5"/><circle cx="217" cy="320" r="5"/>
        </svg>
    </div>
    <div class="hero-train-layer" aria-hidden="true"><div class="hero-train"></div></div>
    <div class="portal-hero-content">
        <p class="portal-eyebrow"><span></span> Portal independente da rede</p>
        <h1>Metro <span class="hero-title-accent" data-title-motion>do Porto</span></h1>
        <p class="hero-intro">Percursos, horários de referência e frota. Tudo num só lugar para conhecer a rede e preparar a sua viagem.</p>
        <div class="portal-hero-actions">
            <a class="btn portal-primary" href="#linhas">Explorar linhas <?= metro_icon('arrow-right') ?></a>
            <a class="btn portal-glass" href="#partidas"><?= metro_icon('compass') ?> Planear viagem</a>
        </div>
        <?php if ($lineLabels): ?>
            <div class="hero-network"><span>Linhas com horários no portal</span><div class="hero-network-codes">
                <?php foreach ($lineLabels as $line): ?>
                    <a href="#horarios" data-line-filter="<?= e($line) ?>" aria-label="Horários da linha <?= e($line) ?>"><?= e($line) ?></a>
                <?php endforeach; ?>
            </div></div>
        <?php endif; ?>
    </div>
    <figure class="portal-hero-visual">
        <img src="assets/metro-porto-hero.webp" width="750" height="420" fetchpriority="high" decoding="async" alt="Veículo amarelo e cinzento do Metro do Porto a circular sobre a Ponte Luís I">
        <figcaption><span><strong>Rede do Porto</strong><small>Metro do Porto na Ponte Luís I</small></span></figcaption>
    </figure>
</section>

<section class="portal-explore" id="funcoes" aria-labelledby="portal-explore-title">
    <div class="portal-section-heading">
        <h2 id="portal-explore-title">Explore o portal</h2>
        <div class="portal-section-tools">
            <?php if ($chatEnabled): ?>
                <?php if ($viewer): ?>
                    <button type="button" class="btn btn-secondary" data-open-chat><?= metro_icon('chat') ?> Assistente IA</button>
                <?php else: ?>
                    <a href="login.php" class="btn btn-secondary"><?= metro_icon('chat') ?> Assistente IA</a>
                <?php endif; ?>
            <?php endif; ?>
            <span class="guide-specular-slot" data-specular-slot<?php if ($specular): ?> data-specular-src="assets/specular.js?v=<?= filemtime(__DIR__ . '/assets/specular.js') ?>" data-specular-css="assets/specular.css?v=<?= filemtime(__DIR__ . '/assets/specular.css') ?>"<?php endif; ?>>
                <button class="btn portal-guide-button" type="button" data-open-guide>Guia do portal</button>
            </span>
        </div>
    </div>
    <?php metro_bento(false, $lineLabels); ?>
</section>

<?php metro_guide($chatEnabled); ?>

<section class="home-section" id="partidas">
  <div class="section-heading">
    <div>
      <span class="section-kicker">Planeamento ilustrativo</span>
      <h2>Exemplo de partidas por estação</h2>
      <p class="section-subtitle">Esta demonstração não recebe horários ou partidas em direto. Confirme sempre a informação atual no site oficial do Metro do Porto.</p>
    </div>
    <a class="btn btn-secondary" href="api_metro.php?action=arrivals&station=Trindade" target="_blank" rel="noopener noreferrer">
      API JSON <?= metro_icon('external') ?>
    </a>
  </div>

  <div class="departures-wrapper">
    <div class="departures-header">
      <div class="departures-title-group">
        <h3><?= metro_icon('route') ?> <span id="current-station-title">Estação Trindade</span></h3>
        <p>Exemplo visual de linhas e destinos; não representa a operação atual.</p>
      </div>

      <div class="station-selector-group">
        <label for="station-select">Mudar de Estação:</label>
        <select id="station-select" class="station-select">
          <option value="Trindade" selected>Trindade (Linhas A, B, C, D, E, F)</option>
          <option value="Casa da Música">Casa da Música (Linhas A, B, C, E, F)</option>
          <option value="São Bento">São Bento (Linha D)</option>
          <option value="Campanhã">Campanhã (Linhas A, B, C, F)</option>
          <option value="Hospital São João">Hospital São João (Linha D)</option>
          <option value="Aeroporto">Aeroporto (Linha E)</option>
          <option value="Senhora da Hora">Senhora da Hora (Linhas A, B, C, E, F)</option>
          <option value="Estádio do Dragão">Estádio do Dragão (Linhas A, B, E, F)</option>
          <option value="Bolhão">Bolhão (Linhas A, B, C, E, F)</option>
          <option value="Santo Ovídio">Santo Ovídio (Linha D)</option>
          <option value="Póvoa de Varzim">Póvoa de Varzim (Linha B)</option>
          <option value="Fórum Maia">Fórum Maia (Linha C)</option>
          <option value="Vila d'Este">Vila d'Este (Linha D)</option>
        </select>
      </div>
    </div>

    <div class="departures-table-wrap">
      <table class="departures-table">
        <thead>
          <tr>
            <th>Linha</th>
            <th>Destino</th>
            <th>Cais</th>
            <th>Material Circulante</th>
            <th>Composição</th>
            <th style="text-align: right;">Tempo</th>
          </tr>
        </thead>
        <tbody id="departures-tbody">
          <!-- Inserido dinamicamente via JS e api_metro.php -->
          <tr>
            <td colspan="6" style="text-align: center; padding: 2rem; color: #94b8db;">A carregar partidas em direto da API...</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="departures-footer">
      <span class="api-live-tag">
        <span>Dados demonstrativos · sem ligação a um feed de partidas</span>
      </span>
      <span id="arrivals-updated-time">Atualizado agora</span>
      <button type="button" class="btn btn-secondary" id="refresh-arrivals" style="padding: 0.35rem 0.8rem; font-size: 0.8rem; min-height: 32px;">
        Atualizar Partidas <?= metro_icon('refresh') ?>
      </button>
    </div>
  </div>
</section>

<!-- ==========================================================================
     ESTADO DAS LINHAS EM TEMPO REAL
     ========================================================================== -->
<section class="home-section" id="linhas">
  <div class="section-heading">
    <div>
      <span class="section-kicker">Informação de referência</span>
      <h2>Linhas e percursos</h2>
      <p class="section-subtitle">Percursos e frequências indicativas. Esta página não monitoriza o estado operacional em tempo real.</p>
    </div>
    <a class="btn btn-secondary" href="api_metro.php?action=status" target="_blank" rel="noopener noreferrer">
      Ver Endpoint /status <?= metro_icon('external') ?>
    </a>
  </div>

  <div class="lines-status-grid">
    <?php foreach ($linesStatus as $key => $line): ?>
      <article class="line-status-card line-<?= e($line['letra']) ?>">
        <div class="line-card-header">
          <span class="line-badge l<?= e($line['letra']) ?>"><?= e($line['letra']) ?></span>
          <div class="line-meta">
            <h3><?= e($line['nome']) ?></h3>
            <span><?= e($line['estacoes']) ?> estações · <?= e($line['tempo_medio']) ?></span>
          </div>
          <span class="status-badge-info">Informação de referência</span>
        </div>
        <div class="line-route"><?= e($line['percurso']) ?></div>
        <p class="line-details"><?= e($line['detalhes']) ?></p>
        <div class="line-status-footer">
          <span><b>Frequência indicativa:</b> <?= e($line['frequencia']) ?></span>
          <span style="color: var(--text-dim);">Confirme no site oficial</span>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
</section>

<!-- ==========================================================================
     NOTÍCIAS EM TEMPO REAL BASEADAS NA VIDA REAL
     ========================================================================== -->
<section class="home-section" id="noticias">
  <div class="section-heading">
    <div>
      <span class="section-kicker">Publicações oficiais</span>
      <h2>Últimas notícias do Metro do Porto</h2>
      <p class="section-subtitle">Avisos e novidades publicados pelo Metro do Porto.</p>
    </div>
    <button type="button" class="btn btn-secondary" id="refresh-news">
        Atualizar Agora <?= metro_icon('refresh') ?>
      </button>
  </div>

  <div class="news-filter-bar">
    <div class="news-categories" id="news-category-filters">
      <button type="button" class="filter-chip active" data-category="all">Todas</button>
      <button type="button" class="filter-chip" data-category="Aviso de serviço">Avisos de serviço</button>
      <button type="button" class="filter-chip" data-category="Rede e expansão">Rede e expansão</button>
      <button type="button" class="filter-chip" data-category="Novidades">Novidades</button>
      <button type="button" class="filter-chip" data-category="Informação da rede">Informação da rede</button>
    </div>
    <span class="news-status" id="news-status">
      A verificar atualizações...
    </span>
  </div>

  <div class="news-grid" id="news-grid">
    <?php foreach ($initialNews as $n):
        $prefix = 'https://www.metrodoporto.pt/';
        $newsLink = str_starts_with($n['link'] ?? '', $prefix) ? $n['link'] : $prefix . 'pages/862';
        $newsImage = str_starts_with($n['imagem'] ?? '', $prefix) ? $n['imagem'] : '';
    ?>
      <article class="news-card" data-category="<?= e($n['categoria'] ?? 'Geral') ?>">
        <?php if ($newsImage !== ''): ?>
        <a class="news-card-image" href="<?= e($newsLink) ?>" target="_blank" rel="noopener noreferrer" tabindex="-1" aria-hidden="true">
          <img src="<?= e($newsImage) ?>" alt="" loading="lazy" decoding="async">
        </a>
        <?php endif; ?>
        <div class="news-card-header">
          <span class="news-source-tag">
            <?= metro_icon('news') ?> <?= e($n['fonte'] ?? 'Metro do Porto') ?>
          </span>
          <span class="news-cat-pill"><?= e($n['categoria'] ?? 'Geral') ?></span>
        </div>
        <h3>
          <a href="<?= e($newsLink) ?>" target="_blank" rel="noopener noreferrer">
            <?= e($n['titulo']) ?>
          </a>
        </h3>
        <p><?= e($n['texto'] ?? '') ?></p>
        <div class="news-card-footer">
          <time datetime="<?= !empty($n['timestamp']) ? e(date(DATE_ATOM, (int)$n['timestamp'])) : '' ?>">Publicado: <?= e($n['data'] ?? '') ?></time>
          <a class="news-read-more" href="<?= e($newsLink) ?>" target="_blank" rel="noopener noreferrer">
            Ler na íntegra <?= metro_icon('external') ?>
          </a>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
</section>

<!-- ==========================================================================
     A FROTA DO METRO DO PORTO COM IMAGENS REAIS DOS MODELOS
     ========================================================================== -->
<section class="home-section" id="frota">
  <div class="section-heading">
    <div>
      <span class="section-kicker">Material Circulante Oficial</span>
      <h2>A Frota do Metro do Porto</h2>
      <p class="section-subtitle">Conheça as três famílias de veículos do Metro do Porto, com dados técnicos publicados pela empresa e fotografias com licença e autoria identificadas.</p>
    </div>
    <a class="btn btn-secondary" href="https://www.metrodoporto.pt/pages/308" target="_blank" rel="noopener noreferrer">
      Página Oficial da Frota <?= metro_icon('external') ?>
    </a>
  </div>

  <div class="fleet-intro-banner">
    <div class="fleet-intro-text">
      <h3 style="margin: 0; font-size: 1.3rem; font-weight: 800;">120 veículos · 3 famílias</h3>
      <p>A frota combina unidades Eurotram, Flexity Swift e CRRC. Consulte as fichas oficiais para informação técnica detalhada.</p>
    </div>
    <div class="fleet-quick-stats">
      <div class="quick-stat-box">
        <b>72</b>
        <span>Eurotram</span>
      </div>
      <div class="quick-stat-box">
        <b>30</b>
        <span>Flexity Swift</span>
      </div>
      <div class="quick-stat-box">
        <b>18</b>
        <span>CRRC CT (Novos)</span>
      </div>
      <div class="quick-stat-box">
        <b>9.000+</b>
        <span>Passageiros/hora/sentido</span>
      </div>
    </div>
  </div>

  <div class="fleet-models-grid">
    <!-- MODELO 1: Eurotram -->
    <article class="vehicle-card" id="veiculo-eurotram">
      <div class="vehicle-img-wrap" data-photo-src="https://upload.wikimedia.org/wikipedia/commons/a/a2/Metro_do_Porto_%28407708996%29.jpg" data-photo-title="Eurotram do Metro do Porto" data-photo-description="Fotografia de Cornelius Kibelka, CC BY-SA 2.0">
        <img src="https://upload.wikimedia.org/wikipedia/commons/a/a2/Metro_do_Porto_%28407708996%29.jpg" alt="Eurotram do Metro do Porto" loading="lazy">
        <span class="vehicle-badge-overlay">
          <?= metro_icon('camera') ?> Eurotram · Porto
        </span>
        <span class="vehicle-expand-hint">Clique para ampliar</span>
      </div>
      <p class="vehicle-photo-credit">Fotografia: <a href="https://commons.wikimedia.org/wiki/File:Metro_do_Porto_(407708996).jpg" target="_blank" rel="noopener noreferrer">Cornelius Kibelka · CC BY-SA 2.0</a></p>
      <div class="vehicle-card-body">
        <div class="vehicle-card-header">
          <p class="vehicle-maker">Bombardier Transportation · 72 Unidades</p>
          <h3>Eurotram (MP 001 - 072)</h3>
        </div>
        <p class="vehicle-description">
          Uma das famílias originais do Metro do Porto. A ficha oficial indica 35 metros de comprimento, velocidade máxima de 80 km/h e 80 lugares sentados.
        </p>

        <div class="vehicle-specs-grid">
          <div class="spec-item">
            <span>Comprimento</span>
            <b>35 m</b>
          </div>
          <div class="spec-item">
            <span>Velocidade Máx.</span>
            <b>80 km/h</b>
          </div>
          <div class="spec-item">
            <span>Lugares Sentados</span>
            <b>80 lugares</b>
          </div>
          <div class="spec-item"><span>Unidades</span><b>72</b></div>
        </div>

        <div class="vehicle-actions">
          <button type="button" class="btn btn-secondary" data-photo-src="https://upload.wikimedia.org/wikipedia/commons/a/a2/Metro_do_Porto_%28407708996%29.jpg" data-photo-title="Eurotram do Metro do Porto" data-photo-description="Fotografia de Cornelius Kibelka, CC BY-SA 2.0">
            <?= metro_icon('search') ?> Ver Foto Completa
          </button>
          <a class="btn btn-secondary" href="https://www.metrodoporto.pt/pages/309" target="_blank" rel="noopener noreferrer">
            Ficha Técnica <?= metro_icon('external') ?>
          </a>
        </div>
      </div>
    </article>

    <!-- MODELO 2: Flexity Swift -->
    <article class="vehicle-card" id="veiculo-flexity-swift">
      <div class="vehicle-img-wrap" data-photo-src="https://upload.wikimedia.org/wikipedia/commons/0/05/Metro%2C_Francos%2C_2011.12.03_%286461140093%29.jpg" data-photo-title="Flexity Swift do Metro do Porto" data-photo-description="Fotografia de Nuno Morão, CC BY-SA 2.0">
      <img src="https://upload.wikimedia.org/wikipedia/commons/0/05/Metro%2C_Francos%2C_2011.12.03_%286461140093%29.jpg" alt="Flexity Swift do Metro do Porto na Linha B" loading="lazy">
        <span class="vehicle-badge-overlay">
        <?= metro_icon('camera') ?> Flexity Swift · Linha B
        </span>
        <span class="vehicle-expand-hint">Clique para ampliar</span>
      </div>
      <p class="vehicle-photo-credit">Fotografia: <a href="https://commons.wikimedia.org/wiki/File:Metro,_Francos,_2011.12.03_(6461140093).jpg" target="_blank" rel="noopener noreferrer">Nuno Morão · CC BY-SA 2.0</a></p>
      <div class="vehicle-card-body">
        <div class="vehicle-card-header">
          <p class="vehicle-maker">Bombardier Transportation · 30 Unidades</p>
          <h3>Flexity Swift (MP 101 - 130)</h3>
        </div>
        <p class="vehicle-description">
          Composições do tipo Tram-Train reforçadas para os troços interurbanos mais rápidos e longos (Linha Vermelha para a Póvoa de Varzim). Atingem 100 km/h e oferecem 100 lugares sentados.
        </p>

        <div class="vehicle-specs-grid">
          <div class="spec-item">
            <span>Velocidade Máx.</span>
            <b>100 km/h</b>
          </div>
          <div class="spec-item">
            <span>Lugares Sentados</span>
            <b>100 lugares</b>
          </div>
          <div class="spec-item"><span>Utilização prioritária</span><b>Linhas B e C</b></div>
        </div>

        <div class="vehicle-actions">
          <button type="button" class="btn btn-secondary" data-photo-src="https://upload.wikimedia.org/wikipedia/commons/0/05/Metro%2C_Francos%2C_2011.12.03_%286461140093%29.jpg" data-photo-title="Flexity Swift do Metro do Porto" data-photo-description="Fotografia de Nuno Morão, CC BY-SA 2.0">
            <?= metro_icon('search') ?> Ver Foto Completa
          </button>
          <a class="btn btn-secondary" href="https://www.metrodoporto.pt/pages/310" target="_blank" rel="noopener noreferrer">
            Ficha Técnica <?= metro_icon('external') ?>
          </a>
        </div>
      </div>
    </article>

    <!-- MODELO 3: CRRC Tangshan -->
    <article class="vehicle-card" id="veiculo-crrc-tram">
      <div class="vehicle-img-wrap" data-photo-src="https://thumb.wikimedia.org/wikipedia/commons/thumb/2/26/CRRC_%28CT%29_na_sua_inaugura%C3%A7%C3%A3o.jpg/1280px-CRRC_%28CT%29_na_sua_inaugura%C3%A7%C3%A3o.jpg?utm_source=commons.wikimedia.org" data-photo-title="CRRC CT do Metro do Porto" data-photo-description="Fotografia de Helloimbernardo, CC BY-SA 4.0">
        <img src="https://thumb.wikimedia.org/wikipedia/commons/thumb/2/26/CRRC_%28CT%29_na_sua_inaugura%C3%A7%C3%A3o.jpg/1280px-CRRC_%28CT%29_na_sua_inaugura%C3%A7%C3%A3o.jpg?utm_source=commons.wikimedia.org" alt="Composição CRRC CT do Metro do Porto" loading="lazy">
        <span class="vehicle-badge-overlay">
          <?= metro_icon('camera') ?> CRRC CT · Trindade
        </span>
        <span class="vehicle-expand-hint">Clique para ampliar</span>
      </div>
      <p class="vehicle-photo-credit">Fotografia: <a href="https://commons.wikimedia.org/wiki/File:CRRC_(CT)_na_sua_inaugura%C3%A7%C3%A3o.jpg" target="_blank" rel="noopener noreferrer">Helloimbernardo · CC BY-SA 4.0</a></p>
      <div class="vehicle-card-body">
        <div class="vehicle-card-header">
          <p class="vehicle-maker">CRRC Tangshan · 18 Unidades (2023)</p>
          <h3>CRRC Tram (CT 201 - 218)</h3>
        </div>
        <p class="vehicle-description">
          O Metro do Porto identifica 18 unidades CRRC. A informação oficial destaca as sete portas duplas de cada lado e o foco na acessibilidade e fluidez do embarque.
        </p>

        <div class="vehicle-specs-grid">
          <div class="spec-item"><span>Unidades</span><b>18</b></div>
          <div class="spec-item"><span>Portas por lado</span><b>7 duplas</b></div>
        </div>

        <div class="vehicle-actions">
          <button type="button" class="btn btn-secondary" data-photo-src="https://thumb.wikimedia.org/wikipedia/commons/thumb/2/26/CRRC_%28CT%29_na_sua_inaugura%C3%A7%C3%A3o.jpg/1280px-CRRC_%28CT%29_na_sua_inaugura%C3%A7%C3%A3o.jpg?utm_source=commons.wikimedia.org" data-photo-title="CRRC CT do Metro do Porto" data-photo-description="Fotografia de Helloimbernardo, CC BY-SA 4.0">
            <?= metro_icon('search') ?> Ver Foto Completa
          </button>
          <a class="btn btn-secondary" href="https://www.metrodoporto.pt/pages/308" target="_blank" rel="noopener noreferrer">
            Ficha Técnica <?= metro_icon('external') ?>
          </a>
        </div>
      </div>
    </article>
  </div>
</section>

<!-- ==========================================================================
     PLANEADOR DE HORÁRIOS
     ========================================================================== -->
<section class="home-section" id="horarios">
  <div class="section-heading">
    <div>
      <span class="section-kicker">Planeie a Sua Viagem</span>
      <h2>Horários e Frequências</h2>
      <p class="section-subtitle">Consulte o primeiro e último veículo e pesquise por percurso ou estação.</p>
    </div>
  </div>

  <div class="schedule-filters">
    <label class="filter-label" for="f">Filtrar Linha:</label>
    <select id="f">
      <option value="">Todas as linhas (A, B, C, D, E, F)</option>
      <option value="A">Linha A (Azul)</option>
      <option value="B">Linha B (Vermelha)</option>
      <option value="C">Linha C (Verde)</option>
      <option value="D">Linha D (Amarela)</option>
      <option value="E">Linha E (Violeta)</option>
      <option value="F">Linha F (Laranja)</option>
    </select>

    <label class="filter-label" for="s">Pesquisar Percurso / Estação:</label>
    <input id="s" placeholder="Ex.: Trindade, Dragão, Campanhã, Aeroporto...">
  </div>

  <div class="schedule-table-wrap scroll">
    <table id="t">
      <thead>
        <tr>
          <th>Linha</th>
          <th>Percurso Oficial</th>
          <th>Primeiro Metro</th>
          <th>Último Metro</th>
          <th>Frequência Habitual</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($h as $x): ?>
          <tr data-l="<?= e($x['linha']) ?>">
            <td><span class="l l<?= e($x['linha']) ?>"><?= e($x['linha']) ?></span></td>
            <td><b><?= e($x['percurso']) ?></b></td>
            <td><?= e(substr($x['primeiro'], 0, 5)) ?></td>
            <td><?= e(substr($x['ultimo'], 0, 5)) ?></td>
            <td><?= e($x['frequencia']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- ==========================================================================
     MAPA DA REDE OFICIAL
     ========================================================================== -->
<section class="home-section" id="mapa">
  <div class="section-heading">
    <div>
      <span class="section-kicker">Diagrama da Rede</span>
      <h2>Mapa das Linhas do Metro do Porto</h2>
      <p class="section-subtitle">Consulta o mapa atualizado na secção Mapas e Horários da Metro do Porto.</p>
    </div>
  </div>

  <a class="btn btn-secondary" href="https://www.metrodoporto.pt/frontoffice/pages/337" target="_blank" rel="noopener noreferrer">Consultar mapa e horários oficiais</a>
</section>

<!-- ==========================================================================
     HISTÓRIA E EVOLUÇÃO DO METRO
     ========================================================================== -->
<section class="home-section" id="historia">
  <div class="section-heading">
    <div>
      <span class="section-kicker">Património e Futuro</span>
      <h2>História da Mobilidade no Porto</h2>
    </div>
  </div>

  <div class="history-card">
    <details open>
      <summary>Os Pioneiros dos Transportes Públicos: De 1872 aos Elétricos</summary>
      <p>O Porto foi pioneiro em Portugal no transporte urbano com a inauguração, em 1872, dos primeiros carros puxados por cavalos (os populares “americanos”). Mais tarde, a rede de carros elétricos transformou a circulação na Invicta e ligou as zonas históricas à Foz e a Matosinhos.</p>
    </details>
    <details>
      <summary>A Revolução do Metro Ligeiro (2002 — Presente)</summary>
      <p>Em 7 de dezembro de 2002 arrancou a primeira fase comercial da Linha Azul entre a Trindade e Senhor de Matosinhos. Nos anos seguintes, com a travessia monumental do tabuleiro superior da Ponte Luís I e a construção de túneis sob o centro histórico, o Metro do Porto tornou-se na maior rede de metro ligeiro de Portugal e uma das maiores da Europa.</p>
    </details>
    <details>
      <summary>Expansão: Linha Rosa (G) e Linha Rubi (H)</summary>
      <p>A rede encontra-se em forte expansão subterrânea, destacando-se a Linha Rosa (G) que ligará de forma direta a Casa da Música à Estação de São Bento passando por Hospital Santo António e Praça da Galiza, bem como a futura Linha Rubi (H) com uma nova ponte sobre o Rio Douro.</p>
    </details>
  </div>
</section>

<!-- ==========================================================================
     MODAL DE FOTOS EM ALTA RESOLUÇÃO
     ========================================================================== -->
<dialog class="photo-modal" id="photo-modal" aria-labelledby="modal-title">
  <div class="modal-content">
    <button type="button" class="modal-close-btn" data-close-photo aria-label="Fechar"><?= metro_icon('close') ?></button>
    <div class="modal-img-container">
      <img id="modal-img" alt="Fotografia do Metro do Porto">
    </div>
    <div class="modal-footer">
      <div class="modal-caption">
        <b id="modal-title">Título da Fotografia</b>
        <span id="modal-desc">Descrição e pormenores técnicos</span>
      </div>
      <button type="button" class="btn btn-secondary" data-close-photo>Fechar</button>
    </div>
  </div>
</dialog>

<a class="back-to-top" href="#top" aria-label="Voltar ao início"><?= metro_icon('arrow-up') ?></a>

<!-- ==========================================================================
     SCRIPTS EM TEMPO REAL (API TRANSIT + NOTÍCIAS REAIS + FILTROS)
     ========================================================================== -->
<script nonce="<?= e(metro_nonce()) ?>">
// Filtro de Horários
const rows = [...document.querySelectorAll('#t tbody tr[data-l]')];
const lineFilter = document.getElementById('f');
const searchInput = document.getElementById('s');

function filterSchedules() {
  const selectedLine = lineFilter.value.trim();
  const searchVal = searchInput.value.toLowerCase().trim();

  rows.forEach(row => {
    const matchesLine = !selectedLine || row.dataset.l === selectedLine;
    const matchesSearch = !searchVal || row.textContent.toLowerCase().includes(searchVal);
    row.hidden = !(matchesLine && matchesSearch);
  });
}
lineFilter.onchange = searchInput.oninput = filterSchedules;
document.querySelectorAll('[data-line-filter]').forEach(link => {
  link.addEventListener('click', () => {
    lineFilter.value = link.dataset.lineFilter;
    searchInput.value = '';
    filterSchedules();
  });
});

// Botão Voltar ao Topo
const backToTop = document.querySelector('.back-to-top');
function updateBackToTop() {
  backToTop.classList.toggle('is-visible', window.scrollY > 400);
}
window.addEventListener('scroll', updateBackToTop, { passive: true });
updateBackToTop();

// Modal de Fotografias Reais
const photoModal = document.getElementById('photo-modal');
const modalImg = document.getElementById('modal-img');
const modalTitle = document.getElementById('modal-title');
const modalDesc = document.getElementById('modal-desc');

function openPhotoModal(src, title, desc) {
  modalImg.src = src;
  modalImg.alt = title;
  modalTitle.textContent = title;
  modalDesc.textContent = desc;
  photoModal.showModal();
}

document.querySelectorAll('[data-photo-src]').forEach((element) => {
  element.addEventListener('click', () => {
    const { photoSrc, photoTitle, photoDescription } = element.dataset;
    openPhotoModal(photoSrc, photoTitle, photoDescription);
  });
});
photoModal.addEventListener('click', (event) => {
  if (event.target === photoModal || event.target.closest('[data-close-photo]')) {
    photoModal.close();
  }
});

// ==========================================================================
// API DO METRO DO PORTO: PARTIDAS EM TEMPO REAL
// ==========================================================================
const stationSelect = document.getElementById('station-select');
const departuresTbody = document.getElementById('departures-tbody');
const stationTitle = document.getElementById('current-station-title');
const arrivalsUpdatedTime = document.getElementById('arrivals-updated-time');
const refreshArrivalsBtn = document.getElementById('refresh-arrivals');

async function loadStationArrivals() {
  const station = stationSelect.value;
  stationTitle.textContent = 'Estação ' + station;
  refreshArrivalsBtn.disabled = true;

  try {
    const res = await fetch('api_metro.php?action=arrivals&station=' + encodeURIComponent(station), {
      cache: 'no-store'
    });
    if (!res.ok) throw new Error('Falha HTTP ' + res.status);
    const data = await res.json();
    
    if (data.status === 'success' && data.data && Array.isArray(data.data.partidas)) {
      renderArrivals(data.data.partidas);
      arrivalsUpdatedTime.textContent = 'Atualizado às ' + data.data.hora_consulta;
    }
  } catch (err) {
    console.error('Erro ao carregar partidas da API:', err);
    arrivalsUpdatedTime.textContent = 'Falha ao sincronizar. A tentar novamente...';
  } finally {
    refreshArrivalsBtn.disabled = false;
  }
}

function renderArrivals(partidas) {
  if (!partidas.length) {
    departuresTbody.innerHTML = '<tr><td colspan="6" style="text-align: center; padding: 2rem; color: #94b8db;">Sem partidas registadas para esta estação no momento.</td></tr>';
    return;
  }

  let html = '';
  partidas.forEach(p => {
    const isArriving = p.minutos <= 1;
    const timeClass = isArriving ? 'dep-time-arriving' : 'dep-time-normal';
    
    html += `
      <tr class="dep-row">
        <td>
          <div class="dep-line-cell">
            <span class="line-badge l${escapeHtml(p.linha)}">${escapeHtml(p.linha)}</span>
            <span>${escapeHtml(p.linha_nome)}</span>
          </div>
        </td>
        <td class="dep-dest-cell">
          ${escapeHtml(p.destino)}
          <small>Serviço Regular</small>
        </td>
        <td>
          <span class="dep-cais-badge">${escapeHtml(p.cais)}</span>
        </td>
        <td>
          <span class="dep-vehicle-tag">
            <?= metro_icon('train') ?> ${escapeHtml(p.veiculo)}
          </span>
        </td>
        <td style="color: #cbd5e1; font-size: 0.88rem;">
          ${escapeHtml(p.composicao)}
        </td>
        <td style="text-align: right;">
          <span class="dep-time-badge ${timeClass}">
            ${escapeHtml(p.tempo_formatado)}
          </span>
        </td>
      </tr>
    `;
  });

  departuresTbody.innerHTML = html;
}

stationSelect.addEventListener('change', loadStationArrivals);
refreshArrivalsBtn.addEventListener('click', loadStationArrivals);
// Carregar partidas inicialmente
loadStationArrivals();
// Atualizar partidas a cada 20 segundos
setInterval(() => { if (!document.hidden && isOnScreen(departuresTbody)) loadStationArrivals(); }, 20000);

// ==========================================================================
// NOTÍCIAS EM TEMPO REAL BASEADAS NA VIDA REAL (RSS & IMPRENSA)
// ==========================================================================
const newsGrid = document.getElementById('news-grid');
const refreshNewsBtn = document.getElementById('refresh-news');
const newsStatus = document.getElementById('news-status');
const categoryChips = document.querySelectorAll('#news-category-filters .filter-chip');
let activeCategory = 'all';

async function fetchRealTimeNews() {
  refreshNewsBtn.disabled = true;
  newsStatus.textContent = 'A atualizar o RSS oficial do Metro do Porto...';

  try {
    const res = await fetch('api_metro.php?action=news&limit=12', { cache: 'no-store' });
    if (!res.ok) throw new Error('Falha HTTP ' + res.status);
    const json = await res.json();

    if (json.status === 'success' && Array.isArray(json.noticias)) {
      renderNewsGrid(json.noticias);
      newsStatus.textContent = (json.stale ? 'A mostrar a última cópia disponível · ' : 'Atualizado · ') + (json.atualizado_em || 'sem data de atualização') + ' · ' + json.total + ' publicações';

    }
  } catch (err) {
    console.error('Erro ao atualizar notícias:', err);
    newsStatus.textContent = 'Não foi possível atualizar as notícias. Verifique a ligação e tente novamente.';

  } finally {
    refreshNewsBtn.disabled = false;
  }
}

function renderNewsGrid(noticias) {
  let html = '';
  noticias.forEach(item => {
    const cat = item.categoria || 'Geral';
    const isHidden = (activeCategory !== 'all' && cat !== activeCategory) ? 'style="display:none;"' : '';
    const image = safeOfficialUrl(item.imagem);
    const link = safeOfficialUrl(item.link) || 'https://www.metrodoporto.pt/pages/862';
    
    html += `
      <article class="news-card" data-category="${escapeHtml(cat)}" ${isHidden}>
        ${image ? `<a class="news-card-image" href="${escapeHtml(link)}" target="_blank" rel="noopener noreferrer" tabindex="-1" aria-hidden="true"><img src="${escapeHtml(image)}" alt="" loading="lazy"></a>` : ''}
        <div class="news-card-header">
          <span class="news-source-tag">
            <?= metro_icon('news') ?> ${escapeHtml(item.fonte || 'Metro do Porto')}
          </span>
          <span class="news-cat-pill">${escapeHtml(cat)}</span>
        </div>
        <h3>
          <a href="${escapeHtml(link)}" target="_blank" rel="noopener noreferrer">
            ${escapeHtml(item.titulo)}
          </a>
        </h3>
        <p>${escapeHtml(item.texto || '')}</p>
        <div class="news-card-footer">
          <span>Publicado: ${escapeHtml(item.data || '')}</span>
          <a class="news-read-more" href="${escapeHtml(link)}" target="_blank" rel="noopener noreferrer">
            Ler na íntegra <?= metro_icon('external') ?>
          </a>
        </div>
      </article>
    `;
  });

  newsGrid.innerHTML = html;
}

function escapeHtml(str) {
  return String(str ?? '').replace(/[&<>"']/g, char => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  })[char]);
}

function safeOfficialUrl(value) {
  try {
    const url = new URL(value, window.location.href);
    return url.protocol === 'https:' && url.hostname === 'www.metrodoporto.pt' ? url.href : '';
  } catch {
    return '';
  }
}

// Filtro por categorias nas notícias
categoryChips.forEach(chip => {
  chip.addEventListener('click', () => {
    categoryChips.forEach(c => c.classList.remove('active'));
    chip.classList.add('active');
    activeCategory = chip.dataset.category;

    const cards = newsGrid.querySelectorAll('.news-card');
    cards.forEach(card => {
      if (activeCategory === 'all' || card.dataset.category === activeCategory) {
        card.style.display = '';
      } else {
        card.style.display = 'none';
      }
    });
  });
});

function isOnScreen(element) {
  const bounds = element.getBoundingClientRect();
  return bounds.top < window.innerHeight && bounds.bottom > 0;
}

refreshNewsBtn.addEventListener('click', fetchRealTimeNews);
if ('IntersectionObserver' in window) {
  const newsObserver = new IntersectionObserver(entries => {
    if (entries.some(entry => entry.isIntersecting)) {
      newsObserver.disconnect();
      fetchRealTimeNews();
    }
  }, { rootMargin: '220px' });
  newsObserver.observe(newsGrid);
} else {
  fetchRealTimeNews();
}
setInterval(() => { if (!document.hidden && isOnScreen(newsGrid)) fetchRealTimeNews(); }, 60000);
</script>

<?php if ($viewer && $chatEnabled): ?>
  <link rel="stylesheet" href="css/chat.css">
  <dialog class="metro-chat-dialog" id="metro-chat-dialog" aria-label="Assistente de horários">
    <button class="metro-chat-dialog__close" type="button" data-close-chat aria-label="Fechar assistente"><?= metro_icon('close') ?></button>
    <?php require __DIR__ . '/chat_widget.php'; ?>
  </dialog>
<?php endif; ?>

<?php foot(); ?>
