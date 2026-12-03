<?php
require 'inc.php';
require 'auth_config.php';
check();

header('Cache-Control: no-store');
$err = '';
$ok = $_SESSION['password_reset_success'] ?? '';
unset($_SESSION['password_reset_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim(metro_string($_POST['email'] ?? null)));
    $password = metro_string($_POST['password'] ?? null);
    $origin = metro_origin();
    if (!metro_rate('login', [
        ['origin:' . $origin, 30, 900],
        ['pair:' . $origin . ':' . mb_substr($email, 0, 120), 8, 900]
    ])) {
        http_response_code(429);
        header('Retry-After: 900');
        $err = 'Demasiadas tentativas. Tenta mais tarde.';
    } else {
        $user = strlen($email) <= 120 && filter_var($email, FILTER_VALIDATE_EMAIL)
            ? (rows(q('SELECT id,nome,password_hash,role FROM users WHERE email=?', 's', $email))[0] ?? null)
            : null;
        $dummyHash = '$2y$10$UI0cJJSzD.6YzgNraUF0veHYhphWfwvLxjpO.4BUnc/marqgvKuOS';
        $valid = strlen($password) <= 4096 && !str_contains($password, "\0")
            && password_verify($password, $user['password_hash'] ?? $dummyHash);
        if ($valid && $user && in_array($user['role'], ['admin', 'maquinista'], true)) {
            if (metro_valid_password($password) && password_needs_rehash($user['password_hash'], metro_password_algo())) {
                $hash = password_hash($password, metro_password_algo());
                $updated = q('UPDATE users SET password_hash=? WHERE id=? AND BINARY password_hash=?',
                    'sis', $hash, $user['id'], $user['password_hash']);
                if ($updated->rowCount() !== 1) {
                    http_response_code(409);
                    exit('As credenciais mudaram. Inicia sessão novamente.');
                }
                $user['password_hash'] = $hash;
            }
            metro_login($user);
            logit('Login');
            header('Location: dashboard.php');
            exit;
        }
        logit('Login falhado', 0);
        $err = 'Credenciais inválidas.';
    }
}

head('Entrar'); ?>
<section class="login-layout" aria-labelledby="login-title">
<div class="login-context">
    <span class="portal-brand-mark"><?= metro_icon('lock') ?></span>
    <h1 id="login-title">Área reservada</h1>
    <p>Inicie sessão para aceder ao seu painel e ao assistente do Metro do Porto.</p>
    <a href="index.php"><?= metro_icon('arrow-left') ?> Voltar à rede</a>
</div>
<form method="post" class="card access-panel">
    <h2>Entrar</h2>
    <?= $ok ? '<p class="ok">' . e($ok) . '</p>' : '' ?>
    <?= $err ? '<p class="err">' . e($err) . '</p>' : '' ?>
    <?= csrf() ?>
    <label>Email<input type="email" name="email" autocomplete="username" required></label>
    <label>Palavra-passe<input type="password" name="password" autocomplete="current-password" required></label>
    <button>Entrar</button>
    <p><a href="recover.php">Esqueci-me da palavra-passe</a></p>
    <p>ou</p>
    <a class="btn btn-secondary" href="google_login.php">Entrar com Google</a>
</form>
</section>
<?php foot();
