# =============================================================================
# Genera un respaldo completo (SQL + medios) en ./backups/<timestamp>/
# =============================================================================
$ErrorActionPreference = "Stop"
Set-Location (Split-Path -Parent $MyInvocation.MyCommand.Definition)
Set-Location ..

$stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$outDir = "backups/$stamp"
New-Item -ItemType Directory -Force -Path $outDir | Out-Null

Write-Host "==> Exportando base de datos SQL a $outDir/database.sql ..." -ForegroundColor Cyan
docker compose run --rm wpcli wp db export "/backups/$stamp/database.sql" --add-drop-table

Write-Host "==> Copiando biblioteca de medios (wp-content/uploads)..." -ForegroundColor Cyan
docker compose cp "wordpress:/var/www/html/wp-content/uploads" "$outDir/uploads"

Write-Host "==> Backup completado en: $outDir" -ForegroundColor Green
