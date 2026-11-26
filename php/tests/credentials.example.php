<?php
declare(strict_types=1);

/**
 * SALIN file ini ke credentials.php lalu isi nilainya.
 *
 *   copy tests/credentials.example.php tests/credentials.php
 *
 * credentials.php sudah masuk .gitignore, jadi TIDAK akan ikut ter-commit.
 * JANGAN menulis password langsung di file test - file test selalu ikut
 * ter-commit, tidak seperti .env lokal yang bisa di-ignore.
 *
 * Alternatif tanpa file sama sekali (bagus untuk CI):
 *   set WAGW_TEST_USER=admin
 *   set WAGW_TEST_PASS=password-kamu
 *
 * Kredensial di bawah HANYA untuk mesin pengembangan lokal. Password
 * yang sama tidak boleh dipakai di hosting.
 */

return [
    'user' => 'admin',
    'pass' => 'GANTI-DENGAN-PASSWORD-ADMIN-LOCAL',
];