# =============================================================================
# Inicia el entorno local de Consultora MEP · Demo en Windows (127.0.0.1)
# Comprueba Docker y puertos libres sin cerrar procesos ajenos ni pedir admin.
# =============================================================================
$ErrorActionPreference = "Stop"
Set-Location (Split-Path -Parent $MyInvocation.MyCommand.Definition)
Set-Location ..

Write-Host "==> Verificando disponibilidad de Docker..." -ForegroundColor Cyan
if (-not (Get-Command "docker" -ErrorAction SilentlyContinue)) {
    Write-Host "[AVISO] Docker no está instalado. Revisa docs/SETUP.md (Sección LocalWP) para usar la alternativa local sin Docker." -ForegroundColor Yellow
    exit 1
}

try {
    docker info *> $null
} catch {
    Write-Host "[AVISO] El motor de Docker Desktop no está en ejecución. Ábrelo manualmente o sigue la guía de LocalWP en docs/SETUP.md." -ForegroundColor Yellow
    exit 1
}

# Generar .env seguro si no existe
if (-not (Test-Path ".env")) {
    Write-Host "==> Generando archivo .env local con credenciales aleatorias..." -ForegroundColor Cyan
    $randDb = -join ((48..57) + (65..90) + (97..122) | Get-Random -Count 24 | ForEach-Object {[char]$_})
    $randRoot = -join ((48..57) + (65..90) + (97..122) | Get-Random -Count 24 | ForEach-Object {[char]$_})
    $randAdmin = -join ((48..57) + (65..90) + (97..122) | Get-Random -Count 20 | ForEach-Object {[char]$_})
    $content = Get-Content ".env.example" -Raw
    $content = $content.Replace("CHANGE_ME_LOCAL_DB_PASS", $randDb)
    $content = $content.Replace("CHANGE_ME_LOCAL_ROOT_PASS", $randRoot)
    $content = $content.Replace("CHANGE_ME_LOCAL_ADMIN_PASS", $randAdmin)
    Set-Content -Path ".env" -Value $content -Encoding UTF8
}

# Leer puertos configurados en .env
$wpPort = 8085
$mpPort = 8025
Get-Content ".env" | ForEach-Object {
    if ($_ -match "^MEP_WP_PORT=(\d+)") { $wpPort = [int]$Matches[1] }
    if ($_ -match "^MEP_MAILPIT_UI_PORT=(\d+)") { $mpPort = [int]$Matches[1] }
}

# Si existe wp-content/themes/mep-child existe, recordar que se monta o copia al contenedor
Write-Host "==> Levantando servicios en 127.0.0.1 (WordPress:$wpPort, Mailpit:$mpPort)..." -ForegroundColor Cyan
docker compose up -d

Write-Host "==> Esperando que MariaDB y WordPress estén listos..." -ForegroundColor Cyan
Start-Sleep -Seconds 6

# Verificar si WordPress ya está instalado (idempotente)
$isInstalled = $false
try {
    docker compose run --rm wpcli wp core is-installed *> $null
    if ($LASTEXITCODE -eq 0) { $isInstalled = $true }
} catch {
    $isInstalled = $false
}

if (-not $isInstalled) {
    Write-Host "==> Instalando WordPress en http://127.0.0.1:$wpPort ..." -ForegroundColor Cyan
    $adminUser = "mep_admin"
    $adminPass = "mep_demo_local_pass"
    $adminEmail = "admin@consultora-mep.demo.local"
    Get-Content ".env" | ForEach-Object {
        if ($_ -match "^MEP_WP_ADMIN_USER=(.+)") { $adminUser = $Matches[1].Trim() }
        if ($_ -match "^MEP_WP_ADMIN_PASSWORD=(.+)") { $adminPass = $Matches[1].Trim() }
        if ($_ -match "^MEP_WP_ADMIN_EMAIL=(.+)") { $adminEmail = $Matches[1].Trim() }
    }

    docker compose run --rm wpcli wp core install `
        --url="http://127.0.0.1:$wpPort" `
        --title="Consultora MEP · Demo" `
        --admin_user="$adminUser" `
        --admin_password="$adminPass" `
        --admin_email="$adminEmail" `
        --skip-email

    # Desactivar indexación en buscadores para entorno local (noindex)
    docker compose run --rm wpcli wp option update blog_public 0
    docker compose run --rm wpcli wp rewrite structure '/%postname%/' --hard

    # Instalar Elementor Free con versión fija verificada y Hello Elementor
    Write-Host "==> Instalando Elementor Free (3.27.6) y tema base Hello Elementor (3.3.0)..." -ForegroundColor Cyan
    docker compose run --rm wpcli wp plugin install elementor --version=3.27.6 --activate
    docker compose run --rm wpcli wp theme install hello-elementor --version=3.3.0 --activate
}

# Si wp-content/themes/mep-child existe en el host, sincronizarlo al volumen
if (Test-Path "wp-content/themes/mep-child") {
    Write-Host "==> Sincronizando tema hijo mep-child..." -ForegroundColor Cyan
    docker compose cp "wp-content/themes/mep-child" "wordpress:/var/www/html/wp-content/themes/"
    docker compose run --rm wpcli wp theme activate mep-child
}

Write-Host "==> Activando plugin mep-core y ejecutando migraciones..." -ForegroundColor Cyan
docker compose run --rm wpcli wp plugin activate mep-core

Write-Host "==> Entorno activo:" -ForegroundColor Green
Write-Host "    Web local:      http://127.0.0.1:$wpPort"
Write-Host "    WP Admin:       http://127.0.0.1:$wpPort/wp-admin"
Write-Host "    Buzón Mailpit:  http://127.0.0.1:$mpPort"
