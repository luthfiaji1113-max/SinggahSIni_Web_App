<?php
/* Login: tabel PENGGUNA (hanya 2 akun: kasir_admin & pemilik) */
require 'koneksi.php';
$in = input();
$username = trim($in['username'] ?? '');
$password = (string)($in['password'] ?? '');
if ($username === '' || $password === '') gagal('Username dan password wajib diisi.');

$baris = ambil_semua($koneksi,
    "SELECT id_pengguna, nama_lengkap, username, password, peran FROM pengguna WHERE username = ?",
    's', [$username]);

if (!$baris || !password_verify($password, $baris[0]['password']))
    gagal('Username atau password salah.', 401);

$u = $baris[0];
session_regenerate_id(true);
$_SESSION['pengguna'] = ['id' => (int)$u['id_pengguna'], 'nama' => $u['nama_lengkap'],
                         'username' => $u['username'], 'peran' => $u['peran']];
keluar(['ok' => true, 'pengguna' => $_SESSION['pengguna']]);
