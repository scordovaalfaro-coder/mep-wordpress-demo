# Guía de Instalación y Operación Local en Windows (`SETUP.md`)

Esta guía describe cómo levantar el entorno local reproducible de **Consultora MEP · Demo** en `127.0.0.1`, tanto con **Docker Compose** (opción principal) como con **LocalWP** (alternativa si no usas Docker Desktop).

## Opción A: Con Docker Desktop (Recomendada)

### 1. Versiones fijas configuradas
* **WordPress + PHP:** `wordpress:6.7.2-php8.3-apache` (WordPress 6.7.2 sobre PHP 8.3)
* **Base de datos:** `mariadb:11.4.5` (accesible solo en la red interna `mep_net`; no publica puerto `3306` al host)
* **Buzón SMTP local:** `axllent/mailpit:v1.22.3` (interfaz web en `127.0.0.1:8025`, SMTP interno en puerto `1025` sin salida a internet)
* **WP-CLI:** `wordpress:cli-2.11.0-php8.3`
* **Elementor Free:** `3.27.6` · **Tema base:** `hello-elementor` `3.3.0`

### 2. Comandos en PowerShell
1. Abre PowerShell (no requiere permisos de Administrador) en la carpeta del proyecto.
2. Inicia el entorno e instala WordPress + Elementor Free + `mep-core`:
   ```powershell
   .\scripts\start.ps1
   ```
3. Siembra los datos demo de forma idempotente (4 disciplinas, 6 proyectos demo, 5 utilitarios con paquetes inofensivos y páginas base):
   ```powershell
   .\scripts\seed.ps1
   ```
4. Ejecuta la batería de 20 pruebas funcionales del plugin:
   ```powershell
   .\scripts\test.ps1
   ```
5. Para respaldar y probar la restauración sobre una base temporal aislada (`mep_verify_restore`) sin tocar tu instalación activa:
   ```powershell
   .\scripts\backup.ps1
   # Reemplaza <timestamp> por el nombre de la carpeta generada en ./backups/
   .\scripts\restore.ps1 -BackupFolder <timestamp>
   ```
6. Para detener los contenedores conservando intactos los datos:
   ```powershell
   .\scripts\stop.ps1
   ```

## Opción B: Alternativa con LocalWP (Sin Docker)

Si en tu PC no tienes Docker Desktop instalado o prefieres no activar WSL2/Hyper-V:

1. **Crear el sitio en LocalWP:**
   * Abre **LocalWP** → **Create a new site** → Nombre: `consultora-mep-local`.
   * Elige **Custom** → PHP `8.2` u `8.3`, servidor `Apache` o `Nginx`, base de datos `MariaDB 10.11` (LocalWP vincula la base de datos únicamente a `127.0.0.1` / socket local y ya incluye **Mailpit** integrado).
   * En **Site Domain**, usa `localhost` (Routing Mode: `localhost` en Preferences → Advanced) para operar exclusivamente en loopback.
2. **Copiar el plugin `mep-core`:**
   * Copia la carpeta `wp-content/plugins/mep-core` dentro de `app/public/wp-content/plugins/mep-core` de tu sitio en LocalWP.
3. **Activar e inicializar desde Open Site Shell de LocalWP:**
   ```bash
   wp option update blog_public 0
   wp plugin install elementor --version=3.27.6 --activate
   wp theme install hello-elementor --version=3.3.0 --activate
   wp plugin activate mep-core
   wp eval "print_r(MEP_Seed::run());"
   wp eval-file /ruta/a/mep-local/tests/functional/run-tests.php
   ```
