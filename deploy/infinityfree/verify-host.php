<?php
// Deliberately independent of bootstrap, database and secrets. Remove after validation.
ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$requirements = ['pdo_mysql', 'mbstring', 'curl', 'openssl', 'fileinfo', 'simplexml', 'session'];
$runtimeOk = PHP_VERSION_ID >= 80100;
$extensions = [];
foreach ($requirements as $extension) {
    $extensions[$extension] = extension_loaded($extension);
    $runtimeOk = $runtimeOk && $extensions[$extension];
}
$probes = [
    '.metro-private/probe.txt', '.metro-private/.env', '.metro-private/uploads/probe.pdf',
    '.metro-private/rate/probe.json', '.metro-private/cache/probe.json',
    '.metro-private/probe.php', 'vendor/probe.txt', 'uploads/probe.php', '.env',
];
// All sentinels must exist, so a missing upload cannot be mistaken for protection.
foreach ($probes as $path) {
    $runtimeOk = $runtimeOk && is_file(__DIR__ . '/' . $path);
}
?><!doctype html>
<html lang="pt-PT"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Verificação do alojamento — Metro do Porto</title>
<h1>Verificação antes das credenciais</h1>
<p>Este teste não abre a base de dados, não lê passwords e não chama o Gemini.</p>
<p>PHP 8.1 ou superior: <?= PHP_VERSION_ID >= 80100 ? 'OK' : 'FALHOU' ?></p>
<ul><?php foreach ($extensions as $name => $ok): ?><li><?= htmlspecialchars($name) ?>: <?= $ok ? 'OK' : 'FALHOU' ?></li><?php endforeach; ?></ul>
<button id="run">Testar proteção HTTP</button><pre id="result">Aguardar teste em HTTPS.</pre>
<script>
document.querySelector('#run').addEventListener('click', async () => {
    const output = document.querySelector('#result');
    output.textContent = '';
    let passed = <?= $runtimeOk ? 'true' : 'false' ?> && location.protocol === 'https:';
    const paths = <?= json_encode($probes, JSON_UNESCAPED_SLASHES) ?>;
    try {
        const control = await fetch('host-control.txt?v=' + Date.now(), {cache: 'no-store', credentials: 'same-origin'});
        if (control.status !== 200 || (await control.text()).trim() !== 'METRO_PUBLIC_CONTROL') passed = false;
        for (const path of paths) {
            const response = await fetch(path + '?v=' + Date.now(), {cache: 'no-store', credentials: 'same-origin'});
            const body = (await response.text()).trim();
            const ok = response.status === 403 && body === 'METRO_PRIVATE_DENIED' && !response.redirected;
            passed = passed && ok;
            output.textContent += (ok ? 'OK ' : 'FALHOU ') + path + ' (HTTP ' + response.status + ')\n';
        }
    } catch (_) { passed = false; output.textContent += 'Falha de rede.\n'; }
    output.textContent += passed
        ? '\nPASSOU: guardar evidência com domínio e data. Remover sentinelas antes de criar o .env privado. Validar novamente se mudar regras, domínio ou alojamento.'
        : '\nBLOQUEADO: não introduzir segredos nem ativar a aplicação. Verificar PHP, HTTPS, extensões, sentinelas e regras Apache. A página de desafio do alojamento não conta como proteção.';
});
</script></html>
