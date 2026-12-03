<?php
require 'inc.php';
require 'auth_config.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$expectedState = $_SESSION['google_oauth_state'] ?? '';
$receivedState = $_GET['state'] ?? '';
$started = $_SESSION['google_oauth_started'] ?? 0;
unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_started']);

if (!is_string($expectedState) || !is_string($receivedState) || !$expectedState || !$receivedState || !hash_equals($expectedState, $receivedState) || time() - $started > 600) {
    auth_error_page('Login Google inválido', 'A validação do pedido falhou. Inicie sessão novamente.');
    exit;
}

if (isset($_GET['error'])) {
    auth_error_page('Login Google cancelado', 'O login com Google foi cancelado ou não foi autorizado.');
    exit;
}

$clientId = auth_env('GOOGLE_CLIENT_ID');
$clientSecret = auth_env('GOOGLE_CLIENT_SECRET');
$baseUrl = auth_base_url();
$autoload = __DIR__ . '/vendor/autoload.php';

if (!$clientId || !$clientSecret || !$baseUrl || !is_file($autoload)) {
    auth_error_page('Login Google indisponível', 'Verifique a configuração do Google e execute composer install.');
    exit;
}

$code = metro_string($_GET['code'] ?? null);
if ($code === '' || strlen($code) > 4096) {
    auth_error_page('Login Google inválido', 'Não foi recebido um código de autenticação. Tente novamente.');
    exit;
}

require $autoload;

try {
    $client = new Google\Client();
    $client->setClientId($clientId);
    $client->setClientSecret($clientSecret);
    $client->setRedirectUri($baseUrl . '/google_callback.php');

    $token = $client->fetchAccessTokenWithAuthCode($code);
    if (!is_array($token) || !empty($token['error']) || empty($token['id_token'])) {
        throw new RuntimeException('Google did not return a valid ID token.');
    }

    $payload = $client->verifyIdToken($token['id_token']);
    if (!$payload || empty($payload['email']) || ($payload['email_verified'] ?? false) !== true) {
        throw new RuntimeException('Google identity is missing a verified email.');
    }

    $email = strtolower(metro_string($payload['email']));
    if (!str_ends_with($email, '@gmail.com') && empty($payload['hd'])) {
        auth_error_page('Confirmação de conta necessária', 'Inicia sessão com a palavra-passe deste portal.');
        exit;
    }
    $users = rows(q("SELECT id,nome,password_hash FROM users WHERE email=? AND role IN ('admin','maquinista')", 's', $email));
    if (!$users) {
        auth_error_page('Conta não encontrada', 'Este email Google não está associado a uma conta existente. Contacte o administrador.');
        exit;
    }

    metro_login($users[0]);
    logit('Login Google');
    header('Location: dashboard.php');
    exit;
} catch (Throwable $exception) {
    error_log('Google OAuth: falha na validação.');
    auth_error_page('Não foi possível iniciar sessão', 'O Google não conseguiu validar o login. Tente novamente.');
}
