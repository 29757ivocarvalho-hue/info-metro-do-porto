<?php
require __DIR__ . '/inc.php';
require __DIR__ . '/roles.php';
require __DIR__ . '/private_uploads.php';
exigir_admin();

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}
$id = metro_id($_GET['id'] ?? null);
$file = $id ? (rows(q('SELECT ficheiro FROM maquinistas WHERE id=?', 'i', $id))[0]['ficheiro'] ?? null) : null;
$path = metro_upload_path($file);
if ($path === null || !($stream = @fopen($path, 'rb'))) {
    http_response_code(404);
    exit;
}
logit('Download de documento de maquinista #' . $id);
$extension = pathinfo($file, PATHINFO_EXTENSION);
header('Content-Type: ' . METRO_UPLOAD_TYPES[$extension]);
header('Content-Disposition: attachment; filename="documento-maquinista-' . $id . '.' . $extension . '"');
header('Content-Length: ' . fstat($stream)['size']);
session_write_close();
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    fpassthru($stream);
}
fclose($stream);
