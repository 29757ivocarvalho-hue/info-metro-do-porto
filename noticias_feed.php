<?php
define('METRO_JSON', true);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/api_metro.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    echo '{"error":"Método não permitido."}';
    exit;
}

// Obter notícias em tempo real baseadas na vida real
$realTimeNews = getRealTimeNews(15);

// Compatibilidade com formato anterior
$items = array_map(static function ($item, $index) {
    return [
        'id' => isset($item['id']) ? (int)$item['id'] : (999000 - $index),
        'title' => $item['titulo'] ?? '',
        'text' => $item['texto'] ?? '',
        'date' => $item['data'] ?? date('d/m/Y H:i'),
        'fonte' => $item['fonte'] ?? 'Metro do Porto',
        'categoria' => $item['categoria'] ?? 'Geral',
        'link' => $item['link'] ?? '#',
        'tipo' => $item['tipo'] ?? 'imprensa'
    ];
}, $realTimeNews, array_keys($realTimeNews));

echo json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
