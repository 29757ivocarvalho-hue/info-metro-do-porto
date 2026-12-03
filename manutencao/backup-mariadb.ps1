param(
    [Parameter(Mandatory)][string]$BackupDirectory,
    [string]$MariaDbBin = 'C:\xampp\mysql\bin',
    [ValidatePattern('^[A-Za-z_][A-Za-z0-9_]{0,62}$')][string]$Database = 'metro_porto',
    [ValidatePattern('^[A-Za-z_][A-Za-z0-9_]{0,62}$')][string]$DatabaseUser = 'root',
    [string]$ClientDefaultsFile,
    [switch]$VerifyRestore
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Security
$absoluteBackup = [IO.Path]::GetFullPath($BackupDirectory)
$documentRoot = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..')).TrimEnd('\') + '\'
function Assert-PrivateBackupPath([string]$Path) {
    if (($Path.TrimEnd('\') + '\').StartsWith($documentRoot, [StringComparison]::OrdinalIgnoreCase)) {
        throw 'Escolhe um diretório fora da raiz pública.'
    }
}
Assert-PrivateBackupPath $absoluteBackup
if ($ClientDefaultsFile) {
    $defaults = (Get-Item -LiteralPath $ClientDefaultsFile).FullName
    Assert-PrivateBackupPath $defaults
    $clientArguments = '--defaults-file="' + $defaults + '"'
} else {
    $clientArguments = '--no-defaults'
}
$clientArguments += ' --host=localhost --user=' + $DatabaseUser + ' --default-character-set=utf8mb4'
$client = (Get-Item -LiteralPath (Join-Path $MariaDbBin 'mysql.exe')).FullName
$dumpTool = (Get-Item -LiteralPath (Join-Path $MariaDbBin 'mysqldump.exe')).FullName

function Invoke-MariaDbTool([string]$Program, [string]$Arguments, [byte[]]$InputBytes) {
    $process = [Diagnostics.Process]::new()
    $process.StartInfo.FileName = $Program
    $process.StartInfo.Arguments = $Arguments
    $process.StartInfo.UseShellExecute = $false
    $process.StartInfo.CreateNoWindow = $true
    $process.StartInfo.RedirectStandardInput = $true
    $process.StartInfo.RedirectStandardOutput = $true
    $process.StartInfo.RedirectStandardError = $true
    $buffer = [IO.MemoryStream]::new()
    try {
        [void]$process.Start()
        $errorTask = $process.StandardError.ReadToEndAsync()
        $outputTask = $process.StandardOutput.BaseStream.CopyToAsync($buffer)
        if ($InputBytes) {
            $process.StandardInput.BaseStream.Write($InputBytes, 0, $InputBytes.Length)
        }
        $process.StandardInput.Close()
        $process.WaitForExit()
        [void]$outputTask.GetAwaiter().GetResult()
        [void]$errorTask.GetAwaiter().GetResult()
        if ($process.ExitCode -ne 0) {
            throw ('A ferramenta MariaDB falhou com código ' + $process.ExitCode + '.')
        }
        return ,$buffer.ToArray()
    } finally {
        $buffer.Dispose()
        $process.Dispose()
    }
}

$flags = '--single-transaction --quick --no-tablespaces --skip-add-drop-table --skip-add-locks --skip-disable-keys'
[byte[]]$sql = Invoke-MariaDbTool $dumpTool "$clientArguments $flags $Database"
if ($sql.Length -eq 0) {
    throw 'A cópia da base de dados está vazia.'
}
[IO.Directory]::CreateDirectory($absoluteBackup) | Out-Null
$stamp = (Get-Date).ToString('yyyyMMdd-HHmmss')
$suffix = [Guid]::NewGuid().ToString('N').Substring(0, 8)
$backupPath = Join-Path $absoluteBackup "$Database-$stamp-$suffix.sql.dpapi"
$scope = [Security.Cryptography.DataProtectionScope]::CurrentUser
[byte[]]$encrypted = [Security.Cryptography.ProtectedData]::Protect($sql, $null, $scope)
[IO.File]::WriteAllBytes($backupPath, $encrypted)
Write-Output "Cópia cifrada guardada em $backupPath"

if ($VerifyRestore) {
    $restoredDatabase = 'metro_restore_' + [Guid]::NewGuid().ToString('N').Substring(0, 12)
    $restored = [Security.Cryptography.ProtectedData]::Unprotect([IO.File]::ReadAllBytes($backupPath), $null, $scope)
    $hash = [Security.Cryptography.SHA256]::Create()
    try {
        if ([Convert]::ToBase64String($hash.ComputeHash($sql)) -cne [Convert]::ToBase64String($hash.ComputeHash($restored))) {
            throw 'A cópia desencriptada não coincide com o dump.'
        }
    } finally {
        $hash.Dispose()
    }
    Invoke-MariaDbTool $client "$clientArguments -e `"CREATE DATABASE $restoredDatabase CHARACTER SET utf8mb4`"" | Out-Null
    try {
        Invoke-MariaDbTool $client "$clientArguments --binary-mode $restoredDatabase" $restored | Out-Null
        [byte[]]$counts = Invoke-MariaDbTool $client "$clientArguments --batch --skip-column-names $restoredDatabase -e `"SELECT COUNT(*) FROM users UNION ALL SELECT COUNT(*) FROM maquinistas UNION ALL SELECT COUNT(*) FROM escalas`""
        $lines = [Text.Encoding]::UTF8.GetString($counts).Trim() -split '\r?\n'
        if ($lines.Count -ne 3 -or ($lines | Where-Object { $_ -notmatch '^[0-9]+$' })) {
            throw 'A verificação das tabelas essenciais falhou.'
        }
        Write-Output "Restauro isolado verificado. Contas: $($lines[0]). Maquinistas: $($lines[1]). Escalas: $($lines[2])."
    } finally {
        Invoke-MariaDbTool $client "$clientArguments -e `"DROP DATABASE $restoredDatabase`"" | Out-Null
    }
}
