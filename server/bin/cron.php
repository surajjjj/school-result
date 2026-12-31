<?php // Daily: php bin/cron.php   Makes a full backup in storage/backups (last 30 are kept).
if (PHP_SAPI !== 'cli') exit; require __DIR__ . '/../app/core.php'; echo backup_file(), "\n";
