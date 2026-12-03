<?php
require __DIR__ . '/inc.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
check();
$user = metro_current_user();
metro_clear_session();
if ($user) {
    logit('Logout', (int) $user['id']);
}
header('Location: index.php');
