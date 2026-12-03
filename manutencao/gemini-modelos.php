<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/inc.php';
require dirname(__DIR__) . '/gemini.php';

$key = gemini_key();
$model = gemini_model();
if ($key === '' || $model === '') {
    fwrite(STDERR, "Configuração da chave ou modelo indisponível.\n");
    exit(1);
}

$pageToken = '';
$listed = [];
do {
    $query = http_build_query(['pageSize' => 100] + ($pageToken === '' ? [] : ['pageToken' => $pageToken]));
    $response = gemini_request('models?' . $query, $key);
    if ($response['category'] !== 'ok') {
        fprintf(STDERR, "Gemini: %s (HTTP %d, cURL %d).\n", $response['category'], $response['status'], $response['curl']);
        exit(1);
    }
    foreach ($response['data']['models'] ?? [] as $available) {
        if (preg_match('~^models/gemini-[A-Za-z0-9._-]{1,100}$~D', $available['name'] ?? '')
            && in_array('generateContent', $available['supportedGenerationMethods'] ?? [], true)) {
            $listed[] = substr($available['name'], 7);
        }
    }
    $pageToken = $response['data']['nextPageToken'] ?? '';
} while ($pageToken !== '');

sort($listed);
echo implode(PHP_EOL, $listed), PHP_EOL;
if (!in_array($model, $listed, true)) {
    fwrite(STDERR, "O modelo configurado não aparece na lista de geração.\n");
    exit(2);
}
echo "Modelo configurado disponível: ", $model, PHP_EOL;
