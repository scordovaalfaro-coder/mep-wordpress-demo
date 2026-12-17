# =============================================================================
# Prueba o ejecuta la restauración desde un directorio de backup.
# Por defecto (-VerifyCopy) restaura sobre una base de datos temporal
# (mep_verify_restore) para comprobar integridad sin destruir la instalación activa.
# Para restaurar sobre la base activa usar: .\scripts\restore.ps1 -BackupFolder <carpeta> -ApplyLive
# =============================================================================
param(
    [Parameter(Mandatory=$true)]
    [string]$BackupFolder,
    [switch]$ApplyLive = $false
)
$ErrorActionPreference = "Stop"
Set-Location (Split-Path -Parent $MyInvocation.MyCommand.Definition)
Set-Location ..

$sqlPath = Join-Path "backups/$BackupFolder" "database.sql"
if (-not (Test-Path $sqlPath)) {
    throw "No se encontró el archivo SQL en $sqlPath"
}

$rootPass = "mep_local_root_dev"
Get-Content ".env" | ForEach-Object {
    if ($_ -match "^MEP_DB_ROOT_PASSWORD=(.+)") { $rootPass = $Matches[1].Trim() }
}

if (-not $ApplyLive) {
    Write-Host "==> Verificando restauración en base de datos aislada 'mep_verify_restore' (sin tocar la instalación activa)..." -ForegroundColor Cyan
    docker compose exec -T db mariadb -uroot "-p$rootPass" -e "DROP DATABASE IF EXISTS mep_verify_restore; CREATE DATABASE mep_verify_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    Get-Content $sqlPath -Raw | docker compose exec -T db mariadb -uroot "-p$rootPass" mep_verify_restore
    $count = docker compose exec -T db mariadb -uroot "-p$rootPass" -N -e "SELECT COUNT(*) FROM mep_verify_restore.wp_posts;"
    Write-Host "==> Restauración de prueba exitosa en mep_verify_restore. Total de registros en wp_posts: $($count.Trim())" -ForegroundColor Green
} else {
    Write-Host "==> Aplicando restauración sobre la instalación activa..." -ForegroundColor Yellow
    docker compose run --rm wpcli wp db import "/backups/$BackupFolder/database.sql"
    if (Test-Path "backups/$BackupFolder/uploads") {
        docker compose cp "backups/$BackupFolder/uploads/." "wordpress:/var/www/html/wp-content/uploads/"
    }
    Write-Host "==> Restauración activa completada." -ForegroundColor Green
}
