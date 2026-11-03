<?php
// Rute contacts. Contact Management: daftar, statistik, tambah, ubah, hapus.
// Dipanggil dari api.php lewat require; memakai $R dari sana. Login + CSRF
// sudah diwajibkan api.php untuk semua rute di luar /gateway/.

// ===================== CONTACTS ===========================================

$R->get('/api/v1/contacts', function (array $p): void {
    $q = Validate::query();
    Validate::requireDateRange($q);
    ApiResponse::ok(Repo::contacts()->list($q));
});

$R->get('/api/v1/contacts/stats', function (array $p): void {
    ApiResponse::ok(Repo::contacts()->stats());
});

/** Kategori dari body: '' / null = tanpa kategori, selain daftar = ditolak. */
function contact_category(array $body): ?string
{
    $c = trim((string) ($body['category'] ?? ''));
    if ($c === '') {
        return null;
    }
    if (!in_array($c, Repo::contacts()->categoryValues(), true)) {
        ApiResponse::validation(['fields' => ['category' => 'Kategori tidak dikenal.']]);
    }
    return $c;
}

$R->get('/api/v1/contacts/categories', function (array $p): void {
    ApiResponse::ok(Repo::contacts()->categories());
});

$R->post('/api/v1/contacts/categories', function (array $p): void {
    $body = Validate::body();
    $res  = Repo::contacts()->createCategory((string) ($body['label'] ?? ''));
    if (!$res['ok']) {
        if (($res['code'] ?? '') === 'duplicate') {
            ApiResponse::fail($res['error'], 409);
        }
        ApiResponse::validation(['fields' => ['label' => $res['error']]]);
    }
    ApiResponse::ok(['value' => $res['value'], 'label' => $res['label']]);
});

$R->delete('/api/v1/contacts/categories/{value}', function (array $p): void {
    $res = Repo::contacts()->deleteCategory((string) $p['value']);
    if (!$res['ok']) {
        ApiResponse::fail($res['error'], ($res['code'] ?? '') === 'not_found' ? 404 : 409);
    }
    ApiResponse::ok(['deleted' => true]);
});

$R->post('/api/v1/contacts', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown(
        $body,
        ['phone_number', 'display_name', 'category', 'is_blacklisted'],
        ['phone_number']
    );
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $phone = (string) Validate::normalizePhone((string) $body['phone_number']);
    if ($phone === '') {
        ApiResponse::validation(['fields' => ['phone_number' => 'Nomor tidak valid.']]);
    }

    $res = Repo::contacts()->createManual(
        $phone,
        trim((string) ($body['display_name'] ?? '')),
        contact_category($body)
    );
    if (!$res['ok']) {
        ApiResponse::fail($res['error'], 409);
    }

    $row = $res['row'];
    if (Validate::bool($body, 'is_blacklisted', false)) {
        $row = Repo::contacts()->update((int) $row['id'], ['is_blacklisted' => 1]);
    }

    Audit::log('contact.created', 'contacts', (string) $row['id'], ['source' => 'manual']);
    ApiResponse::ok($row, null, 201);
});

$R->put('/api/v1/contacts/{id}', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['display_name', 'phone_number', 'is_blacklisted', 'category']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $contact = Repo::contacts()->findById($p['id']);
    if ($contact === null) {
        ApiResponse::notFound('Kontak tidak ditemukan.');
    }

    $patch = [];
    if (array_key_exists('display_name', $body)) {
        // Kosong = NULL, supaya kontak kembali tampil "No Name" dan ikut
        // terhitung di kartu "Nomor Tanpa Nama".
        $name = mb_substr(trim((string) $body['display_name']), 0, 191);
        $patch['display_name'] = $name !== '' ? $name : null;
    }
    if (array_key_exists('phone_number', $body)) {
        $patch['phone_number'] = empty($body['phone_number'])
            ? null
            : Validate::normalizePhone((string) $body['phone_number']);
    }
    if (array_key_exists('is_blacklisted', $body)) {
        $patch['is_blacklisted'] = Validate::bool($body, 'is_blacklisted') ? 1 : 0;
    }
    if (array_key_exists('category', $body)) {
        Repo::contacts()->ensureColumns();
        $patch['category'] = contact_category($body);
    }

    if (empty($patch)) {
        ApiResponse::validation(['fields' => ['Tidak ada field yang diubah.']]);
    }

    $updated = Repo::contacts()->update((int) $contact['id'], $patch);
    Audit::log('contact.updated', 'contacts', (string) $contact['id'], $patch);

    ApiResponse::ok($updated);
});

$R->delete('/api/v1/contacts/{id}', function (array $p): void {
    $contact = Repo::contacts()->findById($p['id']);
    if ($contact === null) {
        ApiResponse::notFound('Kontak tidak ditemukan.');
    }
    Repo::contacts()->delete((int) $contact['id']);
    Audit::log('contact.deleted', 'contacts', (string) $contact['id'], []);
    ApiResponse::ok(['message' => 'Kontak dihapus.']);
});
