'use strict';

/**
 * Endpoint kompatibilitas GET /send-message?tujuan=&pesan=&device_id=.
 *
 * Endpoint ini ada di versi lama proyek ini (index.js.bak, arsitektur sebelum
 * pindah ke api.php + dashboard di hosting). Masih dipakai banyak aplikasi
 * eksternal yang sudah berjalan, jadi dikembalikan PERSIS sama: nama
 * parameter (tujuan, pesan, device_id, session) dan bentuk respons JSON-nya
 * tidak diubah sedikit pun - aplikasi lama tidak perlu disentuh.
 *
 * Sengaja TANPA token. Ini keputusan operator (bukan default aman): siapa
 * pun yang tahu device_id bisa kirim pesan dari device itu lewat endpoint
 * ini. Jangan dijadikan contoh pola untuk endpoint baru.
 *
 * Dipisah dari index.js supaya bisa diuji tanpa menyalakan Express/Baileys
 * sungguhan - pola yang sama dengan handleMessage(deviceCode, sock, msg, gw)
 * di src/whatsapp/handler.js.
 */

/**
 * @param {{tujuan?: string, pesan?: string, device_id?: string, session?: string}} query
 * @param {{sessionManager: {get: (code: string) => object|null}, gateway: {reportMessage: Function}}} deps
 * @returns {Promise<{httpStatus: number, body: object}>}
 */
async function sendMessageQuery(query, deps) {
  const q = query || {};
  // session= menang atas device_id= - urutan yang sama dengan versi lama.
  const deviceCode = q.session || q.device_id;
  const number = q.tujuan;
  const text = q.pesan;

  if (!deviceCode || !number || !text) {
    return {
      httpStatus: 400,
      body: { error: 'Pastikan parameter "?device_id=[id]", "?tujuan=[nomor]" dan "?pesan=[isi]"' },
    };
  }

  const sock = deps.sessionManager.get(deviceCode);
  if (!sock) {
    return {
      httpStatus: 500,
      body: { status: false, error: 'Session ' + deviceCode + ' tidak valid/belum terkoneksi.' },
    };
  }

  const to = number.indexOf('@') !== -1 ? number : number + '@s.whatsapp.net';

  try {
    const waMsg = await sock.sendMessage(to, { text: text });

    // Lapor ke Riwayat/Home supaya pesan lewat jalur ini tidak jadi titik
    // buta operator. Tidak di-await: aplikasi pemanggil mengharapkan respons
    // secepat endpoint lama, dan kegagalan lapor TIDAK boleh menggagalkan itu.
    deps.gateway.reportMessage(deviceCode, {
      direction: 'out',
      sender_jid: sock.user ? sock.user.id : deviceCode,
      chat_jid: to,
      target_phone: number,
      text: text,
      message_type: 'text',
      source: 'api',
      status: 'sent',
      is_reply: 0,
      wa_message_id: waMsg && waMsg.key && waMsg.key.id ? waMsg.key.id : null,
    }).catch(function (e) {
      console.error('[send-message] lapor ke riwayat gagal:', e.message);
    });

    return { httpStatus: 200, body: { status: true, message: 'Pesan berhasil dikirim via GET!' } };
  } catch (e) {
    const msg = e && e.message ? e.message : String(e);
    console.error('[send-message] gagal kirim:', msg);
    return { httpStatus: 500, body: { status: false, message: 'error saat kirim, ' + msg } };
  }
}

module.exports = { sendMessageQuery };
