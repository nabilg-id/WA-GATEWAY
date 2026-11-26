<?php
declare(strict_types=1);

/**
 * CAMPAIGN DISPATCH MODULE (Deep Module)
 *
 * Mengkonsolidasikan seluruh siklus hidup kampanye massal (Blast & Schedule):
 * - Normalisasi kontak & validasi batch anti-blacklist
 * - Perhitungan interval jeda acak (anti-banned delay policy dengan jitter)
 * - Atomic transaction batch insertion (broadcast_campaigns, recipients, scheduled_messages)
 * - Pembatalan kampanye multi-state (pending & queued message_queue)
 * - Pemrosesan pesan jatuh tempo (due queue processing)
 *
 * Modul ini menyediakan antarmuka sempit (small interface) dengan leverage tinggi
 * bagi pemanggil (REST API route, cron job, worker) dan mengisolasi detail SQL.
 */
final class CampaignDispatch
{
    /**
     * Daftarkan kampanye blast baru beserta seluruh antrean penerimanya secara atomik.
     *
     * @param array{
     *     name?: string,
     *     device_code: string,
     *     message: string,
     *     delay_min_sec?: int,
     *     delay_max_sec?: int,
     *     start_at?: string,
     *     recurrence_type?: string,
     *     recurrence_days?: string,
     *     created_by?: int|null
     * } $data
     * @param array<int, array{phone: string, name?: string, message?: string}> $recipients
     * @return array{id: int, name: string, total_contacts: int, skipped: int}
     * @throws InvalidArgumentException|Throwable
     */
    public static function createCampaign(array $data, array $recipients): array
    {
        $filtered = BlastRepo::filterRecipients($recipients, isset($data['created_by']) ? (int) $data['created_by'] : null);
        if (empty($filtered['items'])) {
            throw new InvalidArgumentException('recipients: Tidak ada nomor tujuan yang sah (kosong, tidak valid, atau semuanya di blacklist).');
        }

        $res = BlastRepo::createCampaign($data, $filtered['items']);
        $res['skipped'] = $filtered['skipped'];

        // Sinkronisasi otomatis ke Contact Management
        $sender = Repo::devices()->findByCode((string) ($data['device_code'] ?? ''));
        Repo::contacts()->saveFromBlast($filtered['items'], $sender ? (int) $sender['id'] : null);

        return $res;
    }

    /**
     * Batalkan seluruh pesan dalam kampanye yang belum terkirim (pending dan queued).
     *
     * @param int $campaignId
     * @param string $reason
     * @return array{cancelled: int}
     */
    public static function cancelCampaign(int $campaignId, string $reason = 'Dihentikan dari dashboard'): array
    {
        return BlastRepo::cancelCampaign($campaignId, $reason);
    }

    /**
     * Ambil ringkasan statistik kampanye untuk pengguna tertentu.
     *
     * @param array<string, mixed>|null $viewer
     * @return array{sent: int, failed: int, pending: int, cancelled: int, total: int}
     */
    public static function getStats(?array $viewer = null): array
    {
        return BlastRepo::stats($viewer);
    }

    /**
     * Ambil daftar kampanye dengan filter pencarian dan pembatasan hak akses.
     *
     * @param int $limit
     * @param int $offset
     * @param array<string, mixed> $filter
     * @param array<string, mixed>|null $viewer
     * @return array{items: array<int, mixed>, total: int}
     */
    public static function listCampaigns(int $limit = 50, int $offset = 0, array $filter = [], ?array $viewer = null): array
    {
        return BlastRepo::listCampaigns($limit, $offset, $filter, $viewer);
    }
}
