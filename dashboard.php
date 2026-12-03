<?php require 'inc.php'; require 'roles.php'; exigir_admin(); check(); $ok='';
if($_SERVER['REQUEST_METHOD']==='POST'){ $t=trim(metro_string($_POST['titulo']??null)); $x=trim(metro_string($_POST['texto']??null));
 if($t!==''&&mb_strlen($t)<=150&&$x!==''&&mb_strlen($x)<=10000){ q("INSERT INTO noticias(titulo,texto) VALUES(?,?)",'ss',$t,$x); logit("Notícia publicada: $t"); avisar_admins("Nova notícia: $t"); $ok='Notícia publicada.'; } }
$tot=rows(q("SELECT COUNT(*) c FROM maquinistas"))[0]['c']; $at=rows(q("SELECT COUNT(*) c FROM maquinistas WHERE estado='Ativo'"))[0]['c'];
$ops=rows(q("SELECT COUNT(*) c FROM operacoes WHERE DATE(created_at)=CURDATE()"))[0]['c']; $hoje=rows(q("SELECT COUNT(*) c FROM atividade WHERE DATE(created_at)=CURDATE()"))[0]['c'];
$pl=rows(q("SELECT linha l,COUNT(*) c FROM maquinistas GROUP BY linha ORDER BY linha")); $pe=rows(q("SELECT estado l,COUNT(*) c FROM maquinistas GROUP BY estado"));
$pd=rows(q("SELECT DATE(created_at) l,COUNT(*) c FROM atividade WHERE created_at>=DATE_SUB(CURDATE(),INTERVAL 6 DAY) GROUP BY DATE(created_at) ORDER BY l"));
$charts = [
    ['c1', 'bar', 'Maquinistas por linha', $pl],
    ['c2', 'doughnut', 'Maquinistas por estado', $pe],
    ['c3', 'bar', 'Atividade nos últimos sete dias', $pd]
];
$chartOptions = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR;
head('Dashboard');
?>
<link rel="stylesheet" href="css/chat.css">
<section class="dashboard-hero" aria-labelledby="dashboard-heading">
    <p class="portal-eyebrow"><span></span> Administração</p>
    <h1 id="dashboard-heading">Olá, <?= e($_SESSION['nome']) ?></h1>
    <p class="dashboard-intro">Consulte as equipas, acompanhe a atividade e publique notícias.</p>
    <div class="account-actions">
        <a class="btn portal-primary" href="escalas.php"><?= metro_icon('clock') ?> Escalas dos maquinistas</a>
        <a class="btn portal-glass" href="operacoes.php"><?= metro_icon('list') ?> Operações</a>
        <a class="btn portal-glass" href="maquinistas.php">Maquinistas</a>
        <a class="btn portal-glass" href="chat_config.php"><?= metro_icon('chat') ?> Configurar Gemini</a>
    </div>
</section>

<dl class="dashboard-metrics" aria-label="Indicadores de gestão">
    <div><dt>Maquinistas</dt><dd><?= (int) $tot ?></dd></div>
    <div><dt>Ativos</dt><dd><?= (int) $at ?></dd></div>
    <div><dt>Ações hoje</dt><dd><?= (int) $hoje ?></dd></div>
    <div><dt>Operações hoje</dt><dd><?= (int) $ops ?></dd></div>
</dl>

<section class="portal-explore" aria-labelledby="dashboard-feature-title">
    <div class="portal-section-heading"><h2 id="dashboard-feature-title">Acessos rápidos</h2></div>
    <?php metro_bento(true); ?>
</section>

<section class="dashboard-charts" aria-labelledby="dashboard-chart-title">
    <div class="portal-section-heading"><h2 id="dashboard-chart-title">Indicadores detalhados</h2></div>
    <div class="charts">
        <?php foreach ($charts as [$id,$type,$label,$values]): ?>
            <div class="card">
                <h3><?= e($label) ?></h3>
                <div class="dashboard-chart-visual" hidden><canvas id="<?= e($id) ?>" aria-hidden="true"></canvas></div>
                <details class="dashboard-chart-data" open>
                    <summary>Consultar valores</summary>
                    <?php if ($values): ?>
                        <dl><?php foreach ($values as $value): ?><dt><?= e($value['l']) ?></dt><dd><?= (int) $value['c'] ?></dd><?php endforeach; ?></dl>
                    <?php else: ?>
                        <p>Sem registos neste período.</p>
                    <?php endif; ?>
                </details>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="dashboard-tools" aria-labelledby="dashboard-tools-title">
    <div class="portal-section-heading"><h2 id="dashboard-tools-title">Publicações e assistente</h2></div>
    <div class="dashboard-tools-body">
        <form method="post" class="card">
            <h3>Publicar notícia</h3>
            <?php if ($ok): ?><p class="ok" role="status"><?= e($ok) ?></p><?php endif; ?>
            <?= csrf() ?>
            <label>Título<input name="titulo" maxlength="150" required></label>
            <label>Texto<textarea name="texto" rows="4" maxlength="10000" required></textarea></label>
            <button type="submit"><?= metro_icon('news') ?> Publicar</button>
        </form>
        <?php require __DIR__ . '/chat_widget.php'; ?>
    </div>
</section>

<script defer nonce="<?= e(metro_nonce()) ?>" src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"
    integrity="sha384-bs/nf9FbdNouRbMiFcrcZfLXYPKiPaGVGplVbv7dLGECccEXDW+S3zjqSKR5ZEaD" crossorigin="anonymous"></script>
<script nonce="<?= e(metro_nonce()) ?>">
document.addEventListener('DOMContentLoaded', () => {
    if (typeof window.Chart !== 'function') return;
    const charts = <?= json_encode($charts, $chartOptions) ?>;
    const tokens = getComputedStyle(document.documentElement);
    const chartColors = ['--primary', '--linha-B', '--linha-D', '--linha-C', '--linha-E', '--linha-F'].map(
        token => tokens.getPropertyValue(token).trim()
    );
    for (const [id, type, label, values] of charts) {
        if (!values.length) continue;
        const element = document.getElementById(id);
        element.parentElement.hidden = false;
        new Chart(element, {
            type,
            data: { labels: values.map(value => value.l), datasets: [{ label, data: values.map(value => value.c), backgroundColor: chartColors }] },
            options: { responsive: true, maintainAspectRatio: false, animation: false, plugins: { legend: { display: type === 'doughnut' } } }
        });
        element.parentElement.nextElementSibling.open = false;
    }
});
</script>
<?php foot(); ?>