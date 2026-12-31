<?php // php bin/restore.php storage/backups/backup-....json.gz --yes   Replaces ALL data with the backup.
if (PHP_SAPI !== 'cli') exit; require __DIR__ . '/../app/api.php';
if (($argv[2] ?? '') !== '--yes' || !is_file($argv[1] ?? '')) exit("Use: php bin/restore.php <file> --yes\n");
$b = json_decode(gzdecode(file_get_contents($argv[1])), true); if (($b['app'] ?? '') !== 'school-result') exit("Ye is app ka backup nahi hai\n");
install_schema(); echo 'Abhi ka data pehle yahan save hua: ', backup_file(), "\n";
tx(function () use ($b) { foreach (TABLES as $t) if (isset($b['tables'][$t])) { q("DELETE FROM $t"); foreach ($b['tables'][$t] as $r) ins($t, $r); } q('DELETE FROM sessions'); });
echo "Backup {$b['made']} wapas aa gaya\n";
