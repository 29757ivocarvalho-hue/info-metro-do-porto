<?php
// No credentials belong here. The production profile is included only in the release.
function metro_verified_private_dir(string $path): bool
{
    $approved = $GLOBALS['metro_verified_private_path'] ?? null;
    if ($approved === null || realpath($path) !== $approved) {
        return false;
    }
    $rules = @file_get_contents($approved . '/.htaccess');
    return is_string($rules) && trim(str_replace("\r\n", "\n", $rules)) === "Require all denied\nErrorDocument 403 \"METRO_PRIVATE_DENIED\"";
}

function metro_load_deployment(string $root): void
{
    $profilePath = $root . '/deployment.php';
    if (!is_file($profilePath)) {
        return; // XAMPP continues to use its existing local .env.
    }
    $profile = require $profilePath;
    if (!is_array($profile) || ($profile['enabled'] ?? false) !== true) {
        http_response_code(503);
        exit('Instalação em preparação.');
    }
    $private = realpath($profile['private_dir'] ?? '');
    if ($private === false || !is_dir($private) || is_link($profile['private_dir'])) {
        throw new RuntimeException('Configuração privada indisponível.');
    }
    if (metro_path_inside_public($private)) {
        // This is an operator attestation AFTER browser HTTP tests, not an automatic proof.
        if (($profile['http_protection_verified'] ?? false) !== true
            || $private !== realpath($root . '/.metro-private')) {
            throw new RuntimeException('Proteção HTTP por validar.');
        }
        $GLOBALS['metro_verified_private_path'] = $private;
        if (!metro_verified_private_dir($private)) {
            throw new RuntimeException('Proteção privada ausente ou alterada.');
        }
    }
    if (!is_file($private . '/.env') || is_link($private . '/.env')) {
        throw new RuntimeException('Configuração de produção em falta.');
    }
    $GLOBALS['metro_deployment_env'] = [
        'APP_ENV' => 'production',
        'METRO_ENV_DIR' => $private,
        'METRO_PRIVATE_DIR' => $private,
    ];
}
