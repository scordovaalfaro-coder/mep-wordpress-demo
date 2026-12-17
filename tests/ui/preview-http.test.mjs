import test from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../../', import.meta.url));

function startPreview() {
  const child = spawn(process.execPath, ['scripts/preview.mjs'], {
    cwd: root,
    env: { ...process.env, MEP_PREVIEW_PORT: '0' },
    stdio: ['ignore', 'pipe', 'pipe'],
    windowsHide: true,
  });
  const ready = new Promise((resolve, reject) => {
    let output = '';
    let stderr = '';
    let settled = false;
    const timer = setTimeout(() => finish(new Error('La vista previa no publicó su URL local en 8 segundos.')), 8000);
    const finish = (error, url) => {
      if (settled) return;
      settled = true;
      clearTimeout(timer);
      child.off('error', onError);
      child.off('exit', onExit);
      child.stdout.off('data', onData);
      error ? reject(error) : resolve(url);
    };
    const onError = (error) => finish(error);
    const onExit = (code, signal) => finish(new Error(`La vista previa terminó antes de iniciar (${code ?? signal}): ${stderr.slice(-1500)}`));
    const onData = (bytes) => {
      output = (output + bytes.toString('utf8')).slice(-4000);
      const match = output.match(/http:\/\/127\.0\.0\.1:(\d+)\//);
      if (match && Number(match[1]) > 0) finish(null, match[0]);
    };
    child.stdout.on('data', onData);
    child.stderr.on('data', (bytes) => { stderr = (stderr + bytes.toString('utf8')).slice(-4000); });
    child.once('error', onError);
    child.once('exit', onExit);
  });
  return { child, ready };
}

async function stopPreview(child) {
  if (child.exitCode !== null || child.signalCode !== null) return;
  const exited = once(child, 'exit');
  child.kill('SIGINT');
  let timer;
  try {
    const stopped = await Promise.race([
      exited.then(() => true),
      new Promise((resolve) => { timer = setTimeout(() => resolve(false), 2500); }),
    ]);
    if (!stopped && child.exitCode === null && child.signalCode === null) {
      child.kill('SIGKILL');
      await exited;
    }
  } finally {
    clearTimeout(timer);
  }
}

test('la vista previa HTTP publica solo la interfaz y descargas de muestra', { timeout: 25000 }, async (t) => {
  const { child, ready } = startPreview();
  try {
    const base = await ready;
    t.diagnostic(`Servidor temporal limitado a ${base}`);
    const request = (pathname, options = {}) => fetch(new URL(pathname, base), {
      ...options,
      signal: AbortSignal.timeout(3000),
      redirect: 'error',
    });

    await t.test('inicio 200 con secciones, modo preview y sin indexación', async () => {
      const response = await request('/');
      assert.equal(response.status, 200);
      assert.match(response.headers.get('content-type'), /^text\/html; charset=utf-8$/i);
      assert.equal(response.headers.get('x-content-type-options'), 'nosniff');
      assert.equal(response.headers.get('cache-control'), 'no-store');
      const html = await response.text();
      for (const id of ['nosotros', 'coordinacion', 'servicios', 'proyectos', 'contacto']) {
        assert.ok(html.includes(`id="${id}"`), `Falta la sección ${id}`);
      }
      assert.match(html, /name="robots" content="noindex,nofollow"/);
      assert.match(html, /mode:'preview',apiBase:null/);
      assert.match(html, /no los guarda ni los envía/);
      assert.match(html, /Consultora MEP · Demo/);
    });

    await t.test('catálogo 200 con cinco fichas, filtros y límites explícitos', async () => {
      const response = await request('/utilitarios/');
      assert.equal(response.status, 200);
      const html = await response.text();
      assert.equal((html.match(/data-utility-card\b/g) || []).length, 5);
      assert.match(html, /data-utility-search/);
      assert.match(html, /data-utility-filter/);
      assert.match(html, /data-utility-empty hidden/);
      assert.match(html, /No incluye rutinas AutoLISP ejecutables/);
      assert.match(html, /Demostración en video pendiente/);
      assert.match(html, /Descarga directa · Sin registro/);
      const alternate = await request('/utilitarios');
      assert.equal(alternate.status, 200);
      assert.equal(await alternate.text(), html);
    });

    await t.test('descarga TXT es adjunto y contiene una ficha, no una rutina prometida', async () => {
      const response = await request('/downloads/capas.txt');
      assert.equal(response.status, 200);
      assert.match(response.headers.get('content-type'), /^text\/plain; charset=utf-8$/i);
      assert.equal(response.headers.get('content-disposition'), 'attachment; filename="capas.txt"');
      assert.equal(response.headers.get('x-content-type-options'), 'nosniff');
      const text = await response.text();
      assert.match(text, /CONSULTORA MEP · DEMOSTRACIÓN/);
      assert.match(text, /Capas por disciplina/);
      assert.match(text, /ficha de muestra para probar una descarga directa/);
      assert.match(text, /No incluye una rutina AutoLISP ejecutable ni cálculos de ingeniería/);
      assert.match(text, /Compatibilidad pendiente de confirmar/);
      assert.doesNotMatch(text, /\(defun\s/i);
    });

    await t.test('HEAD entrega cabeceras sin cuerpo y los assets públicos son accesibles', async () => {
      const response = await request('/downloads/capas.txt', { method: 'HEAD' });
      assert.equal(response.status, 200);
      assert.ok(Number(response.headers.get('content-length')) > 0);
      assert.equal(await response.text(), '');
      const asset = await request('/assets/core.mjs');
      assert.equal(asset.status, 200);
      assert.match(asset.headers.get('content-type'), /^text\/javascript/);
      assert.match(await asset.text(), /export function validateForm/);
    });

    await t.test('docs, secretos, PHP y el generador no son rutas públicas', async () => {
      for (const pathname of [
        '/docs/PHOTO-CREDITS.md', '/.env', '/.env.example', '/preview/build.mjs',
        '/scripts/preview.mjs', '/wp-content/themes/mep-child/functions.php',
        '/assets/functions.php', '/wp-json/mep/v1/contact',
      ]) {
        const response = await request(pathname);
        assert.equal(response.status, 404, pathname);
        assert.equal(await response.text(), 'No encontrado', pathname);
      }
    });

    await t.test('traversal codificado y codificación inválida fallan sin revelar archivos', async () => {
      for (const pathname of [
        '/assets/%2e%2e%2ffunctions.php',
        '/assets/%2e%2e%2f%2e%2e%2f%2e%2e%2f%2e%2e%2fdocs%2fPHOTO-CREDITS.md',
        '/assets/%2e%2e%5c%2e%2e%5c%2e%2e%5c%2e%2e%5c.env',
        '/downloads/%2e%2e%2findex.html',
      ]) {
        const response = await request(pathname);
        assert.equal(response.status, 404, pathname);
        const body = await response.text();
        assert.doesNotMatch(body, /[A-Z]:[\\/]|<\?php|# Fotografías|process\.env/i, pathname);
      }
      const malformed = await request('/assets/%E0%A4%A');
      assert.equal(malformed.status, 400);
      assert.equal(await malformed.text(), 'Recurso no disponible');
    });

    await t.test('POST se rechaza: esta interfaz no simula un backend de formularios', async () => {
      for (const pathname of ['/', '/wp-json/mep/v1/contact', '/wp-json/mep/v1/newsletter']) {
        const response = await request(pathname, {
          method: 'POST',
          headers: { 'content-type': 'application/json' },
          body: JSON.stringify({ email: 'local@example.com' }),
        });
        assert.equal(response.status, 405, pathname);
        assert.equal(response.headers.get('allow'), 'GET, HEAD');
        assert.equal(await response.text(), 'Este servidor solo muestra la interfaz.');
      }
    });
  } finally {
    await stopPreview(child);
  }
});
