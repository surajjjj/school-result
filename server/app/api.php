<?php
require_once __DIR__ . '/import.php';
const OPEN_API = ['state', 'setup', 'login'];
const ADMIN_API = ['dash_admin', 'students', 'save_student', 'del_student', 'move_students', 'import_students', 'teachers', 'save_teacher', 'del_teacher', 'import_teachers', 'save_class', 'del_class', 'save_section', 'del_section', 'save_subject', 'del_subject', 'save_class_subject', 'import_marks',
    'history', 'restore_log', 'snapshots', 'snapshot_view', 'restore_snapshot', 'settings', 'save_settings', 'save_logo', 'new_token', 'drop_token', 'backup_now'];

function client_ip() { return $_SERVER['REMOTE_ADDR'] ?? '-'; }
function is_https() { return (($_SERVER['HTTPS'] ?? 'off') !== 'off' && ($_SERVER['HTTPS'] ?? '') !== '') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'; }
function base_url() { return (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'); }
function me() {
    static $u = false;
    if ($u !== false) return $u;
    $t = $_COOKIE['school_sid'] ?? '';
    return $u = $t === '' ? null : row('SELECT u.id, u.role, u.name, u.email, u.phone FROM sessions s JOIN users u ON u.id=s.user_id WHERE s.token=? AND s.expires>? AND u.active=1 AND u.deleted=0', [hash('sha256', $t), now()]);
}
function start_session($id) {
    $t = bin2hex(random_bytes(32)); q('DELETE FROM sessions WHERE expires<?', [now()]);
    ins('sessions', ['token' => hash('sha256', $t), 'user_id' => $id, 'expires' => date('Y-m-d H:i:s', time() + 90 * 86400)]);
    setcookie('school_sid', $t, ['expires' => time() + 90 * 86400, 'path' => '/', 'httponly' => true, 'secure' => is_https(), 'samesite' => 'Lax']);
}
function is_ready() { try { return (bool) val("SELECT COUNT(*) FROM users WHERE role='admin'"); } catch (Throwable $e) { return false; } }
function pub_school() { $o = []; foreach (['school', 'place', 'udise', 'medium', 'board', 'year', 'notice', 'logo'] as $k) $o[$k] = setting($k); $o['lock'] = [1 => (bool) setting('lock_1'), 2 => (bool) setting('lock_2')]; return $o; }

function c_state() { return ['ready' => is_ready(), 'school' => is_ready() ? pub_school() : null]; }
function c_setup($in) {
    if (is_ready()) fail('Setup ho chuka hai', 403);
    if (cfg('setup_code') && !hash_equals((string) cfg('setup_code'), s($in, 'code'))) fail('Setup code galat hai', 403);
    if (s($in, 'school') === '') fail('School ka naam bharo');
    if (!filter_var(s($in, 'email'), FILTER_VALIDATE_EMAIL)) fail('Email sahi nahi hai');
    if (strlen($in['password'] ?? '') < 8) fail('Admin password kam se kam 8 akshar ka rakho');
    install_schema();
    install_data(s($in, 'school'), s($in, 'year', 9) ?: this_year(), s($in, 'name') ?: 'Admin', s($in, 'email'), $in['password']);
    start_session(val("SELECT id FROM users WHERE role='admin'"));
    return ['ok' => 1];
}
function this_year() { $y = (int) date('Y') - (date('n') < 6 ? 1 : 0); return $y . '-' . ($y + 1); }
function install_schema() { try { val('SELECT COUNT(*) FROM settings'); return; } catch (PDOException $e) {} foreach (schema(is_mysql()) as $s) db()->exec($s); }
function install_data($school, $year, $name, $email, $pass) {
    tx(function () use ($school, $year, $name, $email, $pass) {
        foreach (['school' => $school, 'place' => '', 'udise' => '', 'medium' => 'मराठी', 'board' => 'Semi/Marathi', 'year' => $year, 'notice' => '', 'logo' => ''] as $k => $v) set_setting($k, $v);
        ins('users', ['role' => 'admin', 'name' => $name, 'email' => mb_strtolower($email), 'pass' => password_hash($pass, PASSWORD_DEFAULT), 'created' => now()]);
        foreach (['गणित', 'मराठी', 'इंग्रजी', 'हिंदी', 'विज्ञान', 'कला'] as $i => $n) if (!val('SELECT COUNT(*) FROM subjects')  || $i) ins('subjects', ['name' => $n, 'sort' => $i + 1]);
        foreach ([5, 6, 7, 8] as $n) { $c = make_class("Class $n"); foreach (['अ', 'ब'] as $s) ins('sections', ['class_id' => $c, 'name' => $s]); }
    });
}
function c_login($in) {
    $e = mb_strtolower(s($in, 'email')); $since = date('Y-m-d H:i:s', time() - 900);
    q('DELETE FROM login_tries WHERE tried<?', [date('Y-m-d H:i:s', time() - 86400)]);
    if (val('SELECT COUNT(*) FROM login_tries WHERE who=? AND tried>?', ["e:$e", $since]) >= 8 || val('SELECT COUNT(*) FROM login_tries WHERE who=? AND tried>?', ['i:' . client_ip(), $since]) >= 60) fail('Bahut baar galat password dala. 15 minute baad try karo.', 429);
    $u = row('SELECT * FROM users WHERE email=? AND deleted=0', [$e]);
    if (!password_verify((string) ($in['password'] ?? ''), $u['pass'] ?? '$2y$10$usesomesillystringforsaltuJ1yGk0S0c0c0c0c0c0c0c0c0c0c0c0') || !$u) {
        ins('login_tries', ['who' => "e:$e", 'tried' => now()]); ins('login_tries', ['who' => 'i:' . client_ip(), 'tried' => now()]);
        fail('Email ya password galat hai', 401);
    }
    if (!$u['active']) fail('Aapka login band hai. School admin se baat karo.', 403);
    q('DELETE FROM login_tries WHERE who=?', ["e:$e"]); start_session($u['id']);
    return ['ok' => 1];
}
function c_logout() { q('DELETE FROM sessions WHERE token=?', [hash('sha256', $_COOKIE['school_sid'] ?? '')]); setcookie('school_sid', '', ['expires' => 1, 'path' => '/']); return ['ok' => 1]; }
function c_password($in, $u) {
    if (!password_verify((string) ($in['old'] ?? ''), val('SELECT pass FROM users WHERE id=?', [$u['id']]))) fail('Purana password galat hai');
    if (strlen($in['new'] ?? '') < 6) fail('Naya password kam se kam 6 akshar ka ho');
    upd('users', ['pass' => password_hash($in['new'], PASSWORD_DEFAULT)], $u['id']);
    q('DELETE FROM sessions WHERE user_id=? AND token<>?', [$u['id'], hash('sha256', $_COOKIE['school_sid'])]);
    return ['ok' => 1];
}
function c_boot($in, $u) {
    fix_subject_order();
    $cs = array_map(fn($r) => ['comps' => json_decode($r['comps'], true)] + $r, rows('SELECT class_id, subject_id, active, comps FROM class_subjects'));
    return ['user' => $u, 'school' => pub_school(), 'today' => date('Y-m-d'),
        'classes' => rows('SELECT id, name, sort FROM classes WHERE deleted=0 ORDER BY sort, id'),
        'sections' => rows('SELECT s.id, s.class_id, s.name, s.teacher_id, u.name teacher FROM sections s LEFT JOIN users u ON u.id=s.teacher_id WHERE s.deleted=0 ORDER BY s.name'),
        'subjects' => rows('SELECT id, name, sort FROM subjects WHERE deleted=0 ORDER BY sort, id'), 'class_subjects' => $cs,
        'mine' => rows('SELECT section_id, subject_id FROM assignments WHERE teacher_id=?', [$u['id']]),
        'teachers' => $u['role'] === 'admin' ? rows("SELECT id, name FROM users WHERE role='teacher' AND deleted=0 ORDER BY name") : [],
        'assigned' => $u['role'] === 'admin' ? rows('SELECT teacher_id, section_id, subject_id FROM assignments') : []];
}
function c_progress($in, $u) { return progress(term_ok($in['term'] ?? 1), $u); }
/** Class teacher: every subject of the own class, who teaches it and how much is filled. */
function c_class_progress($in, $u) { return progress(term_ok($in['term'] ?? 1), $u, true); }
function c_sheet($in, $u) {
    $t = term_ok($in['term'] ?? 0); [$s, $cs] = need_sheet($u, (int) $in['section'], (int) $in['subject'], true);
    $view = $u['role'] !== 'admin' && !val('SELECT COUNT(*) FROM assignments WHERE teacher_id=? AND section_id=? AND subject_id=?', [$u['id'], $s['id'], $cs['subject_id']]);
    $tn = array_column(rows('SELECT u.name FROM assignments a JOIN users u ON u.id=a.teacher_id AND u.deleted=0 WHERE a.section_id=? AND a.subject_id=?', [$s['id'], $cs['subject_id']]), 'name');
    return ['term' => $t, 'section' => ['id' => $s['id'], 'class_id' => $s['class_id'], 'name' => $s['name'], 'cname' => $s['cname']], 'subject' => (int) $cs['subject_id'], 'comps' => $cs['comps'], 'teacher' => implode(', ', $tn),
        'students' => section_students($s['id']), 'marks' => (object) array_map(fn($x) => (object) $x, sheet_marks($t, $s['id'], $cs['subject_id'])), 'locked' => $view || ($u['role'] !== 'admin' && (bool) setting("lock_$t")), 'view' => $view,
        'submitted' => val('SELECT MAX(saved) FROM snapshots WHERE yr=? AND term=? AND section_id=? AND subject_id=?', [yr(), $t, $s['id'], $cs['subject_id']])];
}
function c_save_marks($in, $u) { return save_cells($u, $in['term'] ?? 0, (int) $in['section'], (int) $in['subject'], (array) ($in['cells'] ?? []), 'app'); }
function c_submit($in, $u) { $t = term_ok($in['term'] ?? 0); if ($u['role'] !== 'admin' && setting("lock_$t")) fail('Is satra ke marks admin ne band kiye hain', 423); snapshot($u, $t, (int) $in['section'], (int) $in['subject']); return ['ok' => 1, 'at' => now()]; }
/** Everything the class-level reports need, for both terms. */
function c_report($in, $u) {
    $s = section_of((int) $in['section']); if ($u['role'] !== 'admin' && !is_class_teacher($u, $s['id'])) fail('Poori class ki report sirf class teacher dekh sakte hain', 403);
    $m = []; foreach (rows('SELECT m.term, m.student_id, m.subject_id, m.comp, m.val FROM marks m JOIN students s ON s.id=m.student_id WHERE m.yr=? AND s.section_id=? AND s.deleted=0', [yr(), $s['id']]) as $r) $m[$r['term']][$r['student_id']][$r['subject_id']][$r['comp']] = num($r['val']);
    $sub = array_map(fn($r) => ['comps' => json_decode($r['comps'], true)] + $r, rows('SELECT j.id, j.name, cs.comps FROM class_subjects cs JOIN subjects j ON j.id=cs.subject_id AND j.deleted=0 WHERE cs.class_id=? AND cs.active=1 ORDER BY j.sort, j.id', [$s['class_id']]));
    return ['section' => ['id' => $s['id'], 'name' => $s['name'], 'cname' => $s['cname'], 'teacher' => $s['teacher_id'] ? val('SELECT name FROM users WHERE id=?', [$s['teacher_id']]) : ''], 'students' => section_students($s['id']), 'subjects' => $sub, 'marks' => json_decode(json_encode($m, JSON_FORCE_OBJECT))];
}
// ---- attendance and gallery ----
function day_ok($d) { if (!preg_match('/^\d{4}-\d\d-\d\d$/', (string) $d) || !strtotime($d)) fail('Tarikh sahi nahi hai'); if ($d > date('Y-m-d')) fail('Aage ki tarikh ki hajeri nahi bhar sakte'); return $d; }
function c_att($in, $u) {
    $s = section_of((int) $in['section']); if (!can_section($u, $s['id'])) fail('Ye class aapko assign nahi hai', 403);
    $d = day_ok($in['day'] ?? ''); $mon = substr($d, 0, 7);
    $m = []; foreach (rows('SELECT a.student_id, a.status, COUNT(*) n FROM attendance a JOIN students s ON s.id=a.student_id WHERE s.section_id=? AND a.day LIKE ? GROUP BY a.student_id, a.status', [$s['id'], "$mon%"]) as $r) $m[$r['student_id']][$r['status']] = (int) $r['n'];
    return ['students' => section_students($s['id']), 'day' => (object) array_column(rows('SELECT a.student_id, a.status FROM attendance a JOIN students s ON s.id=a.student_id WHERE s.section_id=? AND a.day=?', [$s['id'], $d]), 'status', 'student_id'), 'month' => (object) $m];
}
function c_save_att($in, $u) {
    $s = section_of((int) $in['section']); if (!can_section($u, $s['id'])) fail('Ye class aapko assign nahi hai', 403);
    $d = day_ok($in['day'] ?? ''); $ok = array_flip(array_column(section_students($s['id']), 'id'));
    tx(function () use ($in, $d, $ok, $u) { foreach ((array) $in['status'] as $id => $v) { if (!isset($ok[$id]) || !in_array($v, ['P', 'A', 'L'], true)) continue;
        if (val('SELECT COUNT(*) FROM attendance WHERE day=? AND student_id=?', [$d, $id])) q('UPDATE attendance SET status=?, user_id=? WHERE day=? AND student_id=?', [$v, $u['id'], $d, $id]); else ins('attendance', ['day' => $d, 'student_id' => $id, 'status' => $v, 'user_id' => $u['id']]); } });
    return ['ok' => 1];
}
function c_gallery($in, $u) { return rows('SELECT g.id, g.caption, g.created, g.user_id, u.name who, c.name cname FROM gallery g JOIN users u ON u.id=g.user_id LEFT JOIN classes c ON c.id=g.class_id ORDER BY g.id DESC LIMIT 300'); }
function store_image($k, $dir, $max, $png = false) {
    $f = $_FILES[$k] ?? null; if (!$f || $f['error']) fail('Photo upload nahi hui. 8 MB se chhoti photo dalo.');
    $i = @getimagesize($f['tmp_name']); if (!$i || !in_array($i[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP])) fail('Sirf JPG, PNG ya WEBP photo chalegi');
    if ($i[0] * $i[1] > 40e6) fail('Photo bahut badi hai');
    $im = imagecreatefromstring(file_get_contents($f['tmp_name'])) ?: fail('Photo khul nahi rahi');
    if ($i[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) { $o = @exif_read_data($f['tmp_name'])['Orientation'] ?? 1; $a = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0; if ($a) $im = imagerotate($im, $a, 0); }
    if (max(imagesx($im), imagesy($im)) > $max) { $r = $max / max(imagesx($im), imagesy($im)); $w = (int) (imagesx($im) * $r); $h = (int) (imagesy($im) * $r); $n = imagecreatetruecolor($w, $h); imagealphablending($n, false); imagesavealpha($n, true); imagecopyresampled($n, $im, 0, 0, 0, 0, $w, $h, imagesx($im), imagesy($im)); $im = $n; }
    @mkdir(STORE . "/$dir", 0750, true); $name = bin2hex(random_bytes(12)) . ($png ? '.png' : '.jpg'); imagesavealpha($im, true);
    $png ? imagepng($im, STORE . "/$dir/$name") : imagejpeg($im, STORE . "/$dir/$name", 82);
    return $name;
}
function c_gallery_add($in, $u) { $c = (int) ($in['class'] ?? 0); return ['id' => ins('gallery', ['user_id' => $u['id'], 'class_id' => $c ?: null, 'caption' => s($in, 'caption', 200), 'file' => store_image('photo', 'gallery', 1600), 'created' => now()])]; }
function c_gallery_del($in, $u) { $g = row('SELECT * FROM gallery WHERE id=?', [(int) $in['id']]) ?: fail('Photo nahi mili', 404); if ($u['role'] !== 'admin' && $g['user_id'] != $u['id']) fail('Sirf apni photo hata sakte ho', 403); q('DELETE FROM gallery WHERE id=?', [$g['id']]); @unlink(STORE . '/gallery/' . $g['file']); return ['ok' => 1]; }

// ---- admin ----
function c_dash_admin() { return ['classes' => (int) val('SELECT COUNT(*) FROM classes WHERE deleted=0'), 'teachers' => (int) val("SELECT COUNT(*) FROM users WHERE role='teacher' AND deleted=0"), 'students' => (int) val('SELECT COUNT(*) FROM students WHERE deleted=0'), 'backup' => setting('last_backup')]; }
function c_students($in) {
    $w = 's.deleted=0'; $a = []; if (!empty($in['section'])) { $w .= ' AND s.section_id=?'; $a[] = (int) $in['section']; } elseif (!empty($in['class'])) { $w .= ' AND s.class_id=?'; $a[] = (int) $in['class']; }
    if (($t = s($in, 'q')) !== '') { $w .= ' AND (s.name LIKE ? OR s.reg_no LIKE ?)'; array_push($a, "%$t%", "%$t%"); }
    return rows("SELECT s.*, c.name cname, x.name sname FROM students s JOIN classes c ON c.id=s.class_id JOIN sections x ON x.id=s.section_id WHERE $w ORDER BY c.sort, c.id, x.name, s.roll LIMIT 3000", $a);
}
function c_save_student($in) { return ['id' => tx(fn() => save_student($in, (int) ($in['id'] ?? 0)))]; }
function c_del_student($in) { $ids = array_map('intval', (array) $in['ids']); tx(function () use ($ids) { foreach ($ids as $i) q('UPDATE students SET deleted=1 WHERE id=?', [$i]); }); return ['n' => count($ids)]; }
function c_move_students($in) { $n = 0; $s = section_of((int) $in['section']); tx(function () use ($in, $s, &$n) { foreach ((array) $in['ids'] as $i) { save_student(['section_id' => $s['id'], 'roll' => 0], (int) $i); $n++; } }); return ['n' => $n]; }
function up_rows() { $f = $_FILES['file'] ?? null; if (!$f || $f['error']) fail('File upload nahi hui'); return xlsx_read($f['tmp_name'], $f['name']); }
function c_import_students($in) {
    $c = $s = null; if (!empty($in['section'])) { $x = section_of((int) $in['section']); $c = $x['cname']; $s = $x['name']; }
    return import_students(records(up_rows(), ['name', 'roll', 'reg_no', 'class', 'section', 'category', 'gender', 'dob', 'mobile'], $c ? ['name'] : ['name', 'class', 'section']), !empty($in['commit']), $c, $s);
}
function c_teachers() {
    $a = []; foreach (rows('SELECT a.teacher_id, a.section_id, a.subject_id FROM assignments a JOIN sections s ON s.id=a.section_id AND s.deleted=0') as $r) $a[$r['teacher_id']][] = [$r['section_id'], $r['subject_id']];
    return array_map(fn($t) => $t + ['assign' => $a[$t['id']] ?? []], rows("SELECT id, name, email, phone, active FROM users WHERE role='teacher' AND deleted=0 ORDER BY name"));
}
function c_save_teacher($in) {
    return tx(function () use ($in) {
        [$id, $pw] = save_teacher($in, (int) ($in['id'] ?? 0));
        if (isset($in['assign'])) { q('DELETE FROM assignments WHERE teacher_id=?', [$id]); foreach ($in['assign'] as [$sec, $sub]) assign($id, (int) $sec, (int) $sub); }
        return ['id' => $id, 'password' => $pw];
    });
}
function del_teacher($id) { tx(function () use ($id) { $u = row("SELECT * FROM users WHERE id=? AND role='teacher' AND deleted=0", [$id]) ?: fail('Teacher nahi mila', 404); upd('users', ['deleted' => 1, 'active' => 0, 'email' => "deleted-$id-" . $u['email']], $id); q('DELETE FROM assignments WHERE teacher_id=?', [$id]); q('DELETE FROM sessions WHERE user_id=?', [$id]); q('UPDATE sections SET teacher_id=NULL WHERE teacher_id=?', [$id]); }); }
function c_del_teacher($in) { del_teacher((int) $in['id']); return ['ok' => 1]; }
function c_import_teachers($in) { return import_teachers(records(up_rows(), ['name', 'email', 'phone', 'password', 'class', 'section', 'subject'], ['name', 'email']), !empty($in['commit'])); }
function c_save_class($in) {
    $n = s($in, 'name', 60); if ($n === '') fail('Class ka naam bharo'); $id = (int) ($in['id'] ?? 0);
    if (val('SELECT COUNT(*) FROM classes WHERE name=? AND deleted=0 AND id<>?', [$n, $id])) fail('Ye class pehle se hai');
    if ($id) { upd('classes', ['name' => $n], $id); return ['id' => $id]; }
    return tx(function () use ($n) { $id = make_class($n); ins('sections', ['class_id' => $id, 'name' => 'अ']); return ['id' => $id]; });
}
function c_del_class($in) { $id = (int) $in['id']; if ($n = val('SELECT COUNT(*) FROM students WHERE class_id=? AND deleted=0', [$id])) fail("Is class mein $n students hain. Pehle unko dusri class mein bhejo."); tx(function () use ($id) { upd('classes', ['deleted' => 1], $id); q('UPDATE sections SET deleted=1 WHERE class_id=?', [$id]); q('DELETE FROM assignments WHERE class_id=?', [$id]); }); return ['ok' => 1]; }
function c_save_section($in) {
    $n = s($in, 'name', 40); $id = (int) ($in['id'] ?? 0); if ($n === '') fail('Tukdi ka naam bharo');
    $c = $id ? section_of($id)['class_id'] : (int) $in['class_id'];
    if (val('SELECT COUNT(*) FROM sections WHERE class_id=? AND name=? AND deleted=0 AND id<>?', [$c, $n, $id])) fail('Ye tukdi pehle se hai');
    $r = ['name' => $n, 'teacher_id' => (int) ($in['teacher_id'] ?? 0) ?: null];
    if ($id) { upd('sections', $r, $id); return ['id' => $id]; } return ['id' => ins('sections', $r + ['class_id' => $c])];
}
function c_del_section($in) { $id = (int) $in['id']; if ($n = val('SELECT COUNT(*) FROM students WHERE section_id=? AND deleted=0', [$id])) fail("Is tukdi mein $n students hain. Pehle unko dusri tukdi mein bhejo."); upd('sections', ['deleted' => 1], $id); q('DELETE FROM assignments WHERE section_id=?', [$id]); return ['ok' => 1]; }
function c_save_subject($in) {
    $n = s($in, 'name', 80); $id = (int) ($in['id'] ?? 0); if ($n === '') fail('Vishay ka naam bharo');
    if (val('SELECT COUNT(*) FROM subjects WHERE name=? AND deleted=0 AND id<>?', [$n, $id])) fail('Ye vishay pehle se hai');
    if ($id) { upd('subjects', ['name' => $n], $id); return ['id' => $id]; }
    return tx(function () use ($n) { $id = ins('subjects', ['name' => $n, 'sort' => 1 + (int) val('SELECT MAX(sort) FROM subjects')]); foreach (rows('SELECT id FROM classes WHERE deleted=0') as $c) ins('class_subjects', ['class_id' => $c['id'], 'subject_id' => $id, 'active' => 1, 'comps' => json_encode(comps_default())]); return ['id' => $id]; });
}
function c_del_subject($in) { $id = (int) $in['id']; if (val('SELECT COUNT(*) FROM marks WHERE subject_id=?', [$id])) fail('Is vishay mein marks bhare hain, isliye hata nahi sakte. Class mein ise "band" kar do.'); upd('subjects', ['deleted' => 1], $id); q('DELETE FROM assignments WHERE subject_id=?', [$id]); return ['ok' => 1]; }
function set_class_subject($class, $sub, $active, $comps) {
    $cs = class_subject($class, $sub) ?: fail('Ye vishay is class mein nahi hai', 404); $c = comps_clean($comps ?? $cs['comps']);
    foreach ($c as $i => $x) if ($x['on'] && $x['max'] < $cs['comps'][$i]['max'] && ($hi = val('SELECT MAX(m.val) FROM marks m JOIN students s ON s.id=m.student_id WHERE m.yr=? AND s.class_id=? AND m.subject_id=? AND m.comp=?', [yr(), $class, $sub, $i])) > $x['max']) fail(COMPS[$i] . ': kisi student ke ' . num($hi) . ' marks bhare hain, max usse kam nahi ho sakta');
    upd('class_subjects', ['active' => $active ? 1 : 0, 'comps' => json_encode($c)], $cs['id']);
}
function c_save_class_subject($in) {
    tx(function () use ($in) {
        $to = [[(int) $in['class'], (int) $in['subject']]];
        if (($in['copy'] ?? '') === 'class') $to = array_map(fn($r) => [$r['class_id'], $r['subject_id']], rows('SELECT class_id, subject_id FROM class_subjects WHERE class_id=?', [(int) $in['class']]));
        if (($in['copy'] ?? '') === 'all') $to = array_map(fn($r) => [$r['class_id'], $r['subject_id']], rows('SELECT cs.class_id, cs.subject_id FROM class_subjects cs JOIN classes c ON c.id=cs.class_id AND c.deleted=0'));
        foreach ($to as [$c, $s]) set_class_subject($c, $s, $c == $in['class'] && $s == $in['subject'] ? $in['active'] : class_subject($c, $s)['active'], $in['comps'] ?? null);
    });
    return ['ok' => 1];
}
function c_import_marks($in, $u) { return import_marks($u, up_rows(), term_ok($in['term'] ?? 0), (int) $in['section'], (int) $in['subject'], !empty($in['commit'])); }

function c_history($in) {
    $w = 'l.yr=?'; $a = [yr()];
    foreach (['term' => 'term', 'section' => 'section_id', 'subject' => 'subject_id', 'student' => 'student_id'] as $k => $c) if (!empty($in[$k])) { $w .= " AND l.$c=?"; $a[] = (int) $in[$k]; }
    if (!empty($in['removed'])) $w .= ' AND l.now_val IS NULL';
    return rows("SELECT l.*, s.name student, s.roll, c.name cname, x.name sname, j.name jname FROM mark_log l JOIN students s ON s.id=l.student_id JOIN classes c ON c.id=l.class_id JOIN sections x ON x.id=l.section_id JOIN subjects j ON j.id=l.subject_id WHERE $w ORDER BY l.id DESC LIMIT 300", $a);
}
/** Put back the value a mark had BEFORE this change. */
function c_restore_log($in, $u) {
    $l = row('SELECT * FROM mark_log WHERE id=?', [(int) $in['id']]) ?: fail('Record nahi mila', 404);
    if ($l['yr'] !== yr()) fail('Ye purane saal ka record hai');
    $v = num($l['was']);
    $r = save_cells($u, $l['term'], $l['section_id'], $l['subject_id'], [['s' => $l['student_id'], 'c' => $l['comp'], 'v' => $v, 'clear' => $v === null ? 1 : 0, 'force' => 1]], 'restore');
    if ($r['bad']) fail($r['bad'][0]['why']); return $r;
}
function c_snapshots($in) { return rows('SELECT id, who, saved, filled FROM snapshots WHERE yr=? AND term=? AND section_id=? AND subject_id=? ORDER BY id DESC LIMIT 50', [yr(), (int) $in['term'], (int) $in['section'], (int) $in['subject']]); }
function snap_diff($id) {
    $s = row('SELECT * FROM snapshots WHERE id=?', [$id]) ?: fail('Copy nahi mili', 404); $now = sheet_marks($s['term'], $s['section_id'], $s['subject_id']); $cells = [];
    foreach (json_decode($s['data'], true) as $st => $m) foreach ($m as $c => $v) if ((float) $v !== (float) ($now[$st][$c] ?? -1)) $cells[] = ['s' => (int) $st, 'c' => (int) $c, 'v' => $v, 'now' => $now[$st][$c] ?? null, 'force' => 1];
    return [$s, $cells];
}
function c_snapshot_view($in) { [$s, $d] = snap_diff((int) $in['id']); $n = array_column(section_students($s['section_id']), 'name', 'id'); return array_values(array_map(fn($x) => $x + ['student' => $n[$x['s']]], array_filter($d, fn($x) => isset($n[$x['s']])))); }
/** Brings back what the copy had. Marks added after the copy stay. */
function c_restore_snapshot($in, $u) { [$s, $d] = snap_diff((int) $in['id']); if ($s['yr'] !== yr()) fail('Ye purane saal ki copy hai'); snapshot($u, $s['term'], $s['section_id'], $s['subject_id']); return save_cells($u, $s['term'], $s['section_id'], $s['subject_id'], $d, 'restore'); }

function c_settings() { return pub_school() + ['last_backup' => setting('last_backup'), 'token' => setting('mcp_hint'), 'token_made' => setting('mcp_made'), 'base' => base_url(), 'mysql' => is_mysql()]; }
function c_save_settings($in) {
    if (isset($in['year']) && !preg_match('/^(\d{4})-(\d{4})$/', $in['year'], $m)) fail('Saal aise likho: 2026-2027'); if (isset($m) && $m && $m[2] != $m[1] + 1) fail('Saal aise likho: 2026-2027');
    if (isset($in['school']) && s($in, 'school') === '') fail('School ka naam khali nahi rakh sakte');
    foreach (['school', 'place', 'udise', 'medium', 'board', 'year', 'notice'] as $k) if (isset($in[$k])) set_setting($k, s($in, $k, 400));
    foreach ([1, 2] as $t) if (isset($in['lock'][$t])) set_setting("lock_$t", $in['lock'][$t] ? '1' : '');
    return pub_school();
}
function c_save_logo() { $f = store_image('photo', 'logo', 512, true); if ($o = setting('logo')) @unlink(STORE . "/logo/$o"); set_setting('logo', $f); return pub_school(); }
function c_new_token() { $t = bin2hex(random_bytes(24)); set_setting('mcp_token', hash('sha256', $t)); set_setting('mcp_hint', '…' . substr($t, -4)); set_setting('mcp_made', now()); return ['url' => base_url() . "/mcp/$t"]; }
function c_drop_token() { foreach (['mcp_token', 'mcp_hint', 'mcp_made'] as $k) set_setting($k, ''); return ['ok' => 1]; }
function c_backup_now() { backup_file(); return ['at' => now()]; }
