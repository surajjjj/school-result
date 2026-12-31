// One description of each report feeds the screen, the PDF, the print and the Excel, so the format is always the same.
import { COMPS, TERMS, GRADES, calc, grade, dev, ordinal } from './lib.js';
const H1 = ['तोंडी', 'प्रात्यक्षिक\n/ उपक्रम', 'प्रकल्प\n/ कृती', 'चाचणी', 'स्वाध्याय', 'एकूण', 'तोंडी', 'प्रात्यक्षिक', 'लेखी', 'एकूण'];
const c = (t, o) => ({ t: t === undefined || t === null || t === '' ? '' : String(t), ...o }), B = { b: 1 }, G = { b: 1, bg: 1 }, L = { al: 'l' };
const head2 = first => [[c('क्र.', { rs: 2 }), c(first, { rs: 2 }), c('आकारिक मूल्यमापन ( अ )', { cs: 6 }), c('संकलित मूल्यमापन ( ब )', { cs: 4 }), c('एकूण\nअ+ब', { rs: 2 }), c('श्रेणी', { rs: 2 })], H1.map(h => c(h))];
function nine(m, comps) {
  const r = calc(m, comps), v = i => c(comps[i].on && m && m[i] !== undefined ? m[i] : '-'), d = x => c(r.any ? x : '-', G);
  return [0, 1, 2, 3, 4].map(v).concat(d(r.a), [5, 6, 7].map(v), d(r.b), d(r.t), c(r.g, B));
}
const cls = s => `${s.cname} ${ordinal(s.cname)}`;
const m3 = (d, t, st, j) => d.marks[t]?.[st]?.[j];
export function sheetPdf(school, d, subject) {
  const max = d.comps.reduce((a, x) => a + (x.on ? x.max : 0), 0), n = /\d+/.exec(d.section.cname)?.[0];
  return { file: `${d.section.cname}_${d.section.name}_${subject}`, frame: false, foot: 1, blocks: [
    { k: 'line', cells: [c(`शाळेचे नाव:- ${school.school}`, { b: 1 })], fs: 11.5 },
    ...[[`शैक्षणिक वर्ष:-${dev(school.year)}`, `सत्र:- ${TERMS[d.term]}`], [`इयत्ता:-${n ? dev(n) + ordinal(d.section.cname) : d.section.cname}`, `तुकडी:-${d.section.name}`], [`विषय:- ${subject}`, `गुण:-${dev(max)}`]].map(r => ({ k: 'line', cells: r.map(x => c(x, B)), fs: 9.5 })),
    { k: 'line', cells: [c(`शिक्षक:- ${d.teacher || ''}`, B)], fs: 11 }, { k: 'rule' },
    { k: 'table', fs: 8, w: [22, 116, 34, 36, 30, 32, 38, 32, 32, 36, 30, 32, 32, 32], head: [['क्र.', 'विद्यार्थ्यांचे नाव', 'तोंडी (अ)', 'प्रात्यक्षिक', 'प्रकल्प', 'चाचणी', 'स्वाध्याय', 'एकूण', 'तोंडी', 'प्रात्यक्षिक', 'लेखी', 'एकूण', 'एकूण', 'श्रेणी'].map(x => c(x))],
      body: d.students.map(s => [c(s.roll), c(s.name), ...nine(d.marks[s.id], d.comps)]) }] };
}
export function resultSheet(school, d, st) {
  const bl = [{ k: 'line', cells: [c(`विद्यार्थ्याचे नाव : ${st.name}`, { b: 1, al: 'l' })], fs: 12 }, { k: 'line', cells: [c(`हजेरी क्र. : ${st.roll}      इयत्ता : ${cls(d.section)}      तुकडी : ${d.section.name}`, { b: 1, al: 'l' })], fs: 10 }];
  [1, 2].forEach(t => {
    let a = 0, b = 0; const body = d.subjects.map((j, i) => { const m = m3(d, t, st.id, j.id), r = calc(m, j.comps); a += r.a; b += r.b; return [c(i + 1), c(j.name, L), ...nine(m, j.comps)]; });
    body.push([c('', G), c('एकूण', { ...G, al: 'r' }), ...[0, 1, 2, 3, 4].map(() => c('', G)), c(a, G), ...[5, 6, 7].map(() => c('', G)), c(b, G), c(Math.round((a + b) * 10) / 10, G), c('', G)]);
    bl.push({ k: 'gap', h: 12 }, { k: 'line', cells: [c(`${TERMS[t]} (सन ${school.year})`, B)], fs: 11 }, { k: 'table', fs: 8.5, w: [22, 84, 34, 42, 36, 34, 40, 34, 34, 42, 32, 34, 36, 32], head: head2('विषय'), body });
  });
  return { file: `Student_Report_Sheet_${st.roll}_${st.name}`, land: 1, frame: 1, blocks: bl };
}
export function progressCard(school, d, st) {
  const cell = (t, j) => { const r = calc(m3(d, t, st.id, j.id), j.comps); return c(r.any ? `${r.t}\n(${r.g})` : '-', B); };
  return { file: `Pragati_Patrak_${st.roll}_${st.name}`, frame: 1, blocks: [
    { k: 'line', cells: [c(school.school.toUpperCase(), B)], fs: 19 }, { k: 'line', cells: [c(school.place, B)], fs: 11 }, { k: 'gap', h: 6 },
    { k: 'line', cells: [c(school.udise ? `Udise No.\n${school.udise}` : '', { b: 1, al: 'l' }), c('* प्रगती पत्रक *', { b: 1, box: 1, fs: 14 }), c(`${school.board}\nशैक्षणिक वर्ष\n${school.year}`, { b: 1, al: 'r' })], fs: 10 }, { k: 'rule' },
    { k: 'line', w: [3, 1], cells: [c(`विद्यार्थ्याचे नाव : ${st.name}`, { b: 1, al: 'l' }), c(st.reg_no ? `रजि. क्र. ${st.reg_no}` : '', { b: 1, al: 'r' })], fs: 12 },
    { k: 'line', w: [3, 1], cells: [c(`इ. ${cls(d.section)}     तुकडी - ${d.section.name}\nहजेरी क्र. - ${st.roll}`, { b: 1, al: 'l' }), c(`माध्यम : ${school.medium}`, { b: 1, al: 'r' })], fs: 11 }, { k: 'gap', h: 8 },
    { k: 'table', fs: 11, pad: 6, w: [36, 110, 72, 72, 200], head: [['अ.नं.', 'विषय', 'प्रथम\nसत्र', 'द्वितीय\nसत्र', 'वर्णनात्मक नोंदी'].map(x => c(x))], body: d.subjects.map((j, i) => [c(i + 1), c(j.name, { b: 1, al: 'l' }), cell(1, j), cell(2, j), c('')]) }, { k: 'gap', h: 12 },
    { k: 'table', fs: 8.5, w: [54, 44, 44, 44, 44, 44, 44, 44, 44, 58], head: [['गुणांचे\nवर्गांतर', '९१%\nते\n१००%', '८१%\nते\n९०%', '७१%\nते\n८०%', '६१%\nते\n७०%', '५१%\nते\n६०%', '४१%\nते\n५०%', '३३%\nते\n४०%', '२१%\nते\n३२%', '२०% व\nत्यापेक्षा\nकमी'].map(x => c(x))], body: [['श्रेणी', ...GRADES].map(x => c(x, B))] }, { k: 'gap', h: 8 },
    ...(school.notice ? [{ k: 'line', cells: [c(`सूचना:- ${school.notice}`, { b: 1, al: 'l' })], fs: 10.5 }] : []), { k: 'gap', h: 56 }, { k: 'sign', cells: ['Class Teacher', 'Principal Signature'] }] };
}
/** Yearly numbers for the whole class. A subject-term nobody has marks for is left out of the maximum. */
export function yearly(d) {
  const used = {}; [1, 2].forEach(t => d.subjects.forEach(j => { used[t + '|' + j.id] = d.students.some(s => calc(m3(d, t, s.id, j.id), j.comps).any); }));
  return d.students.map(s => {
    const o = { s, t: [0, 0, 0], max: [0, 0, 0], any: false };
    [1, 2].forEach(t => d.subjects.forEach(j => { if (!used[t + '|' + j.id]) return; const r = calc(m3(d, t, s.id, j.id), j.comps); o.t[t] += r.t; o.max[t] += r.max; o.any ||= r.any; }));
    const sum = o.t[1] + o.t[2], max = o.max[1] + o.max[2]; o.sum = Math.round(sum * 10) / 10; o.p = max ? 100 * sum / max : 0; o.p1 = o.max[1] ? 100 * o.t[1] / o.max[1] : null; o.p2 = o.max[2] ? 100 * o.t[2] / o.max[2] : null; return o;
  });
}
export function ledger(school, d) {
  return { file: `Varshik_Nikal_${d.section.cname}_${d.section.name}`, frame: 1, blocks: [
    { k: 'line', cells: [c(`शाळेचे नाव - ${school.school}      शैक्षणिक वर्ष ${school.year}`, { b: 1, al: 'l' })], fs: 11 }, { k: 'line', cells: [c(`इयत्ता - ${cls(d.section)}      तु - ${d.section.name}`, { b: 1, al: 'l' }), c('प्रथम सत्र / द्वितीय सत्र', { b: 1, al: 'r' })], fs: 11 }, { k: 'gap', h: 4 },
    { k: 'table', fs: 10, white: 1, w: [34, 170, 66, 66, 56, 56, 48], head: [['क्र.', 'विद्यार्थ्यांचे नाव', 'प्रथम सत्र', 'द्वितीय सत्र', 'एकूण', 'टक्के', 'श्रेणी'].map((x, i) => c(x, i === 1 ? L : {}))],
      body: yearly(d).map(o => [c(o.s.roll), c(o.s.name, L), c(o.max[1] ? o.t[1] : '-'), c(o.max[2] ? o.t[2] : '-'), c(o.any ? o.sum : '-'), c(o.any ? o.p.toFixed(2) : '-'), c(o.any ? grade(o.p) : '-', B)]) }] };
}
const CAT = ['GENERAL', 'OPEN', 'MIN', 'NT', 'OBC', 'SBC', 'SC', 'ST'];
export function rankers(school, d) {
  const y = yearly(d).filter(o => o.any), top = [...y].sort((a, b) => b.p - a.p || a.s.roll - b.s.roll), cats = [...new Set(d.students.map(s => s.category).filter(Boolean))].sort((a, b) => (CAT.indexOf(a) + 99) % 99 - (CAT.indexOf(b) + 99) % 99 || a.localeCompare(b));
  const three = o => o ? [c(o.sum), c(o.p.toFixed(2)), c(grade(o.p), B)] : [c(''), c(''), c('')], x = ['एकूण', 'टक्के', 'श्रेणी'];
  const count = k => GRADES.slice().reverse().map(g => c(y.filter(o => o[k] !== null && grade(o[k]) === g).length || (y.some(o => o[k] !== null) ? 0 : '-')));
  return { file: `Vargnihay_Nikal_${d.section.cname}_${d.section.name}`, frame: 1, blocks: [
    { k: 'line', cells: [c(`शाळेचे नाव - ${school.school}`, { b: 1, al: 'l' })], fs: 11 }, { k: 'line', cells: [c(`इयत्ता - ${cls(d.section)}      तुकडी - ${d.section.name}      वर्गशिक्षक - ${d.section.teacher || ''}`, { b: 1, al: 'l' })], fs: 11 }, { k: 'gap', h: 6 },
    { k: 'line', cells: [c('संवर्गनिहाय प्रथम, द्वितीय', B)], fs: 12 },
    { k: 'table', fs: 10, w: [56, 76, 180, 56, 56, 48], head: [['अ.क्र.', 'जात', 'विद्यार्थ्यांचे नाव', ...x].map((h, i) => c(h, i === 2 ? L : {}))], body: cats.flatMap(k => { const r = top.filter(o => o.s.category === k); return [0, 1].map(i => [c(['प्रथम', 'द्वितीय'][i]), c(i ? '' : k, B), c(r[i]?.s.name || '-', L), ...three(r[i])]); }) }, { k: 'gap', h: 12 },
    { k: 'line', cells: [c('वर्गात प्रथम, द्वितीय, तृतीय', B)], fs: 12 },
    { k: 'table', fs: 10, w: [66, 246, 56, 56, 48], head: [['क्र.', 'विद्यार्थ्यांचे नाव', ...x].map((h, i) => c(h, i === 1 ? L : {}))], body: [0, 1, 2].map(i => [c(['प्रथम', 'द्वितीय', 'तृतीय'][i], B), c(top[i]?.s.name || '-', L), ...three(top[i])]) }, { k: 'gap', h: 12 },
    { k: 'line', cells: [c('(टक्केवारी नुसार प्रथम, द्वितीय सत्र विद्यार्थी संख्या)', B)], fs: 11 },
    { k: 'table', fs: 8.5, w: [66, 46, 42, 42, 42, 42, 42, 42, 42, 42], head: [['श्रेणी', '२०% व\nकमी', '२१ ते\n३२', '३३ ते\n४०', '४१ ते\n५०', '५१ ते\n६०', '६१ ते\n७०', '७१ ते\n८०', '८१ ते\n९०', '९१ ते\n१००'].map(h => c(h))], body: [[c('प्रथम सत्र', B), ...count('p1')], [c('द्वितीय सत्र', B), ...count('p2')], [c('वार्षिक', B), ...count('p')]] }] };
}

// ---- drawing: A4 in points, drawn at 2.4x ----
const S = 2.4, FONT = 'Lat, Num, Dev, "Noto Sans Devanagari", sans-serif', PH = 1.42;
export async function draw(rep) {
  await Promise.all([400, 700].flatMap(w => [document.fonts.load(`${w} 12px Lat`, 'A1'), document.fonts.load(`${w} 12px Dev`, 'अ'), document.fonts.load(`${w} 12px Num`, '१')])).catch(() => { });
  const W = rep.land ? 842 : 595, Hh = rep.land ? 595 : 842, M = rep.frame ? 30 : 26, IN = rep.frame ? 14 : 0, X = M + IN, CW = W - 2 * X, bottom = Hh - M - IN - (rep.foot ? 14 : 0), pages = [];
  let cv, x, y;
  const page = () => { cv = document.createElement('canvas'); cv.width = W * S; cv.height = Hh * S; x = cv.getContext('2d'); x.scale(S, S); x.fillStyle = '#fff'; x.fillRect(0, 0, W, Hh); x.fillStyle = '#000'; x.strokeStyle = '#000'; x.textBaseline = 'middle'; y = M + IN; pages.push({ cv, x }); };
  const font = (fs, b) => { x.font = `${b ? 700 : 400} ${fs}px ${FONT}`; };
  const wrap = (t, fs, b, w) => { font(fs, b); return t.split('\n').flatMap(p => { if (x.measureText(p).width <= w || !p.includes(' ')) return [p]; const o = []; let l = ''; p.split(' ').forEach(q => { const n = l ? l + ' ' + q : q; if (l && x.measureText(n).width > w) { o.push(l); l = q; } else l = n; }); return [...o, l]; }); };
  const text = (ls, fs, b, al, l, t, w, h) => { font(fs, b); const lh = fs * PH, y0 = t + h / 2 - (ls.length - 1) * lh / 2; x.textAlign = al === 'l' ? 'left' : al === 'r' ? 'right' : 'center'; ls.forEach((s, i) => x.fillText(s, al === 'l' ? l : al === 'r' ? l + w : l + w / 2, y0 + i * lh + fs * .04, w)); };
  page();
  for (const bl of rep.blocks) {
    if (bl.k === 'gap') { y += bl.h; continue; }
    if (bl.k === 'rule') { y += 2; x.fillRect(X, y, CW, 1.6); y += 7; continue; }
    if (bl.k === 'sign') { if (y + 30 > bottom) page(); const w = CW / bl.cells.length; bl.cells.forEach((s, i) => { x.fillRect(X + i * w + w * .18, y, w * .64, 1); text([s], 11, 1, 'c', X + i * w, y + 4, w, 20); }); y += 30; continue; }
    if (bl.k === 'line') {
      const tw = (bl.w || bl.cells.map(() => 1)), sum = tw.reduce((a, b) => a + b, 0); let l = X; const cs = bl.cells.map((q, i) => { const w = CW * tw[i] / sum, r = { q, l, w, fs: q.fs || bl.fs }; l += w; r.ls = wrap(q.t, r.fs, q.b, w); return r; });
      const h = Math.max(...cs.map(r => r.ls.length * r.fs * PH + (r.q.box ? 12 : 0))) + 3; if (y + h > bottom) page();
      cs.forEach(r => { if (r.q.box) { font(r.fs, r.q.b); const w = x.measureText(r.q.t).width + 24, hh = r.fs * PH + 10; x.lineWidth = 1.3; x.strokeRect(r.l + (r.w - w) / 2, y + (h - hh) / 2, w, hh); } text(r.ls, r.fs, r.q.b, r.q.al, r.l, y, r.w, h); }); y += h; continue;
    }
    const sw = bl.w.reduce((a, b) => a + b, 0), cw = bl.w.map(w => w * CW / sw), cx = cw.reduce((a, w) => [...a, a[a.length - 1] + w], [X]), fs = bl.fs, pad = bl.pad || 3.2;
    const lay = (rs, hd) => {
      const occ = {}, cells = [], hs = rs.map(() => 0);
      rs.forEach((r, i) => { let k = 0; r.forEach(q => { while (occ[i + '|' + k]) k++; const a = q.cs || 1, b = q.rs || 1; for (let p = 0; p < a; p++) for (let z = 0; z < b; z++) occ[(i + z) + '|' + (k + p)] = 1; const w = cx[k + a] - cx[k], ls = wrap(q.t, fs, hd || q.b, w - 5); cells.push({ q, i, k, a, b, ls }); if (b === 1) hs[i] = Math.max(hs[i], ls.length * fs * PH + 2 * pad); k += a; }); });
      cells.filter(e => e.b > 1).forEach(e => { const need = e.ls.length * fs * PH + 2 * pad, have = hs.slice(e.i, e.i + e.b).reduce((a, b) => a + b, 0); if (need > have) hs[e.i + e.b - 1] += need - have; });
      return { cells, hs, h: hs.reduce((a, b) => a + b, 0), hd };
    };
    const paint = o => { const ys = o.hs.reduce((a, h) => [...a, a[a.length - 1] + h], [y]); x.lineWidth = .8; o.cells.forEach(e => { const l = cx[e.k], w = cx[e.k + e.a] - l, t = ys[e.i], h = ys[e.i + e.b] - t; if ((o.hd && !bl.white) || e.q.bg) { x.fillStyle = o.hd ? '#ececee' : '#f3f3f5'; x.fillRect(l, t, w, h); x.fillStyle = '#000'; } x.strokeRect(l, t, w, h); if (e.q.t) text(e.ls, fs, o.hd || e.q.b, e.q.al, l + (e.q.al === 'l' ? 5 : 2), t, w - (e.q.al ? 7 : 4), h); }); y += o.h; };
    const hd = lay(bl.head, true), bd = bl.body.map(r => lay([r], false));
    if (y + hd.h + (bd[0]?.h || 0) > bottom) page();
    paint(hd); bd.forEach(r => { if (y + r.h > bottom) { page(); paint(hd); } paint(r); });
  }
  pages.forEach((p, i) => { p.x.textAlign = 'center'; if (rep.frame) { p.x.lineWidth = 1.6; const h = pages.length === 1 ? Math.min(Hh - 2 * M, y + IN - M) : Hh - 2 * M; p.x.strokeRect(M, M, W - 2 * M, h); } if (rep.foot) { x = p.x; font(8, 1); p.x.fillText(`पान ${i + 1} / ${pages.length}`, W / 2, Hh - 22); } });
  return { W, H: Hh, pages: pages.map(p => p.cv) };
}
const enc = s => new TextEncoder().encode(s);
export async function pdf(reps) {
  const parts = [], off = []; let len = 0, n = 0; const put = d => { const u = typeof d === 'string' ? enc(d) : d; parts.push(u); len += u.length; }, obj = (id, ...d) => { off[id] = len; put(`${id} 0 obj\n`); d.forEach(put); put('\nendobj\n'); };
  put('%PDF-1.4\n%\xE2\xE3\n'); const kids = []; n = 2;
  for (const rep of reps) {
    const d = await draw(rep);
    for (const cv of d.pages) {
      const j = new Uint8Array(await (await new Promise(r => cv.toBlob(r, 'image/jpeg', .9))).arrayBuffer()), p = ++n, im = ++n, st = ++n, s = `q ${d.W} 0 0 ${d.H} 0 0 cm /I Do Q`; kids.push(`${p} 0 R`);
      obj(p, `<</Type/Page/Parent 2 0 R/MediaBox[0 0 ${d.W} ${d.H}]/Resources<</XObject<</I ${im} 0 R>>>>/Contents ${st} 0 R>>`);
      obj(im, `<</Type/XObject/Subtype/Image/Width ${cv.width}/Height ${cv.height}/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/DCTDecode/Length ${j.length}>>stream\n`, j, '\nendstream'); obj(st, `<</Length ${s.length}>>stream\n${s}\nendstream`); cv.width = cv.height = 0;
    }
  }
  obj(1, '<</Type/Catalog/Pages 2 0 R>>'); obj(2, `<</Type/Pages/Kids[${kids.join(' ')}]/Count ${kids.length}>>`);
  const x = len; put(`xref\n0 ${n + 1}\n0000000000 65535 f \n` + off.slice(1).map(o => String(o).padStart(10, '0') + ' 00000 n \n').join('') + `trailer<</Size ${n + 1}/Root 1 0 R>>\nstartxref\n${x}\n%%EOF`);
  return new Blob(parts, { type: 'application/pdf' });
}
const CRC = (() => { const t = []; for (let i = 0; i < 256; i++) { let k = i; for (let j = 0; j < 8; j++) k = k & 1 ? 0xEDB88320 ^ (k >>> 1) : k >>> 1; t[i] = k >>> 0; } return u => { let k = ~0; for (const b of u) k = t[(k ^ b) & 255] ^ (k >>> 8); return ~k >>> 0; }; })();
function zip(files) {
  const out = [], cen = []; let o = 0; const le = (v, n) => Uint8Array.from({ length: n }, (_, i) => (v >>> (8 * i)) & 255), cat = a => { const u = new Uint8Array(a.reduce((s, b) => s + b.length, 0)); let p = 0; a.forEach(b => { u.set(b, p); p += b.length; }); return u; };
  for (const [n, s] of files) { const nm = enc(n), d = enc(s), h = cat([le(20, 2), le(0x800, 2), le(0, 2), le(0, 2), le(0x5a21, 2), le(CRC(d), 4), le(d.length, 4), le(d.length, 4), le(nm.length, 2), le(0, 2)]), l = cat([le(0x04034b50, 4), h, nm, d]); out.push(l); cen.push(cat([le(0x02014b50, 4), le(20, 2), h, le(0, 2), le(0, 2), le(0, 2), le(0, 4), le(o, 4), nm])); o += l.length; }
  const c2 = cat(cen); return cat([...out, c2, le(0x06054b50, 4), le(0, 4), le(files.length, 2), le(files.length, 2), le(c2.length, 4), le(o, 4), le(0, 2)]);
}
export function excel(rep) {
  const tabs = rep.blocks.filter(b => b.k === 'table'), span = Math.max(...tabs.map(t => t.w.length)), big = tabs.reduce((a, b) => b.w.length > a.w.length ? b : a), A = i => (i > 25 ? 'A' : '') + String.fromCharCode(65 + i % 26), e = s => s.replace(/&/g, '&amp;').replace(/</g, '&lt;'); let n = 0; const rs = [], mg = [];
  const put = (cells) => { n++; rs.push(`<row r="${n}">` + cells.sort((a, b) => a.k - b.k).map(({ k, t, s }) => t !== '' && s !== 5 && /^\d+(\.\d+)?$/.test(t) ? `<c r="${A(k)}${n}" s="${s}"><v>${+t}</v></c>` : `<c r="${A(k)}${n}" s="${s}" t="inlineStr"><is><t xml:space="preserve">${e(t)}</t></is></c>`).join('') + '</row>'); };
  for (const b of rep.blocks) {
    if (b.k === 'gap') { put([]); continue; }
    if (b.k === 'line') { const q = b.cells.filter(x => x.t); if (!q.length) continue; const w = Math.floor(span / q.length); put(q.map((x, i) => ({ k: i * w, t: x.t.replace(/\n/g, ' '), s: 5 }))); if (w > 1) q.forEach((x, i) => mg.push(`${A(i * w)}${n}:${A(i * w + w - 1)}${n}`)); continue; }
    if (b.k !== 'table') continue;
    const occ = {}; [...b.head.map(r => [r, 1]), ...b.body.map(r => [r, 0])].forEach(([r, hd], i) => { let k = 0; const o = []; r.forEach(q => { while (occ[i + '|' + k]) { o.push({ k, t: '', s: 2 }); k++; } const a = q.cs || 1, z = q.rs || 1; for (let p = 0; p < a; p++) { for (let v = 1; v < z; v++) occ[(i + v) + '|' + (k + p)] = 1; o.push({ k: k + p, t: p ? '' : q.t.replace(/\n/g, ' '), s: hd ? 2 : q.al === 'l' ? 3 : q.b ? 4 : 1 }); } if (a > 1 || z > 1) mg.push(`${A(k)}${n + 1}:${A(k + a - 1)}${n + z}`); k += a; }); while (occ[i + '|' + k]) { o.push({ k, t: '', s: 2 }); k++; } put(o); });
  }
  const h = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>', ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main', or = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships', pk = 'http://schemas.openxmlformats.org/package/2006/', al = (x) => `<alignment horizontal="${x}" vertical="center" wrapText="1"/>`, bd = '<left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/>';
  const u = zip([['[Content_Types].xml', `${h}<Types xmlns="${pk}content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>`],
    ['_rels/.rels', `${h}<Relationships xmlns="${pk}relationships"><Relationship Id="rId1" Type="${or}/officeDocument" Target="xl/workbook.xml"/></Relationships>`], ['xl/workbook.xml', `${h}<workbook xmlns="${ns}" xmlns:r="${or}"><sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>`],
    ['xl/_rels/workbook.xml.rels', `${h}<Relationships xmlns="${pk}relationships"><Relationship Id="rId1" Type="${or}/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="${or}/styles" Target="styles.xml"/></Relationships>`],
    ['xl/styles.xml', `${h}<styleSheet xmlns="${ns}"><fonts count="2"><font><sz val="11"/><name val="Nirmala UI"/></font><font><b/><sz val="11"/><name val="Nirmala UI"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFECECEE"/></patternFill></fill></fills><borders count="2"><border/><border>${bd}</border></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="6"><xf/>${[[0, 0, 1, 'center'], [1, 2, 1, 'center'], [0, 0, 1, 'left'], [1, 0, 1, 'center'], [1, 0, 0, 'center']].map(([f, g, b, a]) => `<xf fontId="${f}" fillId="${g}" borderId="${b}" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">${al(a)}</xf>`).join('')}</cellXfs></styleSheet>`],
    ['xl/worksheets/sheet1.xml', `${h}<worksheet xmlns="${ns}"><cols>${big.w.map((w, i) => `<col min="${i + 1}" max="${i + 1}" width="${Math.max(8, w / 5.2).toFixed(1)}" customWidth="1"/>`).join('')}</cols><sheetData>${rs.join('')}</sheetData>${mg.length ? `<mergeCells count="${mg.length}">${mg.map(m => `<mergeCell ref="${m}"/>`).join('')}</mergeCells>` : ''}<pageSetup paperSize="9" orientation="${rep.land || span > 9 ? 'landscape' : 'portrait'}"/></worksheet>`]]);
  return new Blob([u], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
}
/** share: phone share sheet (WhatsApp etc.), else download. */
export async function send(blob, name, mode) {
  name = name.replace(/[^\p{L}\p{M}\p{N}_.-]+/gu, '_');
  if (window.AndroidApp) { const b = await new Promise(r => { const f = new FileReader(); f.onload = () => r(f.result.split(',')[1]); f.readAsDataURL(blob); }); window.AndroidApp.file(b, name, blob.type, mode); return 'app'; }
  const file = new File([blob], name, { type: blob.type });
  if (mode === 'share' && navigator.canShare?.({ files: [file] })) { try { await navigator.share({ files: [file], title: name }); return 'shared'; } catch (e) { if (e.name === 'AbortError') return 'cancel'; } }
  const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name; document.body.append(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 60000); return 'saved';
}
export async function print(reps) {
  if (window.AndroidApp) return send(await pdf(reps), reps[0].file + '.pdf', 'print');
  const box = document.createElement('div'); box.id = 'print'; const land = !!reps[0].land; const st = document.createElement('style'); st.textContent = `@page{size:A4 ${land ? 'landscape' : 'portrait'};margin:0}`; box.append(st);
  for (const r of reps) for (const cv of (await draw(r)).pages) { const i = new Image(); i.src = cv.toDataURL('image/jpeg', .92); await i.decode(); box.append(i); }
  document.body.append(box); window.print(); setTimeout(() => box.remove(), 1500);
}
