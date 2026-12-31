<?php
/** Claude connector (MCP over HTTP). The secret is part of the address: /mcp/<token>. */
require_once __DIR__ . '/api.php';
function T_($name, $desc, $props = [], $need = [], $ro = false, $del = false) {
    $p = []; foreach ($props as $k => $v) $p[$k] = is_array($v) ? $v : ['type' => $v[0] === '#' ? 'integer' : ($v[0] === '?' ? 'boolean' : 'string'), 'description' => ltrim($v, '#?')];
    return ['name' => $name, 'description' => $desc, 'inputSchema' => ['type' => 'object', 'properties' => (object) $p, 'required' => $need], 'annotations' => ['readOnlyHint' => $ro, 'destructiveHint' => $del]];
}
function mcp_tools() {
    $cls = 'Class, e.g. "5" or "Class 5"'; $sec = 'Tukdi / section, e.g. अ or ब (a / b also work)'; $sub = 'Subject, e.g. मराठी, गणित (Marathi, Maths also work)'; $term = '#Term: 1 = प्रथम सत्र, 2 = द्वितीय सत्र'; $obj = fn($d, $p, $r) => ['type' => 'array', 'description' => $d, 'items' => ['type' => 'object', 'properties' => array_map(fn($x) => ['type' => ['string', 'number'], 'description' => $x], $p), 'required' => $r]];
    return [
        T_('overview', 'School name, year, classes, sections, subjects with their columns, and counts. Call this first.', [], [], true),
        T_('list_students', 'Students of a class, or a search by name / register number. Returns ids.', ['class' => $cls, 'section' => $sec, 'search' => 'Part of a name or register number'], [], true),
        T_('add_students', 'Add or update many students at once. Same register number, or same roll and name in the section, updates that student. Nothing is saved if any row has an error. Missing classes and sections are created.', ['class' => $cls . ' for all rows that do not give their own', 'section' => $sec, 'students' => $obj('Rows', ['name' => 'Full name', 'roll' => 'हजेरी क्र.', 'reg_no' => 'Register number', 'class' => $cls, 'section' => $sec, 'category' => 'GENERAL, OBC, SC, ST, NT, MIN', 'gender' => 'Gender', 'dob' => 'YYYY-MM-DD', 'mobile' => 'Parent mobile'], ['name']), 'check_only' => '?Only check, save nothing'], ['students']),
        T_('update_student', 'Change one student. Give only the fields that change. class + section moves the student.', ['id' => '#Student id', 'name' => 'Name', 'roll' => 'हजेरी क्र.', 'reg_no' => 'Register number', 'category' => 'Category', 'mobile' => 'Mobile', 'class' => $cls, 'section' => $sec], ['id']),
        T_('delete_students', 'Remove students from the lists. Their marks stay in the database. Ask the person first, then send confirm=true.', ['ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Student ids'], 'confirm' => '?true only after the person said yes'], ['ids', 'confirm'], false, true),
        T_('list_teachers', 'All teachers with their classes and subjects.', [], [], true),
        T_('add_teachers', 'Add or update many teachers at once, with assignments. Repeat a teacher for a second class. New teachers without a password get one, returned once.', ['teachers' => $obj('Rows', ['name' => 'Name', 'email' => 'Login email', 'phone' => 'Phone', 'class' => $cls, 'section' => 'Section(s), comma separated', 'subject' => 'Subject(s), comma separated'], ['name', 'email']), 'check_only' => '?Only check, save nothing'], ['teachers']),
        T_('update_teacher', 'Change a teacher\'s name, email or phone, or switch the login on or off.', ['id' => '#Teacher id', 'name' => 'Name', 'email' => 'Email', 'phone' => 'Phone', 'active' => '?Login on or off'], ['id']),
        T_('assign_teacher', 'Give a teacher subjects in a class, or take them away with remove=true.', ['id' => '#Teacher id', 'class' => $cls, 'section' => 'Section(s), comma separated', 'subject' => 'Subject(s), comma separated', 'remove' => '?Take away instead'], ['id', 'class', 'section', 'subject']),
        T_('delete_teacher', 'Remove a teacher and the login. Marks they entered stay. Ask the person first, then send confirm=true.', ['id' => '#Teacher id', 'confirm' => '?true only after the person said yes'], ['id', 'confirm'], false, true),
        T_('get_marks', 'Marks sheet of one class, section, subject and term, with totals and grades.', ['term' => $term, 'class' => $cls, 'section' => $sec, 'subject' => $sub], ['term', 'class', 'section', 'subject'], true),
        T_('set_marks', 'Fill or change marks. Each row has roll and any of: a_tondi, a_pratyakshik, a_prakalp, a_chachni, a_swadhyay, b_tondi, b_pratyakshik, b_lekhi. Overwrites the old value and keeps it in history. Rows with a wrong value are reported and skipped.', ['term' => $term, 'class' => $cls, 'section' => $sec, 'subject' => $sub, 'rows' => $obj('Rows', ['roll' => 'हजेरी क्र.', 'a_tondi' => 'आकारिक तोंडी', 'a_pratyakshik' => 'आकारिक प्रात्यक्षिक', 'a_prakalp' => 'आकारिक प्रकल्प', 'a_chachni' => 'आकारिक चाचणी', 'a_swadhyay' => 'आकारिक स्वाध्याय', 'b_tondi' => 'संकलित तोंडी', 'b_pratyakshik' => 'संकलित प्रात्यक्षिक', 'b_lekhi' => 'संकलित लेखी'], ['roll'])], ['term', 'class', 'section', 'subject', 'rows']),
        T_('pending_marks', 'Which class and subject still has marks to fill, and whose they are.', ['term' => $term], ['term'], true),
        T_('set_subject', 'Switch a subject on or off for a class.', ['class' => $cls, 'subject' => $sub, 'on' => '?On or off'], ['class', 'subject', 'on']),
        T_('set_column', 'Switch one marks column on or off for a class and subject, or change its maximum.', ['class' => $cls, 'subject' => $sub, 'column' => ['type' => 'string', 'enum' => MCP_COLS, 'description' => 'Column'], 'on' => '?On or off', 'max' => '#Maximum marks'], ['class', 'subject', 'column']),
    ];
}
const MCP_COLS = ['a_tondi', 'a_pratyakshik', 'a_prakalp', 'a_chachni', 'a_swadhyay', 'b_tondi', 'b_pratyakshik', 'b_lekhi'];
function mcp_sec($a) { $c = find_class($a['class'] ?? '') ?: fail('Class not found: ' . ($a['class'] ?? '')); return [$c, find_section($c['id'], $a['section'] ?? '') ?: fail("Section not found in {$c['name']}: " . ($a['section'] ?? ''))]; }
function mcp_sub($a) { return find_subject($a['subject'] ?? '') ?: fail('Subject not found: ' . ($a['subject'] ?? '')); }
function mcp_call($n, $a, $u) {
    $clean = fn($rows) => array_map(fn($r) => array_map(fn($v) => trim((string) $v), (array) $r), array_slice((array) $rows, 0, 2000));
    switch ($n) {
        case 'overview':
            $b = c_boot([], $u); $sn = array_column($b['subjects'], 'name', 'id'); $cnt = array_column(rows('SELECT section_id, COUNT(*) n FROM students WHERE deleted=0 GROUP BY section_id'), 'n', 'section_id');
            return ['school' => $b['school']['school'], 'year' => yr(), 'classes' => array_map(fn($c) => ['name' => $c['name'],
                'sections' => array_values(array_map(fn($s) => ['name' => $s['name'], 'students' => (int) ($cnt[$s['id']] ?? 0), 'class_teacher' => $s['teacher']], array_filter($b['sections'], fn($s) => $s['class_id'] == $c['id']))),
                'subjects' => array_values(array_map(fn($x) => ['name' => $sn[$x['subject_id']], 'on' => (bool) $x['active'], 'columns' => array_filter(array_combine(MCP_COLS, array_map(fn($k) => $k['on'] ? $k['max'] : 0, $x['comps'])))], array_filter($b['class_subjects'], fn($x) => $x['class_id'] == $c['id'] && isset($sn[$x['subject_id']]))))], $b['classes'])];
        case 'list_students':
            $f = ['q' => $a['search'] ?? '']; if (!empty($a['class'])) { if (!empty($a['section'])) $f['section'] = mcp_sec($a)[1]['id']; else $f['class'] = (find_class($a['class']) ?: fail('Class not found'))['id']; }
            return array_map(fn($s) => ['id' => $s['id'], 'roll' => $s['roll'], 'name' => $s['name'], 'class' => $s['cname'], 'section' => $s['sname'], 'reg_no' => $s['reg_no'], 'category' => $s['category']], c_students($f));
        case 'add_students': return import_students($clean($a['students'] ?? []), empty($a['check_only']), $a['class'] ?? null, $a['section'] ?? null);
        case 'update_student':
            $r = array_diff_key($a, ['class' => 1, 'section' => 1, 'id' => 1]); if (!empty($a['class']) || !empty($a['section'])) { if (empty($a['class']) || empty($a['section'])) fail('Give both class and section'); $r['section_id'] = mcp_sec($a)[1]['id']; if (empty($r['roll'])) $r['roll'] = 0; }
            tx(fn() => save_student($r, (int) $a['id'])); return row('SELECT id, roll, name, reg_no, category FROM students WHERE id=?', [(int) $a['id']]);
        case 'delete_students': if (($a['confirm'] ?? false) !== true) fail('Ask the person to confirm first'); $nm = []; foreach ((array) $a['ids'] as $i) $nm[] = val('SELECT name FROM students WHERE id=? AND deleted=0', [(int) $i]) ?: fail("Student $i not found"); c_del_student(['ids' => $a['ids']]); return ['removed' => $nm];
        case 'list_teachers':
            $sc = array_column(rows('SELECT s.id, s.name, c.name cname FROM sections s JOIN classes c ON c.id=s.class_id'), null, 'id'); $sn = array_column(rows('SELECT id, name FROM subjects'), 'name', 'id');
            return array_map(fn($t) => ['id' => $t['id'], 'name' => $t['name'], 'email' => $t['email'], 'phone' => $t['phone'], 'login' => (bool) $t['active'], 'teaches' => array_map(fn($x) => "{$sc[$x[0]]['cname']} {$sc[$x[0]]['name']}: {$sn[$x[1]]}", $t['assign'])], c_teachers());
        case 'add_teachers': return import_teachers($clean($a['teachers'] ?? []), empty($a['check_only']));
        case 'update_teacher': unset($a['password']); tx(fn() => save_teacher($a, (int) $a['id'])); return row('SELECT id, name, email, phone, active FROM users WHERE id=?', [(int) $a['id']]);
        case 'assign_teacher':
            $id = (int) $a['id']; $t = row("SELECT name FROM users WHERE id=? AND role='teacher' AND deleted=0", [$id]) ?: fail('Teacher not found');
            if (empty($a['remove'])) return ['teacher' => $t['name'], 'added' => tx(fn() => assign_by_name($id, $a['class'], $a['section'], $a['subject']))];
            $n = 0; foreach (preg_split('/\s*,\s*/u', $a['section']) as $s) foreach (preg_split('/\s*,\s*/u', $a['subject']) as $j) $n += q('DELETE FROM assignments WHERE teacher_id=? AND section_id=? AND subject_id=?', [$id, mcp_sec(['section' => $s] + $a)[1]['id'], mcp_sub(['subject' => $j])['id']])->rowCount(); return ['teacher' => $t['name'], 'removed' => $n];
        case 'delete_teacher': if (($a['confirm'] ?? false) !== true) fail('Ask the person to confirm first'); $nm = val('SELECT name FROM users WHERE id=?', [(int) $a['id']]); del_teacher((int) $a['id']); return ['removed' => $nm];
        case 'get_marks':
            [, $s] = mcp_sec($a); $j = mcp_sub($a); $sh = c_sheet(['term' => $a['term'], 'section' => $s['id'], 'subject' => $j['id']], $u); $m = sheet_marks(term_ok($a['term']), $s['id'], $j['id']); $mx = array_sum(array_map(fn($c) => $c['on'] ? $c['max'] : 0, $sh['comps']));
            return ['out_of' => $mx, 'rows' => array_map(function ($st) use ($m, $sh, $mx) { $o = ['roll' => $st['roll'], 'name' => $st['name']]; $t = null; foreach ($sh['comps'] as $i => $c) if ($c['on']) { $v = $m[$st['id']][$i] ?? null; $o[MCP_COLS[$i]] = $v; if ($v !== null) $t += $v; } return $o + ['total' => $t, 'grade' => $t === null ? null : grade(100 * $t / $mx)]; }, $sh['students'])];
        case 'set_marks':
            [, $s] = mcp_sec($a); $j = mcp_sub($a); $by = array_column(section_students($s['id']), null, 'roll'); $cells = []; $miss = [];
            foreach ($clean($a['rows'] ?? []) as $r) { $st = $by[(int) digits_en($r['roll'] ?? '')] ?? null; if (!$st) { $miss[] = $r['roll'] ?? '?'; continue; } foreach (MCP_COLS as $i => $k) if (($r[$k] ?? '') !== '') $cells[] = ['s' => $st['id'], 'c' => $i, 'v' => $r[$k]]; }
            $x = save_cells($u, $a['term'], $s['id'], $j['id'], $cells, 'chat'); $nm = array_column($by, 'name', 'id'); if ($x['changed']) snapshot($u, term_ok($a['term']), $s['id'], $j['id']);
            return ['changed' => $x['changed'], 'already_same' => count($x['saved']) - $x['changed'], 'rejected' => array_map(fn($b) => ($nm[$b['s']] ?? '') . ' ' . MCP_COLS[$b['c']] . "={$b['v']}: {$b['why']}", $x['bad']), 'roll_not_found' => $miss];
        case 'pending_marks': return array_values(array_map(fn($p) => ['class' => "{$p['cname']} {$p['sname']}", 'subject' => $p['jname'], 'filled' => $p['done'], 'students' => $p['total'], 'teacher' => implode(', ', $p['teachers']) ?: 'not assigned'], array_filter(progress(term_ok($a['term']), $u), fn($p) => $p['done'] < $p['total'])));
        case 'set_subject': $c = find_class($a['class']) ?: fail('Class not found'); $j = mcp_sub($a); set_class_subject($c['id'], $j['id'], !empty($a['on']), null); return ['class' => $c['name'], 'subject' => $j['name'], 'on' => !empty($a['on'])];
        case 'set_column':
            $c = find_class($a['class']) ?: fail('Class not found'); $j = mcp_sub($a); $i = array_search($a['column'] ?? '', MCP_COLS, true); if ($i === false) fail('Column not found'); $cs = class_subject($c['id'], $j['id']) ?: fail('Subject not in class');
            if (isset($a['on'])) $cs['comps'][$i]['on'] = $a['on'] ? 1 : 0; if (isset($a['max'])) $cs['comps'][$i]['max'] = $a['max']; set_class_subject($c['id'], $j['id'], $cs['active'], $cs['comps']); return ['class' => $c['name'], 'subject' => $j['name'], 'column' => $a['column']] + $cs['comps'][$i];
    }
    fail("Unknown tool: $n");
}
function mcp_main($token) {
    header('Content-Type: application/json'); header('Cache-Control: no-store');
    if (!is_ready() || !setting('mcp_token') || !hash_equals(setting('mcp_token'), hash('sha256', $token))) { http_response_code(404); exit('{"error":"not found"}'); }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); header('Allow: POST'); exit; }
    $r = json_decode(file_get_contents('php://input'), true); $id = $r['id'] ?? null;
    $out = fn($x) => exit(json_encode(['jsonrpc' => '2.0', 'id' => $id] + $x, JSON_UNESCAPED_UNICODE));
    if (!is_array($r) || !isset($r['method'])) { http_response_code(400); $out(['error' => ['code' => -32600, 'message' => 'Bad request']]); }
    if ($id === null) { http_response_code(202); exit; }
    if ($r['method'] === 'initialize') { $v = $r['params']['protocolVersion'] ?? ''; $out(['result' => ['protocolVersion' => in_array($v, ['2024-11-05', '2025-03-26', '2025-06-18', '2025-11-25']) ? $v : '2025-06-18', 'capabilities' => ['tools' => (object) []], 'serverInfo' => ['name' => setting('school') . ' Result', 'version' => '1.0'],
        'instructions' => 'School marks system for ' . setting('school') . '. Reply in Hinglish. Call overview first. Before deleting anyone, say who and wait for a yes. For big lists use check_only first and tell the person what will change. Report exactly what the result says, including rejected rows.']]); }
    if ($r['method'] === 'ping') $out(['result' => (object) []]);
    if ($r['method'] === 'tools/list') $out(['result' => ['tools' => mcp_tools()]]);
    if ($r['method'] !== 'tools/call') $out(['error' => ['code' => -32601, 'message' => 'Unknown method']]);
    $u = row("SELECT id, role FROM users WHERE role='admin' AND deleted=0 ORDER BY id") + ['name' => 'Claude chat'];
    try { $x = mcp_call($r['params']['name'] ?? '', (array) ($r['params']['arguments'] ?? []), $u); $err = false; }
    catch (Fail $e) { $x = ['error' => $e->getMessage()]; $err = true; }
    catch (Throwable $e) { error_log("mcp: $e"); $x = ['error' => 'Something is missing or wrong in the request']; $err = true; }
    $out(['result' => ['content' => [['type' => 'text', 'text' => json_encode($x, JSON_UNESCAPED_UNICODE)]], 'isError' => $err]]);
}
