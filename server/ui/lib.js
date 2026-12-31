import { useSyncExternalStore } from 'react';
export const COMPS = ['तोंडी', 'प्रात्यक्षिक / उपक्रम', 'प्रकल्प / कृती', 'चाचणी', 'स्वाध्याय', 'तोंडी', 'प्रात्यक्षिक', 'लेखी'];
export const TERMS = { 1: 'प्रथम सत्र', 2: 'द्वितीय सत्र' };
const GR = [[91, 'अ-१'], [81, 'अ-२'], [71, 'ब-१'], [61, 'ब-२'], [51, 'क-१'], [41, 'क-२'], [33, 'ड'], [21, 'ई-१'], [0, 'ई-२']];
export const GRADES = GR.map(g => g[1]);
export const grade = p => { p = Math.round(p); return GR.find(g => p >= g[0])[1]; };
export const dev = x => String(x).replace(/\d/g, d => '०१२३४५६७८९'[d]);
export const num = x => { const s = String(x ?? '').replace(/[०-९]/g, d => '०१२३४५६७८९'.indexOf(d)).trim(); return s === '' || !/^\d*\.?\d*$/.test(s) || s === '.' ? null : Number(s); };
export const ordinal = name => { const m = /\d+/.exec(name); if (!m) return ''; const n = +m[0]; return n === 1 ? 'ली' : n === 2 || n === 3 ? 'री' : n === 4 ? 'थी' : 'वी'; };
/** Totals for one subject row. Columns that are off count neither in the marks nor in the maximum. */
export function calc(m, comps) {
  let a = 0, b = 0, max = 0, any = false, full = true;
  comps.forEach((c, i) => { if (!c.on) return; max += c.max; const v = m ? m[i] : undefined; if (v === undefined || v === null || v === '') { full = false; return; } any = true; if (i < 5) a += +v; else b += +v; });
  const r = n => Math.round(n * 10) / 10;
  return { a: r(a), b: r(b), t: r(a + b), max, any, full, g: any ? grade(100 * (a + b) / max) : '-' };
}

// ---- server ----
export class ApiError extends Error { constructor(m, status) { super(m); this.status = status; } }
export const session = { onExpired: () => { } };
export async function api(name, body = {}, form) {
  let r;
  const ctl = new AbortController(), t = setTimeout(() => ctl.abort(), form ? 90000 : 25000);
  try { r = await fetch('/api/' + name, { method: 'POST', credentials: 'same-origin', signal: ctl.signal, headers: { 'X-School': '1', ...(form ? {} : { 'Content-Type': 'application/json' }) }, body: form || JSON.stringify(body) }); }
  catch (e) { throw new ApiError(T('No internet. Try again when you are online.'), 0); } finally { clearTimeout(t); }
  let j; try { j = await r.json(); } catch (e) { throw new ApiError(T('The server did not answer properly. Try again.'), r.status === 200 ? 502 : r.status); }
  if (!j.ok) { if (r.status === 401 && name !== 'login') session.onExpired(); throw new ApiError(j.error, r.status); }
  return j.data;
}
export const ls = { get(k) { try { return JSON.parse(localStorage.getItem(k)); } catch (e) { return null; } }, set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); return true; } catch (e) { return false; } }, del(k) { try { localStorage.removeItem(k); } catch (e) { } } };
/** Fresh from the server; the last copy when offline. */
export async function cached(name, body) {
  const k = 'c|' + (session.uid || 0) + '|' + name + '|' + JSON.stringify(body || {});
  try { const d = await api(name, body); if (!ls.set(k, d)) { Object.keys(localStorage).filter(x => x.startsWith('c|')).forEach(ls.del); ls.set(k, d); } return d; }
  catch (e) { if (e.status === 0 || e.status >= 500) { const d = ls.get(k); if (d) return Object.assign(d, { offline: true }); } throw e; }
}

// ---- marks waiting to be saved: each box is written to the phone the moment it is typed ----
const P = 'm|'; let subs = new Set(), state = { left: 0, busy: false, offline: false, err: '' }, timer = null, running = null;
const set = s => { state = { ...state, ...s }; subs.forEach(f => f()); };
const keys = () => { try { return Object.keys(localStorage).filter(k => k.startsWith(P + session.uid + '|')); } catch (e) { return []; } };
export const useSync = () => useSyncExternalStore(f => (subs.add(f), () => subs.delete(f)), () => state);
export const cellKey = (yr, term, sec, sub, s, c) => [P + session.uid, yr, term, sec, sub, s, c].join('|');
export function queue(k, v, base, clear) {
  const old = ls.get(k); const ok = ls.set(k, { v, base: old ? old.base : base ?? null, clear: clear ? 1 : 0, n: Date.now() + Math.random() });
  set({ left: keys().length, err: ok ? '' : T('Phone storage is full. Keep the app open until it says Saved.') }); clearTimeout(timer); timer = setTimeout(flush, 700);
}
export const unqueue = k => { ls.del(k); set({ left: keys().length }); };
export function pendingFor(yr, term, sec, sub) { const pre = [P + session.uid, yr, term, sec, sub].join('|') + '|', o = {}; keys().forEach(k => { if (k.startsWith(pre)) { const [s, c] = k.slice(pre.length).split('|'); (o[s] ||= {})[c] = ls.get(k); } }); return o; }
export const listeners = new Set();
export function flush() { return running ||= doFlush().finally(() => { running = null; }); }
async function doFlush() {
  clearTimeout(timer);
  for (let round = 0; round < 40; round++) {
    const all = keys().filter(k => { const x = ls.get(k); return x && !x.stop; }); set({ left: keys().length });
    if (!all.length) { set({ busy: false, offline: false }); return true; }
    const g = {}; all.forEach(k => { const p = k.split('|'); (g[p.slice(2, 6).join('|')] ||= []).push(k); });
    const [gk, ks] = Object.entries(g)[0], [yr, term, section, subject] = gk.split('|'), part = ks.slice(0, 400), sent = part.map(k => ({ k, ...ls.get(k) }));
    if (yr !== session.year) { part.forEach(k => ls.set(k, { ...ls.get(k), stop: 1 })); set({ err: T('Some marks are from another school year and were not sent.') }); continue; }
    set({ busy: true });
    try {
      const r = await api('save_marks', { term: +term, section: +section, subject: +subject, cells: sent.map(x => { const p = x.k.split('|'); return { s: +p[6], c: +p[7], v: x.v, base: x.base, clear: x.clear, force: x.force }; }) });
      const now = {}; r.saved.forEach(x => { now[x.s + '|' + x.c] = x; });
      sent.forEach(x => { const id = x.k.split('|').slice(6).join('|'), cur = ls.get(x.k); if (!now[id]) return; if (cur && cur.n !== x.n) ls.set(x.k, { ...cur, base: now[id].v }); else ls.del(x.k); });
      const stop = (x, extra) => { const k = [P + session.uid, yr, term, section, subject, x.s, x.c].join('|'), cur = ls.get(k); if (cur) ls.set(k, { ...cur, stop: 1, ...extra }); };
      r.bad.forEach(x => stop(x, { why: x.why })); r.clash.forEach(x => stop(x, { server: x.server }));
      sent.forEach(x => { const id = x.k.split('|').slice(6).join('|'); if (x.v === null && !x.clear && !now[id]) ls.del(x.k); });
      listeners.forEach(f => f({ yr, term: +term, section: +section, subject: +subject, ...r }));
      set({ left: keys().length, offline: false, err: '' });
    } catch (e) {
      set({ busy: false, offline: e.status === 0 || e.status >= 500, err: e.status === 0 || e.status >= 500 ? '' : e.message });
      if (e.status === 0 || e.status >= 500) { clearTimeout(timer); timer = setTimeout(flush, 8000); }
      return false;
    }
  }
}
if (typeof window !== 'undefined') { window.addEventListener('online', flush); document.addEventListener('visibilitychange', flush); }

// ---- language ----
export const lang = { v: ls.get('lang') || 'en', set(v) { this.v = v; ls.set('lang', v); } };
const HI = {
  'Sign In': 'लॉगिन करें', 'Teacher Portal': 'शिक्षक पोर्टल', 'Access your teaching dashboard': 'अपने डैशबोर्ड में जाएँ', 'Email Address': 'ईमेल', 'Password': 'पासवर्ड', 'Enter your email address': 'अपना ईमेल लिखें', 'Enter your password': 'अपना पासवर्ड लिखें', 'Secure, encrypted connection': 'सुरक्षित कनेक्शन',
  'Home': 'होम', 'Marks': 'गुण', 'Attend': 'हाज़िरी', 'Gallery': 'गैलरी', 'Profile': 'प्रोफ़ाइल', 'Welcome back,': 'नमस्ते,', 'Attendance': 'हाज़िरी', 'Marks Entry': 'गुण भरें', 'My Profile': 'मेरी प्रोफ़ाइल', 'My classes': 'मेरी कक्षाएँ', 'subjects done': 'विषय पूरे', 'class(es)': 'कक्षाएँ', 'subject(s)': 'विषय', 'Submitted': 'सबमिट हुआ', 'Filled': 'भर गया', 'Not started': 'शुरू नहीं हुआ', 'filled': 'भरे',
  'Marks & Reports': 'गुण और रिपोर्ट', 'Manage marks and generate reports': 'गुण भरें और रिपोर्ट निकालें', 'Start marks entry': 'गुण भरना शुरू करें', 'Reports': 'रिपोर्ट', 'Print / Share PDF': 'प्रिंट / शेयर PDF', 'Consolidated': 'एक विद्यार्थी, दोनों सत्र', 'Final Report Card': 'अंतिम रिपोर्ट कार्ड', 'Session Report': 'पूरी कक्षा', 'Top Rankers': 'टॉप विद्यार्थी',
  'Enter marks for your assigned classes': 'अपनी कक्षा के गुण भरें', 'Exam': 'सत्र', 'Class': 'कक्षा', 'Section': 'तुकड़ी', 'Subject': 'विषय', 'Student': 'विद्यार्थी', 'Load Marks Catalog': 'शीट खोलें', 'View Report': 'रिपोर्ट देखें', 'Submit Catalog': 'सबमिट करें', 'Saved': 'सेव हुआ', 'Saving...': 'सेव हो रहा है...', 'Will save when online': 'नेट आने पर सेव होगा', 'students filled': 'विद्यार्थी भरे', 'Next': 'आगे', 'Back': 'पीछे', 'Cancel': 'रद्द करें', 'Save': 'सेव करें', 'Delete': 'हटाएँ', 'Close': 'बंद करें', 'Edit': 'बदलें', 'Search': 'खोजें', 'All': 'सभी', 'All classes': 'सभी कक्षाएँ',
  'Share on WhatsApp': 'WhatsApp पर भेजें', 'Share as PDF': 'PDF शेयर करें', 'Print': 'प्रिंट', 'Present': 'उपस्थित', 'Absent': 'अनुपस्थित', 'Leave': 'छुट्टी', 'Log out': 'लॉगआउट', 'Change password': 'पासवर्ड बदलें', 'Old password': 'पुराना पासवर्ड', 'New password': 'नया पासवर्ड', 'Language': 'भाषा', 'Add photo': 'फोटो जोड़ें', 'Date': 'तारीख',
  'Dashboard': 'डैशबोर्ड', 'Students': 'विद्यार्थी', 'Teachers': 'शिक्षक', 'Classes & Subjects': 'कक्षा और विषय', 'Marks History': 'गुण हिस्ट्री', 'Settings': 'सेटिंग', 'Bulk Marks': 'बल्क गुण अपलोड', 'Add student': 'विद्यार्थी जोड़ें', 'Add teacher': 'शिक्षक जोड़ें', 'Excel upload': 'Excel अपलोड', 'Classes': 'कक्षाएँ', 'Name': 'नाम', 'Phone': 'फोन', 'Roll no.': 'हजेरी क्र.', 'Restore': 'वापस लाएँ', 'Admin': 'एडमिन',
};
export const T = s => lang.v === 'hi' ? HI[s] || s : s;
