<?php
declare(strict_types=1);

/**
 * Test foto profil: URL yang boleh disimpan, pengisian dari Google, dan tampilan
 * yang tidak membuka celah HTML. Sebagian dicek dari sumber karena alurnya
 * butuh browser atau token Google asli.
 */

require __DIR__ . '/harness.php';

$root = dirname(__DIR__);
chdir($root);
require $root . '/lib/validate.php';

T::group('Foto profil');

T::ok('file lokal hasil upload diterima', Validate::isSafeAvatarUrl('uploads/avatars/avatar_12_1730000000.jpg'));
T::ok('kosong diterima (berarti hapus foto)', Validate::isSafeAvatarUrl(''));
T::ok('foto Google diterima', Validate::isSafeAvatarUrl('https://lh3.googleusercontent.com/a/ACg8ocK-abc_123=s96-c'));
T::eq('tanda kutip ditolak (celah atribut HTML)', false, Validate::isSafeAvatarUrl('https://lh3.googleusercontent.com/a/x"onerror="alert(1)'));
T::eq('javascript: ditolak', false, Validate::isSafeAvatarUrl('javascript:alert(1)'));
T::eq('domain lain ditolak', false, Validate::isSafeAvatarUrl('https://evil.example.com/a.jpg'));
T::eq('http biasa ditolak', false, Validate::isSafeAvatarUrl('http://lh3.googleusercontent.com/a.jpg'));
T::eq('path traversal ditolak', false, Validate::isSafeAvatarUrl('uploads/avatars/../../config.php'));

$routes = (string) file_get_contents($root . '/routes/auth.php');
T::ok('route profil memvalidasi avatar_url', strpos($routes, 'Validate::isSafeAvatarUrl(') !== false);

$appJs = (string) file_get_contents($root . '/js/app.js');
T::ok('avatar sidebar tidak lagi lewat innerHTML', strpos($appJs, "av.innerHTML = '<img src=\"' + u.avatar_url") === false);

$gauth = (string) file_get_contents($root . '/lib/google_auth.php');
T::ok('pendaftaran Google mengisi foto dari picture', strpos($gauth, "'avatar_url'") !== false && strpos($gauth, 'isSafeAvatarUrl') !== false);
T::ok('login Google mengisi foto kalau belum ada', strpos($gauth, 'avatar_url IS NULL') !== false);

$pengaturanJs = (string) file_get_contents($root . '/js/pages/pengaturan.js');
T::ok('avatar memakai referrerPolicy no-referrer (satu tempat, app.js)', strpos($appJs, "img.referrerPolicy = 'no-referrer'") !== false && strpos($pengaturanJs, 'isiFotoProfil(kotak') !== false);
T::ok('avatar kembali ke inisial kalau gambar gagal (satu tempat, app.js)', strpos($appJs, 'img.onerror') !== false && strpos($pengaturanJs, 'isiFotoProfil(kotak') !== false);
T::ok('ganti nama ada di Pengaturan dan memakai endpoint profil', strpos($pengaturanJs, 'function namaBlock') !== false && strpos($pengaturanJs, 'Api.updateProfile(nama') !== false);

exit(T::summary());
