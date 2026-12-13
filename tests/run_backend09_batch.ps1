param([switch]$ResumeMySQL)
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $root
$php = 'D:\phpstudy_pro\Extensions\php\php8.2.9nts\php.exe'
$ini = 'D:\phpstudy_pro\Extensions\php\php8.2.9nts\php.ini'
if (!(Test-Path -LiteralPath $php) -or !(Test-Path -LiteralPath $ini)) { throw 'Expected PHP executable or ini not found.' }
$previous = [Environment]::GetEnvironmentVariable('RESEARCH_TEST_PASSWORD','Process')
$ptr = [IntPtr]::Zero
$code = 1
try {
    $secure = Read-Host 'Enter dedicated research_test database password (not root)' -AsSecureString
    $ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
    $env:RESEARCH_TEST_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr)
    if ([string]::IsNullOrEmpty($env:RESEARCH_TEST_PASSWORD)) { throw 'Empty test password.' }
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr)
    $ptr = [IntPtr]::Zero
    $secure.Dispose()
    $runner = Join-Path $PSScriptRoot 'run_backend09_batch.php'
    if ($ResumeMySQL) { & $php -c $ini $runner --resume-mysql } else { & $php -c $ini $runner }
    $code = $LASTEXITCODE
} finally {
    if ($ptr -ne [IntPtr]::Zero) { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr) }
    [Environment]::SetEnvironmentVariable('RESEARCH_TEST_PASSWORD',$previous,'Process')
}
exit $code
