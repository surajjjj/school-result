<?php
// Database: MySQL when db_name is set in storage/config.php, otherwise a SQLite file.
define('ROOT', dirname(__DIR__));
define('STORE', getenv('SCHOOL_STORAGE') ?: ROOT . '/storage');
date_default_timezone_set('Asia/Kolkata');

function cfg($k = null, $d = null) {
    static $c = null;
    if ($c === null) $c = is_file(STORE . '/config.php') ? (array) require STORE . '/config.php' : [];
    return $k === null ? $c : ($c[$k] ?? $d);
}
function is_mysql() { return (bool) cfg('db_name'); }
function db_open(array $c) {
    $o = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
    if (!empty($c['db_name']))
        return new PDO("mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4", $c['db_user'], $c['db_pass'], $o);
    $p = new PDO('sqlite:' . STORE . '/school.sqlite', null, null, $o);
    $p->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=8000; PRAGMA synchronous=FULL');
    return $p;
}
function db() { static $p = null; return $p ??= db_open(cfg()); }
function q($sql, $a = []) { $s = db()->prepare($sql); $s->execute(array_values($a)); return $s; }
function rows($sql, $a = []) { return q($sql, $a)->fetchAll(); }
function row($sql, $a = []) { $r = q($sql, $a)->fetch(); return $r ?: null; }
function val($sql, $a = []) { $r = q($sql, $a)->fetch(PDO::FETCH_NUM); return $r ? $r[0] : null; }
function ins($t, $r) {
    $k = array_keys($r);
    q("INSERT INTO $t (" . implode(',', $k) . ') VALUES (' . implode(',', array_fill(0, count($k), '?')) . ')', $r);
    return (int) db()->lastInsertId();
}
function upd($t, $r, $id) { q("UPDATE $t SET " . implode(',', array_map(fn($k) => "$k=?", array_keys($r))) . ' WHERE id=?', [...array_values($r), $id]); }
function tx(callable $f) {
    static $in = false; if ($in) return $f();
    $in = true;
    is_mysql() ? db()->beginTransaction() : db()->exec('BEGIN IMMEDIATE');
    try { $r = $f(); is_mysql() ? db()->commit() : db()->exec('COMMIT'); $in = false; return $r; }
    catch (Throwable $e) { $in = false; try { is_mysql() ? db()->rollBack() : db()->exec('ROLLBACK'); } catch (Throwable $x) {} throw $e; }
}
function now() { return date('Y-m-d H:i:s'); }

function setting($k, $d = '') { $c = settings_all(); return $c[$k] ?? $d; }
function settings_all($fresh = false) {
    static $c = null;
    if ($c === null || $fresh) $c = array_column(rows('SELECT k, v FROM settings'), 'v', 'k');
    return $c;
}
function set_setting($k, $v) {
    if (val('SELECT COUNT(*) FROM settings WHERE k=?', [$k])) q('UPDATE settings SET v=? WHERE k=?', [$v, $k]);
    else ins('settings', ['k' => $k, 'v' => $v]);
    settings_all(true);
}

const TABLES = ['settings', 'users', 'sessions', 'login_tries', 'classes', 'sections', 'subjects', 'class_subjects', 'students', 'assignments', 'marks', 'mark_log', 'snapshots', 'attendance', 'gallery'];
function schema($mysql) {
    $id = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $big = $mysql ? 'MEDIUMTEXT' : 'TEXT';
    $t = [
        "settings (k VARCHAR(60) PRIMARY KEY, v $big)",
        "users (id $id, role VARCHAR(10) NOT NULL, name VARCHAR(150) NOT NULL, email VARCHAR(150) NOT NULL, phone VARCHAR(20), pass VARCHAR(255) NOT NULL, active INT NOT NULL DEFAULT 1, deleted INT NOT NULL DEFAULT 0, created VARCHAR(19))",
        "sessions (token VARCHAR(64) PRIMARY KEY, user_id INT NOT NULL, expires VARCHAR(19) NOT NULL)",
        "login_tries (id $id, who VARCHAR(190) NOT NULL, tried VARCHAR(19) NOT NULL)",
        "classes (id $id, name VARCHAR(60) NOT NULL, sort INT NOT NULL DEFAULT 0, deleted INT NOT NULL DEFAULT 0)",
        "sections (id $id, class_id INT NOT NULL, name VARCHAR(40) NOT NULL, teacher_id INT, deleted INT NOT NULL DEFAULT 0)",
        "subjects (id $id, name VARCHAR(80) NOT NULL, sort INT NOT NULL DEFAULT 0, deleted INT NOT NULL DEFAULT 0)",
        "class_subjects (id $id, class_id INT NOT NULL, subject_id INT NOT NULL, active INT NOT NULL DEFAULT 1, comps VARCHAR(500) NOT NULL)",
        "students (id $id, class_id INT NOT NULL, section_id INT NOT NULL, roll INT NOT NULL, reg_no VARCHAR(40), name VARCHAR(150) NOT NULL, category VARCHAR(40), gender VARCHAR(10), dob VARCHAR(10), mobile VARCHAR(20), deleted INT NOT NULL DEFAULT 0)",
        "assignments (id $id, teacher_id INT NOT NULL, class_id INT NOT NULL, section_id INT NOT NULL, subject_id INT NOT NULL)",
        "marks (yr VARCHAR(9) NOT NULL, term INT NOT NULL, student_id INT NOT NULL, subject_id INT NOT NULL, comp INT NOT NULL, val DECIMAL(5,1) NOT NULL, user_id INT, saved VARCHAR(19), PRIMARY KEY (yr, term, student_id, subject_id, comp))",
        "mark_log (id $id, yr VARCHAR(9) NOT NULL, term INT NOT NULL, student_id INT NOT NULL, class_id INT NOT NULL, section_id INT NOT NULL, subject_id INT NOT NULL, comp INT NOT NULL, was DECIMAL(5,1), now_val DECIMAL(5,1), user_id INT, who VARCHAR(150), via VARCHAR(20), logged VARCHAR(19) NOT NULL)",
        "snapshots (id $id, yr VARCHAR(9) NOT NULL, term INT NOT NULL, class_id INT NOT NULL, section_id INT NOT NULL, subject_id INT NOT NULL, who VARCHAR(150), saved VARCHAR(19) NOT NULL, filled INT NOT NULL, data $big NOT NULL)",
        "attendance (day VARCHAR(10) NOT NULL, student_id INT NOT NULL, status VARCHAR(1) NOT NULL, user_id INT, PRIMARY KEY (day, student_id))",
        "gallery (id $id, user_id INT NOT NULL, class_id INT, caption VARCHAR(200), file VARCHAR(80) NOT NULL, created VARCHAR(19) NOT NULL)",
    ];
    $ix = ['UNIQUE INDEX ux_users_email ON users (email)', 'INDEX ix_st ON students (section_id, deleted, roll)', 'UNIQUE INDEX ux_cs ON class_subjects (class_id, subject_id)',
        'UNIQUE INDEX ux_as ON assignments (teacher_id, section_id, subject_id)', 'INDEX ix_mk ON marks (student_id, subject_id)',
        'INDEX ix_log ON mark_log (section_id, subject_id, term)', 'INDEX ix_log2 ON mark_log (student_id)', 'INDEX ix_snap ON snapshots (section_id, subject_id, term)', 'INDEX ix_try ON login_tries (who, tried)'];
    return [...array_map(fn($x) => "CREATE TABLE $x$end", $t), ...array_map(fn($x) => "CREATE $x", $ix)];
}
