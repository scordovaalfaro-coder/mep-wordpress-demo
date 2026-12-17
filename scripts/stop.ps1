# Detiene los contenedores conservando intactos los volúmenes de BD y medios.
$ErrorActionPreference = "Stop"
Set-Location (Split-Path -Parent $MyInvocation.MyCommand.Definition)
Set-Location ..

Write-Host "==> Deteniendo servicios de mep-local (datos conservados en volúmenes)..." -ForegroundColor Cyan
docker compose stop
Write-Host "==> Servicios detenidos correctamente." -ForegroundColor Green
