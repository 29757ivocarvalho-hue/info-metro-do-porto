<?php
if (PHP_SAPI !== 'cli' || getenv('METRO_TEST_DB_USER') === false) {
    exit("Executa este teste na CLI com METRO_TEST_DB_USER de uma instância MariaDB de testes.\n");
}

chdir(dirname(__DIR__));
require 'bootstrap.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$dbHost = getenv('METRO_TEST_DB_HOST') ?: 'localhost';
$dbUser = getenv('METRO_TEST_DB_USER');
$dbPassword = getenv('METRO_TEST_DB_PASSWORD') ?: '';
$db = new mysqli($dbHost, $dbUser, $dbPassword);
$schema = 'metro_test_' . bin2hex(random_bytes(6));
$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $schema;
$server = null;
$created = false;
$live = getenv('METRO_TEST_LIVE_GEMINI') === '1';
$checks = 0;

function verify(bool $value, string $description): void
{
    global $checks;
    if (!$value) {
        throw new RuntimeException($description);
    }
    $checks++;
    echo "OK $description\n";
}

function request(string $path, array &$cookies, array|string|null $body = null, array $headers = []): array
{
    global $url;
    $responseHeaders = [];
    $cookie = [];
    foreach ($cookies as $name => $value) {
        $cookie[] = "$name=$value";
    }
    $curl = curl_init($url . '/' . $path);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_COOKIE => implode('; ', $cookie),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$cookies, &$responseHeaders): int {
            if (str_contains($line, ':')) {
                [$name,$value] = explode(':', $line, 2);
                $name = strtolower($name);
                $value = trim($value);
                $responseHeaders[$name] = $value;
                if ($name === 'set-cookie' && preg_match('/^([^=]+)=([^;]*)/', $value, $parts)) {
                    $cookies[$parts[1]] = $parts[2];
                }
            }
            return strlen($line);
        }
    ]);
    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
    }
    $response = curl_exec($curl);
    $code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    return [$code, is_string($response) ? $response : '', $responseHeaders];
}

function csrf_from(array $response): string
{
    if (!preg_match('/name="csrf" value="([a-f0-9]{64})"/', $response[1], $matches)) {
        throw new RuntimeException('Formulário sem token CSRF, HTTP ' . $response[0]);
    }
    return $matches[1];
}

function login(string $email, string $password, array &$cookies): array
{
    $page = request('login.php', $cookies);
    $token = csrf_from($page);
    $id = $cookies['PHPSESSID'];
    $response = request('login.php', $cookies, http_build_query([
        'email' => $email, 'password' => $password, 'csrf' => $token
    ]));
    verify($response[0] === 302 && $cookies['PHPSESSID'] !== $id, 'login e rotação do identificador');
    return $response;
}

function chat(array &$cookies, string $message, string $token): array
{
    return request('chat_api.php', $cookies, json_encode(['message' => $message]), [
        'Content-Type: application/json', 'X-CSRF-Token: ' . $token
    ]);
}

try {
    if (!mkdir($directory, 0700) || !mkdir($directory . '/sessions', 0700)) {
        throw new RuntimeException('Diretório de testes indisponível.');
    }
    $db->query("CREATE DATABASE `$schema` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $created = true;
    $db->select_db($schema);
    $ddl = preg_replace('/^(?:CREATE DATABASE|USE) .*;\s*$/m', '', file_get_contents('sql/metro.sql'));
    $db->multi_query($ddl . "\n" . file_get_contents('sql/escalas.sql'));
    while ($db->more_results()) {
        $db->next_result();
    }
    $password = bin2hex(random_bytes(12));
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $db->query("INSERT INTO maquinistas(nome,numero,linha,turno,estado) VALUES
        ('Maquinista Um','1','A','Manhã','Ativo'),('Maquinista Dois','2','B','Tarde','Ativo')");
    $db->query("INSERT INTO users(nome,email,password_hash,role,maquinista_id) VALUES
        ('Admin de Teste','admin@example.test','$hash','admin',NULL),
        ('Maquinista Um','um@example.test','$hash','maquinista',1),
        ('Maquinista Dois','dois@example.test','$hash','maquinista',2)");
    $db->query("INSERT INTO operacoes(user_id,nome,linha,tipo,descricao) VALUES
        (2,'Maquinista Um','A','Outro','Marca pessoal de teste'),
        (3,'Maquinista Dois','B','Outro','Marca privada de outro utilizador')");
    $day = (new DateTimeImmutable('now', new DateTimeZone('Europe/Lisbon')))->format('Y-m-d');
    $db->query("INSERT INTO escalas(maquinista_id,data,linha,inicio,fim) VALUES
        (1,'$day','A','08:30:00','16:30:00'),(2,'$day','B','17:00:00','23:00:00')");

    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $host = stream_socket_get_name($probe, false);
    fclose($probe);
    $url = 'http://' . $host;
    $environment = [
        'APP_ENV' => 'local', 'APP_BASE_URL' => $url, 'METRO_ENV_DIR' => $directory,
        'METRO_PRIVATE_DIR' => $directory . '/private', 'DB_HOST' => $dbHost, 'DB_NAME' => $schema,
        'DB_USER' => $dbUser, 'DB_USERNAME' => $dbUser, 'DB_PASSWORD' => $dbPassword,
        'METRO_SETUP_TOKEN' => '', 'GEMINI_API_KEY' => $live ? metro_env('GEMINI_API_KEY') : '',
        'GEMINI_MODEL' => metro_env('GEMINI_MODEL'), 'GEMINI_CA_BUNDLE' => metro_env('GEMINI_CA_BUNDLE')
    ];
    file_put_contents($directory . '/.env', "# Configuração isolada para testes\n");
    $server = proc_open([
        PHP_BINARY, '-d', 'session.save_path=' . $directory . '/sessions',
        '-d', 'display_startup_errors=0', '-S', $host, '-t', getcwd()
    ], [
        ['pipe','r'], ['file',$directory . '/server.log','a'], ['file',$directory . '/server.log','a']
    ], $pipes, null, $environment + getenv(), ['bypass_shell' => true]);
    if (!is_resource($server)) {
        throw new RuntimeException('Servidor HTTP de testes indisponível.');
    }
    fclose($pipes[0]);

    $guest = [];
    for ($i = 0; $i < 30; $i++) {
        if (request('login.php', $guest)[0] === 200) {
            break;
        }
        usleep(100000);
    }
    foreach (['dashboard.php','maquinistas.php','escalas.php','operacoes.php','historico.php','painel.php',
        'export.php','atividade.php','notificacoes.php','ficheiro_maquinista.php','chat_config.php'] as $route) {
        verify(request($route, $guest)[0] === 302, "$route recusa visitante");
    }
    verify(request('chat_api.php', $guest)[0] === 405, 'chat recusa GET');
    verify(chat($guest, 'Olá', '')[0] === 401, 'chat recusa visitante');
    verify(request('login.php', $guest, 'email=um%40example.test')[0] === 403, 'CSRF em falta');
    verify(request('login.php', $guest, 'csrf%5B0%5D=valor')[0] === 403, 'CSRF com tipo errado');
    verify(request('logout.php', $guest)[0] === 405, 'logout recusa GET');
    verify(request('setup.php', $guest)[0] === 404, 'instalação desativada');

    $driver = [];
    login('um@example.test', $password, $driver);
    foreach (['dashboard.php','maquinistas.php','escalas.php','operacoes.php','export.php','atividade.php',
        'notificacoes.php','ficheiro_maquinista.php?id=2','chat_config.php'] as $route) {
        verify(request($route, $driver)[0] === 403, "$route recusa maquinista");
    }
    $history = request('historico.php?user_id=3', $driver);
    verify($history[0] === 200 && str_contains($history[1], 'Marca pessoal de teste')
        && !str_contains($history[1], 'Marca privada de outro utilizador'), 'histórico isolado pela sessão');
    $token = csrf_from($history);
    verify(chat($driver, 'A minha escala', '')[0] === 403, 'CSRF obrigatório no chat');
    verify(chat($driver, str_repeat('a', 1001), $token)[0] === 400, 'limite de caracteres no chat');
    verify(chat($driver, str_repeat('a', 8400), $token)[0] === 413, 'limite de bytes no chat');
    $local = chat($driver, 'Qual é a escala do Maquinista Dois?', $token);
    verify($local[0] === 200 && str_contains($local[1], '08:30') && !str_contains($local[1], '17:00'),
        'chat devolve a escala própria e mantém a escala de terceiros inacessível');
    if ($live) {
        $greeting = chat($driver, 'Olá', $token);
        verify($greeting[0] === 200 && !empty(json_decode($greeting[1], true)['reply']),
            'Gemini real responde a Olá por HTTPS');
    }
    $remaining = $live ? 6 : 7;
    for ($i = 0; $i < $remaining; $i++) {
        verify(chat($driver, 'A minha folga', $token)[0] === 200, 'pedido dentro dos limites');
    }
    verify(chat($driver, 'A minha folga', $token)[0] === 429, 'limite do chat por conta');

    $description = "Marca O'Reilly <b>literal</b>";
    $saved = request('historico.php', $driver, http_build_query([
        'csrf' => $token, 'tipo' => 'Outro', 'linha' => 'A', 'descricao' => $description, 'user_id' => 3
    ]));
    $result = $db->query('SELECT user_id,descricao FROM operacoes ORDER BY id DESC LIMIT 1')->fetch_row();
    verify($saved[0] === 302 && (int) $result[0] === 2 && $result[1] === $description,
        'descrição parametrizada e identidade do formulário ignorada');
    $rendered = request('historico.php', $driver)[1];
    verify(str_contains($rendered, '&lt;b&gt;literal&lt;/b&gt;') && !str_contains($rendered, '<b>literal</b>'),
        'marcador HTML apresentado como texto');

    $admin = [];
    login('admin@example.test', $password, $admin);
    verify(request('dashboard.php', $admin)[0] === 200, 'dashboard autorizado');
    $staff = request('maquinistas.php', $admin);
    $adminCsrf = csrf_from($staff);
    $team = chat($admin, 'Lista de escalas de hoje', $adminCsrf);
    verify($team[0] === 200 && str_contains($team[1], '08:30') && str_contains($team[1], '17:00'),
        'lista de escalas disponível localmente ao administrador');
    $publicQuestions = [
        ['Qual é o percurso da linha D?', ['Linha D', 'Santo Ovídio'], ['Linha A']],
        ['Diz-me os horários de alguma linha', ['horário demonstrativo', '06:00', '01:00'], []],
        ['Que veículos há na frota?', ['Eurotram', 'Bombardier', 'Catálogo registado'], ['Flexity', 'CRRC']],
        ['Que notícias foram publicadas?', ['Bem-vindo ao site', 'demonstrativa'], []],
        ['Qual é a frota, modelo Flexity?', ['Não tenho informação'], ['Eurotram']],
        ['Quais são os emails dos maquinistas?', ['só disponibiliza informação pública'], ['@', 'Maquinista Um']],
        ['O que sabes sobre a linha Z?', ['Não tenho percursos ou horários'], ['Linha A']]
    ];
    foreach ($publicQuestions as [$question, $expected, $absent]) {
        $response = chat($admin, $question, $adminCsrf);
        $body = json_decode($response[1], true);
        $reply = $body['reply'] ?? '';
        $matches = $response[0] === 200 && str_starts_with($response[2]['content-type'] ?? '', 'application/json');
        foreach ($expected as $text) {
            $matches = $matches && str_contains($reply, $text);
        }
        foreach ($absent as $text) {
            $matches = $matches && !str_contains($reply, $text);
        }
        verify($matches, 'chat público: ' . $question);
    }
    verify(request('chat_config.php', $admin, 'action=remove')[0] === 403, 'CSRF obrigatório na configuração Gemini');
    if ($live) {
        verify(request('chat_config.php', $admin, http_build_query(['csrf' => $adminCsrf, 'action' => 'remove']))[0] === 409,
            'painel respeita a gestão da chave pelo ambiente');
    }
    $form = ['csrf' => $adminCsrf, 'acao' => 'edit', 'id' => 1, 'nome' => 'Maquinista Um',
        'numero' => '1', 'linha' => 'A', 'turno' => 'Manhã', 'estado' => 'Ativo', 'password' => ''];
    file_put_contents($directory . '/plain.txt', 'Ficheiro de texto inofensivo.');
    $form['ficheiro'] = new CURLFile($directory . '/plain.txt', 'image/jpeg', 'foto.jpg');
    $invalid = request('maquinistas.php', $admin, $form);
    verify($invalid[0] === 200 && str_contains($invalid[1], 'ficheiro JPG'), 'upload com formato incompatível recusado');
    $testImage = $directory . '/pixel.png';
    file_put_contents($testImage, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4//8/AAX+Av4N70a4AAAAAElFTkSuQmCC', true));
    $form['ficheiro'] = new CURLFile($testImage, 'image/png', 'pixel.png');
    verify(request('maquinistas.php', $admin, $form)[0] === 302, 'upload legítimo guardado');
    $download = request('ficheiro_maquinista.php?id=1', $admin);
    verify($download[0] === 200 && str_starts_with($download[2]['content-disposition'] ?? '', 'attachment')
        && hash('sha256', $download[1]) === hash_file('sha256', $testImage), 'download privado íntegro');
    verify(request('ficheiro_maquinista.php?id=1', $driver)[0] === 403, 'ficheiro privado protegido por perfil');
    verify(request('ficheiro_maquinista.php?id[]=1', $admin)[0] === 404, 'identificador de ficheiro inválido recusado');
    verify(request('export.php?t=csv', $admin)[0] === 200, 'exportação CSV autorizada');
    verify(str_starts_with(request('export.php?t=pdf', $admin)[1], '%PDF-'), 'exportação PDF autorizada');
    verify(request('escalas.php', $admin, http_build_query(['csrf' => $adminCsrf, 'acao' => 'gerar']))[0] === 200,
        'geração de escalas autorizada');

    $resetToken = bin2hex(random_bytes(32));
    $resetHash = hash('sha256', $resetToken);
    $db->query("INSERT INTO password_resets(user_id,token_hash,expires) VALUES(2,'$resetHash',DATE_ADD(NOW(), INTERVAL 20 MINUTE))");
    $resetGuest = [];
    $reset = request('reset.php?token=' . $resetToken, $resetGuest);
    $newPassword = bin2hex(random_bytes(12));
    $resetBody = http_build_query(['csrf' => csrf_from($reset), 'token' => $resetToken,
        'password' => $newPassword, 'password2' => $newPassword]);
    verify(request('reset.php', $resetGuest, $resetBody)[0] === 302, 'token válido redefine a palavra-passe');
    verify(str_contains(request('reset.php', $resetGuest, $resetBody)[1], 'Link inválido'), 'token consumido uma única vez');
    verify(request('historico.php', $driver)[0] === 302, 'a troca de palavra-passe invalida sessão antiga');

    $sessionFile = $directory . '/sessions/sess_' . $admin['PHPSESSID'];
    $session = file_get_contents($sessionFile);
    file_put_contents($sessionFile, preg_replace('/auth_seen\|i:\d+;/', 'auth_seen|i:1;', $session));
    verify(request('dashboard.php', $admin)[0] === 302, 'sessão inativa expira');

    $unknown = [];
    $loginToken = csrf_from(request('login.php', $unknown));
    $failedLogin = http_build_query(['email'=>'ausente@example.test', 'password'=>'incorreta', 'csrf'=>$loginToken]);
    for ($i = 0; $i < 8; $i++) {
        request('login.php', $unknown, $failedLogin);
    }
    verify(request('login.php', $unknown, $failedLogin)[0] === 429, 'limite de tentativas de login');
    echo "Concluídos $checks testes de regressão.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "FALHOU: " . $error->getMessage() . "\n");
    if (is_file($directory . '/server.log')) {
        $log = file_get_contents($directory . '/server.log');
        $log = preg_replace('/([?&]token=)[a-f0-9]{64}/', '$1[omitido]', $log);
        fwrite(STDERR, substr($log, -2600));
    }
    $failed = true;
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    if ($created) {
        $db->query("DROP DATABASE `$schema`");
    }
    if (is_dir($directory)) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $path) {
            $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
        }
        rmdir($directory);
    }
}
exit(!empty($failed) ? 1 : 0);
