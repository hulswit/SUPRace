import type { Api, Args, Fn, Ret } from './api.gen';
import { lang } from './i18n';

/** Chyba API: code = AUTH | CSRF | FORBIDDEN | VALIDATION | NOT_FOUND | CONFLICT | RATE | MAINTENANCE | OFFLINE | NET | SERVER … */
export class ApiError extends Error {
  constructor(message: string, public code: string, public fields: Record<string, string> = {}, public extra: Record<string, unknown> = {}) { super(message); }
}

let csrf = '';
export const setCsrf = (t: string) => { csrf = t; };

type ArgsParam<F extends Fn> = keyof Args<F> extends never ? [args?: Args<F>] : [args: Args<F>];

/** Volání funkce API s typy z api.gen.ts. */
export async function call<F extends Fn>(fn: F, ...[args]: ArgsParam<F>): Promise<Ret<F>> {
  let r: Response;
  try {
    r = await fetch('api.php', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-Sup': '2', 'X-CSRF-Token': csrf, 'X-Lang': lang.value },
      body: JSON.stringify({ fn, args: args ?? {} }),
    });
  } catch {
    throw new ApiError(lang.value === 'en' ? 'No connection to the server.' : 'Bez spojení se serverem.', 'NET');
  }
  let d: { ok: boolean; res?: unknown; code?: string; error?: string; fields?: Record<string, string> };
  try { d = await r.json(); }
  catch { throw new ApiError(`HTTP ${r.status}`, r.status >= 500 ? 'NET' : 'SERVER'); }
  if (!d.ok) { const { ok: _o, code, error, fields, ...extra } = d; throw new ApiError(error || 'Error', code || 'SERVER', fields || {}, extra); }
  const res = d.res as Ret<F>;
  // po přihlášení / instalaci přijde nový CSRF token
  if (res && typeof res === 'object' && 'csrf' in (res as object) && typeof (res as { csrf: unknown }).csrf === 'string') setCsrf((res as { csrf: string }).csrf);
  return res;
}

export type { Api, Args, Fn, Ret };
