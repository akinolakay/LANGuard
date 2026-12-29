$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$envFile = Join-Path $projectRoot '.env.local'
if (-not (Test-Path -LiteralPath $envFile)) {
    throw 'Local database credentials are missing. Run tools/setup-local-postgres.ps1 first.'
}

foreach ($line in Get-Content -LiteralPath $envFile) {
    if ($line -match '^([A-Z0-9_]+)=(.*)$') {
        [Environment]::SetEnvironmentVariable($Matches[1], $Matches[2], 'Process')
    }
}

$phpPackage = Get-ChildItem -LiteralPath "$env:LOCALAPPDATA\Microsoft\WinGet\Packages" -Directory -Filter 'PHP.PHP.8.3*' -ErrorAction SilentlyContinue | Select-Object -First 1
if ($null -eq $phpPackage) {
    throw 'PHP 8.3 was not found.'
}
$env:LANGUARD_PHP_HOME = $phpPackage.FullName
& (Join-Path $phpPackage.FullName 'php.exe') -c (Join-Path $projectRoot 'tools/php-dev.ini') -S 127.0.0.1:8080 -t (Join-Path $projectRoot 'public') (Join-Path $projectRoot 'public/index.php')
