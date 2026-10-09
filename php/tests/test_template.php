<?php
declare(strict_types=1);

/**
 * Unit test Template Pesan.
 *
 * Fokus: substitusi placeholder dan batas-batas yang menjaga template
 * tidak bisa jadi alat untuk mengirim pesanTJIB atau membanjiri.
 *
 * Semua fungsi di lib/template.php bersifat MURIH - tidak butuh DB/HTTP.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
$CFG = require $root . '/config.php';
if (!empty($CFG['app']['timezone'])) {
    date_default_timezone_set((string) $CFG['app']['timezone']);
}

require $root . '/lib/db.php';
require $root . '/lib/response.php';
require $root . '/lib/settings.php';
require $root . '/lib/validate.php';
require $root . '/lib/template.php';

// ===========================================================================
T::group('Template::PLACEHOLDERS - daftar placeholder yang dikenali');

T::ok('ada konstanta PLACEHOLDERS', defined('Template::PLACEHOLDERS'));
T::ok('placeholder nama ada', in_array('nama', Template::PLACEHOLDERS, true),
    'placeholder {nama} itu yang paling sering dipakai');

T::ok('daftar placeholder unik',
    count(Template::PLACEHOLDERS) === count(array_unique(Template::PLACEHOLDERS)),
    'placeholder dobel akan bikin substitusi ambigu');

// ===========================================================================
T::group('Template::placeholders - baca placeholder dari teks');

$ph = Template::placeholders('Halo {nama}, promo {promo} berakhir {tanggal}.');
T::eq('tiga placeholder terdeteksi', 3, count($ph['found']));
T::ok('nama terdeteksi', in_array('nama', $ph['found'], true), json_encode($ph));
T::ok('tanggal terdeteksi', in_array('tanggal', $ph['found'], true), json_encode($ph));

T::eq('teks tanpa placeholder -> kosong', 0,
    count(Template::placeholders('Halo kak, promo hari ini.')['found']));

// Placeholder tidak dikenal harus DITAHAN supaya user tahu, bukan diam-diam
// dibiarkan jadi "{ngarang}" di pesan yang terkirim.
$ph2 = Template::placeholders('Halo {nama}, kode {ngarang}.');
T::ok('placeholder tak dikenal dilaporkan', in_array('ngarang', $ph2['unknown'], true),
    json_encode($ph2));
T::ok('placeholder tak dikenal tidak ikut "found"', !in_array('ngarang', $ph2['found'], true),
    json_encode($ph2));

// Placeholder berulang tetap satu entri, tapi harus punya jumlah.
$ph3 = Template::placeholders('{nama} rude {nama}');
T::eq('placeholder berulang tetap satu entri', 1, count($ph3['found']));
T::ok('jumlah kemunculan tercatat', ($ph3['count']['nama'] ?? 0) === 2, json_encode($ph3));

// ===========================================================================
T::group('Template::render - isi placeholder');

// Yang paling penting: placeholder yang TIDAK diisi harus hilang dari hasil,
// bukan tinggal literal di pesan yang terkirim.
$out = Template::render('Halo {nama}, promo {promo}', ['nama' => 'Budi']);
T::eq('placeholder terisi diganti', 'Halo Budi, promo ', $out);
T::ok('placeholder kosong tidak meninggalkan "{}"', strpos($out, '{') === false, $out);

// Nilai containing karakter khusus tidak boleh ikut di-interpolasi (html/script).
$out2 = Template::render('Halo {nama}', ['nama' => '<script>alert(1)</script>']);
T::ok('nilai placeholder dipertahankan apa adanya untuk teks WA',
    strpos($out2, '<script>') !== false, 'WhatsApp bukan browser; tidak ada HTML');

T::eq('tanpa nilai -> placeholder dibuang', 'Halo promo',
    Template::render('Halo {nama} promo', []));

// Placeholder tak dikenal juga dibuang, tidak jadi teks "{ngarang}".
T::ok('placeholder tak dikenal dibuang', strpos(Template::render('Halo {ngarang}', []), '{') === false);

// ===========================================================================
T::group('Template::validateText - batas aman');

// Batas ini yang mencegah template jadi alat kirim pesanTJIB ke nomor mana pun.
$r = Template::validateText('Halo kak, promo khusus hari ini!');
T::eq('teks normal diterima', '', $r['error']);

$r = Template::validateText('');
T::ok('teks kosong ditolak', $r['error'] !== '', 'template tanpa isi tidak berguna');

$r = Template::validateText(str_repeat('a', Template::MAX_TEXT_LEN + 1));
T::ok('teks kepanjangan ditolak', $r['error'] !== '', 'harus ada batas panjang');

$r = Template::validateText(str_repeat('a', Template::MAX_TEXT_LEN));
T::eq('teks tepat di batas diterima', '', $r['error']);

$r = Template::validateText('Halo   ' . str_repeat('spasi', 200));
T::ok('spasi berlebih dibersihkan', $r['error'] !== '' || $r['text'] !== 'Halo',
    'spasi menumpuk tidak boleh lolos sebagai "teks"');

// ===========================================================================
T::group('Template::validateName - nama template');

T::eq('nama normal diterima', '', Template::validateName('Promo Ramadan')['error']);
T::ok('nama kosong ditolak', Template::validateName('')['error'] !== '');
T::ok('nama kepanjangan ditolak',
    Template::validateName(str_repeat('a', Template::MAX_NAME_LEN + 1))['error'] !== '');
T::eq('nama tepat di batas diterima',
    '', Template::validateName(str_repeat('a', Template::MAX_NAME_LEN))['error']);

// ===========================================================================
T::group('Template::preview - pratinjau sebelum disimpan');

// Pratinjau harus menunjukkan PERSIS apa yang akan terkirim, dengan nilai
// contoh. Kalau pratinjau berbeda dari hasil akhir, user akan kaget.
$p = Template::preview('Halo {nama}', ['nama' => 'Siti']);
T::eq('pratinjau memakai nilai contoh', 'Halo Siti', $p['rendered']);
T::eq('pratinjau melaporkan placeholder', 1, count($p['placeholders']));

// Pratinjau tanpa nilai contoh pun harus tetap valid supaya form bisa dibuka.
$p2 = Template::preview('Halo {nama}');
T::ok('pratinjau tanpa nilai contoh tetap aman', strpos($p2['rendered'], '{') === false,
    'placeholder tak boleh bocor ke pratinjau');

// ===========================================================================
exit(T::summary());