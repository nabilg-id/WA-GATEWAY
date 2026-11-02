# tidak_dipakai

Berkas di folder ini **tidak dipakai lagi** dan **tidak ikut diupload** ke hosting.
Folder ini ada di luar `php/`, jadi salinan untuk hosting (isi `php/`) tidak
memuatnya.

## Isi

- `php/js/pages/jadwal.js`: halaman lama WA Schedule. Sudah digabung ke
  **Blast & Schedule** (`php/js/pages/blast.js`). Route `#/jadwal` dan tag
  script-nya sudah dihapus dari `app.js` dan `app.html`.
- `tests/unit/jadwalInputMode.test.js`, `jadwalPage.test.js`,
  `scheduleTemplate.test.js`, `xlsxUpload.test.js`: test khusus halaman itu.
  Tidak dijalankan `npm test` lagi.

## Yang TIDAK ada di sini

Backend jadwal (`routes/schedule.php`, `ScheduleRepo`, `/api/v1/schedules`)
tetap di `php/`. Dipakai dispatcher dan impor Blast & Schedule.

## Mengembalikan

Kalau perlu dipakai lagi: `git mv tidak_dipakai/php/js/pages/jadwal.js php/js/pages/`,
lalu tambahkan kembali route dan tag script-nya.
