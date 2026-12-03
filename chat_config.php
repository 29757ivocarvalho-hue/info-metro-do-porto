<?php
require __DIR__ . '/inc.php';
require __DIR__ . '/roles.php';
require __DIR__ . '/gemini.php';
exigir_admin();

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$error = '';
$success = '';
$configured = false;
$environmentManaged = metro_env('GEMINI_API_KEY') !== '';
$encryptionReady = chat_encryption_key() !== false && function_exists('openssl_encrypt');

if (!$environmentManaged) {
    try {
        $settings = rows(q('SELECT encrypted_key FROM chat_settings WHERE id=1'));
        $configured = !empty($settings[0]['encrypted_key']);
    } catch (PDOException $exception) {
        error_log('Configuração Gemini: tabela chat_settings indisponível: ' . (int) $exception->getCode());
        $error = 'A configuração da chave em base de dados está indisponível.';
    }
}

check();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $environmentManaged) {
    http_response_code(409);
    $error = 'A chave é gerida pela configuração do servidor.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$environmentManaged && $error === '') {
    $action = $_POST['action'] ?? '';

    if ($error === '' && !$encryptionReady) {
        $error = 'Falta configurar CHAT_KEY_ENCRYPTION_KEY no ambiente do Apache ou a extensão OpenSSL do PHP.';
    } elseif ($error === '' && $action === 'save') {
        $apiKey = is_string($_POST['gemini_api_key'] ?? null) ? trim($_POST['gemini_api_key']) : '';
        if (!gemini_valid_key($apiKey)) {
            $error = 'Introduz uma chave Gemini válida (entre 20 e 512 caracteres).';
        } else {
            $encryptedKey = chat_encrypt_api_key($apiKey);
            if ($encryptedKey === false) {
                $error = 'Não foi possível cifrar a chave. Verifica a configuração OpenSSL.';
            } else {
                $db->beginTransaction();
                try {
                    q(
                        'INSERT INTO chat_settings (id, encrypted_key, updated_by) VALUES (1, ?, ?)
                         ON DUPLICATE KEY UPDATE encrypted_key=VALUES(encrypted_key), updated_by=VALUES(updated_by), updated_at=CURRENT_TIMESTAMP',
                        'si',
                        $encryptedKey,
                        (int) $_SESSION['uid']
                    );
                    logit('Chave Gemini configurada ou substituída');
                    $db->commit();
                    $configured = true;
                    $success = 'Chave Gemini guardada com proteção. Por segurança, não volta a ser apresentada.';
                } catch (PDOException $exception) {
                    $db->rollBack();
                    error_log('Configuração Gemini: não foi possível guardar a chave: ' . (int) $exception->getCode());
                    $error = 'Não foi possível guardar a chave na base de dados.';
                }
            }
        }
    } elseif ($error === '' && $action === 'remove') {
        $db->beginTransaction();
        try {
            q('DELETE FROM chat_settings WHERE id=1');
            logit('Chave Gemini removida');
            $db->commit();
            $configured = false;
$environmentManaged = metro_env('GEMINI_API_KEY') !== '';
            $success = 'Chave Gemini removida.';
        } catch (PDOException $exception) {
            $db->rollBack();
            error_log('Configuração Gemini: não foi possível remover a chave: ' . (int) $exception->getCode());
            $error = 'Não foi possível remover a chave da base de dados.';
        }
    } elseif ($error === '') {
        $error = 'Ação inválida.';
    }
}

head('Configuração Gemini');
?>
<section class="card narrow">
    <h2>Configuração da IA Gemini</h2>
    <p>A chave é guardada cifrada na base de dados e só é usada pelo servidor. Nunca é enviada ao navegador nem mostrada novamente.</p>
    <?= $error ? '<p class="err">'.e($error).'</p>' : '' ?>
    <?= $success ? '<p class="ok">'.e($success).'</p>' : '' ?>
    <?php if ($environmentManaged): ?>
        <p>Chave gerida pelo ambiente do servidor. Modelo: <?= e(gemini_model() ?: 'inválido') ?>.</p>
    <?php else: ?>
    <?php if (!$encryptionReady): ?>
        <p class="err">Configuração incompleta: define uma chave mestra privada no Apache e ativa a extensão OpenSSL do PHP.</p>
    <?php endif; ?>
    <p>Estado: <strong><?= $configured ? 'Chave Gemini configurada' : 'Chave Gemini não configurada' ?></strong></p>
    <form method="post" autocomplete="off">
        <?= csrf() ?>
        <input type="hidden" name="action" value="save">
        <label for="gemini_api_key"><?= $configured ? 'Substituir chave Gemini' : 'Chave API Gemini' ?></label>
        <input id="gemini_api_key" name="gemini_api_key" type="password" minlength="20" maxlength="512" autocomplete="new-password" required>
        <button type="submit" <?= $encryptionReady ? '' : 'disabled' ?>>Guardar chave</button>
    </form>
    <?php if ($configured): ?>
        <form method="post" style="margin-top:16px" data-confirm="Remover a chave Gemini configurada?">
            <?= csrf() ?>
            <input type="hidden" name="action" value="remove">
            <button type="submit" class="btn-secondary">Remover chave</button>
        </form>
    <?php endif; ?>
    <?php endif; ?>
</section>
<?php foot(); ?>
