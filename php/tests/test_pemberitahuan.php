<?php
declare(strict_types=1);

/**
 * Kartu pemberitahuan per menu (js/core/pemberitahuan.js).
 *
 * Yang dijaga:
 *   - setiap menu yang terdaftar di router punya teks pemberitahuan
 *   - router memanggilnya setelah mount, dan script dimuat sebelum app.js
 *   - Devices WAJIB: kartunya tidak bisa diabaikan
 *   - menu lain hanya PENGINGAT: muncul lagi setiap masuk menu, tidak memblokir
 *   - kartu tidak pernah mengklik tombol halaman tujuan sendiri; itu yang
 *     dulu membuat modal Buat Device dobel lalu tertutup
 *   - warna memakai token tema (:root), bukan palet sendiri
 *   - Home menyembunyikan ringkasan kalau belum ada device
 *
 * Dicek dari sumber: alurnya butuh browser (lihat pembuktian di CHANGELOG).
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
$pb     = (string) file_get_contents($root . '/js/core/pemberitahuan.js');
$router = (string) file_get_contents($root . '/js/core/router.js');
$appJs  = (string) file_get_contents($root . '/js/app.js');
$html   = (string) file_get_contents($root . '/app.html');
$home   = (string) file_get_contents($root . '/js/pages/home.js');
$css    = (string) file_get_contents($root . '/css/app.css');

/** Buang komentar JS supaya pencarian tidak tertipu komentar yang menjelaskan larangan. */
function pb_tanpa_komentar(string $js): string
{
    $js = (string) preg_replace('~/\*.*?\*/~s', '', $js);
    return (string) preg_replace('~^\s*//.*$~m', '', $js);
}

$kode = pb_tanpa_komentar($pb);

T::group('Pemberitahuan: setiap menu punya teks');
preg_match_all("/Router\.register\('([^']+)'/", $appJs, $m);
$rute = $m[1];
T::ok('ada menu yang terdaftar di router', count($rute) >= 10, 'jumlah=' . count($rute));
foreach ($rute as $r) {
    T::ok("menu $r punya pemberitahuan", strpos($pb, "'$r': {") !== false);
}

T::group('Pemberitahuan: dipanggil router dan dimuat sebelum app.js');
T::ok('router memanggil tampilkanPemberitahuan setelah mount',
    strpos($router, 'window.tampilkanPemberitahuan(activePath, {') !== false);
T::ok('router meneruskan tab dan aksi dari hash',
    strpos($router, "tab: Router.query('tab')") !== false
    && strpos($router, "aksi: Router.query('aksi')") !== false);
T::ok('pemanggilan ada setelah Router.cleanup = result.mount',
    strpos($router, 'window.tampilkanPemberitahuan(activePath') > strpos($router, 'Router.cleanup = result.mount('));
T::ok('pemberitahuan.js dimuat sebelum js/app.js',
    strpos($html, 'js/core/pemberitahuan.js') !== false
    && strpos($html, 'js/core/pemberitahuan.js') < strpos($html, 'src="js/app.js"'));

T::group('Pemberitahuan: Devices wajib, menu lain pengingat');
T::ok('Devices diberi tanda wajib', strpos($pb, "'/devices': {") !== false
    && preg_match("~'/devices': \{[^}]*wajib: true~s", $pb) === 1);
T::ok('Home TIDAK diwajibkan (boleh dilewati, karena peringatannya sudah di Devices)',
    preg_match("~'/home': \{[^}]*wajib~s", $pb) === 0);
T::ok('kartu wajib tidak bisa ditutup lewat overlay atau Escape',
    strpos($kode, "if (info.wajib && !dariKartu) return;") !== false
    && strpos($kode, "if (ov.getAttribute('data-wajib') === '1') return;") !== false);
T::ok('kartu wajib tidak memasang tombol X',
    strpos($kode, "if (wajib) {") !== false
    && strpos($kode, "class: 'pb-label-wajib'") !== false);
T::ok('kartu wajib selalu punya jalan keluar (tombol Nanti saja)',
    strpos($kode, "wajib ? 'Nanti saja' : 'Mengerti'") !== false);

T::group('Pemberitahuan: muncul lagi tiap masuk menu, kecuali wajib yang sudah beres');
T::ok('pengingat memakai penanda per kunjungan (bukan per sesi)',
    strpos($kode, 'sessionStorage.removeItem(PB_KUNCI') !== false
    && strpos($kode, 'pbLupakan(path)') !== false);
T::ok('tidak lagi menyimpan penanda sekali-sesi untuk semua menu',
    strpos($kode, "'wagw-pb:' + path") === false);
T::ok('Devices yang sudah punya device tidak diulang-ulang',
    strpos($kode, 'if (info.wajib && pbPunyaDevice()) pbTandai(path);') !== false
    && strpos($kode, 'PB_KUNCI + path') !== false);
T::ok('kartu Devices minggir kalau device sudah ada dan tidak ada tab/aksi diminta',
    strpos($kode, "if (path === '/devices' && pbPunyaDevice() && !tab && !aksi) return;") !== false);
T::ok('menu yang sudah ada pesan/data tidak memunculkan pemberitahuan',
    strpos($kode, 'const sudahAdaData = await pbMenuSudahAdaData(path);') !== false
    && strpos($kode, 'if (sudahAdaData) return;') !== false);

T::group('Pemberitahuan: tanpa klik sintetis, aksi berjalan sekali');
T::ok('memakai Router.resolve, bukan mengklik tombol halaman',
    strpos($kode, 'Router.resolve()') !== false);
T::ok('permintaan tab/aksi di hash hanya dipakai sekali (aman saat kedua render)',
    strpos($kode, "const kunci = 'wagw-pb-aksi:'") !== false);
T::ok('kartu ditutup di langkah berikutnya supaya klik tombol ini tetap sah',
    strpos($kode, 'function pbLakukan(fn)') !== false);

T::group('Pemberitahuan: tidak mengklik tombol halaman sendiri (penyebab modal dobel)');
T::ok('tidak ada click() otomatis lewat pencarian tombol di halaman',
    strpos($kode, 'tombol.click()') === false
    && strpos($kode, "document.querySelectorAll('button')") === false);
T::ok('tombol aksi hanya berpindah menu lewat hash',
    strpos($kode, "window.location.hash = tujuan") !== false);
T::ok('tidak ada lagi tombol yang mencari dan mengklik tombol Buat Device',
    strpos($kode, "klik: 'Buat Device'") === false
    && strpos($kode, 'klik:') === false);
T::group('Modal Tambah Device: sederhana tanpa tab nomor yang sudah ada');
T::ok('tidak ada tab di #modalAddDevice', strpos($html, 'data-device-tab=') === false);
T::ok('input device_code dan device_id di-hidden',
    strpos($html, 'id="mAdCode"') !== false
    && preg_match('~<input[^>]*type="hidden"[^>]*id="mAdCode"~', $html) === 1
    && preg_match('~<input[^>]*type="hidden"[^>]*id="mAdId"~', $html) === 1);

T::group('Pemberitahuan: warna memakai token tema');
T::ok('tidak ada palet sendiri (--pb-*)', strpos($css, '--pb-') === false);
T::ok('kartu memakai permukaan dan teks aplikasi',
    strpos($css, '.pb-kartu {') !== false
    && preg_match('~\.pb-kartu \{[^}]*background: var\(--bg-2\)~s', $css) === 1
    && preg_match('~\.pb-kartu \{[^}]*color: var\(--text\)~s', $css) === 1);
T::ok('tombol utama memakai warna aksen aplikasi',
    preg_match('~\.pb-aksi \{[^}]*background: var\(--accent\)~s', $css) === 1);

T::group('Home: ringkasan disembunyikan kalau belum ada device');
T::ok('Home memeriksa WagwStore.devices', strpos($home, 'WagwStore.devices || []).length > 0') !== false);
T::ok('Home menampilkan ajakan membuat device saat belum ada', strpos($home, "'Belum ada device'") !== false);

exit(T::summary());
