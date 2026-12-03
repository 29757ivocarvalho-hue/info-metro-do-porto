<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');

set_exception_handler(static function (Throwable $error): void {
    error_log('Metro: falha interna [' . get_class($error) . ':' . (int) $error->getCode() . '] em '
        . basename($error->getFile()) . ':' . $error->getLine());
    http_response_code(500);
    if (defined('METRO_JSON')) {
        header('Content-Type: application/json; charset=utf-8');
        echo '{"error":"Não foi possível concluir o pedido."}';
    } else {
        echo 'Não foi possível concluir o pedido.';
    }
});

if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

function metro_env($name, $default = '')
{
    foreach ([$GLOBALS['metro_deployment_env'][$name] ?? null, getenv($name, true), $_ENV[$name] ?? null, getenv($name), $_SERVER[$name] ?? null] as $value) {
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }
    }
    return $default;
}

function metro_path_inside_public(string $path): bool
{
    $public = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: __DIR__;
    $path = rtrim(str_replace('\\', '/', $path), '/') . '/';
    $public = rtrim(str_replace('\\', '/', $public), '/') . '/';
    return PHP_OS_FAMILY === 'Windows' ? str_starts_with(strtolower($path), strtolower($public)) : str_starts_with($path, $public);
}

require_once __DIR__ . '/deployment_config.php';
metro_load_deployment(__DIR__);

if (class_exists(Dotenv\Dotenv::class)) {
    $envDir = metro_env('METRO_ENV_DIR');
    try {
        if ($envDir !== '') {
            $absoluteEnvDir = realpath($envDir);
            if ($absoluteEnvDir === false || (metro_path_inside_public($absoluteEnvDir) && !metro_verified_private_dir($absoluteEnvDir))) {
                throw new RuntimeException('Localização inválida para a configuração.');
            }
            Dotenv\Dotenv::createImmutable($absoluteEnvDir)->load();
        } elseif (metro_env('APP_ENV') !== 'production') {
            Dotenv\Dotenv::createImmutable(__DIR__)->safeLoad();
            if (metro_env('APP_ENV') === 'production') {
                throw new RuntimeException('A configuração de produção deve ficar fora da raiz pública.');
            }
        }
    } catch (Throwable $exception) {
        error_log('Metro: configuração de ambiente indisponível ou inválida.');
        http_response_code(503);
        exit('Serviço temporariamente indisponível.');
    }
}
if (isset($GLOBALS['metro_deployment_env']) && !class_exists(Dotenv\Dotenv::class)) {
    throw new RuntimeException('Dependências de produção em falta.');
}

function metro_nonce(): string
{
    static $nonce;
    return $nonce ??= base64_encode(random_bytes(18));
}

if (PHP_SAPI !== 'cli') {
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-" . metro_nonce()
        . "'; script-src-attr 'none'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
        . "font-src 'self' https://fonts.gstatic.com; img-src 'self' data: https://upload.wikimedia.org https://thumb.wikimedia.org https://www.metrodoporto.pt; "
        . "connect-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
}

function metro_https(): bool
{
    return in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true);
}

if (PHP_SAPI !== 'cli' && metro_env('APP_ENV') === 'production') {
    if (!metro_https()) {
        http_response_code(403);
        exit('É necessário usar HTTPS.');
    }
    if (metro_env('APP_HSTS') === '1') {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function metro_string($value): string
{
    return is_string($value) && mb_check_encoding($value, 'UTF-8') ? $value : '';
}

function metro_id($value): int
{
    return (is_string($value) || is_int($value))
        ? (int) filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : 0;
}

function metro_private_dir(string $purpose): string
{
    $base = metro_env('METRO_PRIVATE_DIR');
    if ($base === '') {
        if (metro_env('APP_ENV') === 'production') {
            throw new RuntimeException('Diretório privado obrigatório.');
        }
        $base = __DIR__ . '/.metro-private';
    }
    if (!preg_match('~^(?:[A-Za-z]:[/\\\\]|/)~', $base)) {
        throw new RuntimeException('Diretório privado deve ter caminho absoluto.');
    }
    if (!is_dir($base) && !@mkdir($base, 0700, true) && !is_dir($base)) {
        throw new RuntimeException('Diretório privado indisponível.');
    }
    $realBase = realpath($base);
    if ($realBase === false || (metro_path_inside_public($realBase) && !metro_verified_private_dir($realBase)
        && !(metro_env('APP_ENV') !== 'production' && $realBase === realpath(__DIR__ . '/.metro-private')))) {
        throw new RuntimeException('Diretório privado dentro da raiz pública.');
    }
    $dir = $realBase . '/' . $purpose;
    if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) {
        throw new RuntimeException('Armazenamento privado indisponível.');
    }
    if (is_link($dir)) {
        throw new RuntimeException('Diretório privado inválido.');
    }
    return $dir;
}

function metro_rate(string $scope, array $limits): bool
{
    // Um ficheiro fixo por política. O bloqueio cobre a leitura e todas as reservas.
    $file = @fopen(metro_private_dir('rate') . '/' . $scope . '.json', 'c+b');
    if (!$file) {
        throw new RuntimeException('Contador indisponível.');
    }
    try {
        if (!flock($file, LOCK_EX)) {
            throw new RuntimeException('Contador ocupado.');
        }
        $raw = stream_get_contents($file, 2_000_001);
        $buckets = $raw === '' ? [] : json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($buckets)) {
            throw new RuntimeException('Contador inválido.');
        }
        $now = time();
        $buckets = array_filter($buckets, static fn($bucket) => $bucket[0] > $now);
        foreach ($limits as [$key, $limit, $seconds]) {
            $key = hash('sha256', $key);
            $bucket = $buckets[$key] ?? [$now + $seconds, 0];
            if ($bucket[1] >= $limit || count($buckets) >= 10_000) {
                return false;
            }
            $buckets[$key] = [$bucket[0], $bucket[1] + 1];
        }
        $updated = json_encode($buckets, JSON_THROW_ON_ERROR);
        if (!rewind($file) || fwrite($file, $updated) !== strlen($updated)
            || !ftruncate($file, strlen($updated)) || !fflush($file)) {
            throw new RuntimeException('Falha ao persistir contador.');
        }
        return true;
    } finally {
        fclose($file);
    }
}

function metro_origin(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'local';
}
