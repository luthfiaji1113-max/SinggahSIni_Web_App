<?php
/* =====================================================================
   ekspor_pdf.php - TAMBAHAN BARU (tidak mengubah file lama).
   Membuat file PDF murni dengan PHP (font bawaan Helvetica), tanpa
   library tambahan / Composer. Di-include oleh ekspor.php.
   Menerima struktur $doc yang sama dengan ekspor_xlsx.php.
   ===================================================================== */

class PdfLaporan {
    /* lebar huruf Helvetica (per 1000 em) untuk karakter ASCII 32..126 */
    const REG  = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
    const BOLD = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];

    private $W; private $H; private $m = 36;
    private $pages = []; private $c = ''; private $y;
    private $judul; private $meta;

    function __construct(bool $landscape, string $judul, string $meta) {
        $this->W = $landscape ? 841.89 : 595.28;
        $this->H = $landscape ? 595.28 : 841.89;
        $this->judul = $judul; $this->meta = $meta;
        $this->y = $this->m;
    }
    static function enc(string $s): string {
        $s = preg_replace('/[\x00-\x1F]/', ' ', $s);
        if (function_exists('iconv')) {
            $r = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
            if ($r !== false) return $r;
        }
        return preg_replace('/[^\x20-\x7E]/', '?', $s);
    }
    private function n($v): string { return number_format($v, 2, '.', ''); }
    private function esc(string $s): string { return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s); }
    private function warna(array $c): string { return $this->n($c[0] / 255) . ' ' . $this->n($c[1] / 255) . ' ' . $this->n($c[2] / 255); }

    function lebar(string $s, bool $bold, float $size): float {      // $s sudah ter-encode
        $t = $bold ? self::BOLD : self::REG; $w = 0;
        for ($i = 0, $l = strlen($s); $i < $l; $i++) { $o = ord($s[$i]); $w += ($o >= 32 && $o <= 126) ? $t[$o - 32] : 556; }
        return $w * $size / 1000;
    }
    function bungkus(string $s, bool $bold, float $size, float $maks): array {
        $out = [];
        foreach (explode("\n", $s) as $para) {
            $baris = '';
            foreach (explode(' ', $para) as $kata) {
                while ($this->lebar($kata, $bold, $size) > $maks && strlen($kata) > 1) {   // kata terlalu panjang
                    $p = strlen($kata) - 1;
                    while ($p > 1 && $this->lebar(substr($kata, 0, $p), $bold, $size) > $maks) $p--;
                    if ($baris !== '') { $out[] = $baris; $baris = ''; }
                    $out[] = substr($kata, 0, $p); $kata = substr($kata, $p);
                }
                $coba = $baris === '' ? $kata : $baris . ' ' . $kata;
                if ($baris !== '' && $this->lebar($coba, $bold, $size) > $maks) { $out[] = $baris; $baris = $kata; }
                else $baris = $coba;
            }
            $out[] = $baris;
        }
        return $out;
    }

    /* ---------- primitif gambar ($yt = koordinat dari atas halaman) ---------- */
    private function kotak(float $x, float $yt, float $w, float $h, ?array $isi, ?array $garis = null): void {
        $Y = $this->H - $yt - $h; $op = '';
        if ($isi)  $op .= $this->warna($isi) . ' rg ';
        if ($garis) $op .= $this->warna($garis) . ' RG 0.5 w ';
        $this->c .= $op . $this->n($x) . ' ' . $this->n($Y) . ' ' . $this->n($w) . ' ' . $this->n($h) . ' re ' . ($isi && $garis ? 'B' : ($isi ? 'f' : 'S')) . "\n";
    }
    private function garis(float $x1, float $yt, float $x2, array $warna, float $tebal = 0.5): void {
        $Y = $this->H - $yt;
        $this->c .= $this->warna($warna) . ' RG ' . $this->n($tebal) . ' w ' . $this->n($x1) . ' ' . $this->n($Y) . ' m ' . $this->n($x2) . ' ' . $this->n($Y) . " l S\n";
    }
    /* teks dengan baseline di $yt; $rata: l/r/c dalam kotak [x, x+w] */
    private function teks(string $s, float $x, float $yt, float $w, string $rata, bool $bold, float $size, array $warna): void {
        if ($s === '') return;
        $tw = $this->lebar($s, $bold, $size);
        $px = $rata === 'r' ? $x + $w - $tw : ($rata === 'c' ? $x + ($w - $tw) / 2 : $x);
        $this->c .= 'BT /F' . ($bold ? 2 : 1) . ' ' . $this->n($size) . ' Tf ' . $this->warna($warna) . ' rg '
                  . $this->n($px) . ' ' . $this->n($this->H - $yt) . ' Td (' . $this->esc($s) . ") Tj ET\n";
    }

    /* ---------- halaman ---------- */
    private function halamanBaru(bool $pertama = false): void {
        if ($this->c !== '' || $this->pages) $this->pages[] = $this->c;
        $this->c = ''; $this->y = $this->m;
        if (!$pertama) {   // kepala kecil di halaman lanjutan
            $this->teks(self::enc('SinggahSini - ' . $this->judul), $this->m, $this->y + 8, $this->W - 2 * $this->m, 'l', true, 8, [74, 50, 40]);
            $this->garis($this->m, $this->y + 13, $this->W - $this->m, [191, 179, 170]);
            $this->y += 26;
        }
    }
    private function batas(): float { return $this->H - $this->m - 16; }
    private function pastikan(float $tinggi): void { if ($this->y + $tinggi > $this->batas()) $this->halamanBaru(); }

    function kepala(string $judul, string $sub): void {
        $this->halamanBaru(true);
        $lb = $this->W - 2 * $this->m;
        $this->kotak($this->m, $this->y, $lb, 4, [74, 50, 40]);
        $this->y += 22;
        $this->teks('SINGGAHSINI - KANTIN & MAKANAN RUMAHAN', $this->m, $this->y, $lb, 'l', true, 8, [120, 100, 90]);
        $this->y += 22;
        $this->teks(self::enc($judul), $this->m, $this->y, $lb, 'l', true, 18, [74, 50, 40]);
        $this->y += 15;
        $this->teks(self::enc($sub), $this->m, $this->y, $lb, 'l', false, 10, [60, 60, 60]);
        $this->y += 13;
        $this->teks(self::enc($this->meta), $this->m, $this->y, $lb, 'l', false, 8, [130, 130, 130]);
        $this->y += 18;
    }

    /* kartu ringkasan: $kv = [[label, nilai, tipe], ...] */
    function ringkasan(array $kv): void {
        if (!$kv) return;
        $lb = $this->W - 2 * $this->m; $per = min(4, count($kv)); $gap = 10;
        $lk = ($lb - $gap * ($per - 1)) / $per; $i = 0;
        foreach ($kv as [$label, $nilai, $tipe]) {
            if ($i % $per === 0) { $this->pastikan(50); if ($i) $this->y += 8; }
            $x = $this->m + ($i % $per) * ($lk + $gap);
            $this->kotak($x, $this->y, $lk, 42, [250, 247, 244], [220, 210, 202]);
            $this->teks(self::enc($label), $x + 8, $this->y + 15, $lk - 16, 'l', false, 8, [120, 110, 105]);
            $v = $tipe === 'rp' ? 'Rp' . number_format((float)$nilai, 0, ',', '.') : ($tipe === 'int' ? number_format((float)$nilai, 0, ',', '.') : (string)$nilai);
            $this->teks(self::enc($v), $x + 8, $this->y + 32, $lk - 16, 'l', true, 12, [74, 50, 40]);
            $i++;
            if ($i % $per === 0 || $i === count($kv)) $this->y += 42;
        }
        $this->y += 18;
    }

    private function fmt($v, string $t): string {
        if ($v === '' || $v === null) return '';
        if ($t === 'rp')  return 'Rp' . number_format((float)$v, 0, ',', '.');
        if ($t === 'int') return number_format((float)$v, 0, ',', '.');
        return (string)$v;
    }

    function tabel(string $judul, array $kolom, array $baris, ?array $foot): void {
        $lb = $this->W - 2 * $this->m; $pad = 4; $fs = 8.5; $lh = 11;
        $sw = array_sum(array_column($kolom, 'w')); $lk = [];
        foreach ($kolom as $i => $k) $lk[$i] = $k['w'] / $sw * $lb;
        $rata = fn($t) => in_array($t, ['rp', 'int'], true) ? 'r' : (in_array($t, ['no', 'tengah'], true) ? 'c' : 'l');

        $this->pastikan(80);
        $this->teks(self::enc($judul), $this->m, $this->y + 10, $lb, 'l', true, 11, [74, 50, 40]);
        $this->y += 20;

        $header = function () use ($kolom, $lk, $pad, $fs, $lh, $rata) {
            $baris = []; $maks = 1;
            foreach ($kolom as $i => $k) { $b = $this->bungkus(self::enc($k['l']), true, $fs, $lk[$i] - 2 * $pad); $baris[$i] = $b; $maks = max($maks, count($b)); }
            $h = $maks * $lh + 2 * $pad; $x = $this->m;
            $this->kotak($x, $this->y, array_sum($lk), $h, [74, 50, 40]);
            foreach ($kolom as $i => $k) {
                foreach ($baris[$i] as $j => $ln) $this->teks($ln, $x + $pad, $this->y + $pad + 8 + $j * $lh, $lk[$i] - 2 * $pad, 'c', true, $fs, [255, 255, 255]);
                $x += $lk[$i];
            }
            $this->y += $h;
        };
        $header();

        $gambarBaris = function (array $br, bool $zebra, bool $tebal) use ($kolom, $lk, $pad, $fs, $lh, $rata, $lb, $header) {
            $sel = []; $maks = 1;
            foreach ($kolom as $i => $k) {
                $s = self::enc($this->fmt($br[$i] ?? '', $k['t']));
                $sel[$i] = $k['t'] === 'teks' ? $this->bungkus($s, $tebal, $fs, $lk[$i] - 2 * $pad) : [$s];
                $maks = max($maks, count($sel[$i]));
            }
            $h = $maks * $lh + 2 * $pad;
            if ($this->y + $h > $this->batas()) { $this->halamanBaru(); $header(); }
            if ($tebal) $this->kotak($this->m, $this->y, $lb, $h, [243, 237, 232]);
            elseif ($zebra) $this->kotak($this->m, $this->y, $lb, $h, [250, 247, 244]);
            $x = $this->m;
            foreach ($kolom as $i => $k) {
                foreach ($sel[$i] as $j => $ln) $this->teks($ln, $x + $pad, $this->y + $pad + 8 + $j * $lh, $lk[$i] - 2 * $pad, $rata($k['t']), $tebal, $fs, [40, 40, 40]);
                $x += $lk[$i];
            }
            $this->y += $h;
            $this->garis($this->m, $this->y, $this->m + $lb, $tebal ? [74, 50, 40] : [220, 210, 202]);
        };

        if (!$baris) {
            $this->kotak($this->m, $this->y, $lb, 24, null, [220, 210, 202]);
            $this->teks('Data tidak ditemukan.', $this->m, $this->y + 15, $lb, 'c', false, 9, [120, 120, 120]);
            $this->y += 24;
        }
        foreach ($baris as $n => $br) $gambarBaris($br, $n % 2 === 1, false);
        if ($foot) $gambarBaris($foot, false, true);
        $this->y += 18;
    }

    function hasil(): string {
        $this->pages[] = $this->c; $this->c = '';
        $jml = count($this->pages);
        foreach ($this->pages as $i => $isi) {
            $this->c = '';
            $this->garis($this->m, $this->H - $this->m + 2, $this->W - $this->m, [220, 210, 202]);
            $this->teks('SinggahSini', $this->m, $this->H - $this->m + 14, 200, 'l', false, 8, [130, 130, 130]);
            $this->teks('Halaman ' . ($i + 1) . ' dari ' . $jml, $this->W - $this->m - 200, $this->H - $this->m + 14, 200, 'r', false, 8, [130, 130, 130]);
            $this->pages[$i] = $isi . $this->c;
        }
        $o = [];
        $o[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        for ($i = 0; $i < $jml; $i++) $kids[] = (6 + 2 * $i) . ' 0 R';
        $o[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $jml . ' >>';
        $o[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $o[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $o[5] = '<< /Title (' . $this->esc(preg_replace('/[^\x20-\x7E]/', '', self::enc($this->judul))) . ') /Producer (SinggahSini) >>';
        foreach ($this->pages as $i => $isi) {
            $o[6 + 2 * $i] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $this->n($this->W) . ' ' . $this->n($this->H)
                . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . (7 + 2 * $i) . ' 0 R >>';
            $o[7 + 2 * $i] = '<< /Length ' . strlen($isi) . " >>\nstream\n" . $isi . "endstream";
        }
        $pdf = "%PDF-1.4\n"; $off = [];
        foreach ($o as $id => $isi) { $off[$id] = strlen($pdf); $pdf .= $id . " 0 obj\n" . $isi . "\nendobj\n"; }
        $xref = strlen($pdf); $tot = count($o) + 1;
        $pdf .= "xref\n0 $tot\n0000000000 65535 f \n";
        foreach ($off as $p) $pdf .= sprintf("%010d 00000 n \n", $p);
        return $pdf . "trailer\n<< /Size $tot /Root 1 0 R /Info 5 0 R >>\nstartxref\n$xref\n%%EOF";
    }
}

function pdf_buat(array $doc): string {
    $lebarMaks = 0;
    foreach ($doc['sheets'] as $sh) $lebarMaks = max($lebarMaks, count($sh['kolom']));
    $p = new PdfLaporan($lebarMaks > 5, $doc['judul'], $doc['meta']);
    $p->kepala($doc['judul'], $doc['sub']);
    $p->ringkasan($doc['kv']);
    foreach ($doc['sheets'] as $sh) $p->tabel($sh['judul'], $sh['kolom'], $sh['baris'], $sh['foot'] ?? null);
    return $p->hasil();
}
