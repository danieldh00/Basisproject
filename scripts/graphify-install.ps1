<#
Windows-aanroep van scripts/graphify-install.sh. Claude Code gebruikt op Windows Git Bash; dit script start
het bash-script daarmee, zodat er één bron blijft voor de hooks.
Gebruik (vanuit de repo): powershell -ExecutionPolicy Bypass -File scripts/graphify-install.ps1
#>
$ErrorActionPreference = 'Stop'
$script = Join-Path $PSScriptRoot 'graphify-install.sh'
$bash = (Get-Command bash -ErrorAction SilentlyContinue).Source
if (-not $bash) {
  $candidate = Join-Path $env:ProgramFiles 'Git\bin\bash.exe'
  if (Test-Path $candidate) { $bash = $candidate }
}
if (-not $bash) { throw 'Git Bash niet gevonden. Installeer Git for Windows.' }
& $bash $script
if ($LASTEXITCODE -ne 0) { throw "graphify-install.sh faalde met code $LASTEXITCODE" }
