# Guía de edición · Consultora MEP · Demo

Todo se cambia desde el escritorio de WordPress (`/wp-admin`), sin tocar PHP, JSON ni CSS. Las rutas usan los nombres del WordPress en español; entre paréntesis va el nombre en inglés, que es el que aparece si el escritorio no está traducido.

> Estado (22/10/2026): ✅ = comprobado con clics o en el navegador. Las filas de Elementor se comprobaron con clics sobre copias de las páginas, en un WordPress 6.7.2 completo (el ZIP oficial, la misma versión que usa el Docker del proyecto) con Elementor 3.27.6, Hello Elementor 3.3.0 y el plugin real `mep-core`, en un entorno de pruebas sin Docker. Sin marca = función del tema que todavía no se recorrió con clics. Ese escritorio estaba en inglés: los nombres en español de los botones de Elementor («Publicar», «Seleccionar», «Estructura»…) son su traducción y no se vieron en pantalla. La parte principal se repite sola con `node tests/ui/editor-wp.mjs` (ver `README.md`).

## Antes de editar en Elementor

- **Guardar = «Publicar»** («Publish»), el botón de arriba a la derecha. En Elementor 3.27.6 se llama así también en una página ya publicada (no hay botón «Actualizar») y está gris hasta que hay un cambio. ✅
- **Ctrl+S y «Guardar borrador» no cambian la web.** En una página publicada, Ctrl+S y «Guardar borrador» («Save Draft», en la flecha junto a Publicar) solo guardan un borrador automático. Si al abrir el editor aparece «Esto es solo un borrador…» («This is just a draft…»), hay cambios sin publicar: revisarlos y pulsar Publicar. ✅
- **Elegir un contenedor** (una sección o un bloque): un clic en su fondo no lo elige. Hay que pasar el ratón por encima y pulsar el asa ⋮⋮ («Editar contenedor») que aparece en su borde superior, o abrir **Estructura** («Structure», icono de capas de la barra superior) y pulsar su nombre. Cada contenedor del diseño tiene un nombre que dice qué es y entre paréntesis sus clases, por ejemplo «Portada (hero wrap)», «Disciplinas (section wrap)» o «Disciplina: Estructuras (service)». ✅ (captura: `artifacts/claude-elementor/editor-inicio-estructura-1440.png`)

## Contenido → pantalla → clics

| Contenido | Dónde se edita | Clics |
|---|---|---|
| Títulos (por ejemplo «Ingeniería que encaja») | Páginas → Inicio → **Editar con Elementor**, widget **Título** («Heading») | Clic en el título → panel izquierdo «Título» → escribir → **Publicar**. Los saltos de línea de los títulos son `<br>` dentro del texto. El título grande tiene dos partes, `<span>Ingeniería</span> <span>que encaja</span>`, y el tema pone la segunda en otra línea con sangría, así que conviene conservar los dos `<span>`. ✅ |
| Párrafos (hero, nosotros, disciplinas, contacto) | Igual, widget **Editor de texto** («Text Editor») | Clic en el párrafo → editar en el panel → **Publicar**. Los enlaces dentro del texto, como «Explorar las capas», se editan ahí mismo; en la pestaña «Texto» («Text») del panel se ven como HTML, sin los `<p>`, que WordPress añade solo. ✅ |
| Fotografías de secciones | Igual, widget **Imagen** («Image») | Clic en la imagen → en el panel, pasar el ratón por la miniatura y pulsar «Elegir imagen» («Choose Image») → se abre «Insertar medios»: elegir en «Biblioteca de medios» o subir en «Subir archivos» → **Seleccionar** («Select») → **Publicar**. ✅ |
| Texto alternativo de las fotos | **Medios** → abrir la foto → «Texto alternativo» | Escribir y salir del campo; se guarda solo. La web lo muestra enseguida: el tema vacía la caché de Elementor al cambiar un texto alternativo. Un texto escrito a mano en Medios se conserva aunque se reconstruyan las páginas. ✅ |
| Botones (texto y destino) | Igual, widget **Botón** («Button») | Clic → «Texto» y «Enlace» (`#contacto`, `/utilitarios/`) → **Publicar**. Los enlaces son relativos, así que siguen valiendo en otro dominio. La flecha de «Consultar proyecto» es `<span class="arrow" aria-hidden="true">↗</span>` dentro del texto; si se borra, el botón queda sin flecha. ✅ |
| Contadores de «Nosotros» | Igual, widget **Contador** («Counter») | Clic en la cifra → «Número inicial» y «Número final» con el mismo valor, y «Título» → **Publicar**. Las páginas traen los dos números iguales para que la cifra sea correcta sin JavaScript, en capturas y con movimiento reducido. Si solo se cambia «Número final», la cifra empieza en el número inicial anterior. Con «Número inicial» en 0, la cifra cuenta desde cero al aparecer en pantalla, pero también con movimiento reducido activado (Elementor no lo respeta) y sin JavaScript se queda en 0: por eso se recomienda dejar los dos números iguales. Mantener el aviso de cifras demo hasta tener datos reales. ✅ |
| Cuatro disciplinas | Igual, contenedor «Disciplinas · tarjetas (services)» | Cada disciplina es un contenedor «Disciplina: … (service)» con un Título y un Editor de texto con su lista. ✅ |
| Separación entre secciones y márgenes laterales | Igual, el **Contenedor** de la sección, pestaña **Avanzado** («Advanced») | Ver «Margen y relleno de una sección», más abajo. ✅ |
| Proyectos de la galería | Menú **Proyectos MEP** (plugin) | Añadir Proyecto / editar → título, extracto (texto de la tarjeta), contenido (texto del detalle), imagen destacada, caja «Disciplinas MEP», ubicación y año, «Orden» en Atributos → **Publicar**. Borrador = no aparece. ✅ la galería muestra solo publicados, en su orden, con disciplina, ubicación y año. |
| Utilitarios | Menú **Utilitarios AutoLISP** (plugin) | Añadir Utilitario → título, extracto (descripción), caja «Disciplinas MEP», caja «Ficha Técnica y Archivo del Utilitario» (versión, compatibilidad, archivo ZIP/TXT/LSP y video de YouTube opcional) → **Publicar**. ✅ sin archivo muestra «Archivo pendiente»; sin video, «Demostración pendiente». |
| WhatsApp, teléfono, correo, dirección y mensaje inicial | **Consultora MEP → Configuración** (única fuente) | Editar el campo → **Guardar**. Se reflejan en el botón flotante y en el pie. Sin WhatsApp ni teléfono, el botón ofrece solo el formulario. ✅ probado cambiando el número de WhatsApp desde esa pantalla. |
| Menú de la cabecera | Apariencia → Menús → «Navegación principal MEP» | Añadir enlaces personalizados (`/#servicios`, `/#proyectos`, `/utilitarios/`). El botón «Consultar proyecto» es fijo del tema. |
| Logo y línea de la marca | Apariencia → Personalizar → Identidad del sitio | «Logo», «Título del sitio» y «Descripción corta» |
| Textos del pie | Apariencia → Personalizar → **MEP · Pie de página** | Título, descripción, nota, título y texto de suscripción |
| Textos de consentimiento del formulario | **Consultora MEP → Configuración** | «Texto de consentimiento de privacidad (Contacto)» y «Texto de consentimiento de marketing», con su «Versión vigente del texto de consentimiento». El formulario muestra exactamente ese texto. ✅ |
| Meta descripción (SEO) | Página → editar con WordPress → caja **Extracto** | Un párrafo de 150–160 caracteres. Si se instala un plugin SEO, el tema deja de imprimir la suya para no duplicar. |
| Consultas y suscripciones recibidas | **Consultora MEP → Registros y Reintentos** | Solo administradores. Muestra estado de guardado y de notificación; desde ahí se reintenta un aviso pendiente. ✅ los envíos de la prueba aparecen ahí. |
| Página Utilitarios (título, texto, imagen) | Páginas → Utilitarios → Editar con Elementor | Igual que el inicio. El catálogo es el widget **Shortcode** `[mep_utilities]`: se ve en la vista previa del editor, pero no se edita ahí, sino en Utilitarios AutoLISP. Después de publicar, la búsqueda y el filtro siguen funcionando. ✅ |

## Margen y relleno de una sección

Los contenedores con la clase `section` tienen el margen vertical del diseño (entre 88 y 160 px según el ancho de pantalla; 144 px a 1440 px) y los que llevan `wrap`, el relleno lateral del diseño. Mientras los campos de Margen («Margin») y Relleno («Padding») estén **vacíos**, valen los del diseño. El editor no muestra ese valor: los campos aparecen vacíos. ✅ (captura: `artifacts/claude-elementor/editor-seccion-margen-1440.png`)

**Cambiar el margen** (o el relleno lateral):

1. Elegir el contenedor (asa ⋮⋮ o Estructura, ver arriba) → pestaña **Avanzado** → «Margen» (o «Relleno»).
2. Pulsar el icono de cadena para desenlazar los valores. **Elementor pone 0 en los cuatro campos en cuanto se desenlaza**, y la sección se queda sin margen.
3. Escribir siempre los dos valores: Arriba y Abajo para el margen, Izquierda y Derecha para el relleno. El lado que quede en 0 queda en 0 en la web.
4. **Publicar**.

**Volver al valor del diseño:** pulsar otra vez la cadena para enlazar los valores, borrar el número de «Arriba» para que los cuatro campos queden vacíos, y **Publicar**. Borrar números con la cadena desenlazada no sirve: Elementor vuelve a poner 0.

**Por dispositivo:** un valor puesto en escritorio vale también en tableta y móvil (por ejemplo, 64 px de relleno lateral también en el teléfono). Para dar al móvil su propio valor, pulsar el icono de pantalla junto a «Margen» o «Relleno», elegir móvil y escribir ahí. ✅

## Qué se cambia en Elementor y qué no

**Sí se cambia desde el editor:** los textos de títulos y párrafos, las imágenes, el texto y el enlace de los botones, el número y el título de los contadores, el margen vertical de las secciones (clase `section`) y el relleno lateral (clase `wrap`). ✅

**La disposición de los bloques del diseño la fija el tema.** Los contenedores que llevan clases del diseño (`hero`, `hero-intro`, `intro-grid`, `intro-copy`, `stats`, `coordination`, `coordination-layout`, `coordination-copy`, `section`, `section-heading`, `services`, `service`, `resources-band`, `resources-copy`, `contact-grid`, `contact-copy`, `catalog-hero`, `catalog-hero__copy`) toman la retícula, las columnas y la separación de `site.css`. En ellos, los controles de la pestaña **Disposición** («Layout») no cambian nada: ni Dirección, ni Justificar, ni Alinear, ni Espacios, ni «Disposición del contenedor» («Container Layout») = Grid. ✅ Ojo: el editor no avisa de esto, así que esos controles parecen no funcionar, y el campo de espacio muestra 20 aunque la separación real sea otra. Para otra disposición, se añade un contenedor nuevo sin esas clases.

**Un contenedor nuevo sin esas clases se comporta como en cualquier sitio Elementor**, con la columna, el relleno y la separación por defecto, y sus controles de Disposición funcionan. ✅ Dentro de él, un widget Botón toma el aspecto del botón del tema si se le pone la clase `mep-button` (Avanzado → Clases CSS), y un Contador toma el de las cifras de «Nosotros» con la clase `mep-counter`. ✅

Las «Clases CSS» de la pestaña Avanzado (por ejemplo `hero`, `intro-grid`, `hero-main`, `mep-button`) conectan cada bloque con el diseño del tema. Si se borran, el bloque pierde su composición.

Los widgets **Shortcode** (`[mep_projects]`, `[mep_utilities]`, `[mep_contact_form]` y los dos del plano) muestran datos o componentes del sistema. Moverlos de lugar está bien; cambiar su texto los rompe.

**Plano de capas («Un plano. Cuatro miradas.»).** Son dos widgets Shortcode: `[mep_layer_plan part="controls"]` pone los botones de las capas bajo el texto (dentro del contenedor «Plano de capas · texto y botones», con la clase `plan-controls`) y `[mep_layer_plan part="plan"]` pone el plano en la columna derecha (clase `plan-widget reveal`). Los dos tienen que estar en la misma página, una sola vez cada uno, para que los botones enciendan y apaguen las capas del plano. Sin `part`, el shortcode imprime los botones y el plano juntos; se mantiene por compatibilidad. El título y el texto de esa sección son widgets normales. ✅ los dos se ven en su sitio en la vista previa del editor, y en la web los botones encienden y apagan las capas.

## Agregar contenido sin código

- **Proyecto nuevo**: Proyectos MEP → Añadir Proyecto → completar → Publicar. Aparece en la galería en la posición de su «Orden».
- **Utilitario nuevo**: Utilitarios AutoLISP → Añadir Utilitario → subir el archivo ZIP/TXT → Publicar. Aparece en `/utilitarios` con búsqueda y filtro.
- **Sección nueva**: en Elementor, pulsar «+» entre dos secciones, elegir un **Contenedor** («Container») y arrastrar dentro widgets gratuitos (Título, Editor de texto, Imagen, Botón, Contador). Se comporta como un contenedor normal de Elementor. Llega encajonado a 1140 px, así que su contenido no empieza en el mismo borde que el resto; para alinearlo, en su pestaña Disposición poner «Ancho del contenido» («Content Width») en «Ancho completo» («Full Width») y, en Avanzado → Clases CSS, la clase `wrap`. Para que botones y contadores se vean como los del tema, usar las clases `mep-button` y `mep-counter`. ✅

## Reconstruir las páginas (WP-CLI)

Esto lo hace quien administra el sitio, no quien edita con clics. Desde la raíz del repositorio, con Elementor y el tema `mep-child` activos:

- `wp eval-file content/elementor/build-pages.php` crea Inicio y Utilitarios como páginas de Elementor. Una página que ya tiene contenido de Elementor no se toca.
- `wp eval-file content/elementor/build-pages.php force` reconstruye las dos páginas desde el script y **reemplaza todo lo que se haya cambiado a mano en Elementor**. Si hay cambios que conservar, exportar antes (sección siguiente).

Las fotos se buscan en Medios por su título y, si no están, se importan desde el tema. Solo se reemplaza un texto alternativo vacío o el genérico anterior; el escrito a mano en Medios se conserva. Con Docker, los comandos completos (copiar `content/` al contenedor y usar el servicio `wpcli`) están en el `README.md`. Comprobado el 22/10/2026 en WordPress 6.7.2 con Elementor 3.27.6 que el script crea las dos páginas; que conserve un texto alternativo escrito a mano sale del código de `content/media/photo-alts.php`. Con Docker todavía no se ha ejecutado.

## Exportar y reimportar las páginas

Exportar (WP-CLI, desde la raíz del repositorio):

- `wp eval-file content/elementor/export-pages.php` escribe `content/elementor/export/inicio.json` y `utilitarios.json`, con la misma forma que «Exportar plantilla» de Elementor.
- `wp eval-file content/elementor/export-pages.php verify` además importa cada JSON como plantilla nueva con el importador de Elementor, compara estructura, clases, textos, imágenes y el ajuste de página que oculta el título, y borra las plantillas de prueba. Las páginas originales no cambian. Con `verify keep` se conservan las plantillas importadas para revisarlas.

Comprobado el 22/10/2026 en WordPress 6.7.2 con Elementor 3.27.6: `inicio.json` (61 elementos) y `utilitarios.json` (11 elementos) se reimportaron con 0 diferencias. Los JSON del repositorio se exportaron desde `http://127.0.0.1:8085`, la dirección que usa el Docker del proyecto.

**Importar con clics en otro WordPress** ✅: Plantillas → Plantillas guardadas («Templates → Saved Templates») → «Importar plantillas» («Import Templates») → elegir el JSON de `content/elementor/export/` → «Importar ahora» («Import Now»). Salen dos avisos:

- «Los archivos JSON pueden no ser seguros» («JSON files may be unsafe») → «Continuar» («Continue»).
- «Activar la subida de archivos sin filtrar» («Enable Unfiltered File Uploads») → «Importar sin activar» («Import Without Enabling»). Estas plantillas no traen archivos SVG ni JSON, y activar esa opción cambia la seguridad de todo el sitio.

Las imágenes del JSON apuntan al sitio de origen:

- Si esa dirección es accesible, Elementor las copia a Medios como fotos **nuevas, sin texto alternativo** (también en el mismo sitio, donde quedan duplicadas). Después de importar, abrir cada copia en Medios y escribir su texto alternativo.
- Si no es accesible, no hay ningún error: cada widget Imagen queda con el recuadro gris de Elementor y hay que volver a elegir la foto.

**Insertar la plantilla en una página:** Editar con Elementor → icono de carpeta → «Mis plantillas» («My Templates») → Insertar → «¿Aplicar también los ajustes de esta página?» → «Aplicar» («Apply»), que trae también el título oculto. **Bloqueado en el entorno de pruebas:** sin conexión a internet, «Mis plantillas» se queda en «Cargando» porque Elementor 3.27.6 da un error (HTTP 500) si nunca descargó su biblioteca remota. Con internet probablemente funciona, pero no se ha comprobado. Si se queda cargando, la alternativa es abrir la plantilla desde Plantillas guardadas con Elementor, copiar sus contenedores (clic derecho → Copiar) y pegarlos en la página (camino sin probar). El resultado de insertar (con el mismo comando del editor) sí se comprobó en la web: mismas clases, textos y enlaces; solo se pierden los textos alternativos.
