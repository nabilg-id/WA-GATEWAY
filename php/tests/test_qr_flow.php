<?php
declare(strict_types=1);

/**
 * Alur QR di halaman Devices:
 *   - polling menggambar QR yang baru datang (tidak perlu tekan Muat ulang)
 *   - poller lama dihentikan saat QR dibuka ulang, dan saat modal ditutup
 *   - error ditampilkan dengan kalimat yang dipahami pengguna non-teknis
 *   - istilah teknis (Node.js, VPS) tidak muncul di teks untuk pengguna
 * Dicek dari sumber JS, karena alurnya butuh browser dan Node.js yang sedang menghasilkan QR.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
$js = (string) file_get_contents($root . '/js/pages/devices.js');

T::group('QR: tampil otomatis lewat polling');
T::ok('polling menggambar QR yang baru datang (ambil(true))', strpos($js, 'return ambil(true);') !== false);
T::ok('polling tidak lagi membuang hasil API (bug lama: return Api.deviceQr saja)', strpos($js, 'return Api.deviceQr(deviceId);') === false);
T::ok('QR baru digambar ulang hanya kalau isinya berubah (tanda qrTerakhir)', strpos($js, 'if (tanda === qrTerakhir) return;') !== false);

T::group('QR: poller dihentikan dengan benar');
T::ok('poller lama dihentikan sebelum QR dibuka ulang', substr_count($js, 'if (qrStop) qrStop();') >= 2);
T::ok('polling berhenti saat modal QR ditutup', strpos($js, "if (!m || !m.classList.contains('open'))") !== false);

T::group('QR: pesan error untuk pengguna awam');
T::ok('error jaringan: tidak bisa terhubung ke server', strpos($js, 'Tidak bisa terhubung ke server') !== false);
T::ok('sesi habis: diminta login ulang', strpos($js, 'Sesi login Anda sudah habis') !== false);
T::ok('403: tidak punya akses, minta pemilik akun', strpos($js, 'Anda tidak punya akses ke device ini') !== false);
T::ok('404: device tidak ditemukan, mungkin sudah dihapus', strpos($js, 'Device tidak ditemukan') !== false);
T::ok('5xx: server bermasalah, coba beberapa saat lagi', strpos($js, 'Server sedang bermasalah') !== false);
T::ok('error saat polling tidak menghapus QR yang sudah tampil', strpos($js, 'if (saatPolling) return;') !== false);

T::group('QR: tanpa istilah teknis di teks pengguna');
T::eq('tidak ada "Node.js" di halaman Devices', false, strpos($js, 'Node.js') !== false);
T::eq('tidak ada "VPS" di halaman Devices', false, strpos($js, 'VPS') !== false);

T::group('QR: status yang dipahami pengguna');
T::ok('status initializing ditampilkan sebagai "Sedang disiapkan", bukan Offline', strpos($js, "r.status === 'initializing') ? 'Sedang disiapkan'") !== false);

T::group('Tombol simpan device dibuka lagi setelah sukses; batas polling admin');
T::ok('form tambah device membuka tombol lagi saat sukses', preg_match("/\.then\(function \(d\) \{\r?\n\s*btn\.disabled = false;/", $js) === 1);
T::ok('form ubah device membuka tombol lagi saat sukses', preg_match("/\.then\(function \(res\) \{\r?\n\s*btn\.disabled = false;/", $js) === 1);
$rl = (string) file_get_contents($root . '/lib/ratelimit.php');
T::ok('batas admin default 240 per menit (60 terlalu rendah untuk polling)', strpos($rl, "'ADMIN_RATE_LIMIT', 240)") !== false);
$sch = (string) file_get_contents($root . '/install/schema.sql');
T::ok('instalasi baru menyimpan ADMIN_RATE_LIMIT = 240', strpos($sch, "('ADMIN_RATE_LIMIT',          '240')") !== false);
$mig = (string) file_get_contents($root . '/install/migrasi-2026-11-semua.sql');
T::ok('migrasi menaikkan ADMIN_RATE_LIMIT dari 60 ke 240 (hanya yang masih default)', strpos($mig, "SET svalue = '240' WHERE skey = 'ADMIN_RATE_LIMIT' AND svalue = '60';") !== false);

exit(T::summary());
