<?php
require_once __DIR__ . '/bootstrap.php';

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
$cookiePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
session_set_cookie_params([
    'path' => rtrim($cookiePath, '/') . '/', 'httponly' => true,
    'secure' => metro_https(), 'samesite' => 'Lax'
]);
if (PHP_SAPI !== 'cli' && !session_start()) {
    throw new RuntimeException('Sessão indisponível.');
}

require_once __DIR__ . '/database.php';
$db = metro_connect_database();

function metro_password_algo()
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
}

function metro_valid_password(string $password, int $minimum = 8): bool
{
    return mb_strlen($password) >= $minimum && strlen($password) <= 4096
        && !str_contains($password, "\0")
        && (metro_password_algo() !== PASSWORD_BCRYPT || strlen($password) <= 72);
}

function metro_clear_session(): void
{
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    unset($cookie['lifetime']);
    setcookie(session_name(), '', ['expires' => 1] + $cookie);
    session_destroy();
}

function metro_login(array $user): void
{
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Não foi possível renovar a sessão.');
    }
    $now = time();
    $_SESSION = [
        'uid' => (int) $user['id'],
        'nome' => $user['nome'],
        'auth_hash' => hash('sha256', $user['password_hash']),
        'auth_started' => $now,
        'auth_seen' => $now,
        't' => bin2hex(random_bytes(32))
    ];
}

function metro_current_user(): ?array
{
    static $checked = false, $user = null;
    if ($checked || empty($_SESSION['uid'])) {
        return $user;
    }
    $checked = true;
    $user = rows(q('SELECT id,nome,password_hash,role,maquinista_id FROM users WHERE id=?', 'i', (int) $_SESSION['uid']))[0] ?? null;
    $now = time();
    if (!$user || !in_array($user['role'], ['admin', 'maquinista'], true)
        || $now - ($_SESSION['auth_seen'] ?? 0) > 1800
        || $now - ($_SESSION['auth_started'] ?? 0) > 43200
        || !hash_equals(hash('sha256', $user['password_hash']), $_SESSION['auth_hash'] ?? '')) {
        $user = null;
        $_SESSION = [];
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Não foi possível renovar a sessão.');
        }
        return null;
    }
    $_SESSION['nome'] = $user['nome'];
    $_SESSION['auth_seen'] = $now;
    return $user;
}
function e($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function csrf(){ if(empty($_SESSION['t'])) $_SESSION['t']=bin2hex(random_bytes(32)); return '<input type="hidden" name="csrf" value="'.$_SESSION['t'].'">';}
function metro_csrf_valid($token): bool
{
    return is_string($token) && !empty($_SESSION['t']) && hash_equals($_SESSION['t'], $token);
}
function check()
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !metro_csrf_valid($_POST['csrf'] ?? null)) {
        http_response_code(403);
        exit('Pedido inválido (CSRF).');
    }
}
function need()
{
    if (!metro_current_user()) {
        header('Location: login.php');
        exit;
    }
    header('Cache-Control: no-store');
}
function q(string $sql, string $types = '', ...$params): PDOStatement
{
    global $db;
    $statement = $db->prepare($sql);
    if (strlen($types) !== count($params)) {
        throw new InvalidArgumentException('Número de parâmetros SQL incorreto.');
    }
    foreach ($params as $index => $value) {
        $type = $value === null ? PDO::PARAM_NULL : ($types[$index] === 'i' ? PDO::PARAM_INT : PDO::PARAM_STR);
        $statement->bindValue($index + 1, $value, $type);
    }
    $statement->execute();
    return $statement;
}

function rows(PDOStatement $statement): array
{
    return $statement->fetchAll();
}
function logit($a,$uid=null){ $uid=$uid??($_SESSION['uid']??null); q("INSERT INTO atividade(user_id,acao,ip) VALUES(?,?,?)",'iss',$uid,$a,$_SERVER['REMOTE_ADDR']??'');}
function notifyAll($m){ q("INSERT INTO notificacoes(user_id,mensagem) SELECT id,? FROM users",'s',$m);}
require_once __DIR__ . '/ui.php';

function head($title): void
{
    $user = metro_current_user();
    $script = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    $home = $script === 'index.php';
    $admin = ($user['role'] ?? null) === 'admin';
    $private = $user ? ($admin ? 'dashboard.php' : 'painel.php') : 'login.php';
    $links = [
        ['index.php', 'Início', 'top'], ['index.php#linhas', 'Linhas', 'linhas'],
        ['index.php#horarios', 'Horários', 'horarios'], ['index.php#frota', 'Frota', 'frota'],
        ['index.php#partidas', 'Planeamento', 'partidas'], ['index.php#noticias', 'Notícias', 'noticias']
    ];
    $accountLinks = $admin
        ? ['dashboard.php' => 'Dashboard', 'escalas.php' => 'Escalas', 'maquinistas.php' => 'Maquinistas', 'notificacoes.php' => 'Notificações', 'atividade.php' => 'Atividade']
        : ['painel.php' => 'O meu painel', 'historico.php' => 'Histórico'];
    $notifications = $admin ? (int) rows(q('SELECT COUNT(*) AS total FROM notificacoes WHERE user_id=? AND lida=0', 'i', $user['id']))[0]['total'] : 0;
    ?>
    <!doctype html>
    <html lang="pt-PT">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <meta name="theme-color" content="#081B33">
        <meta name="description" content="Portal independente sobre a rede, os horários de referência, a frota e as notícias do Metro do Porto.">
        <title><?= e($title) ?> · Metro do Porto</title>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400..800&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
        <link rel="stylesheet" href="assets/premium.css?v=<?= filemtime(__DIR__ . '/assets/premium.css') ?>">
        <script src="js/security-ui.js" defer></script>
        <script src="js/premium.js?v=<?= filemtime(__DIR__ . '/js/premium.js') ?>" defer></script>
    </head>
    <body class="<?= $home ? 'portal-home' : 'portal-interior' ?>">
    <a class="skip-link" href="#conteudo">Saltar para o conteúdo</a>
    <header class="portal-header" data-portal-header>
        <div class="portal-header-inner">
            <a class="portal-brand" href="index.php">
                <span class="portal-brand-mark"><?= metro_icon('train') ?></span>
                <span>Metro <span>do Porto</span></span>
            </a>
            <button class="portal-menu-button" type="button" data-menu-toggle aria-controls="portal-nav" aria-expanded="false" aria-label="Abrir menu" hidden><?= metro_icon('menu') ?></button>
            <nav class="portal-nav" aria-label="Navegação principal" id="portal-nav">
                <div class="portal-pill-nav">
                    <?php foreach ($links as [$url,$label,$section]): ?>
                        <a href="<?= e($url) ?>" data-nav-section="<?= e($section) ?>"<?= $home && $section === 'top' ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
                    <?php endforeach; ?>
                </div>
                <a class="portal-account-link" href="<?= e($private) ?>"<?= $script === $private ? ' aria-current="page"' : '' ?>>
                    <?= metro_icon('lock') ?> <?= $user ? ($admin ? 'Dashboard' : 'O meu painel') : 'Área reservada' ?>
                </a>
            </nav>
        </div>
        <?php if ($user): ?>
            <nav class="portal-account-nav" aria-label="Navegação da área reservada">
                <?php foreach ($accountLinks as $url => $label): ?>
                    <a href="<?= e($url) ?>"<?= $script === $url ? ' aria-current="page"' : '' ?>>
                        <?= e($label) ?><?= $url === 'notificacoes.php' && $notifications ? ' <b class="portal-notification">' . $notifications . '</b>' : '' ?>
                    </a>
                <?php endforeach; ?>
                <form method="post" action="logout.php"><?= csrf() ?><button type="submit">Sair</button></form>
            </nav>
        <?php endif; ?>
    </header>
    <main id="conteudo" tabindex="-1">
    <?php
}

function foot(): void
{
    ?>
    </main>
    <footer class="site-footer portal-footer">
        <div class="footer-inner">
            <div class="footer-brand">
                <a class="portal-brand" href="index.php"><span class="portal-brand-mark"><?= metro_icon('train') ?></span> Metro do Porto</a>
                <p>Portal informativo independente. Consulte os canais oficiais antes de viajar.</p>
            </div>
            <div class="footer-links">
                <b>Explorar</b>
                <a href="index.php#linhas">Linhas e percursos</a>
                <a href="index.php#horarios">Horários de referência</a>
                <a href="index.php#frota">Catálogo de veículos</a>
                <a href="index.php#noticias">Notícias</a>
            </div>
            <div class="footer-badge">
                <b>Fontes e acessibilidade</b>
                <a href="https://www.metrodoporto.pt/" target="_blank" rel="noopener noreferrer">Metro do Porto <?= metro_icon('external') ?></a>
                <p>Fotografias da frota com créditos indicados em cada ficha.</p>
                <button type="button" class="portal-motion-control" aria-pressed="false" data-motion-toggle hidden>Reduzir movimento</button>
            </div>
        </div>
        <div class="footer-bottom">&copy; <?= date('Y') ?> Metro do Porto · Portal independente</div>
    </footer>
    </body></html>
    <?php
}
