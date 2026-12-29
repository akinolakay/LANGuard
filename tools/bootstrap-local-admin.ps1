param(
    [ValidatePattern('^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$')]
    [string] $Username = 'platform-admin',
    [ValidateLength(1, 120)]
    [string] $DisplayName = 'Platform Super Administrator'
)

$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

if ($DisplayName -match '[\x00-\x1F"\\]') {
    throw 'The display name cannot contain control characters, quotes, or backslashes.'
}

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
$securePassword = Read-Host 'Enter the initial LANGuard administrator password (14+ characters)' -AsSecureString
if ($securePassword.Length -lt 14) {
    throw 'The initial LANGuard administrator password must be at least 14 characters.'
}

$passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
$process = $null
try {
    $plainPassword = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)
    $bootstrapScript = Join-Path $projectRoot 'bin/bootstrap-admin.php'
    $phpIni = Join-Path $projectRoot 'tools/php-dev.ini'
    $startInfo = [Diagnostics.ProcessStartInfo]::new()
    $startInfo.FileName = Join-Path $phpPackage.FullName 'php.exe'
    $startInfo.Arguments = '-c "' + $phpIni + '" "' + $bootstrapScript + '" ' + $Username + ' "' + $DisplayName + '"'
    $startInfo.WorkingDirectory = $projectRoot
    $startInfo.UseShellExecute = $false
    $startInfo.CreateNoWindow = $true
    $startInfo.RedirectStandardInput = $true
    $startInfo.RedirectStandardOutput = $true
    $startInfo.RedirectStandardError = $true

    $process = [Diagnostics.Process]::new()
    $process.StartInfo = $startInfo
    if (-not $process.Start()) {
        throw 'Could not start the local administrator bootstrap process.'
    }
    $process.StandardInput.WriteLine($plainPassword)
    $process.StandardInput.Close()
    $plainPassword = ''
    $stdout = $process.StandardOutput.ReadToEnd()
    $stderr = $process.StandardError.ReadToEnd()
    $process.WaitForExit()
    if ($stdout) { Write-Output $stdout.TrimEnd() }
    if ($process.ExitCode -ne 0) {
        if ($stderr) { Write-Error $stderr.TrimEnd() }
        throw 'Initial administrator bootstrap failed.'
    }
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
    if ($process) { $process.Dispose() }
}
