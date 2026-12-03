<?php
function metro_icon(string $name): string
{
    return '<svg class="metro-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" aria-hidden="true" focusable="false">'
        . '<use href="assets/metro-icons.svg#' . e($name) . '"></use></svg>';
}

function metro_bento(bool $administration = false, array $lines = []): void
{
    $prefix = $administration ? 'index.php' : '';
    $cards = [
        ['route','Linhas e percursos','Encontre o percurso de cada linha.',$prefix . '#linhas','network'],
        ['clock','Horários','Consulte os horários de referência por linha.',$prefix . '#horarios','schedule'],
        ['train','Frota','Explore os veículos e as suas fichas.',$prefix . '#frota','fleet'],
        ['compass','Planeamento','Experimente o planeador ilustrativo por estação.',$prefix . '#partidas','plan'],
        ['news','Notícias','Leia os avisos e as notícias disponíveis.',$prefix . '#noticias','news'],
        $administration
            ? ['lock','Administração','Aceda à gestão das escalas e das equipas.','escalas.php','admin']
            : ['map','Mapa da rede','Veja as ligações e as estações no mapa.','#mapa','map']
    ];
    ?>
    <div class="feature-grid">
        <?php foreach ($cards as [$icon,$title,$description,$url,$variant]): ?>
            <a class="feature-card feature-card--<?= e($variant) ?>" href="<?= e($url) ?>" data-spotlight>
                <span class="feature-icon"><?= metro_icon($icon) ?></span>
                <span class="feature-arrow"><?= metro_icon('external') ?></span>
                <span class="feature-copy"><strong><?= e($title) ?></strong><small><?= e($description) ?></small></span>
                <?php if ($variant === 'network' && $lines): ?>
                    <span class="feature-lines" aria-hidden="true">
                        <?php foreach ($lines as $line): ?>
                            <span><?= e($line) ?></span>
                        <?php endforeach; ?>
                    </span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>
    <?php
}

function metro_guide(bool $chatEnabled): void
{
    $steps = [
        ['route','Linhas e percursos','Abra Linhas para comparar os percursos. Consulte o mapa para identificar as ligações entre estações.','#linhas','Ver linhas'],
        ['clock','Horários de referência','Filtre a tabela por linha ou estação. Os horários marcados como demonstrativos servem para conhecer a interface.','#horarios','Ver horários'],
        ['train','Conheça a frota','Explore as fichas dos veículos, as fotografias e os créditos de cada modelo.','#frota','Ver frota']
    ];
    if ($chatEnabled) {
        $steps[] = ['chat','Assistente IA','Inicie sessão para perguntar sobre linhas, horários, frota e notícias.','login.php','Aceder à área reservada'];
    }
    $steps[] = ['lock','Área reservada','Inicie sessão para abrir o painel correspondente às permissões da sua conta.','login.php','Abrir área reservada'];
    ?>
    <dialog class="portal-guide" id="portal-guide" aria-labelledby="guide-title">
        <div class="guide-top">
            <h2 id="guide-title">Guia do portal</h2>
            <button class="guide-icon-button" type="button" aria-label="Fechar o guia" data-guide-close><?= metro_icon('close') ?></button>
        </div>
        <div class="guide-stage" data-guide-stage role="region" aria-roledescription="carrossel" aria-label="Passos do guia">
            <?php foreach ($steps as $index => [$icon,$title,$description,$link,$label]): ?>
                <section class="guide-slide" data-guide-slide <?= $index === 0 ? '' : 'hidden' ?>>
                    <span class="feature-icon"><?= metro_icon($icon) ?></span>
                    <h3><?= e($title) ?></h3>
                    <p><?= e($description) ?></p>
                    <a class="btn" href="<?= e($link) ?>" data-guide-link><?= e($label) ?> <?= metro_icon('arrow-right') ?></a>
                </section>
            <?php endforeach; ?>
        </div>
        <div class="guide-controls">
            <button class="guide-icon-button" type="button" aria-label="Passo anterior" data-guide-prev><?= metro_icon('arrow-left') ?></button>
            <span data-guide-progress role="status">1 de <?= count($steps) ?></span>
            <button class="guide-icon-button" type="button" aria-label="Passo seguinte" data-guide-next><?= metro_icon('arrow-right') ?></button>
            <button class="guide-skip" type="button" data-guide-close>Saltar guia</button>
        </div>
    </dialog>
    <?php
}