<?php
declare(strict_types=1);
/* CSV, XLSX and PDF writers with no libraries or PHP extensions. $doc = ['title', 'meta'=>[], 'tables'=>[[name, head, rows, chart]]] */

function report_cell(mixed $v): string   // stop spreadsheet formula injection
{
    $v = (string) $v;
    return preg_match('/^[=+\-@\t\r]/', $v) && !is_numeric($v) ? "'" . $v : $v;
}

function report_lines(array $doc): array
{
    $out = [[$doc['title']]];
    foreach ($doc['meta'] as $m) $out[] = [$m];
    foreach ($doc['tables'] as $t) {
        array_push($out, [], [$t['name']], $t['head'], ...$t['rows']);
    }
    return $out;
}

function write_csv(array $doc): string
{
    $f = fopen('php://temp', 'r+');
    foreach (report_lines($doc) as $row) fputcsv($f, array_map('report_cell', $row), ',', '"', '');
    rewind($f);
    return "\xEF\xBB\xBF" . stream_get_contents($f);
}

function zip_store(array $files): string   // uncompressed ZIP
{
    $body = $dir = '';
    foreach ($files as $name => $data) {
        $common = pack('vvvvvVVVvv', 20, 0, 0, 0, 33, crc32($data), strlen($data), strlen($data), strlen($name), 0);
        $dir .= "PK\1\2" . pack('v', 20) . $common . pack('vvvVV', 0, 0, 0, 0, strlen($body)) . $name;
        $body .= "PK\3\4" . $common . $name . $data;
    }
    return $body . $dir . "PK\5\6" . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($dir), strlen($body), 0);
}

function write_xlsx(array $doc): string
{
    $rows = '';
    foreach (report_lines($doc) as $row) {
        $rows .= '<row>';
        foreach ($row as $v) {
            $rows .= is_int($v) || is_float($v) ? "<c><v>$v</v></c>"
                : '<c t="inlineStr"><is><t>' . htmlspecialchars((string) $v, ENT_XML1) . '</t></is></c>';
        }
        $rows .= '</row>';
    }
    $x = '<?xml version="1.0" encoding="UTF-8"?>';
    $ns = 'http://schemas.openxmlformats.org/';
    $ct = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
    return zip_store([
        '[Content_Types].xml' => "$x<Types xmlns=\"{$ns}package/2006/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"{$ct}sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"{$ct}worksheet+xml\"/></Types>",
        '_rels/.rels' => "$x<Relationships xmlns=\"{$ns}package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"{$ns}officeDocument/2006/relationships/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
        'xl/workbook.xml' => "$x<workbook xmlns=\"{$ns}spreadsheetml/2006/main\" xmlns:r=\"{$ns}officeDocument/2006/relationships\"><sheets><sheet name=\"Report\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>",
        'xl/_rels/workbook.xml.rels' => "$x<Relationships xmlns=\"{$ns}package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"{$ns}officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet1.xml\"/></Relationships>",
        'xl/worksheets/sheet1.xml' => "$x<worksheet xmlns=\"{$ns}spreadsheetml/2006/main\"><cols><col min=\"1\" max=\"12\" width=\"20\" customWidth=\"1\"/></cols><sheetData>$rows</sheetData></worksheet>",
    ]);
}

function write_pdf(array $doc): string   // A4 landscape
{
    $pages = []; $page = ''; $y = 0;
    $break = function (int $need) use (&$pages, &$page, &$y) {
        if ($y - $need < 40) { if ($page !== '') $pages[] = $page; $page = ''; $y = 560; }
    };
    $text = function (float $x, string $s, int $size = 9, string $font = 'F1') use (&$page, &$y) {
        $s = addcslashes((string) mb_convert_encoding($s, 'Windows-1252', 'UTF-8'), '\\()');
        $page .= "BT /$font $size Tf $x $y Td ($s) Tj ET\n";
    };
    $line = function (string $s, int $size = 9, string $font = 'F1') use ($break, $text, &$y) {
        $break($size + 8); $y -= $size + 6; $text(40, $s, $size, $font);
    };
    $line($doc['title'], 18, 'F2');
    foreach ($doc['meta'] as $m) $line($m);
    foreach ($doc['tables'] as $t) {
        $y -= 10; $line($t['name'], 12, 'F2');
        $w = 760 / max(1, count($t['head'])); $max = max(4, (int) ($w / 4.8));
        foreach (array_merge($t['head'] ? [$t['head']] : [], $t['rows']) as $i => $row) {
            $break(16); $y -= 14;
            foreach (array_values($row) as $c => $v) $text(40 + $c * $w, mb_strimwidth((string) $v, 0, $max, '..'), 8, $i ? 'F1' : 'F2');
        }
        $top = max([0, ...array_values($t['chart'] ?? [])]);
        foreach ($top > 0 ? $t['chart'] : [] as $label => $v) {
            $break(16); $y -= 14; $text(40, (string) $label, 8);
            $page .= sprintf("0.14 0.35 0.25 rg 150 %d %.1f 9 re f 0 g\n", $y - 1, 450 * $v / $top);
            $text(156 + 450 * $v / $top, (string) round((float) $v, 2), 8);
        }
    }
    $pages[] = $page;
    $obj = [1 => '<</Type/Catalog/Pages 2 0 R>>', 3 => '<</Type/Font/Subtype/Type1/BaseFont/Helvetica/Encoding/WinAnsiEncoding>>', 4 => '<</Type/Font/Subtype/Type1/BaseFont/Helvetica-Bold/Encoding/WinAnsiEncoding>>'];
    $kids = '';
    foreach ($pages as $p) {
        $n = count($obj) + 2;
        $obj[$n] = "<</Type/Page/Parent 2 0 R/MediaBox[0 0 842 595]/Resources<</Font<</F1 3 0 R/F2 4 0 R>>>>/Contents " . ($n + 1) . " 0 R>>";
        $obj[$n + 1] = '<</Length ' . strlen($p) . ">>stream\n$p\nendstream";
        $kids .= "$n 0 R ";
    }
    $obj[2] = "<</Type/Pages/Kids[$kids]/Count " . count($pages) . '>>';
    ksort($obj);
    $out = "%PDF-1.4\n"; $xref = '';
    foreach ($obj as $i => $o) { $xref .= sprintf("%010d 00000 n \n", strlen($out)); $out .= "$i 0 obj\n$o\nendobj\n"; }
    $size = count($obj) + 1;
    return $out . "xref\n0 $size\n0000000000 65535 f \n$xref" . "trailer\n<</Size $size/Root 1 0 R>>\nstartxref\n" . strlen($out) . "\n%%EOF";
}
