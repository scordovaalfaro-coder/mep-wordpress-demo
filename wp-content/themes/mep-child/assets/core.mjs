/** Pure public-interface helpers. Server validation remains authoritative. */
const DISCIPLINES = new Set(['iiee', 'iiss', 'iimm', 'estructuras']);
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

export function normaliseText(text) {
  if (text === null || text === undefined) return '';
  return String(text).normalize('NFKD').replace(/\p{M}/gu, '')
    .toLocaleLowerCase('es').replace(/\s+/gu, ' ').trim();
}

export function filterUtilities(items, { query = '', discipline = 'all' } = {}) {
  if (!Array.isArray(items)) return [];
  if (discipline !== 'all' && !DISCIPLINES.has(discipline)) return [];
  const terms = normaliseText(query).split(' ').filter(Boolean);
  return items.filter((item) => {
    if (!item || typeof item !== 'object') return false;
    // mep-core may send a slug outside the four (e.g. 'general'): such items show only under «Todas».
    if (discipline !== 'all' && item.discipline !== discipline) return false;
    const content = normaliseText([
      item.title ?? item.name ?? '', item.description ?? '', item.compatibility ?? '',
    ].join(' '));
    return terms.every((term) => content.includes(term));
  });
}

const asText = (value) => typeof value === 'string' ? value.trim() : '';
const isChecked = (value) => value === true || value === 'on';

function isEmail(value) {
  if (!value || value.length > 254 || /[\s\u0000-\u001f\u007f]/u.test(value)) return false;
  const parts = value.split('@');
  if (parts.length !== 2) return false;
  const [local, domain] = parts;
  if (!local || local.length > 64 || local.startsWith('.') || local.endsWith('.') || local.includes('..')) return false;
  if (/[<>(),;:"\\[\]]/u.test(local)) return false;
  const labels = domain.split('.');
  return labels.length >= 2 && labels.every((label) =>
    /^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i.test(label))
    && /^[a-z]{2,63}$/i.test(labels.at(-1));
}

/** Returns field -> message; never turns a truthy value into consent. */
export function validateForm(kind, values = {}) {
  if (kind !== 'contact' && kind !== 'newsletter') {
    return { _form: 'Tipo de formulario no válido.' };
  }
  const input = values && typeof values === 'object' ? values : {};
  const errors = {};
  if (!UUID.test(asText(input.request_id))) {
    errors.request_id = 'No se pudo identificar la solicitud. Actualiza e inténtalo otra vez.';
  }
  if (!isEmail(asText(input.email))) errors.email = 'Escribe un correo electrónico válido (máximo 254 caracteres).';
  if (input.website !== undefined && input.website !== null
      && (typeof input.website !== 'string' || input.website.trim() !== '')) {
    errors.website = 'No se pudo validar el formulario.';
  }
  if (kind === 'contact') {
    const name = asText(input.name);
    if (name.length < 2 || name.length > 100) errors.name = 'Escribe tu nombre (entre 2 y 100 caracteres).';
    const message = asText(input.message);
    if (message.length < 10 || message.length > 3000) errors.message = 'Escribe un mensaje de entre 10 y 3000 caracteres.';
    if (input.phone !== undefined && input.phone !== null && input.phone !== '') {
      const phone = asText(input.phone);
      // Same rule as mep-core (class-mep-rest.php): 6–30 characters of digits, +, (), -, spaces or dots.
      if (!/^[0-9+()\-\s.]{6,30}$/u.test(phone) || phone.replace(/\D/g, '').length < 6) {
        errors.phone = 'Escribe un teléfono válido, sin extensiones (máximo 30 caracteres).';
      }
    }
    if (input.service !== undefined && input.service !== '' && !DISCIPLINES.has(input.service)) {
      errors.service = 'Selecciona una de las cuatro disciplinas disponibles.';
    }
    if (!isChecked(input.privacy_consent)) errors.privacy_consent = 'Acepta el tratamiento de tus datos para atender la consulta.';
  } else if (!isChecked(input.marketing_consent)) {
    errors.marketing_consent = 'Autoriza la suscripción antes de continuar.';
  }
  return errors;
}

/** Resolve a server-supplied action or append a kind to either WP REST URL form. */
export function resolveFormEndpoint({ kind, apiBase, action, origin } = {}) {
  if (kind !== 'contact' && kind !== 'newsletter') throw new Error('Tipo de formulario no válido.');
  const parse = (value, base) => {
    if (typeof value !== 'string' || !value.trim() || /[\u0000-\u001f\u007f]/u.test(value)) {
      throw new Error('La dirección del formulario no es válida.');
    }
    let url;
    try { url = new URL(value.trim(), base); } catch {
      throw new Error('La dirección del formulario no es válida.');
    }
    if (!['http:', 'https:'].includes(url.protocol) || url.username || url.password) {
      throw new Error('La dirección del formulario debe usar HTTP(S) sin credenciales.');
    }
    return url;
  };
  const site = parse(origin);
  const sameOrigin = (url) => {
    if (url.origin !== site.origin) throw new Error('El formulario no puede enviar datos a otro origen.');
    return url;
  };
  if (action !== undefined && action !== null && action !== '') {
    return sameOrigin(parse(action, `${site.origin}/`)).href;
  }
  const endpoint = sameOrigin(parse(apiBase, `${site.origin}/`));
  if (endpoint.searchParams.has('rest_route')) {
    const route = endpoint.searchParams.get('rest_route');
    if (!route || !route.startsWith('/')) throw new Error('La ruta REST del formulario no es válida.');
    endpoint.searchParams.set('rest_route', `${route.replace(/\/+$/u, '')}/${kind}`);
  } else {
    endpoint.pathname = `${endpoint.pathname.replace(/\/+$/u, '')}/${kind}`;
  }
  return endpoint.href;
}

/** Delivery states per mode in mep-core contract v1 (CONTRACTS.md §3, §5.1); `delivered` is never claimed. */
const DELIVERY_OUTCOMES = {
  local: { local_captured: 'captured', notification_pending: 'pending' },
  // failed_config arrives with 200 on an idempotent replay or an already-subscribed email (first answer was 503).
  brevo: { provider_accepted: 'accepted', notification_pending: 'pending', uncertain_timeout: 'pending', failed_config: 'failed' },
};

/** A receipt proves persistence only when id, persistence, mode and delivery state all agree. */
export function validateReceipt(data, expectedMode) {
  if (!data || typeof data !== 'object' || Array.isArray(data)) {
    throw new Error('El servidor no devolvió un comprobante válido.');
  }
  if (!Object.hasOwn(DELIVERY_OUTCOMES, expectedMode) || data.delivery_mode !== expectedMode) {
    throw new Error('El modo del comprobante no coincide con la configuración.');
  }
  if (data.persistence_status !== 'saved') {
    throw new Error('El servidor no confirmó que el registro quedó guardado.');
  }
  if (typeof data.id !== 'number' || !Number.isSafeInteger(data.id) || data.id <= 0) {
    throw new Error('El servidor no confirmó un identificador de registro válido.');
  }
  const outcomes = DELIVERY_OUTCOMES[expectedMode];
  if (!Object.hasOwn(outcomes, data.delivery_status)) {
    throw new Error('El servidor no confirmó un estado de notificación coherente.');
  }
  return {
    id: data.id,
    mode: data.delivery_mode,
    delivery: data.delivery_status,
    outcome: outcomes[data.delivery_status],
    replay: data.idempotent_replay === true,
  };
}

function internationalDigits(value) {
  if (typeof value !== 'string') return null;
  const text = value.trim();
  if (!/^\+?[\d\s().-]+$/u.test(text)) return null;
  const digits = text.replace(/[\s().-]/gu, '').replace(/^\+/, '');
  // Numbers must already contain their country code; never infer a country.
  return /^[1-9]\d{7,14}$/.test(digits) ? digits : null;
}

/** Empty/invalid configuration yields no actionable contact URL. */
export function buildContactLinks({ whatsapp, phone, message = '' } = {}) {
  const whatsappDigits = internationalDigits(whatsapp);
  const phoneDigits = internationalDigits(phone);
  const text = typeof message === 'string' ? message.trim() : '';
  return {
    whatsapp: whatsappDigits
      ? `https://wa.me/${whatsappDigits}${text ? `?text=${encodeURIComponent(text)}` : ''}`
      : null,
    phone: phoneDigits ? `tel:+${phoneDigits}` : null,
  };
}

/** Status for the conceptual coordination diagram, never an engineering check. */
export function describeLayers(activeSlugs) {
  const active = new Set(Array.isArray(activeSlugs)
    ? activeSlugs.filter((slug) => DISCIPLINES.has(slug)) : []);
  const names = {
    iiee: 'eléctricas', iiss: 'sanitarias', iimm: 'mecánicas', estructuras: 'estructuras',
  };
  if (!active.size) return 'Sin capas visibles. Activa una disciplina para explorar el esquema conceptual.';
  const layers = [...active].map((slug) => names[slug]).join(', ');
  return `Capas visibles: ${layers}. Esquema conceptual de demostración; no representa un proyecto real ni verifica interferencias.`;
}
