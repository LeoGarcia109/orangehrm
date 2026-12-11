/**
 * BR (029): PIN na batida sem internet, sem guardar o PIN no celular.
 *
 * O servidor da' ao celular so' o sal e SHA-256(K), onde K = PBKDF2(PIN).
 * Sem sinal, o celular deriva K do PIN digitado, confere com o verificador e
 * manda a prova HMAC-SHA256(K, "emp|data hora|fuso|IN/OUT") no lugar do PIN. Nem o
 * PIN nem K ficam guardados. 5 erros seguidos travam por 15 minutos aqui.
 */
const VERIFIER_KEY = 'brPinOffline';
const FAILS_KEY = 'brPinOfflineFails';
const MAX_FAILS = 5;
const LOCK_MS = 15 * 60 * 1000;

const enc = new TextEncoder();
const hex = (buf) =>
  Array.from(new Uint8Array(buf))
    .map((b) => b.toString(16).padStart(2, '0'))
    .join('');

function readJson(key) {
  try {
    return JSON.parse(window.localStorage.getItem(key) || 'null');
  } catch (e) {
    return null;
  }
}

function writeJson(key, value) {
  try {
    if (value === null) window.localStorage.removeItem(key);
    else window.localStorage.setItem(key, JSON.stringify(value));
  } catch (e) {
    // sem armazenamento: a batida sem internet fica indisponivel
  }
}

export function saveVerifier(data) {
  writeJson(VERIFIER_KEY, data && data.verifier ? data : null);
}

export function hasVerifier() {
  return !!readJson(VERIFIER_KEY);
}

export function offlineMessage(empNumber, date, time, offset) {
  return `${empNumber}|${date} ${String(time).slice(0, 5)}|${String(
    Number(offset),
  )}`;
}

async function deriveKey(pin, salt, iterations) {
  const base = await crypto.subtle.importKey(
    'raw',
    enc.encode(pin),
    'PBKDF2',
    false,
    ['deriveBits'],
  );
  return crypto.subtle.deriveBits(
    {name: 'PBKDF2', hash: 'SHA-256', salt: enc.encode(salt), iterations},
    base,
    256,
  );
}

/**
 * @returns {Promise<{ok: boolean, proof?: string, error?: string}>}
 */
export async function proveOffline(pin, date, time, offset, punch = 'IN') {
  const v = readJson(VERIFIER_KEY);
  if (!v || !window.crypto || !crypto.subtle) {
    return {
      ok: false,
      error:
        'Sem internet e este celular ainda não pode conferir o PIN. Conecte-se uma vez e tente de novo.',
    };
  }
  const fails = readJson(FAILS_KEY) || {count: 0, until: 0};
  if (fails.until > Date.now()) {
    return {
      ok: false,
      error: 'Batida travada por PIN errado. Tente de novo em alguns minutos.',
    };
  }
  const key = await deriveKey(pin, v.salt, v.iterations);
  const check = hex(await crypto.subtle.digest('SHA-256', key));
  if (check !== v.verifier) {
    const count =
      (fails.until && fails.until <= Date.now() ? 0 : fails.count) + 1;
    writeJson(FAILS_KEY, {
      count,
      until: count >= MAX_FAILS ? Date.now() + LOCK_MS : 0,
    });
    return {
      ok: false,
      error:
        count >= MAX_FAILS
          ? 'Batida travada por PIN errado por 15 minutos.'
          : 'PIN errado.',
    };
  }
  writeJson(FAILS_KEY, null);
  const hmacKey = await crypto.subtle.importKey(
    'raw',
    key,
    {name: 'HMAC', hash: 'SHA-256'},
    false,
    ['sign'],
  );
  const sig = await crypto.subtle.sign(
    'HMAC',
    hmacKey,
    enc.encode(offlineMessage(v.empNumber, date, time, offset, punch)),
  );
  return {ok: true, proof: hex(sig)};
}
