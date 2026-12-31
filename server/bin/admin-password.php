<?php // php bin/admin-password.php   Gives the admin a new password if it is forgotten.
if (PHP_SAPI !== 'cli') exit; require __DIR__ . '/../app/core.php';
$u = row("SELECT * FROM users WHERE role='admin' ORDER BY id") ?: exit("Admin nahi mila\n"); $p = new_password();
upd('users', ['pass' => password_hash($p, PASSWORD_DEFAULT)], $u['id']); q('DELETE FROM sessions WHERE user_id=?', [$u['id']]); echo "Email: {$u['email']}\nNew password: $p\n";
