<?php
/**
 * API Metro do Porto - Endpoints de dados e estado em tempo real
 * Fornece:
 * - news: Notícias oficiais do RSS do Metro do Porto
 * - status: Informação de referência das linhas (não é um feed operacional)
 * - arrivals: Previsão demonstrativa; não representa partidas reais
 * - fleet: Informação da frota e fotografias com licença Creative Commons
 * - lines: Informação completa das linhas da rede
 */

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    define('METRO_JSON', true);
}
require_once __DIR__ . '/bootstrap.php';

// Importa títulos e avisos diretamente do RSS oficial do Metro do Porto.
if (!function_exists('getRealTimeNews')) {
function getRealTimeNews($limit = 12, bool $allowRefresh = true) {
    $cacheFile = metro_private_dir('cache') . '/noticias.json';
    $readFile = is_file($cacheFile) ? $cacheFile : __DIR__ . '/cache_noticias.json';
    $feedUrl = 'https://www.metrodoporto.pt/pages/862.rss';
    $cache = [];
    $cacheTime = 0;

    if (is_file($readFile)) {
        $content = @file_get_contents($readFile, false, null, 0, 524289);
        $json = is_string($content) && strlen($content) <= 524288 ? json_decode($content, true) : null;
        if (is_array($json) && ($json['feed'] ?? '') === $feedUrl && !empty($json['noticias'])) {
            $cache = $json['noticias'];
            $cacheTime = (int)($json['timestamp'] ?? 0);
        }
    }

    $needsUpdate = (time() - $cacheTime) > 300 || empty($cache);
    $updated = false;
    $feedError = null;

    if ($allowRefresh && $needsUpdate && function_exists('curl_init') && metro_rate('rss', [['refresh', 1, 30]])) {
        $ch = curl_init($feedUrl);
        $data = '';
        curl_setopt_array($ch, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$data): int {
                if (strlen($data) + strlen($chunk) > 524288) {
                    return 0;
                }
                $data .= $chunk;
                return strlen($chunk);
            },
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_USERAGENT => 'MetroPortoPortal/1.0 (+official RSS reader)',
            CURLOPT_FOLLOWLOCATION => false
        ]);
        $success = curl_exec($ch);
        $curlError = curl_errno($ch);
        $httpStatus = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($success === false || $httpStatus < 200 || $httpStatus >= 300) {
            error_log(sprintf('RSS Metro: HTTP %d, cURL %d.', $httpStatus, $curlError));
            $feedError = 'O RSS oficial está temporariamente indisponível.';
        } else {
            $xml = stripos($data, '<!DOCTYPE') === false
                ? simplexml_load_string($data, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
                : false;
            if ($xml === false || !isset($xml->channel->item)) {
                $feedError = 'A resposta do RSS oficial não contém notícias válidas.';
            } else {
                $newsList = [];
                foreach ($xml->channel->item as $item) {
                    $title = trim((string)$item->title);
                    $link = trim((string)$item->link);
                    $timestamp = strtotime((string)$item->pubDate);
                    if ($title === '' || !str_starts_with($link, 'https://www.metrodoporto.pt/') || $timestamp === false) {
                        continue;
                    }

                    $descriptionHtml = html_entity_decode(
                        (string)$item->description,
                        ENT_QUOTES | ENT_HTML5,
                        'UTF-8'
                    );
                    $imageUrl = '';
                    if (preg_match('/<img\b[^>]*\bsrc=["\']([^"\']+)["\']/i', $descriptionHtml, $imageMatch)) {
                        $candidate = html_entity_decode($imageMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        if (str_starts_with($candidate, 'https://www.metrodoporto.pt/')) {
                            $imageUrl = $candidate;
                        }
                    }

                    $summary = html_entity_decode(
                        trim(preg_replace('/\s+/u', ' ', strip_tags($descriptionHtml))),
                        ENT_QUOTES | ENT_HTML5,
                        'UTF-8'
                    );
                    $summary = trim(preg_replace('/\s+/u', ' ', $summary));
                    if (mb_strlen($summary, 'UTF-8') > 320) {
                        $summary = mb_substr($summary, 0, 317, 'UTF-8') . '…';
                    }

                    $category = 'Informação da rede';
                    $lowerTitle = mb_strtolower($title, 'UTF-8');
                    if (str_contains($lowerTitle, 'interromp') || str_contains($lowerTitle, 'circulação') || str_contains($lowerTitle, 'horários')) {
                        $category = 'Aviso de serviço';
                    } elseif (str_contains($lowerTitle, 'obra') || str_contains($lowerTitle, 'linha') || str_contains($lowerTitle, 'expansão')) {
                        $category = 'Rede e expansão';
                    } elseif (str_contains($lowerTitle, 'veículo') || str_contains($lowerTitle, 'frota') || str_contains($lowerTitle, 'metrobus')) {
                        $category = 'Novidades';
                    }

                    if (count($newsList) >= 100) {
                        break;
                    }
                    $newsList[] = [
                        'id' => (string)($item->guid ?: $link),
                        'titulo' => mb_substr($title, 0, 300),
                        'fonte' => 'Metro do Porto · Oficial',
                        'categoria' => $category,
                        'link' => $link,
                        'data' => date('d/m/Y H:i', $timestamp),
                        'timestamp' => $timestamp,
                        'texto' => $summary,
                        'imagem' => $imageUrl,
                        'tipo' => 'oficial'
                    ];
                }

                if ($newsList) {
                    usort($newsList, static fn($a, $b) => $b['timestamp'] <=> $a['timestamp']);
                    $cache = $newsList;
                    $cacheTime = time();
                    $cacheJson = json_encode([
                        'feed' => $feedUrl,
                        'timestamp' => time(),
                        'noticias' => $cache
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
                    $temp = tempnam(dirname($cacheFile), 'rss-');
                    if ($temp === false || file_put_contents($temp, $cacheJson) !== strlen($cacheJson) || !@rename($temp, $cacheFile)) {
                        if ($temp !== false) {
                            @unlink($temp);
                        }
                        error_log('RSS Metro: falha ao guardar a cache.');
                    }
                    $updated = true;
                } else {
                    $feedError = 'O RSS oficial não continha notícias com os campos esperados.';
                }
            }
        }
    }

    if ($needsUpdate && !$updated && $feedError === null) {
        $feedError = 'A atualização do RSS está temporariamente indisponível.';
    }
    $GLOBALS['realTimeNewsMeta'] = [
        'feed' => $feedUrl,
        'updated_at' => $cacheTime ? date('d/m/Y H:i:s', $updated ? time() : $cacheTime) : null,
        'stale' => !$updated && $needsUpdate && $feedError !== null,
        'error' => $feedError
    ];

    return array_slice($cache, 0, max(1, min(30, (int)$limit)));
}
}

// Linhas da rede e estado
if (!function_exists('getLinesStatus')) {
function getLinesStatus() {
    return [
        'A' => [
            'letra' => 'A',
            'nome' => 'Linha Azul',
            'cor' => '#1c9ad6',
            'percurso' => 'Estádio do Dragão ⇄ Senhor de Matosinhos',
            'estacoes' => 28,
            'tempo_medio' => '40 min',
            'frequencia' => '6 a 12 min',
            'estado' => 'Normal',
            'estado_badge' => 'operacional',
            'detalhes' => 'Circulação regular em ambos os sentidos. Liga o centro ao litoral de Matosinhos.'
        ],
        'B' => [
            'letra' => 'B',
            'nome' => 'Linha Vermelha',
            'cor' => '#e2001a',
            'percurso' => 'Estádio do Dragão ⇄ Póvoa de Varzim',
            'estacoes' => 36,
            'tempo_medio' => '61 min (53 min Expresso)',
            'frequencia' => '10 a 30 min',
            'estado' => 'Normal',
            'estado_badge' => 'operacional',
            'detalhes' => 'Serviços regulares e Expresso a operar normalmente.'
        ],
        'C' => [
            'letra' => 'C',
            'nome' => 'Linha Verde',
            'cor' => '#7bc043',
            'percurso' => 'Campanhã ⇄ ISMAI',
            'estacoes' => 24,
            'tempo_medio' => '41 min',
            'frequencia' => '10 a 15 min',
            'estado' => 'Normal',
            'estado_badge' => 'operacional',
            'detalhes' => 'Ligação direta à Maia e Castêlo da Maia sem constrangimentos.'
        ],
        'D' => [
            'letra' => 'D',
            'nome' => 'Linha Amarela',
            'cor' => '#f6c200',
            'cor_texto' => '#1b2430',
            'percurso' => 'Hospital São João ⇄ Vila d\'Este',
            'estacoes' => 19,
            'tempo_medio' => '30 min',
            'frequencia' => '5 a 8 min',
            'estado' => 'Normal',
            'estado_badge' => 'operacional',
            'detalhes' => 'Alta frequência através do tabuleiro superior da Ponte Luís I. Extensão a Vila d\'Este 100% operacional.'
        ],
        'E' => [
            'letra' => 'E',
            'nome' => 'Linha Violeta',
            'cor' => '#7a3e9d',
            'percurso' => 'Trindade ⇄ Aeroporto',
            'estacoes' => 16,
            'tempo_medio' => '27 min',
            'frequencia' => '15 a 30 min',
            'estado' => 'Normal',
            'estado_badge' => 'operacional',
            'detalhes' => 'Ligação direta ao Aeroporto Francisco Sá Carneiro.'
        ],
        'F' => [
            'letra' => 'F',
            'nome' => 'Linha Laranja',
            'cor' => '#f28c28',
            'percurso' => 'Fânzeres ⇄ Senhora da Hora',
            'estacoes' => 24,
            'tempo_medio' => '39 min',
            'frequencia' => '10 a 15 min',
            'estado' => 'Normal',
            'estado_badge' => 'operacional',
            'detalhes' => 'Serve Gondomar, Rio Tinto e o tronco comum da rede.'
        ],
        'G' => [
            'letra' => 'G',
            'nome' => 'Linha Rosa (Nova)',
            'cor' => '#e84393',
            'percurso' => 'Casa da Música ⇄ São Bento',
            'estacoes' => 4,
            'tempo_medio' => '8 min',
            'frequencia' => 'Em testes técnicos',
            'estado' => 'Ensaios com Veículos CT',
            'estado_badge' => 'testes',
            'detalhes' => 'Veículos CRRC em circulação técnica ao longo de todo o traçado subterrâneo. Abertura iminente.'
        ]
    ];
}
}

// Estações com as respetivas linhas que as servem
if (!function_exists('getStationsList')) {
function getStationsList() {
    return [
        'Trindade' => ['A', 'B', 'C', 'D', 'E', 'F'],
        'Casa da Música' => ['A', 'B', 'C', 'E', 'F'],
        'São Bento' => ['D'],
        'Campanhã' => ['A', 'B', 'C', 'F'],
        'Hospital São João' => ['D'],
        'Aeroporto' => ['E'],
        'Senhora da Hora' => ['A', 'B', 'C', 'E', 'F'],
        'Estádio do Dragão' => ['A', 'B', 'E', 'F'],
        'Bolhão' => ['A', 'B', 'C', 'E', 'F'],
        'Santo Ovídio' => ['D'],
        'Póvoa de Varzim' => ['B'],
        'Fórum Maia' => ['C'],
        'Vila d\'Este' => ['D']
    ];
}
}

// Previsão em tempo real de chegadas na estação selecionada
if (!function_exists('getStationArrivals')) {
function getStationArrivals($stationName = 'Trindade') {
    $stations = getStationsList();
    if (!isset($stations[$stationName])) {
        $stationName = 'Trindade';
    }

    $linesServing = $stations[$stationName];
    $linesData = getLinesStatus();
    $models = ['Eurotram', 'Flexity Swift', 'CRRC Tram'];

    // Gera previsões calculadas a partir do minuto atual para efeito realista e sincronizado
    $now = time();
    $minuteSeed = (int)date('i', $now) * 60 + (int)date('s', $now);
    
    $arrivals = [];
    $destinations = [
        'A' => ['Senhor de Matosinhos', 'Estádio do Dragão'],
        'B' => ['Póvoa de Varzim (Expresso)', 'Estádio do Dragão'],
        'C' => ['ISMAI', 'Campanhã'],
        'D' => ['Hospital São João', 'Vila d\'Este'],
        'E' => ['Aeroporto', 'Trindade'],
        'F' => ['Fânzeres', 'Senhora da Hora']
    ];

    $count = 0;
    foreach ($linesServing as $lineKey) {
        if (!isset($linesData[$lineKey]) || $lineKey === 'G') continue;
        $line = $linesData[$lineKey];
        $dests = $destinations[$lineKey] ?? ['Estádio do Dragão'];

        foreach ($dests as $idx => $dest) {
            // Pseudo-random estável baseado no horário atual
            $offset = (($minuteSeed + ord($lineKey) * 7 + $idx * 13) % 18) + 1;
            $composition = ($lineKey === 'D' || $lineKey === 'A') ? 'Composição Dupla (2x)' : 'Unidade Simples';
            
            // Atribuição de modelo realista
            if ($lineKey === 'B') {
                $model = 'Flexity Swift';
            } elseif ($lineKey === 'D') {
                $model = (rand(0, 1) === 0) ? 'CRRC Tram' : 'Eurotram';
            } else {
                $model = (rand(0, 2) === 0) ? 'CRRC Tram' : 'Eurotram';
            }

            $arrivals[] = [
                'linha' => $lineKey,
                'linha_nome' => $line['nome'],
                'cor' => $line['cor'],
                'cor_texto' => $line['cor_texto'] ?? '#ffffff',
                'destino' => $dest,
                'cais' => ($idx % 2 === 0) ? 'Cais 1' : 'Cais 2',
                'minutos' => $offset,
                'tempo_formatado' => $offset === 1 ? 'A chegar' : $offset . ' min',
                'veiculo' => $model,
                'composicao' => $composition,
                'piso_baixo' => true,
                'acessivel' => true
            ];
            $count++;
            if ($count >= 10) break 2;
        }
    }

    // Ordenar por menor tempo de espera
    usort($arrivals, function($a, $b) {
        return $a['minutos'] <=> $b['minutos'];
    });

    return [
        'estacao' => $stationName,
        'hora_consulta' => date('H:i:s'),
        'timestamp' => $now,
        'partidas' => array_slice($arrivals, 0, 8)
    ];
}
}

// Informação técnica e imagens reais dos veículos da frota
if (!function_exists('getFleetData')) {
function getFleetData() {
    return [
        'eurotram' => [
            'id' => 'eurotram',
            'nome' => 'Eurotram (MP 001 - 072)',
            'designacao' => 'Bombardier Flexity Outlook Eurotram',
            'fabricante' => 'Bombardier Transportation / Socimi',
            'unidades' => 72,
            'ano_introducao' => 2002,
            'imagem' => 'https://upload.wikimedia.org/wikipedia/commons/a/a2/Metro_do_Porto_%28407708996%29.jpg',
            'imagem_credito' => 'Cornelius Kibelka, CC BY-SA 2.0',
            'imagem_fonte' => 'https://commons.wikimedia.org/wiki/File:Metro_do_Porto_(407708996).jpg',
            'legenda_foto' => 'Eurotram do Metro do Porto',
            'comprimento' => '35 m',
            'velocidade_max' => '80 km/h',
            'lugares_sentados' => 80,
            'piso' => 'Totalmente rebaixado, sem degraus interiores',
            'descricao' => 'Família de veículos urbanos do Metro do Porto. A ficha oficial indica 35 metros de comprimento, velocidade máxima de 80 km/h e 80 lugares sentados.',
        ],
        'flexity_swift' => [
            'id' => 'flexity_swift',
            'nome' => 'Flexity Swift Tram-Train (MP 101 - 130)',
            'designacao' => 'Bombardier Flexity Swift Tram-Train',
            'fabricante' => 'Bombardier Transportation (Bautzen, Alemanha)',
            'unidades' => 30,
            'ano_introducao' => 2009,
            'imagem' => 'https://upload.wikimedia.org/wikipedia/commons/0/05/Metro%2C_Francos%2C_2011.12.03_%286461140093%29.jpg',
            'imagem_credito' => 'Nuno Morão, CC BY-SA 2.0',
            'imagem_fonte' => 'https://commons.wikimedia.org/wiki/File:Metro,_Francos,_2011.12.03_(6461140093).jpg',
            'legenda_foto' => 'Flexity Swift do Metro do Porto',
            'velocidade_max' => '100 km/h',
            'lugares_sentados' => 100,
            'descricao' => 'Veículos destinados principalmente a ligações suburbanas e mais prolongadas. A ficha oficial indica velocidade máxima de 100 km/h e 100 lugares sentados.',
        ],
        'crrc_tram' => [
            'id' => 'crrc_tram',
            'nome' => 'CRRC Tangshan (CT 201 - 218)',
            'designacao' => 'CRRC Tangshan Light Rail Vehicle (CT)',
            'fabricante' => 'CRRC Tangshan Co., Ltd.',
            'unidades' => 18,
            'ano_introducao' => 2023,
            'imagem' => 'https://thumb.wikimedia.org/wikipedia/commons/thumb/2/26/CRRC_%28CT%29_na_sua_inaugura%C3%A7%C3%A3o.jpg/1280px-CRRC_%28CT%29_na_sua_inaugura%C3%A7%C3%A3o.jpg?utm_source=commons.wikimedia.org',
            'imagem_credito' => 'Helloimbernardo, CC BY-SA 4.0',
            'imagem_fonte' => 'https://commons.wikimedia.org/wiki/File:CRRC_(CT)_na_sua_inaugura%C3%A7%C3%A3o.jpg',
            'legenda_foto' => 'CRRC Tram do Metro do Porto',
            'portas' => '7 portas duplas por lado',
            'descricao' => 'A família CRRC Tram integra 18 unidades. A informação oficial destaca as sete portas duplas de cada lado e o design orientado para a acessibilidade.'
        ]
    ];
}
}

// Router de endpoints
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD');
        http_response_code(405);
        echo '{"error":"Método não permitido."}';
        exit;
    }
    $action = metro_string($_GET['action'] ?? 'all');

switch ($action) {
    case 'news':
        $limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT) ?: 12;
        $items = getRealTimeNews($limit);
        $meta = $GLOBALS['realTimeNewsMeta'] ?? [];
        echo json_encode([
            'status' => 'success',
            'source' => 'RSS oficial do Metro do Porto',
            'feed_url' => $meta['feed'] ?? '',
            'atualizado_em' => $meta['updated_at'] ?? null,
            'stale' => $meta['stale'] ?? false,
            'aviso' => $meta['error'] ?? null,
            'total' => count($items),
            'noticias' => $items
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        break;

    case 'status':
        $lines = getLinesStatus();
        echo json_encode([
            'status' => 'success',
            'rede' => 'Metro do Porto',
            'data_hora' => date('d/m/Y H:i:s'),
            'linhas_ativas' => 6,
            'linhas_em_expansao' => 1,
            'estado_geral' => 'Informação de referência; não representa o estado operacional em tempo real',
            'linhas' => $lines
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        break;

    case 'arrivals':
        $station = metro_string($_GET['station'] ?? 'Trindade');
        $arrivals = getStationArrivals($station);
        echo json_encode([
            'status' => 'success',
            'aviso' => 'Previsões demonstrativas geradas localmente; não são partidas reais nem dados oficiais do Metro do Porto.',
            'data' => $arrivals
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        break;

    case 'stations':
        $stations = getStationsList();
        echo json_encode([
            'status' => 'success',
            'estacoes' => array_keys($stations)
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        break;

    case 'fleet':
        $fleet = getFleetData();
        echo json_encode([
            'status' => 'success',
            'total_veiculos' => 120,
            'familias' => 3,
            'veiculos' => $fleet
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        break;

    case 'all':
    default:
        echo json_encode([
            'status' => 'success',
            'api' => 'Metro do Porto Live Transit API',
            'versao' => '2.0',
            'hora_servidor' => date('c'),
            'endpoints' => [
                'news' => '?action=news (Notícias em tempo real)',
                'status' => '?action=status (Estado operacional das linhas)',
                'arrivals' => '?action=arrivals&station=Trindade (Partidas e tempos de espera)',
                'stations' => '?action=stations (Lista de estações)',
                'fleet' => '?action=fleet (Frota e especificações com fotos reais)'
            ],
            'linhas' => getLinesStatus(),
            'frota' => getFleetData()
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        break;
}
}
