<?php
require_once __DIR__ . '/../app/api.php';
ini_set('display_errors', '0');
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
if (PHP_SAPI === 'cli-server' && $path !== '/' && !str_contains($path, '..') && is_file(__DIR__ . $path) && !str_ends_with($path, '.php')) return false;
header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('X-Frame-Options: SAMEORIGIN');

if (preg_match('#^/mcp/([a-f0-9]{48})$#', $path, $m)) { require __DIR__ . '/../app/mcp.php'; mcp_main($m[1]); exit; }

if (preg_match('#^/api/([a-z_]+)$#', $path, $m)) {
    header('Content-Type: application/json'); header('Cache-Control: no-store');
    try {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_SCHOOL'] ?? '') !== '1') fail('Bad request', 400);
        $fn = 'c_' . $m[1]; if (!function_exists($fn)) fail('Not found', 404);
        if (!in_array($m[1], OPEN_API)) { if (!is_ready() || !($u = me())) fail('Login karo', 401); if (in_array($m[1], ADMIN_API) && $u['role'] !== 'admin') fail('Sirf admin ke liye', 403); }
        $in = $_FILES || $_POST ? $_POST : (json_decode(file_get_contents('php://input'), true) ?: []);
        echo json_encode(['ok' => true, 'data' => $fn($in, $u ?? null)], JSON_UNESCAPED_UNICODE);
    } catch (Fail $e) { http_response_code($e->getCode()); echo json_encode(['ok' => false, 'error' => $e->getMessage()] + $e->data, JSON_UNESCAPED_UNICODE); }
    catch (Throwable $e) { error_log((string) $e); http_response_code(500); echo json_encode(['ok' => false, 'error' => 'Server mein dikkat aayi. Thodi der baad try karo.']); }
    exit;
}
if (preg_match('#^/photo/(\d+)$#', $path, $m)) {
    if (!is_ready() || !me() || !($f = val('SELECT file FROM gallery WHERE id=?', [$m[1]])) || !is_file(STORE . "/gallery/$f")) { http_response_code(404); exit; }
    header('Content-Type: image/jpeg'); header('Cache-Control: private, max-age=2592000'); readfile(STORE . "/gallery/$f"); exit;
}
if ($path === '/brand-logo') {
    $f = is_ready() && setting('logo') ? STORE . '/logo/' . setting('logo') : __DIR__ . '/icon-512.png';
    header('Content-Type: image/png'); header('Cache-Control: no-cache'); readfile($f); exit;
}
if ($path === '/app-manifest') {
    header('Content-Type: application/manifest+json'); $n = is_ready() ? setting('school') : 'School Result';
    echo json_encode(['name' => $n, 'short_name' => 'Teacher Portal', 'id' => '/', 'start_url' => '/', 'scope' => '/', 'display' => 'standalone', 'background_color' => '#0d3f38', 'theme_color' => '#0d3f38', 'lang' => 'mr', 'icons' => [['src' => '/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'], ['src' => '/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'], ['src' => '/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable']]], JSON_UNESCAPED_UNICODE); exit;
}
if (preg_match('#^/download/(marks|students|teachers|backup)$#', $path, $m)) {
    try {
        $u = is_ready() ? me() : null; if (!$u) fail('Login karo', 401); if ($u['role'] !== 'admin' && $m[1] !== 'marks') fail('Sirf admin ke liye', 403);
        $x = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        if ($m[1] === 'marks') { $s = section_of((int) $_GET['section']); $d = marks_template($u, term_ok($_GET['term'] ?? 0), $s['id'], (int) $_GET['subject']); $n = "Marks-{$s['cname']}-{$s['name']}-" . val('SELECT name FROM subjects WHERE id=?', [(int) $_GET['subject']]) . "-S{$_GET['term']}.xlsx"; }
        elseif ($m[1] === 'students') { $r = [['Class', 'Section', 'Roll No', 'Name', 'Reg No', 'Category', 'Gender', 'DOB', 'Mobile']]; if (!empty($_GET['all'])) foreach (c_students($_GET) as $s) $r[] = [$s['cname'], $s['sname'], (int) $s['roll'], $s['name'], $s['reg_no'], $s['category'], $s['gender'], $s['dob'], $s['mobile']]; else $r[] = ['5', 'अ', 1, 'पाटील आरव सचिन', '1001', 'OBC', 'M', '2015-06-10', '9000000001']; $d = xlsx_write($r, [10, 10, 9, 32, 12, 12, 9, 13, 14], 'Students'); $n = empty($_GET['all']) ? 'Students-sample.xlsx' : 'Students.xlsx'; }
        elseif ($m[1] === 'teachers') { $d = xlsx_write([['Name', 'Email', 'Phone', 'Password', 'Class', 'Section', 'Subject'], ['शिक्षक 1', 'teacher1@school.in', '9000000001', '', '5', 'अ, ब', 'मराठी, कला'], ['शिक्षक 1', 'teacher1@school.in', '', '', '6', 'अ', 'मराठी']], [26, 28, 14, 14, 9, 12, 26], 'Teachers'); $n = 'Teachers-sample.xlsx'; }
        else { $d = file_get_contents(backup_file()); $x = 'application/gzip'; $n = 'school-backup-' . date('Y-m-d') . '.json.gz'; }
        header("Content-Type: $x"); header("Content-Disposition: attachment; filename=\"download." . pathinfo($n, PATHINFO_EXTENSION) . "\"; filename*=UTF-8''" . rawurlencode($n)); header('Cache-Control: no-store'); echo $d;
    } catch (Fail $e) { http_response_code($e->getCode()); echo htmlspecialchars($e->getMessage()); }
    exit;
}
if (preg_match('#\.\w{2,5}$#', $path)) { http_response_code(404); exit; }
$v = substr(md5((string) @filemtime(__DIR__ . '/assets/app.js') . @filemtime(__DIR__ . '/assets/app.css')), 0, 8);
$t = htmlspecialchars(is_ready() ? setting('school') : 'School Result');
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-cache');
echo "<!DOCTYPE html><html lang=\"mr\"><head><meta charset=\"utf-8\"><title>$t</title><meta name=\"viewport\" content=\"width=device-width,initial-scale=1,viewport-fit=cover\"><meta name=\"theme-color\" content=\"#0d3f38\"><meta name=\"apple-mobile-web-app-capable\" content=\"yes\"><meta name=\"mobile-web-app-capable\" content=\"yes\"><meta name=\"apple-mobile-web-app-status-bar-style\" content=\"black-translucent\"><meta name=\"apple-mobile-web-app-title\" content=\"Teacher Portal\"><link rel=\"manifest\" href=\"/app-manifest\"><link rel=\"icon\" href=\"/icon-192.png\"><link rel=\"apple-touch-icon\" href=\"/icon-192.png\"><link rel=\"stylesheet\" href=\"/assets/app.css?v=$v\"></head><body><div id=\"root\"></div><script>window.BUILD='$v'</script><script src=\"/assets/app.js?v=$v\" defer></script></body></html>";
