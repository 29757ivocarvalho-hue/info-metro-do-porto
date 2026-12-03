<?php
require 'inc.php';
require 'auth_config.php';

header('Cache-Control: no-store');
if (!metro_rate('oauth', [['origin:' . metro_origin(), 20, 900]])) {
    http_response_code(429);
    exit('Demasiadas tentativas. Tenta mais tarde.');
}
$clientId = auth_env('GOOGLE_CLIENT_ID');
$clientSecret = auth_env('GOOGLE_CLIENT_SECRET');
$baseUrl = auth_base_url();
$autoload = __DIR__ . '/vendor/autoload.php';

if (!$clientId || !$clientSecret || !$baseUrl) {
    auth_error_page('Login Google indisponível', 'Configure GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET e APP_BASE_URL no Apache.');
    exit;
}

if (!is_file($autoload)) {
    auth_error_page('Dependências em falta', 'Execute composer install na pasta da aplicação.');
    exit;
}

require $autoload;

try {
    $client = new Google\Client();
    $client->setClientId($clientId);
    $client->setClientSecret($clientSecret);
    $client->setRedirectUri($baseUrl . '/google_callback.php');
    $client->setScopes(['openid', 'email', 'profile']);
    $client->setPrompt('select_account');

    $state = bin2hex(random_bytes(32));
    $_SESSION['google_oauth_state'] = $state;
    $_SESSION['google_oauth_started'] = time();
    $client->setState($state);

    header('Location: ' . $client->createAuthUrl());
    exit;
} catch (Throwable $exception) {
    error_log('Google OAuth: falha na inicialização.');
    auth_error_page('Login Google indisponível', 'Não foi possível iniciar o login com Google. Tente novamente mais tarde.');
}
