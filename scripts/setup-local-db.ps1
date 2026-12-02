<#
.SYNOPSIS
    Prepares local MySQL access for EAMS development. Safe to re-run.

.DESCRIPTION
    Default behaviour is NON-DESTRUCTIVE:

      * First it checks whether the credentials in .env already connect to
        the app database (DB_DATABASE) and the test database (phpunit.xml).
        If both work, it says so and changes NOTHING — no .env edit, no SQL.
      * An existing DB_PASSWORD in .env is never replaced or reformatted. It
        is read exactly as Laravel reads it (scripts/lib/db-check.php), so
        quoted values and characters such as $ or # are handled correctly.
      * A new password is generated only when .env has none, or when you ask
        for it with -RotatePassword.
      * The generated SQL never changes an existing MySQL user's password
        unless you pass -ResetUserPassword (or -RotatePassword).

    When something is missing it writes
    database/sql/create_local_databases.local.sql (git-ignored), which you
    then run once as MySQL root with scripts\run-local-db-sql.ps1.
    The password is never printed.

.PARAMETER Force
    Write the SQL even though the current credentials already work
    (e.g. to add missing grants). Does not change any password.

.PARAMETER ResetUserPassword
    Include ALTER USER so eams_app's MySQL password is set to the .env value.
    Use when the user exists but its password differs from .env.

.PARAMETER RotatePassword
    Generate a NEW random password into .env (implies -ResetUserPassword).
    The current connection stops working until the SQL has been run.

.PARAMETER DryRun
    Report what would happen; write nothing.

.EXAMPLE
    powershell -NoProfile -ExecutionPolicy Bypass -File scripts\setup-local-db.ps1
#>
[CmdletBinding()]
param(
    [switch]$Force,
    [switch]$ResetUserPassword,
    [switch]$RotatePassword,
    [switch]$DryRun
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$envFile = Join-Path $root '.env'
$template = Join-Path $root 'database\sql\create_local_databases.sql'
$output = Join-Path $root 'database\sql\create_local_databases.local.sql'
$helper = Join-Path $PSScriptRoot 'lib\db-check.php'
$utf8NoBom = New-Object System.Text.UTF8Encoding($false)

function Get-DbState([switch]$WithPassword) {
    $phpArgs = @($helper)
    if ($WithPassword) { $phpArgs += '--print-password' }
    $json = & php @phpArgs
    if ($LASTEXITCODE -ne 0) {
        throw "Could not read the Laravel database configuration (php exited with code $LASTEXITCODE)."
    }
    return (($json | Out-String) | ConvertFrom-Json)
}

function Get-ErrorText([int]$code) {
    switch ($code) {
        1045 { 'access denied (DB_USERNAME / DB_PASSWORD in .env do not match MySQL)' }
        1049 { 'database does not exist' }
        2002 { 'MySQL server not reachable' }
        default { "MySQL error $code" }
    }
}

function New-RandomPassword([int]$length = 32) {
    # Unambiguous alphanumerics only: safe in .env without quotes and in SQL.
    $alphabet = [char[]]'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'
    $limit = 256 - (256 % $alphabet.Length)   # rejection sampling: no modulo bias
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    $buffer = New-Object byte[] 1
    $chars = New-Object System.Collections.Generic.List[char]
    while ($chars.Count -lt $length) {
        $rng.GetBytes($buffer)
        if ($buffer[0] -lt $limit) { $chars.Add($alphabet[$buffer[0] % $alphabet.Length]) }
    }
    return -join $chars
}

function ConvertTo-MySqlStringContent([string]$value) {
    # For a single-quoted MySQL literal (the SQL forces backslash-escape mode).
    return $value.Replace('\', '\\').Replace("'", "''")
}

function Get-Sha256Hex([string]$value) {
    $sha = [System.Security.Cryptography.SHA256]::Create()
    $bytes = $sha.ComputeHash($utf8NoBom.GetBytes($value))
    return -join ($bytes | ForEach-Object { $_.ToString('x2') })
}

if ($RotatePassword) { $ResetUserPassword = $true }

# --- 0. .env must exist -------------------------------------------------------
if (-not (Test-Path $envFile)) {
    if ($DryRun) {
        Write-Host 'DRY RUN: .env is missing; would copy it from .env.example.'
        exit 0
    }
    Copy-Item (Join-Path $root '.env.example') $envFile
    Write-Host 'Created .env from .env.example (run "php artisan key:generate" next).' -ForegroundColor Yellow
}

# --- 1. Check the current setup -------------------------------------------------
$state = Get-DbState
Write-Host ("MySQL account : {0}@{1}:{2}" -f $state.username, $state.host, $state.port)
foreach ($key in 'app', 'test') {
    $db = if ($key -eq 'app') { $state.app_database } else { $state.test_database }
    if ($state.connect.$key) {
        Write-Host ("  {0,-13} : connects" -f $db) -ForegroundColor Green
    } else {
        Write-Host ("  {0,-13} : FAILS - {1}" -f $db, (Get-ErrorText $state.error_codes.$key)) -ForegroundColor Yellow
    }
}

$working = [bool]$state.connect.app -and [bool]$state.connect.test
if ($working -and -not ($Force -or $ResetUserPassword)) {
    Write-Host 'Nothing to do: the existing setup works. .env and MySQL were not changed.' -ForegroundColor Green
    exit 0
}

# --- 2. Decide the password -------------------------------------------------------
$writeEnv = $false
if ($RotatePassword) {
    $password = New-RandomPassword
    $writeEnv = $true
    $passwordSource = 'NEW random password (-RotatePassword)'
} elseif (-not $state.password_set) {
    $password = New-RandomPassword
    $writeEnv = $true
    $passwordSource = 'NEW random password (.env had no DB_PASSWORD)'
} else {
    $password = (Get-DbState -WithPassword).password
    $passwordSource = 'existing DB_PASSWORD from .env (unchanged)'
}

# --- 3. Build the SQL ---------------------------------------------------------------
$sql = [System.IO.File]::ReadAllText($template, $utf8NoBom)
if (-not $ResetUserPassword) {
    $sql = [regex]::Replace($sql, '(?s)-- @@RESET_PASSWORD_BEGIN.*?-- @@RESET_PASSWORD_END\r?\n', '')
}
$sql = $sql.Replace('__EAMS_APP_PASSWORD__', (ConvertTo-MySqlStringContent $password))
$header = "-- eams-password-sha256: $(Get-Sha256Hex $password)`n" +
          "-- eams-resets-password: $(if ($ResetUserPassword) { 'yes' } else { 'no' })`n" +
          "-- generated: $((Get-Date).ToString('yyyy-MM-dd HH:mm:ss zzz'))`n"
$sql = $header + $sql

Write-Host "Password      : $passwordSource"
Write-Host ("Resets MySQL password of an existing eams_app: {0}" -f $(if ($ResetUserPassword) { 'YES' } else { 'no' }))

if ($DryRun) {
    Write-Host "DRY RUN: would $(if ($writeEnv) { 'update DB_PASSWORD in .env and ' })write $output"
    exit 0
}

# --- 4. Write .env (only when a new password was generated) -------------------------
if ($writeEnv) {
    $raw = [System.IO.File]::ReadAllText($envFile, $utf8NoBom).TrimStart([char]0xFEFF)
    $line = "DB_PASSWORD=$password"
    if ($raw -match '(?m)^DB_PASSWORD=') {
        $raw = [regex]::Replace($raw, '(?m)^DB_PASSWORD=[^\r\n]*', [System.Text.RegularExpressions.MatchEvaluator] { param($m) $line })
    } else {
        $newline = if ($raw.Contains("`r`n")) { "`r`n" } else { "`n" }
        if ($raw.Length -gt 0 -and -not $raw.EndsWith("`n")) { $raw += $newline }
        $raw += $line + $newline
    }
    [System.IO.File]::WriteAllText($envFile, $raw, $utf8NoBom)
    Write-Host 'Updated DB_PASSWORD in .env.' -ForegroundColor Yellow
}

# --- 5. Write the SQL ---------------------------------------------------------------
[System.IO.File]::WriteAllText($output, $sql, $utf8NoBom)
Write-Host "Wrote $output"
Write-Host 'Next: powershell -NoProfile -ExecutionPolicy Bypass -File scripts\run-local-db-sql.ps1' -ForegroundColor Cyan
if (-not $ResetUserPassword -and -not $working) {
    Write-Host 'Note: if eams_app already exists with a different password, re-run with -ResetUserPassword.' -ForegroundColor Yellow
}
