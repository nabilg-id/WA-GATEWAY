<?php
declare(strict_types=1);

/**
 * Helper kredensial test - BUKAN file kredensial.
 *
 * Password admin DILARANG ditulis langsung di file test yang masuk git.
 * Repo bisa dibaca siapa saja, dan file test selalu ikut ter-commit -
 * tidak seperti .env lokal yang bisa di-ignore.
 *
 * Sumber kredensial, berurutan prioritas:
 *   1. Environment variable  WAGW_TEST_USER / WAGW_TEST_PASS
 *      (dipakai CI, dan jadi cara paling aman)
 *   2. tests/credentials.php  (file LOKAL, sudah di-gitignore)
 *
 * Salin tests/credentials.example.php ke tests/credentials.php lalu isi
 * nilainya. Kalau tidak ada sumber yang tersedia, test yang butuh login
 * akan di-SKIP dengan alasan jelas - bukan diam-diam lulus, dan bukan
 * juga memakai password tebakan.
 */

/**
 * @return array{0:string,1:string} [username, password]
 * @throws RuntimeException kalau kredensial tidak tersedia
 */
function test_credentials(): array
{
    $envUser = getenv('WAGW_TEST_USER');
    $envPass = getenv('WAGW_TEST_PASS');
    if (is_string($envUser) && $envUser !== '' && is_string($envPass) && $envPass !== '') {
        return [$envUser, $envPass];
    }

    $file = __DIR__ . '/credentials.php';
    if (is_file($file)) {
        $data = require $file;
        if (is_array($data) && !empty($data['user']) && !empty($data['pass'])) {
            return [(string) $data['user'], (string) $data['pass']];
        }
    }

    throw new RuntimeException(
        'Kredensial test tidak tersedia. Salin tests/credentials.example.php'
        . ' ke tests/credentials.php lalu isi user + pass admin, atau set'
        . ' WAGW_TEST_USER dan WAGW_TEST_PASS.'
    );
}

/**
 * Kredensial test, atau null kalau tidak tersedia.
 *
 * @return array{0:string,1:string}|null
 */
function test_credentials_or_null(): ?array
{
    try {
        return test_credentials();
    } catch (RuntimeException $e) {
        return null;
    }
}