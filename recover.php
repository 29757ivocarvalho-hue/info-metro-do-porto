<?php
require __DIR__ . '/inc.php';
require __DIR__ . '/auth_config.php';
check();
header('Cache-Control: no-store');

$msg = '';
$msgClass = 'ok';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim(metro_string($_POST['email'] ?? null)));
    $baseUrl = auth_base_url();
    $sender = auth_env('GMAIL_USERNAME');
    $smtpPassword = preg_replace('/\s+/', '', auth_env('GMAIL_APP_PASSWORD'));
    if (strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msg = 'Introduza um endereço de email válido.';
        $msgClass = 'err';
    } elseif (!$baseUrl || !$sender || !$smtpPassword || !class_exists(PHPMailer\PHPMailer\PHPMailer::class)) {
        $msg = 'O envio de email está temporariamente indisponível.';
        $msgClass = 'err';
    } else {
        $msg = 'Se este email estiver associado a uma conta, receberá um link válido por 20 minutos.';
        if (metro_rate('recover', [['origin:' . metro_origin(), 20, 900], ['account:' . $email, 3, 900]])) {
            $user = rows(q('SELECT id FROM users WHERE email=?', 's', $email))[0] ?? null;
            if ($user) {
                $userId = (int) $user['id'];
                $token = bin2hex(random_bytes(32));
                $hash = hash('sha256', $token);
                q('DELETE FROM password_resets WHERE user_id=? AND expires<=NOW()', 'i', $userId);
                q('INSERT INTO password_resets(user_id,token_hash,expires) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 20 MINUTE))',
                    'is', $userId, $hash);

                $url = $baseUrl . '/reset.php?token=' . $token;
                $mail = new PHPMailer\PHPMailer\PHPMailer(true);
                try {
                    $mail->isSMTP();
                    $mail->Host = 'smtp.gmail.com';
                    $mail->SMTPAuth = true;
                    $mail->Username = $sender;
                    $mail->Password = $smtpPassword;
                    $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port = 587;
                    $mail->Timeout = 10;
                    $mail->CharSet = 'UTF-8';
                    $mail->setFrom($sender, 'Metro do Porto');
                    $mail->addAddress($email);
                    $mail->isHTML(true);
                    $mail->Subject = 'Redefinição da palavra-passe';
                    $mail->Body = '<p><a href="' . e($url) . '">Escolher nova palavra-passe</a></p>'
                        . '<p>O link é válido durante 20 minutos. Se não pediu esta alteração, ignore este email.</p>';
                    $mail->AltBody = "Abra este link para escolher uma nova palavra-passe (válido durante 20 minutos):\n" . $url;
                    $mail->send();
                } catch (Throwable $exception) {
                    q('DELETE FROM password_resets WHERE user_id=? AND token_hash=?', 'is', $userId, $hash);
                    error_log('Recuperação: falha na entrega SMTP.');
                }
                logit('Pedido de recuperação de palavra-passe', $userId);
            }
        }
    }
}
head('Recuperar'); ?>
<form method="post" class="card narrow">
    <h2>Recuperar palavra-passe</h2>
    <?= $msg ? '<p class="' . e($msgClass) . '">' . e($msg) . '</p>' : '' ?>
    <?= csrf() ?>
    <label>Email<input type="email" name="email" autocomplete="email" required></label>
    <button>Enviar link</button>
</form>
<?php foot();
