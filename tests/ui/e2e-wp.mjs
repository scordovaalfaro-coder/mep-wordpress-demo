/**
 * Prueba de navegador sobre un WordPress real con el plugin mep-core y el tema mep-child.
 *
 * Uso:
 *   MEP_WP_URL=http://127.0.0.1:8085 MEP_WP_CLI="docker compose run --rm wpcli wp" node tests/ui/e2e-wp.mjs
 *   MEP_WP_URL=http://127.0.0.1:8080 MEP_WP_PATH=/srv/wp node tests/ui/e2e-wp.mjs        (WP-CLI local)
 *
 * MEP_EXPECT_DELIVERY=captured (por defecto, buzón SMTP local activo) o pending (buzón detenido).
 * Sin WP-CLI se omiten las comprobaciones que cambian ajustes o consultan la base de datos.
 * Los bloques que dependen de las páginas Elementor (secciones, capas, anclas) quedan PENDIENTE si no existen.
 * Requiere Playwright instalado aparte; el proyecto no lo añade como dependencia.
 */
import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

const base = (process.env.MEP_WP_URL || 'http://127.0.0.1:8080').replace(/\/$/, '');
const cliPrefix = process.env.MEP_WP_CLI
  ? process.env.MEP_WP_CLI.split(' ').filter(Boolean)
  : process.env.MEP_WP_PATH ? ['wp', '--allow-root', `--path=${process.env.MEP_WP_PATH}`] : null;
const expectDelivery = process.env.MEP_EXPECT_DELIVERY === 'pending' ? 'pending' : 'captured';
const results = [];

const wp = (...args) => execFileSync(cliPrefix[0], [...cliPrefix.slice(1), ...args], { encoding: 'utf8' }).trim();
const php = (code) => wp('eval', code);
const rowsFor = (requestId) => Number(php(`global $wpdb; echo (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}mep_submissions WHERE request_id=%s", "${requestId}"));`));
const patchSettings = (values) => php(`$s=get_option('mep_settings'); foreach(json_decode('${JSON.stringify(values)}',true) as $k=>$v){$s[$k]=$v;} update_option('mep_settings',$s);`);
const resetRateLimits = () => php('global $wpdb; $wpdb->query("DELETE FROM {$wpdb->prefix}mep_rate_limits");');

class Pending extends Error {}
class Skipped extends Error {}
const needsCli = () => { if (!cliPrefix) throw new Skipped('sin WP-CLI'); };

async function check(name, fn) {
  try { await fn(); results.push(['OK', name]); }
  catch (error) {
    const label = error instanceof Pending ? 'PENDIENTE' : error instanceof Skipped ? 'OMITIDA' : 'FALLA';
    results.push([label, name, error.message.split('\n')[0]]);
  }
}

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || undefined });
const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const page = await context.newPage();
const errors = [];
page.on('pageerror', (e) => errors.push(e.message));

async function home() { await page.goto(`${base}/`, { waitUntil: 'networkidle' }); }
const contact = () => page.locator('form[data-mep-form="contact"]').first();
const newsletter = () => page.locator('.site-footer form[data-mep-form="newsletter"]');
const state = (form) => form.locator('[data-form-status]').getAttribute('data-state');
const statusText = (form) => form.locator('[data-form-status]').textContent();
async function settled(form) {
  await page.waitForFunction((el) => !el.hasAttribute('aria-busy') && el.querySelector('[data-form-status]')?.textContent.trim(),
    await form.elementHandle(), { timeout: 20000 });
}
async function fillContact({ name = 'Persona de prueba', email = `prueba-${Date.now()}@example.test` } = {}) {
  const f = contact();
  await f.locator('[name=name]').fill(name);
  await f.locator('[name=email]').fill(email);
  await f.locator('[name=message]').fill('Necesito coordinar las cuatro disciplinas de un local.');
  await f.locator('[name=privacy_consent]').check();
}
const requestIds = [];
page.on('request', (r) => { if (/\/mep\/v1\/(contact|newsletter)/.test(r.url()) && r.method() === 'POST') requestIds.push(JSON.parse(r.postData()).request_id); });

if (cliPrefix) resetRateLimits();

await check('Inicio carga con mep-core sin errores JS', async () => {
  await home();
  assert.equal(await contact().count(), 1, 'falta [mep_contact_form]');
  assert.ok(await page.locator('.mep-projects .project-card').count() > 0, 'galería vacía');
  assert.deepEqual(errors, []);
});

await check('Secciones del one-page (requiere páginas Elementor)', async () => {
  await home();
  const missing = [];
  for (const id of ['nosotros', 'servicios', 'proyectos', 'contacto']) if (!(await page.locator(`#${id}`).count())) missing.push(id);
  if (missing.length) throw new Pending(`faltan #${missing.join(', #')}`);
  assert.equal(await page.locator('h1').count(), 1);
});

await check('Marketing nunca premarcado', async () => {
  await home();
  const boxes = await page.locator('[name=marketing_consent]').all();
  assert.ok(boxes.length >= 2);
  for (const box of boxes) assert.equal(await box.isChecked(), false);
});

await check('Contacto vacío muestra errores por campo sin enviar', async () => {
  await home();
  const before = requestIds.length;
  await contact().locator('[data-submit]').click();
  assert.ok(await contact().locator('[data-error-for=name]').textContent());
  assert.equal(await contact().locator('[name=name]').getAttribute('aria-invalid'), 'true');
  assert.equal(requestIds.length, before, 'no debió enviar');
});

await check(`Contacto válido: guardado y estado «${expectDelivery}» honesto`, async () => {
  await home();
  await fillContact();
  await contact().locator('[data-submit]').click();
  await settled(contact());
  const text = await statusText(contact());
  if (expectDelivery === 'captured') {
    assert.equal(await state(contact()), 'success', text);
    assert.match(text, /local/i);
  } else {
    assert.equal(await state(contact()), 'pending', text);
    assert.match(text, /pendiente/i);
  }
  assert.equal(await contact().locator('[name=name]').inputValue(), '', 'el formulario debe limpiarse tras guardar');
  if (cliPrefix) assert.equal(rowsFor(requestIds.at(-1)), 1);
});

await check('Validación del servidor (422) se muestra en el campo', async () => {
  await home();
  await fillContact({ name: '<b>x</b>' });
  await contact().locator('[data-submit]').click();
  await page.waitForFunction(() => document.querySelector('form[data-mep-form=contact] [data-error-for=name]')?.textContent);
  assert.equal(await contact().locator('[name=name]').getAttribute('aria-invalid'), 'true');
  assert.equal(await state(contact()), 'error');
});

await check('Respuesta perdida y reintento: mismo request_id, un solo registro', async () => {
  await home();
  await fillContact();
  let first = true;
  await page.route('**/mep/v1/contact*', async (route) => {
    if (first) { first = false; await route.fetch(); await route.abort('connectionreset'); } else await route.continue();
  });
  const start = requestIds.length;
  await contact().locator('[data-submit]').click();
  await settled(contact());
  assert.equal(await state(contact()), 'error');
  assert.match(await contact().locator('[data-submit]').textContent(), /Reintentar/);
  await contact().locator('[data-submit]').click();
  await settled(contact());
  await page.unroute('**/mep/v1/contact*');
  const ids = requestIds.slice(start);
  assert.equal(ids.length, 2); assert.equal(ids[0], ids[1]);
  assert.match(await statusText(contact()), /ya registrada|previamente/i);
  if (cliPrefix) assert.equal(rowsFor(ids[0]), 1);
});

await check('Brevo sin configurar y respuesta perdida: el reintento informa guardado sin notificación', async () => {
  needsCli();
  const original = JSON.parse(php("echo wp_json_encode(get_option('mep_settings'));"));
  if (php("echo getenv('MEP_BREVO_API_KEY') ? 'si' : 'no';") === 'si') throw new Skipped('hay una clave Brevo en el entorno');
  try {
    resetRateLimits(); patchSettings({ mail_mode: 'brevo' });
    await home();
    assert.equal(await contact().getAttribute('data-mode'), 'brevo');
    await fillContact();
    let first = true;
    await page.route('**/mep/v1/contact*', async (route) => {
      if (first) { first = false; await route.fetch(); await route.abort('connectionreset'); } else await route.continue();
    });
    const start = requestIds.length;
    await contact().locator('[data-submit]').click(); await settled(contact());
    await contact().locator('[data-submit]').click(); await settled(contact());
    await page.unroute('**/mep/v1/contact*');
    const ids = requestIds.slice(start);
    assert.equal(ids.length, 2); assert.equal(ids[0], ids[1]);
    assert.equal(await state(contact()), 'pending');
    assert.match(await statusText(contact()), /no se pudo enviar/i);
    assert.doesNotMatch(await contact().locator('[data-submit]').textContent(), /Reintentar/);
    assert.equal(rowsFor(ids[0]), 1);
  } finally {
    patchSettings({ mail_mode: original.mail_mode }); resetRateLimits();
  }
});

await check('Token alterado (403) pide recargar sin guardar', async () => {
  await home();
  await fillContact();
  await contact().locator('[name=form_token]').evaluate((el) => { el.value = 'f'.repeat(64); });
  await contact().locator('[data-submit]').click();
  await settled(contact());
  assert.equal(await state(contact()), 'error');
  assert.match(await statusText(contact()), /token|recarga/i);
  if (cliPrefix) assert.equal(rowsFor(requestIds.at(-1)), 0);
});

await check('Límite de envíos (429) se informa y permite reintentar', async () => {
  needsCli();
  const original = JSON.parse(php("echo wp_json_encode(get_option('mep_settings'));"));
  try {
    resetRateLimits(); patchSettings({ rate_limit_max: 1 });
    await home(); await fillContact(); await contact().locator('[data-submit]').click(); await settled(contact());
    await fillContact(); await contact().locator('[data-submit]').click(); await settled(contact());
    assert.equal(await state(contact()), 'error');
    assert.match(await statusText(contact()), /límite|espera/i);
    assert.match(await contact().locator('[data-submit]').textContent(), /Reintentar/);
  } finally {
    patchSettings({ rate_limit_max: original.rate_limit_max }); resetRateLimits();
  }
});

await check('Newsletter sin consentimiento se rechaza en el navegador', async () => {
  await home();
  const f = newsletter();
  await f.locator('[name=email]').fill('lector@example.test');
  await f.locator('[data-submit]').click();
  assert.ok(await f.locator('[data-error-for=marketing_consent]').textContent());
});

await check('Newsletter con consentimiento queda registrada y no se duplica', async () => {
  await home();
  const f = newsletter();
  const email = `lector-${Date.now()}@example.test`;
  await f.locator('[name=email]').fill(email);
  await f.locator('[name=marketing_consent]').check();
  await f.locator('[data-submit]').click();
  await settled(f);
  assert.notEqual(await state(f), 'error', await statusText(f));
  assert.match(await statusText(f), /local|pendiente/i);
  await f.locator('[name=email]').fill(email);
  await f.locator('[name=marketing_consent]').check();
  await f.locator('[data-submit]').click();
  await settled(f);
  assert.match(await statusText(f), /ya se encuentra registrado/i);
});

await check('Lanzador: Enter abre, Escape cierra y devuelve foco; un solo lanzador', async () => {
  await home();
  assert.equal(await page.locator('[data-contact-toggle]').count(), 1);
  const toggle = page.locator('[data-contact-toggle]');
  await toggle.focus(); await page.keyboard.press('Enter');
  assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
  assert.equal(await page.locator('[data-contact-panel]').isVisible(), true);
  await page.keyboard.press('Escape');
  assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
  assert.equal(await page.evaluate(() => document.activeElement?.hasAttribute('data-contact-toggle')), true);
});

await check('Lanzador muestra solo canales configurados en mep-core', async () => {
  needsCli();
  const original = JSON.parse(php("echo wp_json_encode(get_option('mep_settings'));"));
  try {
    patchSettings({ whatsapp_number: '', phone_tel: '' });
    await home();
    const panel = page.locator('[data-contact-panel]');
    assert.equal(await panel.locator('a[href^="https://wa.me/"]').count(), 0);
    assert.equal(await panel.locator('a[href^="tel:"]').count(), 0);
    assert.equal(await panel.locator('a[href*="#contacto"]').count(), 1);
  } finally {
    patchSettings({ whatsapp_number: original.whatsapp_number, phone_tel: original.phone_tel });
  }
  await home();
  if (JSON.parse(php("echo wp_json_encode(MEP_Settings::get_public_contact_data()['has_whatsapp']);"))) {
    assert.equal(await page.locator('[data-contact-panel] a[href^="https://wa.me/"]').count(), 1);
  }
});

await check('Capas del plano conmutan (requiere páginas Elementor)', async () => {
  await home();
  const b = page.locator('[data-layer=iiee]');
  if (!(await b.count())) throw new Pending('sin [mep_layer_plan] en la página');
  await b.click();
  assert.equal(await page.locator('[data-plan-layer=iiee]').getAttribute('data-inactive'), '');
});

await check('Menú móvil abre y el ancla no queda tapada (requiere páginas Elementor)', async () => {
  await page.setViewportSize({ width: 390, height: 844 });
  try {
    await home();
    if (!(await page.locator('#proyectos').count())) throw new Pending('sin #proyectos');
    await page.locator('[data-menu-toggle]').click();
    assert.equal(await page.locator('[data-navigation]').getAttribute('data-open'), '');
    await page.locator('[data-navigation] a[href*="#proyectos"]').first().click();
    await page.waitForTimeout(900);
    const top = await page.locator('#proyectos').evaluate((el) => el.getBoundingClientRect().top);
    assert.ok(top >= 0 && top < 200, `top=${top}`);
  } finally { await page.setViewportSize({ width: 1440, height: 900 }); }
});

await check('Sin desbordamiento horizontal a 320 px', async () => {
  try {
    for (const path of ['/', '/utilitarios/']) {
      await page.setViewportSize({ width: 320, height: 700 });
      await page.goto(base + path, { waitUntil: 'networkidle' });
      const over = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      assert.ok(over <= 0, `${path} desborda ${over}px`);
    }
  } finally { await page.setViewportSize({ width: 1440, height: 900 }); }
});

await check('Utilitarios: búsqueda, filtro, sin resultados y limpiar', async () => {
  await page.goto(`${base}/utilitarios/`, { waitUntil: 'networkidle' });
  const cards = page.locator('[data-utility-card]:visible');
  const total = await cards.count();
  assert.ok(total > 0);
  await page.locator('[data-utility-search]').fill('ductos');
  assert.equal(await cards.count(), 1);
  await page.locator('[data-utility-search]').fill('zzzz sin resultado');
  assert.equal(await cards.count(), 0);
  assert.equal(await page.locator('[data-utility-empty]').isVisible(), true);
  await page.locator('[data-filter-reset]').click();
  assert.equal(await cards.count(), total);
  await page.locator('[data-utility-filter]').selectOption('iimm');
  assert.equal(await cards.count(), 1);
  assert.match(await page.locator('[data-utility-count]').textContent(), /^1 recurso/);
});

await check('Utilitarios sin JavaScript: el filtro GET lo resuelve mep-core', async () => {
  const noJs = await browser.newContext({ javaScriptEnabled: false });
  try {
    const p = await noJs.newPage();
    await p.goto(`${base}/utilitarios/?discipline=iiss`, { waitUntil: 'load' });
    assert.equal(await p.locator('[data-utility-card]').count(), 1);
    assert.equal(await p.locator('[data-utility-filter]').inputValue(), 'iiss');
    await p.goto(`${base}/utilitarios/?q=zzzz`, { waitUntil: 'load' });
    assert.equal(await p.locator('[data-utility-card]').count(), 0);
    assert.equal(await p.locator('[data-utility-empty]').isVisible(), true);
  } finally { await noJs.close(); }
});

await check('Utilitario sin archivo: «Archivo pendiente» y video pendiente', async () => {
  needsCli();
  const id = php(`$id=wp_insert_post(array('post_type'=>'mep_utility','post_status'=>'publish','post_title'=>'Prueba e2e sin archivo','post_excerpt'=>'Ficha temporal de la prueba de navegador.')); wp_set_object_terms($id,'iiee','mep_discipline'); echo $id;`);
  try {
    await page.goto(`${base}/utilitarios/`, { waitUntil: 'networkidle' });
    const card = page.locator('[data-utility-card][data-title="Prueba e2e sin archivo"]');
    assert.equal(await card.count(), 1);
    assert.equal(await card.locator('button:disabled', { hasText: 'Archivo pendiente' }).count(), 1);
    assert.equal(await card.locator('a[href*="/download/"]').count(), 0);
    assert.match(await card.locator('.video-pending').textContent(), /pendiente/i);
    const res = await page.request.get(`${base}/wp-json/mep/v1/download/${id}`);
    assert.equal(res.status(), 404);
  } finally { php(`wp_delete_post(${Number(id)}, true);`); }
});

await check('Descarga directa: adjunto válido, 404 sin rutas, 400 con parámetros prohibidos', async () => {
  await page.goto(`${base}/utilitarios/`, { waitUntil: 'networkidle' });
  const href = await page.locator('.mep-utilities a[href*="/download/"]').first().getAttribute('href');
  const res = await page.request.get(href);
  assert.equal(res.status(), 200);
  assert.match(res.headers()['content-disposition'] || '', /attachment/);
  assert.equal(res.headers()['x-content-type-options'], 'nosniff');
  const bad = await page.request.get(`${base}/wp-json/mep/v1/download/999999`);
  assert.equal(bad.status(), 404);
  assert.doesNotMatch(await bad.text(), /\/srv|\/var\/www|C:\\|wp-content\/uploads/);
  const forbidden = await page.request.get(`${href}${href.includes('?') ? '&' : '?'}path=../../wp-config.php`);
  assert.equal(forbidden.status(), 400);
});

await browser.close();
for (const r of results) console.log(r.join(' · '));
const failed = results.filter((r) => r[0] === 'FALLA').length;
const pending = results.filter((r) => r[0] === 'PENDIENTE').length;
const skipped = results.filter((r) => r[0] === 'OMITIDA').length;
console.log(`\n${results.length - failed - pending - skipped}/${results.length} correctas · ${failed} fallas · ${pending} pendientes · ${skipped} omitidas`);
process.exitCode = failed ? 1 : 0;
