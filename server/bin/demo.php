<?php // php bin/demo.php   Khaali (naye) setup mein dummy students, teachers aur marks bharta hai. Sirf testing ke liye.
if (PHP_SAPI !== 'cli') exit; require __DIR__ . '/../app/api.php';
if (is_ready()) exit("Ismein pehle se data hai. Demo sirf khaali setup mein chalta hai.\n");
install_schema(); install_data('G S Vidya Mandir Vadali', '2025-2026', 'School Admin', 'admin@demo.school', 'demo-admin-1');
foreach (['place' => 'ता. शहादा जि. नंदुरबार', 'udise' => '00000000000', 'notice' => 'उन्हाळ्याच्या सुटीनंतर शाळा दि. १५/०६/२०२६ पासून सकाळी ७:३० वा. भरेल.'] as $k => $v) set_setting($k, $v);
mt_srand(7);
$sur = ['पाटील', 'जाधव', 'शिंदे', 'मोरे', 'पवार', 'कदम', 'साळवे', 'चौधरी', 'वळवी', 'गावित', 'माळी', 'निकम']; $fn = ['आरव', 'सई', 'ओम', 'तन्वी', 'यश', 'रिया', 'वेद', 'इरा', 'नील', 'मीरा', 'अथर्व', 'स्वरा', 'पार्थ', 'जान्हवी']; $mn = ['सचिन', 'विनोद', 'रमेश', 'अजय', 'संतोष', 'नितीन', 'प्रशांत', 'महेश', 'सुरेश', 'दिलीप', 'गणेश'];
$cat = ['GENERAL', 'OBC', 'NT', 'SC', 'ST', 'OBC', 'MIN']; $n = 0; $rows = [];
foreach ([[5, 'अ', 41], [5, 'ब', 38], [6, 'अ', 40], [7, 'अ', 36]] as [$c, $s, $k]) for ($i = 1; $i <= $k; $i++, $n++) $rows[] = ['class' => "$c", 'section' => $s, 'roll' => "$i", 'name' => $sur[$n % 12] . ' ' . $fn[($n * 5 + intdiv($n, 14)) % 14] . ' ' . $mn[($n * 3 + intdiv($n, 11)) % 11], 'reg_no' => (string) (1001 + $n), 'category' => $cat[($n * 3 + $i) % 7]];
$r = import_students($rows, true); echo "Students: {$r['added']}\n"; if ($r['errors']) exit(print_r($r['errors'], true));
$r = import_teachers([['name' => 'शिक्षक एक', 'email' => 'teacher1@demo.school', 'password' => 'demo-teacher-1', 'class' => '5', 'section' => 'अ, ब', 'subject' => 'मराठी, कला'], ['name' => 'शिक्षक एक', 'email' => 'teacher1@demo.school', 'class' => '6', 'section' => 'अ', 'subject' => 'मराठी'], ['name' => 'शिक्षक दोन', 'email' => 'teacher2@demo.school', 'password' => 'demo-teacher-2', 'class' => '5', 'section' => 'अ, ब', 'subject' => 'गणित, इंग्रजी']], true); echo "Teachers: {$r['added']}\n"; if ($r['errors']) exit(print_r($r['errors'], true));
$c5 = find_class('5'); foreach (['हिंदी', 'विज्ञान'] as $x) set_class_subject($c5['id'], find_subject($x)['id'], 0, null);
$cs = class_subject($c5['id'], find_subject('मराठी')['id']); $cs['comps'][1]['on'] = 0; set_class_subject($c5['id'], $cs['subject_id'], 1, $cs['comps']);
q('UPDATE sections SET teacher_id=(SELECT id FROM users WHERE email=?) WHERE class_id=? AND name=?', ['teacher2@demo.school', $c5['id'], 'अ']);
$u = row("SELECT * FROM users WHERE role='admin'"); $u['name'] = 'Demo'; $a = find_section($c5['id'], 'अ'); $b = find_section($c5['id'], 'ब');
foreach ([[1, $a, 'गणित', 41], [1, $a, 'मराठी', 30], [1, $a, 'इंग्रजी', 41], [1, $a, 'कला', 41], [1, $b, 'मराठी', 24], [2, $a, 'गणित', 41], [2, $a, 'मराठी', 41], [2, $a, 'इंग्रजी', 41], [2, $a, 'कला', 41]] as [$t, $s, $j, $upto]) {
    $j = find_subject($j); $cp = class_subject($c5['id'], $j['id'])['comps']; $cells = [];
    foreach (array_slice(section_students($s['id']), 0, $upto) as $st) { $q = .45 + (crc32($st['name']) % 48) / 100; foreach ($cp as $i => $x) if ($x['on']) $cells[] = ['s' => $st['id'], 'c' => $i, 'v' => max(0, min($x['max'], round($x['max'] * ($q + mt_rand(-8, 8) / 100))))]; }
    save_cells($u, $t, $s['id'], $j['id'], $cells, 'app'); if ($upto > 36) snapshot($u, $t, $s['id'], $j['id']);
}
echo "Admin:   admin@demo.school / demo-admin-1\nTeacher: teacher1@demo.school / demo-teacher-1\n";
