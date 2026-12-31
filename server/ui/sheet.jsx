import React, { memo, useState, useEffect, useRef, useMemo, useCallback } from 'react';
import { MdArrowBack, MdArrowForward, MdCloudDone, MdCloudOff, MdCloudUpload, MdSwapHoriz } from 'react-icons/md';
import { T, TERMS, COMPS, calc, num, api, cached, queue, unqueue, flush, pendingFor, cellKey, useSync, listeners, session, ordinal, ls } from './lib.js';
import { Btn, Err, Load, Bar, toast, confirmBox, useAct } from './parts.jsx';
const H = ['तोंडी', <>प्रात्यक्षिक<br />/ उपक्रम</>, <>प्रकल्प<br />/ कृती</>, 'चाचणी', 'स्वाध्याय', null, 'तोंडी', 'प्रात्यक्षिक', 'लेखी', null];
const okVal = (v, c) => v !== null && v <= c.max && Number.isInteger(v * 2);

const Row = memo(function Row({ st, comps, init, off, on }) {
  const [m, setM] = useState(init), cur = useRef(init); useEffect(() => { cur.current = init; setM(init); }, [init]);
  const put = (c, v) => { cur.current = { ...cur.current, [c]: v }; setM(cur.current); };
  const good = {}; comps.forEach((c, i) => { const v = num(m[i]); if (okVal(v, c)) good[i] = v; });
  const r = calc(good, comps), box = i => {
    const c = comps[i]; if (!c.on) return <td key={i} className="off">-</td>;
    const s = m[i] ?? '', bad = s !== '' && !okVal(num(s), c);
    return <td key={i} className={bad ? 'cell bad' : 'cell'}><input size="1" inputMode="decimal" enterKeyHint="next" autoComplete="off" maxLength={5} value={s} disabled={off} data-c={i} data-s={st.id} aria-label={`${st.name}, ${COMPS[i]}, ${c.max} paiki`} aria-invalid={bad}
      onFocus={e => e.target.select()} onChange={e => { put(i, e.target.value); on.change(st.id, i, e.target.value); }} onBlur={() => on.blur(st, i, cur.current[i] ?? '', v => put(i, v))} onKeyDown={on.key} /><em>/{c.max}</em></td>;
  };
  return <tr><td className="no">{st.roll}</td><th scope="row" className="nm">{st.name}</th>{[0, 1, 2, 3, 4].map(box)}<td className="tot">{r.any ? r.a : '-'}</td>{[5, 6, 7].map(box)}<td className="tot">{r.any ? r.b : '-'}</td><td className="tot">{r.any ? r.t : '-'}</td><td className="gr">{r.g}</td></tr>;
});

export function SyncTag() { const s = useSync(); return s.err ? <span className="sync bad">{s.err}</span> : !s.left ? <span className="sync ok"><MdCloudDone />{T('Saved')}</span> : s.offline ? <span className="sync wait"><MdCloudOff />{T('Will save when online')} ({s.left})</span> : <span className="sync wait"><MdCloudUpload />{T('Saving...')}</span>; }

export function Sheet({ boot, term, section, subject, onBack }) {
  const [d, setD] = useState(null), [err, setErr] = useState(''), [, tick] = useState(0), [busy, act] = useAct(), sync = useSync();
  const srv = useRef({}), txt = useRef({}), table = useRef(), yr = boot.school.year, key = (s, c) => cellKey(yr, term, section, subject, s, c);
  const load = useCallback(() => { setErr(''); return cached('sheet', { term: +term, section: +section, subject: +subject }).then(x => {
    srv.current = JSON.parse(JSON.stringify(x.marks || {})); if (Array.isArray(srv.current)) srv.current = {}; const p = pendingFor(yr, term, section, subject), t = {};
    x.students.forEach(s => { t[s.id] = {}; Object.entries(srv.current[s.id] || {}).forEach(([c, v]) => { t[s.id][c] = String(v); }); Object.entries(p[s.id] || {}).forEach(([c, q]) => { t[s.id][c] = q.v === null ? '' : String(q.v); }); });
    txt.current = t; setD({ ...x, init: Object.fromEntries(x.students.map(s => [s.id, { ...t[s.id] }])) }); flush();
  }, e => setErr(e.message)); }, [term, section, subject]);
  useEffect(() => { setD(null); load(); }, [load]);
  useEffect(() => { const f = r => { if (r.term !== +term || r.section !== +section || r.subject !== +subject) return; r.saved.forEach(x => { (srv.current[x.s] ||= {})[x.c] = x.v; }); tick(n => n + 1); }; listeners.add(f); return () => listeners.delete(f); }, [term, section, subject]);
  const comps = d?.comps;
  const on = useMemo(() => comps && ({
    change(s, c, str) { (txt.current[s] ||= {})[c] = str; const v = num(str), base = srv.current[s]?.[c] ?? null; if (str === '' || !okVal(v, comps[c])) unqueue(key(s, c)); else if (v === base && !ls.get(key(s, c))) { } else queue(key(s, c), v, base); tick(n => n + 1); },
    async blur(st, c, str, put) {
      const was = srv.current[st.id]?.[c] ?? null; if (str !== '' || was === null) return;
      const yes = await confirmBox({ title: 'Marks hatane hain?', text: `${st.name}, ${COMPS[c]}: ${was} hat jayega.`, yes: T('Delete'), no: `${was} rehne do`, danger: 1 });
      if (yes) queue(key(st.id, c), null, was, 1); else { txt.current[st.id][c] = String(was); put(String(was)); } tick(n => n + 1);
    },
    key(e) { const s = e.key === 'Enter' || e.key === 'ArrowDown' ? 1 : e.key === 'ArrowUp' ? -1 : 0; if (!s) return; e.preventDefault(); const a = [...table.current.querySelectorAll(`input[data-c="${e.target.dataset.c}"]`)], i = a.indexOf(e.target); if (a[i + s]) a[i + s].focus(); else if (s > 0) { const n = [...table.current.querySelectorAll('tbody tr:first-child input')].find(x => +x.dataset.c > +e.target.dataset.c); n ? n.focus() : e.target.blur(); } },
  }), [comps, yr, term, section, subject]);
  if (err) return <Err retry={load}>{err}</Err>; if (!d) return <Load />;
  const sub = boot.subjects.find(s => +s.id === +subject)?.name, ids = d.students, full = ids.filter(s => comps.every((c, i) => !c.on || okVal(num(txt.current[s.id]?.[i]), c))).length;
  const bad = ids.flatMap(s => comps.map((c, i) => { const t = txt.current[s.id]?.[i]; return c.on && t && !okVal(num(t), c) ? [s, i, t] : null; }).filter(Boolean));
  const pend = pendingFor(yr, term, section, subject), stuck = ids.flatMap(s => Object.entries(pend[s.id] || {}).filter(([, q]) => q.stop).map(([c, q]) => ({ s, c, q }))), max = comps.reduce((a, c) => a + (c.on ? c.max : 0), 0);
  const settle = async (x, mine) => { const k = key(x.s.id, x.c); if (mine) ls.set(k, { ...x.q, stop: 0, force: 1 }); else unqueue(k); await flush(); load(); };
  const submit = () => act(async () => {
    if (bad.length) { const [s, i] = bad[0]; table.current.querySelector(`input[data-s="${s.id}"][data-c="${i}"]`)?.focus(); throw new Error(`${bad.length} marks galat hain (laal box). Pehle unko theek karo.`); }
    if (full < ids.length && !await confirmBox({ title: 'Abhi submit karein?', text: `${ids.length - full} students ke marks poore nahi bhare hain. Baad mein bhi bhar sakte ho.`, yes: T('Submit Catalog') })) return;
    if (!await flush()) throw new Error('Net nahi hai. Marks phone mein safe hain. Net aane par "Submit" dabao.');
    if (stuck.length) throw new Error('Kuch marks par faisla baaki hai. Upar dekho.');
    const r = await api('submit', { term: +term, section: +section, subject: +subject }); setD(x => ({ ...x, submitted: r.at })); toast('Marks submit ho gaye');
  });
  return <div className="sheetpg">
    <div className="shtop"><button type="button" className="ib" onClick={onBack} aria-label={T('Back')}><MdArrowBack /></button><h1>{sub}, {d.section.cname} {d.section.name}<small>{TERMS[term]}, गुण {max}</small></h1></div>
    <div className="shst"><div className="row sp"><b>{full} / {ids.length} {T('students filled')}</b><SyncTag /></div><Bar a={full} b={ids.length} />
      {d.locked && <p className="note">Is satra ke marks admin ne band kiye hain. Sirf dekh sakte ho.</p>}{d.offline && <p className="note">Net nahi hai. Pichhli baar ki list dikh rahi hai, marks phone mein save honge.</p>}
      {stuck.map(x => <div className="note row sp" key={x.s.id + x.c}><span>{x.s.name}, {COMPS[x.c]}: {x.q.why ? `${x.q.v} save nahi hua. ${x.q.why}` : `kisi aur ne ${x.q.server ?? 'khaali'} kar diya hai, aapne ${x.q.v ?? 'khaali'} bhara`}</span><span className="row">{!x.q.why && <Btn kind="line sm" onClick={() => settle(x, true)}>Mera rakho</Btn>}<Btn kind="line sm" onClick={() => settle(x, false)}>{x.q.why ? 'Theek hai' : 'Unka rakho'}</Btn></span></div>)}</div>
    {!ids.length ? <div className="empty"><p>Is class mein abhi koi student nahi hai.</p></div> : <div className="shwrap"><div className="paper">
      <div className="phead"><div><b>शाळेचे नाव</b><br />{boot.school.school}<br /><b>इयत्ता</b> {d.section.cname} {ordinal(d.section.cname)} &nbsp; <b>तु</b> {d.section.name}</div><div className="mid"><b>शैक्षणिक वर्ष</b><br />{yr}<br /><b>विषय<br />{sub}</b></div><div className="rt"><b>सत्र {+term === 1 ? 'प्रथम' : 'द्वितीय'}</b><br /><br /><b>गुण - {max}</b></div></div>
      <table className="sheet" ref={table}><thead><tr><th rowSpan="2" className="no">क्र.</th><th rowSpan="2" className="nm">विद्यार्थ्यांचे नाव</th><th colSpan="6">आकारिक मूल्यमापन ( अ )</th><th colSpan="4">संकलित मूल्यमापन ( ब )</th><th rowSpan="2">एकूण<br />अ+ब</th><th rowSpan="2">श्रेणी</th></tr><tr>{H.map((h, i) => <th key={i} className="h2">{h || 'एकूण'}</th>)}</tr></thead>
        <tbody>{ids.map(s => <Row key={s.id} st={s} comps={comps} init={d.init[s.id]} off={d.locked} on={on} />)}</tbody></table></div></div>}
    <div className="act"><p className="mut row hint"><MdSwapHoriz />संकलित, एकूण और श्रेणी के लिए सरकाओ</p>{d.submitted && <p className="mut">{T('Submitted')}: {d.submitted.slice(0, 16)}</p>}<Btn kind="gold" busy={busy} disabled={d.locked || !ids.length} onClick={submit}>{T('Submit Catalog')}</Btn></div>
  </div>;
}
