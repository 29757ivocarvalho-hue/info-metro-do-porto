<?php
require_once __DIR__ . '/bootstrap.php';

function auth_env($name)
{
    return metro_env($name);
}

function auth_base_url()
{
    $url = rtrim(auth_env('APP_BASE_URL'), '/');
    if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) {
        return '';
    }

    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    if (!in_array($scheme, ['http', 'https'], true)
        || (metro_env('APP_ENV') === 'production' && $scheme !== 'https')
        || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_QUERY) !== null
        || parse_url($url, PHP_URL_FRAGMENT) !== null) {
        return '';
    }

    return $url;
}

function auth_error_page($title, $message)
{
    head($title);
    echo '<section class="card narrow"><h2>' . e($title) . '</h2><p class="err">' . e($message) . '</p><p><a href="login.php">Voltar ao início de sessão</a></p></section>';
    foot();
}
