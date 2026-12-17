import test from 'node:test';
import assert from 'node:assert/strict';
import {
  normaliseText, filterUtilities, validateForm, buildContactLinks, describeLayers,
  resolveFormEndpoint, validateReceipt,
} from '../../wp-content/themes/mep-child/assets/core.mjs';

const requestId = '63de43b8-f578-47be-a45e-bc15641087e3';
const contact = {
  request_id: requestId, name: 'Ana Pérez', email: 'ana@example.com', phone: '',
  service: 'iiee', message: 'Necesito coordinar las disciplinas de mi proyecto.',
  privacy_consent: true, marketing_consent: false, website: '',
};
const utilities = [
  { id: 1, title: 'Revisión eléctrica', description: 'Organiza capas de planos', compatibility: 'AutoCAD 2025', discipline: 'iiee' },
  { id: 2, title: 'Cuadro de equipos', description: 'Coordinación mecánica', compatibility: 'AutoCAD 2024', discipline: 'iimm' },
  { id: 3, title: 'Revisión sanitaria', description: 'Organiza capas', compatibility: 'AutoCAD 2025', discipline: 'iiss' },
];

test('normalises accents, case, whitespace, and missing text', () => {
  assert.equal(normaliseText('  REVISIÓN\n ElÉctrica  '), 'revision electrica');
  assert.equal(normaliseText('MECÁNICA'), 'mecanica');
  assert.equal(normaliseText(null), '');
  assert.equal(normaliseText(undefined), '');
});

test('search combines words across fields and discipline without mutating input', () => {
  const original = structuredClone(utilities);
  assert.deepEqual(filterUtilities(utilities, { query: 'revision 2025', discipline: 'iiee' }).map((item) => item.id), [1]);
  assert.deepEqual(filterUtilities(utilities, { query: 'mecanica' }).map((item) => item.id), [2]);
  assert.deepEqual(filterUtilities(utilities, { query: 'capas', discipline: 'iiss' }).map((item) => item.id), [3]);
  assert.deepEqual(filterUtilities(utilities, { query: 'sin coincidencias' }), []);
  assert.deepEqual(utilities, original);
});

test('filters whitelist disciplines, exclude malformed entries, and preserve order', () => {
  assert.deepEqual(filterUtilities(utilities).map((item) => item.id), [1, 2, 3]);
  assert.deepEqual(filterUtilities(utilities, { discipline: 'javascript:alert(1)' }), []);
  assert.deepEqual(filterUtilities([null, 'x', ...utilities]).map((item) => item.id), [1, 2, 3]);
  const general = { id: 9, title: 'Guía general', discipline: 'general' };
  assert.deepEqual(filterUtilities([general, ...utilities]).map((item) => item.id), [9, 1, 2, 3]);
  assert.deepEqual(filterUtilities([general, ...utilities], { discipline: 'iiee' }).map((item) => item.id), [1]);
  assert.deepEqual(filterUtilities(null), []);
});

test('a valid contact needs privacy consent but does not require marketing consent', () => {
  assert.deepEqual(validateForm('contact', contact), {});
  assert.deepEqual(validateForm('contact', { ...contact, privacy_consent: 'on' }), {});
  for (const value of [false, undefined, 'true', 'false', 'yes', 1, []]) {
    assert.ok(validateForm('contact', { ...contact, privacy_consent: value }).privacy_consent);
  }
});

test('newsletter requires explicit consent and a valid UUID, not merely a truthy string', () => {
  const newsletter = { request_id: requestId, email: 'ana@example.com', marketing_consent: true, website: '' };
  assert.deepEqual(validateForm('newsletter', newsletter), {});
  assert.deepEqual(validateForm('newsletter', { ...newsletter, marketing_consent: 'on' }), {});
  for (const value of [false, undefined, 'true', 'false', 1]) {
    assert.ok(validateForm('newsletter', { ...newsletter, marketing_consent: value }).marketing_consent);
  }
  assert.ok(validateForm('newsletter', { ...newsletter, request_id: 'not-a-uuid' }).request_id);
  assert.ok(validateForm('newsletter', { ...newsletter, request_id: '' }).request_id);
});

test('validates all contact fields and rejects filled or malformed honeypots', () => {
  const errors = validateForm('contact', {
    ...contact, name: 'A', email: 'ana@example', phone: 'javascript:alert(1)',
    service: 'other', message: 'corto', privacy_consent: false, website: 'spam.example',
  });
  assert.deepEqual(Object.keys(errors).sort(), ['email', 'message', 'name', 'phone', 'privacy_consent', 'service', 'website'].sort());
  assert.ok(validateForm('contact', { ...contact, website: { text: '' } }).website);
  assert.ok(validateForm('contact', { ...contact, message: 'a'.repeat(3001) }).message);
  assert.ok(validateForm('contact', { ...contact, name: 'a'.repeat(101) }).name);
  assert.ok(validateForm('contact', { ...contact, phone: '+51 ' + '9'.repeat(31) }).phone);
  assert.deepEqual(validateForm('contact', { ...contact, phone: '+51 (999) 123-456' }), {});
  assert.deepEqual(validateForm('contact', { ...contact, phone: '234567' }), {});
  assert.ok(validateForm('contact', { ...contact, phone: '12345' }).phone);
});

test('rejects malformed emails, control characters, and invalid request IDs', () => {
  for (const email of ['a@.com', 'a@-example.com', 'a..b@example.com', '.a@example.com', 'a@example..com', 'a@example.com\r\nBcc:x@example.com', 'x'.repeat(65) + '@example.com']) {
    assert.ok(validateForm('contact', { ...contact, email }).email, email);
  }
  assert.ok(validateForm('contact', { ...contact, request_id: '63de43b8-f578-07be-a45e-bc15641087e3' }).request_id);
  assert.ok(validateForm('contact', { ...contact, request_id: '63de43b8-f578-47be-745e-bc15641087e3' }).request_id);
  assert.ok(validateForm('unknown', contact)._form);
  assert.ok(validateForm('contact', null).name);
});

test('contact URLs use only configured international numbers and encode message text', () => {
  assert.deepEqual(buildContactLinks({ whatsapp: '+51 (999) 123-456', phone: '+51 1 234-5678', message: 'Hola & planos?' }), {
    whatsapp: 'https://wa.me/51999123456?text=Hola%20%26%20planos%3F', phone: 'tel:+5112345678',
  });
  assert.deepEqual(buildContactLinks(), { whatsapp: null, phone: null });
  assert.deepEqual(buildContactLinks({ whatsapp: '51999123456' }), { whatsapp: 'https://wa.me/51999123456', phone: null });
});

test('contact links reject URLs, scripts, extensions, leading zeroes, and untrusted types', () => {
  for (const value of ['https://wa.me/51999123456', 'javascript:alert(1)', '+51 999 123 456 ext 2', '0051999123456', '+1', '++51999123456', '1234567890123456', 51999123456, {}, '']) {
    assert.deepEqual(buildContactLinks({ whatsapp: value, phone: value }), { whatsapp: null, phone: null });
  }
});

test('conceptual layer status deduplicates whitelisted layers and does not claim engineering validation', () => {
  const status = describeLayers(['iiee', 'iiee', 'invalid', 'estructuras']);
  assert.equal((status.match(/eléctricas/g) || []).length, 1);
  assert.match(status, /estructuras/);
  assert.doesNotMatch(status, /invalid/);
  assert.match(status, /no representa un proyecto real ni verifica interferencias/);
  assert.match(describeLayers([]), /Sin capas visibles/);
  assert.match(describeLayers(null), /Sin capas visibles/);
});

test('REST endpoints preserve pretty permalinks, subdirectories, and query parameters', () => {
  const origin = 'http://127.0.0.1:8886';
  const contactUrl = resolveFormEndpoint({
    kind: 'contact', origin, apiBase: `${origin}/consultora/wp-json/mep/v1/?lang=es&context=public`,
  });
  assert.equal(contactUrl, `${origin}/consultora/wp-json/mep/v1/contact?lang=es&context=public`);
  assert.equal(resolveFormEndpoint({
    kind: 'newsletter', origin, apiBase: '/wp-json/mep/v1',
  }), `${origin}/wp-json/mep/v1/newsletter`);
});

test('REST endpoints append the kind inside rest_route for plain permalinks', () => {
  const origin = 'http://mep.local';
  const result = new URL(resolveFormEndpoint({
    kind: 'newsletter', origin, apiBase: `${origin}/consultora/?rest_route=/mep/v1/&lang=es&context=public`,
  }));
  assert.equal(result.origin, origin);
  assert.equal(result.pathname, '/consultora/');
  assert.equal(result.searchParams.get('rest_route'), '/mep/v1/newsletter');
  assert.equal(result.searchParams.get('lang'), 'es');
  assert.equal(result.searchParams.get('context'), 'public');
  assert.equal(new URL(resolveFormEndpoint({
    kind: 'contact', origin, apiBase: '/?lang=es&rest_route=%2Fmep%2Fv1',
  })).searchParams.get('rest_route'), '/mep/v1/contact');
});

test('a canonical same-origin action takes precedence and is not appended twice', () => {
  const origin = 'https://example.test';
  const action = `${origin}/?rest_route=%2Fmep%2Fv1%2Fcontact&lang=es`;
  assert.equal(resolveFormEndpoint({
    kind: 'contact', origin, action, apiBase: 'https://unused.invalid/wp-json/mep/v1/',
  }), action);
  assert.equal(resolveFormEndpoint({ kind: 'newsletter', origin, action: '/wp-json/mep/v1/newsletter?lang=es' }),
    `${origin}/wp-json/mep/v1/newsletter?lang=es`);
});

test('REST endpoints reject other origins, credentials, unsafe schemes, and invalid kinds', () => {
  const defaults = { kind: 'contact', origin: 'https://example.test', apiBase: '/wp-json/mep/v1/' };
  for (const override of [
    { action: 'https://elsewhere.test/contact' },
    { action: '//elsewhere.test/contact' },
    { action: 'http://example.test/contact' },
    { action: 'https://user:password@example.test/contact' },
    { action: 'javascript:alert(1)' },
    { action: 'file:///tmp/contact' },
    { apiBase: 'https://elsewhere.test/wp-json/mep/v1/' },
    { apiBase: '/?rest_route=' },
    { apiBase: '/?rest_route=mep/v1/' },
    { kind: '../admin' },
    { origin: 'https://user:password@example.test' },
    { origin: 'file:///tmp/contact' },
    { origin: undefined },
  ]) {
    assert.throws(() => resolveFormEndpoint({ ...defaults, ...override }), Error);
  }
});

const receipt = (extra = {}) => ({ id: 21, request_id: requestId, persistence_status: 'saved',
  delivery_mode: 'local', delivery_status: 'local_captured', idempotent_replay: false, ...extra });

test('mep-core v1 receipts distinguish local capture, pending notification and provider acceptance', () => {
  assert.deepEqual(validateReceipt(receipt(), 'local'),
    { id: 21, mode: 'local', delivery: 'local_captured', outcome: 'captured', replay: false });
  assert.deepEqual(validateReceipt(receipt({ delivery_status: 'notification_pending', idempotent_replay: true }), 'local'),
    { id: 21, mode: 'local', delivery: 'notification_pending', outcome: 'pending', replay: true });
  assert.deepEqual(validateReceipt(receipt({ delivery_mode: 'brevo', delivery_status: 'provider_accepted' }), 'brevo'),
    { id: 21, mode: 'brevo', delivery: 'provider_accepted', outcome: 'accepted', replay: false });
  assert.equal(validateReceipt(receipt({ delivery_mode: 'brevo', delivery_status: 'uncertain_timeout' }), 'brevo').outcome, 'pending');
  assert.equal(validateReceipt(receipt({ delivery_mode: 'brevo', delivery_status: 'failed_config', idempotent_replay: true }), 'brevo').outcome, 'failed');
});

test('incomplete or contradictory receipts never become successful confirmations', () => {
  for (const data of [null, [], {}, { id: 21 }, receipt({ id: undefined }), receipt({ persistence_status: undefined }),
    receipt({ persistence_status: 'queued' }), receipt({ delivery_mode: undefined }), receipt({ delivery_status: undefined }),
    receipt({ delivery_mode: 'brevo' }), receipt({ delivery_mode: 'preview' }),
    receipt({ delivery_status: 'delivered' }), receipt({ delivery_status: 'failed_config' }),
    receipt({ delivery_status: 'provider_accepted' }), receipt({ delivery_status: 'uncertain_timeout' }),
    { id: 21, mode: 'local', delivery: 'local_captured' }]) {
    assert.throws(() => validateReceipt(data, 'local'), Error);
  }
  assert.throws(() => validateReceipt(receipt({ delivery_mode: 'brevo' }), 'brevo'), Error);
  assert.throws(() => validateReceipt(receipt(), undefined), Error);
  assert.throws(() => validateReceipt(receipt(), 'preview'), Error);
  assert.throws(() => validateReceipt(receipt(), 'toString'), Error);
});

test('receipt identifiers must be positive safe integers from the database', () => {
  for (const id of [undefined, null, 0, -1, 1.5, Infinity, NaN, Number.MAX_SAFE_INTEGER + 1,
    '', '21', '0', '<script>', {}, [], true]) {
    assert.throws(() => validateReceipt(receipt({ id }), 'local'), Error);
  }
});
