<?php
require_once __DIR__ . '/bootstrap.php';

function chat_encryption_key()
{
    $masterKey = metro_env('CHAT_KEY_ENCRYPTION_KEY');
    if ($masterKey === '' || hash_equals('change-this-long-random-secret', $masterKey)) {
        return false;
    }

    return hash('sha256', $masterKey, true);
}

function chat_encrypt_api_key($apiKey)
{
    $key = chat_encryption_key();
    if ($key === false || !function_exists('openssl_encrypt')) {
        return false;
    }

    $iv = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt($apiKey, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    if ($ciphertext === false) {
        return false;
    }

    return base64_encode($iv . $tag . $ciphertext);
}

function chat_decrypt_api_key($encoded)
{
    $key = chat_encryption_key();
    $encrypted = base64_decode((string) $encoded, true);
    if ($key === false || !function_exists('openssl_decrypt') || $encrypted === false || strlen($encrypted) <= 28) {
        return false;
    }

    $iv = substr($encrypted, 0, 12);
    $tag = substr($encrypted, 12, 16);
    $ciphertext = substr($encrypted, 28);
    $apiKey = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

    return $apiKey === false || $apiKey === '' ? false : $apiKey;
}
