<?php
define('METRO_JSON', true);
require __DIR__ . '/inc.php';
require __DIR__ . '/gemini.php';
require __DIR__ . '/chat_reference.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function chat_respond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    chat_respond(405, ['error' => 'Método não permitido.']);
}
$user = metro_current_user();
if (!$user) {
    chat_respond(401, ['error' => 'Inicia sessão para usar o assistente.']);
}
if (!metro_csrf_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    chat_respond(403, ['error' => 'Pedido inválido. Atualiza a página e tenta novamente.']);
}
if (metro_env('METRO_CHAT_ENABLED', '1') !== '1') {
    chat_respond(503, ['error' => 'O assistente está desativado nesta instalação.']);
}
if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
    chat_respond(415, ['error' => 'Formato de pedido inválido.']);
}
$raw = file_get_contents('php://input', false, null, 0, 8193);
if ($raw === false || strlen($raw) > 8192) {
    chat_respond(413, ['error' => 'O pedido é demasiado grande.']);
}
$request = json_decode($raw, true, 8);
$message = trim(metro_string($request['message'] ?? null));
if ($message === '' || mb_strlen($message) > 1000) {
    chat_respond(400, ['error' => 'Envia uma mensagem com até 1000 caracteres.']);
}

$today = (new DateTimeImmutable('now', new DateTimeZone('Europe/Lisbon')))->format('Y-m-d');
$normalized = chat_normalize($message);
if (!metro_rate('chat', [
    ['user-minute:' . $user['id'], 8, 60],
    ['user-day:' . $user['id'], 40, 86400],
    ['network:' . metro_origin(), 40, 60]
])) {
    header('Retry-After: 60');
    chat_respond(429, ['error' => 'Limite de utilização atingido. Tenta novamente mais tarde.']);
}

if (chat_requests_private_data($normalized)) {
    chat_respond(200, ['reply' => 'Este assistente só disponibiliza informação pública. Usa a área reservada para consultar dados autorizados.', 'source' => 'portal']);
}

// Consultas de pessoal ficam no servidor e seguem as permissões da área reservada.
if (preg_match('/\b(escalas?|turnos?|maquinistas?|folgas?|meu servico)\b/', $normalized)) {
    $sql = 'SELECT m.nome, m.estado, e.linha, e.inicio, e.fim
            FROM maquinistas m LEFT JOIN escalas e ON e.maquinista_id=m.id AND e.data=?';
    if ($user['role'] === 'admin') {
        $list = preg_match('/\b(todos|todas|equipa|lista|escalas)\b/', $normalized);
        if ($list) {
            $matching = rows(q($sql . " WHERE e.inicio IS NOT NULL AND m.estado='Ativo' ORDER BY e.inicio,m.nome LIMIT 101", 's', $today));
            if (count($matching) > 100) {
                chat_respond(200, ['reply' => 'Consulta a lista completa em Escalas dos maquinistas.']);
            }
        } else {
            $staff = rows(q($sql . ' ORDER BY m.nome', 's', $today));
            $matching = array_filter($staff, static function (array $driver) use ($normalized): bool {
                $name = chat_normalize($driver['nome']);
                return $name !== '' && str_contains($normalized, $name);
            });
            if (!$matching) {
                chat_respond(200, ['reply' => 'Indica o nome completo de um maquinista ou pede a lista de escalas de hoje.']);
            }
        }
    } else {
        $matching = rows(q($sql . ' WHERE m.id=?', 'si', $today, (int) $user['maquinista_id']));
    }
    $lines = [];
    foreach ($matching as $driver) {
        $name = $user['role'] === 'admin' ? $driver['nome'] . ': ' : '';
        $lines[] = $name . ($driver['estado'] !== 'Ativo' || $driver['inicio'] === null
            ? 'Sem serviço registado para hoje.'
            : 'Hoje: linha ' . $driver['linha'] . ', ' . substr($driver['inicio'], 0, 5) . ' às '
                . substr($driver['fim'], 0, 5) . ($driver['fim'] < $driver['inicio'] ? ' (+1 dia).' : '.'));
    }
    chat_respond(200, ['reply' => $lines ? implode("\n", $lines) : ($user['role'] === 'admin'
        ? 'Sem serviços registados para hoje.' : 'A tua conta não está associada a uma escala.')]);
}
if (preg_match('/\b(proxim[oa]|quando.{0,40}\b(pass[ae]|chega)|em quanto tempo|em tempo real)\b/', $normalized)) {
    chat_respond(200, ['reply' => 'O portal disponibiliza horários de referência por linha. Consulta os canais oficiais para saber a hora da próxima passagem.']);
}

$query = chat_public_question($message, $_SESSION['chat_last_query'] ?? null);
unset($_SESSION['gemini_history']);
$isGreeting = $query['topic'] === 'greeting';
$records = $isGreeting ? [] : chat_public_records($query);

if (!$isGreeting && !$records) {
    chat_respond(200, ['reply' => chat_missing_information($query), 'source' => 'portal']);
}
if (in_array($query['topic'], ['line', 'schedule'], true)) {
    $_SESSION['chat_last_query'] = ['topic' => $query['topic'], 'lines' => $query['lines']];
}
session_write_close();

$key = gemini_key();
$model = gemini_model();
$source = 'portal';
$greetings = [
    'Olá! Posso ajudar com linhas, horários do portal, frota e notícias.',
    'Olá! O que gostarias de consultar sobre o Metro do Porto?'
];
$reply = $greetings[0];
$reserveGeminiCall = static fn(): bool => metro_rate('gemini', [['site-minute', 30, 60], ['site-day', 400, 86400]]);
if ($key !== '' && $model !== '' && $reserveGeminiCall()) {
    $generation = ['temperature' => 0.2, 'maxOutputTokens' => 350];
    if ($model === 'gemini-3.1-flash-lite') {
        $generation['thinkingConfig'] = ['thinkingLevel' => 'MINIMAL'];
    }

    if ($isGreeting) {
        $prompt = 'Escolhe o índice (0 ou 1) de uma saudação para o assistente do Metro do Porto. '
            . json_encode($greetings, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    } else {
        // A seleção recebe apenas o tema e referências curtas. Texto livre, títulos,
        // descrições e os dados da área reservada não são enviados ao fornecedor.
        $options = [];
        foreach ($records as $index => $record) {
            $options[] = [
                'index' => $index,
                'line' => isset($record['linha']) && preg_match('/^[A-Z]$/D', $record['linha']) ? $record['linha'] : null,
                'example' => isset($record['frequencia']) && stripos($record['frequencia'], 'EXEMPLO') !== false
            ];
        }
        $prompt = 'Escolhe o índice do primeiro registo a apresentar no tema ' . $query['topic']
            . '. Há preferência pelos registos sem marca demonstrativa. Em condições iguais mantém a ordem recebida. '
            . json_encode($options, JSON_THROW_ON_ERROR);
    }
    $generation['responseMimeType'] = 'application/json';
    $generation['responseSchema'] = [
        'type' => 'OBJECT', 'properties' => ['index' => ['type' => 'INTEGER']], 'required' => ['index']
    ];
    $payload = json_encode([
        'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
        'generationConfig' => $generation
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $path = 'models/' . rawurlencode($model) . ':generateContent';
    $result = gemini_generate_with_retry(
        static fn(int $timeout): array => gemini_request($path, $key, $payload, $timeout),
        $reserveGeminiCall
    );
    $index = chat_public_selection(gemini_reply($result['data']), count($isGreeting ? $greetings : $records));
    if ($index !== null) {
        if ($isGreeting) {
            $reply = $greetings[$index];
        } else {
            $chosen = array_splice($records, $index, 1)[0];
            array_unshift($records, $chosen);
        }
        $source = 'gemini';
    }
    if ($source === 'portal') {
        $category = $result['category'] === 'ok' ? 'invalid_selection' : $result['category'];
        error_log(sprintf('Gemini: %s (tema %s, HTTP %d, cURL %d).', $category, $query['topic'], $result['status'], $result['curl']));
    }
} elseif ($key === '' || $model === '') {
    error_log('Gemini: chave ou modelo indisponível.');
}

if (!$isGreeting) {
    if ($query['any']) {
        $records = array_slice($records, 0, 1);
    }
    $reply = chat_public_reply($query, $records);
}
chat_respond(200, ['reply' => $reply, 'source' => $source]);

