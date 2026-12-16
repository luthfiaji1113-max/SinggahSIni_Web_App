<?php
require 'koneksi.php';
$_SESSION = [];
session_destroy();
keluar(['ok' => true]);
