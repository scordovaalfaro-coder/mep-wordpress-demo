# MEP WordPress Demo

Sitio corporativo de práctica para una consultora de ingeniería MEP (instalaciones eléctricas, sanitarias, mecánicas y estructuras). Está hecho en **WordPress + Elementor Free** con un plugin y un tema hijo propios, y el cliente puede editarlo con clics.

> **Alcance:** es una demo local con datos ficticios (marca temporal «Consultora MEP · Demo»). No es un cliente real, no está publicada en internet y las descargas son fichas de texto de ejemplo, no rutinas AutoLISP reales.

![Inicio en escritorio](docs/capturas/inicio-escritorio.jpg)

## Qué hace

- **Plugin `mep-core`:**
  - tipos de contenido para *Proyectos* y *Utilitarios* y la taxonomía *Disciplinas*;
  - página de configuración (WhatsApp, correo, límites de envío);
  - registro de envíos con reintentos.
- **Formularios por API REST** (`mep/v1`): contacto, newsletter y descargas, con límite de envíos y validación en servidor.
- **Correo:**
  - en local se captura con Mailpit;
  - hay un adaptador para Brevo, preparado pero sin probar con una cuenta real.
- **Tema hijo `mep-child`:**
  - lo usan 5 shortcodes (proyectos, utilitarios, formulario de contacto, newsletter y enlaces de contacto);
  - diseño adaptable de 320 a 1440 px;
  - fuente y fotos locales.
- **Páginas en Elementor Free:**
  - *Inicio* y *Utilitarios*, que se crean con un script;
  - se exportan a JSON y se reimportan sin diferencias;
  - una guía explica cómo editarlas (`docs/EDITING.md`).
- **Entorno local con Docker:** WordPress 6.7.2, MariaDB, Mailpit y WP-CLI, todo publicado solo en `127.0.0.1`, con scripts para iniciar, sembrar datos, probar, respaldar y restaurar.
- **Vista previa sin WordPress:** solo con Node.js, para revisar la interfaz.

## Pruebas

| Prueba | Resultado | Dónde se ejecutó |
|---|---|---|
| `npm test`: helpers de interfaz y servidor de vista previa | 25/25 | Node 22 |
| `tests/ui/e2e-wp.mjs`: navegador sobre WordPress (formularios, descargas, errores de correo) | 21/21 con el buzón activo y 21/21 con el buzón caído | WordPress 6.7.2 sin Docker |
| `tests/ui/editor-wp.mjs`: edición con clics en Elementor y publicación | 11/11 | WordPress 6.7.2 sin Docker |
| `tests/functional/run-tests.php`: plugin con WP-CLI | Pasan en la primera ejecución; dos fallan al repetir | WordPress 6.7.2 sin Docker |

**Pendiente:** ejecutar el entorno Docker completo (`scripts/start.ps1`), los respaldos y Mailpit real, que todavía no se han probado.

## Cómo usarlo

**Vista previa rápida (sin WordPress, Node.js 22+):**

```bash
node preview/build.mjs
node scripts/preview.mjs   # abre http://127.0.0.1:8886/
```

**WordPress local (Windows + Docker Desktop):** copia `.env.example` a `.env`, cambia las contraseñas y sigue `docs/SETUP.md`.

```powershell
.\scripts\start.ps1   # instala WordPress, Elementor y mep-core
.\scripts\seed.ps1    # datos de demostración
.\scripts\test.ps1    # pruebas del plugin
```

## Estructura

```text
wp-content/plugins/mep-core/   Plugin: contenido, REST, formularios, correo y registros
wp-content/themes/mep-child/   Tema hijo: vistas, CSS, JavaScript, fuente y fotos
content/                       Scripts que crean y exportan las páginas de Elementor
preview/                       Vista previa estática de la interfaz
scripts/                       Iniciar, sembrar, probar, respaldar y restaurar
tests/                         Pruebas de interfaz, navegador, editor y plugin
docs/                          Instalación, guía de edición, créditos y capturas
```

## Cómo se hizo

Lo desarrollé con asistentes de IA (ChatGPT y Claude) como herramienta de desarrollo. Mi trabajo fue:
- definir el alcance y el diseño;
- coordinar las entregas entre ellos;
- pedir revisiones;
- comprobar los resultados.

Lo publico como práctica de WordPress a medida, no como trabajo para un cliente.

## Créditos

- Fotografías de referencia: Unsplash (ver `docs/PHOTO-CREDITS.md`).
- Tipografía Archivo: SIL Open Font License 1.1.
- WordPress, Elementor y Hello Elementor: licencias GPL.
