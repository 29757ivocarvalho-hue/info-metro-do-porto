<?php
// Configuration tests only: no SQL connection, production credentials or data writes.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$project = dirname(__DIR__);
$temporary = sys_get_temp_dir() . '/metro-deployment-' . bin2hex(random_bytes(6));
mkdir($temporary, 0700);
mkdir($temporary . '/public', 0700);
mkdir($temporary . '/public/.metro-private', 0700);
mkdir($temporary . '/outside', 0700);
$private = $temporary . '/public/.metro-private';
$rules = file_get_contents($project . '/deploy/infinityfree/private.htaccess');
file_put_contents($private . '/.htaccess', $rules);
file_put_contents($private . '/.env', 'DB_PASSWORD=FAKE_TEST_ONLY');
file_put_contents($temporary . '/outside/.env', 'DB_PASSWORD=FAKE_TEST_ONLY');
function deployment_test(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
    echo "OK $message\n";
}
function deployment_run(string $root, string $project): string {
    $code = 'function metro_path_inside_public($path) { return str_starts_with(str_replace(chr(92), "/", $path), '
        . var_export(str_replace('\\', '/', $root), true) . '); } require ' . var_export($project . '/deployment_config.php', true)
        . '; try { metro_load_deployment(' . var_export($root, true) . '); echo json_encode($GLOBALS["metro_deployment_env"] ?? []); } catch (Throwable $e) { echo "BLOCKED"; }';
    $process = proc_open([PHP_BINARY, '-n', '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    deployment_test(proc_close($process) === 0 && $error === '', 'subprocess without errors');
    return $output;
}
function deployment_profile(string $root, array $profile): void {
    file_put_contents($root . '/deployment.php', '<?php return ' . var_export($profile, true) . ';');
}
try {
    $root = $temporary . '/public';
    deployment_test(deployment_run($root, $project) === '[]', 'XAMPP without production profile is unchanged');
    $profile = ['enabled' => false, 'private_dir' => $private, 'http_protection_verified' => false];
    deployment_profile($root, $profile);
    deployment_test(str_contains(deployment_run($root, $project), 'preparação'), 'release disabled by default');
    $profile['enabled'] = true; deployment_profile($root, $profile);
    deployment_test(deployment_run($root, $project) === 'BLOCKED', 'public private directory needs HTTP attestation');
    $profile['http_protection_verified'] = true; deployment_profile($root, $profile);
    $loaded = json_decode(deployment_run($root, $project), true);
    deployment_test(($loaded['APP_ENV'] ?? '') === 'production' && $loaded['METRO_PRIVATE_DIR'] === realpath($private), 'approved directory forces production paths');
    unlink($private . '/.env');
    deployment_test(deployment_run($root, $project) === 'BLOCKED', 'missing production .env does not fall back locally');
    file_put_contents($private . '/.env', 'DB_PASSWORD=FAKE_TEST_ONLY');
    file_put_contents($private . '/.htaccess', 'Require all granted');
    deployment_test(deployment_run($root, $project) === 'BLOCKED', 'changed private deny rule blocks startup');
    unlink($private . '/.htaccess');
    deployment_test(deployment_run($root, $project) === 'BLOCKED', 'missing private deny rule blocks startup');
    $profile['private_dir'] = $temporary . '/outside';
    $profile['http_protection_verified'] = false; deployment_profile($root, $profile);
    $loaded = json_decode(deployment_run($root, $project), true);
    deployment_test(($loaded['METRO_ENV_DIR'] ?? '') === realpath($temporary . '/outside'), 'outside public root remains supported');
} finally {
    // Delete only this test's freshly created temporary directory, never application paths.
    if (dirname(realpath($temporary)) !== realpath(sys_get_temp_dir())
        || !preg_match('/^metro-deployment-[a-f0-9]{12}$/D', basename($temporary))) {
        throw new RuntimeException('Unsafe temporary cleanup path.');
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
    rmdir($temporary);
}
