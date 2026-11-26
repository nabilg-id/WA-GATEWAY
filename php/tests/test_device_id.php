<?php
declare(strict_types=1);

/**
 * Unit test Device ID yang bisa dipindah antar program.
 *
 * Latar: saat pindah ke program baru, `devices.id` yang di sana dibuat
 * otomatis oleh AUTO_INCREMENT dan Almost pasti berbeda. Operator ingin
 * menyalin id dari program lama supaya identitas device ikut terbawa.
 *
 * Fokus test ini: validasi id. Aturan yang diuji di sini yang menjaga
 *   - id harus bilangan bulat positif (0 / negatif ditolak)
 *   - id yang sudah dipakai device lain DITOLAK dengan pesan jelas
 *   - id tidak boleh sama dengan yang sekarang (perubahan kosong)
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
require $root . '/lib/ratelimit.php';
require $root . '/lib/validate.php';
require $root . '/lib/device_id.php';
require $root . '/lib/repository.php';

// ===========================================================================
T::group('DeviceId::normalize - id harus bilangan bulat positif');

// Bentuk yang dipakai operator: sengaja diketik, bisa string dari form.
foreach ([
    ['42', 42], ['7', 7], ['  9  ', 9], [123, 123], ['1', 1],
] as [$input, $expected]) {
    T::eq('id ' . var_export($input, true) . ' diterima',
        $expected, DeviceId::normalize($input));
}

foreach (['', 'abc', '0', '-1', '3.5', '1e3x', null, [], '1 2'] as $bad) {
    T::ok('id ' . var_export($bad, true) . ' ditolak',
        DeviceId::normalize($bad) === null,
        'dapat ' . var_export(DeviceId::normalize($bad), true));
}

// Batas atas: kolom devices.id INT UNSIGNED (maks 4294967295).
T::ok('id melebihi batas kolom ditolak',
    DeviceId::normalize('9999999999') === null,
    'INT UNSIGNED maksimal 4294967295');
T::eq('id tepat di batas kolom diterima',
    4294967295, DeviceId::normalize('4294967295'));

// Batas bawah untuk id yang disalin: 1.
T::ok('id 0 ditolak', DeviceId::normalize('0') === null);

// ===========================================================================
T::group('DeviceId::describe - pesan error yang bisa dibaca');

$r = DeviceId::normalize('abc');
T::ok('id bukan angka ditolak', $r === null,
    'dapat ' . var_export($r, true));

// Pesan bentrok menyebut nomor yang bentrok. Dua pesan ini yang menjaga
    // supaya operator tidak menebak: "sudah dipakai" tanpa angka membuat
    // dia memeriksa ulang seluruh daftar device.
$m = DeviceId::conflictMessage(20, 7);
T::ok('pesan bentrok menyebut id yang diminta', strpos($m, '20') !== false, $m);
T::ok('pesan bentrok menyebut id yang sudah menempati', strpos($m, '7') !== false, $m);
T::ok('pesan bentrok menyebut device lain', strpos($m, 'device lain') !== false, $m);

$m1 = DeviceId::conflictMessage(20, 20);
T::ok('bentrok dengan nomor sama tetap menyebut nomor', strpos($m1, '20') !== false, $m1);
T::ok('bentrok dengan nomor yang sama tidak diulang dua kali',
    substr_count($m1, '20') === 1, $m1);

$m2 = DeviceId::conflictMessage(20, 7);
T::ok('bentrok dengan nomor berbeda menyebut keduanya', substr_count($m2, '20') === 1
    && strpos($m2, '7') !== false, $m2);

$m2 = DeviceId::sameMessage(20);
T::ok('pesan "sama" menyebut id', strpos($m2, '20') !== false, $m2);

// ===========================================================================
T::group('Integrasi DB - device_id yang bisa diubah');

if (!TestDb::available()) {
    T::skip('device id', 'koneksi MySQL gagal');
} else {
    Db::connect($CFG['db']);
    $pdo = TestDb::pdo();

    $found = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    T::ok('tabel devices ada', in_array('devices', $found, true));
    T::ok('tabel messages ada', in_array('messages', $found, true));
    T::ok('tabel auto_replies ada', in_array('auto_replies', $found, true));

    // ---- FK harus mengizinkan UPDATE (kalau tidak, ubah id ditolak) -----
    $rules = $pdo->query(
        "SELECT TABLE_NAME, UPDATE_RULE
           FROM information_schema.REFERENTIAL_CONSTRAINTS
          WHERE CONSTRAINT_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'devices'"
    )->fetchAll(PDO::FETCH_ASSOC);

    T::ok('ada tabel yang mengaitkan ke devices', count($rules) > 0, json_encode($rules));
    $notCascade = [];
    foreach ($rules as $r) {
        if (strtoupper((string) $r['UPDATE_RULE']) !== 'CASCADE') {
            $notCascade[] = $r['TABLE_NAME'] . '.' . $r['UPDATE_RULE'];
        }
    }
    T::eq('semua FK ke devices memakai ON UPDATE CASCADE',
        [], $notCascade,
        'FK RESTRICT akan membuat update devices.id gagal');

    // ---- AUTO_INCREMENT harus tetap ada ----
    $ddl = (string) $pdo->query('SHOW CREATE TABLE devices')->fetch(PDO::FETCH_NUM)[1];
    T::ok('devices.id tetap AUTO_INCREMENT',
        stripos($ddl, 'auto_increment') !== false,
        'device baru harus tetap bisa dibuat tanpa mengisi id');

    // ---- Uji nyata: buat device uji, ubah id-nya, cek rujukan ikut -----
    // ---- Bersihkan sisa run sebelumnya DULU ----
    // Assertion "semua device uji dibersihkan" hanya berguna kalau database
    // benar-benar bersih sebelum suite jalan. Kalau run sebelumnya mati di
    // tengah (misal mutation test yang sengaja merusak FK), sisa baris
    // akan membuat suite berikutnya gagal bukan karena kodenya salah.
    foreach ($pdo->query(
        "SELECT id FROM devices WHERE device_code LIKE 'zz\\_id\\_%'"
    )->fetchAll(PDO::FETCH_COLUMN) as $staleId) {
        $pdo->prepare('DELETE FROM messages WHERE device_id = ?')->execute([$staleId]);
        $pdo->prepare('DELETE FROM auto_replies WHERE device_id = ?')->execute([$staleId]);
        $pdo->prepare('DELETE FROM devices WHERE id = ?')->execute([$staleId]);
    }

    $codeA = 'zz_id_a_' . bin2hex(random_bytes(2));
    $codeB = 'zz_id_b_' . bin2hex(random_bytes(2));

    $idA = Db::insert('devices', [
        'device_code' => $codeA, 'name' => 'Uji ID A',
        'status' => 'connected', 'created_at' => date('Y-m-d H:i:s'),
    ]);
    $idB = Db::insert('devices', [
        'device_code' => $codeB, 'name' => 'Uji ID B',
        'status' => 'connected', 'created_at' => date('Y-m-d H:i:s'),
    ]);
    $oldA = (int) $idA;

    // Pesan yang menunjuk device uji, supaya Cascade bisa dibuktikan.
    $pdo->prepare(
        'INSERT INTO messages (device_id, direction, sender_jid, chat_jid, text,
                               source, status, created_at)
         VALUES (?, "out", "628@s.whatsapp.net", "628@s.whatsapp.net",
                 "uji device id", "manual", "sent", NOW())'
    )->execute([$oldA]);
    $msgId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO auto_replies (device_id, keyword, reply_text, is_active, created_at)
         VALUES (?, ?, ?, 1, NOW())'
    )->execute([$oldA, 'harga', 'ini harga']);
    $replyId = (int) $pdo->lastInsertId();

    // Pindah ke id yang pasti kosong. Device uji B dibuang supaya tidak
    // ikut occupy ruang id, tapi angka 500 di atas oldA selalu lebih besar
    // dari id tertinggi yang mungkin dipakai AUTO_INCREMENT saat ini.
    Db::query('DELETE FROM devices WHERE id = ?', [$idB]);
    $newA = $oldA + 500;

    $repo = Repo::devices();
    $changed = $repo->updateId($oldA, $newA);
    T::ok('id device bisa diubah', $changed !== null, json_encode($changed));
    T::eq('id baru tersimpan', $newA, (int) ($changed['id'] ?? 0));

    // Rujukan harus ikut otomatis.
    $msgDev = (int) $pdo->query('SELECT device_id FROM messages WHERE id = ' . $msgId)
        ->fetchColumn();
    T::eq('messages.device_id ikut berubah', $newA, $msgDev);

    $repDev = (int) $pdo->query('SELECT device_id FROM auto_replies WHERE id = ' . $replyId)
        ->fetchColumn();
    T::eq('auto_replies.device_id ikut berubah', $newA, $repDev);

    // device_code TIDAK boleh ikut berubah - itu identitas lain.
    $codeNow = $pdo->query('SELECT device_code FROM devices WHERE id = ' . $newA)->fetchColumn();
    T::eq('device_code tetap', $codeA, (string) $codeNow);

    // ---- id yang sudah dipakai harus ditolak, tidak boleh menimpa ----
    $idC = Db::insert('devices', [
        'device_code' => 'zz_id_c_' . bin2hex(random_bytes(2)), 'name' => 'Uji ID C',
        'status' => 'connected', 'created_at' => date('Y-m-d H:i:s'),
    ]);
    $threw = null;
    try {
        $repo->updateId($newA, (int) $idC);
    } catch (Throwable $e) {
        $threw = $e;
    }
    T::ok('id yang sudah dipakai ditolak', $threw !== null,
        'harus melempar error, bukan menimpa device lain');
    T::ok('penolakan berupa ConflictException',
        $threw instanceof ConflictException,
        $threw === null ? 'tidak melempar' : get_class($threw));
    // Device C harus masih utuh dan tidak ikut berubah.
    $stillC = (int) $pdo->query('SELECT id FROM devices WHERE id = ' . (int) $idC)
        ->fetchColumn();
    T::eq('device yang tercatat id-nya tidak ditimpa', (int) $idC, $stillC);

    // ---- id yang sama = perubahan kosong ----
    $same = $repo->updateId($newA, $newA);
    T::ok('id yang sama ditolak (tidak ada yang berubah)', $same === null);

    // Bersihkan.
    $pdo->prepare('DELETE FROM messages WHERE id = ?')->execute([$msgId]);
    $pdo->prepare('DELETE FROM auto_replies WHERE id = ?')->execute([$replyId]);
    $pdo->prepare('DELETE FROM devices WHERE device_code LIKE ?')->execute([$codeA . '%']);
    $pdo->prepare('DELETE FROM devices WHERE device_code LIKE ?')
        ->execute(['zz_id_c_%']);
    $pdo->prepare('DELETE FROM devices WHERE device_code LIKE ?')->execute([$codeB . '%']);

    $left = (int) $pdo->query(
        "SELECT COUNT(*) FROM devices WHERE device_code LIKE 'zz\\_id\\_%'"
    )->fetchColumn();
    T::eq('semua device uji dibersihkan', 0, $left);
}

// ===========================================================================
T::group('Migrasi satu file memuat aturan pindah ID device');
$migSemua = (string) file_get_contents($root . '/install/migrasi-2026-11-semua.sql');
T::ok('migrasi: fk_msg_device diubah ke ON UPDATE CASCADE', strpos($migSemua, "'fk_msg_device'") !== false && preg_match("/fk_msg_device.*?ON UPDATE CASCADE/s", $migSemua) === 1);
T::ok('migrasi: fk_replies_device diubah ke ON UPDATE CASCADE', strpos($migSemua, "'fk_replies_device'") !== false && preg_match("/fk_replies_device.*?ON UPDATE CASCADE/s", $migSemua) === 1);

exit(T::summary());