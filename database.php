<?php
function metro_connect_database(): PDO
{
    $production = metro_env('APP_ENV') === 'production';
    $dbHost = metro_env('DB_HOST', $production ? '' : 'localhost');
    $dbUser = metro_env('DB_USERNAME', metro_env('DB_USER'));
    $dbPassword = metro_env('DB_PASSWORD', metro_env('DB_PASS'));
    $dbName = metro_env('DB_NAME', $production ? '' : 'metro_porto');
    if ($dbUser === '' || (metro_env('APP_ENV') === 'production' && (strcasecmp($dbUser, 'root') === 0 || $dbPassword === ''))) {
        throw new RuntimeException('Credenciais da base de dados inválidas.');
    }
    $dbCa = metro_env('DB_TLS_CA');
    $dbPort = filter_var(metro_env('DB_PORT', '3306'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if (!extension_loaded('pdo_mysql') || $dbPort === false
        || !preg_match('/^[A-Za-z0-9_.:-]+$/D', $dbHost)
        || !preg_match('/^[A-Za-z0-9_]+$/D', $dbName)) {
        throw new RuntimeException('Configuração da base de dados inválida.');
    }
    $dbOptions = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false
    ];
    if ($dbCa !== '') {
        $dbOptions[PDO::MYSQL_ATTR_SSL_CA] = $dbCa;
        $dbOptions[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }
    $connection = new PDO("mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPassword, $dbOptions);
    if ($dbCa !== '' && ($connection->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_NUM)[1] ?? '') === '') {
        throw new RuntimeException('Ligação SQL sem TLS.');
    }
    return $connection;
}
