<?php
function chat_normalize(string $message): string
{
    $message = strtr(mb_strtolower($message, 'UTF-8'), [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'ç' => 'c',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u'
    ]);
    return preg_replace('/\p{M}+/u', '', $message);
}

function chat_public_question(string $message, ?array $previous = null): array
{
    $message = trim(chat_normalize($message));
    // Mantém apenas filtros reconhecidos. A mensagem livre e o histórico nunca seguem para o Gemini.
    $query = ['topic' => 'unknown', 'lines' => [], 'filter' => '', 'official' => false, 'any' => false];
    $lines = [];
    preg_match_all('/\blinhas?\s+([a-z](?:\s*(?:,|\/|\be\b)\s*[a-z])*)\b/', $message, $mentions);
    foreach ($mentions[1] as $mention) {
        $lines = array_merge($lines, preg_split('/\s*[,\/]\s*|\s+e\s+/', $mention));
    }
    // "linha e" é o nome da linha quando nenhum outro identificador precede o E.
    $query['lines'] = array_values(array_unique(array_filter($lines, static fn($id) => strlen($id) === 1)));
    if (preg_match('/^(\s*(ola|bom dia|boa tarde|boa noite)[!.?\s]*)$/D', $message)) {
        $query['topic'] = 'greeting';
    } elseif (preg_match('/\b(noticias?|avisos?|novidades?|comunicados?|rss)\b/', $message)) {
        $query['topic'] = 'news';
        $query['official'] = preg_match('/\b(oficia(?:l|is)|rss)\b/', $message) === 1;
        if (preg_match('/\b(?:noticias?|avisos?|novidades?|comunicados?)\s+(?:sobre|acerca de)\s+(.+?)[?.!]*$/', $message, $match)) {
            $query['filter'] = mb_substr(trim($match[1]), 0, 80);
        }
    } elseif (preg_match('/\b(frota|veiculos?|modelos?|comboios?|fabricante|eurotram|flexity|crrc|material circulante)\b/', $message)) {
        $query['topic'] = 'fleet';
        if (preg_match('/\b(quant[oa]s?|quantidade|unidades|capacidade|velocidade|lotacao)\b/', $message)) {
            $query['topic'] = 'unknown_fleet_spec';
        } elseif (preg_match('/\b(eurotram|flexity|crrc)\b/', $message, $match)) {
            $query['filter'] = $match[1];
        } elseif (preg_match('/\b(?:modelo|veiculo|comboio)\s+([a-z][a-z0-9-]{2,})\b/', $message, $match)
            && !in_array($match[1], ['existe', 'existem', 'tem', 'mais', 'esta', 'estao', 'metro', 'representa', 'usa', 'fabricado', 'registado', 'usado'], true)) {
            $query['filter'] = $match[1];
        }
    } elseif (preg_match('/\b(horarios?|frequencia|primeir[oa]\s+(?:servico|metro)|ultim[oa]\s+(?:servico|metro))\b/', $message)) {
        $query['topic'] = 'schedule';
        $query['any'] = preg_match('/\b(alguma|qualquer|uma)\s+linha\b/', $message) === 1;
    } elseif (preg_match('/\b(linhas?|percursos?|trajetos?|itinerarios?)\b/', $message)) {
        $query['topic'] = 'line';
    }

    if ($previous && $query['topic'] === 'schedule' && !$query['lines'] && !$query['any']
        && !preg_match('/\blinhas\b/', $message)) {
        $query['lines'] = $previous['lines'];
    }
    if ($previous && $query['topic'] === 'line' && $query['lines']
        && preg_match('/^e\s+(?:a\s+)?linha\b/', $message) && $previous['topic'] === 'schedule') {
        $query['topic'] = 'schedule';
    }
    return $query;
}

function chat_requests_private_data(string $message): bool
{
    return preg_match('/\b(?:dados (?:pessoais|privados|internos)|emails?|enderecos? pessoais?|'
        . 'palavras?-passe|passwords?|credenciais|contactos? (?:privados?|pessoais?|dos funcionarios)|'
        . 'salarios?|moradas?|utilizadores?|funcionarios?|mecanografico|segredos?|chaves? (?:api|privadas?))\b/', $message) === 1
        || filter_var($message, FILTER_VALIDATE_EMAIL) !== false;
}

function chat_public_records(array $query): array
{
    switch ($query['topic']) {
        case 'line':
        case 'schedule':
            $sql = 'SELECT linha, percurso, primeiro, ultimo, frequencia FROM horarios';
            $ids = array_map('strtoupper', array_slice($query['lines'], 0, 12));
            if ($ids) {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                return rows(q($sql . " WHERE linha IN ($placeholders) ORDER BY linha LIMIT ?",
                    str_repeat('s', count($ids)) . 'i', ...array_merge($ids, [12])));
            }
            return rows(q($sql . ' ORDER BY linha LIMIT ?', 'i', 12));
        case 'fleet':
            return rows(q("SELECT nome, fabricante, LEFT(descricao, 500) AS descricao FROM modelos
                WHERE ?='' OR LOCATE(?,nome)>0 OR LOCATE(?,fabricante)>0
                ORDER BY nome LIMIT ?", 'sssi', $query['filter'], $query['filter'], $query['filter'], 12));
        case 'news':
            if ($query['official']) {
                require_once __DIR__ . '/api_metro.php';
                $items = getRealTimeNews(30);
                $meta = $GLOBALS['realTimeNewsMeta'] ?? [];
                $records = [];
                foreach ($items as $item) {
                    $text = (string) ($item['titulo'] ?? '') . ' ' . (string) ($item['texto'] ?? '');
                    if ($query['filter'] !== '' && !str_contains(chat_normalize($text), $query['filter'])) {
                        continue;
                    }
                    $records[] = [
                        'titulo' => $item['titulo'], 'texto' => $item['texto'] ?? '',
                        'data' => !empty($item['timestamp']) ? date('Y-m-d H:i:s', (int) $item['timestamp']) : '',
                        'official' => true, 'stale' => !empty($meta['stale'])
                    ];
                    if (count($records) === 3) {
                        break;
                    }
                }
                return $records;
            }
            return rows(q("SELECT titulo, LEFT(texto, 360) AS texto, data FROM noticias
                WHERE ?='' OR LOCATE(?,titulo)>0 OR LOCATE(?,texto)>0
                ORDER BY data DESC,id DESC LIMIT ?", 'sssi', $query['filter'], $query['filter'], $query['filter'], 3));
    }
    return [];
}

function chat_missing_information(array $query): string
{
    return match ($query['topic']) {
        'fleet' => 'Não tenho informação sobre esse veículo no catálogo registado no portal.',
        'unknown_fleet_spec' => 'O catálogo não tem campos verificados para quantidades, lotação ou velocidade. Posso mostrar as fichas de frota registadas.',
        'line', 'schedule' => 'Não tenho percursos ou horários registados para a linha pedida.',
        'news' => $query['official'] ? 'Não encontrei publicações sobre esse assunto na fonte oficial disponível.'
            : 'Não encontrei notícias ou avisos no portal para o assunto pedido.',
        default => 'Não tenho informação registada para responder a essa pergunta. Podes perguntar por linhas, horários, frota ou notícias.'
    };
}

function chat_public_reply(array $query, array $records): string
{
    $items = [];
    $now = time();
    foreach ($records as $record) {
        switch ($query['topic']) {
            case 'line':
            case 'schedule':
                $line = '**Linha ' . $record['linha'] . '** · ' . $record['percurso'];
                if ($query['topic'] === 'schedule') {
                    $example = stripos($record['frequencia'], 'EXEMPLO') !== false;
                    $label = $example ? 'horário demonstrativo' : 'horário de referência, sem confirmação de atualidade';
                    $frequency = trim(str_ireplace('(EXEMPLO)', '', $record['frequencia']));
                    $nextDay = $record['ultimo'] < $record['primeiro'] ? ' do dia seguinte' : '';
                    $line .= ' · ' . $label . ': primeiro serviço às ' . substr($record['primeiro'], 0, 5)
                        . ' e último às ' . substr($record['ultimo'], 0, 5) . $nextDay
                        . ($frequency === '' ? '' : '. Frequência geral: ' . $frequency);
                }
                $items[] = $line;
                break;
            case 'fleet':
                $description = trim($record['descricao']);
                $provisional = stripos($description, 'Confirma e completa os dados técnicos');
                if ($provisional !== false) {
                    $description = rtrim(substr($description, 0, $provisional)) . ' Descrição preliminar, sem confirmação oficial.';
                }
                $items[] = '**' . $record['nome'] . '** · ' . $record['fabricante']
                    . ($description === '' ? '' : '. ' . $description);
                break;
            case 'news':
                $timestamp = strtotime($record['data']);
                $label = !empty($record['official']) ? 'RSS oficial' : 'Publicação do portal, sem confirmação oficial';
                if (preg_match('/\bnoticia de exemplo\b/', chat_normalize($record['texto']))) {
                    $label = 'Publicação demonstrativa do portal';
                }
                if (!empty($record['stale'])) {
                    $label .= '; cópia em cache';
                }
                if ($timestamp !== false && $now - $timestamp > 30 * 86400) {
                    $label .= '; arquivo';
                }
                $items[] = '**' . $record['titulo'] . '** · ' . $label . ' · '
                    . ($timestamp ? date('d/m/Y', $timestamp) : 'data desconhecida')
                    . ($record['texto'] === '' ? '' : '. ' . trim($record['texto']));
                break;
        }
    }
    $intro = match ($query['topic']) {
        'line' => 'Percursos registados no portal:',
        'schedule' => 'Horários registados no portal. Para confirmar a circulação, consulta os canais oficiais.',
        'fleet' => 'Catálogo registado no portal. As fichas são informativas e não confirmam o inventário atual.',
        'news' => 'Publicações disponíveis:',
        default => ''
    };
    // Cada registo ocupa uma única entrada, mesmo quando o conteúdo original inclui linhas vazias.
    return $intro . "\n\n- " . implode("\n- ", array_map(
        static fn($item) => preg_replace('/\s+/u', ' ', $item),
        $items
    ));
}

function chat_public_selection(string $reply, int $count): ?int
{
    $data = json_decode($reply, true, 4);
    $index = $data['index'] ?? null;
    return is_int($index) && $index >= 0 && $index < $count ? $index : null;
}

