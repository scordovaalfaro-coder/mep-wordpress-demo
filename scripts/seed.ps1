# =============================================================================
# Ejecuta el sembrado (seed) idempotente de disciplinas, 6 proyectos demo,
# 5 utilitarios demo con paquetes inofensivos y páginas Inicio / Utilitarios.
# No borra ni sobrescribe ediciones previas del administrador.
# =============================================================================
$ErrorActionPreference = "Stop"
Set-Location (Split-Path -Parent $MyInvocation.MyCommand.Definition)
Set-Location ..

Write-Host "==> Ejecutando seed idempotente de Consultora MEP · Demo..." -ForegroundColor Cyan
docker compose run --rm wpcli wp eval 'echo json_encode(MEP_Seed::run(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;'
Write-Host "==> Seed finalizado sin sobrescribir registros existentes." -ForegroundColor Green
