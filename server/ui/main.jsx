import React, { useState, useEffect } from 'react';
import { createRoot } from 'react-dom/client';
import { api, cached, session, ls, flush } from './lib.js';
import { Overlays, Load, Err, Btn, Field, useAct } from './parts.jsx';
import { Login, Teacher } from './teacher.jsx';
import { Admin } from './admin.jsx';
function Setup({ onDone }) {
  const [f, setF] = useState({ school: '', year: '', name: '', email: '', password: '', code: '' }), [busy, act] = useAct(), F = (k, l, o) => <Field label={l} value={f[k]} onChange={e => setF({ ...f, [k]: e.target.value })} {...o} />;
  return <div className="setup"><form className="card pad" onSubmit={e => { e.preventDefault(); act(async () => { await api('setup', f); onDone(); }); }}><h1>Pehli baar ka setup</h1><p className="mut">Ye ek hi baar bharna hai.</p>{F('school', 'School ka naam', { required: true })}{F('year', 'शैक्षणिक वर्ष', { placeholder: '2026-2027' })}{F('name', 'Admin ka naam', { required: true })}{F('email', 'Admin email (login)', { type: 'email', required: true })}{F('password', 'Admin password', { type: 'password', minLength: 8, required: true, autoComplete: 'new-password' })}{F('code', 'Setup code', { hint: 'storage/config.php mein likha ho tabhi bharo' })}<button className="btn gold" disabled={busy}>Shuru karo</button></form></div>;
}
function App() {
  const [st, setSt] = useState(null), [boot, setBoot] = useState(null), [err, setErr] = useState(''), [, re] = useState(0), [hash, setHash] = useState(location.hash.slice(1));
  const load = async () => {
    setErr('');
    try { session.uid = ls.get('uid') || 0; const b = await cached('boot'); session.uid = b.user.id; ls.set('uid', b.user.id); if (!b.offline) ls.set(`c|${b.user.id}|boot|{}`, b); session.year = b.school.year; setBoot(b); flush(); }
    catch (e) { setBoot(null); if (e.status !== 401) { setErr(e.message); return; } try { setSt(await api('state')); } catch (x) { setErr(x.message); } }
  };
  const out = () => { ls.del('uid'); Object.keys(localStorage).filter(k => k.startsWith('c|')).forEach(ls.del); session.uid = 0; location.hash = ''; setBoot(null); setSt(null); load(); };
  useEffect(() => { session.onExpired = () => { if (session.uid) { ls.del('uid'); session.uid = 0; load(); } }; load(); const h = () => { setHash(location.hash.slice(1)); scrollTo(0, 0); }, l = () => re(n => n + 1); addEventListener('hashchange', h); addEventListener('lang', l); return () => { removeEventListener('hashchange', h); removeEventListener('lang', l); }; }, []);
  const V = boot && (boot.user.role === 'admin' ? Admin : Teacher);
  return <>{err ? <div className="setup"><Err retry={load}>{err}</Err></div> : boot ? <V boot={{ ...boot, reload: load }} route={hash.split('/').filter(Boolean)} onOut={out} /> : st ? st.ready ? <Login school={st.school} onDone={load} /> : <Setup onDone={load} /> : <Load />}<Overlays /></>;
}
createRoot(document.getElementById('root')).render(<App />);
if ('serviceWorker' in navigator && isSecureContext) { navigator.serviceWorker.register('/sw.js'); navigator.serviceWorker.ready.then(() => caches.open('school-v1')).then(c => c.addAll([...document.querySelectorAll('script[src],link[rel=stylesheet]')].map(x => x.src || x.href))).catch(() => { }); let had = !!navigator.serviceWorker.controller; navigator.serviceWorker.addEventListener('controllerchange', () => { if (had && !document.querySelector('input:focus')) location.reload(); had = true; }); }
