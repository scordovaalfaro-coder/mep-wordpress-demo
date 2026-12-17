# =============================================================================
# Ejecuta la batería de pruebas funcionales de mep-core dentro del entorno WordPress.
# =============================================================================
$ErrorActionPreference = "Stop"
Set-Location (Split-Path -Parent $MyInvocation.MyCommand.Definition)
Set-Location ..

Write-Host "==> Ejecutando pruebas funcionales de mep-core..." -ForegroundColor Cyan
docker compose run --rm wpcli wp eval-file /var/www/html/tests/functional/run-tests.php
