<?php
const METRO_UPLOAD_TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];

function metro_upload_path(?string $name): ?string
{
    if (!$name || !preg_match('/^[a-f0-9]{16,32}\.(?:jpg|png|pdf)$/D', $name)) {
        return null;
    }
    $private = metro_private_dir('uploads') . '/' . $name;
    if (is_file($private) && !is_link($private)) {
        return $private;
    }
    $legacy = __DIR__ . '/uploads/' . $name;
    return is_file($legacy) && !is_link($legacy) ? $legacy : null;
}

function metro_store_upload(?array $upload): ?string
{
    if ($upload === null || ($upload['error'] ?? null) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $name = metro_string($upload['name'] ?? null);
    $tmp = metro_string($upload['tmp_name'] ?? null);
    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $type = METRO_UPLOAD_TYPES[$extension] ?? null;
    if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || !$type || !is_uploaded_file($tmp)) {
        throw new InvalidArgumentException('Envia um ficheiro JPG, PNG ou PDF válido até 2 MB.');
    }
    $size = filesize($tmp);
    if (!$size || $size > 2097152 || (new finfo(FILEINFO_MIME_TYPE))->file($tmp) !== $type) {
        throw new InvalidArgumentException('Envia um ficheiro JPG, PNG ou PDF válido até 2 MB.');
    }
    if ($extension === 'pdf' && file_get_contents($tmp, false, null, 0, 5) !== '%PDF-') {
        throw new InvalidArgumentException('O conteúdo do PDF é inválido.');
    }
    $name = bin2hex(random_bytes(16)) . '.' . $extension;
    if (!move_uploaded_file($tmp, metro_private_dir('uploads') . '/' . $name)) {
        throw new RuntimeException('Falha ao guardar o ficheiro.');
    }
    return $name;
}

function metro_delete_upload(?string $name): void
{
    try {
        $path = metro_upload_path($name);
        if ($path !== null && !@unlink($path)) {
            error_log('Uploads: falha ao limpar ficheiro privado.');
        }
    } catch (RuntimeException $error) {
        error_log('Uploads: armazenamento indisponível durante a limpeza.');
    }
}
