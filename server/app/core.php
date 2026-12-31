<?php
require_once __DIR__ . '/db.php';
class Fail extends Exception { public $data; function __construct($m, $code = 400, $data = []) { parent::__construct($m, $code); $this->data = $data; } }
function fail($m, $code = 400, $data = []) { throw new Fail($m, $code, $data); }

// 0-4 = aakarik (A), 5-7 = sankalit (B)
const COMPS = ['तोंडी', 'प्रात्यक्षिक / उपक्रम', 'प्रकल्प / कृती', 'चाचणी', 'स्वाध्याय', 'तोंडी (ब)', 'प्रात्यक्षिक (ब)', 'लेखी (ब)'];
const COMP_MAX = [10, 10, 25, 20, 10, 10, 10, 40];
const COMP_ON = [1, 1, 0, 1, 1, 1, 0, 1];
const GRADES = [[91, 'अ-१'], [81, 'अ-२'], [71, 'ब-१'], [61, 'ब-२'], [51, 'क-१'], [41, 'क-२'], [33, 'ड'], [21, 'ई-१'], [0, 'ई-२']];
function grade($p) { $p = round($p); foreach (GRADES as [$lo, $g]) if ($p >= $lo) return $g; return 'ई-२'; }
function comps_default() { return array_map(fn($m, $o) => ['on' => $o, 'max' => $m], COMP_MAX, COMP_ON); }
function comps_clean($in) {
    $out = [];
    foreach (COMP_MAX as $i => $m) {
        $c = $in[$i] ?? []; $x = (float) ($c['max'] ?? $m);
        if ($x <= 0 || $x > 200) fail(COMPS[$i] . ': max marks 1 se 200 ke beech hone chahiye');
        $out[] = ['on' => empty($c['on']) ? 0 : 1, 'max' => $x + 0];
    }
    if (!array_filter($out, fn($c) => $c['on'])) fail('Kam se kam ek column chalu rakhna zaroori hai');
    return $out;
}
function num($v) { return $v === null ? null : (float) $v + 0; }
function s($in, $k, $max = 150) { return mb_substr(trim((string) ($in[$k] ?? '')), 0, $max); }
function yr() { return setting('year'); }
function digits_en($s) { return strtr((string) $s, array_combine(['०', '१', '२', '३', '४', '५', '६', '७', '८', '९'], range(0, 9))); }

function class_subject($class, $sub) {
    $r = row('SELECT * FROM class_subjects WHERE class_id=? AND subject_id=?', [$class, $sub]);
    if ($r) $r['comps'] = json_decode($r['comps'], true);
    return $r;
}
function section_students($sec) { return rows('SELECT id, roll, reg_no, name, category FROM students WHERE section_id=? AND deleted=0 ORDER BY roll, id', [$sec]); }
function section_of($sec) { return row('SELECT s.*, c.name cname FROM sections s JOIN classes c ON c.id=s.class_id WHERE s.id=? AND s.deleted=0 AND c.deleted=0', [$sec]) ?: fail('Ye class / tukdi nahi mili', 404); }
function can_section($u, $sec) {
    return $u['role'] === 'admin' || val('SELECT COUNT(*) FROM assignments WHERE teacher_id=? AND section_id=?', [$u['id'], $sec]) || val('SELECT COUNT(*) FROM sections WHERE id=? AND teacher_id=?', [$sec, $u['id']]);
}
/** The class teacher (वर्गशिक्षक) of this section. */
function is_class_teacher($u, $sec) { return (bool) val('SELECT COUNT(*) FROM sections WHERE id=? AND teacher_id=? AND deleted=0', [$sec, $u['id']]); }
/** School's own order of subjects. Runs once, then stays as saved. */
const SUBJECT_ORDER = ['मराठी', 'हिंदी', 'इंग्रजी', 'गणित', 'परिसर अभ्यास 1+2', 'विज्ञान', 'इतिहास+भूगोल', 'कला', 'कार्यानुभव', 'शारीरिक शिक्षण'];
function fix_subject_order() {
    if (setting('subject_order') === '1') return;
    tx(function () {
        $at = array_flip(SUBJECT_ORDER); $n = count(SUBJECT_ORDER);
        foreach (rows('SELECT id, name, sort FROM subjects') as $r) q('UPDATE subjects SET sort=? WHERE id=?', [isset($at[$r['name']]) ? $at[$r['name']] + 1 : $n + 1 + (int) $r['sort'], $r['id']]);
        set_setting('subject_order', '1');
    });
}
/** $read: the class teacher may look at every subject of the class, but only the subject's own teacher writes. */
function need_sheet($u, $sec, $sub, $read = false) {
    $s = section_of($sec);
    if ($u['role'] !== 'admin' && !($read && is_class_teacher($u, $sec)) && !val('SELECT COUNT(*) FROM assignments WHERE teacher_id=? AND section_id=? AND subject_id=?', [$u['id'], $sec, $sub])) fail('Ye class / vishay aapko assign nahi hai', 403);
    $cs = class_subject($s['class_id'], $sub);
    if (!$cs || !$cs['active']) fail('Ye vishay is class ke liye band hai', 403);
    return [$s, $cs];
}
function sheet_marks($term, $sec, $sub) {
    $out = [];
    foreach (rows('SELECT m.student_id, m.comp, m.val FROM marks m JOIN students s ON s.id=m.student_id WHERE m.yr=? AND m.term=? AND m.subject_id=? AND s.section_id=? AND s.deleted=0', [yr(), $term, $sub, $sec]) as $r)
        $out[$r['student_id']][$r['comp']] = num($r['val']);
    return $out;
}
function term_ok($t) { $t = (int) $t; if ($t !== 1 && $t !== 2) fail('Satra 1 ya 2 hona chahiye'); return $t; }

/** The one place that writes marks. Every change goes to mark_log in the same transaction.
 *  Cell: [s=>student, c=>comp, v=>number|null, base=>value the editor last saw (optional), clear=>1 to remove, force=>1] */
function save_cells($u, $term, $sec, $sub, $cells, $via) {
    $term = term_ok($term);
    [$s, $cs] = need_sheet($u, $sec, $sub);
    if ($u['role'] !== 'admin' && setting("lock_$term")) fail('Is satra ke marks admin ne band kiye hain', 423);
    if (count($cells) > 5000) fail('Ek baar mein itne marks nahi bhej sakte');
    $ok = array_flip(array_column(section_students($sec), 'id'));
    return tx(function () use ($u, $term, $s, $sec, $sub, $cs, $cells, $via, $ok) {
        $y = yr(); $saved = $bad = $clash = []; $changed = 0; $lock = is_mysql() ? ' FOR UPDATE' : '';
        foreach ($cells as $c) {
            $st = (int) ($c['s'] ?? 0); $i = (int) ($c['c'] ?? -1); $v = $c['v'] ?? null;
            $no = function ($m) use (&$bad, $st, $i, $v) { $bad[] = ['s' => $st, 'c' => $i, 'v' => $v, 'why' => $m]; };
            if (!isset($ok[$st])) { $no('Student is class mein nahi hai'); continue; }
            if (!isset($cs['comps'][$i]) || !$cs['comps'][$i]['on']) { $no('Ye column band hai'); continue; }
            $clear = !empty($c['clear']);
            if ($v === '' || $v === null) { if (!$clear) continue; $v = null; }   // a blank never wipes a mark by itself
            else {
                if (is_string($v)) $v = trim(digits_en($v));
                if (!is_numeric($v)) { $no('Number nahi hai'); continue; }
                $v = (float) $v + 0;
                if ($v < 0 || $v > $cs['comps'][$i]['max']) { $no('0 se ' . $cs['comps'][$i]['max'] . ' ke beech hona chahiye'); continue; }
                if (abs($v * 2 - round($v * 2)) > 0.001) { $no('Sirf poora ya aadha mark chalega'); continue; }
            }
            $key = [$y, $term, $st, $sub, $i]; $w = 'yr=? AND term=? AND student_id=? AND subject_id=? AND comp=?';
            $was = num(val("SELECT val FROM marks WHERE $w$lock", $key));
            if ($was === $v || ($was !== null && $v !== null && (float) $was === (float) $v)) { $saved[] = ['s' => $st, 'c' => $i, 'v' => $v]; continue; }
            if (array_key_exists('base', $c) && empty($c['force'])) {
                $b = ($c['base'] === '' || $c['base'] === null) ? null : (float) $c['base'];
                if (($b === null) !== ($was === null) || ($b !== null && $b !== (float) $was)) { $clash[] = ['s' => $st, 'c' => $i, 'v' => $v, 'server' => $was]; continue; }
            }
            if ($v === null) q("DELETE FROM marks WHERE $w", $key);
            elseif ($was === null) ins('marks', ['yr' => $y, 'term' => $term, 'student_id' => $st, 'subject_id' => $sub, 'comp' => $i, 'val' => $v, 'user_id' => $u['id'], 'saved' => now()]);
            else q("UPDATE marks SET val=?, user_id=?, saved=? WHERE $w", [$v, $u['id'], now(), ...$key]);
            ins('mark_log', ['yr' => $y, 'term' => $term, 'student_id' => $st, 'class_id' => $s['class_id'], 'section_id' => $sec, 'subject_id' => $sub, 'comp' => $i, 'was' => $was, 'now_val' => $v, 'user_id' => $u['id'], 'who' => $u['name'], 'via' => $via, 'logged' => now()]);
            $saved[] = ['s' => $st, 'c' => $i, 'v' => $v]; $changed++;
        }
        return ['saved' => $saved, 'bad' => $bad, 'clash' => $clash, 'changed' => $changed];
    });
}
function snapshot($u, $term, $sec, $sub) {
    [$s, $cs] = need_sheet($u, $sec, $sub); $m = sheet_marks($term, $sec, $sub); $n = 0;
    foreach (section_students($sec) as $st) $n += full_row($m[$st['id']] ?? [], $cs['comps']) ? 1 : 0;
    return ins('snapshots', ['yr' => yr(), 'term' => $term, 'class_id' => $s['class_id'], 'section_id' => $sec, 'subject_id' => $sub, 'who' => $u['name'], 'saved' => now(), 'filled' => $n, 'data' => json_encode($m, JSON_FORCE_OBJECT)]);
}
function full_row($m, $comps) { foreach ($comps as $i => $c) if ($c['on'] && !isset($m[$i])) return false; return true; }

/** For each section x active subject: how many students are completely filled. */
function progress($term, $u, $class = false) {
    $st = array_column(rows('SELECT section_id, COUNT(*) n FROM students WHERE deleted=0 GROUP BY section_id'), 'n', 'section_id');
    $cnt = [];
    foreach (rows('SELECT s.section_id, m.subject_id, m.student_id, m.comp FROM marks m JOIN students s ON s.id=m.student_id WHERE m.yr=? AND m.term=? AND s.deleted=0', [yr(), $term]) as $r) $cnt[$r['section_id'] . '|' . $r['subject_id']][$r['student_id']][$r['comp']] = 1;
    $sub = []; foreach (rows('SELECT section_id, subject_id, MAX(saved) t FROM snapshots WHERE yr=? AND term=? GROUP BY section_id, subject_id', [yr(), $term]) as $r) $sub[$r['section_id'] . '|' . $r['subject_id']] = $r['t'];
    $who = []; $mine = [];
    foreach (rows('SELECT a.section_id, a.subject_id, a.teacher_id, u.name FROM assignments a JOIN users u ON u.id=a.teacher_id AND u.deleted=0') as $r) { $k = $r['section_id'] . '|' . $r['subject_id']; $who[$k][] = $r['name']; if ($r['teacher_id'] == $u['id']) $mine[$k] = 1; }
    $out = [];
    foreach (rows('SELECT s.id sec, s.name sname, s.teacher_id tid, c.id cls, c.name cname, j.id sub, j.name jname, cs.comps FROM sections s JOIN classes c ON c.id=s.class_id AND c.deleted=0 JOIN class_subjects cs ON cs.class_id=c.id AND cs.active=1 JOIN subjects j ON j.id=cs.subject_id AND j.deleted=0 WHERE s.deleted=0 ORDER BY c.sort, c.id, s.name, j.sort, j.id') as $r) {
        $k = $r['sec'] . '|' . $r['sub'];
        if ($class ? $r['tid'] != $u['id'] : $u['role'] !== 'admin' && !isset($mine[$k])) continue;
        $comps = json_decode($r['comps'], true); $done = 0;
        foreach ($cnt[$k] ?? [] as $m) $done += full_row($m, $comps) ? 1 : 0;
        unset($r['comps'], $r['tid']);
        $out[] = $r + ['mine' => isset($mine[$k]), 'total' => (int) ($st[$r['sec']] ?? 0), 'done' => $done, 'started' => count($cnt[$k] ?? []), 'submitted' => $sub[$k] ?? null, 'teachers' => $who[$k] ?? []];
    }
    return $out;
}

// ---- people and classes: shared by the panel, the Excel import and the chat connector ----
function find_class($name, $make = false) {
    $n = trim((string) $name); if ($n === '') return null;
    $num = fn($x) => preg_match('/\d+/', digits_en($x), $m) ? (int) $m[0] : null;
    $all = rows('SELECT * FROM classes WHERE deleted=0');
    foreach ($all as $c) if (mb_strtolower($c['name']) === mb_strtolower($n)) return $c;
    if ($num($n) !== null) foreach ($all as $c) if ($num($c['name']) === $num($n)) return $c;
    if (!$make) return null;
    $label = $num($n) !== null ? 'Class ' . $num($n) : $n;
    return row('SELECT * FROM classes WHERE id=?', [make_class($label)]);
}
function make_class($name) {
    $id = ins('classes', ['name' => $name, 'sort' => preg_match('/\d+/', digits_en($name), $m) ? (int) $m[0] : 99]);
    foreach (rows('SELECT id FROM subjects WHERE deleted=0') as $s) ins('class_subjects', ['class_id' => $id, 'subject_id' => $s['id'], 'active' => 1, 'comps' => json_encode(comps_default())]);
    return $id;
}
function find_section($class_id, $name, $make = false) {
    $map = ['a' => 'अ', 'b' => 'ब', 'c' => 'क', 'd' => 'ड']; $n = trim((string) $name); $alt = $map[mb_strtolower($n)] ?? $n;
    foreach (rows('SELECT * FROM sections WHERE class_id=? AND deleted=0', [$class_id]) as $s) if (in_array(mb_strtolower($s['name']), [mb_strtolower($n), $alt], true)) return $s;
    if (!$make || $n === '') return null;
    return row('SELECT * FROM sections WHERE id=?', [ins('sections', ['class_id' => $class_id, 'name' => $alt])]);
}
function find_subject($name) {
    $map = ['marathi' => 'मराठी', 'maths' => 'गणित', 'math' => 'गणित', 'mathematics' => 'गणित', 'ganit' => 'गणित', 'english' => 'इंग्रजी', 'hindi' => 'हिंदी', 'science' => 'विज्ञान', 'art' => 'कला', 'kala' => 'कला'];
    $n = mb_strtolower(trim((string) $name));
    foreach (rows('SELECT * FROM subjects WHERE deleted=0') as $s) if (in_array(mb_strtolower($s['name']), [$n, $map[$n] ?? $n], true)) return $s;
    return null;
}
function save_student($in, $id = 0) {
    $old = $id ? (row('SELECT * FROM students WHERE id=? AND deleted=0', [$id]) ?: fail('Student nahi mila', 404)) : null;
    $g = fn($k, $m = 150) => array_key_exists($k, $in) ? s($in, $k, $m) : ($old[$k] ?? '');
    $sec = section_of((int) ($in['section_id'] ?? $old['section_id'] ?? 0));
    $r = ['class_id' => $sec['class_id'], 'section_id' => $sec['id'], 'roll' => (int) digits_en($g('roll')), 'reg_no' => $g('reg_no', 40), 'name' => $g('name'), 'category' => mb_strtoupper($g('category', 40)), 'gender' => $g('gender', 10), 'dob' => $g('dob', 10), 'mobile' => $g('mobile', 20)];
    if ($r['name'] === '') fail('Student ka naam zaroori hai');
    if ($r['roll'] < 1) $r['roll'] = 1 + (int) val('SELECT MAX(roll) FROM students WHERE section_id=? AND deleted=0', [$sec['id']]);
    $x = row('SELECT name FROM students WHERE section_id=? AND roll=? AND deleted=0 AND id<>?', [$sec['id'], $r['roll'], $id]);
    if ($x) fail("Hajeri kramank {$r['roll']} pehle se {$x['name']} ka hai");
    if ($r['reg_no'] !== '' && ($x = row('SELECT name FROM students WHERE reg_no=? AND deleted=0 AND id<>?', [$r['reg_no'], $id]))) fail("Register no. {$r['reg_no']} pehle se {$x['name']} ka hai");
    if ($id) { upd('students', $r, $id); return $id; }
    return ins('students', $r);
}
function new_password() { $a = 'abcdefghjkmnpqrstuvwxyz23456789'; $p = ''; for ($i = 0; $i < 9; $i++) $p .= $a[random_int(0, strlen($a) - 1)]; return $p; }
/** Returns [id, generated password or null]. */
function save_teacher($in, $id = 0) {
    $old = $id ? (row("SELECT * FROM users WHERE id=? AND role='teacher' AND deleted=0", [$id]) ?: fail('Teacher nahi mila', 404)) : null;
    $r = ['name' => array_key_exists('name', $in) ? s($in, 'name') : $old['name'] ?? '', 'email' => mb_strtolower(array_key_exists('email', $in) ? s($in, 'email') : $old['email'] ?? ''), 'phone' => array_key_exists('phone', $in) ? s($in, 'phone', 20) : $old['phone'] ?? ''];
    if (array_key_exists('active', $in)) $r['active'] = empty($in['active']) ? 0 : 1;
    if ($r['name'] === '') fail('Teacher ka naam zaroori hai');
    if (!filter_var($r['email'], FILTER_VALIDATE_EMAIL)) fail('Email sahi nahi hai: ' . $r['email']);
    if (val('SELECT COUNT(*) FROM users WHERE email=? AND id<>?', [$r['email'], $id])) fail('Ye email pehle se hai: ' . $r['email']);
    $p = (string) ($in['password'] ?? ''); $made = null;
    if ($p === '' && !$id) $p = $made = new_password();
    if ($p !== '') { if (strlen($p) < 6) fail('Password kam se kam 6 akshar ka ho'); $r['pass'] = password_hash($p, PASSWORD_DEFAULT); }
    if ($id) { upd('users', $r, $id); if ($p !== '' || ($r['active'] ?? 1) == 0) q('DELETE FROM sessions WHERE user_id=?', [$id]); return [$id, null]; }
    return [ins('users', $r + ['role' => 'teacher', 'created' => now()]), $made];
}
function assign($teacher, $sec, $sub) {
    $s = section_of($sec); $cs = class_subject($s['class_id'], $sub);
    if (!$cs) fail('Ye vishay is class mein nahi hai');
    if (val('SELECT COUNT(*) FROM assignments WHERE teacher_id=? AND section_id=? AND subject_id=?', [$teacher, $sec, $sub])) return false;
    ins('assignments', ['teacher_id' => $teacher, 'class_id' => $s['class_id'], 'section_id' => $sec, 'subject_id' => $sub]); return true;
}
function backup_data() {
    $o = ['app' => 'school-result', 'made' => now(), 'tables' => []];
    foreach (TABLES as $t) if (!in_array($t, ['sessions', 'login_tries'])) $o['tables'][$t] = rows("SELECT * FROM $t");
    return $o;
}
function backup_file() {
    @mkdir(STORE . '/backups', 0750, true); $f = STORE . '/backups/backup-' . date('Y-m-d-His') . '-' . bin2hex(random_bytes(2)) . '.json.gz';
    if (file_put_contents($f, gzencode(json_encode(backup_data(), JSON_UNESCAPED_UNICODE), 6)) === false) fail('Backup likha nahi gaya', 500);
    $all = glob(STORE . '/backups/backup-*.json.gz'); sort($all); foreach (array_slice($all, 0, -30) as $x) @unlink($x);
    set_setting('last_backup', now());
    return $f;
}
