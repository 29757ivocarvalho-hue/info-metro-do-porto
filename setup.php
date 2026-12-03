<?php
require_once __DIR__ . '/bootstrap.php';

header('Cache-Control: no-store');
$message = '';
$setupToken = metro_env('METRO_SETUP_TOKEN');
if (metro_env('APP_ENV') !== 'local'
    || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)
    || strlen($setupToken) < 32) {
    http_response_code(404);
    exit;
}
require __DIR__ . '/inc.php';

$usersExist = false;
$setupCheckFailed = false;

try {
    $usersExist = (int) rows(q('SELECT COUNT(*) AS total FROM users'))[0]['total'] > 0;
} catch (PDOException $exception) {
    error_log('Initial administrator setup failed: ' . (int) $exception->getCode());
    http_response_code(500);
    $message = 'Não foi possível verificar o estado da instalação.';
    $setupCheckFailed = true;
}

if ($usersExist || $setupToken === '' || strlen($setupToken) < 32 || $setupCheckFailed) {
    http_response_code(404);
    $message = 'A configuração inicial não está disponível.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $message === '') {
    $csrfToken = $_POST['csrf'] ?? '';
    if (!is_string($csrfToken) || empty($_SESSION['t']) || !hash_equals($_SESSION['t'], $csrfToken)) {
        http_response_code(403);
        $message = 'Pedido inválido ou sessão expirada.';
    }

    $submittedToken = $_POST['setup_token'] ?? '';
    $name = trim(is_string($_POST['name'] ?? null) ? $_POST['name'] : '');
    $email = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if ($message === '' && (!is_string($submittedToken) || !hash_equals($setupToken, $submittedToken))) {
        http_response_code(403);
        $message = 'Token de instalação inválido.';
    } elseif ($message === '' && ($name === '' || mb_strlen($name) > 80 || strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
        $message = 'Indica um nome e um endereço de email válidos.';
    } elseif ($message === '' && !metro_valid_password($password, 12)) {
        $message = 'A palavra-passe tem de ter pelo menos 12 caracteres.';
    } elseif ($message === '') {
        $lock = 'metro-setup-' . substr(hash('sha256', $dbName), 0, 32);
        $acquired = (int) (rows(q('SELECT GET_LOCK(?, 5) AS acquired', 's', $lock))[0]['acquired'] ?? 0) === 1;
        try {
            if (!$acquired || rows(q('SELECT id FROM users LIMIT 1'))) {
                http_response_code(404);
                exit;
            }
            q(
                'INSERT INTO users (nome, email, password_hash, role) VALUES (?, ?, ?, ?)',
                'ssss',
                $name,
                $email,
                password_hash($password, metro_password_algo()),
                'admin'
            );
            $message = 'Administrador criado. Remove setup.php e METRO_SETUP_TOKEN da configuração antes de continuar.';
        } catch (PDOException $exception) {
            error_log('Initial administrator creation failed: ' . (int) $exception->getCode());
            $message = 'Não foi possível criar o administrador. Verifica os dados e tenta novamente.';
        } finally {
            if ($acquired) {
                q('SELECT RELEASE_LOCK(?)', 's', $lock);
            }
        }
    }
}

head('Configuração inicial');
?>
<section class="card narrow">
    <h2>Criar administrador inicial</h2>
    <?php if ($message !== ''): ?>
        <p class="err"><?= e($message) ?></p>
    <?php endif; ?>
    <?php if (!$usersExist && $setupToken !== '' && strlen($setupToken) >= 32 && !$setupCheckFailed && $message !== 'Administrador criado. Remove setup.php e METRO_SETUP_TOKEN da configuração antes de continuar.'): ?>
        <form method="post" autocomplete="off">
            <?= csrf() ?>
            <label>Token temporário de instalação<input type="password" name="setup_token" autocomplete="off" required></label>
            <label>Nome<input type="text" name="name" maxlength="80" required></label>
            <label>Email<input type="email" name="email" maxlength="120" required></label>
            <label>Palavra-passe (mínimo 12 caracteres)<input type="password" name="password" minlength="12" autocomplete="new-password" required></label>
            <button type="submit">Criar administrador</button>
        </form>
    <?php endif; ?>
</section>
<?php foot(); ?>
