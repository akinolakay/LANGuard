$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$phpPackage = Get-ChildItem -LiteralPath "$env:LOCALAPPDATA\Microsoft\WinGet\Packages" -Directory -Filter 'PHP.PHP.8.3*' -ErrorAction SilentlyContinue | Select-Object -First 1
if ($null -eq $phpPackage) {
    throw 'PHP 8.3 was not found. Install it with WinGet or set up PHP before running this script.'
}
$phpExe = Join-Path $phpPackage.FullName 'php.exe'
$phpIni = Join-Path $projectRoot 'tools/php-dev.ini'
$env:LANGUARD_PHP_HOME = $phpPackage.FullName

$service = Get-Service -Name 'postgresql-x64-17' -ErrorAction SilentlyContinue
if ($null -eq $service -or $service.Status -ne 'Running') {
    throw 'The PostgreSQL 17 service is not running.'
}

$envFile = Join-Path $projectRoot '.env.local'
if (Test-Path -LiteralPath $envFile) {
    throw '.env.local already exists. Keep it and use tools/start-local.ps1, or remove it yourself before a fresh setup.'
}

$adminSecure = Read-Host 'Enter the local PostgreSQL postgres password' -AsSecureString
$adminPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($adminSecure)
try {
    $env:LANGUARD_LOCAL_PG_ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($adminPointer)
    $random = [Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        $runtimeBytes = New-Object byte[] 32
        $migrationBytes = New-Object byte[] 32
        $random.GetBytes($runtimeBytes)
        $random.GetBytes($migrationBytes)
        $runtimePassword = [Convert]::ToBase64String($runtimeBytes).TrimEnd('=').Replace('+', '-').Replace('/', '_')
        $migrationPassword = [Convert]::ToBase64String($migrationBytes).TrimEnd('=').Replace('+', '-').Replace('/', '_')
        [Array]::Clear($runtimeBytes, 0, $runtimeBytes.Length)
        [Array]::Clear($migrationBytes, 0, $migrationBytes.Length)
    } finally {
        $random.Dispose()
    }

    $config = @(
        'LANGUARD_DATABASE_DSN=pgsql:host=127.0.0.1;port=5432;dbname=languard'
        'LANGUARD_DATABASE_USER=languard_runtime'
        "LANGUARD_DATABASE_PASSWORD=$runtimePassword"
        'LANGUARD_MIGRATION_DATABASE_DSN=pgsql:host=127.0.0.1;port=5432;dbname=languard'
        'LANGUARD_MIGRATION_DATABASE_USER=languard_migrator'
        "LANGUARD_MIGRATION_DATABASE_PASSWORD=$migrationPassword"
        'LANGUARD_REDIS_HOST='
    )
    Set-Content -LiteralPath $envFile -Value $config -Encoding ascii

    $identity = [Security.Principal.WindowsIdentity]::GetCurrent().Name
    $fileSecurity = [Security.AccessControl.FileSecurity]::new()
    $fileSecurity.SetAccessRuleProtection($true, $false)
    $rule = [Security.AccessControl.FileSystemAccessRule]::new(
        $identity,
        [Security.AccessControl.FileSystemRights]::FullControl,
        [Security.AccessControl.AccessControlType]::Allow
    )
    [void] $fileSecurity.AddAccessRule($rule)
    Set-Acl -LiteralPath $envFile -AclObject $fileSecurity

    $env:LANGUARD_DATABASE_DSN = 'pgsql:host=127.0.0.1;port=5432;dbname=languard'
    $env:LANGUARD_DATABASE_USER = 'languard_runtime'
    $env:LANGUARD_DATABASE_PASSWORD = $runtimePassword
    $env:LANGUARD_MIGRATION_DATABASE_DSN = 'pgsql:host=127.0.0.1;port=5432;dbname=languard'
    $env:LANGUARD_MIGRATION_DATABASE_USER = 'languard_migrator'
    $env:LANGUARD_MIGRATION_DATABASE_PASSWORD = $migrationPassword

    & $phpExe -c $phpIni (Join-Path $projectRoot 'tools/provision-local-db.php') create
    if ($LASTEXITCODE -ne 0) { throw 'Database and role setup failed.' }
    & $phpExe -c $phpIni (Join-Path $projectRoot 'bin/migrate.php')
    if ($LASTEXITCODE -ne 0) { throw 'Migration application failed.' }
    & $phpExe -c $phpIni (Join-Path $projectRoot 'tools/provision-local-db.php') grant-runtime
    if ($LASTEXITCODE -ne 0) { throw 'Runtime privilege setup failed.' }

    Write-Host 'Local PostgreSQL is configured and migrations are applied.'
    Write-Host 'Start the application with: .\tools\start-local.ps1'
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($adminPointer)
    $env:LANGUARD_LOCAL_PG_ADMIN_PASSWORD = $null
}
