<?php
/* =====================================================================
   koneksi.php - koneksi ke database apk_singgahsini + fungsi bantu.
   Di-include oleh semua file API. TIDAK boleh echo teks biasa karena
   semua respon API berbentuk JSON.
   ===================================================================== */
date_default_timezone_set('Asia/Jakarta');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
header('Content-Type: application/json; charset=utf-8');
session_start();

$host = "localhost";
$user = "root";
$pass = "";
$db   = "apk_singgahsini";

try {
    $koneksi = new mysqli($host, $user, $pass, $db);
    $koneksi->set_charset('utf8mb4');
    $koneksi->query("SET time_zone = '+07:00'");
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'pesan' => 'Koneksi ke database gagal. Pastikan MySQL XAMPP menyala dan database sudah diimpor.']);
    exit;
}

function keluar($data, $kode = 200) {
    http_response_code($kode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function gagal($pesan, $kode = 400) { keluar(['ok' => false, 'pesan' => $pesan], $kode); }

// Isi body JSON yang dikirim frontend
function input() {
    static $b = null;
    if ($b === null) $b = json_decode(file_get_contents('php://input'), true) ?: [];
    return $b;
}

// Cek login + hak akses. $peran = daftar peran yang boleh (kosong = semua yang login)
function wajib_login(array $peran = []) {
    if (empty($_SESSION['pengguna'])) gagal('Sesi habis, silakan login kembali.', 401);
    if ($peran && !in_array($_SESSION['pengguna']['peran'], $peran, true))
        gagal('Anda tidak memiliki akses ke fitur ini.', 403);
    return $_SESSION['pengguna'];
}

// Ambil semua baris hasil query (prepared statement)
function ambil_semua(mysqli $k, string $sql, string $tipe = '', array $param = []) {
    $st = $k->prepare($sql);
    if ($tipe !== '') $st->bind_param($tipe, ...$param);
    $st->execute();
    $hasil = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $hasil;
}

// Nomor transaksi berikutnya hari ini, format TRX-DDMMYY-001
function nomor_berikut(mysqli $k) {
    $r = $k->query("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(no_transaksi,'-',-1) AS UNSIGNED)),0)+1 AS n
                    FROM penjualan WHERE DATE(tanggal) = CURDATE()")->fetch_assoc();
    return 'TRX-' . date('dmy') . '-' . str_pad($r['n'], 3, '0', STR_PAD_LEFT);
}

// Panjang teks (aman walau ekstensi mbstring belum aktif)
function panjang($s) { return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s); }
