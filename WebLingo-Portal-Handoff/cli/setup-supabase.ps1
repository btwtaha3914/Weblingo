# Connects the live WebLingo site on Vercel to Supabase:
#   1. copies the websites and translations from this computer to Supabase
#   2. saves the Supabase address and the tool login in the Vercel project
# What you type goes only to Supabase and Vercel. Nothing is saved on this computer.
param([string]$Project = 'weblingo', [string]$Php = 'C:\xampp\php\php.exe')
$ErrorActionPreference = 'Stop'

function Read-Hidden($Prompt) {
    $secure = Read-Host $Prompt -AsSecureString
    $ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
    try { [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr) } finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr) }
}

function Save-VercelSetting($Name, $Value, $Folder) {
    $info = New-Object System.Diagnostics.ProcessStartInfo 'cmd.exe', "/c vercel env add $Name production --force"
    $info.WorkingDirectory = $Folder
    $info.UseShellExecute = $false
    $info.RedirectStandardInput = $true
    $info.RedirectStandardError = $true
    $info.RedirectStandardOutput = $true
    $p = [System.Diagnostics.Process]::Start($info)
    $out = $p.StandardOutput.ReadToEndAsync()
    $err = $p.StandardError.ReadToEndAsync()
    $bytes = (New-Object System.Text.UTF8Encoding $false).GetBytes($Value)
    $p.StandardInput.BaseStream.Write($bytes, 0, $bytes.Length)
    $p.StandardInput.BaseStream.Close()
    $p.WaitForExit()
    if ($p.ExitCode -ne 0) { throw "Vercel did not save $Name. $($err.Result)".Replace($Value, '***') }
    Write-Host "  saved $Name"
}

$folder = $null
try {
    if (-not (Test-Path $Php)) { throw "PHP was not found at $Php." }

    Write-Host ''
    Write-Host 'Step 1 of 2: Supabase' -ForegroundColor Cyan
    Write-Host 'In Supabase click Connect and copy the "Session pooler" connection string.'
    $address = (Read-Host 'Paste the connection string').Trim().Trim('"')
    if ($address -notmatch '^postgres(?:ql)?://([^:@/]+)(?::.*)?@([a-z0-9.-]+pooler\.supabase\.com)(?::\d+)?/(\w+)') {
        throw 'That is not a pooler connection string. It must contain "pooler.supabase.com".'
    }
    $user = $Matches[1]; $server = $Matches[2]; $database = $Matches[3]
    $dbPassword = Read-Hidden 'Database password (hidden while you type)'
    if (-not $dbPassword) { throw 'The database password is empty.' }
    $login = "postgresql://${user}:$([Uri]::EscapeDataString($dbPassword))@${server}"

    Write-Host ''
    Write-Host 'Step 2 of 2: login for the tool' -ForegroundColor Cyan
    $username = (Read-Host 'Email or login name').Trim()
    if (-not $username) { throw 'The login name is empty.' }
    $password = Read-Hidden 'Tool password (hidden while you type)'
    if ($password.Length -lt 8) { throw 'Use a password with at least 8 characters.' }
    if ($password -cne (Read-Hidden 'Tool password again')) { throw 'The two passwords are not the same.' }

    Write-Host ''
    Write-Host "Copying your websites to $server ..."
    $env:DATABASE_URL = "${login}:5432/$database"
    & $Php -d extension=pdo_pgsql -d variables_order=EGPCS (Join-Path $PSScriptRoot 'copy-to-supabase.php')
    if ($LASTEXITCODE -ne 0) { throw 'The websites were not copied. Vercel was not changed.' }

    Write-Host ''
    Write-Host 'Saving the settings in Vercel ...'
    $folder = Join-Path ([IO.Path]::GetTempPath()) ('weblingo-' + [Guid]::NewGuid().ToString('N'))
    New-Item -ItemType Directory $folder | Out-Null
    $ErrorActionPreference = 'Continue'
    cmd /c "cd /d `"$folder`" && vercel link --yes --project $Project >nul 2>&1"
    $linked = $LASTEXITCODE
    $ErrorActionPreference = 'Stop'
    if ($linked -ne 0) { throw "Could not open the Vercel project $Project. Run: vercel login" }
    # Port 6543 is the pooler mode made for many short connections, as on Vercel.
    Save-VercelSetting 'DATABASE_URL' "${login}:6543/$database" $folder
    Save-VercelSetting 'TOOL_USERNAME' $username $folder
    Save-VercelSetting 'TOOL_PASSWORD' $password $folder

    Write-Host ''
    Write-Host 'Done. The site uses these settings after the next deployment.' -ForegroundColor Green
} catch {
    Write-Host ''
    Write-Host $_.Exception.Message -ForegroundColor Red
    exit 1
} finally {
    $env:DATABASE_URL = $null
    if ($folder -and (Test-Path $folder)) {
        # The Vercel program can hold the folder for a moment longer.
        Remove-Item -Force (Join-Path $folder ".env.local") -ErrorAction SilentlyContinue
        Start-Sleep -Seconds 2
        Remove-Item -Recurse -Force $folder -ErrorAction SilentlyContinue
    }
}
