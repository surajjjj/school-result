<?php
/** Small .xlsx / .csv reader and .xlsx writer, no library needed. */
function xlsx_read($path, $name = '') {
    if (filesize($path) > 8 * 1024 * 1024) fail('File 8 MB se chhoti honi chahiye');
    $head = file_get_contents($path, false, null, 0, 4);
    if ($head !== "PK\x03\x04") {
        if (!preg_match('/\.(csv|txt)$/i', $name)) fail('Sirf .xlsx ya .csv file chalegi');
        $t = preg_replace('/^\xEF\xBB\xBF/', '', file_get_contents($path));
        if (!mb_check_encoding($t, 'UTF-8')) fail('CSV ko UTF-8 mein save karo, ya .xlsx file do');
        $f = fopen('php://temp', 'r+'); fwrite($f, $t); rewind($f); $o = [];
        $d = substr_count(strtok($t, "\n"), "\t") > 1 ? "\t" : (substr_count(strtok($t, "\n"), ';') > 1 ? ';' : ',');
        while (($r = fgetcsv($f, 0, $d, '"', '')) !== false) { $o[] = array_map(fn($x) => trim((string) $x), $r); if (count($o) > 5000) fail('File mein bahut zyada rows hain'); }
        return $o;
    }
    $z = new ZipArchive; if ($z->open($path) !== true) fail('Excel file khul nahi rahi');
    $get = function ($n) use ($z) { $st = $z->statName($n); if (!$st) return null; if ($st['size'] > 40 * 1024 * 1024) fail('Excel file bahut badi hai'); $x = simplexml_load_string($z->getFromName($n), 'SimpleXMLElement', LIBXML_NONET); return $x === false ? null : $x; };
    $sst = [];
    if ($x = $get('xl/sharedStrings.xml')) foreach ($x->si as $si) { $t = (string) $si->t; foreach ($si->r as $r) $t .= (string) $r->t; $sst[] = $t; }
    $sheet = 'xl/worksheets/sheet1.xml';
    if (($wb = $get('xl/workbook.xml')) && ($rel = $get('xl/_rels/workbook.xml.rels')) && isset($wb->sheets->sheet[0])) {
        $rid = (string) $wb->sheets->sheet[0]->attributes('r', true)['id'];
        foreach ($rel->Relationship as $r) if ((string) $r['Id'] === $rid) { $t = (string) $r['Target']; $sheet = $t[0] === '/' ? substr($t, 1) : 'xl/' . $t; }
    }
    $x = $get($sheet) ?: fail('Excel ki pehli sheet nahi mili'); $o = [];
    foreach ($x->sheetData->row as $r) {
        $line = []; $n = 0;
        foreach ($r->c as $c) {
            $i = $n; if (preg_match('/^([A-Z]+)/', (string) $c['r'], $m)) { $i = 0; foreach (str_split($m[1]) as $ch) $i = $i * 26 + ord($ch) - 64; $i--; }
            if ($i > 200) break;
            $t = (string) $c['t']; $v = (string) $c->v;
            if ($t === 's') $v = $sst[(int) $v] ?? ''; elseif ($t === 'inlineStr') { $v = (string) $c->is->t; foreach ($c->is->r as $q) $v .= (string) $q->t; }
            elseif ($t === '' && is_numeric($v)) $v = (string) ((float) $v + 0);
            while (count($line) < $i) $line[] = ''; $line[$i] = trim($v); $n = $i + 1;
        }
        $o[] = $line; if (count($o) > 5000) fail('File mein bahut zyada rows hain');
    }
    return $o;
}
function xlsx_write($rows, $widths = [], $sheet = 'Sheet1') {
    $col = function ($i) { $s = ''; for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; };
    $x = '';
    foreach ($rows as $n => $r) { $x .= '<row r="' . ($n + 1) . '">';
        foreach (array_values($r) as $i => $v) { if ($v === null || $v === '') continue; $a = 'r="' . $col($i) . ($n + 1) . '" s="' . ($n === 0 ? 1 : 0) . '"';
            $x .= is_int($v) || is_float($v) ? "<c $a><v>$v</v></c>" : "<c $a t=\"inlineStr\"><is><t xml:space=\"preserve\">" . htmlspecialchars((string) $v, ENT_XML1) . '</t></is></c>'; }
        $x .= '</row>'; }
    $w = ''; foreach ($widths as $i => $k) $w .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . "\" width=\"$k\" customWidth=\"1\"/>";
    $h = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'; $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'; $or = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships'; $pr = 'http://schemas.openxmlformats.org/package/2006/relationships';
    $f = tempnam(sys_get_temp_dir(), 'xl'); $z = new ZipArchive; $z->open($f, ZipArchive::OVERWRITE);
    $z->addFromString('[Content_Types].xml', "$h<Types xmlns=\"http://schemas.openxmlformats.org/package/2006/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml\"/></Types>");
    $z->addFromString('_rels/.rels', "$h<Relationships xmlns=\"$pr\"><Relationship Id=\"rId1\" Type=\"$or/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
    $z->addFromString('xl/workbook.xml', "$h<workbook xmlns=\"$ns\" xmlns:r=\"$or\"><sheets><sheet name=\"" . htmlspecialchars(mb_substr($sheet, 0, 30), ENT_XML1) . "\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
    $z->addFromString('xl/_rels/workbook.xml.rels', "$h<Relationships xmlns=\"$pr\"><Relationship Id=\"rId1\" Type=\"$or/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"$or/styles\" Target=\"styles.xml\"/></Relationships>");
    $z->addFromString('xl/styles.xml', "$h<styleSheet xmlns=\"$ns\"><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts><fills count=\"3\"><fill><patternFill patternType=\"none\"/></fill><fill><patternFill patternType=\"gray125\"/></fill><fill><patternFill patternType=\"solid\"><fgColor rgb=\"FFFBE3B0\"/></patternFill></fill></fills><borders count=\"1\"><border/></borders><cellStyleXfs count=\"1\"><xf/></cellStyleXfs><cellXfs count=\"2\"><xf fontId=\"0\" fillId=\"0\"/><xf fontId=\"1\" fillId=\"2\" applyFont=\"1\" applyFill=\"1\"/></cellXfs></styleSheet>");
    $z->addFromString('xl/worksheets/sheet1.xml', "$h<worksheet xmlns=\"$ns\"><sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"1\" topLeftCell=\"A2\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews>" . ($w ? "<cols>$w</cols>" : '') . "<sheetData>$x</sheetData></worksheet>");
    $z->close(); $d = file_get_contents($f); unlink($f); return $d;
}
