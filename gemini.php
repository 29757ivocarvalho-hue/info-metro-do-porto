<?php
require_once __DIR__ . '/chat_secrets.php';

function gemini_valid_key(string $key): bool
{
    return preg_match('/^[A-Za-z0-9_.-]{20,512}$/D', $key) === 1;
}

function gemini_model(): string
{
    $model = metro_env('GEMINI_MODEL', 'gemini-flash-lite-latest');
    return preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/D', $model) ? $model : '';
}

function gemini_key(): string
{
    $envKey = metro_env('GEMINI_API_KEY');
    if ($envKey !== '') {
        return gemini_valid_key($envKey) ? $envKey : '';
    }
    $settings = rows(q('SELECT encrypted_key FROM chat_settings WHERE id=1'));
    $stored = chat_decrypt_api_key($settings[0]['encrypted_key'] ?? '');
    return is_string($stored) && gemini_valid_key($stored) ? $stored : '';
}

function gemini_request(string $path, string $key, ?string $payload = null, int $timeoutMs = 20000): array
{
    if (!function_exists('curl_init') || !gemini_valid_key($key)) {
        return ['category' => 'configuration', 'status' => 0, 'curl' => 0, 'data' => null];
    }
    $curl = curl_init('https://generativelanguage.googleapis.com/v1beta/' . $path);
    $body = '';
    $retryAfter = null;
    $options = [
        CURLOPT_CONNECTTIMEOUT_MS => min(5000, $timeoutMs),
        CURLOPT_TIMEOUT_MS => $timeoutMs,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $key],
        CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$retryAfter): int {
            if (strncasecmp($line, 'Retry-After:', 12) === 0) {
                $value = trim(substr($line, 12));
                $retryAfter = ctype_digit($value) ? (int) $value : PHP_INT_MAX;
            }
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > 524288) {
                return 0;
            }
            $body .= $chunk;
            return strlen($chunk);
        }
    ];
    $ca = metro_env('GEMINI_CA_BUNDLE');
    if ($ca !== '') {
        if (!is_readable($ca) || !is_file($ca)) {
            return ['category' => 'ca_bundle', 'status' => 0, 'curl' => 0, 'data' => null];
        }
        $options[CURLOPT_CAINFO] = $ca;
    }
    if ($payload !== null) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = $payload;
    }
    curl_setopt_array($curl, $options);
    curl_exec($curl);
    $errno = curl_errno($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    $data = $errno === 0 && $status === 200 ? json_decode($body, true, 32) : null;

    $category = match ($errno) {
        0 => match ($status) {
            200 => is_array($data) ? 'ok' : 'invalid_json',
            400 => 'bad_request',
            401, 403 => 'credentials_or_permissions',
            404 => 'model_unavailable',
            429 => 'quota',
            500, 502, 503, 504 => 'provider_unavailable',
            default => 'unexpected_status'
        },
        6, 7 => 'network',
        28 => 'timeout',
        35, 51, 60, 77 => 'tls',
        23 => 'response_size',
        default => 'transport'
    };
    return ['category' => $category, 'status' => $status, 'curl' => $errno, 'data' => $data, 'retry_after' => $retryAfter];
}

function gemini_generate_with_retry(callable $request, callable $reserveRetry): array
{
    $result = $request(10000);
    $retryAfter = $result['retry_after'] ?? 0;
    if (!in_array($result['category'], ['provider_unavailable', 'timeout', 'network'], true)
        || $retryAfter > 1 || !$reserveRetry()) {
        return $result;
    }
    error_log(sprintf('Gemini: a repetir após %s (HTTP %d).', $result['category'], $result['status']));
    usleep($retryAfter === 1 ? 1000000 : random_int(350000, 650000));
    return $request(9000);
}

function gemini_reply(?array $data): string
{
    $parts = $data['candidates'][0]['content']['parts'] ?? [];
    $reply = '';
    foreach (is_array($parts) ? $parts : [] as $part) {
        if (empty($part['thought']) && is_string($part['text'] ?? null)) {
            $reply .= $part['text'];
        }
    }
    return trim($reply);
}
