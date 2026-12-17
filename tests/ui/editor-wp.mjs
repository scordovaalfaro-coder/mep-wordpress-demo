/**
 * Prueba de clics del editor de Elementor sobre un WordPress real con el tema mep-child.
 *
 * Uso:
 *   MEP_WP_URL=http://127.0.0.1:8085 MEP_WP_CLI="docker compose run --rm wpcli wp" node tests/ui/editor-wp.mjs
 *   MEP_WP_URL=http://127.0.0.1:8085 MEP_WP_PATH=/ruta/a/wordpress node tests/ui/editor-wp.mjs   (WP-CLI local)
 *
 * Requiere WP-CLI: crea un administrador temporal (usuario y contraseña al azar) y una copia publicada de la
 * portada (opción page_on_front) con un slug al azar, la edita con clics en Elementor y la comprueba sin sesión:
 * título, margen de una sección (cambiarlo y volver al del diseño, como explica docs/EDITING.md), contenedor nuevo y Publicar.
 * Al terminar borra la copia y el usuario aunque falle una comprobación; las páginas originales no se tocan.
 * Lo único que queda es el contador interno de Elementor «e_editor_counter», que suma 1 cada vez que se abre el editor.
 * Los pasos son clics y teclado reales (también el arrastre del widget Título); no se usa la API $e de Elementor.
 * MEP_SHOTS_DIR=<carpeta> guarda capturas del editor y de la página pública (opcional).
 * Requiere Playwright instalado aparte; el proyecto no lo añade como dependencia.
 */
import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { mkdirSync } from 'node:fs';
import assert from 'node:assert/strict';

const base = (process.env.MEP_WP_URL || 'http://127.0.0.1:8080').replace(/\/$/, '');
const cliPrefix = process.env.MEP_WP_CLI
  ? process.env.MEP_WP_CLI.split(' ').filter(Boolean)
  : process.env.MEP_WP_PATH ? ['wp', '--allow-root', `--path=${process.env.MEP_WP_PATH}`] : null;
const shotsDir = process.env.MEP_SHOTS_DIR || '';
const results = [];

if (!cliPrefix) {
  console.error('FALLA · Esta prueba necesita WP-CLI para crear y borrar el usuario y la página temporales.');
  console.error('Define MEP_WP_PATH (WP-CLI local) o MEP_WP_CLI (por ejemplo "docker compose run --rm wpcli wp").');
  process.exit(2);
}

const wp = (...args) => execFileSync(cliPrefix[0], [...cliPrefix.slice(1), ...args], { encoding: 'utf8' }).trim();
const php = (code) => wp('eval', code);

try { wp('core', 'is-installed'); } catch (error) {
  console.error(`FALLA · WP-CLI no responde (${cliPrefix.join(' ')}): ${error.message.split('\n')[0]}`);
  process.exit(2);
}

let failShot = null;
async function check(name, fn) {
  try { await fn(); results.push(['OK', name]); }
  catch (error) {
    results.push(['FALLA', name, error.message.split('\n')[0]]);
    if (failShot) await failShot(`falla-${results.length}`);
  }
}

const tag = randomBytes(4).toString('hex');
const login = `mep_editor_${tag}`;
const password = randomBytes(18).toString('base64url');
const slug = `prueba-editor-${tag}`;
const newTitle = `Un plano.<br>Editado con clics ${tag}`;
const newTitleText = `Un plano.Editado con clics ${tag}`;
const testHeading = 'Contenedor de prueba';
const sectionHeading = 'Decisiones conectadas';
const host = new URL(base).host;
const META_KEYS = ['_elementor_data', '_elementor_edit_mode', '_elementor_template_type', '_elementor_version', '_elementor_page_settings', '_wp_page_template'];

// Copia publicada de la portada: mismo contenido y mismos metadatos de Elementor, slug al azar.
const copyFrontPage = () => php(`
$src = (int) get_option('page_on_front');
$s = $src ? get_post($src) : null;
if (!$s || 'page' !== $s->post_type || 'builder' !== get_post_meta($src, '_elementor_edit_mode', true)) { echo 'ERROR: page_on_front no es una página de Elementor'; return; }
$id = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Prueba editor ${tag}', 'post_name' => '${slug}', 'post_content' => wp_slash($s->post_content), 'post_excerpt' => wp_slash($s->post_excerpt)), true);
if (is_wp_error($id)) { echo 'ERROR: ' . $id->get_error_message(); return; }
foreach (json_decode('${JSON.stringify(META_KEYS)}', true) as $k) { $v = get_post_meta($src, $k, true); if ('' !== $v) update_post_meta($id, $k, wp_slash($v)); }
echo $id;`);

let userId = null;
let pageId = null;
let browser = null;
// Borra la copia y el usuario temporales; se llama en finally y también si se interrumpe la prueba.
function cleanup() {
  const problems = [];
  if (pageId) { try { wp('post', 'delete', String(pageId), '--force'); pageId = null; } catch (error) { problems.push(`página ${pageId}: ${error.message.split('\n')[0]}`); } }
  if (userId) { try { wp('user', 'delete', String(userId), '--yes'); userId = null; } catch (error) { problems.push(`usuario ${userId}: ${error.message.split('\n')[0]}`); } }
  return problems;
}
for (const signal of ['SIGINT', 'SIGTERM']) process.on(signal, () => { cleanup(); process.exit(130); });
const shot = async (p, name, options = {}) => { if (shotsDir) await p.screenshot({ path: `${shotsDir}/${name}.png`, ...options }).catch(() => {}); };

try {
  if (shotsDir) mkdirSync(shotsDir, { recursive: true });
  userId = Number(wp('user', 'create', login, `${login}@example.test`, '--role=administrator', `--user_pass=${password}`, '--porcelain'));
  const copied = copyFrontPage();
  if (!/^\d+$/.test(copied)) throw new Error(copied || 'no se pudo copiar la portada');
  pageId = Number(copied);

  browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || undefined });

  // Medidas del diseño antes de editar, sin sesión.
  const measurePublic = async (p) => p.evaluate(({ sectionHeading, testHeading }) => {
    // En un contenedor «boxed» Elementor pone el relleno vertical y la dirección en .e-con-inner y el lateral en el propio .e-con.
    const box = (el) => {
      const c = getComputedStyle(el); const inner = el.querySelector(':scope > .e-con-inner') || el; const ci = getComputedStyle(inner);
      return { id: el.dataset.id, mt: c.marginTop, mb: c.marginBottom, fd: ci.flexDirection, display: ci.display, padding: [ci.paddingTop, c.paddingRight, ci.paddingBottom, c.paddingLeft] };
    };
    const section = [...document.querySelectorAll('.e-con.section')].find((el) => el.textContent.includes(sectionHeading));
    const parents = [...document.querySelectorAll('.e-con.e-parent')];
    const added = parents.find((el) => [...el.querySelectorAll('.elementor-heading-title')].some((h) => h.textContent.trim() === testHeading));
    const titles = [...document.querySelectorAll('.elementor-heading-title')].map((h) => h.textContent.replace(/\s+/g, ' ').trim());
    return { section: section && box(section), added: added && { ...box(added), last: parents.at(-1) === added }, titles };
  }, { sectionHeading, testHeading });
  const publicContext = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const before = await (async () => {
    const p = await publicContext.newPage();
    await p.goto(`${base}/${slug}/`, { waitUntil: 'networkidle' });
    const m = await measurePublic(p);
    await publicContext.close();
    return m;
  })();
  if (!before.section) throw new Error(`la copia no tiene un contenedor .section con «${sectionHeading}»`);

  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await context.newPage();
  failShot = (name) => shot(page, name);
  const errors = [];
  const ignored = (text, url = '') => {
    if (/\/favicon\.ico/.test(url) || /favicon\.ico/.test(text)) return true;
    try { if (url && new URL(url).host !== host) return true; } catch { /* URL no válida: se cuenta */ }
    return false;
  };
  page.on('pageerror', (e) => {
    if (/hasClass/.test(e.message) && /wp-auth-check/.test(e.stack || '')) return; // latido del núcleo de WordPress
    errors.push(`pageerror: ${e.message}`);
  });
  page.on('console', (m) => { if (m.type() === 'error' && !ignored(m.text(), m.location().url)) errors.push(`console: ${m.text()} (${m.location().url})`); });
  page.on('response', (r) => { if (r.status() >= 400 && !ignored('', r.url())) errors.push(`http ${r.status()}: ${r.url()}`); });

  await page.goto(`${base}/wp-login.php`, { waitUntil: 'domcontentloaded' });
  await page.locator('#user_login').fill(login);
  await page.locator('#user_pass').fill(password);
  await Promise.all([page.waitForNavigation(), page.locator('#wp-submit').click()]);
  assert.ok(!/wp-login\.php/.test(page.url()) || /confirm_admin_email/.test(page.url()), 'no se pudo iniciar sesión con el usuario temporal');

  const preview = page.frameLocator('#elementor-preview-iframe');
  let previewFrame = null;

  await check('El editor abre sin errores JS (salvo favicon, hosts externos y wp-auth-check)', async () => {
    await page.goto(`${base}/wp-admin/post.php?post=${pageId}&action=elementor`, { waitUntil: 'domcontentloaded' });
    await page.waitForFunction(() => window.elementor && window.$e && document.querySelector('#elementor-preview-iframe')?.contentDocument?.querySelector('.elementor-element'), null, { timeout: 60000 });
    previewFrame = await (await page.locator('#elementor-preview-iframe').elementHandle()).contentFrame();
    await page.waitForTimeout(1500);
    // Modal promocional «Notifications» (#e-announcements-root): aparece unos segundos después; se cierra con «Skip».
    const skip = page.locator('#e-announcements-root').getByText('Skip', { exact: true });
    if (await skip.waitFor({ state: 'visible', timeout: 12000 }).then(() => true, () => false)) {
      await skip.click();
      await skip.waitFor({ state: 'hidden', timeout: 5000 });
    }
    // El panel «Structure» se abre solo para un usuario nuevo; se cierra para no tapar la vista previa.
    const closeStructure = page.getByRole('button', { name: 'Close structure' });
    if (await closeStructure.isVisible().catch(() => false)) await closeStructure.click();
    await shot(page, 'editor-01-abierto');
    assert.deepEqual(errors, []);
  });

  await check('La vista previa muestra el diseño: .e-con.hero en grid y h1 «Ingeniería que encaja»', async () => {
    const hero = preview.locator('.e-con.hero').first();
    assert.equal(await hero.evaluate((el) => getComputedStyle(el).display), 'grid');
    const h1 = preview.locator('h1');
    assert.equal(await h1.count(), 1, 'debe haber un solo h1');
    assert.equal((await h1.textContent()).replace(/\s+/g, ' ').trim(), 'Ingeniería que encaja');
  });

  await check('Clic en el título «Un plano. Cuatro miradas.» y cambio de «Title» en el panel', async () => {
    const heading = preview.locator('.elementor-widget-heading').filter({ hasText: /Un plano\.\s*Cuatro miradas\./ });
    assert.equal(await heading.count(), 1, 'no se encontró el título en la vista previa');
    const id = await heading.getAttribute('data-id');
    await heading.scrollIntoViewIfNeeded();
    await heading.click();
    const title = page.locator('#elementor-panel .elementor-control-title textarea');
    await title.waitFor({ state: 'visible', timeout: 10000 });
    assert.match(await title.inputValue(), /Un plano\.<br>\s*Cuatro miradas\./);
    await title.click();
    await page.keyboard.press('ControlOrMeta+a');
    await page.keyboard.type(newTitle);
    await preview.locator(`[data-id="${id}"] .elementor-heading-title`).filter({ hasText: `Editado con clics ${tag}` }).waitFor({ timeout: 10000 });
    const text = await preview.locator(`[data-id="${id}"] .elementor-heading-title`).textContent();
    assert.equal(text.replace(/\s+/g, ' ').trim(), newTitleText);
    await shot(page, 'editor-02-titulo');
  });

  // Selecciona un contenedor como en la guía: pasar el ratón y pulsar su asa «Edit Container» (⋮⋮); un clic en el fondo no lo selecciona.
  const selectContainer = async (section) => {
    await section.scrollIntoViewIfNeeded();
    await section.hover({ position: { x: 12, y: 40 } });
    const handle = section.locator(':scope > .elementor-element-overlay .elementor-editor-element-edit');
    await handle.waitFor({ state: 'visible', timeout: 5000 });
    await handle.click();
    await page.waitForFunction(() => document.querySelector('#elementor-panel-header-title')?.textContent.includes('Container'), null, { timeout: 10000 });
    assert.match(await section.getAttribute('class'), /elementor-element-editable/, 'el clic no seleccionó el contenedor');
    await page.locator('#elementor-panel .elementor-tab-control-advanced').click();
    const margin = page.locator('#elementor-panel .elementor-control-margin');
    await margin.waitFor({ state: 'visible', timeout: 10000 });
    return margin;
  };
  const marginFields = async (margin) => {
    const fields = {};
    for (const side of ['top', 'right', 'bottom', 'left']) fields[side] = await margin.locator(`input[data-setting="${side}"]`).inputValue();
    return fields;
  };
  const typeInto = async (input, value) => {
    await input.click();
    await page.keyboard.press('ControlOrMeta+a');
    if (value === '') await page.keyboard.press('Backspace'); else await page.keyboard.type(value);
    await page.keyboard.press('Tab');
  };
  const sectionInPreview = () => preview.locator(`.e-con.section[data-id="${before.section.id}"]`);
  let designPreview = null;

  await check(`Contenedor .section «${sectionHeading}» → Avanzado → Margen: desvincular (Elementor pone 0 en los cuatro lados), arriba 200 y abajo 40`, async () => {
    const section = sectionInPreview();
    // Valor del diseño en la vista previa (--space depende del ancho, y la vista previa es más estrecha que la ventana).
    designPreview = await section.evaluate((el) => ({ mt: getComputedStyle(el).marginTop, mb: getComputedStyle(el).marginBottom }));
    const margin = await selectContainer(section);
    const link = margin.locator('button.elementor-link-dimensions');
    assert.ok(!/unlinked/.test(await link.getAttribute('class')), 'el margen ya estaba desvinculado');
    await link.click();
    assert.deepEqual(await marginFields(margin), { top: '0', right: '0', bottom: '0', left: '0' }, 'al desvincular, Elementor debería escribir 0 en los cuatro lados');
    await typeInto(margin.locator('input[data-setting="top"]'), '200');
    await typeInto(margin.locator('input[data-setting="bottom"]'), '40');
    await page.waitForFunction((id) => getComputedStyle(document.querySelector('#elementor-preview-iframe').contentDocument.querySelector(`[data-id="${id}"]`)).marginBottom === '40px', before.section.id, { timeout: 10000 }).catch(() => {});
    await shot(page, 'editor-03-margen');
    const now = await section.evaluate((el) => ({ mt: getComputedStyle(el).marginTop, mb: getComputedStyle(el).marginBottom }));
    assert.deepEqual(now, { mt: '200px', mb: '40px' }, 'margen en la vista previa');
  });

  let addedId = null;
  await check(`Contenedor nuevo al final con un Título «${testHeading}»`, async () => {
    const parentIds = () => previewFrame.evaluate(() => [...document.querySelectorAll('.e-con.e-parent')].map((el) => el.dataset.id));
    const idsBefore = await parentIds();
    const addArea = preview.locator('#elementor-add-new-section');
    await addArea.scrollIntoViewIfNeeded();
    await addArea.locator('.elementor-add-section-button').click();
    const flex = addArea.locator('.flex-preset-button');
    if (await flex.isVisible().catch(() => false)) await flex.click();
    await addArea.locator('[data-preset="c100"]').click();
    await page.waitForFunction((n) => document.querySelector('#elementor-preview-iframe').contentDocument.querySelectorAll('.e-con.e-parent').length > n, idsBefore.length, { timeout: 10000 });
    const idsAfter = await parentIds();
    addedId = idsAfter.find((id) => !idsBefore.includes(id));
    assert.ok(addedId, 'no apareció un contenedor nuevo');
    assert.equal(idsAfter.at(-1), addedId, 'el contenedor nuevo no quedó al final');
    // Arrastrar el widget «Heading» del panel al contenedor vacío.
    await page.locator('#elementor-editor-wrapper-v2 button[aria-label="Add Element"]').click();
    const widget = page.locator('#elementor-panel .elementor-element-wrapper .elementor-element').filter({ has: page.locator('.title', { hasText: /^Heading$/ }) }).first();
    await widget.waitFor({ state: 'visible', timeout: 10000 });
    const target = preview.locator(`[data-id="${addedId}"]`);
    await target.scrollIntoViewIfNeeded();
    const heading = target.locator('.elementor-widget-heading');
    // Arrastre HTML5 con el ratón desde el panel hasta el iframe de la vista previa; un segundo intento si no cae.
    for (let attempt = 0; attempt < 2 && !(await heading.count()); attempt++) {
      const from = await widget.boundingBox();
      const to = await target.boundingBox();
      const [x0, y0, x1, y1] = [from.x + from.width / 2, from.y + from.height / 2, to.x + to.width / 2, to.y + to.height / 2];
      await page.mouse.move(x0, y0);
      await page.mouse.down();
      for (let i = 1; i <= 20; i++) await page.mouse.move(x0 + (x1 - x0) * i / 20, y0 + (y1 - y0) * i / 20);
      await page.waitForTimeout(300);
      await page.mouse.up();
      await heading.waitFor({ timeout: 5000 }).catch(() => {});
    }
    assert.equal(await heading.count(), 1, 'el arrastre del widget Heading no lo dejó en el contenedor');
    const title = page.locator('#elementor-panel .elementor-control-title textarea');
    if (!(await title.isVisible().catch(() => false))) await heading.click();
    await title.waitFor({ state: 'visible', timeout: 10000 });
    await title.click();
    await page.keyboard.press('ControlOrMeta+a');
    await page.keyboard.type(testHeading);
    await target.locator('.elementor-heading-title').filter({ hasText: testHeading }).waitFor({ timeout: 10000 });
    await target.scrollIntoViewIfNeeded();
    await shot(page, 'editor-04-contenedor-nuevo');
  });

  // Botón «Publish» de la barra superior. En una página publicada, Ctrl+S y «Save Draft» solo guardan un borrador (autosave).
  const publish = async () => {
    const button = page.locator('#elementor-editor-wrapper-v2 button').filter({ hasText: /^(Publish|Update)$/ }).first();
    const saved = page.waitForResponse((r) => r.url().includes('admin-ajax.php') && /save_builder/.test(r.request().postData() || ''), { timeout: 30000 });
    saved.catch(() => {}); // si el clic falla, la espera no debe quedar como rechazo sin capturar
    await button.click();
    const response = await saved;
    const body = await response.json();
    assert.equal(response.status(), 200);
    assert.equal(body.success, true, 'la respuesta de guardado no es success');
    const actions = Object.values(body.data?.responses || {});
    assert.ok(actions.length && actions.every((a) => a.success), `alguna acción de guardado falló: ${JSON.stringify(actions).slice(0, 200)}`);
    assert.ok(!/status=autosave/.test(response.request().postData() || '') && !/"status":"autosave"/.test(decodeURIComponent(response.request().postData() || '')), 'se guardó como borrador, no se publicó');
    await page.waitForFunction(() => !window.elementor.saver.isEditorChanged(), null, { timeout: 15000 });
  };
  const visitPublic = async (fn) => {
    const anon = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    try {
      const p = await anon.newPage();
      await p.goto(`${base}/${slug}/?v=${Date.now()}`, { waitUntil: 'networkidle' });
      assert.equal(await p.locator('#wpadminbar').count(), 0, 'la página pública no debería tener sesión');
      return await fn(p);
    } finally { await anon.close(); }
  };

  await check('Publicar guarda los cambios sin errores JS', async () => {
    await publish();
    await shot(page, 'editor-05-guardado');
    assert.deepEqual(errors, []);
  });

  let after = null;
  await check('Página pública sin sesión: título editado', async () => {
    after = await visitPublic(async (p) => {
      const m = await measurePublic(p);
      await p.locator(`[data-id="${before.section.id}"]`).scrollIntoViewIfNeeded();
      await shot(p, 'publica-01-seccion');
      if (m.added) { await p.locator(`[data-id="${m.added.id}"]`).scrollIntoViewIfNeeded(); await shot(p, 'publica-02-contenedor-nuevo'); }
      return m;
    });
    assert.ok(after.titles.includes(newTitleText), `falta el título «${newTitleText}»`);
  });

  await check(`Página pública sin sesión: sección «${sectionHeading}» con margin-top 200 px y margin-bottom 40 px`, async () => {
    assert.ok(after?.section, 'sin medidas de la página pública');
    assert.equal(after.section.mt, '200px', 'margin-top de la sección');
    assert.equal(after.section.mb, '40px', 'margin-bottom de la sección');
  });

  await check(`Página pública sin sesión: contenedor nuevo al final, en columna y con relleno de 10 px`, async () => {
    assert.ok(after, 'sin medidas de la página pública');
    assert.ok(after.added, `falta el contenedor con «${testHeading}»`);
    assert.ok(after.added.last, 'el contenedor nuevo no es el último');
    assert.equal(after.added.fd, 'column', `flex-direction ${after.added.fd}`);
    assert.equal(after.added.padding.join(' '), '10px 10px 10px 10px', `padding ${after.added.padding.join(' ')}`);
  });

  await check('Volver al margen del diseño: enlazar los valores y borrar «Top» deja los cuatro lados vacíos; Publicar', async () => {
    const section = sectionInPreview();
    const margin = await selectContainer(section);
    const link = margin.locator('button.elementor-link-dimensions');
    if (/unlinked/.test(await link.getAttribute('class'))) await link.click();
    await typeInto(margin.locator('input[data-setting="top"]'), '');
    assert.deepEqual(await marginFields(margin), { top: '', right: '', bottom: '', left: '' }, 'los cuatro lados deberían quedar vacíos');
    await page.waitForFunction(({ id, mb }) => getComputedStyle(document.querySelector('#elementor-preview-iframe').contentDocument.querySelector(`[data-id="${id}"]`)).marginBottom === mb, { id: before.section.id, mb: designPreview.mb }, { timeout: 10000 }).catch(() => {});
    const now = await section.evaluate((el) => ({ mt: getComputedStyle(el).marginTop, mb: getComputedStyle(el).marginBottom }));
    assert.deepEqual(now, designPreview, 'margen de la vista previa');
    await publish();
    assert.deepEqual(errors, []);
  });

  await check(`Página pública sin sesión: la sección «${sectionHeading}» vuelve al margen del diseño`, async () => {
    const m = await visitPublic((p) => measurePublic(p));
    assert.ok(m.section, 'sin medidas de la página pública');
    assert.deepEqual({ mt: m.section.mt, mb: m.section.mb }, { mt: before.section.mt, mb: before.section.mb }, 'margen de la sección');
  });
} catch (error) {
  results.push(['FALLA', 'Preparación de la prueba', error.message.split('\n')[0]]);
} finally {
  if (browser) await browser.close().catch(() => {});
  const problems = cleanup();
  if (problems.length) results.push(['FALLA', 'Limpieza del usuario y la página temporales', problems.join('; ')]);
}

for (const r of results) console.log(r.join(' · '));
const failed = results.filter((r) => r[0] === 'FALLA').length;
const pending = results.filter((r) => r[0] === 'PENDIENTE').length;
const skipped = results.filter((r) => r[0] === 'OMITIDA').length;
console.log(`\n${results.length - failed - pending - skipped}/${results.length} correctas · ${failed} fallas · ${pending} pendientes · ${skipped} omitidas`);
process.exitCode = failed ? 1 : 0;
