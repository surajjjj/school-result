<?php
require_once __DIR__ . '/core.php'; require_once __DIR__ . '/xlsx.php';
const HEADS = [
    'id' => ['id', 'student id'], 'roll' => ['roll', 'roll no', 'rollno', 'हजेरी क्र', 'हजेरी क्र.', 'क्र', 'क्र.', 'अ.क्र.', 'sr no', 'sr'],
    'name' => ['name', 'student name', 'student', 'teacher name', 'teacher', 'नाव', 'नाम', 'विद्यार्थ्यांचे नाव', 'विद्यार्थ्याचे नाव', 'शिक्षक', 'शिक्षकाचे नाव'],
    'reg_no' => ['reg no', 'regno', 'reg_no', 'register no', 'gr no', 'grno', 'रजि. क्र.', 'रजि क्र'], 'class' => ['class', 'std', 'standard', 'इयत्ता', 'कक्षा', 'वर्ग'],
    'section' => ['section', 'div', 'division', 'तुकडी', 'तुकड़ी', 'तु'], 'category' => ['category', 'caste', 'caste category', 'जात', 'संवर्ग', 'प्रवर्ग'], 'gender' => ['gender', 'लिंग'],
    'dob' => ['dob', 'date of birth', 'जन्मतारीख'], 'mobile' => ['mobile', 'parent mobile', 'मोबाईल', 'मोबाइल'], 'phone' => ['phone', 'mobile', 'मोबाईल', 'मोबाइल'],
    'email' => ['email', 'email id', 'e-mail', 'ईमेल'], 'password' => ['password', 'पासवर्ड'], 'subject' => ['subject', 'subjects', 'विषय'],
];
function map_heads($r, $want) {
    $o = [];
    foreach ($r as $i => $h) { $h = mb_strtolower(trim(preg_replace('/\s+/u', ' ', str_replace('*', '', $h)))); foreach ($want as $w) if (!isset($o[$w]) && in_array($h, HEADS[$w], true)) { $o[$w] = $i; break; } }
    return $o;
}
/** Finds the header row, returns [records with line numbers]. */
function records($rows, $want, $need) {
    foreach (array_slice($rows, 0, 10, true) as $n => $r) {
        $m = map_heads($r, $want);
        if (!array_diff($need, array_keys($m))) {
            $o = [];
            foreach (array_slice($rows, $n + 1, null, true) as $ln => $x) { if (!array_filter($x, fn($v) => trim((string) $v) !== '')) continue; $rec = ['line' => $ln + 1]; foreach ($m as $k => $i) $rec[$k] = trim((string) ($x[$i] ?? '')); $o[] = $rec; }
            return $o;
        }
    }
    fail('Heading nahi mili. Ye columns zaroori hain: ' . implode(', ', $need) . '. Sample file download karke usi mein bharo.');
}
/** Run an import. When $commit is false everything is rolled back, so the preview is the real result. */
function dry(callable $f, $commit) {
    try { return tx(function () use ($f, $commit) { $r = $f(); if (!$commit || $r['errors']) throw new DryStop(json_encode($r)); $r['done'] = true; return $r; }); }
    catch (DryStop $e) { return json_decode($e->getMessage(), true) + ['done' => false]; }
}
class DryStop extends Exception {}

function import_students($recs, $commit, $class = null, $section = null) {
    return dry(function () use ($recs, $class, $section) {
        $o = ['added' => 0, 'updated' => 0, 'same' => 0, 'errors' => [], 'made' => [], 'list' => []];
        foreach ($recs as $r) {
            try {
                $cn = ($r['class'] ?? '') !== '' ? $r['class'] : $class; $sn = ($r['section'] ?? '') !== '' ? $r['section'] : $section;
                if (!$cn || !$sn) fail('Class aur tukdi dono chahiye');
                if (!($c = find_class($cn))) { $c = find_class($cn, true); $o['made'][] = $c['name']; }
                if (!($s = find_section($c['id'], $sn))) { $s = find_section($c['id'], $sn, true); $o['made'][] = $c['name'] . ' ' . $s['name']; }
                $in = array_intersect_key($r, array_flip(['name', 'roll', 'reg_no', 'category', 'gender', 'dob', 'mobile'])); $in = array_filter($in, fn($v) => $v !== '') + ['section_id' => $s['id']];
                $old = ($r['reg_no'] ?? '') !== '' ? row('SELECT * FROM students WHERE reg_no=? AND deleted=0', [$r['reg_no']]) : null;
                if (!$old && ($r['roll'] ?? '') !== '') { $x = row('SELECT * FROM students WHERE section_id=? AND roll=? AND deleted=0', [$s['id'], (int) digits_en($r['roll'])]); if ($x && mb_strtolower($x['name']) === mb_strtolower($r['name'])) $old = $x; }
                $id = save_student($in, $old['id'] ?? 0); $new = row('SELECT * FROM students WHERE id=?', [$id]);
                $k = !$old ? 'added' : ($new == $old ? 'same' : 'updated'); $o[$k]++;
                $o['list'][] = ['line' => $r['line'] ?? null, 'text' => "{$c['name']} {$s['name']}, {$new['roll']}. {$new['name']}", 'do' => $k];
            } catch (Fail $e) { $o['errors'][] = ['line' => $r['line'] ?? null, 'text' => trim(($r['name'] ?? '') . ': ' . $e->getMessage(), ': ')]; }
        }
        return $o;
    }, $commit);
}
function import_teachers($recs, $commit) {
    return dry(function () use ($recs) {
        $o = ['added' => 0, 'updated' => 0, 'same' => 0, 'errors' => [], 'made' => [], 'list' => [], 'logins' => []]; $seen = [];
        foreach ($recs as $r) {
            try {
                $em = mb_strtolower($r['email'] ?? ''); if ($em === '') fail('Email zaroori hai (isi se login hoga)');
                $u = row("SELECT * FROM users WHERE email=? AND deleted=0", [$em]);
                if ($u && $u['role'] !== 'teacher') fail('Ye email admin ka hai');
                $in = array_filter(array_intersect_key($r, array_flip(['name', 'email', 'phone', 'password'])), fn($v) => $v !== '');
                if (isset($seen[$em])) unset($in['password']);
                [$id, $pw] = save_teacher($in, $u['id'] ?? 0);
                if (!isset($seen[$em])) { $o[$u ? 'updated' : 'added']++; $seen[$em] = 1; $o['list'][] = ['line' => $r['line'] ?? null, 'text' => $r['name'] ?: $em, 'do' => $u ? 'updated' : 'added']; if (!$u) $o['logins'][] = ['name' => $r['name'], 'email' => $em, 'password' => $pw ?? $in['password']]; }
                if (($r['class'] ?? '') . ($r['section'] ?? '') . ($r['subject'] ?? '') !== '') foreach (assign_by_name($id, $r['class'] ?? '', $r['section'] ?? '', $r['subject'] ?? '') as $t) $o['list'][] = ['line' => $r['line'] ?? null, 'text' => ($r['name'] ?: $em) . ' → ' . $t, 'do' => 'assign'];
            } catch (Fail $e) { $o['errors'][] = ['line' => $r['line'] ?? null, 'text' => trim(($r['name'] ?? '') . ': ' . $e->getMessage(), ': ')]; }
        }
        return $o;
    }, $commit);
}
/** Sections and subjects may be comma lists: "अ, ब" / "मराठी, कला". */
function assign_by_name($teacher, $class, $sections, $subjects) {
    $c = find_class($class) ?: fail("Class nahi mili: $class"); $o = [];
    $sp = fn($x) => array_filter(array_map('trim', preg_split('/[,;\/]+/u', $x)), fn($v) => $v !== '');
    if (!$sp($sections) || !$sp($subjects)) fail('Class ke saath tukdi aur vishay bhi chahiye');
    foreach ($sp($sections) as $sn) { $s = find_section($c['id'], $sn) ?: fail("{$c['name']} mein tukdi nahi mili: $sn");
        foreach ($sp($subjects) as $j) { $b = find_subject($j) ?: fail("Vishay nahi mila: $j"); if (assign($teacher, $s['id'], $b['id'])) $o[] = "{$c['name']} {$s['name']} {$b['name']}"; } }
    return $o;
}
function import_marks($u, $rows, $term, $sec, $sub, $commit) {
    [, $cs] = need_sheet($u, $sec, $sub); $hi = null;
    foreach (array_slice($rows, 0, 10, true) as $n => $r) { $m = map_heads($r, ['id', 'roll', 'name']); if (isset($m['id']) || isset($m['roll'])) { $hi = $n; break; } }
    if ($hi === null) fail('Heading nahi mili. Pehle isi class ki Excel download karo, usi mein marks bharo.');
    $norm = fn($t) => preg_replace('/[\s\/()0-9.]+/u', '', preg_replace('/\[.*?\]/u', '', $t)); $cols = [];
    foreach ($rows[$hi] as $i => $h) foreach (COMPS as $c => $label) if ($norm($h) === $norm($label)) $cols[$i] = $c;
    if (!$cols) fail('Marks wale column nahi mile. Download ki hui file ki heading mat badlo.');
    $st = section_students($sec); $by = array_column($st, null, 'id'); $byroll = array_column($st, null, 'roll'); $cells = []; $err = []; $line = []; $n = 0;
    foreach (array_slice($rows, $hi + 1, null, true) as $ln => $r) {
        $id = $r[$m['id'] ?? -1] ?? ''; $roll = digits_en($r[$m['roll'] ?? -1] ?? ''); $name = $r[$m['name'] ?? -1] ?? '';
        if ("$id$roll$name" === '') continue;
        $s = $id !== '' ? ($by[(int) $id] ?? null) : ($byroll[(int) $roll] ?? null);
        if (!$s) { $err[] = ['line' => $ln + 1, 'text' => trim("$roll $name") . ': is class mein nahi mila']; continue; }
        if ($name !== '' && mb_strtolower(preg_replace('/\s+/u', ' ', $name)) !== mb_strtolower(preg_replace('/\s+/u', ' ', $s['name']))) { $err[] = ['line' => $ln + 1, 'text' => "$name: is kramank par naam {$s['name']} hai"]; continue; }
        foreach ($cols as $i => $c) { $v = trim((string) ($r[$i] ?? '')); if ($v === '' || $v === '-') continue; $cells[] = ['s' => $s['id'], 'c' => $c, 'v' => $v]; $line[$s['id']] = $ln + 1; $n++; }
    }
    $r = dry(function () use ($u, $term, $sec, $sub, $cells, $err, $by, $line, $n) {
        $x = $cells ? save_cells($u, $term, $sec, $sub, $cells, 'excel') : ['bad' => [], 'changed' => 0];
        foreach ($x['bad'] as $b) $err[] = ['line' => $line[$b['s']] ?? null, 'text' => ($by[$b['s']]['name'] ?? '') . ', ' . COMPS[$b['c']] . " = {$b['v']}: {$b['why']}"];
        return ['read' => $n, 'changed' => $x['changed'], 'errors' => $err];
    }, $commit);
    if ($r['done']) snapshot($u, $term, $sec, $sub);
    return $r;
}
function marks_template($u, $term, $sec, $sub) {
    [$s, $cs] = need_sheet($u, $sec, $sub); $m = sheet_marks($term, $sec, $sub); $h = ['ID', 'हजेरी क्र.', 'विद्यार्थ्यांचे नाव']; $on = [];
    foreach ($cs['comps'] as $i => $c) if ($c['on']) { $on[] = $i; $h[] = COMPS[$i] . " [{$c['max']}]"; }
    $o = [$h]; foreach (section_students($sec) as $st) { $r = [(int) $st['id'], (int) $st['roll'], $st['name']]; foreach ($on as $i) $r[] = $m[$st['id']][$i] ?? null; $o[] = $r; }
    return xlsx_write($o, [8, 10, 32, ...array_fill(0, count($on), 18)], 'Marks');
}
