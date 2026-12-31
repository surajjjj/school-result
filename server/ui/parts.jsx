import React, { useState, useEffect, useRef, useCallback } from 'react';
import { T, api } from './lib.js';
export const Btn = ({ kind = 'main', icon: I, busy, children, ...p }) => <button type="button" className={'btn ' + kind} disabled={busy || p.disabled} {...p}>{busy ? <i className="spin" /> : I && <I />}<span>{children}</span></button>;
export const Pills = ({ label, items, value, onChange }) => <div className="fld"><span className="lbl">{label}</span><div className="pills" role="radiogroup" aria-label={label}>{items.map(([v, t]) => <button type="button" role="radio" aria-checked={String(v) === String(value)} key={v} className={String(v) === String(value) ? 'on' : ''} onClick={() => onChange(v)}>{t}</button>)}</div></div>;
export const Field = ({ label, hint, children, ...p }) => <label className="fld"><span className="lbl">{label}</span>{children || <input className="inp" {...p} />}{hint && <small className="mut">{hint}</small>}</label>;
export const Select = ({ label, items, value, onChange, empty }) => <label className="fld"><span className="lbl">{label}</span><select className="inp" value={value ?? ''} onChange={e => onChange(e.target.value)}>{empty !== undefined && <option value="">{empty}</option>}{items.map(([v, t]) => <option key={v} value={v}>{t}</option>)}</select></label>;
export const Toggle = ({ on, onChange, label, disabled }) => <button type="button" role="switch" aria-checked={!!on} aria-label={label} disabled={disabled} className={'tog' + (on ? ' on' : '')} onClick={() => onChange(!on)}><i /></button>;
export const Empty = ({ children, action }) => <div className="empty"><p>{children}</p>{action}</div>;
export const Load = () => <div className="load"><i className="spin dark" /></div>;
export const Bar = ({ a, b }) => <div className="bar"><i style={{ width: (b ? 100 * a / b : 0) + '%' }} /></div>;
let say = () => { }, ask = () => { };
export const toast = (t, bad) => say({ t, bad, n: Date.now() });
/** await confirmBox({title, text, yes, danger}) */
export const confirmBox = o => new Promise(r => ask({ ...o, r }));
export function Overlays() {
  const [m, setM] = useState(null), [q, setQ] = useState(null); say = setM; ask = setQ;
  useEffect(() => { if (!m) return; const t = setTimeout(() => setM(null), m.bad ? 6000 : 3000); return () => clearTimeout(t); }, [m]);
  const end = v => { q.r(v); setQ(null); };
  return <>{m && <div className={'toast' + (m.bad ? ' bad' : '')} role="status">{m.t}</div>}{q && <Modal title={q.title} onClose={() => end(false)}><p className="pre">{q.text}</p><div className="acts"><Btn kind="line" onClick={() => end(false)}>{q.no || T('Cancel')}</Btn><Btn kind={q.danger ? 'red' : 'main'} onClick={() => end(true)}>{q.yes}</Btn></div></Modal>}</>;
}
export function Modal({ title, children, onClose, wide }) {
  const ref = useRef(); useEffect(() => { const old = document.activeElement; ref.current.querySelector('input,select,textarea,button')?.focus(); const k = e => e.key === 'Escape' && onClose(); addEventListener('keydown', k); return () => { removeEventListener('keydown', k); old?.focus?.(); }; }, []);
  return <div className="veil" onMouseDown={e => e.target === e.currentTarget && onClose()}><div className={'modal' + (wide ? ' wide' : '')} role="dialog" aria-modal="true" aria-label={title} ref={ref}><h3>{title}</h3>{children}</div></div>;
}
export const useLoad = (f, deps) => { const [d, setD] = useState(null), [err, setErr] = useState(''), n = useRef(0); const go = useCallback(() => { const i = ++n.current; setErr(''); return f().then(x => { if (i === n.current) setD(x); }, e => { if (i === n.current) setErr(e.message); }); }, deps); useEffect(() => { setD(null); go(); }, deps); return [d, err, go, setD]; };
export const Err = ({ children, retry }) => <div className="empty bad"><p>{children}</p>{retry && <Btn kind="line" onClick={retry}>Try again</Btn>}</div>;
/** Runs an action, shows its error, returns undefined on failure. */
export function useAct() { const [busy, setB] = useState(false); return [busy, async (f, done) => { setB(true); try { const r = await f(); if (done) toast(done); return r ?? true; } catch (e) { toast(e.message, 1); } finally { setB(false); } }]; }
export function Upload({ name, extra = {}, sample, sampleText, onDone, note, disabled }) {
  const [file, setF] = useState(null), [r, setR] = useState(null), [busy, act] = useAct(), key = JSON.stringify(extra);
  useEffect(() => { setR(null); }, [key]);
  const run = commit => act(async () => { const f = new FormData(); f.append('file', file); Object.entries(extra).forEach(([k, v]) => f.append(k, v)); if (commit) f.append('commit', '1'); const x = await api(name, null, f); setR(x); if (commit && x.done) { toast('Upload ho gaya'); onDone?.(x); } });
  const n = r && (r.read !== undefined ? r.changed : r.added + r.updated + (r.list || []).filter(x => x.do === 'assign').length);
  return <div className="up"><ol className="steps"><li><b>File download karo</b><p className="mut">{note}</p><a className={'btn line' + (disabled ? ' off' : '')} href={disabled ? undefined : sample} download>{sampleText}</a></li>
    <li><b>Bharkar yahan dalo</b><p className="mut">.xlsx ya .csv</p><input type="file" accept=".xlsx,.csv" disabled={disabled} onChange={e => { setF(e.target.files[0] || null); setR(null); }} aria-label="Excel file" /></li>
    <li><b>Jaancho, phir save karo</b><p className="mut">Pehle dikhega kya badlega. Galti hui toh kuch bhi save nahi hoga.</p>{(!r || !!r.errors.length) && <Btn disabled={!file || disabled} busy={busy} onClick={() => run(false)}>{r ? 'Dobara jaancho' : 'Jaancho'}</Btn>}</li></ol>
    {r && <div className={'res' + (r.errors.length ? ' bad' : '')}>{r.errors.length > 0 ? <><b>{r.errors.length} galti mili. File theek karke dobara dalo.</b><ul>{r.errors.slice(0, 100).map((e, i) => <li key={i}>{e.line ? `Row ${e.line}: ` : ''}{e.text}</li>)}</ul></> : <><b>{r.done ? 'Save ho gaya. ' : 'Sab sahi hai. '}{r.read !== undefined ? `${r.read} marks padhe, ${r.changed} naye ya badle hue` : `${r.added} naye, ${r.updated} badle hue, ${r.same} same`}</b>{!!r.made?.length && <p>Naye bane: {r.made.join(', ')}</p>}{!r.done && <ul>{(r.list || []).filter(x => x.do !== 'same').slice(0, 200).map((e, i) => <li key={i}>{e.text} <span className="mut">{{ added: 'naya', updated: 'badlega', assign: 'assign' }[e.do]}</span></li>)}</ul>}
      {!r.done && <Btn busy={busy} disabled={!n} onClick={() => run(true)}>{n ? 'Save karo' : 'Kuch naya nahi hai'}</Btn>}</>}</div>}</div>;
}
