<#
.SYNOPSIS
  Orquestador smoke QA: health + assets + artisan qa:prize-payments (+ opcional UI/app).

.EXAMPLE
  .\scripts\qa-smoke.ps1 -SkipUi
  .\scripts\qa-smoke.ps1 -ApiBase http://127.0.0.1:8080 -WithApp
#>
[CmdletBinding()]
param(
  [string]$ApiBase = 'http://127.0.0.1:8080',
  [string]$SpaBase = 'http://127.0.0.1:5173',
  [string]$AppBase = 'http://127.0.0.1:4200',
  [switch]$SkipUi,
  [switch]$WithApp,
  [switch]$SkipPrizeQa,
  [switch]$BootstrapPrizeQa
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$failures = [System.Collections.Generic.List[string]]::new()
$passes = [System.Collections.Generic.List[string]]::new()

function Pass([string]$id, [string]$msg) {
  $passes.Add("$id — $msg")
  Write-Host "[OK] $id — $msg" -ForegroundColor Green
}

function Fail([string]$id, [string]$msg) {
  $failures.Add("$id — $msg")
  Write-Host "[FAIL] $id — $msg" -ForegroundColor Red
}

function Test-Http([string]$url, [int]$timeoutSec = 5) {
  try {
    $r = Invoke-WebRequest -Uri $url -Method Get -UseBasicParsing -TimeoutSec $timeoutSec
    return @{ ok = ($r.StatusCode -ge 200 -and $r.StatusCode -lt 500); status = [int]$r.StatusCode }
  } catch {
    $status = $null
    if ($_.Exception.Response) { $status = [int]$_.Exception.Response.StatusCode }
    return @{ ok = $false; status = $status; error = $_.Exception.Message }
  }
}

Write-Host "=== QA SMOKE Partilot ===" -ForegroundColor Cyan
Write-Host "API: $ApiBase"
Write-Host ""

# --- H01 health API ---
$loginPage = Test-Http "$ApiBase/login"
if ($loginPage.ok) { Pass 'H01' "Panel responde ($($loginPage.status))" }
else { Fail 'H01' "Panel no responde en $ApiBase/login — $($loginPage.error)" }

# --- H02 assets menú / usuarios ---
$criticalAssets = @(
  'icons_/devolucion.svg',
  'icons_/devolucion_selected.svg',
  'icons_/usuarios.svg',
  'icons_/usuarios_selected.svg',
  'assets/form-groups/wallet.svg',
  'assets/form-groups/history.svg',
  'icons_/cancel.svg',
  'icons_/globe.svg',
  'icons_/grupos.svg'
)
$missingAssets = @()
foreach ($rel in $criticalAssets) {
  $disk = Join-Path $root "public\$($rel.Replace('/','\'))"
  if (-not (Test-Path $disk)) {
    $missingAssets += "$rel (disk)"
    continue
  }
  $http = Test-Http "$ApiBase/$rel"
  if (-not $http.ok) { $missingAssets += "$rel (http $($http.status))" }
}
if ($missingAssets.Count -eq 0) { Pass 'H02' "Assets críticos OK ($($criticalAssets.Count))" }
else { Fail 'H02' ("Assets: " + ($missingAssets -join '; ')) }

# --- H03 scan blade url() images missing on disk ---
$views = Get-ChildItem -Recurse (Join-Path $root 'resources\views') -Filter *.blade.php
$pattern = [regex]"url\(\s*['`"]([^'`"]+)['`"]\s*\)"
$paths = [System.Collections.Generic.HashSet[string]]::new()
foreach ($f in $views) {
  $text = Get-Content -Raw $f.FullName
  foreach ($m in $pattern.Matches($text)) {
    $p = $m.Groups[1].Value
    if ($p -match '\.(svg|png|jpg|jpeg|gif|webp)$' -or $p -match '^(assets/|icons_/)') {
      [void]$paths.Add($p)
    }
  }
}
$bladeMissing = @()
foreach ($p in $paths) {
  $full = Join-Path $root "public\$($p.Replace('/','\'))"
  if (-not (Test-Path $full)) { $bladeMissing += $p }
}
if ($bladeMissing.Count -eq 0) { Pass 'H03' "Todas las imágenes url() de blades existen ($($paths.Count) refs)" }
else { Fail 'H03' ("Faltan: " + (($bladeMissing | Select-Object -First 12) -join ', ')) }

# --- A prize QA ---
if (-not $SkipPrizeQa) {
  $args = @('artisan', 'qa:prize-payments')
  if ($BootstrapPrizeQa) { $args += '--bootstrap' }
  Write-Host ""
  Write-Host ">>> php $($args -join ' ')" -ForegroundColor Yellow
  & php @args
  if ($LASTEXITCODE -eq 0) { Pass 'A12' 'qa:prize-payments OK' }
  else { Fail 'A12' "qa:prize-payments exit $LASTEXITCODE (usa -BootstrapPrizeQa si no hay datos)" }
} else {
  Write-Host "[SKIP] A12 qa:prize-payments" -ForegroundColor DarkYellow
}

# --- UI SPA ---
if (-not $SkipUi) {
  $spa = Test-Http $SpaBase
  if ($spa.ok) { Pass 'U00' "SPA usuario en $SpaBase" }
  else { Fail 'U00' "SPA no responde ($SpaBase). Arranca Vite o usa -SkipUi" }

  if ($WithApp) {
    $app = Test-Http $AppBase
    if ($app.ok) { Pass 'M00' "App Ionic en $AppBase" }
    else { Fail 'M00' "App no responde ($AppBase)" }
  }
} else {
  Write-Host "[SKIP] UI checks" -ForegroundColor DarkYellow
}

Write-Host ""
Write-Host "=== RESUMEN ===" -ForegroundColor Cyan
Write-Host "OK: $($passes.Count)  FAIL: $($failures.Count)"
if ($failures.Count) {
  $failures | ForEach-Object { Write-Host " - $_" -ForegroundColor Red }
  exit 1
}
Write-Host "Smoke verde." -ForegroundColor Green
exit 0
