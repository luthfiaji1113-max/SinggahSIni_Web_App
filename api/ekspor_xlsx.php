<?php
/* =====================================================================
   ekspor_xlsx.php - TAMBAHAN BARU (tidak mengubah file lama).
   Membuat file Excel (.xlsx) murni dengan PHP + ZipArchive, tanpa
   library tambahan / Composer. Di-include oleh ekspor.php.

   Struktur $doc (dibuat oleh ekspor.php):
     judul, sub, meta, kv[ [label, nilai, tipe] ],
     sheets[ { nama, judul, kolom[ {l, w, t} ], baris[][], foot[] } ]
   Tipe kolom: no | teks | tengah | int | rp
   ===================================================================== */

function xl_huruf(int $i): string {            // 0 -> A, 25 -> Z, 26 -> AA
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
    return $s;
}
function xl_esc($s): string {                  // aman untuk XML (buang karakter kontrol)
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string)$s);
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}
function xl_teks(string $ref, $v, int $gaya): string {
    if ($v === '' || $v === null) return '<c r="' . $ref . '" s="' . $gaya . '"/>';
    return '<c r="' . $ref . '" s="' . $gaya . '" t="inlineStr"><is><t xml:space="preserve">' . xl_esc($v) . '</t></is></c>';
}
function xl_angka(string $ref, $v, int $gaya): string {
    return '<c r="' . $ref . '" s="' . $gaya . '"><v>' . (0 + $v) . '</v></c>';
}
function xl_nama_sheet(string $n, array &$dipakai): string {
    $n = trim(preg_replace('/[\[\]\:\*\?\/\\\\]/', ' ', $n));
    if ($n === '') $n = 'Sheet';
    $n = substr($n, 0, 31);
    $asli = $n; $i = 2;
    while (in_array(strtolower($n), $dipakai, true)) { $n = substr($asli, 0, 28) . ' ' . $i++; }
    $dipakai[] = strtolower($n);
    return $n;
}
function xl_tampil($v, string $tipe): string {  // dipakai hanya untuk menghitung lebar kolom
    if ($tipe === 'rp')  return 'Rp' . number_format((float)$v, 0, ',', '.');
    if ($tipe === 'int') return number_format((float)$v, 0, ',', '.');
    return (string)$v;
}

/* Gaya sel (indeks cellXfs di styles.xml):
   0 normal | 1 judul | 2 sub/keterangan | 3 header tabel | 4 teks bergaris
   5 angka  | 6 rupiah | 7 foot teks | 8 foot angka | 9 foot rupiah
   10 label ringkasan | 11 nilai teks | 12 nilai angka | 13 nilai rupiah
   14 no (tengah) | 15 teks tengah | 16 foot tengah */
function xl_gaya_sel(string $tipe, bool $foot): int {
    if ($foot) return ['rp' => 9, 'int' => 8, 'no' => 16, 'tengah' => 16][$tipe] ?? 7;
    return ['rp' => 6, 'int' => 5, 'no' => 14, 'tengah' => 15][$tipe] ?? 4;
}

function xl_styles(): string {
    $b = '<border><left style="thin"><color rgb="FFBFB3AA"/></left><right style="thin"><color rgb="FFBFB3AA"/></right>'
       . '<top style="thin"><color rgb="FFBFB3AA"/></top><bottom style="thin"><color rgb="FFBFB3AA"/></bottom><diagonal/></border>';
    $xf = function ($num, $font, $fill, $border, $h = null, $wrap = false) {
        $al = ($h || $wrap) ? '<alignment' . ($h ? ' horizontal="' . $h . '"' : '') . ' vertical="center"' . ($wrap ? ' wrapText="1"' : '') . '/>' : '';
        return '<xf numFmtId="' . $num . '" fontId="' . $font . '" fillId="' . $fill . '" borderId="' . $border . '" xfId="0"'
             . ($num ? ' applyNumberFormat="1"' : '') . ' applyFont="1" applyFill="1" applyBorder="1"' . ($al ? ' applyAlignment="1">' . $al . '</xf>' : '/>');
    };
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<numFmts count="2"><numFmt numFmtId="164" formatCode="&quot;Rp&quot;#,##0"/><numFmt numFmtId="165" formatCode="#,##0"/></numFmts>'
    . '<fonts count="5">'
    .   '<font><sz val="11"/><name val="Calibri"/></font>'
    .   '<font><b/><sz val="11"/><name val="Calibri"/></font>'
    .   '<font><b/><sz val="16"/><color rgb="FF4A3228"/><name val="Calibri"/></font>'
    .   '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
    .   '<font><i/><sz val="10"/><color rgb="FF6B6B6B"/><name val="Calibri"/></font>'
    . '</fonts>'
    . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
    .   '<fill><patternFill patternType="solid"><fgColor rgb="FF4A3228"/><bgColor indexed="64"/></patternFill></fill>'
    .   '<fill><patternFill patternType="solid"><fgColor rgb="FFF3EDE8"/><bgColor indexed="64"/></patternFill></fill></fills>'
    . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>' . $b . '</borders>'
    . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
    . '<cellXfs count="17">'
    .   $xf(0, 0, 0, 0)                  // 0
    .   $xf(0, 2, 0, 0)                  // 1 judul
    .   $xf(0, 4, 0, 0)                  // 2 sub
    .   $xf(0, 3, 2, 1, 'center', true)  // 3 header
    .   $xf(0, 0, 0, 1, null, true)      // 4 teks
    .   $xf(165, 0, 0, 1)                // 5 angka
    .   $xf(164, 0, 0, 1)                // 6 rupiah
    .   $xf(0, 1, 3, 1)                  // 7 foot teks
    .   $xf(165, 1, 3, 1)                // 8 foot angka
    .   $xf(164, 1, 3, 1)                // 9 foot rupiah
    .   $xf(0, 1, 0, 0)                  // 10 label
    .   $xf(0, 0, 0, 0, 'left')          // 11 nilai teks
    .   $xf(165, 0, 0, 0, 'left')        // 12 nilai angka
    .   $xf(164, 0, 0, 0, 'left')        // 13 nilai rupiah
    .   $xf(1, 0, 0, 1, 'center')        // 14 no
    .   $xf(0, 0, 0, 1, 'center')        // 15 teks tengah
    .   $xf(0, 1, 3, 1, 'center')        // 16 foot tengah
    . '</cellXfs>'
    . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
    . '</styleSheet>';
}

function xl_sheet_ringkasan(array $doc): string {
    $baris = '';
    $baris .= '<row r="1" ht="24" customHeight="1">' . xl_teks('A1', $doc['judul'], 1) . '</row>';
    $baris .= '<row r="2">' . xl_teks('A2', $doc['sub'], 2) . '</row>';
    $baris .= '<row r="3">' . xl_teks('A3', $doc['meta'], 2) . '</row>';
    $r = 5;
    foreach ($doc['kv'] as [$label, $nilai, $tipe]) {
        $sel = $tipe === 'rp' ? xl_angka("B$r", $nilai, 13) : ($tipe === 'int' ? xl_angka("B$r", $nilai, 12) : xl_teks("B$r", $nilai, 11));
        $baris .= '<row r="' . $r . '">' . xl_teks("A$r", $label, 10) . $sel . '</row>';
        $r++;
    }
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:B' . max($r - 1, 3) . '"/>'
        . '<sheetViews><sheetView workbookViewId="0" showGridLines="0"/></sheetViews><sheetFormatPr defaultRowHeight="15"/>'
        . '<cols><col min="1" max="1" width="30" customWidth="1"/><col min="2" max="2" width="30" customWidth="1"/></cols>'
        . '<sheetData>' . $baris . '</sheetData>'
        . '<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
        . '<pageSetup paperSize="9" orientation="portrait" fitToWidth="1" fitToHeight="0"/></worksheet>';
}

/* Mengembalikan [xml, ref autofilter atau null] untuk satu sheet tabel */
function xl_sheet_tabel(array $doc, array $sh, string $namaSheet): array {
    $kolom = $sh['kolom']; $nk = count($kolom);
    $lebar = [];
    foreach ($kolom as $i => $k) {
        $m = strlen($k['l']);
        foreach ($sh['baris'] as $br) $m = max($m, strlen(xl_tampil($br[$i] ?? '', $k['t'])));
        if (!empty($sh['foot'])) $m = max($m, strlen(xl_tampil($sh['foot'][$i] ?? '', $k['t'])));
        $lebar[$i] = $k['t'] === 'no' ? 6 : min(max($m + 3, 10), 48);
    }
    $terakhir = xl_huruf($nk - 1);
    $x = '<row r="1" ht="24" customHeight="1">' . xl_teks('A1', $sh['judul'], 1) . '</row>';
    $x .= '<row r="2">' . xl_teks('A2', $doc['judul'] . ' - ' . $doc['sub'], 2) . '</row>';
    $x .= '<row r="4" ht="22" customHeight="1">';
    foreach ($kolom as $i => $k) $x .= xl_teks(xl_huruf($i) . '4', $k['l'], 3);
    $x .= '</row>';

    $r = 5;
    foreach ($sh['baris'] as $br) {
        $x .= '<row r="' . $r . '">';
        foreach ($kolom as $i => $k) {
            $ref = xl_huruf($i) . $r; $v = $br[$i] ?? '';
            $g = xl_gaya_sel($k['t'], false);
            $x .= in_array($k['t'], ['no', 'int', 'rp'], true) && $v !== '' ? xl_angka($ref, $v, $g) : xl_teks($ref, $v, $g);
        }
        $x .= '</row>'; $r++;
    }
    $dataAkhir = $r - 1;
    if (!$sh['baris']) {
        $x .= '<row r="5">' . xl_teks('A5', 'Data tidak ditemukan.', 2) . '</row>'; $r++;
    }
    if (!empty($sh['foot'])) {
        $x .= '<row r="' . $r . '">';
        foreach ($kolom as $i => $k) {
            $ref = xl_huruf($i) . $r; $v = $sh['foot'][$i] ?? '';
            $g = xl_gaya_sel($k['t'], true);
            $x .= in_array($k['t'], ['int', 'rp'], true) && $v !== '' ? xl_angka($ref, $v, $g) : xl_teks($ref, $v, $g);
        }
        $x .= '</row>'; $r++;
    }
    $cols = '';
    foreach ($lebar as $i => $w) $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
    $filter = $sh['baris'] ? 'A4:' . $terakhir . $dataAkhir : null;

    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:' . $terakhir . ($r - 1) . '"/>'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/>'
        . '<selection pane="bottomLeft" activeCell="A5" sqref="A5"/></sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/>'
        . '<cols>' . $cols . '</cols><sheetData>' . $x . '</sheetData>'
        . ($filter ? '<autoFilter ref="' . $filter . '"/>' : '')
        . '<pageMargins left="0.5" right="0.5" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
        . '<pageSetup paperSize="9" orientation="' . ($nk > 5 ? 'landscape' : 'portrait') . '" fitToWidth="1" fitToHeight="0"/></worksheet>';
    return [$xml, $filter];
}

/* Membuat file .xlsx sementara, mengembalikan path-nya */
function xlsx_buat(array $doc): string {
    if (!class_exists('ZipArchive'))
        gagal('Ekstensi PHP "zip" belum aktif. Buka php.ini di XAMPP, hapus tanda ; pada baris extension=zip, lalu restart Apache.', 500);

    $dipakai = []; $sheets = [];
    $sheets[] = ['nama' => xl_nama_sheet('Ringkasan', $dipakai), 'xml' => xl_sheet_ringkasan($doc), 'filter' => null];
    foreach ($doc['sheets'] as $sh) {
        $nama = xl_nama_sheet($sh['nama'], $dipakai);
        [$xml, $filter] = xl_sheet_tabel($doc, $sh, $nama);
        $sheets[] = ['nama' => $nama, 'xml' => $xml, 'filter' => $filter];
    }

    $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView activeTab="0"/></bookViews><sheets>';
    $rel = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $nama = '';
    foreach ($sheets as $i => $s) {
        $n = $i + 1;
        $ct  .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $wb  .= '<sheet name="' . xl_esc($s['nama']) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
        $rel .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
        if ($s['filter']) {
            $abs = preg_replace('/([A-Z]+)(\d+)/', '\$$1\$$2', $s['filter']);
            $nama .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $i . '" hidden="1">\'' . str_replace("'", "''", xl_esc($s['nama'])) . '\'!' . $abs . '</definedName>';
        }
    }
    $ct  .= '</Types>';
    $wb  .= '</sheets>' . ($nama ? '<definedNames>' . $nama . '</definedNames>' : '') . '</workbook>';
    $rel .= '<Relationship Id="rId' . (count($sheets) + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    $rootRel = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';

    $tmp = tempnam(sys_get_temp_dir(), 'xls');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) gagal('Gagal membuat file Excel sementara.', 500);
    $zip->addFromString('[Content_Types].xml', $ct);
    $zip->addFromString('_rels/.rels', $rootRel);
    $zip->addFromString('xl/workbook.xml', $wb);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $rel);
    $zip->addFromString('xl/styles.xml', xl_styles());
    foreach ($sheets as $i => $s) $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $s['xml']);
    $zip->close();
    return $tmp;
}
