<?php
/* Cek apakah masih login (dipanggil saat halaman dibuka) */
require 'koneksi.php';
$u = wajib_login();
keluar(['ok' => true, 'pengguna' => $u]);
