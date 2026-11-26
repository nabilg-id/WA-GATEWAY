<?php
// Rute contacts. Contact Management: daftar, statistik, tambah, ubah, hapus.
// Dipanggil dari api.php lewat require; memakai $R dari sana. Login + CSRF
// sudah diwajibkan api.php untuk semua rute di luar /gateway/.

// ===================== CONTACTS ===========================================

$R->get('/api/v1/contacts', function (array $p): void {
    $q = Validate::query();
    Validate::requireDateRange($q);
    ApiResponse::ok(Repo::contacts()->list($q, Auth::require()));
});

$R->get('/api/v1/contacts/stats', function (array $p): void {
    ApiResponse::ok(Repo::contacts()->stats(Auth::require()));
});

/** Kategori dari body: '' / null = tanpa kategori, selain daftar = ditolak. */
function contact_category(array $body, ?int $ownerId = null): ?string
{
    $c = trim((string) ($body['category'] ?? ''));
    if ($c === '') {
        return null;
    }
    if (!in_array($c, Repo::contacts()->categoryValues($ownerId), true)) {
        ApiResponse::validation(['fields' => ['category' => 'Kategori tidak dikenal.']]);
    }
    return $c;
}

$R->get('/api/v1/contacts/categories', function (array $p): void {
    $u = Auth::require();
    $ownerId = ($u['role'] ?? '') === 'superadmin' ? null : (int) $u['id'];
    ApiResponse::ok(Repo::contacts()->categories($ownerId));
});

$R->post('/api/v1/contacts/categories', function (array $p): void {
    $u = Auth::require();
    $ownerId = ($u['role'] ?? '') === 'superadmin' ? null : (int) $u['id'];
    $body = Validate::body();
    $res  = Repo::contacts()->createCategory((string) ($body['label'] ?? ''), $ownerId);
    if (!$res['ok']) {
        if (($res['code'] ?? '') === 'duplicate') {
            ApiResponse::fail($res['error'], 409);
        }
        ApiResponse::validation(['fields' => ['label' => $res['error']]]);
    }
    ApiResponse::ok(['value' => $res['value'], 'label' => $res['label']]);
});

$R->delete('/api/v1/contacts/categories/{value}', function (array $p): void {
    $u = Auth::require();
    $ownerId = ($u['role'] ?? '') === 'superadmin' ? null : (int) $u['id'];
    $res = Repo::contacts()->deleteCategory((string) $p['value'], $ownerId);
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

    $user = Auth::require();
    $catOwnerId = ($user['role'] ?? '') === 'superadmin' ? null : (int) $user['id'];
    $res = Repo::contacts()->createManual(
        $phone,
        trim((string) ($body['display_name'] ?? '')),
        contact_category($body, $catOwnerId),
        (int) $user['id']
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

// Bulk import / sinkronisasi kontak dari Ekstensi Chrome & Mobile
$R->post('/api/v1/contacts/bulk', function (array $p): void {
    $user = Auth::require();
    $body = Validate::body();
    $list = is_array($body['contacts'] ?? null) ? $body['contacts'] : [];

    if (empty($list)) {
        ApiResponse::validation(['fields' => ['contacts' => 'Daftar kontak tidak boleh kosong.']]);
    }
    if (count($list) > 2000) {
        ApiResponse::validation(['fields' => ['contacts' => 'Maksimal 2000 kontak per sinkronisasi.']]);
    }

    $now      = date('Y-m-d H:i:s');
    $ownerId  = (int) $user['id'];

    $counts = Db::transaction(static function () use ($list, $now, $ownerId): array {
        $imported = 0;
        $updated  = 0;
        $failed   = 0;
        foreach ($list as $c) {
            if (!is_array($c)) {
                $failed++;
                continue;
            }
            $rawPhone = (string) ($c['phone_number'] ?? ($c['phone'] ?? ''));
            $phone = (string) Validate::normalizePhone($rawPhone);
            if ($phone === '') {
                $failed++;
                continue;
            }
            $name = mb_substr(trim((string) ($c['display_name'] ?? ($c['name'] ?? ''))), 0, 128);
            $cat  = trim((string) ($c['category'] ?? ''));
            $jid  = $phone . '@s.whatsapp.net';

            $res = Repo::contacts()->importUpsert($phone, $jid, $name, $cat, $now, $ownerId);
            if ($res === 'inserted') {
                $imported++;
            } elseif ($res === 'updated') {
                $updated++;
            } else {
                $failed++;
            }
        }
        return ['imported' => $imported, 'updated' => $updated, 'failed' => $failed];
    });
    $imported = $counts['imported'];
    $updated  = $counts['updated'];
    $failed   = $counts['failed'];

    Audit::log('contacts.bulk_synced', 'contacts', null, [
        'imported' => $imported,
        'updated'  => $updated,
        'failed'   => $failed,
        'source'   => 'extension_bulk'
    ]);

    ApiResponse::ok([
        'total'    => count($list),
        'imported' => $imported,
        'updated'  => $updated,
        'failed'   => $failed,
    ]);
});

// Ambil semua kontak untuk disinkronkan ke Ekstensi Chrome (mendukung pagination ?limit=&offset=)
$R->get('/api/v1/contacts/all', function (array $p): void {
    $user = Auth::require();
    $query = Validate::query();
    $q = [
        'limit'  => Validate::limit($query, 500, 500),
        'offset' => max(0, Validate::int($query, 'offset', 0)),
    ];
    $res = Repo::contacts()->list($q, $user);
    ApiResponse::ok([
        'total'  => $res['total'] ?? count($res['items'] ?? []),
        'limit'  => $q['limit'],
        'offset' => $q['offset'],
        'items'  => $res['items'] ?? [],
    ]);
});

$R->put('/api/v1/contacts/{id}', function (array $p): void {
    $body   = Validate::body();
    $errors = Validate::rejectUnknown($body, ['display_name', 'phone_number', 'is_blacklisted', 'category']);
    if ($errors) {
        ApiResponse::validation(['fields' => $errors]);
    }

    $contact = Repo::contacts()->findById($p['id']);
    // Buku kontak user lain: dijawab 404, sama dengan kontak yang tidak ada.
    if ($contact === null || !Auth::bolehUbahPemilik(Auth::require(), $contact['owner_id'] ? (int) $contact['owner_id'] : null)) {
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
        $uReq = Auth::require();
        $catOwnerId = ($uReq['role'] ?? '') === 'superadmin' ? null : (int) $uReq['id'];
        $patch['category'] = contact_category($body, $catOwnerId);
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
    // Buku kontak user lain: dijawab 404, sama dengan kontak yang tidak ada.
    if ($contact === null || !Auth::bolehHapusPemilik(Auth::require(), $contact['owner_id'] ? (int) $contact['owner_id'] : null)) {
        ApiResponse::notFound('Kontak tidak ditemukan.');
    }
    Repo::contacts()->delete((int) $contact['id']);
    Audit::log('contact.deleted', 'contacts', (string) $contact['id'], []);
    ApiResponse::ok(['message' => 'Kontak dihapus.']);
});

// ===========================================================================
// 3-WAY SYNC: Contact Labels + Contacts (Extension <-> Web <-> Mobile)
// ===========================================================================

/**
 * Bangun payload list-store untuk satu kategori milik $ownerId.
 */
function contacts_build_list_sync_item(array $catRow, int $ownerId): array
{
    $contacts = Db::fetchAll(
        'SELECT phone_number, display_name FROM contacts WHERE owner_id = ? AND category = ? AND is_blacklisted = 0 ORDER BY id ASC',
        [$ownerId, (string) $catRow['value']]
    );
    $lines = [];
    foreach ($contacts as $c) {
        $ph = trim((string) ($c['phone_number'] ?? ''));
        if ($ph === '') continue;
        $nm = str_replace(["\r", "\n", ','], ' ', trim((string) ($c['display_name'] ?? '')));
        $lines[] = $nm !== '' ? ($ph . ',' . $nm) : $ph;
    }
    return [
        'id'           => (int) ($catRow['id'] ?? 0),
        'value'        => (string) $catRow['value'],
        'name'         => (string) $catRow['label'],
        'color'        => (string) ($catRow['color'] ?? '#25D366'),
        'phones'       => implode("\n", $lines),
        'date_created' => (string) ($catRow['created_at'] ?? date('Y-m-d H:i:s')),
        'date_updated' => (string) ($catRow['updated_at'] ?? ($catRow['created_at'] ?? date('Y-m-d H:i:s'))),
    ];
}

/**
 * Sinkronkan daftar baris "phone,name" ke tabel contacts untuk suatu kategori milik $ownerId.
 */
function contacts_sync_category_phones(int $ownerId, string $catValue, string $rawPhones, bool $unlinkMissing = false): void
{
    Repo::contacts()->ensureColumns();
    $now = date('Y-m-d H:i:s');
    $seenPhones = [];
    $lines = preg_split('/\r\n|\r|\n/', $rawPhones) ?: [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with(strtolower($trimmed), 'phone')) continue;
        $parts = explode(',', str_replace(["\t", ';'], ',', $trimmed));
        $phone = (string) Validate::normalizePhone((string) ($parts[0] ?? ''));
        if ($phone === '') continue;
        $name = count($parts) > 1 ? mb_substr(trim(implode(' ', array_slice($parts, 1))), 0, 128) : '';
        $jid  = $phone . '@s.whatsapp.net';
        Repo::contacts()->importUpsert($phone, $jid, $name, $catValue, $now, $ownerId);
        // Pastikan kolom category ter-update walau kontak sudah punya kategori lain sebelumnya
        Db::query('UPDATE contacts SET category = ?, updated_at = ? WHERE owner_id = ? AND phone_number = ?', [$catValue, $now, $ownerId, $phone]);
        $seenPhones[] = $phone;
    }
    if ($unlinkMissing) {
        if (empty($seenPhones)) {
            Db::query('UPDATE contacts SET category = NULL WHERE owner_id = ? AND category = ?', [$ownerId, $catValue]);
        } else {
            $ph = implode(',', array_fill(0, count($seenPhones), '?'));
            Db::query(
                "UPDATE contacts SET category = NULL WHERE owner_id = ? AND category = ? AND phone_number NOT IN ({$ph})",
                array_merge([$ownerId, $catValue], $seenPhones)
            );
        }
    }
}

$R->get('/api/v1/contacts/lists-sync', function (array $p): void {
    $user = Auth::require();
    $ownerId = (int) $user['id'];
    $cats = Repo::contacts()->categories($ownerId);
    $out = [];
    foreach ($cats as $cat) {
        $out[] = contacts_build_list_sync_item($cat, $ownerId);
    }
    ApiResponse::ok($out);
});

$R->post('/api/v1/contacts/lists-sync', function (array $p): void {
    $user = Auth::require();
    $ownerId = (int) $user['id'];
    $body = Validate::body();
    $label = trim((string) ($body['name'] ?? ($body['label'] ?? '')));
    $color = trim((string) ($body['color'] ?? '#25D366'));
    $phones = is_array($body['phones'] ?? null) ? implode("\n", $body['phones']) : (string) ($body['phones'] ?? '');

    if ($label === '') {
        ApiResponse::validation(['fields' => ['name' => 'Nama label wajib diisi.']]);
    }

    $res = Repo::contacts()->createCategory($label, $ownerId, $color);
    if (!$res['ok'] && ($res['code'] ?? '') !== 'duplicate') {
        ApiResponse::validation(['fields' => ['name' => $res['error'] ?? 'Label tidak valid.']]);
    }
    $val = $res['ok']
        ? (string) $res['value']
        : trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($label)), '_');

    if ($phones !== '') {
        contacts_sync_category_phones($ownerId, $val, $phones, false);
    }

    $row = Db::fetchOne('SELECT * FROM contact_categories WHERE owner_id = ? AND value = ? LIMIT 1', [$ownerId, $val]);
    if ($row === null) {
        ApiResponse::fail('Gagal memuat label.', 500);
    }
    ApiResponse::ok(contacts_build_list_sync_item($row, $ownerId), null, 201);
});

$R->put('/api/v1/contacts/lists-sync/{id}', function (array $p): void {
    $user = Auth::require();
    $ownerId = (int) $user['id'];
    Repo::contacts()->categories($ownerId); // ensure schema
    $id = (int) $p['id'];
    $existing = Db::fetchOne('SELECT * FROM contact_categories WHERE id = ? AND owner_id = ? LIMIT 1', [$id, $ownerId]);
    if ($existing === null) {
        ApiResponse::notFound('Label tidak ditemukan.');
    }

    $body = Validate::body();
    $newLabel = isset($body['name']) || isset($body['label'])
        ? trim((string) preg_replace('/\s+/', ' ', (string) ($body['name'] ?? $body['label'])))
        : (string) $existing['label'];
    if ($newLabel === '' || mb_strlen($newLabel) > 32) {
        ApiResponse::validation(['fields' => ['name' => 'Nama label wajib 1-32 karakter.']]);
    }
    $newVal = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($newLabel)), '_');
    if ($newVal === '') {
        ApiResponse::validation(['fields' => ['name' => 'Nama label harus memuat huruf atau angka.']]);
    }
    $color = isset($body['color']) && preg_match('/^#[0-9a-fA-F]{3,8}$/', trim((string) $body['color']))
        ? trim((string) $body['color'])
        : (string) ($existing['color'] ?? '#25D366');
    $now = date('Y-m-d H:i:s');

    $oldVal = (string) $existing['value'];
    if ($newVal !== $oldVal) {
        $dup = Db::fetchOne('SELECT id FROM contact_categories WHERE owner_id = ? AND value = ? AND id <> ? LIMIT 1', [$ownerId, $newVal, $id]);
        if ($dup !== null) {
            ApiResponse::fail('Label dengan nama ini sudah ada.', 409);
        }
        Db::query('UPDATE contact_categories SET value = ?, label = ?, color = ?, updated_at = ? WHERE id = ? AND owner_id = ?', [$newVal, $newLabel, $color, $now, $id, $ownerId]);
        Db::query('UPDATE contacts SET category = ? WHERE owner_id = ? AND category = ?', [$newVal, $ownerId, $oldVal]);
    } else {
        Db::query('UPDATE contact_categories SET label = ?, color = ?, updated_at = ? WHERE id = ? AND owner_id = ?', [$newLabel, $color, $now, $id, $ownerId]);
    }

    if (array_key_exists('phones', $body)) {
        $phones = is_array($body['phones']) ? implode("\n", $body['phones']) : (string) $body['phones'];
        contacts_sync_category_phones($ownerId, $newVal, $phones, true);
    }

    $updated = Db::fetchOne('SELECT * FROM contact_categories WHERE id = ? AND owner_id = ? LIMIT 1', [$id, $ownerId]);
    ApiResponse::ok(contacts_build_list_sync_item($updated ?: $existing, $ownerId));
});

$R->delete('/api/v1/contacts/lists-sync/{id}', function (array $p): void {
    $user = Auth::require();
    $ownerId = (int) $user['id'];
    Repo::contacts()->categories($ownerId);
    $id = (int) $p['id'];
    $existing = Db::fetchOne('SELECT * FROM contact_categories WHERE id = ? AND owner_id = ? LIMIT 1', [$id, $ownerId]);
    if ($existing === null) {
        ApiResponse::notFound('Label tidak ditemukan.');
    }
    Repo::contacts()->deleteCategory((string) $existing['value'], $ownerId, true);
    ApiResponse::ok(['deleted' => true]);
});
