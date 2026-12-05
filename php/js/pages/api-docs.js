/* Dokumentasi koneksi WA Contact Saver untuk Superadmin. */
const PageApiDocs = {
  title: 'Dokumentasi API',
  sub: 'Panduan koneksi WA Contact Saver ke WA Gateway',

  async render() {
    const me = await Api.me();
    if (!me || me.role !== 'superadmin') {
      return { node: el('div', {}, [emptyState('Halaman khusus Superadmin')]), ctx: {} };
    }
    setHeadActions(null);
    return {
      node: el('div', { class: 'grid', style: 'gap:16px' }, [
        el('div', { class: 'card' }, [
          el('div', { class: 'card-head' }, [el('h3', { text: 'Hubungkan WA Contact Saver' })]),
          el('div', { class: 'card-body' }, [
            el('p', { text: 'Kirim kontak dari WA Contact Saver langsung ke buku kontak WA Gateway. Kontak yang masuk bisa dipilih di Blast & Schedule.' }),
            el('ol', { style: 'padding-left:22px;line-height:1.9' }, [
              el('li', { text: 'Buka Pengaturan → API Token Integrasi.' }),
              el('li', { text: 'Klik Tampilkan / Salin, verifikasi password Superadmin, lalu salin token.' }),
              el('li', { text: 'Masukkan token dan URL endpoint di pengaturan integrasi WA Contact Saver.' }),
              el('li', { text: 'Kirim request POST dengan header Bearer dan body JSON seperti contoh di bawah.' })
            ]),
            el('div', { class: 'alert alert-warn' }, [
              el('strong', { text: 'Jaga token. ' }),
              'Token memberi akses sebagai Superadmin. Simpan di konfigurasi privat WA Contact Saver dan gunakan HTTPS.'
            ])
          ])
        ]),
        el('div', { class: 'card' }, [
          el('div', { class: 'card-head' }, [el('h3', { text: 'Endpoint Import Kontak' })]),
          el('div', { class: 'card-body' }, [
            codeBlock('POST https://wablast.mikro.co.id/api.php/api/v1/blast/import-json/contacts'),
            codeBlock('Authorization: Bearer <API_TOKEN_SUPERADMIN>\nContent-Type: application/json'),
            el('p', { text: 'Maksimal 5.000 kontak per request. Nomor dapat memakai phone, phone_number, atau nomor. Nama dapat memakai name, display_name, atau nama.' }),
            codeBlock(JSON.stringify({ contacts: [
              { phone_number: '081234567890', display_name: 'Budi' },
              { phone: '+6281398765432', name: 'Sari' }
            ] }, null, 2)),
            el('p', { text: 'Nomor yang valid dinormalisasi. Response sukses mengembalikan jumlah kontak yang diproses. Buka menu Kontak atau pilih Blast & Schedule → Kontak untuk menggunakannya.' })
          ])
        ]),
        el('div', { class: 'card' }, [
          el('div', { class: 'card-head' }, [el('h3', { text: 'Contoh Request' })]),
          el('div', { class: 'card-body' }, [
            codeBlock('curl -X POST "https://wablast.mikro.co.id/api.php/api/v1/blast/import-json/contacts" \\\n+  -H "Authorization: Bearer $WABLAST_API_TOKEN" \\\n+  -H "Content-Type: application/json" \\\n+  --data \'{"contacts":[{"phone_number":"081234567890","display_name":"Budi"}]}\''),
            el('p', { text: 'HTTP 401 berarti token hilang/tidak valid. HTTP 403 berarti token valid tetapi akunnya bukan Superadmin.' }),
            el('p', { class: 'help', text: 'Import file JSON di menu Blast hanya memuat penerima ke form. Endpoint di halaman ini mengirim data dari aplikasi lain dan menyimpannya ke Contact Management.' })
          ])
        ])
      ]),
      ctx: {}
    };
  }
};

function codeBlock(text) {
  return el('pre', { style: 'white-space:pre-wrap;overflow-wrap:anywhere;background:var(--surface-2);padding:14px;border-radius:10px;margin:10px 0;font-size:13px' }, [
    el('code', { text: text })
  ]);
}
