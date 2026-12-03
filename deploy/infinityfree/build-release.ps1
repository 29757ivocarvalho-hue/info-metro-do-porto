param([string]$OutputName = ('infinityfree-' + (Get-Date -Format 'yyyyMMdd-HHmmss')))
$ErrorActionPreference = 'Stop'
$project = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../..'))
if ($OutputName -notmatch '^[a-zA-Z0-9-]+$') { throw 'Invalid release name.' }
$release = Join-Path $project "dist/$OutputName"
if (Test-Path -LiteralPath $release) { throw 'Release already exists; choose a new name. No overwrite performed.' }
$site = Join-Path $release '02-site/htdocs'
$preflight = Join-Path $release '01-preflight/htdocs'
$utf8 = New-Object Text.UTF8Encoding($false)
function Write-ReleaseFile($path, $content) {
    [void][IO.Directory]::CreateDirectory([IO.Path]::GetDirectoryName($path))
    [IO.File]::WriteAllText($path, $content, $utf8)
}
function Copy-ReleaseFile($relative, $destination) {
    $source = Join-Path $project $relative
    if (!(Test-Path -LiteralPath $source -PathType Leaf)) { throw "Missing release file: $relative" }
    [void][IO.Directory]::CreateDirectory([IO.Path]::GetDirectoryName($destination))
    Copy-Item -LiteralPath $source -Destination $destination
}
# Explicit allowlist: no local .env, private data, SQL, backups or setup script.
$phpFiles = @('api_metro','atividade','auth_config','bootstrap','database','deployment_config',
 'chat_api','chat_config','chat_reference','chat_secrets','chat_widget','dashboard','escalas',
 'escalas_lib','export','ficheiro_maquinista','gemini','google_callback','google_login','historico',
 'inc','index','login','logout','maquinistas','noticias_feed','notificacoes','operacoes','painel',
 'private_uploads','recover','reset','roles','ui')
foreach ($name in $phpFiles) { Copy-ReleaseFile "$name.php" (Join-Path $site "$name.php") }
Copy-ReleaseFile 'style.css' (Join-Path $site 'style.css')
foreach ($folder in @('assets','css','js')) {
    Get-ChildItem -LiteralPath (Join-Path $project $folder) -File | Where-Object {
        $_.Extension -in @('.css','.js','.svg','.webp','.jpg','.png') -and $_.Name -notin @('transferir.png','metro-hero.jpg')
    } | ForEach-Object { Copy-ReleaseFile "$folder/$($_.Name)" (Join-Path $site "$folder/$($_.Name)") }
}
Copy-ReleaseFile 'uploads/.htaccess' (Join-Path $site 'uploads/.htaccess')
if (!(Test-Path -LiteralPath (Join-Path $project 'vendor/autoload.php'))) { throw 'Run composer install from composer.lock first.' }
# Google login uses Google\Client and ID tokens, not the generated catalog of hundreds of services.
# Keep OAuth2 plus package metadata/autoload; leave the source vendor tree untouched.
Get-ChildItem -LiteralPath (Join-Path $project 'vendor') -Recurse -File | ForEach-Object {
    $relative = $_.FullName.Substring($project.Length + 1).Replace('\','/')
    if ($relative -match '^vendor/google/apiclient-services/src/' -and $relative -notmatch '^vendor/google/apiclient-services/src/Oauth2(?:/|\.php$)') { return }
    if ($relative -match '/(?:\.git|tests|Tests|test|examples|docs|\.github)/' -or $_.Name -eq 'AGENTS.md') { return }
    Copy-ReleaseFile $relative (Join-Path $site $relative)
}
$rootRules = [IO.File]::ReadAllText((Join-Path $project '.htaccess')) + "`nErrorDocument 403 `"METRO_PRIVATE_DENIED`"`n"
$privateRules = [IO.File]::ReadAllText((Join-Path $PSScriptRoot 'private.htaccess'))
foreach ($destination in @($preflight, $site)) {
    Write-ReleaseFile (Join-Path $destination '.htaccess') $rootRules
    Write-ReleaseFile (Join-Path $destination '.metro-private/.htaccess') $privateRules
    Copy-ReleaseFile 'deploy/infinityfree/deployment.php' (Join-Path $destination 'deployment.php')
}
Copy-ReleaseFile 'deploy/infinityfree/verify-host.php' (Join-Path $preflight 'verify-host.php')
Copy-ReleaseFile 'uploads/.htaccess' (Join-Path $preflight 'uploads/.htaccess')
Write-ReleaseFile (Join-Path $preflight 'host-control.txt') 'METRO_PUBLIC_CONTROL'
Write-ReleaseFile (Join-Path $preflight 'index.php') "<?php http_response_code(503); header('Cache-Control: no-store'); echo 'Instalacao em preparacao.';"
foreach ($path in @('.metro-private/probe.txt','.metro-private/.env','.metro-private/uploads/probe.pdf','.metro-private/rate/probe.json','.metro-private/cache/probe.json','vendor/probe.txt','.env')) {
    Write-ReleaseFile (Join-Path $preflight $path) 'METRO_SENTINEL_NOT_A_SECRET'
}
foreach ($path in @('.metro-private/probe.php','uploads/probe.php')) {
    Write-ReleaseFile (Join-Path $preflight $path) "<?php echo 'METRO_SENTINEL_NOT_A_SECRET';"
}
Copy-ReleaseFile 'deploy/infinityfree/production.env.example' (Join-Path $release 'production.env.example')
Copy-ReleaseFile 'deploy/infinityfree/verify-schema.sql' (Join-Path $release 'verify-schema.sql')
Copy-ReleaseFile 'deploy/infinityfree/PUBLICAR.md' (Join-Path $release 'PUBLICAR.md')
$files = Get-ChildItem -LiteralPath $site -Recurse -File -Force
foreach ($file in $files) {
    $limit = if ($file.Name -eq '.htaccess') { 10000 } elseif ($file.Extension -in @('.php','.html','.js')) { 1000000 } else { 10000000 }
    if ($file.Length -gt $limit) { throw "Hosting size limit: $($file.Name)" }
}
if ($files.Count -gt 20000) { throw 'Too many release files; review the package before uploading.' }
$manifest = $files | ForEach-Object {
    [PSCustomObject]@{Path=$_.FullName.Substring($site.Length+1).Replace('\','/');Bytes=$_.Length;SHA256=(Get-FileHash -LiteralPath $_.FullName -Algorithm SHA256).Hash}
}
$manifest | Export-Csv -LiteralPath (Join-Path $release 'manifest.csv') -NoTypeInformation -Encoding UTF8
Write-Output "Prepared (not uploaded): $release"
Write-Output "Site files: $($files.Count); bytes: $(($files | Measure-Object Length -Sum).Sum)"
