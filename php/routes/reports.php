<?php
declare(strict_types=1);

/**
 * Rute Reports / Laporan (Export, Import, Preview Print).
 *
 * Kolom tabel disesuaikan 100% dengan schema database riil:
 *  - contacts: id, phone_number, display_name, category, source, created_at, updated_at
 *  - messages: id, device_id, direction, sender_phone, chat_jid, text, status, created_at
 *  - scheduled_messages: id, device_code, target_phone, text, scheduled_at, status, created_at
 *  - broadcast_campaigns: id, name, device_code, message, status, total_contacts, sent_count, failed_count, created_at
 *  - devices: id, device_code, name, phone_number, status, created_at, updated_at
 *  - auto_replies: id, keyword, reply_text, match_type, is_active, created_at
 */

function reports_fetch_data(string $module, array $query, ?array $viewer = null): array
{
    $field = trim((string)($query['filter_by'] ?? ''));
    $val = trim((string)($query['q'] ?? ''));
    $dateFrom = trim((string)($query['date_from'] ?? ''));
    $dateTo = trim((string)($query['date_to'] ?? ''));
    $limit = min(5000, max(1, (int)($query['limit'] ?? 1000)));

    switch ($module) {
        case 'contacts':
            $sql = "SELECT id, phone_number, display_name, category, source, created_at, updated_at FROM contacts WHERE 1=1";
            $params = [];
            $batas = Scope::owned($viewer, 'owner_id');
            if ($batas !== null) {
                $sql .= ' AND ' . $batas[0];
                $params = array_merge($params, $batas[1]);
            }
            if ($val !== '') {
                if ($field === 'name') {
                    $sql .= " AND display_name LIKE ?";
                    $params[] = "%$val%";
                } elseif ($field === 'phone') {
                    $sql .= " AND phone_number LIKE ?";
                    $params[] = "%$val%";
                } elseif ($field === 'category') {
                    $sql .= " AND category LIKE ?";
                    $params[] = "%$val%";
                } else {
                    $sql .= " AND (display_name LIKE ? OR phone_number LIKE ? OR category LIKE ?)";
                    $params[] = "%$val%";
                    $params[] = "%$val%";
                    $params[] = "%$val%";
                }
            }
            if ($dateFrom !== '') {
                $sql .= " AND created_at >= ?";
                $params[] = $dateFrom . ' 00:00:00';
            }
            if ($dateTo !== '') {
                $sql .= " AND created_at <= ?";
                $params[] = $dateTo . ' 23:59:59';
            }
            $sql .= " ORDER BY id DESC LIMIT " . $limit;
            $rows = Db::fetchAll($sql, $params);
            $headers = ['ID', 'Nomor WhatsApp', 'Nama Kontak', 'Kategori', 'Sumber', 'Dibuat', 'Diperbarui'];
            $data = [];
            foreach ($rows as $r) {
                $data[] = [
                    $r['id'],
                    $r['phone_number'],
                    $r['display_name'] ?: 'No Name',
                    $r['category'] ?: '-',
                    $r['source'] ?: 'manual',
                    $r['created_at'],
                    $r['updated_at']
                ];
            }
            return ['headers' => $headers, 'rows' => $data, 'title' => 'Laporan Kontak WhatsApp'];

        case 'messages':
            $sql = "SELECT m.id, d.name AS device_name, m.direction, COALESCE(m.sender_phone, m.chat_jid) AS contact, m.text, m.status, m.created_at
                    FROM messages m
                    LEFT JOIN devices d ON d.id = m.device_id
                    WHERE 1=1";
            $params = [];
            $batas = Scope::viaDevice($viewer, 'm.device_id');
            if ($batas !== null) {
                $sql .= ' AND ' . $batas[0];
                $params = array_merge($params, $batas[1]);
            }
            if ($val !== '') {
                if ($field === 'phone') {
                    $sql .= " AND (m.sender_phone LIKE ? OR m.chat_jid LIKE ?)";
                    $params[] = "%$val%";
                    $params[] = "%$val%";
                } elseif ($field === 'message') {
                    $sql .= " AND m.text LIKE ?";
                    $params[] = "%$val%";
                } elseif ($field === 'status') {
                    $sql .= " AND m.status = ?";
                    $params[] = $val;
                } else {
                    $sql .= " AND (m.sender_phone LIKE ? OR m.chat_jid LIKE ? OR m.text LIKE ? OR d.name LIKE ?)";
                    $params[] = "%$val%";
                    $params[] = "%$val%";
                    $params[] = "%$val%";
                    $params[] = "%$val%";
                }
            }
            if ($dateFrom !== '') {
                $sql .= " AND m.created_at >= ?";
                $params[] = $dateFrom . ' 00:00:00';
            }
            if ($dateTo !== '') {
                $sql .= " AND m.created_at <= ?";
                $params[] = $dateTo . ' 23:59:59';
            }
            $sql .= " ORDER BY m.id DESC LIMIT " . $limit;
            $rows = Db::fetchAll($sql, $params);
            $headers = ['ID', 'Device', 'Arah', 'Nomor / Chat JID', 'Pesan', 'Status', 'Waktu'];
            $data = [];
            foreach ($rows as $r) {
                $data[] = [
                    $r['id'],
                    $r['device_name'] ?: 'Default',
                    $r['direction'] === 'in' ? 'Masuk' : 'Keluar',
                    $r['contact'],
                    $r['text'],
                    $r['status'],
                    $r['created_at']
                ];
            }
            return ['headers' => $headers, 'rows' => $data, 'title' => 'Laporan Riwayat Pesan'];

        case 'schedules':
            $sql = "SELECT s.id, COALESCE(d.name, s.device_code) AS device_name, s.target_phone, s.text, s.scheduled_at, s.status, s.created_at
                    FROM scheduled_messages s
                    LEFT JOIN devices d ON d.device_code = s.device_code
                    WHERE 1=1";
            $params = [];
            $batas = Scope::owned($viewer, 's.created_by');
            if ($batas !== null) {
                $sql .= ' AND ' . $batas[0];
                $params = array_merge($params, $batas[1]);
            }
            if ($val !== '') {
                if ($field === 'phone') {
                    $sql .= " AND s.target_phone LIKE ?";
                    $params[] = "%$val%";
                } elseif ($field === 'status') {
                    $sql .= " AND s.status = ?";
                    $params[] = $val;
                } else {
                    $sql .= " AND (s.target_phone LIKE ? OR s.text LIKE ?)";
                    $params[] = "%$val%";
                    $params[] = "%$val%";
                }
            }
            if ($dateFrom !== '') {
                $sql .= " AND s.scheduled_at >= ?";
                $params[] = $dateFrom . ' 00:00:00';
            }
            if ($dateTo !== '') {
                $sql .= " AND s.scheduled_at <= ?";
                $params[] = $dateTo . ' 23:59:59';
            }
            $sql .= " ORDER BY s.id DESC LIMIT " . $limit;
            $rows = Db::fetchAll($sql, $params);
            $headers = ['ID', 'Device', 'Nomor Tujuan', 'Pesan', 'Jadwal Kirim', 'Status', 'Dibuat'];
            $data = [];
            foreach ($rows as $r) {
                $data[] = [
                    $r['id'],
                    $r['device_name'] ?: 'Default',
                    $r['target_phone'],
                    $r['text'],
                    $r['scheduled_at'],
                    $r['status'],
                    $r['created_at']
                ];
            }
            return ['headers' => $headers, 'rows' => $data, 'title' => 'Laporan Jadwal & Antrean Pesan'];

        case 'blast':
            $sql = "SELECT b.id, b.name, COALESCE(d.name, b.device_code) AS device_name, b.status, b.total_contacts, b.sent_count, b.failed_count, b.created_at
                    FROM broadcast_campaigns b
                    LEFT JOIN devices d ON d.device_code = b.device_code
                    WHERE 1=1";
            $params = [];
            $batas = Scope::owned($viewer, 'b.created_by');
            if ($batas !== null) {
                $sql .= ' AND ' . $batas[0];
                $params = array_merge($params, $batas[1]);
            }
            if ($val !== '') {
                if ($field === 'name') {
                    $sql .= " AND b.name LIKE ?";
                    $params[] = "%$val%";
                } elseif ($field === 'status') {
                    $sql .= " AND b.status = ?";
                    $params[] = $val;
                } else {
                    $sql .= " AND b.name LIKE ?";
                    $params[] = "%$val%";
                }
            }
            if ($dateFrom !== '') {
                $sql .= " AND b.created_at >= ?";
                $params[] = $dateFrom . ' 00:00:00';
            }
            if ($dateTo !== '') {
                $sql .= " AND b.created_at <= ?";
                $params[] = $dateTo . ' 23:59:59';
            }
            $sql .= " ORDER BY b.id DESC LIMIT " . $limit;
            $rows = Db::fetchAll($sql, $params);
            $headers = ['ID', 'Nama Kampanye', 'Device Pengirim', 'Status', 'Total Target', 'Terkirim', 'Gagal', 'Dibuat'];
            $data = [];
            foreach ($rows as $r) {
                $data[] = [
                    $r['id'],
                    $r['name'],
                    $r['device_name'] ?: 'Default',
                    $r['status'],
                    $r['total_contacts'],
                    $r['sent_count'],
                    $r['failed_count'],
                    $r['created_at']
                ];
            }
            return ['headers' => $headers, 'rows' => $data, 'title' => 'Laporan Broadcast Blast'];

        case 'devices':
            $sql = "SELECT id, device_code, name, phone_number, status, created_at, updated_at FROM devices WHERE 1=1";
            $params = [];
            $batas = Scope::owned($viewer, 'created_by');
            if ($batas !== null) {
                $sql .= ' AND ' . $batas[0];
                $params = array_merge($params, $batas[1]);
            }
            if ($val !== '') {
                if ($field === 'name') {
                    $sql .= " AND name LIKE ?";
                    $params[] = "%$val%";
                } elseif ($field === 'phone') {
                    $sql .= " AND phone_number LIKE ?";
                    $params[] = "%$val%";
                } elseif ($field === 'status') {
                    $sql .= " AND status = ?";
                    $params[] = $val;
                } else {
                    $sql .= " AND (name LIKE ? OR phone_number LIKE ? OR device_code LIKE ?)";
                    $params[] = "%$val%";
                    $params[] = "%$val%";
                    $params[] = "%$val%";
                }
            }
            $sql .= " ORDER BY id DESC LIMIT " . $limit;
            $rows = Db::fetchAll($sql, $params);
            $headers = ['ID', 'Kode Device', 'Nama Device', 'Nomor Terhubung', 'Status', 'Dibuat', 'Diperbarui'];
            $data = [];
            foreach ($rows as $r) {
                $data[] = [
                    $r['id'],
                    $r['device_code'],
                    $r['name'],
                    $r['phone_number'] ?: '-',
                    $r['status'],
                    $r['created_at'],
                    $r['updated_at']
                ];
            }
            return ['headers' => $headers, 'rows' => $data, 'title' => 'Laporan Data Device WhatsApp'];

        case 'replies':
            $sql = "SELECT id, keyword, match_type, reply_text, is_active, created_at FROM auto_replies WHERE 1=1";
            $params = [];
            $batas = Scope::viaDevice($viewer, 'device_id');
            if ($batas !== null) {
                $sql .= ' AND ' . $batas[0];
                $params = array_merge($params, $batas[1]);
            }
            if ($val !== '') {
                if ($field === 'keyword') {
                    $sql .= " AND keyword LIKE ?";
                    $params[] = "%$val%";
                } else {
                    $sql .= " AND (keyword LIKE ? OR reply_text LIKE ?)";
                    $params[] = "%$val%";
                    $params[] = "%$val%";
                }
            }
            $sql .= " ORDER BY id DESC LIMIT " . $limit;
            $rows = Db::fetchAll($sql, $params);
            $headers = ['ID', 'Kata Kunci (Keyword)', 'Jenis Pencocokan', 'Pesan Balasan', 'Status Aktif', 'Dibuat'];
            $data = [];
            foreach ($rows as $r) {
                $data[] = [
                    $r['id'],
                    $r['keyword'],
                    $r['match_type'],
                    $r['reply_text'],
                    $r['is_active'] ? 'Aktif' : 'Nonaktif',
                    $r['created_at']
                ];
            }
            return ['headers' => $headers, 'rows' => $data, 'title' => 'Laporan Bot Auto Reply'];

        default:
            ApiResponse::fail("Modul laporan '$module' tidak dikenali.", 400);
            return [];
    }
}

// ---------------------------------------------------------------------------
// 1. Data JSON (untuk Preview Print atau Tabel)
// ---------------------------------------------------------------------------
$R->get('/api/v1/reports/data', function (array $p): void {
    $q = Validate::query();
    $module = (string)($q['type'] ?? 'contacts');
    $result = reports_fetch_data($module, $q, Auth::require());
    ApiResponse::ok($result);
});

// ---------------------------------------------------------------------------
// 2. Export File (XLSX / CSV)
// ---------------------------------------------------------------------------
$R->get('/api/v1/reports/export', function (array $p): void {
    $q = Validate::query();
    $module = (string)($q['type'] ?? 'contacts');
    $format = strtolower((string)($q['format'] ?? 'xlsx'));
    $result = reports_fetch_data($module, $q, Auth::require());

    Audit::log('report.exported', 'reports', null, ['module' => $module, 'format' => $format]);

    $timestamp = date('Ymd_His');
    $filename = "laporan_{$module}_{$timestamp}";

    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        // UTF-8 BOM agar Excel membuka CSV langsung tanpa karakter berantakan
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($out, $result['headers']);
        foreach ($result['rows'] as $row) {
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }

    // Default XLSX
    $sheetRows = [];
    $sheetRows[] = $result['headers'];
    foreach ($result['rows'] as $row) {
        $sheetRows[] = array_values($row);
    }

    $binary = Xlsx::write([
        substr($result['title'], 0, 31) => $sheetRows
    ]);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
    header('Content-Length: ' . strlen($binary));
    header('Pragma: no-cache');
    header('Expires: 0');
    echo $binary;
    exit;
});

// ---------------------------------------------------------------------------
// 3. Download Template Import (Kontak)
// ---------------------------------------------------------------------------
$R->get('/api/v1/reports/template', function (array $p): void {
    $q = Validate::query();
    $type = (string)($q['type'] ?? 'contacts');
    $format = strtolower((string)($q['format'] ?? 'xlsx'));

    $headers = ['nomor_whatsapp', 'nama', 'kategori'];
    $sample = [
        ['6281234567890', 'Budi Santoso', 'pelanggan'],
        ['085712345678', 'Siti Rahma', 'prospek'],
        ['+628991234567', 'Toko Berkah', 'reseller']
    ];

    $filename = "template_import_{$type}_" . date('Ymd');

    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($out, $headers);
        foreach ($sample as $r) {
            fputcsv($out, $r);
        }
        fclose($out);
        exit;
    }

    $rows = array_merge([$headers], $sample);
    $binary = Xlsx::write(['Template Import' => $rows]);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
    header('Content-Length: ' . strlen($binary));
    echo $binary;
    exit;
});

// ---------------------------------------------------------------------------
// 4. Import Data (Kontak)
// ---------------------------------------------------------------------------
$R->post('/api/v1/reports/import', function (array $p): void {
    $body = Validate::body();
    $type = (string)($body['type'] ?? 'contacts');
    $base64 = (string)($body['file_data'] ?? '');
    $filename = (string)($body['file_name'] ?? 'import.xlsx');

    if ($type !== 'contacts') {
        ApiResponse::fail("Import saat ini khusus untuk modul kontak.", 400);
    }

    if ($base64 === '') {
        ApiResponse::fail("File spreadsheet tidak boleh kosong.", 400);
    }

    // Decode base64
    if (strpos($base64, ',') !== false) {
        $base64 = explode(',', $base64)[1];
    }
    $binary = base64_decode($base64, true);
    if ($binary === false || strlen($binary) === 0) {
        ApiResponse::fail("Gagal membaca file yang diunggah.", 400);
    }

    $parsedRows = [];
    $isXlsx = Xlsx::isXlsx($binary);

    if ($isXlsx) {
        try {
            $sheets = Xlsx::read($binary);
            $firstSheet = reset($sheets);
            if (is_array($firstSheet)) {
                $parsedRows = $firstSheet;
            }
        } catch (Throwable $e) {
            ApiResponse::fail("Format Excel (.xlsx) rusak atau tidak valid: " . $e->getMessage(), 400);
        }
    } else {
        // Anggap CSV/TSV
        $lines = preg_split("/\r\n|\n|\r/", $binary);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') continue;
            $sep = strpos($line, "\t") !== false ? "\t" : (strpos($line, ';') !== false ? ';' : ',');
            $parsedRows[] = str_getcsv($line, $sep);
        }
    }

    if (empty($parsedRows)) {
        ApiResponse::fail("File tidak memiliki baris data apapun.", 400);
    }

    // Deteksi header kolom
    $headerRow = array_shift($parsedRows);
    $map = [];
    foreach ($headerRow as $idx => $colName) {
        $c = strtolower(trim((string)$colName));
        $c = str_replace([' ', '-', '_'], '', $c);
        if (in_array($c, ['nomor', 'nomorwhatsapp', 'phone', 'telepon', 'nohp', 'hp', 'wa', 'nowa', 'phonenumber'], true)) {
            $map['phone'] = $idx;
        } elseif (in_array($c, ['nama', 'name', 'namakontak', 'fullname', 'displayname'], true)) {
            $map['name'] = $idx;
        } elseif (in_array($c, ['kategori', 'category', 'grup', 'group'], true)) {
            $map['category'] = $idx;
        }
    }

    if (!isset($map['phone'])) {
        $map['phone'] = 0;
        if (count($headerRow) > 1) $map['name'] = 1;
        if (count($headerRow) > 2) $map['category'] = 2;
    }

    $imported = 0;
    $updated = 0;
    $failed = 0;
    $errors = [];

    $now = date('Y-m-d H:i:s');

    foreach ($parsedRows as $lineIdx => $row) {
        $rawPhone = trim((string)($row[$map['phone']] ?? ''));
        if ($rawPhone === '') continue;

        try {
            $phone = Validate::normalizePhone($rawPhone);
        } catch (Throwable $e) {
            $failed++;
            if (count($errors) < 5) {
                $errors[] = "Baris " . ($lineIdx + 2) . ": Nomor '$rawPhone' tidak valid.";
            }
            continue;
        }

        $name = isset($map['name']) ? trim((string)($row[$map['name']] ?? '')) : '';
        $category = isset($map['category']) ? trim((string)($row[$map['category']] ?? '')) : '';

        // JID WhatsApp format: 628xxx@s.whatsapp.net
        $jid = $phone . '@s.whatsapp.net';

        $hasil = Repo::contacts()->importUpsert($phone, $jid, $name, $category, $now, (int) Auth::require()['id']);
        if ($hasil === 'updated') {
            $updated++;
        } else {
            $imported++;
        }
    }

    Audit::log('contacts.imported', 'contacts', null, [
        'imported' => $imported,
        'updated' => $updated,
        'failed' => $failed,
        'filename' => $filename
    ]);

    ApiResponse::ok([
        'total_processed' => $imported + $updated + $failed,
        'imported' => $imported,
        'updated' => $updated,
        'failed' => $failed,
        'sample_errors' => $errors
    ]);
});
