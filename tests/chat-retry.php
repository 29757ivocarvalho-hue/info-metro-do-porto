<?php
require __DIR__ . '/../gemini.php';
require __DIR__ . '/../chat_reference.php';

function chat_test_check(bool $passed, string $label): void
{
    if (!$passed) {
        fwrite(STDERR, "Falhou: $label\n");
        exit(1);
    }
    echo "OK $label\n";
}

$unavailable = ['category' => 'provider_unavailable', 'status' => 503];
$success = ['category' => 'ok', 'status' => 200];
$calls = [];
$result = gemini_generate_with_retry(
    static function (int $timeout) use (&$calls, $unavailable, $success): array {
        $calls[] = $timeout;
        return count($calls) === 1 ? $unavailable : $success;
    },
    static fn() => true
);
chat_test_check($calls === [10000, 9000] && $result === $success, 'uma única repetição após 503');

foreach ([$unavailable + ['retry_after' => 30], ['category' => 'quota', 'status' => 429]] as $refused) {
    $calls = 0;
    $result = gemini_generate_with_retry(static function () use (&$calls, $refused) {
        $calls++;
        return $refused;
    }, static fn() => true);
    chat_test_check($calls === 1 && $result === $refused, 'respeita HTTP ' . $refused['status'] . ' e espera do provedor');
}

$calls = 0;
$result = gemini_generate_with_retry(static function () use (&$calls, $unavailable) {
    $calls++;
    return $unavailable;
}, static fn() => false);
chat_test_check($calls === 1 && $result === $unavailable, 'repetição depende do limite global');

$schedules = [['linha' => 'D', 'percurso' => 'Hospital S. João ⇄ Santo Ovídio', 'primeiro' => '06:00:00',
    'ultimo' => '01:00:00', 'frequencia' => '6-15 min (EXEMPLO)']];
$greeting = chat_public_question('olá!');
$line = chat_public_reply(chat_public_question('horário da linha D'), $schedules);
chat_test_check($greeting['topic'] === 'greeting', 'reconhece saudação');
chat_test_check(chat_normalize("ola\u{0301} e serviço") === 'ola e servico', 'acentos portugueses e Unicode decomposto');
chat_test_check(str_contains($line ?? '', 'Santo Ovídio') && str_contains($line ?? '', 'demonstrativo'), 'referência local para a linha D');
chat_test_check(chat_public_question('qual o nome do maquinista')['topic'] === 'unknown', 'consulta fora do contexto público');
chat_test_check(chat_public_question('linha E')['lines'] === ['e'], 'linha E é reconhecida');
chat_test_check(chat_public_question('linhas A e B')['lines'] === ['a','b'], 'consulta de duas linhas');
chat_test_check(chat_public_question('e o horário?', chat_public_question('linha D'))['lines'] === ['d'], 'continuação mantém a linha');
chat_test_check(chat_requests_private_data('emails pessoais da equipa'), 'dados pessoais encaminhados para resposta local');
chat_test_check(chat_public_question('quais os horários de alguma linha')['any'], 'pedido de exemplo seleciona uma linha');
chat_test_check(chat_public_question('qual a velocidade do Eurotram')['topic'] === 'unknown_fleet_spec', 'campos sem informação verificada');
chat_test_check(chat_public_selection('{"index":1,"reply":"dado inventado"}', 2) === 1
    && chat_public_selection('{"index":2}', 2) === null
    && chat_public_selection('{"index":"1"}', 2) === null, 'aceita apenas referências válidas');
$oldNews = chat_public_reply(chat_public_question('notícias oficiais'), [[
    'titulo'=>'Aviso de teste', 'texto'=>'Texto público', 'data'=>'2020-01-01 10:00:00', 'official'=>true, 'stale'=>true
]]);
chat_test_check(str_contains($oldNews, 'RSS oficial') && str_contains($oldNews, 'cópia em cache')
    && str_contains($oldNews, 'arquivo'), 'etiquetas de fonte, cache e arquivo');
