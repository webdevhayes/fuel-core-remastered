param([string]$Php = 'php', [string]$Composer = 'composer')
$ErrorActionPreference = 'Stop'
$core = Split-Path $PSScriptRoot -Parent
$forks = Split-Path $core -Parent
$run = Join-Path ([IO.Path]::GetTempPath()) ('fuel-remaster-check-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $run | Out-Null
Copy-Item (Join-Path $core 'tests/fixtures/legacy-app/*') $run -Recurse
New-Item -ItemType Directory -Path "$run/fuel/app/logs","$run/fuel/app/cache" -Force | Out-Null
function Invoke-Composer([string[]]$Arguments) {
    if ($Composer.EndsWith('.phar')) { & $Php $Composer @Arguments } else { & $Composer @Arguments }
    if ($LASTEXITCODE -ne 0) { throw 'Composer verification failed' }
}
$manifest = @{
    name = 'webdevhayes/remaster-compatibility-fixture'; description = 'Synthetic compatibility checks'; license = 'MIT'
    require = @{ php = '~8.4.0'; 'fuelphp/upload' = '^2.0.10' }
    repositories = @(@{ type = 'path'; url = ($forks.Replace('\','/') + '/fuel-*-remastered'); options = @{ symlink = $false; versions = @{} } })
    config = @{ 'vendor-dir' = 'fuel/vendor'; 'allow-plugins' = @{ 'composer/installers' = $true } }
    extra = @{ 'installer-paths' = @{} }; 'prefer-stable' = $true
}
foreach ($package in @('core','auth','email','oil','orm','parser')) {
    $name = "webdevhayes/fuel-$package-remastered"
    $manifest.require[$name] = 'dev-codex/php84-packagist'
    $manifest.repositories[0].options.versions[$name] = 'dev-codex/php84-packagist'
    $path = if ($package -eq 'core') { 'fuel/core/' } else { "fuel/packages/$package/" }
    $manifest.extra.'installer-paths'[$path] = @($name)
}
$manifest | ConvertTo-Json -Depth 15 | Set-Content "$run/composer.json" -Encoding utf8
Invoke-Composer @('update', "--working-dir=$run", '--no-scripts', '--no-interaction', '--prefer-dist')
Invoke-Composer @('validate', "--working-dir=$run", '--strict')
Invoke-Composer @('audit', "--working-dir=$run", '--locked')
Invoke-Composer @('check-platform-reqs', "--working-dir=$run")
foreach ($package in @('core','auth','email','oil','orm','parser')) {
    $path = if ($package -eq 'core') { 'fuel/core/bootstrap.php' } else { "fuel/packages/$package/bootstrap.php" }
    if (!(Test-Path (Join-Path $run $path))) { throw "Missing installation path: $path" }
}
if (Test-Path "$run/fuel/packages/fuel-core-remastered") { throw 'A second runtime was installed' }
Push-Location ([IO.Path]::GetTempPath())
try {
    $smoke = & $Php "$run/bin/smoke.php" 2>&1
    if ($LASTEXITCODE -ne 0 -or ($smoke -join "`n") -ne 'remaster-cli-ok: 10 checks') { throw ($smoke -join "`n") }
    $oil = & $Php "$run/bin/oil.php" 2>&1
    if ($LASTEXITCODE -ne 0 -or ($oil -join "`n") -ne 'remaster-oil-ok') { throw ($oil -join "`n") }
} finally { Pop-Location }
$previousCore = $env:REMASTER_CORE_PATH
try {
    $env:REMASTER_CORE_PATH = "$run/does-not-exist/"
    & $Php "$run/bin/smoke.php" *> "$run/expected-failure.log"
    if ($LASTEXITCODE -eq 0) { throw 'An invalid core path incorrectly succeeded' }
} finally { $env:REMASTER_CORE_PATH = $previousCore }
$socket = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback, 0)
$socket.Start(); $port = $socket.LocalEndpoint.Port; $socket.Stop()
$server = Start-Process -FilePath (Get-Command $Php).Source -ArgumentList @('-S',"127.0.0.1:$port",'-t',"`"$run/public`"","`"$run/public/index.php`"") -WindowStyle Hidden -PassThru -RedirectStandardOutput "$run/http-out.log" -RedirectStandardError "$run/http-error.log"
try {
    $response = $null
    for ($attempt = 0; $attempt -lt 20; $attempt++) {
        try { $response = Invoke-WebRequest "http://127.0.0.1:$port/" -TimeoutSec 2; break } catch { Start-Sleep -Milliseconds 250 }
    }
    if (!$response -or $response.StatusCode -ne 200 -or $response.Content -ne 'remaster-ok') { throw 'HTTP dispatch failed' }
    $missing = Invoke-WebRequest "http://127.0.0.1:$port/missing/route" -SkipHttpErrorCheck
    if ($missing.StatusCode -ne 404 -or $missing.Content -ne 'not-found') { throw 'HTTP missing-route handling failed' }
} finally { if (!$server.HasExited) { $server.Kill(); $server.WaitForExit() } }
Write-Output "PASS: layout, 10 compatibility checks, Oil, invalid paths, HTTP 200/404. Evidence: $run"
exit 0
