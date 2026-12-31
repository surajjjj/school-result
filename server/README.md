# School Result: server par daalna

PHP 8.1+ (pdo_mysql, zip, gd, mbstring) aur MySQL 8 / MariaDB 10.5+.

## 1. CloudPanel
1. DNS: naye domain ka A record server ke IP par.
2. Add Site > PHP Site, PHP 8.3. **Root Directory ke aakhir mein `/public`** (jaise `school.example.in/school/public`).
3. Ye zip `htdocs/<domain>/` mein upload karke extract karo.
4. Databases > Add Database: naam `schooldb` (underscore nahi).
5. `storage/config.sample.php` ko `storage/config.php` naam se copy karo, database ki jaankari aur apna `setup_code` bharo.
6. SSL/TLS > Let's Encrypt. **https ke bina app phone mein install nahi hoga.**
7. Upload limit: PHP settings mein `upload_max_filesize` aur `post_max_size` 12M.

## 2. Pehla setup
Link kholo. School, saal, admin email, password aur setup code bharo. Tables apne aap banenge.
Phir: Classes & Subjects > Students (Excel) > Teachers (Excel).

## 3. Roz ka backup
CloudPanel > Cron Jobs, roz raat 2 baje:
`php8.3 /home/<site-user>/htdocs/<domain>/school/bin/cron.php`
Backup `storage/backups` mein banta hai (30 din). Isko server ke bahar bhi copy karo, ya Settings > Backup se download karo.

| Kaam | Command |
|---|---|
| Backup wapas lana | `php bin/restore.php storage/backups/<file> --yes` |
| Admin password bhool gaye | `php bin/admin-password.php` |
| Dummy data se testing (khaali setup mein) | `php bin/demo.php` |

## 4. Computer par test
`php bin/demo.php` phir `php -S 127.0.0.1:8000 -t public public/index.php`, browser mein `http://127.0.0.1:8000`.
(`config.php` na ho toh data `storage/school.sqlite` mein rahega.)

## 5. Claude chat se jodna
Admin > Settings > Claude chat se jodo > Link banao. Claude > Settings > Connectors > Add custom connector mein link dalo.

## 6. Update daalna
`storage` folder ko chhodkar baaki sab badlo. App agli baar khulte hi naya version le legi.
