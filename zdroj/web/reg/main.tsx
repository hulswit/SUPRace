import '../shared/tokens.css';
import { render } from 'preact';
import { setLang } from '../shared/i18n';
import { applyOrg, Toaster } from '../shared/ui';
import { RegForm } from './form';

/** Samostatná přihláška (prihlaska.php?z=<slug>) – pro dřívější odkazy a QR kódy; na webu závodu je záložka Přihlásit se (2.9.45). */
const boot = JSON.parse(document.getElementById('boot')?.textContent || '{}') as { slug?: string; org?: { color: string; accent?: string } };
if (boot.org) applyOrg(boot.org.color, boot.org.accent);
const qLang = new URLSearchParams(location.search).get('lang');
if (qLang === 'en' || qLang === 'cs') setLang(qLang);
render(<><RegForm slug={boot.slug || ''} /><Toaster /></>, document.getElementById('app')!);
