import React, { useState, useEffect, useRef } from 'react';
import { MdArrowBack, MdOutlinePrint, MdSend, MdPictureAsPdf, MdTableView, MdZoomIn, MdZoomOut } from 'react-icons/md';
import { T, TERMS, api, cached } from './lib.js';
import { Btn, Pills, Select, Err, Load, toast, useAct } from './parts.jsx';
import * as R from './report.js';
export const KINDS = { pdf: ['PDF मार्कशीट', 'Print / Share PDF'], result: ['Result Sheet', 'Consolidated'], progress: ['प्रगतीपत्रक', 'Final Report Card'], ledger: ['वार्षिक निकाल', 'Session Report'], rank: ['वर्गनिहाय निकाल', 'Top Rankers'] };
/** Classes, sections and subjects this person may open. */
export function scope(boot, forReport) {
  const adm = boot.user.role === 'admin', mine = boot.mine, act = new Set(boot.class_subjects.filter(x => +x.active).map(x => x.class_id + '|' + x.subject_id));
  const secs = boot.sections.filter(s => adm || mine.some(m => m.section_id === s.id) || (forReport && +s.teacher_id === +boot.user.id));
  const classes = boot.classes.filter(c => secs.some(s => s.class_id === c.id));
  const subs = sec => boot.subjects.filter(j => sec && act.has(sec.class_id + '|' + j.id) && (adm || mine.some(m => m.section_id === sec.id && m.subject_id === j.id)));
  return { classes, secs, subs };
}
export function usePick(boot, forReport, needSub = true) {
  const sc = scope(boot, forReport), [cls, setC] = useState(null), [sec, setS] = useState(null), [sub, setJ] = useState(null), [term, setT] = useState(1);
  const c = sc.classes.find(x => x.id === cls) || sc.classes[0], ss = sc.secs.filter(s => s.class_id === c?.id && (!needSub || sc.subs(s).length)), s = ss.find(x => x.id === sec) || ss[0], js = sc.subs(s), j = js.find(x => x.id === sub) || js[0];
  return { term, cls: c, sec: s, sub: j, subs: js, ui: <>{<Pills label={T('Class')} value={c?.id} items={sc.classes.map(x => [x.id, x.name.replace(/^Class /, '')])} onChange={setC} />}<Pills label={T('Section')} value={s?.id} items={ss.map(x => [x.id, x.name])} onChange={setS} /></>, termUi: <Pills label={T('Exam')} value={term} items={[1, 2].map(t => [t, TERMS[t]])} onChange={setT} />, subUi: <Pills label={T('Subject')} value={j?.id} items={js.map(x => [x.id, x.name])} onChange={setJ} />, empty: !sc.classes.length };
}
export function Report({ boot, kind, onBack }) {
  const one = kind === 'result' || kind === 'progress', p = usePick(boot, kind !== 'pdf', kind === 'pdf'), [st, setSt] = useState(''), [list, setList] = useState([]), [reps, setReps] = useState(null), [err, setErr] = useState(''), [busy, act] = useAct(), top = useRef();
  useEffect(() => { setReps(null); }, [kind, p.term, p.sec?.id, p.sub?.id, st]);
  useEffect(() => { if (!one || !p.sec) return; setSt(''); setList([]); let live = true; cached('report', { section: p.sec.id }).then(d => { if (live) setList(d.students); }, e => setErr(e.message)); return () => { live = false; }; }, [one, p.sec?.id]);
  const go = () => act(async () => {
    setErr(''); const S = boot.school; let r;
    if (kind === 'pdf') { const d = await cached('sheet', { term: p.term, section: p.sec.id, subject: p.sub.id }); if (!d.students.length) throw new Error('Is class mein koi student nahi hai'); r = [R.sheetPdf(S, d, p.sub.name)]; }
    else { const d = await cached('report', { section: p.sec.id }); if (!d.students.length) throw new Error('Is class mein koi student nahi hai'); const who = st ? d.students.filter(s => String(s.id) === st) : d.students; r = kind === 'result' ? who.map(s => R.resultSheet(S, d, s)) : kind === 'progress' ? who.map(s => R.progressCard(S, d, s)) : [kind === 'ledger' ? R.ledger(S, d) : R.rankers(S, d)]; if (one && !st) r[0].batch = `${KINDS[kind][0]}_${d.section.cname}_${d.section.name}`; }
    setReps(r); setTimeout(() => top.current?.scrollIntoView({ behavior: 'smooth' }), 50);
  });
  return <div className="page"><header className="ptop"><button type="button" className="ib" onClick={onBack} aria-label={T('Back')}><MdArrowBack /></button><h1>{KINDS[kind][0]}<small>{T(KINDS[kind][1])}</small></h1></header>
    <div className="body">{p.empty ? <div className="empty"><p>Aapko abhi koi class assign nahi hui hai. School admin se baat karo.</p></div> : <div className="card pad pick">{kind === 'pdf' && p.termUi}{p.ui}{kind === 'pdf' && p.subUi}{one && <Select label={T('Student')} value={st} onChange={setSt} empty={`${T('All')} (${list.length})`} items={list.map(s => [s.id, `${s.roll} - ${s.name}`])} />}
      <Btn kind="gold" busy={busy} disabled={!p.sec || (kind === 'pdf' && !p.sub)} onClick={go}>{T('View Report')}</Btn></div>}{err && <Err>{err}</Err>}
      <div ref={top} />{reps && <Preview key={reps[0].file + reps.length} reps={reps} xls={!one || reps.length === 1} />}</div></div>;
}
function Preview({ reps, xls }) {
  const box = useRef(), [zoom, setZ] = useState(false), [blob, setB] = useState(null), [fail, setF] = useState(''), [busy, act] = useAct(), name = reps[0].batch || reps[0].file;
  useEffect(() => { let live = true; (async () => { const d = await R.draw(reps[0]); if (!live) return; box.current.replaceChildren(...d.pages); const b = await R.pdf(reps); if (live) setB(b); })().catch(e => { console.error(e); live && setF('Report nahi bani. Dobara try karo.'); }); return () => { live = false; }; }, [reps]);
  if (fail) return <Err>{fail}</Err>;
  const send = (b, ext, m) => act(async () => { const r = await R.send(b, name + ext, m); if (r === 'saved') toast(m === 'share' ? 'File download ho gayi. WhatsApp mein attach kar do.' : 'File download ho gayi'); });
  return <div className="prev"><div className="row sp prevbar"><b>{reps.length > 1 ? `${reps.length} pages, pehla page:` : 'Preview'}</b><span className="row"><button type="button" className="ib dark" aria-label="Zoom" onClick={() => setZ(!zoom)}>{zoom ? <MdZoomOut /> : <MdZoomIn />}</button><button type="button" className="ib dark" aria-label={T('Print')} onClick={() => act(() => R.print(reps))}><MdOutlinePrint /></button></span></div>
    <div className={'canv' + (zoom ? ' zoom' : '')} ref={box}><Load /></div>
    <div className="shareb"><Btn kind="green" icon={MdSend} busy={busy || !blob} onClick={() => send(blob, '.pdf', 'share')}>{T('Share on WhatsApp')}</Btn><Btn kind="line" icon={MdPictureAsPdf} disabled={!blob} onClick={() => send(blob, '.pdf', 'save')}>PDF</Btn>{xls && <Btn kind="line" icon={MdTableView} onClick={() => send(R.excel(reps[0]), '.xlsx', 'save')}>Excel</Btn>}</div></div>;
}
