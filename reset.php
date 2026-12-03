<?php
require __DIR__ . '/inc.php';
check();
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && !metro_rate('reset', [['origin:' . metro_origin(), 15, 900]])) {
    http_response_code(429);
    header('Retry-After: 900');
    exit('Demasiadas tentativas. Tenta mais tarde.');
}
$token = metro_string($post ? ($_POST['token'] ?? null) : ($_GET['token'] ?? null));
$hash = preg_match('/^[a-f0-9]{64}$/D', $token) ? hash('sha256', $token) : '';
$userId = $hash === '' ? 0 : (int) (rows(q(
    'SELECT user_id FROM password_resets WHERE token_hash=? AND expires>NOW() LIMIT 1', 's', $hash
))[0]['user_id'] ?? 0);
$msg = '';
if ($userId && $post) {
    $password = metro_string($_POST['password'] ?? null);
    if (!metro_valid_password($password) || $password !== ($_POST['password2'] ?? null)) {
        $msg = 'Introduz uma palavra-passe válida com pelo menos 8 caracteres e confirma-a.';
    } else {
        $newHash = password_hash($password, metro_password_algo());
        $db->beginTransaction();
        try {
            $user = rows(q('SELECT id FROM users WHERE id=? FOR UPDATE', 'i', $userId));
            $valid = $user && rows(q(
                'SELECT id FROM password_resets WHERE user_id=? AND token_hash=? AND expires>NOW() FOR UPDATE',
                'is', $userId, $hash
            ));
            if ($valid) {
                q('UPDATE users SET password_hash=? WHERE id=?', 'si', $newHash, $userId);
                q('DELETE FROM password_resets WHERE user_id=?', 'i', $userId);
                logit('Palavra-passe redefinida', $userId);
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        if ($valid) {
            $_SESSION['password_reset_success'] = 'Palavra-passe alterada com sucesso. Já pode iniciar sessão.';
            header('Location: login.php');
            exit;
        }
        $userId = 0;
    }
}
head('Redefinir');
if (!$userId): ?>
    <p class="err card narrow">Link inválido ou expirado.</p>
<?php else: ?>
    <form method="post" action="reset.php" class="card narrow">
        <h2>Nova palavra-passe</h2>
        <?= $msg ? '<p class="err">'.e($msg).'</p>' : '' ?>
        <?= csrf() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <label>Nova<input type="password" name="password" minlength="8" autocomplete="new-password" required></label>
        <label>Confirmar<input type="password" name="password2" minlength="8" autocomplete="new-password" required></label>
        <button>Guardar</button>
    </form>
<?php endif; foot();
