<?php
// Rute contacts. Kontak: daftar dan ubah.
// Dipanggil dari api.php lewat require; memakai $R dari sana.

// ===================== CONTACTS ===========================================

$R->get('/api/v1/contacts', function (array $p): void {
    ApiResponse::ok(Repo::contacts()->list(Validate::query()));
});

$R->put('/api/v1/contacts/{id}', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['display_name', 'phone_number', 'is_blacklisted']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $contact = Repo::contacts()->findById($p['id']);
    if ($contact === null) {
        ApiResponse::notFound('Kontak tidak ditemukan.');
    }

    $patch = [];
    if (isset($body['display_name'])) {
        $patch['display_name'] = mb_substr(trim((string) $body['display_name']), 0, 191);
    }
    if (array_key_exists('phone_number', $body)) {
        $patch['phone_number'] = empty($body['phone_number'])
            ? null
            : Validate::normalizePhone((string) $body['phone_number']);
    }
    if (array_key_exists('is_blacklisted', $body)) {
        $patch['is_blacklisted'] = Validate::bool($body, 'is_blacklisted') ? 1 : 0;
    }

    if (empty($patch)) {
        ApiResponse::validation(['fields' => ['Tidak ada field yang diubah.']]);
    }

    $updated = Repo::contacts()->update((int) $contact['id'], $patch);
    Audit::log('contact.updated', 'contacts', (string) $contact['id'], $patch);

    ApiResponse::ok($updated);
});
