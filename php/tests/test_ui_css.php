<?php
declare(strict_types=1);

/**
 * Test aturan tampilan dasar di css/app.css:
 *   - tidak ada teks di bawah 12px (badge dan label pun harus terbaca)
 *   - di layar sentuh (pointer: coarse), tombol dan item navigasi minimal 44px
 * Keduanya dicek dari sumber CSS, jadi regresi terlihat tanpa membuka browser.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
$css = (string) file_get_contents($root . '/css/app.css');

T::group('Aturan tampilan dasar (css/app.css)');

preg_match_all('/font-size:\s*([0-9.]+)px/', $css, $m);
$kecil = array_filter($m[1], static function ($v) { return (float) $v < 12; });
T::ok('tidak ada teks di bawah 12px (px)', count($kecil) === 0, 'ketemu: ' . implode(', ', $kecil) . 'px');

preg_match_all('/font-size:\s*([0-9.]+)rem/', $css, $r);
$kecilRem = array_filter($r[1], static function ($v) { return (float) $v * 16 < 12; });
T::ok('tidak ada teks di bawah 12px (rem)', count($kecilRem) === 0, 'ketemu: ' . implode(', ', $kecilRem) . 'rem');

// Blok layar sentuh: ambil isi kurung kurawal penuh setelah @media (pointer: coarse).
$coarse = '';
if (preg_match('/@media \(pointer: coarse\)\s*\{((?:[^{}]|\{[^{}]*\})*)\}/s', $css, $cm)) {
    $coarse = $cm[1];
}
T::ok('ada aturan layar sentuh (pointer: coarse)', $coarse !== '');
T::ok('layar sentuh: tombol minimal 44px', preg_match('/\.btn[^{]*\{[^}]*min-height:\s*44px/s', $coarse) === 1);
T::ok('layar sentuh: item navigasi minimal 44px', preg_match('/\.nav-item[^{]*\{[^}]*min-height:\s*44px/s', $coarse) === 1);

// Modal paket: struktur HTML harus seimbang, dan tombol Paket Tahunan hanya satu.
// (Dulu footer dan tombol duplikat tertinggal di luar modal dan ikut tampil saat di-scroll.)
$appHtml = (string) file_get_contents($root . '/app.html');
T::eq('tombol Paket Tahunan hanya satu', 1, substr_count($appHtml, 'id="btnOrderYearly"'));
T::eq('jumlah <div> pembuka dan penutup seimbang', substr_count($appHtml, '<div'), substr_count($appHtml, '</div>'));
T::ok('footer transaksi ada di dalam modal paket', strpos($appHtml, 'Transaksi aman') !== false && strpos($appHtml, 'Transaksi aman') < strpos($appHtml, '</body>'));

// Aturan modal mobile di bawah 560px: footer tetap berada di dalam modal saat scroll
T::ok('breakpoint mobile modal adalah 560px', strpos($css, '@media (max-width: 560px)') !== false);
T::ok('footer modal di bawah 560px punya safe-area padding', preg_match('/\.modal-foot\s*\{[^}]*env\(safe-area-inset-bottom\)/s', $css) === 1);
T::ok('modal-foot flex tetap terkunci (flex: 0 0 auto)', preg_match('/\.modal-foot\s*\{[^}]*flex:\s*0\s+0\s+auto/s', $css) === 1);
T::ok('modal-body scrollable mandiri (overflow-y: auto)', preg_match('/\.modal-body\s*\{[^}]*overflow-y:\s*auto/s', $css) === 1);

// Warna promo (oranye, kuning, merah) hanya didefinisikan sebagai variabel di :root.
// Kelas memakai var(), jadi tema bisa diganti dari satu tempat (CLAUDE.md: jangan timpa warna per kelas).
T::ok('warna promo tidak ditulis langsung di kelas', substr_count($css, 'rgba(234, 88, 12') === 0
    && substr_count($css, 'rgba(245, 158, 11') === 0 && substr_count($css, 'rgba(239, 68, 68') === 0
    && substr_count($css, '#ea580c') === 1 && substr_count($css, '#f59e0b') === 1);
T::ok('warna promo dipakai lewat var()', strpos($css, 'rgba(var(--promo-rgb)') !== false);

// Tampilan ponsel dan Beranda (blok override di akhir bagian ponsel app.css).
T::group('Tampilan ponsel dan Beranda');
T::ok('banner promo di ponsel ditumpuk (flex-direction: column)', preg_match('/@media \(max-width: 560px\)\s*\{[^@]*\.demo-banner-box\s*\{[^}]*flex-direction:\s*column/s', $css) === 1);
T::ok('Beranda 3 kolom: kartu terakhir yang sendirian dibentangkan penuh', strpos($css, '.grid-2.home-grid > :last-child:nth-child(3n + 1)') !== false);
T::ok('Beranda 2 kolom (tablet): kartu terakhir ganjil dibentangkan penuh', strpos($css, '.grid-2.home-grid > :last-child:nth-child(odd)') !== false);
T::ok('toolbar ponsel tidak melebarkan judul kartu Beranda', strpos($css, '.home-card .card-tools { display: flex') !== false);
T::ok('tanggal Dari/Sampai di ponsel satu baris penuh', strpos($css, '.card-tools > .date-filter { grid-column: 1 / -1; }') !== false);

T::ok('grid pengaturan 4 kolom di layar lebar, kartu terakhir sendirian dibentangkan', strpos($css, '.setting-grid > :last-child:nth-child(4n + 1) { grid-column: 1 / -1; }') !== false);
T::ok('breakpoint Beranda 3 kolom mulai 1320px (judul kartu tidak terpotong di 1280px)', strpos($css, '@media (min-width: 1320px) {') !== false && strpos($css, '@media (min-width: 900px)') === false);

// Strip promo di atas header: judul dan satu tombol, tanpa deskripsi ganda (penjelasan ada di modal paket).
T::group('Strip promo di atas header');
T::ok('strip promo ada di atas header (di dalam .main, sebelum header)', strpos($appHtml, '<div class="main">') < strpos($appHtml, 'id="demoAlertBanner"') && strpos($appHtml, 'id="demoAlertBanner"') < strpos($appHtml, '<header class="main-head">'));
T::ok('deskripsi ganda promo tidak lagi ada di strip', strpos($appHtml, 'demo-banner-desc') === false);
T::ok('tombol strip memakai variabel tema (terang: charcoal, gelap: emas)', strpos($css, '.demo-banner-box .btn-banner-upgrade {') !== false && strpos($css, 'background: var(--strip-cta-bg);') !== false);
T::ok('mode gelap punya variabel strip sendiri (:root[data-theme="dark"])', strpos($css, ':root[data-theme="dark"] {') !== false && strpos($css, '--strip-bg:') !== false);
T::ok('tombol Upgrade di header sudah dihapus (markup dan JS)', strpos($appHtml . file_get_contents($root . '/js/app.js'), 'btnHeaderUpgrade') === false);

T::group('Form masuk dan daftar: ikon kalender, tombol mata, peran di Pengaturan');
$indexHtml = (string) file_get_contents($root . '/index.html');
$pengJsUi = (string) file_get_contents($root . '/js/pages/pengaturan.js');
T::ok('ikon kalender di form daftar dibuat jelas (opacity 1)', strpos($indexHtml, 'input[type="date"]::-webkit-calendar-picker-indicator {') !== false && strpos($indexHtml, 'opacity: 1;') !== false);
T::eq('tiga kolom password punya tombol mata', 3, substr_count($indexHtml, 'class="pw-eye"'));
T::ok('tombol mata mengganti tipe input antara password dan text', strpos($indexHtml, "input.type = tampil ? 'text' : 'password';") !== false);
T::ok('peran di Pengaturan hanya untuk superadmin', strpos($pengJsUi, "me.role === 'superadmin' ? el('div', { class: 'kv' }, [") !== false && strpos($pengJsUi, "text: 'Peran'") !== false);

T::group('Tombol Google di mode gelap');
$indexGsi = (string) file_get_contents($root . '/index.html');
T::ok('tombol Google selalu varian terang (outline), tidak ada filled_black', strpos($indexGsi, "var theme = 'outline';") !== false && strpos($indexGsi, 'filled_black') === false);

exit(T::summary());
