# WA-Gateway — Changelog

Riwayat perubahan dari konsep awal sampai sekarang. Bagian paling atas
menyimpan entri terbaru.

## 2026-11-09 - Strip akun demo dibuat lebih mencolok

### Yang diubah (`php/css/app.css`)
- Warna strip Mode Akun Demo dibuat lebih berani: terang memakai gradien magenta ke oranye dengan tombol putih, gelap memakai ungu ke merah marun dengan tombol kuning emas.
- Tombol "Lihat Paket Diskon 70%" berdenyut pelan agar menarik perhatian. Denyut dimatikan untuk pengguna yang memilih mengurangi animasi (`prefers-reduced-motion`).
- Kontras teks putih di atas gradien dibuat cukup untuk dibaca.

### Validasi
- Browser (lingkungan uji): strip terang dan gelap diambil ulang, tombol terlihat jelas.
- `php tests/run.php` semua suite lulus.

## 2026-11-09 - Kartu pemberitahuan per menu; Home menyembunyikan ringkasan sampai ada device

### Yang ditambahkan
- `js/core/pemberitahuan.js`: kartu panduan singkat untuk setiap menu, gaya kartu krem bergaris tebal dengan tombol X kuning. Setiap kartu punya tempat video panduan bertuliskan "Segera hadir", untuk diganti video YouTube nanti.
- Tombol utama di kartu membawa user ke aksi menu itu. Contoh: kartu Home dan Devices punya tombol "Buat Device" yang membuka form tambah device. Menu lain memakai tombol "Mengerti".
- Kartu muncul sekali per menu per sesi browser (`sessionStorage`), supaya tidak mengganggu saat bolak-balik antar menu.

### Yang diubah
- `js/core/router.js`: setelah halaman dipasang, router memanggil kartu pemberitahuan untuk menu itu.
- `js/pages/home.js`: kalau belum ada device, ringkasan menu disembunyikan dan diganti ajakan membuat device.
- `app.html`: memuat `pemberitahuan.js` sebelum `app.js`.
- `css/app.css`: gaya kartu dengan variabel tema (terang dan gelap).

### Validasi
- Browser (lingkungan uji): admin tanpa device masuk Home. Kartu muncul, ringkasan tersembunyi, tombol "Buat Device" membuka form tambah device. Di mode gelap, kartu di menu Blast juga tampil rapi.
- `php/tests/test_pemberitahuan.php` (22 assertion): setiap menu punya teks, router memanggil kartu, script dimuat sebelum app.js, dan Home punya logika tanpa device. Mutasi: pemanggilan di router dihapus, 2 assertion gagal. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus.

### Catatan
- Kartu muncul sekali per menu per sesi browser. Kalau mau setiap kali masuk menu, tinggal hapus pengecekan `pbSudahDilihat`.
- Video panduan belum ada.

## 2026-11-09 - Tombol Google di mode gelap: selalu varian terang

### Masalah
- Di mode gelap, tombol "Daftar dengan Google" / "Masuk dengan Google" tampil dengan bingkai putih yang janggal. Tombol itu adalah iframe resmi Google. Latar iframe tidak bisa diatur dari CSS, jadi bingkai putih tidak bisa dihilangkan dengan CSS.

### Perbaikan
- `index.html`: tombol Google selalu dirender dengan varian `outline` (terang), di kedua mode. Varian ini resmi dari Google, dan bentuknya bersih di gelap maupun terang.

### Validasi
- Browser (lingkungan uji): tombol di mode gelap dan terang tampil rapi, tanpa bingkai putih.
- `php/tests/test_ui_css.php`: 1 assertion baru. Tidak ada `filled_black` di halaman login.
- `php tests/run.php` semua suite lulus.

## 2026-11-09 - Superadmin bisa menghapus admin; aturan "terakhir" hanya untuk superadmin

### Yang berubah
- Sebelumnya `Auth::hapusUser` menolak menghapus admin aktif terakhir, dengan pesan "Tidak bisa menghapus admin aktif terakhir", walaupun admin itu tidak punya data. Sekarang admin tanpa data bisa dihapus superadmin.
- Aturan "superadmin aktif terakhir" tetap dijaga, supaya platform tidak terkunci.
- Admin yang masih punya data (device, operator, jadwal, blast, template, antrean, kontak) tetap tidak bisa dihapus. Pesannya menyebut data yang masih menempel. Ini dijaga `pemakaianUser`, bukan aturan terakhir.

### Yang tidak berubah
- Menurunkan atau menonaktifkan admin aktif terakhir dari Kelola User masih dilarang (`updateByAdmin`). Itu aturan terpisah, dan belum diubah.

### Validasi
- Browser (lingkungan uji): superadmin menghapus admin tanpa data dari Kelola User. Pesan "User dihapus.", baris hilang, dan database bersih.
- `php/tests/test_role_boundaries.php`: 2 assertion baru (admin tanpa data boleh dihapus, dan aturan terakhir hanya untuk superadmin). Mutasi ke aturan lama membuat assertion sumber gagal. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus.

## 2026-11-09 - Form masuk dan daftar: ikon kalender jelas, tombol lihat password, peran hanya untuk superadmin

### Yang diperbaiki
- **Ikon kalender di Tanggal lahir** (form daftar) terlalu pudar dan hampir tidak terlihat. Sekarang ikonnya penuh dan jelas.
- **Tombol mata di password.** Ada di tiga kolom: password masuk, password daftar, dan ulangi password. Tombol ini menampilkan atau menyembunyikan isi password, supaya user tahu kalau salah ketik. Ikon dan label tombol berganti sesuai keadaan.
- **Peran di kartu Akun Pengaturan** hanya tampil untuk superadmin. Admin dan operator tidak melihat barisnya.

### Validasi
- Browser (lingkungan uji): tombol mata mengubah tipe input dari `password` ke `text` dan kembali. Form daftar menampilkan ikon kalender yang jelas. Akun admin tidak melihat baris Peran.
- `php/tests/test_ui_css.php`: 4 assertion baru.
- `php tests/run.php` semua suite lulus.

## 2026-11-09 - Bagian pemilik di migrasi tidak gagal di database lama yang belum punya kolom created_by

### Masalah
- Baris `UPDATE session_backups SET created_by = ...` di bagian 2 migrasi gagal dengan "Unknown column" di database yang tabelnya sudah ada tapi belum punya kolom `created_by`. `CREATE TABLE IF NOT EXISTS` tidak menambah kolom ke tabel yang sudah ada.
- Lima tabel lain di bagian yang sama (devices, message_queue, scheduled_messages, broadcast_campaigns, message_templates) punya risiko yang sama.

### Perbaikan
- Sebelum setiap UPDATE, migrasi mengecek apakah kolom `created_by` ada. Kalau belum, kolom ditambahkan dulu (`INT UNSIGNED NULL`, sama dengan schema). Pola ini sama dengan bagian device-id. Aman dijalankan ulang.

### Validasi
- Database uji: `created_by` di `session_backups` dihapus (simulasi database lama), lalu migrasi dijalankan. Kolom kembali, tidak ada error. Jalankan ulang tidak mengubah apa pun.
- `php tests/run.php` semua suite lulus.

## 2026-11-09 - Migrasi device-id masuk file gabungan; tiga file migrasi kecil dihapus

### Yang ditemukan
- Empat file migrasi kecil masih ada di `install/`: `device-id`, `avatar-gender`, `contacts-owner`, `owner-quota`.
  - `avatar-gender`, `contacts-owner`, dan `owner-quota` sudah tercakup di migrasi gabungan (bagian skema). Isinya sama dan aman dijalankan ulang.
  - `device-id` **belum** tercakup. Itu yang membuat pindah ID device di dashboard gagal dengan error 1451 di database lama, karena FK `messages` dan `auto_replies` masih `RESTRICT`. Instalasi baru tidak kena karena `schema.sql` sudah benar.

### Yang diubah
- `install/migrasi-2026-11-semua.sql`: bagian 1B baru berisi migrasi device-id (idempotent: FK hanya diubah kalau belum CASCADE).
- Dihapus: `migration-2026-11-avatar-gender.sql`, `migration-2026-11-contacts-owner.sql`, `migration-2026-11-owner-quota.sql`.
- `migration-2026-10-device-id.sql` **tetap ada**, karena `php/tests/prepare_http_test.php` memakainya untuk menyiapkan database uji. Versi di hosting tetap cukup menjalankan `migrasi-2026-11-semua.sql`.

### Validasi
- Database uji dengan FK `RESTRICT` (kondisi hosting lama): pindah ID device gagal dengan error 1451. Setelah migrasi, FK `CASCADE`, pindah ID berhasil, dan pesan ikut pindah.
- `php/tests/test_device_id.php`: 2 assertion baru. Mutasi FK ke `RESTRICT` membuat keduanya gagal. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus.

### Untuk deploy
- Hanya perlu menjalankan `migrasi-2026-11-semua.sql` sekali. Tidak perlu menjalankan file kecil lain.

## 2026-11-09 - Migrasi digabung jadi satu file; panduan deploy hosting

### Yang berubah
- Empat file migrasi (`gabungan`, `pemilik-superadmin`, `admin-pro`, `hapus-grup`) digabung menjadi satu: `php/install/migrasi-2026-11-semua.sql`. Urutannya sudah diatur di dalam file: skema, pemilik, admin Pro, lalu hapus grup.
- `admin-pro` sekarang ditandai di `settings` (`MIG_2026_11_ADMIN_PRO`). Dengan begitu, menjalankan ulang migrasi tidak menaikkan pendaftar uji coba yang dibuat setelahnya ke Pro. Ini penting, karena pendaftar baru sekarang juga berpaket demo 1/1.
- Empat file lama dihapus dari repo. Masih bisa dilihat di riwayat git.

### Validasi migrasi
- Database uji dengan kasus: admin lama demo 1/1, device tanpa pemilik, dan pesan grup.
  - Jalan pertama: admin lama jadi Pro 3/5, device pindah ke superadmin, grup terhapus (dibackup).
  - Jalan kedua: tidak ada perubahan. Pendaftar baru tetap demo 1/1.
- `php tests/run.php` semua suite lulus.

### Panduan deploy hosting
1. **Backup database** dulu (phpMyAdmin > Export).
2. **Upload file aplikasi.** Daftar file yang berubah sejak commit terakhir yang Anda deploy:
   `git diff --name-only <commit-deploy-terakhir> HEAD -- php/ ':!php/tests'`
   Jangan upload `config.php` hosting, `tests/`, atau berkas kredensial. Hapus `php/install/migrasi-2026-11-gabungan.sql` dan file migrasi lama di hosting kalau masih ada.
3. **Jalankan migrasi satu kali:** phpMyAdmin > database Anda > tab SQL > tempel isi `migrasi-2026-11-semua.sql` > Kirim. Cek tidak ada error merah.
4. **Cek:** login sebagai superadmin, buka Devices dan Pengaturan. Daftar satu akun uji dan pastikan label ADMIN dan tombol Buat Device tampil.

### Belum diuji
- DELETE dan PUT di hosting belum pernah diuji. Kalau diblokir, edit dan hapus gagal. Uji dengan satu aksi ubah dan satu hapus setelah deploy.

## 2026-11-09 - Device yang sudah dihapus tidak lagi dihitung sebagai kuota

### Yang diperbaiki
- Hapus device memakai soft delete (`deleted_at` diisi, barisnya tetap ada). Penghitung kuota di `routes/devices.php` tidak memfilter `deleted_at`, jadi device yang sudah dihapus tetap dihitung. Akibatnya pendaftar demo (1 perangkat) yang menghapus device pertamanya tidak bisa membuat device lagi, dengan pesan "Akun Demo dibatasi maksimal 1 perangkat".
- Penghitung pemakaian di `Auth::pemakaianUser` (dipakai pengecekan hapus user di Kelola User) punya bug yang sama. Akun yang device-nya sudah dihapus bisa terblokir saat dihapus. Sekarang juga hanya menghitung device aktif.

### Validasi
- Browser (lingkungan uji): daftar akun kedua, buat device, hapus, buat lagi (berhasil), lalu device ketiga ditolak dengan batas 1 device aktif. Sebelum perbaikan, langkah "buat lagi" ditolak.
- `php/tests/test_paket_operator.php` (4 assertion baru, total 17). Mutasi: filter dihapus dari `Auth::pemakaianUser` (2 assertion gagal) dan dari `routes/devices.php` (1 assertion gagal). Keduanya dipulihkan dan identik.
- `php tests/run.php` semua suite lulus.

### Catatan
- Kelola User menampilkan "Limit WA" sebagai batas, bukan jumlah yang terpakai. Itu sudah benar dan tidak diubah.

## 2026-11-09 - Pendaftar publik menjadi admin paket demo (bisa mencoba fitur device)

### Keputusan
- Sebelumnya pendaftar kedua dan seterusnya selalu operator tanpa owner. Akun seperti itu tidak bisa membuat device, jadi uji coba tidak bisa mencoba fitur utama.
- Sekarang pendaftar publik (form daftar dan login Google) menjadi **admin (pemilik bisnis) dengan paket demo**: 1 perangkat, 1 staf, blast demo 20 nomor. Akun pertama tetap admin dengan paket default (bootstrap).
- Ini membalik komentar keamanan lama di `lib/auth.php` ("pendaftaran terbuka tidak boleh bisa naik jadi admin"). Yang dibuka sekarang hanya admin paket demo. Paket Pro atau Lifetime tetap hanya dari superadmin. Data antar pendaftar tetap terpisah, karena setiap admin hanya melihat miliknya dan operator-nya.

### Yang diubah
- `lib/auth.php`: `Auth::register` memberi role admin dan paket demo untuk pendaftar kedua+. Docblock ikut diperbarui.
- `lib/google_auth.php`: sama untuk pendaftaran Google.
- `php/tests/test_register.php`: assertion pendaftar kedua sampai keempat diubah menjadi admin paket demo, dengan cek paket 1 perangkat dan 1 staf di database. Tes ini tidak ikut `run.php` karena bagian HTTP-nya menulis ke database asli.
- `php/tests/test_paket_operator.php`: 5 assertion baru untuk aturan pendaftaran. Mutasi: role dikembalikan ke operator, 1 assertion gagal. File dipulihkan dan identik.

### Validasi
- Browser (lingkungan uji): dua akun baru didaftarkan lewat form publik. Pesan "Akun dibuat sebagai admin", label ADMIN, tombol Buat Device terlihat.
- Device pertama berhasil. Device kedua ditolak dengan "Akun Demo dibatasi maksimal 1 perangkat WhatsApp".
- `php tests/run.php` semua suite lulus.

### Catatan
- Database asli: satu akun uji sisa dari `test_register.php` (`zz_reg_*`) dihapus setelah memastikan tidak ada data yang merujuknya. Tes bagian HTTP tidak membersihkan dirinya sendiri bila gagal di tengah, jadi sebaiknya tidak dijalankan lagi terhadap database asli.
- Akun yang sudah ada tidak berubah.

## 2026-11-09 - Operator mengikuti paket owner (admin), bukan paket demo sendiri

### Yang diperbaiki
- **Operator di bawah admin Pro tetap diperlakukan sebagai demo.** Operator dibuat dengan paket kosong, jadi baris operator jatuh ke default `demo`. Akibatnya operator melihat banner "Mode Akun Demo", label "MEMBER (AKUN DEMO)", dan batas demo (blast maksimal 20 nomor, 1 perangkat).
- Sekarang operator memakai paket owner-nya. Admin Pro berarti operatornya Pro. Operator tanpa owner aktif, dan admin sendiri, tetap memakai paketnya.
- Penyelesaiannya di satu tempat: `Auth::paketEfektif` dipanggil dari `Auth::user`. Banner, label, batas blast, dan kuota device membaca sumber yang sama.

### Yang tidak berubah
- Peran operator tetap: di Devices hanya bisa melihat, tidak bisa membuat device. Tombol "Buat Device" tersembunyi karena peran, bukan karena paket, dan itu sudah benar.
- Baris operator di database tidak diubah. Kolom paket di Kelola User masih menampilkan nilai baris operator, bukan paket owner.

### Validasi
- Browser (lingkungan uji): operator di bawah admin Pro login. Banner hilang, label "MEMBER / STAF CS".
- `php/tests/test_paket_operator.php` (9 assertion): operator di bawah Pro, di bawah demo, tanpa owner, owner nonaktif, dan admin tidak berubah. Mutasi: pemanggilan di `Auth::user` dihapus, 1 assertion gagal. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus.

## 2026-11-09 - Tombol Buat/Ubah Device tidak lagi terkunci setelah sukses; batas request admin 60 → 240

### Yang diperbaiki
- **Tombol "Buat Device" terkunci setelah device pertama.** Tombol dinonaktifkan saat submit, tapi jalur sukses tidak mengaktifkannya lagi. Akibatnya device kedua tidak bisa dibuat sampai halaman dimuat ulang. Bug yang sama ada di form ubah device.
- **Modal QR menutupi halaman setelah device dibuat.** QR dibuka otomatis, dan overlay-nya menahan klik ke tombol di belakangnya. Ini bukan diubah: user tinggal menutup modal QR, dan tombol kembali bisa dipakai. Tetap perlu dicatat karena terlihat seperti tombol terblokir.
- **"Terlalu banyak permintaan. Coba lagi dalam xx detik".** Batas `ADMIN_RATE_LIMIT` 60 per menit per user terlalu rendah, karena polling ikut terhitung. Halaman Devices saat ada device yang sedang menyambung memanggil `/devices` dua kali setiap 2 detik, ditambah polling QR setiap 3 detik. Gabungannya bisa mendekati 60 per menit dan memicu 429.

### Perubahan
- `js/pages/devices.js`: tombol tambah dan ubah device dibuka lagi saat sukses.
- `lib/ratelimit.php` dan `install/schema.sql`: default `ADMIN_RATE_LIMIT` naik dari 60 ke 240.
- `install/migrasi-2026-11-gabungan.sql`: menaikkan nilai 60 menjadi 240 untuk instalasi yang sudah ada. Hanya baris yang masih bernilai 60 yang diubah. Pengaturan lain tidak tersentuh.
- Database aplikasi lokal (`wa_gateway`): satu baris `ADMIN_RATE_LIMIT` diubah dari 60 ke 240, lewat perintah yang sama dengan migrasi.

### Validasi
- Browser (lingkungan uji): dua device dibuat berturut-turut. Tombol tetap aktif, dan kedua nama muncul di halaman.
- Polling modal QR selama 60 detik: 46 request, tanpa 429. Batas 240 memberi ruang yang cukup.
- `php/tests/test_qr_flow.php` (19 assertion, 5 baru). Mutasi: baris re-enable dihapus, 1 assertion gagal. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus.

## 2026-11-09 - Tes CLI tanpa WA_TEST_DB_NAME ditolak, tidak lagi menulis ke database aplikasi

### Yang diperbaiki
- `Db::testDbOverride`: di CLI, kalau `WA_TEST_DB_NAME` kosong, sekarang melempar exception. Sebelumnya koneksi jatuh diam-diam ke `wa_gateway` (database aplikasi), sehingga menjalankan satu file tes langsung (misalnya `php tests/test_blast.php`) bisa menulis data asli.
- Jalur HTTP (`api.php`, Apache) tidak berubah. `api.php` adalah satu-satunya pemanggil di luar tes, dan tidak lewat CLI.
- `php/tests/test_db_target.php`: assertion lama yang menyatakan "CLI tanpa env tetap ke database aplikasi" diganti dengan penolakan.

### Validasi
- Tes langsung tanpa env (`env -u WA_TEST_DB_NAME php tests/test_blast.php`): berhenti dengan pesan "WA_TEST_DB_NAME belum diset", exit 255, tanpa menyentuh database.
- Mutasi (perilaku lama dikembalikan): `test_db_target.php` gagal 1 assertion. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus.

## 2026-11-09 - QR tampil otomatis setelah device dibuat; pesan error untuk pengguna awam

### Yang diperbaiki
- **QR tidak muncul sendiri.** Setelah device dibuat, QR yang baru tersedia tidak digambar. Polling memanggil API tapi membuang hasilnya, jadi user harus menekan "Muat ulang". Sekarang polling menggambar QR setiap 3 detik, dan gambar hanya diganti kalau isinya berubah.
- **Polling menumpuk.** Setiap kali QR dibuka, poller lama tidak dihentikan, dan polling tetap jalan walau modal sudah ditutup. Sekarang poller lama dihentikan, dan polling berhenti saat modal ditutup.
- **Pesan error teknis.** Error sekarang diterjemahkan ke kalimat dengan langkah jelas:
  - Koneksi putus: periksa internet, lalu coba lagi.
  - Sesi habis: login ulang.
  - 403: minta pemilik akun.
  - 404: device mungkin sudah dihapus.
  - 429: tunggu sekitar satu menit.
  - 5xx: server bermasalah, coba lagi nanti.
- **Istilah teknis dihapus** dari teks untuk pengguna: "Node.js", "VPS", dan "session". Status `initializing` ditampilkan sebagai "Sedang disiapkan", bukan "Offline". Panduan scan memakai menu WhatsApp di HP.
- Dialog hapus dan restart device juga memakai bahasa biasa.

### Validasi
- Browser (Brave headless, lingkungan uji): modal QR dibuka saat QR belum ada, lalu QR diisi dari sisi server. QR muncul sendiri tanpa tombol apa pun.
- `php/tests/test_qr_flow.php` (14 assertion). Mutasi: polling dikembalikan ke versi lama, tes gagal. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus.

## 2026-11-09 - Strip promo premium (terang dan gelap), tombol Upgrade di header dihapus

### Yang diubah
- Tombol "Upgrade ke Pro" di header (di sebelah tombol tema) dihapus, beserta CSS `.btn-upgrade-pill` dan wiring-nya di `js/app.js`. Upgrade tetap bisa dilakukan lewat strip demo.
- Strip "Mode Akun Demo" dibuat ulang dengan variabel tema:
  - Terang: latar peach cerah, tombol charcoal dengan teks emas.
  - Gelap: latar cokelat gelap, tombol emas dengan teks gelap.
- Tombol "Lihat Paket Diskon 70%" lebih interaktif: naik sedikit saat disentuh, kilau melintas, tekan memberi efek mengecil, ada panah yang bergerak, dan fokus keyboard terlihat.
- Di ponsel, judul di atas dan tombol selebar penuh.

### Validasi
- Browser (Brave headless, lingkungan uji): mode terang dan gelap, desktop dan ponsel. Tombol header sudah tidak ada di kedua mode.
- `php/tests/test_ui_css.php`: assertion tombol strip diganti dengan variabel tema. Ditambah assertion untuk mode gelap dan penghapusan tombol header.
- `php tests/run.php` semua suite lulus.

## 2026-11-09 - Strip promo di atas header: judul dan satu tombol, tanpa deskripsi ganda

### Yang diubah
- Banner "Mode Akun Demo" dipindah ke paling atas, di atas header, dengan gaya strip promo mengikuti referensi "Claim Voucher": latar gradien cokelat-oranye dan tombol hitam bertulis putih.
- Deskripsi yang mengulang isi modal paket dihapus. Yang tampil hanya judul "Mode Akun Demo (Uji Coba Fitur)" dan tombol "Lihat Paket Diskon 70%".
- Warna strip memakai token baru `--promo-strip-dark` di `:root`, bersama `--promo-deep` yang sudah ada.

### Validasi
- Browser (Brave headless, lingkungan uji): strip tampil di atas header di desktop dan ponsel. Screenshot Beranda diambil ulang.
- `php/tests/test_ui_css.php`: 3 assertion baru (posisi strip di atas header, tidak ada deskripsi ganda, tombol hitam).
- `php tests/run.php` semua suite lulus.

## 2026-11-08 - Perbaikan dari tinjauan screenshot: bot operator, Pengaturan, modal paket, Beranda 1280px

### Yang diperbaiki
- **Bot Auto Reply, operator: "Device tidak ditemukan" di riwayat.** Penyebabnya: `GET /devices/{id}/replies` dan `GET /devices/{id}/ai-rules` memakai `devices_guard`, yaitu pemeriksaan tulis (`canAccessDevice`). Operator bisa melihat device pemiliknya di daftar, tapi pemeriksaan tulis menolaknya dengan 404. Sekarang kedua route GET memakai `devices_guard_baca` (aturan lihat, `bolehLihatPemilik`). Route tulis tetap `devices_guard`.
- **Bot Auto Reply, operator: "(undefined)" di pilihan device.** Operator tidak menerima `device_code` dan `pretty_phone`, sehingga label jadi "Nama (undefined)". Tanda kurung sekarang hanya muncul kalau ada nilainya (`js/pages/bot.js`).
- **Pengaturan, admin: kartu "Cadangan Sesi WhatsApp" terlihat.** Kartunya sekarang tidak dibuat untuk non-superadmin, dan `loadSessionBackups()` hanya dipanggil untuk superadmin. Kartu "Token Bridge Node.js" juga tidak lagi ikut grid untuk non-superadmin (sebelumnya hanya disembunyikan dengan kelas, sehingga tetap memakan slot grid). Route download backup tetap `requireSuperAdmin` dan daftar backup tetap dibatasi `Scope::owned`.
- **Pengaturan, superadmin: kartu "Aksi Terakhir" sendirian di baris ketiga.** Grid pengaturan sekarang 4 kolom di layar lebar, 2 kolom di tablet, dengan kartu terakhir yang sendirian dibentangkan penuh.
- **Modal paket di ponsel: dua tombol "×".** Tombol di markup tidak punya kelas `modal-x`, sehingga `wireModalDismiss` di `js/core/ui.js` menambah tombol kedua di header. Markup sekarang memakai kelas `modal-x`.
- **Beranda 1280px: judul "Contact Management" terpotong.** Kartu tiga kolom terlalu sempit untuk judul, badge, dan tombol Buka. Breakpoint tiga kolom dinaikkan dari 900px ke 1320px. Di bawahnya, dua kolom.

### Validasi
- Browser (Brave headless, lingkungan uji) dengan akun uji admin, superadmin, dan operator:
  - Pengaturan admin: 7 kartu. Superadmin: 9 kartu, kartu terakhir dibentangkan penuh.
  - Bot operator: label "Device Uji" tanpa "(undefined)". Riwayat: "Belum ada balasan otomatis".
  - Modal paket di ponsel: 1 tombol Tutup.
  - Beranda 1280px: tidak ada judul terpotong.
- `php/tests/test_bot_operator_read.php` (10 assertion). Mutasi: GET replies dikembalikan ke `devices_guard`, 1 assertion gagal. File dipulihkan dan identik.
- `php/tests/test_ui_css.php`: 2 assertion baru untuk grid pengaturan dan breakpoint Beranda.
- `php/tests/test_device_owner.php`: hitungan route satu-device sekarang menjumlahkan `devices_guard` dan `devices_guard_baca`. Angka 9 tetap, karena tujuannya memastikan tidak ada route yang lolos tanpa guard.
- `php tests/run.php` semua suite lulus.

## 2026-11-08 - Perapihan tampilan ponsel dan Beranda

### Yang diubah (`php/css/app.css`)
- Banner "Mode Akun Demo" di ponsel (di bawah 560px): teks dan tombol bertumpuk. Sebelumnya teks terhimpit di lebar sekitar 80px.
- Beranda: tujuh kartu tidak lagi menyisakan satu kartu sendirian di baris terakhir. Di tiga kolom dan di dua kolom (tablet), kartu terakhir yang sendirian dibentangkan penuh.
- Toolbar kartu di ponsel: dua kolom, dengan Dari dan Sampai masing-masing satu baris penuh. Kartu Beranda dikecualikan supaya judulnya tidak terdorong keluar. Regresi ini sempat terjadi saat pengerjaan dan tertangkap lewat screenshot.

### Validasi
- Screenshot dari lingkungan uji (`wa-gateway-test`) di lebar 1366, 800, dan 390px, diambil lewat Brave headless. Belum dicek di Chrome atau oleh Antigravity.
- `php/tests/test_ui_css.php` (blok "Tampilan ponsel dan Beranda", 5 assertion). Mutasi: pengecualian kartu Beranda dihapus, 1 assertion gagal. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus.

## 2026-11-08 - Kuota operator diuji dengan dua koneksi nyata (FOR UPDATE terbukti)

### Yang ditambahkan
- `php/tests/test_quota_concurrency.php`: mengunci baris admin di transaksi tes, lalu menjalankan dua worker (`php/tests/quota_worker.php`, proses PHP terpisah dengan koneksi sendiri) yang masing-masing mencoba membuat operator. Kedua worker harus tertahan di `FOR UPDATE` sampai kunci dilepas, dan hanya satu yang boleh lolos.

### Yang diubah
- `php/tests/test_owner_quota.php`: pemeriksaan "teks FOR UPDATE ada di auth.php" diganti rujukan ke tes dua koneksi. Pemeriksaan teks tidak membuktikan penguncian bekerja.

### Validasi
- Mutasi: `FOR UPDATE` dihapus dari `buatOperatorBerkuota`. Tes gagal 5 dari 5 assertion, dan tanpa penguncian dua operator tercipta untuk kuota satu. File dipulihkan dan identik, lalu tes lulus 5 dari 5.
- `php tests/run.php` semua suite lulus.

## 2026-11-08 - Halaman daftar jadwal; filter audit per kelompok di Pengaturan

### Yang ditambahkan
- Halaman **Jadwal** (`js/pages/jadwal.js`, menu di bawah Blast & Schedule): daftar pesan terjadwal dengan filter device, status, pencarian nomor atau isi, dan rentang tanggal jadwal. Kolom "Dibuat oleh" ikut. Hanya baca: ubah dan batal tetap lewat Blast & Schedule.
- Filter kelompok di kartu audit Pengaturan: Semua, Blast, Pesan, Jadwal, Template, Kontak. Memakai parameter `grup` yang sudah ada di server (`lib/audit.php`).

### Catatan
- Halaman Jadwal mengirim rentang tanggal sebagai `date_from`/`date_to`, nama yang dipakai endpoint. `readDateFilter` mengembalikan `from`/`to`, jadi tanpa pemetaan itu filter tanggal diabaikan diam-diam.
- Status jadwal (`queued` dan seterusnya) dipetakan sendiri di `jadwal.js`, tidak lewat `statusMeta` antrean.

### Validasi
- `php/tests/test_jadwal_ui.php` (19 assertion): halaman terdaftar di `app.html` dan `app.js`, query memakai `date_from`/`date_to`, halaman tidak memanggil ubah/batal/hapus, dan opsi filter audit cocok dengan kunci di `lib/audit.php`.
- Mutasi: pemetaan `date_from` dan pengiriman `grup` dimatikan, 2 assertion gagal. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus. Tampilan belum dicek di browser.

## 2026-11-08 - Setiap item menampilkan "Dibuat oleh" (nama operator atau admin)

### Yang ditambahkan
- `Scope::tambahPembuat($rows, $kolom)`: menambahkan `dibuat_oleh` (nama lengkap, atau username kalau nama lengkap kosong) ke tiap baris. Satu kueri untuk semua baris.
- Dipakai di daftar kampanye blast, kontak, template, dan jadwal. Kolom `created_by` untuk jadwal, blast, dan template. Untuk kontak yang dipakai kolom `owner_id`, yaitu pemilik buku kontaknya, yang juga pembuat untuk kontak manual.
- UI: kolom "Dibuat oleh" di tabel blast (`blast.js`), kontak (`contacts.js`), dan template (`template.js`). Kosong tampil sebagai "-".
- Audit: sudah menampilkan nama pelaku (`a.username`) untuk admin dan superadmin. Tidak berubah.

### Catatan
- Tabel jadwal (`/schedules`) belum punya halaman sendiri di UI. Jadwal tampil sebagai kampanye blast, jadi kolomnya ada di sana.
- Riwayat kirim (`kirim.js`) tidak diubah karena berisi pesan, bukan jadwal.

### Validasi
- `php/tests/test_role_boundaries.php` (bagian 16): nama pembuat benar, kosong tampil null, daftar jadwal admin memuat nama operator, dan ketiga tabel UI punya kolom "Dibuat oleh".
- `php tests/run.php` semua suite lulus. Tampilan belum dicek di browser.

## 2026-11-08 - Rekan operator saling mengubah; template ikut aturan operator; hapus hanya yang dibuat sendiri

### Aturan
- **Lihat dan ubah** (jadwal, blast, kontak, template): operator boleh pada item milik owner-nya, miliknya sendiri, dan milik rekan operator dengan owner yang sama.
- **Hapus** (jadwal, kontak, template): operator hanya pada item yang ia buat sendiri.
- **Admin owner** boleh menghapus template milik operator mana pun di bisnisnya. Ini berlaku juga untuk semua item lain yang sudah diatur sebelumnya.
- Semua aksi tercatat di audit log dengan nama pelakunya.

### Yang diubah
- `Auth::bolehUbahPemilik`: operator boleh ke rekan dengan owner yang sama (dicek di tabel users).
- `Auth::bolehLihatPemilik`, `Auth::bolehLihatBaris`: baru, untuk melihat item.
- `Scope::owned` untuk operator: daftar kini memuat rekan operator yang sama, supaya bisa diedit.
- `routes/schedule.php`: route template GET memakai lihat, PUT memakai ubah, DELETE memakai hapus.

### Validasi
- `php/tests/test_role_boundaries.php` (bagian 15): rekan boleh diubah tapi tidak dihapus, rekan terlihat di daftar, admin boleh menghapus template operator.
- Mutasi: aturan rekan dimatikan, 2 assertion gagal. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus. Tampilan belum dicek di browser.

## 2026-11-08 - Operator boleh mengubah jadwal, blast, dan kontak owner-nya; hapus hanya yang ia buat sendiri

### Aturan
- **Ubah dan batalkan** (jadwal, blast, kontak): operator boleh pada item milik owner-nya dan item yang ia buat sendiri. Item rekan operator tidak boleh.
- **Hapus** (jadwal, kontak): operator hanya boleh pada item yang ia buat sendiri. Item milik owner atau rekan tidak boleh dihapus operator. Admin dan superadmin tidak berubah.
- Semua aksi tercatat di audit log dengan `user_id` operator, sehingga owner melihat nama operator yang melakukannya.
- Templates belum termasuk. Tetap seperti sebelumnya.

### Yang diubah
- `Auth::bolehUbahPemilik`, `Auth::bolehHapusPemilik`, `Auth::bolehUbahBaris`, `Auth::bolehHapusBaris`.
- `routes/schedule.php`: PUT dan batalkan memakai ubah, DELETE memakai hapus.
- `routes/blast.php`: batalkan kampanye memakai ubah.
- `routes/contacts.php`: PUT memakai ubah, DELETE memakai hapus.

### Validasi
- `php/tests/test_role_boundaries.php` (bagian 14): operator mengubah item owner-nya, tidak menghapus item owner, menghapus item miliknya sendiri, dan tidak mengubah item rekan.
- `php/tests/test_tenant_access.php`: penanda route diperbarui ke aturan baru.
- `php tests/run.php` semua suite lulus. Tampilan belum dicek di browser.

## 2026-11-08 - Pindah pemilik: superadmin memindahkan semua data admin ke admin lain

### Yang ditambahkan
- `POST /api/v1/accounts/{id}/pindah-pemilik` (superadmin, CSRF, body `{ke}`). Memindahkan device, operator, jadwal, blast, template, antrean, backup sesi, dan kontak dari admin asal ke admin tujuan.
- `Auth::pindahPemilik`: semua atau tidak sama sekali (transaksi). Tujuan harus admin aktif dan bukan asalnya. Kalau ada kontak yang nomornya sudah ada di buku tujuan, pemindahan ditolak sebelum ada yang berubah, dan jumlahnya disebutkan.
- Dicatat di audit log (`user.data_pindah`) dengan jumlah per kelompok.
- Kelola User: untuk admin lain yang diedit, superadmin melihat pilihan admin tujuan dan tombol "Pindah Data".

### Validasi
- `php/tests/test_role_boundaries.php` (bagian 13): hanya superadmin, tujuan harus admin, asal dan tujuan tidak boleh sama, data benar-benar pindah, asal tidak punya data lagi, dan pemindahan yang ditolak tidak mengubah apa pun.
- `php tests/run.php` semua suite lulus. Tampilan belum dicek di browser.

## 2026-11-08 - Admin bisa diturunkan kalau sudah tidak punya data; aturan admin terakhir dihapus

### Penyebab
- Aturan lama memblokir penurunan admin kalau tidak ada admin aktif lain ("Tidak bisa menurunkan atau menonaktifkan admin aktif terakhir"). Aturan itu dibuat ketika admin adalah satu-satunya jalan untuk membuat admin lain. Sekarang superadmin mengelola sistem, jadi aturan itu hanya memblokir penurunan admin bisnis yang sah.

### Yang diubah
- Aturan admin terakhir dihapus.
- Admin yang diturunkan (bukan dinonaktifkan) harus sudah tidak punya data: device, operator, jadwal, blast, template, antrean, dan kontak. Kalau masih ada, penurunan ditolak dengan rincian. Alasannya sama dengan hapus user: data itu akan kehilangan pemilik.
- Superadmin aktif terakhir tetap dijaga.
- Hitungan data dipusatkan di `Auth::pemakaianUser` dan dipakai juga oleh hapus user.

### Validasi
- `php/tests/test_user_accounts.php`: admin tanpa data boleh diturunkan; admin yang masih punya operator ditolak. Tes lama yang menonaktifkan admin lain di database ditinggalkan.
- `php tests/run.php` semua suite lulus.

## 2026-11-08 - Ringkasan dashboard global hanya untuk superadmin

### Yang diperbaiki
- `GET /dashboard/summary` berisi angka dari semua tenant (total device, pesan, kontak, dan balasan). Sebelumnya admin bisa membacanya. Sekarang `requireSuperAdmin`. Endpoint ini tidak dipakai halaman mana pun di UI, jadi tampilan tidak berubah.

### Validasi
- `php/tests/test_tenant_access.php` (31 assertion): assertion baru untuk guard superadmin di route.
- `php tests/run.php` semua suite lulus.

## 2026-11-08 - Kartu token, audit, dan unduh arsip sesi tidak tampil untuk admin

### Yang diperbaiki
- Pengaturan: kartu "Token Bridge Node.js" dan "Aksi Terakhir" (audit) disembunyikan untuk non-superadmin. Keduanya memang ditolak server (403) untuk admin, sehingga sebelumnya tampil tapi rusak.
- Tautan "Unduh ZIP" arsip sesi WhatsApp disembunyikan untuk non-superadmin (`/download` hanya superadmin). Tombol "Buat Cadangan Baru" tetap untuk admin.

### Validasi
- `php/tests/test_role_boundaries.php`: tiga assertion baru untuk kartu token, kartu audit, dan tautan unduh.
- `php tests/run.php` semua suite lulus.
- Tampilan belum dicek di browser (tidak ada Chrome di lingkungan ini).

## 2026-11-08 - Kuota staf dikunci: operator tidak bisa melewati batas saat permintaan bersamaan

### Yang diperbaiki
- `Auth::buatOperatorBerkuota`: cek kuota dan insert operator berjalan dalam satu transaksi (`Db::transaction`). Baris admin dikunci dengan `SELECT ... FOR UPDATE`, jadi permintaan kedua menunggu sampai yang pertama selesai dan melihat hitungan terbaru.
- `POST /accounts` untuk operator memakai helper ini. Admin yang kuotanya penuh tetap menerima 403 dengan pesan yang sama.

### Validasi
- `php/tests/test_owner_quota.php`: admin dengan kuota 1 hanya bisa membuat satu operator. Panggilan kedua ditolak dan menyebut batas kuota.
- Mutasi: pengecekan kuota di helper dimatikan, 3 assertion gagal. File dipulihkan dan identik.
- Penguncian `FOR UPDATE` tidak bisa diuji dengan satu koneksi. Test hanya memastikan kodenya ada di sumber. Pengujian beban dua koneksi belum dilakukan.
- Ditemukan dan diperbaiki: test ini sempat memakai nama operator yang sama dengan bagian lain di file yang sama, jadi hasilnya salah. Nama sudah dibedakan.
- `php tests/run.php` semua suite lulus.

## 2026-11-08 - Superadmin bisa menghapus user dari Kelola User

### Yang ditambahkan
- `DELETE /api/v1/accounts/{id}` (hanya superadmin, wajib CSRF). Tombol "Hapus User" di modal Edit User, hanya untuk superadmin dan hanya untuk akun lain.
- `Auth::hapusUser(int $targetId, array $pelaku)`: aturannya dipusatkan di sini.
  - Tidak bisa menghapus diri sendiri.
  - Tidak bisa menghapus admin atau superadmin aktif terakhir.
  - Akun yang masih punya data ditolak dengan 409 dan rinciannya (device, operator, jadwal, blast, template, antrean, kontak). Alasannya: semua foreign key ke `users` memakai `ON DELETE SET NULL`, jadi data itu diam-diam kehilangan pemilik. Pindahkan atau nonaktifkan dulu.
  - Penghapusan dicatat di audit log (`user.deleted`).

### Validasi
- `php/tests/test_role_boundaries.php` (bagian 12): admin tidak bisa, diri sendiri tidak bisa, akun dengan data ditolak, operator tanpa data terhapus, audit tercatat, route dan UI dicek di sumber.
- `php tests/run.php` semua suite lulus. Tampilan belum dicek di browser.

## 2026-11-08 - Audit log tim: admin memantau aksi operator-operatornya

### Yang diubah
- `Audit::paginate($limit, $offset, $filters, $viewer)`: pemantauan dibatasi pemanggil.
  - Admin: aksinya sendiri dan aksi operator yang `owner_id`-nya admin itu. Admin lain tidak ikut.
  - Operator: aksinya sendiri.
  - Superadmin: semua.
- Filter baru `grup` untuk memantau satu jenis aktivitas: `blast`, `pesan` (send), `jadwal`, `template`, `kontak`.
- `GET /audit-logs`: dulu superadmin saja; sekarang admin, dengan hasil yang sudah dibatasi.
- Pengaturan: kartu audit tampil untuk admin dengan judul "Aktivitas Tim". Kartu token tetap hanya untuk superadmin.
- Aksi operator yang sudah tercatat: `blast.campaign_created`, `send.queued`, `schedule.created`, `template.created`, dan lainnya.

### Validasi
- `php/tests/test_role_boundaries.php` (bagian 11): admin melihat aksi operator miliknya, tidak melihat aksi operator admin lain, superadmin melihat semua, dan filter `grup` bekerja.
- `php tests/run.php` semua suite lulus. Tampilan belum dicek di browser.

## 2026-11-08 - Tinjauan .gitignore, features/memory-watchdog, dan lebar avatar_url

### Hasil tinjauan
- `.gitignore`: baris `php/tests/test_register_switch.php` dihapus dari daftar abaikan, dan `*.zip` serta `FILEZILA/` ditambahkan. `test_register_switch.php` dipanggil `run.php`, jadi memang harus ikut ter-track. Perubahan ini dibiarkan.
- `features/memory-watchdog/`: fitur cadangan yang belum dipasang. Tidak disebut di `index.js` atau `src/`, jadi tidak aktif. READMEnya meminta mengubah `index.js`, dan perubahan itu tidak dikerjakan (Node dilarang diubah).
- `avatar_url`: lokal masih VARCHAR(255) karena migrasi hanya menambah kolom kalau belum ada. Sekarang migrasi gabungan menyamakannya ke 512 (`MODIFY`, idempotent). Lokal sudah 512.

## 2026-11-08 - Foto profil: satu fungsi untuk sidebar dan Pengaturan

### Yang diubah
- `js/app.js`: `isiFotoProfil(wadah, url, inisial)` (diekspor ke `window`) berisi logika `<img>` foto profil: `referrerPolicy`, dan kembali ke inisial kalau gambar gagal dimuat.
- Sidebar (`renderUser`) dan blok foto di Pengaturan (`avatarBlock`) memakai fungsi itu. Dulu logikanya ditulis dua kali.

### Validasi
- `php/tests/test_avatar.php`: assertion sekarang menunjuk satu tempat (app.js) dan memastikan Pengaturan memanggilnya.
- `php tests/run.php` semua suite lulus. Tampilan belum dicek di browser.

## 2026-11-08 - Clamp limit di route memakai Validate::limit

### Yang diubah
- `Validate::limit` sekarang memakai `Validate::int` (input tidak valid jatuh ke default, bukan ke 1).
- Sepuluh pemakaian di `routes/blast.php`, `gateway.php`, `replies.php`, `schedule.php`, dan `settings.php` diganti. Batas dan default-nya sama dengan sebelumnya.
- Belum diganti: `routes/reports.php` (batas 5000 yang berbeda) dan `lib/repo/template.php` (limit boleh kosong).

### Validasi
- `php tests/run.php` semua suite lulus.

## 2026-11-08 - Tombol konfigurasi bot/AI rule disembunyikan untuk operator

### Yang diubah
- `js/pages/bot.js`: Buat Rule, Menu Flow, Edit, Aktifkan/Nonaktifkan, dan Hapus rule sekarang memakai kelas `hanya-admin`. Operator tidak melihatnya. Detail dan riwayat tetap tampil.
- Server sudah menolak aksi ini untuk operator, jadi perubahan ini hanya merapikan tampilan.

### Validasi
- `php/tests/test_role_boundaries.php`: lima tombol bertanda `hanya-admin`.
- Tampilan belum dicek di browser.

## 2026-11-08 - Pesan grup lama dihapus (dibackup dulu)

### Yang diubah
- `php/install/migrasi-2026-11-hapus-grup.sql` (sekali jalan): menyalin semua pesan grup (`chat_jid` berakhiran `@g.us`) ke `messages_backup_grup_2026_11`, lalu menghapusnya dari `messages`. Tabel backup tidak dihapus skrip ini.
- Di database lokal: 6.180 pesan grup dipindah ke backup, 0 tersisa di `messages`. Menjalankan ulang tidak mengubah apa pun.
- Kontak grup (`contacts.is_group = 1`, 162 baris) tidak dihapus.

### Validasi
- Jumlah pesan grup di backup sama dengan jumlah yang dihapus. Total pesan lokal 8.713 menjadi 2.533.

## 2026-11-08 - Data tanpa pemilik hanya milik superadmin; admin tidak bisa mengosongkan atau memindahkan pemilik

### Yang diubah
- **Kebijakan:** data tanpa pemilik (device, jadwal, blast, antrean pesan, template, cadangan sesi, kontak `owner_id = 0`) hanya terlihat oleh superadmin. Dulu admin ikut melihatnya, sehingga admin bisnis yang satu bisa melihat data bisnis lain.
  - `Scope::owned` untuk admin: miliknya + operator miliknya. Parameter ketiga (`tanpaPemilik`) dihapus; pemanggilnya ikut diperbarui.
  - `Auth::bolehAksesPemilik`: pemilik kosong hanya untuk superadmin.
  - `Repo::devices()->list` untuk admin tidak lagi memuat `created_by IS NULL`.
- **Pemilik device** lewat `PUT /devices/{id}`: admin hanya boleh menetapkan dirinya atau operatornya. Mengosongkan pemilik atau memindahkannya ke tenant lain dijawab 422 (hanya superadmin).
- **Data lama:** `php/install/migrasi-2026-11-pemilik-superadmin.sql` (sekali jalan) memindahkan data tanpa pemilik ke superadmin yang id-nya paling kecil. Kalau belum ada superadmin, tidak ada yang diubah. Aman dijalankan ulang.

### Validasi
- Diuji di database sementara: data tanpa pemilik pindah ke superadmin, dijalankan dua kali hasilnya sama.
- Di database lokal: device, kontak, dan antrean tanpa pemilik sekarang 0.
- Beberapa test lama mengharapkan admin melihat data tanpa pemilik. Test itu saya ubah sesuai kebijakan baru (`test_device_owner`). Fixture yang dibuat tanpa pemilik diberi pemilik admin tes (`test_http`, `test_schedule_http`, `test_ai_bot`).
- Ditemukan saat mengubah fixture: `lastInsertId` PDO mengembalikan 0 setelah `UPDATE` (MySQL). `$newId` sekarang diambil sebelum `UPDATE`.
- `php tests/run.php` semua suite lulus.

## 2026-11-08 - Operator melihat device dan pesan owner-nya (hanya baca)

### Yang diubah
- **Pesan dan data lain:** operator yang punya owner (`owner_id`) kini melihat data milik owner-nya saat daftar dan statistik (`Scope::owned`). Menulis tetap hanya untuk miliknya (`Auth::bolehAksesPemilik` tidak berubah).
- **Device:** daftar device untuk operator mencakup device owner-nya. Hanya dikirim `id`, `name`, dan `status` (`DeviceRepo::ringkasanUntukOperator`). Nomor, kode sesi, dan detail lain tidak dikirim.
- **Tampilan device untuk operator:** tabel dua kolom (Device, Status), tanpa tombol. Tombol QR, Detail, Edit, Ubah ID, Restart, dan Hapus tidak ada untuk operator.
- Operator yang mendaftar sendiri (tanpa owner) hanya melihat datanya sendiri, yaitu kosong. Mereka tetap berstatus demo.

### Validasi
- `php/tests/test_role_boundaries.php` (bagian 10): operator melihat device owner-nya dan tidak melihat device admin lain, tidak bisa mengubah device owner-nya, scope mencakup owner untuk pesan, ringkasan hanya `id`/`name`/`status`, tampilan dan route dicek di sumber.
- `php tests/run.php` semua suite lulus.
- Tampilan belum dicek di browser.

## 2026-11-08 - Auto-upgrade operator mandiri jadi admin saat beli Pro (dulu tidak pernah jalan)

### Penyebab
- Di `Auth::updateByAdmin`, blok auto-upgrade membaca `$target`, padahal variabelnya `$user`. Kondisinya selalu false, jadi tidak pernah jalan.

### Yang diperbaiki
- Blok memakai `$user`, dan hanya berlaku untuk operator **tanpa owner** (yang mendaftar sendiri). Begitu paketnya Pro/Lifetime, ia menjadi admin (owner bisnis sendiri).
- Staf milik admin tidak pernah naik sendiri, walau paketnya Pro. Itu akan menjadi eskalasi peran yang tidak diinginkan. Kueri pengguna sekarang juga mengambil `owner_id`.

### Validasi
- `php/tests/test_role_boundaries.php` (bagian 9): operator mandiri jadi admin, staf milik admin tetap operator.
- Mutasi: syarat `owner_id` dihapus, assertion staf gagal. File dipulihkan dan identik.

## 2026-11-08 - Refactor kecil: clamp limit dan pengecekan admin di UI tidak lagi berulang

### Yang diubah (tanpa perubahan perilaku)
- `Validate::limit($q, $default, $maks)`: satu tempat untuk batas jumlah baris. Dipakai di `lib/repo/device.php`, `message.php` (2 tempat), `queue.php`, `schedule.php`, dan `lib/repository.php` (kontak, maks 500).
- `js/pages/devices.js`: pengecekan "boleh mengatur device" (`perangkatBisaKelola`) sebelumnya ditulis tiga kali. Sekarang satu fungsi.

### Yang sengaja tidak diubah
- `lib/repo/template.php` (limit boleh kosong) dan `schedule.php:130` (nilai sudah diproses di tempat lain): bentuknya berbeda, jadi tidak dipaksakan ke helper.
- Clamp di `routes/*.php` (`max(1, min(200, Validate::int(...)))`) belum diganti. Itu di luar cakupan repository.
- Duplikasi avatar di `app.js` dan `pengaturan.js` belum dirapikan.

### Validasi
- `php/tests/test_pagination.php`: 5 assertion untuk `Validate::limit` (default, biasa, di atas maksimal, nol, maksimal 500).
- `php/tests/test_role_boundaries.php`: pengecekan `perangkatBisaKelola` dan pemakaian `Validate::limit`.
- `php tests/run.php` semua suite lulus.

## 2026-11-08 - Warna promo di CSS memakai variabel :root

### Yang diperbaiki
- `php/css/app.css`: warna oranye, kuning, merah, dan kartu gelap di blok pricing, badge, dan banner demo sebelumnya ditulis langsung di kelas (melanggar CLAUDE.md: warna dari custom property `:root`). Sekarang dibuat sebagai `--promo*`, `--pricing-card-bg`, dan `--promo-dark-red-rgb` di `:root` (terang dan gelap), lalu dipakai lewat `var()`.
- Nilainya sama persis dengan sebelumnya, jadi tampilan tidak berubah.

### Validasi
- `php/tests/test_ui_css.php`: tidak ada literal warna promo di luar definisi `:root`, dan kelas memakai `var()`.
- Tampilan belum dicek di browser (tidak ada Chrome di lingkungan ini).
- `php tests/run.php` semua suite lulus.

## 2026-11-08 - Migrasi gabungan menambahkan kolom kontak yang dulu hanya dibuat saat runtime

### Yang diperbaiki
- `php/install/migrasi-2026-11-gabungan.sql`: kolom `contacts.is_group`, `source`, `category`, dan `device_id` sekarang ditambahkan lewat migrasi (langkah 3a). Sebelumnya hanya dibuat oleh `ContactRepo::ensureColumns` saat runtime.
- Kolom ditambahkan **sebelum** langkah 3, karena langkah 3 membaca `contacts.device_id`. Urutan lama membuat migrasi gagal di database yang belum punya kolom itu.
- Backfill kontak (`wagw_backfill_kontak`) ikut masuk migrasi, dan hanya jalan kalau `device_id` baru dibuat pada eksekusi itu. Sebelumnya backfill di runtime tidak pernah jalan kalau migrasi menambahkan kolomnya duluan.
- Prosedur backfill di-DROP di awal, jadi migrasi yang gagal di tengah bisa dijalankan ulang.

### Validasi
- Diuji di database sementara tanpa kolom: kontak tanpa pesan jadi `group`, run kedua tidak mengubah apa pun, kontak `whatsapp` yang disetel manual tidak diklasifikasi ulang.
- Kolom `contacts` di database sementara setelah migrasi identik dengan database uji.
- Migrasi penuh di database lokal berjalan tanpa error. `test_role_boundaries.php` (97 assertion) lulus.

## 2026-11-08 - Admin yang sudah ada naik ke Pro 3 device, 5 karyawan (sekali jalan)

### Yang diubah
- `php/install/migrasi-2026-11-admin-pro.sql`: admin yang masih di nilai bawaan lama (`demo`, 1 device, 1 staf) dinaikkan ke `pro`, 3 device, 5 karyawan. Admin yang sudah disetel superadmin tidak disentuh. Dijalankan sekali manual lewat phpMyAdmin, tidak masuk migrasi gabungan.

### Validasi
- Diuji di database uji: admin bawaan lama naik, admin yang sudah disetel (lifetime, 7, 12) tetap, dan dijalankan dua kali hasilnya sama.
- Di database lokal `wa_gateway` tidak ada admin dengan nilai bawaan lama, jadi tidak ada baris yang berubah.

## 2026-11-08 - Akses lintas tenant lewat ID ditutup

### Yang diperbaiki
- Satu aturan kepemilikan terpusat: `Auth::bolehAksesPemilik` dan `Auth::bolehAksesBaris`. `canAccessDevice` memakai aturan yang sama, perilakunya tidak berubah.
- Jadwal: `PUT`, `cancel`, `DELETE` `/schedules/{id}` dan `POST /schedules/batch/{code}/cancel` sekarang mengecek pemilik. Batch hanya membatalkan baris milik pemanggil (`Repo::schedules()->cancelBatch` menerima pemanggil).
- Blast: `POST /blast/campaigns/{id}/cancel` dan `POST /blast/feedbacks/{id}/forward` mengecek pemilik kampanye.
- AI rule: `PUT`, `toggle`, dan `DELETE /ai-rules/{id}` mengecek pemilik device-nya lewat `ai_rule_guard` (404 untuk milik tenant lain).
- Backup sesi: `POST /sessions/backups` hanya untuk device yang boleh diakses pemanggil.
- Daftar perintah `GET /commands` dibatasi device milik pemanggil (`Repo::commands()->list` menerima pemanggil). Superadmin tetap melihat semua.

### Validasi
- `php/tests/test_tenant_access.php` (30 assertion): aturan kepemilikan, batch hanya milik pemanggil, daftar perintah per tenant, dan pengecekan di setiap route.
- Mutasi: filter pemilik di batch cancel dimatikan, 2 assertion gagal. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus.

## 2026-11-06 - Delegasi admin: paket Pro, 3 device, 5 karyawan, bisa diatur Super Admin

### Yang diubah
- Super Admin mendelegasikan user menjadi admin lewat Kelola User (Tambah User, role admin). Admin baru langsung Pro dengan **3 device** dan **5 karyawan** (`Auth::paketAwal`). Super Admin bisa mengisi angka lain di form itu, misalnya 10 karyawan.
- `POST /accounts` menerima `subscription_tier`, `subscription_max_devices`, `subscription_max_users` hanya dari superadmin. Admin yang mengirimnya ditolak 403. Nilai tier divalidasi (demo, pro, lifetime).
- Batas bawaan kolom (`schema.sql` dan migrasi langkah 11): device 3, karyawan 5. Hanya default baris baru; akun yang sudah ada tidak berubah.
- Batas karyawan per admin dihitung dari operator (`role = operator`) yang dimiliki admin itu. Admin tidak ikut dihitung.
- Form Kelola User: nilai awal untuk admin baru Pro, 3, dan 5. Admin tidak melihat kolom paket (dari entri sebelumnya).

### Validasi
- `php/tests/test_role_boundaries.php` (91 assertion): admin baru Pro dengan 3 dan 5, nilai superadmin menggantikan bawaan, tier tidak dikenal ditolak, default kolom di DB.
- `php tests/run.php` semua suite lulus.

## 2026-11-06 - Paket, batas device, dan batas staf tidak tampil untuk admin; staf bawaan 10

### Yang diubah
- Kelola User: kolom dan form "Paket", "Limit WA", "Limit Staf" hanya tampil untuk Super Admin (kelas `hanya-superadmin`, dengan aturan CSS `html:not([data-role="superadmin"])`). Admin tidak melihat ketiganya.
- Batas staf bawaan akun baru = **10 operator per admin** (`DEFAULT 10` di `schema.sql` dan migrasi). Hanya operator yang dihitung; admin tidak ikut dihitung (`countOperatorsOwnedBy`). Fallback di kode ikut 10. Akun admin yang sudah ada tidak diubah nilainya.
- Batas perangkat (`subscription_max_devices`) tetap dipakai saat admin menambah device, dan hanya admin yang bisa menambah device.

### Migrasi
- `ALTER TABLE users MODIFY subscription_max_users ... DEFAULT 10` di migrasi gabungan (langkah 11). Idempotent: mengulang definisi yang sama tidak mengubah apa pun.

### Validasi
- `php/tests/test_role_boundaries.php` (84 assertion): default 10 di DB untuk admin baru, admin tidak dihitung sebagai staf, form dan kolom paket tersembunyi untuk non-superadmin.
- `php tests/run.php` semua suite lulus.

## 2026-11-06 - Batas perangkat dan batas staf khusus Super Admin

### Yang diubah
- `Auth::memintaUbahPaket($body)` mengenali keempat kunci paket: `subscription_tier`, `subscription_until`, `subscription_max_devices`, `subscription_max_users`. `PUT /accounts/{id}` menolak 403 untuk admin yang mengirim salah satunya. Sebelumnya gerbang ini hanya memeriksa paket secara umum; sekarang tiap kunci diuji langsung.
- Kolom batas perangkat dan batas staf di Kelola User tetap terkunci untuk admin. Admin tetap melihat nilainya (kolom "Limit WA" dan "Limit Staf").

### Validasi
- `php/tests/test_role_boundaries.php` (77 assertion): setiap kunci paket dianggap ubah paket, body tanpa kunci paket tidak.
- Mutasi: `memintaUbahPaket` dibuat selalu `false`, empat assertion gagal. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus.

## 2026-11-06 - Paket langganan hanya Super Admin; nama usaha per bisnis

### Yang diubah
- **Paket langganan hanya bisa diatur Super Admin** (`Auth::bolehKelolaPaket`). `PUT /accounts/{id}` menolak 403 jika admin mengirim `subscription_*`. Di Kelola User, kolom paket dikunci untuk admin.
- **Nama usaha** (`users.business_name`, VARCHAR(128)). Admin mengisinya di Pengaturan > Akun ("Simpan usaha"). `POST /auth/profile` menerima `business_name` dan menolaknya dari operator.
- **Operator memakai nama usaha admin pemiliknya** (`Auth::namaUsaha`). `GET /auth/me` mengembalikan `business_name` yang sudah dihitung, dan sidebar menampilkannya di baris role ("Nama usaha · Peran").
- `Api.updateProfile(nama, foto, usaha)`: nama usaha hanya dikirim kalau diminta, supaya menyimpan nama tidak menghapusnya.

### Migrasi
- `install/schema.sql` dan `install/migrasi-2026-11-gabungan.sql` menambahkan kolom `users.business_name`. Migrasi gabungan tetap aman dijalankan ulang.

### Validasi
- `php/tests/test_role_boundaries.php` (71 assertion, dari 56): aturan paket, nama usaha admin dan operator, serta kode di route dan UI.
- `php tests/run.php` semua suite lulus.

## 2026-11-06 - Batas peran: admin = pemilik bisnis, operator = karyawan

### Yang diubah
- **Admin hanya membuat dan mengubah operator** (`Auth::bolehBuatRole`, `Auth::bolehKelolaAkun`). Sebelumnya admin bisa membuat atau menaikkan role menjadi admin maupun superadmin. Admin juga hanya bisa mengubah operator yang dibuatnya sendiri.
- **Data operator tersinkron ke admin pemiliknya.** `Scope::owned` dan `Auth::canAccessDevice` untuk admin kini mencakup device, pesan, kontak, dan data lain milik operator yang `owner_id`-nya admin itu. Operator tetap hanya melihat miliknya.
- **Daftar akun dibatasi** (`Auth::listAll($viewer)`, `Auth::daftarAkunUntuk`) untuk `GET /accounts` dan `GET /users`: admin melihat dirinya dan operatornya, superadmin semua.
- **Rahasia hanya superadmin:** rotasi dan lihat token bridge (`/settings/rotate-gateway-token`, `/settings/gateway-token/reveal`), unduh arsip sesi WhatsApp (`/sessions/backups/{id}/download`, berisi kredensial sesi), dan audit log (`/audit-logs`, karena memuat aktivitas lintas akun).
- **Pengaturan device hanya admin:** tambah, ubah, hapus, ubah ID, QR, restart, AI rule, bot rule, flow-bot, dan backup/restore (`requireAdmin`). Operator tetap bisa membaca.
- **Tampilan:** tombol pengaturan device disembunyikan untuk operator (atribut `data-role` di `<html>` dan kelas `.hanya-admin`). Di Kelola User, pilihan role selain operator dikunci untuk admin.

### Yang belum berubah (perlu keputusanmu)
- Data tanpa pemilik (`created_by` / `owner_id` NULL, akun lama) masih terlihat oleh **semua** admin. Kalau setiap admin adalah bisnis yang berbeda, ini bocor lintas tenant.
- Tombol bot/AI rule di halaman Bot masih tampil untuk operator (server menolak dengan 403, tapi tombolnya belum disembunyikan).

### Validasi
- `php/tests/test_role_boundaries.php` (56 assertion): aturan role, sinkronisasi admin-operator lewat `Scope` dan `canAccessDevice`, daftar akun, dan sumber route serta UI. Ditulis dulu dan gagal (fatal: fungsi belum ada), baru diimplementasikan.
- Mutation: fragmen admin-operator di `scope.php` dimatikan, test gagal (`1 FAIL`). File dipulihkan dan identik.
- `php tests/run.php`: semua suite lulus.

## 2026-11-06 - Migrasi gabungan melengkapi paket, peran superadmin, dan tabel server/cadangan

### Yang diperbaiki
- Login di hosting gagal karena `Auth::user()` membaca kolom `subscription_tier`, `subscription_until`, `subscription_max_devices`, dan `subscription_max_users`, yang hanya ada di `schema.sql` (commit `296307a`) dan belum masuk migrasi gabungan. Sekarang kolom itu ditambahkan di `migrasi-2026-11-gabungan.sql`.
- Ikut ditambahkan ke migrasi yang sama: role `superadmin` di `users.role`, nilai `backup_session` dan `restore_session` di `command_queue.command`, tabel `servers` (dengan 2 baris awal), dan tabel `session_backups`.
- `lib/repo/schedule.php` `dispatchDue`: cek blacklist memakai `$createdBy` yang tidak terdefinisi di dalam loop (log: `Undefined variable: createdBy`). Akibatnya nomor yang sudah STOP di buku kontak user tidak dicek untuk jadwal user itu. Sekarang memakai `created_by` dari baris jadwal.

### Validasi
- Skema `1198664` dimuat ke database sementara, lalu migrasi dijalankan dua kali tanpa error. Struktur `users`, `contacts`, `command_queue`, `servers`, dan `session_backups` identik dengan database lokal. Satu-satunya selisih: `avatar_url` lokal masih VARCHAR(255), file migrasi VARCHAR(512).
- `php/tests/test_dispatch_safety.php` (14/14) dan `test_schedule.php` (335/335) lulus setelah perbaikan dispatch. Belum ada test yang khusus menguji blacklist milik user lain (belum ditulis).

## 2026-11-06 - Penjagaan grup: program hanya untuk chat personal

### Yang diubah
- Pesan masuk dari grup (dan newsletter, broadcast) dibuang di `POST /gateway/events/message` **sebelum disimpan** dan sebelum bot atau blast memprosesnya. Respons tetap 200 supaya Node tidak mencoba ulang.
- Nama grup dari `POST /gateway/events/chats` tidak lagi disimpan.
- Semua jalur kirim lewat PHP menolak grup dengan 422 atau menandai gagal: antrean kirim (`enqueue`), pembuatan jadwal (`createBulk`), dan dispatch jadwal lama (ditandai `failed`, tidak dikirim).
- Riwayat dan percakapan tidak lagi menampilkan grup. Data grup yang sudah tersimpan **tidak dihapus**.
- Ekspor pesan tidak lagi memuat pesan grup (assertion lama di `test_xlsx.php` diubah sesuai kebijakan ini).

### Yang TIDAK bisa dijaga dari PHP (perlu perubahan Node, dan Node tidak boleh diubah)
- `GET /send-message` (`src/webApi/sendMessageQuery.js`) langsung memanggil WhatsApp. Kalau parameter `to` berisi JID grup (`...@g.us`), pesan terkirim ke grup. Ini perlu penolakan di kode Node.
- `sessionManager.sendDirect` juga langsung ke WhatsApp; pemanggilnya belum ditelusuri.
- Node tetap menerima pesan grup dari WhatsApp dan mengirimkannya ke PHP, lalu PHP membuangnya.

### Validasi
- `php/tests/test_group_guard.php` (13 assertion): aturan JID, penolakan antrean dan jadwal, dan penyaring pesan masuk ada sebelum penyimpanan. Penyaring pesan masuk diuji secara statis (sumbernya), karena route HTTP tidak bisa dipanggil langsung di test ini.
- `php tests/run.php` semua suite lulus. `npm test` 539/539.

## 2026-11-06 - Migrasi database digabung jadi satu file untuk deploy hosting

### Yang berubah
- `php/install/migrasi-2026-11-gabungan.sql`: menggabungkan migrasi avatar/gender/birth_date, kuota per admin (owner_id), dan buku kontak per user (owner_id dan kunci unik (owner_id, jid)), plus setting ALLOW_REGISTER.
- Aman dijalankan ulang: setiap langkah dicek di information_schema dulu. Kolom, indeks, dan FK yang sudah ada dilewati.
- Pengisian pemilik kontak dari device dilakukan sebelum kunci unik baru dibuat.

### Cara pakai di hosting
1. Backup database dulu (phpMyAdmin > Export).
2. phpMyAdmin > pilih database > tab SQL > tempel isi file, lalu Kirim.
3. Kalau hosting menolak CREATE PROCEDURE, beri tahu saya. Ada versi tanpa prosedur, tapi harus dicek manual satu per satu.

### Validasi
- Diuji di database sementara: dibuat dari `schema.sql`, dikembalikan ke kondisi sebelum migrasi, lalu migrasi gabungan dijalankan dua kali. Hasilnya: tidak ada error, indeks dan setting sama dengan database lokal yang sudah termigrasi.
- Satu selisih kecil: panjang `users.avatar_url` di database lokal 255, sedangkan file gabungan dan schema memakai 512. Lokal dibiarkan.
- Database sementara sudah dihapus.

## 2026-11-06 - Modal paket langganan: footer dan tombol duplikat keluar dari modal

### Penyebab
- `php/app.html`: footer "Transaksi aman..." dan tombol Paket Tahunan kedua tertinggal **setelah** overlay modal tertutup, dan ada lima `</div>` berlebih. Akibatnya blok itu tampil di bawah halaman dashboard dan terlihat aneh saat di-scroll.

### Perbaikan
- Footer dipindah ke dalam `modal-body`, tombol duplikat dibuang, `</div>` berlebih dihapus. Jumlah `<div>` pembuka dan penutup sekarang seimbang (229 = 229).

### Validasi
- `php/tests/test_ui_css.php`: tombol Paket Tahunan hanya satu, `<div>` seimbang, footer ada di dalam modal. Mutation test (duplikat disisipkan lagi) tertangkap.
- Tampilan di browser belum dicek langsung.

## 2026-11-06 - Ganti nama di Pengaturan; foto Google lebih tahan gagal muat

### Yang diubah
- Pengaturan > Akun: kolom **Nama** dengan tombol Simpan. Memakai `POST /auth/profile` yang sama, dan foto yang sedang dipakai dikirim ulang supaya tidak terhapus.
- Foto (sidebar dan Pengaturan) memakai `referrerPolicy = no-referrer`. Kalau gambar gagal dimuat, avatar kembali ke inisial, bukan kotak kosong.

### Yang sudah dicek
- Pendaftaran Google baru: `loginOrRegister` dengan profil yang memuat `picture` menyimpan foto ke `avatar_url` (diuji langsung di database uji).
- Login Google akun lama yang belum punya foto: foto terisi (diuji langsung). Foto yang sudah ada tidak ditimpa.

### Yang belum bisa dipastikan
- Gejala "foto Google tidak muncul" yang kamu lihat belum bisa direproduksi dari sini, karena butuh browser dan login Google asli. Perubahan di atas memperkuat tampilan, tapi kalau masih ada yang salah, perlu dicek di browser: apakah inisial yang tampil setelah login Google, dan apakah itu terjadi juga setelah refresh.

### Validasi
- `php/tests/test_avatar.php` (15 assertion).
- `php tests/run.php` semua suite lulus. `npm test` 539/539.

## 2026-11-06 - Foto profil dihidupkan lagi; akun Google otomatis dapat foto Google

### Yang diubah
- Pengaturan > Akun: blok **Foto profil** (pratinjau, ganti foto lewat upload, hapus foto). Dibangun dengan elemen DOM, tidak lewat HTML string.
- Pendaftaran akun Google: foto dari `picture` Google langsung dipakai sebagai avatar.
- Login akun Google yang sudah ada tapi belum punya foto: diisi dari foto Google. Foto yang sudah dipilih user tidak pernah ditimpa.
- `Validate::isSafeAvatarUrl()`: hanya menerima kosong (hapus), file lokal `uploads/avatars/...`, atau URL https dari domain `googleusercontent.com`. Dipakai di `POST /auth/profile`.
- Avatar di pojok kanan bawah sekarang dibuat lewat elemen `img` (`js/app.js`), bukan `innerHTML`. Sebelumnya alamat foto dari input bebas bisa menyisipkan HTML.

### Yang belum dihidupkan lagi
- Modal potong foto (crop) dari versi lama belum dikembalikan. Foto diunggah apa adanya. Bisa dikembalikan dari `git show 616f5ea^:php/app.html` kalau diperlukan.
- Edit nama lengkap belum ada di Pengaturan (dihapus bersama UI foto di `1d920d1`).

### Deploy
- Upload: `php/lib/validate.php`, `php/lib/google_auth.php`, `php/routes/auth.php`, `php/js/app.js`, `php/js/pages/pengaturan.js`.
- Pastikan folder `uploads/avatars/` di hosting bisa ditulis PHP (kode membuatnya kalau belum ada).

### Validasi
- `php/tests/test_avatar.php` (12 assertion): URL yang diterima dan ditolak (termasuk tanda kutip, javascript:, domain lain, path traversal), dan pemeriksaan sumber untuk route, tampilan, dan pengisian Google.
- Mutation test: validasi di route profil dinonaktifkan, test gagal. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus. `npm test` 539/539.
- Perilaku nyata (login Google, unggah foto di browser) belum diuji langsung.

## 2026-11-06 - Buku kontak per user, blacklist per user, dan sisa riwayat dibatasi

### Keputusan (dari pemilik)
- Kontak per user: nomor yang sama boleh ada di buku dua user.
- Blacklist per user, bukan global.
- Riwayat per user.

### Yang diubah
- `contacts.owner_id`: pemilik buku kontak. Kontak dari WhatsApp atau blast = pemilik device; kontak manual = pembuatnya. Kunci unik pindah dari `jid` menjadi `(owner_id, jid)`.
- **0 berarti tanpa pemilik, bukan NULL.** MySQL membiarkan NULL berganda di kunci unik, jadi NULL akan menggandakan kontak. Saat dibuat, bug ini sempat terjadi dan tertangkap test; sekarang kolomnya `NOT NULL DEFAULT 0` dan tanpa foreign key.
- `ContactRepo`: `isBlacklisted($jid, $owner)`, `list`, `stats`, `createManual`, `importUpsert`, dan penulisan dari WhatsApp dan blast memakai pemilik.
- Riwayat, percakapan, dan ekspor: join kontak mencocokkan pemilik device (`ct.owner_id = COALESCE(d.created_by, 0)`), supaya satu kontak tidak tampil dobel.
- Route kontak: daftar, statistik, dan tambah memakai pemilik login; ubah dan hapus menjawab 404 untuk kontak milik user lain.
- Blacklist di jadwal, kirim, blast, dan impor memakai buku kontak pemilik yang sedang bekerja.
- Laporan kontak dan ringkasan Home: hanya buku milik pemilik.

### Pembatasan grup (lanjutan dari entri sebelumnya)
- Blok nama grup di `events/message` yang tidak pernah tercapai dibuang. Chat non-personal sudah dibuang lebih awal.

### DEPLOY: urutan wajib
1. **Jalankan dulu** `php/install/migration-2026-11-contacts-owner.sql` di database hosting. Kode baru membaca kolom `owner_id`; tanpa migrasi, daftar kontak dan riwayat error.
2. Baru upload file PHP yang berubah (lihat daftar commit).
- Kontak yang sudah ada dari device mendapat pemilik dari device-nya. Kontak manual lama tetap `0` dan hanya terlihat admin.

### Belum (perlu keputusan atau perubahan Node)
- **Node tetap bisa mengirim ke grup lewat `GET /send-message`** (`src/webApi/sendMessageQuery.js`, tidak lewat PHP) dan lewat `sessionManager.sendDirect`. Menutup ini butuh perubahan kode Node, yang dilarang. Perlu persetujuan eksplisit dari pemilik.
- Riwayat grup yang **sudah tersimpan** disembunyikan, tidak dihapus. Menghapusnya itu destruktif dan belum diputuskan.
- Node tetap menerima pesan grup dari WhatsApp dan mengirimkannya ke PHP, lalu dibuang di PHP.

### Validasi
- `php/tests/test_contacts_owner.php` (9 assertion): nomor sama di dua buku, blacklist per buku, daftar dan statistik per buku, dan penolakan duplikat hanya di buku yang sama. Mutation test pada batas daftar tertangkap.
- `php/tests/test_group_guard.php` (13 assertion) tetap lulus.
- Test lama yang mengandalkan kontak global diperbarui sesuai pemilik (`test_blast`, `test_contacts`, `test_schedule_http`). Ini perubahan semantik, bukan pelonggaran.
- `php tests/run.php` semua suite lulus. `npm test` 539/539.

## 2026-11-06 - Bug besar: data user lain terlihat di dashboard (riwayat, jadwal, blast, template, dll.)

### Gejala
- Device sudah difilter per pemilik, tapi halaman lain (riwayat, statistik, Home, jadwal, blast, template, antrean, backup sesi, rule bot, laporan) masih menampilkan data milik superadmin ke operator.

### Penyebab
- Repository daftar dan statistik tidak menerima siapa yang meminta, jadi tidak ada filter kepemilikan. Route hanya memanggil repository tanpa viewer.

### Perbaikan
- Helper `Scope` (`lib/scope.php`): satu aturan untuk semua. Superadmin tidak dibatasi; admin melihat miliknya dan yang tanpa pemilik; operator hanya miliknya.
- Sudah dibatasi:
  - Riwayat pesan, statistik (termasuk `per_device` dan `top_contacts`), percakapan, dan ekspor pesan.
  - Ringkasan Home (device, pengiriman, blast, antrean, bot, template) dan grafik Home.
  - Jadwal (daftar dan statistik).
  - Kampanye blast: daftar, statistik, penerima (kampanye milik user lain dijawab kosong), dan feedback.
  - Antrean pesan (daftar dan statistik).
  - Template: daftar, picker, lihat, dan ubah (template milik user lain dijawab 404).
  - Rule bot (daftar), dan route per rule dan per device (`/devices/{id}/replies`, `/replies/{id}`, hapus balasan bot). Device yang tidak boleh dilihat dijawab 404.
  - Backup sesi: daftar, unduh, dan pulihkan. Pulihkan hanya boleh ke device milik user.
  - Laporan: pesan, jadwal, blast, device, dan balasan.
- `/api/v1/dashboard/summary` dibatasi ke admin. Endpoint ini global, dan tidak dipanggil halaman mana pun.
- Yang tidak diubah: `/gateway/*` dan `dispatchDue`, karena bridge Node memakai itu untuk mengirim semua jadwal yang sudah jatuh tempo. Node tidak diubah.

### Belum selesai: kontak (keputusan dibutuhkan)
- Tabel `contacts` tidak punya pemilik. Kontak yang berasal dari device punya `device_id`, tapi kontak manual tidak. Daftar kontak, statistiknya, dan laporan kontak masih global.
- Membuatnya per user butuh kolom pemilik baru, dan keputusan: apakah nomor yang sama boleh ada di buku kontak dua user, dan blacklist itu per user atau global.

### Validasi
- `php/tests/test_data_scope.php` (14 assertion): riwayat, statistik, jadwal, Home, kampanye, dan template. Operator tidak melihat data superadmin, superadmin tetap melihat semuanya.
- Test ini memerah dulu sebelum perbaikan (pesan dan jadwal superadmin bocor ke operator).
- Mutation test: pembatasan operator di `Scope` dihapus, 7 assertion gagal. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus. `npm test` 539/539.
- Belum ada test HTTP yang login sebagai operator dan membuka setiap halaman. Test di atas di tingkat repository dan route.

## 2026-11-06 - Tampilan: teks minimal 12px dan target sentuh 44px di layar sentuh

### Yang diperiksa
- Kontras teks dan status di tema terang dan gelap: semua pasangan lolos 4,5:1 (terendah 5,0:1 di terang, 6,1:1 di gelap). Tidak perlu diubah.
- Focus: input memakai border dan box-shadow, tombol dan tautan memakai `:focus-visible`. Tombol ikon-saja tanpa nama: tidak ditemukan, baik di HTML maupun di JavaScript.
- Reduced-motion, tabel yang bisa digulir di HP, dan emoji sebagai ikon: sudah benar.

### Yang diperbaiki
- Teks di bawah 12px dinaikkan: badge harga di modal pricing (10,5–11,5px), teks bantuan di bawah input (`.form-row .help`), header tabel, badge status, label statistik, role di sidebar, badge hitungan navigasi, dan label kolom di tampilan HP.
- Di layar sentuh (`pointer: coarse`), tombol, tombol ikon, dan item navigasi minimal 44px. Di desktop tidak berubah.

### Belum diverifikasi
- Semua perubahan ini dicek dari sumber CSS, bukan dari tampilan di browser (Chrome tidak tersedia di mesin ini). Perlu dibuka sekali di browser dan HP untuk memastikan tata letak tidak bergeser.
- Tidak ada perubahan warna tema. Rekomendasi generik dari panduan desain (glassmorphism, font lain) tidak dipakai karena tidak cocok dengan identitas dashboard yang sudah ada.

### Validasi
- `php/tests/test_ui_css.php` (baru, 5 assertion): tidak ada teks di bawah 12px, dan blok layar sentuh memuat tombol dan item navigasi 44px.
- Mutation test: tinggi navigasi sentuh dikembalikan ke 40px dan satu label ke 11px, dan test gagal keduanya. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus. `npm test` 539/539.

## 2026-11-06 - Bug: device milik satu user tampil dan bisa diubah user lain

### Gejala
- Akun baru (operator) melihat device yang didaftarkan dari akun superadmin.

### Penyebab
- `created_by` sudah disimpan per device (dipakai untuk kuota dan kunci Gemini), tapi **tidak ada cek kepemilikan** di dashboard. `GET /devices` tidak memfilter, dan endpoint satu device (ambil, ubah, hapus, restart, QR, rule AI, pindah id) juga tidak mengecek pemilik. Jadi user mana pun yang sudah login bisa melihat dan mengubah device orang lain.

### Perbaikan
- `Auth::canAccessDevice()`: superadmin semua device; admin miliknya dan yang tanpa pemilik (akun lama, supaya tidak hilang); operator miliknya saja.
- Daftar device difilter lewat `DeviceRepo::list($q, $viewer)`.
- Sembilan route satu device memanggil `devices_guard()`. Akses yang ditolak dijawab 404, sama dengan device yang tidak ada, supaya keberadaan device orang lain tidak bocor.

### Yang perlu diketahui
- Operator tidak lagi melihat device milik admin pembuatnya. Ini sesuai permintaan: setiap user punya device sendiri.
- Device yang `created_by`-nya NULL (dibuat sebelum kepemilikan dicatat) hanya terlihat oleh admin dan superadmin. Kalau mau dipindah ke pemilik tertentu, lakukan lewat `PUT /devices/{id}` dengan `created_by`.
- Bridge Node tidak tersentuh: ia memakai `/gateway/*`, bukan route dashboard yang diubah di sini.

### Validasi
- `php/tests/test_device_owner.php` (15 assertion): aturan per role, daftar operator tidak memuat device superadmin, dan daftar admin memuat device tanpa pemilik.
- Mutation test: aturan dibuat selalu benar, 2 assertion gagal. Satu guard route dihapus, assertion jumlah guard gagal. Kedua file dipulihkan dan identik.
- Belum ada test HTTP yang login sebagai operator dan mencoba device orang lain.
- `php tests/run.php` semua suite lulus. `npm test` 539/539.

## 2026-11-06 - Kandidat 3: repository.php dipecah per agregat (lib/repo/)

### Perubahan
- `lib/repository.php` dari 3.532 baris menjadi sekitar 1.100 baris: exception, facade `Repo`, dan `ContactRepo`.
- 12 kelas repository pindah ke `lib/repo/`: device, reply, ai_bot, ai_rule, message, command, queue, schedule, bot_rule_list, home, template, server. Isinya tidak diubah; hanya dipindah dan dimuat dengan `require_once` dari `repository.php`. Pemanggil tidak perlu diubah.
- `ContactRepo` tetap di `repository.php`, karena `tests/unit/contactsPage.test.js` membaca konstanta `CATEGORIES` dari file itu. Test Node itu tidak diubah karena runtime dan test Node dilarang disentuh.

### Deploy ke hosting
- Upload `lib/repository.php` **dan folder baru `lib/repo/`** (12 file). Tanpa folder itu, semua route yang memakai repository akan error "Class not found".

### Belum dikerjakan
- `BlastRepo` masih di `lib/blast_repo.php` dan belum masuk facade `Repo::blast()`. Pemanggilnya di `routes/gateway.php` (dipakai bridge) belum disentuh.

### Validasi
- Semua kelas (16) tetap bisa dimuat. Jumlah baris dicek: dipindah 3.310 + sisa 223 sama dengan total sebelum.
- Mutation test: `require_once` untuk HomeRepo dihapus, `test_home_overview.php` gagal dengan `Class 'HomeRepo' not found`. File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus. `npm test` 539/539 (test kontak 7/7 setelah ContactRepo dikembalikan).

## 2026-11-06 - Devices: cascade device_code dipindah ke repository

### Perubahan
- Loop tiga `UPDATE` (command_queue, message_queue, scheduled_messages) di `PUT /devices/{id}` dipindah ke `DeviceRepo::renameCodeCascade()`. Route tetap memegang transaksi dan urutannya. SQL-nya identik.
- Pemindahan `device_id` (`PUT /devices/{id}/device-id`) sudah lewat repository dan tidak diubah.

### Yang tidak diubah
- Folder session di VPS tidak ikut dipindah (sama seperti sebelumnya). Node tidak membaca route ini dan tidak diubah.

### Validasi
- `php/tests/test_device_code_cascade.php` (baru, 6 assertion): baris di tiga tabel pindah ke kode baru, tidak ada yang tertinggal di kode lama. Test ini sebelumnya belum ada, padahal cascade ini satu-satunya yang menjaga antrean tetap bisa diambil worker setelah rename.
- Mutation test: `scheduled_messages` dihapus dari cascade, dua assertion gagal. File dipulihkan dan identik.
- Belum ada test HTTP untuk rename lewat `PUT /devices/{id}`.
- `php tests/run.php` semua suite lulus. `npm test` 539/539.

## 2026-11-06 - Kuota operator per admin

### Perubahan
- Kolom baru `users.owner_id`: admin yang membuat operator. FK ke `users.id` dengan `ON DELETE SET NULL`.
- `Auth::createByAdmin()` menyimpan pemilik hanya untuk role operator. Admin yang dibuat tidak punya pemilik.
- Kuota (`subscription_max_users`) sekarang dihitung per admin: `Auth::countOperatorsOwnedBy()` dan `Auth::operatorQuotaLeft()`. Sebelumnya dihitung dari semua operator di sistem.
- Superadmin tetap tanpa batas. Kuota hanya berlaku saat membuat operator.

### Keputusan yang perlu diketahui
- **Operator yang sudah ada tidak punya pemilik (`owner_id` NULL)** dan tidak dihitung untuk admin mana pun. Akibatnya, setelah deploy, admin bisa membuat operator baru sampai batasnya walau operator lama sudah ada. Kalau mau operator lama ikut dihitung, isi `owner_id` secara manual setelah migrasi.
- Pendaftaran publik (`ALLOW_REGISTER` terbuka) membuat operator tanpa pemilik, jadi tidak dihitung untuk kuota admin mana pun. Itu sama dengan perilaku sebelumnya, tapi sekarang lebih jelas.

### Validasi
- `php/tests/test_owner_quota.php` (11 assertion): pemilik tersimpan untuk operator, admin baru tidak diberi pemilik, hitungan per admin, operator tanpa pemilik tidak ikut, dan sisa kuota tidak pernah negatif.
- Guard sumber untuk route: memastikan `POST /accounts` memakai `operatorQuotaLeft` dan tidak lagi menghitung global. Mutation test: cek dinonaktifkan, guard gagal. File dipulihkan dan identik.
- Belum ada test HTTP untuk penolakan 403 di route.
- Database uji `wa_gateway_test` sudah ditambah kolom `owner_id` lewat migrasi. `schema.sql` yang baru sudah diuji dengan impor ke database kosong.
- `php tests/run.php` semua suite lulus. `npm test` 539/539. Tidak ada file Node yang berubah.

## 2026-11-06 - Profil user lewat Auth, kuota staf belum diubah

### Perubahan
- Penulisan profil (`/auth/profile`) dan foto (`/auth/avatar-upload`) dipindah ke `Auth::updateProfile()` dan `Auth::setAvatarUrl()`. SQL dan nilai yang disimpan sama; trim dan pemotongan tetap di route.

### Belum bisa dikerjakan: kuota staf per akun
- Komentar di `/auth/*` menyebut batas staf "per akun", tapi query menghitung **semua** operator di sistem.
- Membuatnya per akun butuh kolom yang menghubungkan operator ke admin pembuatnya (misalnya `users.parent_id`). Tabel `users` tidak punya kolom itu. Akun yang sudah ada juga perlu keputusan: pemiliknya siapa.
- Ini perubahan skema dan aturan bisnis, jadi belum dikerjakan. Perlu keputusan dulu: kuota per admin, atau tetap global.

### Validasi
- `php/tests/test_profile_update.php` (baru, 7 assertion): nama dan avatar tersimpan, `setAvatarUrl` tidak mengubah nama, nilai null mengosongkan kolom, dan username tidak berubah.
- Satu assertion awal salah karena `?? 'x'` menganggap null sebagai kosong. Sudah diperbaiki dengan `array_key_exists`.
- `php tests/run.php` semua suite lulus. `npm test` 539/539. Tidak ada file Node yang berubah.

## 2026-11-06 - Kandidat 2 (lanjutan): hitungan pemakaian AI pindah ke repository

### Perubahan
- Dua query hitung pemakaian AI di `/api/v1/auth/me` (hari ini dan total) dipindah ke `MessageRepo::aiUsage()`. SQL-nya sama persis dan nilai yang dikembalikan tidak berubah.

### Yang sengaja tidak diubah
- `/auth/me` tidak dipakai bridge Node. Node tidak memanggil route `/auth/*`, jadi tidak ada kode Node yang berubah.
- Hitungan batas staf (`routes/auth.php`, sekitar baris 304) menghitung **semua** operator di sistem, padahal komentarnya menyebut "per akun". Ini perilaku yang sudah berjalan dan belum diputuskan mana yang benar, jadi tidak diubah di sini.
- Penulisan profil (`UPDATE users` di `/auth/profile` dan `/auth/avatar-upload`) dan daftar user aktif (`/users`) belum dipindah.

### Validasi
- `php/tests/test_ai_usage.php` (baru, 3 assertion): hanya source `ai` yang dihitung, `manual` tidak, hari ini dan total dibedakan, dan device user lain tidak ikut.
- Mutation test: filter `source = 'ai'` dihapus dari hitungan hari ini, dan test gagal (harapan 2, hasil 3). File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus. `npm test` 539/539.

## 2026-11-06 - Kandidat 2 (bagian awal): impor kontak laporan tidak lagi fatal

### Bug
- `POST /api/v1/reports/import` (tipe kontak) memanggil `Db::fetch()` dan `Db::exec()`. Dua method itu tidak ada di kelas `Db`, jadi setiap baris valid langsung fatal error. Dashboard tidak memanggil endpoint ini, jadi dampaknya hanya untuk pemanggil API langsung.

### Perubahan
- `ContactRepo::importUpsert()`: upsert kontak impor yang sama semantiknya dengan SQL asli (nama dan kategori kosong tidak menimpa, source `import`).
- `routes/reports.php` memanggil method itu, bukan SQL langsung.
- Belum dikerjakan dari kandidat 2: SQL di `routes/gateway.php` (dipakai bridge Node, kontrak respons harus tetap), `routes/auth.php` (metrik dashboard), dan transaksi rename device di `routes/devices.php`.

### Validasi
- `test_contacts.php`: grup `importUpsert` (6 assertion) dan dua guard sumber yang memastikan `reports.php` tidak memanggil `Db::fetch/exec` lagi. Mutation test guard: pemanggilan lama disisipkan kembali dan guard gagal. File dipulihkan dan identik.
- Belum ada test HTTP untuk endpoint ini; route hanya diuji lewat repository dan guard.
- `php tests/run.php` semua suite lulus. `npm test` 539/539. Tidak ada file Node yang berubah.

## 2026-11-06 - Paritas normalisasi nomor CSV dikunci lewat fixture bersama

### Temuan
- Usulan "pindahkan normalisasi nomor ke server" dari review arsitektur ternyata tidak diperlukan. Browser dan server sudah menghasilkan hasil yang sama untuk 22 kasus uji (termasuk notasi ilmiah Excel `8.12346E+10`).
- Preview CSV/paste tetap dihitung di browser (CLAUDE.md), jadi usulan itu juga akan mengubah aturan yang disengaja.
- Yang belum ada adalah penjagaan: tidak ada test yang memastikan kedua sisi tetap sama.

### Perubahan
- `php/tests/fixtures/phone_cases.json`: 22 kasus paritas, dibaca oleh PHP.
- `test_schedule.php`: grup paritas (sisi server, `Schedule::normalizePhoneCell`).
- Test sisi browser sempat ditambahkan di `tests/unit/` lalu dihapus atas permintaan: kode Node (termasuk test-nya) tidak boleh diubah. Akibatnya paritas sisi browser sekarang tidak dijaga otomatis.

### Validasi
- Mutation test di sisi server: cabang prefix `8` di `Validate::normalizePhone` dinonaktifkan, 80 assertion gagal. File dipulihkan dan identik.
- Mutation test sisi browser dilakukan saat test-nya masih ada (7 test gagal), sebelum dihapus.
- `php tests/run.php` semua suite lulus. `npm test` 539/539.

### Belum
- Nomor pemilik (`normalizeOwnerPhone` di `blast.js`) masih lebih longgar dari server. Server tetap menolak saat disimpan (`routes/blast.php:225`), jadi hanya pesan error-nya yang muncul belakangan. Tidak diubah di sini.

## 2026-11-06 - Jadwal: preview, import, dan create memakai aturan gap dan pipeline yang sama

### Perubahan
- `Schedule::resolveGap($body, $setMin, $setMax)`: aturan "form menang, kosong pakai setting" sekarang fungsi murni yang bisa diuji tanpa DB. `sched_gap()` hanya membaca Settings lalu memanggil ini.
- `sched_plan($body)`: urutan parse, spread, tolak file rusak, dan buang blacklist dipusatkan. Preview dan import sekarang memanggil helper yang sama, jadi keduanya tidak bisa berbeda diam-diam.
- Create tidak diubah polanya (satu pesan, bukan file), hanya ikut `sched_gap` yang baru.

### Validasi
- `tests/test_schedule.php`: grup `resolveGap` (6 assertion): body menang, string kosong, tanpa field, sebagian, dan setting tertukar.
- Mutation test: blacklist dihapus dari `sched_plan` dan 4 assertion HTTP gagal (import dan preview). File dipulihkan dan identik.
- `php tests/run.php` semua suite lulus. `npm test` 539/539.
- Node.js tidak diubah: `index.js` dan `src/` tidak tersentuh.

## 2026-11-06 - Jadwal: PUT dengan satu sisi gap tidak lagi menimpa sisi lain

### Bug
- `PUT /api/v1/schedules/{id}` yang hanya membawa `delay_min_sec` (atau hanya `delay_max_sec`) memanggil `Schedule::normalizeGap` dengan sisi yang tidak dikirim = `null`. Sisi itu jatuh ke default 30/90, jadi nilai gap yang sudah tersimpan di baris ditimpa diam-diam.

### Perbaikan
- `Schedule::gapForUpdate($body, $row)`: sisi yang tidak dikirim memakai nilai baris yang sudah ada. Route PUT memanggil helper ini.
- Pilihan ini sengaja: pengaturan global `SCHEDULE_GAP_*` tidak dipakai di jalur update, karena baris sudah membawa nilai yang dipilih saat jadwal dibuat.

### Validasi
- `tests/test_schedule.php`: grup `gapForUpdate` (5 assertion), termasuk min melebihi max baris dan baris tanpa nilai.
- `tests/test_schedule_http.php`: PUT 30-300, lalu PUT hanya `min=40`; max harus tetap 300.
- Mutation test: route dikembalikan ke `normalizeGap` lama, dan test HTTP gagal (`max` jadi 90). File dipulihkan dan diverifikasi identik.
- `npm test` 539/539; `php tests/run.php` semua suite lulus.

## 2026-11-06 - Pendaftaran publik bisa ditutup admin; perbaikan skema users

### Yang berubah
- `Auth::register()` memeriksa `ALLOW_REGISTER` setelah tahu ada akun. Akun pertama selalu boleh dibuat walau saklar ditutup, sama dengan jalur Google (`google_auth.php`).
- Halaman login menyembunyikan tautan daftar saat `register-status` melaporkan `open=false`.
- `schema.sql`: kolom `users.avatar_url` ditambahkan. Kode sudah memakainya (`Auth::user()`, profil), tapi schema tidak membuatnya, jadi instalasi baru gagal dengan error 1054 di setiap request yang butuh login.
- `install/migration-2026-11-avatar-gender.sql`: untuk database yang sudah berjalan (`avatar_url`, `gender`, `birth_date`).

### Validasi
- `php tests/test_register_switch.php` 8/8. Test sekarang memastikan minimal satu akun ada dulu, supaya skenario "tertutup" menguji penolakan sungguhan.
- Belum ada mutation test untuk aturan akun pertama: test memakai database yang sudah berisi akun, jadi cabang "tabel kosong" belum tercakup.

### Catatan
- Toggle pendaftaran di Pengaturan > Operasional dan perbaikan halaman operator sudah ada di commit `2663a6f`. Perubahan ini tidak mengubahnya.

## 2026-11-04 - Kelola User (admin): tambah/ubah user dari dashboard

Sebelumnya satu-satunya cara menambah akun adalah lewat form daftar publik,
dan di sana hanya akun pertama yang jadi admin - sisanya selalu operator.
**Aturan itu TIDAK diubah**: itu satu-satunya pertahanan yang membuat
pendaftaran publik yang selalu terbuka tetap aman (lihat komentar di
`Auth::register()`). Membuat semua pendaftar jadi admin akan memberi akses
admin penuh ke siapa pun yang menemukan URL daftar.

Sebagai gantinya: admin sekarang bisa tambah dan ubah user **dari dalam
dashboard** (menu profil → Kelola User), dengan role dipilih langsung saat
itu - jalur ini terkunci di belakang `Auth::requireAdmin()`, bukan terbuka
ke publik.

### Penjagaan paling penting
**Admin aktif terakhir tidak bisa diturunkan jadi operator atau
dinonaktifkan** - baik oleh dirinya sendiri maupun admin lain. Tanpa
penjagaan ini, sistem bisa berakhir tanpa admin sama sekali, dan tidak ada
yang bisa memulihkannya karena endpoint inilah satu-satunya jalan membuat
admin baru.

Di frontend, role dan status dikunci di modal kalau yang diedit adalah akun
yang sedang login sendiri - mencegah operator mencoba menguncinya sebelum
sempat mendapat pesan error dari server.

### Yang berubah
- `php/lib/auth.php` - `validateCredentials()` (dipakai bersama `register()`
  dan `createByAdmin()`), `createByAdmin()`, `updateByAdmin()`, `listAll()`.
- `php/routes/auth.php` - `GET/POST /accounts`, `PUT /accounts/{id}`.
  Endpoint `GET /users` (dipakai dropdown pemilik device) tidak diubah.
- `php/js/pages/users.js` (baru) - halaman daftar, modal tambah/edit.
- `php/app.html` - menu "Kelola User" di menu profil (hidden default, admin
  saja), modal `#modalUserAccount`.
- `php/js/app.js` - route `/users`, toggle `.admin-only` dari role user.

### Validasi
- `php/tests/test_user_accounts.php` (24 assertion): buat admin/operator,
  role tidak dikenal ditolak, username ganda ditolak, `listAll()`
  menyertakan user disabled, reset password, dan penjagaan admin aktif
  terakhir (termasuk kasus admin lain ada tapi statusnya disabled).
- `tests/unit/userAccountsUi.test.js` (9 test): elemen modal, kunci
  username saat edit, kunci role/status untuk akun sendiri, tidak
  mengirim field yang dikunci.
- Mutation test: pemeriksaan "admin aktif lain" dihapus di backend -> 2
  assertion gagal. Pemeriksaan "diri sendiri" dihapus di frontend -> 1 test
  gagal. Kedua file dipulihkan dan diverifikasi identik.
- Diperbaiki saat mengerjakan ini: `tests/unit/sidebarNav.test.js` mengunci
  isi menu profil persis `[/template, /antrean, /pengaturan]` - diperbarui
  menyertakan `/users`.
- `npm test`: 539/539 PASS. `php tests/run.php`: SEMUA SUITE LULUS.

### Belum diuji
- Tampilan modal dan menu profil di browser sungguhan.

## 2026-11-04 - Endpoint GET /send-message dikembalikan (kompatibilitas)

Endpoint ini ada di versi lama proyek (`index.js.bak`) dan dihapus saat
arsitektur dipindah ke api.php + dashboard di hosting. Ternyata masih dipakai
banyak aplikasi eksternal yang sudah berjalan, jadi dikembalikan - bentuk
request dan respons dibuat **persis sama** dengan versi lama supaya aplikasi
itu tidak perlu diubah.

```
GET /send-message?device_id=<device_code>&tujuan=<nomor>&pesan=<teks>
```

(`session=` juga diterima, dan menang atas `device_id=` kalau dua-duanya
dikirim - sama seperti versi lama.)

**Sengaja tanpa token.** Ini keputusan operator setelah saya sampaikan
risikonya: nomor dan isi pesan ada di query string (tercatat di log), dan
siapa pun yang tahu alamat VPS + device_id bisa kirim pesan dari device itu.
Operator memilih tetap tanpa token karena banyak aplikasi yang sudah
memanggil endpoint ini tidak bisa diubah sekaligus.

### Yang berubah
- `src/webApi/sendMessageQuery.js` (baru) - logika murni, dipisah dari
  `index.js` supaya bisa diuji tanpa Express/Baileys sungguhan. Memakai
  `SessionManager.get()` untuk cek koneksi dan `sock.sendMessage()` langsung
  (tidak lewat `message_queue`, jadi tidak kena jeda anti-ban worker - sama
  seperti versi lama, yang memang mengirim seketika).
- Pesan yang terkirim lewat jalur ini dilaporkan ke Riwayat/Home dengan
  `source: 'api'` (tambahan dari versi lama, supaya tidak jadi titik buta
  operator). Kegagalan lapor tidak menggagalkan respons ke pemanggil.
- `index.js` - route `GET /send-message` didaftarkan, memanggil modul di atas.

### Test
- `tests/unit/sendMessageQuery.test.js` (9 test): parameter hilang, device
  tidak terkoneksi, prioritas `session=` vs `device_id=`, format nomor
  dengan/tanpa `@`, bentuk respons sukses dan gagal identik dengan versi
  lama, pelaporan ke Riwayat, dan kegagalan lapor tidak menggagalkan respons.
- Mutation test: prioritas `session=`/`device_id=` ditukar, format nomor
  diseragamkan paksa, dan `catch` pada pelaporan dihapus - ketiganya masing-
  masing membuat 1 assertion gagal. File dipulihkan dan diverifikasi identik
  setelah setiap mutasi.
- `npm test`: 530/530 PASS. Tidak ada perubahan di `php/`, jadi
  `php tests/run.php` tidak dijalankan ulang.

## Pagination di semua menu daftar

Daftar yang tadinya memuat ratusan data sekaligus sekarang dipaging. Setiap halaman
menampilkan **1-20 dari N**, tombol Sebelumnya dan Berikutnya, dan pilihan 10, 20,
50, atau 100 per halaman. Pindah halaman mengambil data dari server, bukan memuat
semua lalu memotong di browser.

Menu yang dipaging:
- **Devices**: tabel dipaging. Statistik dan notifikasi memakai daftar lengkap (sampai
  200 device), supaya angkanya tetap benar.
- **WA Sender** (riwayat pesan), **Antrean**, **Contact Management**, **Blast & Schedule**
  (kampanye), dan **Template Pesan**.
- **Bot Auto Reply**: riwayat balasan dan LIST RULE di modalnya.

Yang berubah di server:
- Template: `limit`/`offset`, dengan `total` yang dihitung dari seluruh data yang cocok
  (bukan jumlah halaman). Tanpa `limit` tetap mengembalikan semua, untuk pemanggil lama.
- Riwayat pesan (`/messages`): `offset` dan `sources` (mis. `bot,ai`) dalam satu
  permintaan. Sebelumnya riwayat bot dua kali minta lalu digabung di browser, dan
  paging-nya tidak mungkin tepat.
- LIST RULE (`/bot/rules`): `limit`/`offset`, dan `total`.

Saat filter atau pencarian berubah, halaman kembali ke yang pertama. Berpindah device
di Bot juga kembali ke halaman pertama.

Test: `test_pagination.php` 10/10 PASS. `pagination.test.js` memastikan setiap menu
memakai pager. `pagerBar` dicek di jsdom untuk halaman pertama, tengah, terakhir, dan
kosong. `npm test` 512/512, `run.php` penuh lulus, dan database aplikasi tidak berubah.

Yang belum dipaging:
- Tabel rincian penerima di modal Detail Blast masih memuat sampai 200 baris.
- Pencarian di LIST RULE masih di browser, jadi hanya mencari di halaman yang tampil.
  Kalau daftar rule sangat banyak, pencarian itu perlu dipindah ke server.

Catatan: `handlerAiFlow.test.js` mengukur waktu nyata (jeda human-typing). Sekali gagal
saat suite penuh berjalan karena beban, tapi lulus saat dijalankan sendiri. Test itu
perlu dibuat tidak bergantung pada waktu.

Belum diverifikasi di browser.

## Devices: auto-refresh mengikuti status device

Sebelumnya tabel Devices diperbarui setiap 8 detik dengan interval tetap, dan
perubahan status tidak memberi tanda apa-apa. Sekarang:

- **Interval adaptif.** Kalau ada device yang sedang menyambung (`initializing`,
  `waiting_scan`, `connecting`, `reconnecting`), pembaruan tiap **2 detik**. Kalau
  semua sudah stabil, tiap **6 detik**.
- **Notifikasi perubahan.** Saat device menjadi `connected` muncul "terhubung".
  Saat menjadi `disconnected` atau `failed` muncul "terputus". Pembacaan pertama
  hanya mencatat, tidak memunculkan notifikasi.
- **Waktu pembaruan terakhir** ditampilkan di atas tabel ("Diperbarui HH:MM:SS").
- Polling berhenti sendiri saat halaman ditutup (fungsi stop dikembalikan ke router).

Pengecekan jsdom: saat ada device `connecting`, 2 pembacaan dalam 4,5 detik. Setelah
`connected`, 1 pembacaan dalam 7 detik. Notifikasi dan label waktu berubah.

Test: `deviceAutoRefresh.test.js` 5/5 PASS. `deviceStats.test.js` diarahkan ke
`paint()`. `npm test` 501/501.

Belum diverifikasi di browser, terutama notifikasi saat koneksi sungguhan berubah.

## Halaman Jadwal dipindah ke folder tidak_dipakai (tidak ikut upload ke hosting)

Halaman Jadwal sudah digabung ke Blast & Schedule, jadi file-nya tidak dipakai lagi.
Sekarang dipindah ke `tidak_dipakai/` di luar `php/`. Isi `php/` adalah yang diupload
ke hosting, jadi folder ini tidak ikut terupload.

Yang dipindah:
- `php/js/pages/jadwal.js` -> `tidak_dipakai/php/js/pages/jadwal.js`
- Test khusus halaman itu: `jadwalInputMode`, `jadwalPage`, `scheduleTemplate`,
  `xlsxUpload` -> `tidak_dipakai/tests/unit/`

Yang dilepas dari aplikasi:
- Route `#/jadwal` (`app.js`) dan tag script `jadwal.js` (`app.html`).
- Entri Jadwal di tes layout dan tes pencarian/tanggal.
- Salinan `jadwal.js` di XAMPP.

Yang TIDAK dipindah: backend jadwal (`routes/schedule.php`, `ScheduleRepo`,
`/api/v1/schedules`), karena dipakai dispatcher dan impor Blast & Schedule.

Cakupan test impor: `sheetStartAt.test.js` sekarang membaca `blast.js` (25/25 bersama
`xlsxUpload` yang lama, lalu `xlsxUpload` dipindah). Test backend `test_xlsx.php` tidak
berubah. Test UI khusus teks halaman Jadwal ikut dipindah.

`npm test` 496/496. Lihat `tidak_dipakai/README.md` untuk cara mengembalikannya.

## Home jadi halaman pertama setelah login; kartu Jadwal digabung ke Blast & Schedule

- **Setelah login, halaman pertama adalah Home** (`Router.home = '/home'`).
  Sebelumnya Devices. Hash yang tidak dikenal juga jatuh ke Home.
- **Kartu Jadwal dihapus dari Home.** Jadwal sudah bagian dari Blast & Schedule, jadi
  kartu Blast sekarang memuat "Pesan terjadwal" dan "Berikutnya" (jadwal terdekat).
  Bagian `jadwal` dihapus dari `HomeRepo::overview()`. Ringkasannya sekarang 7 menu.
- Halaman `/jadwal` masih terdaftar sebagai URL langsung, tapi tidak ada di sidebar
  maupun di Home. Kalau mau dihapus sepenuhnya, bilang saja.

Test: `dashboardRemoved.test.js` mengunci `Router.home = '/home'`. `homePage.test.js`
memastikan tidak ada kartu Jadwal. `test_home_overview.php` 11/11 PASS. `npm test` 553/553.

Belum diverifikasi di browser.

## Home: ringkasan semua menu di paling atas sidebar

Menu baru **Home** di paling atas sidebar, di atas Devices. Berisi satu kartu per
menu, masing-masing dengan angka utama, badge **Normal** atau **Perlu dicek**, dan
tombol **Buka** ke halaman menu itu.

- Devices: total, online, offline, dihapus.
- WA Sender: terkirim hari ini, antre, gagal hari ini.
- Blast & Schedule: berjalan, pesan terjadwal, terkirim, gagal.
- Jadwal: menunggu, dan jadwal berikutnya.
- Antrean: menunggu, gagal, terkirim hari ini.
- Bot Auto Reply: rule aktif, balasan hari ini.
- Contact Management: kontak, diblokir.
- Template Pesan: total, aktif.

Data: `GET /api/v1/home/overview` memanggil `HomeRepo::overview()` (`lib/repository.php`),
yang menghitung langsung dari tabel tiap menu. Halaman dimuat ulang otomatis setiap
10 detik. "Perlu dicek" muncul untuk device offline, pesan WA Sender gagal, pesan
Blast gagal, dan antrean gagal.

Devices tetap halaman awal setelah login, supaya perilaku login tidak berubah.
Kalau kamu ingin Home jadi halaman awal, bilang saja.

Test: `test_home_overview.php` 11/11 PASS (selisih angka sebelum dan sesudah data
uji ditambahkan). `homePage.test.js` 7/7 PASS. `sidebarNav.test.js` diperbarui untuk
urutan baru (Home lalu Devices). `npm test` 552/552. `run.php` penuh lulus.

Catatan: menu Dashboard dulu dihapus, dan `dashboardRemoved.test.js` masih lulus.
Home adalah halaman baru dengan nama dan fungsi yang berbeda, bukan Dashboard lama.

Belum diverifikasi di browser.

## Bot Auto Reply: detail dan hapus permanen di riwayat balasan, susunan tombol konsisten

**Susunan tombol.** Tombol Buat Rule, List Rule, dan pilihan device dipindah dari
atas kartu ke baris judul Riwayat Balasan, bersama Refresh. Pola yang sama dengan
Blast & Schedule, Devices, dan WA Sender.

**Detail balasan.** Setiap baris punya tombol **Detail**. Modal `modalBotDetail`
menampilkan waktu, nomor pembalas, kategori, device sumber (nama dan kode), rule
yang dipakai (nomor rule manual, atau Rule AI), status kirim, dan isi balasan.

**Hapus permanen.** Tombol **Hapus** di baris, atau **Hapus Permanen** di modal
detail, menghapus baris dari tabel `messages` dengan `DELETE` sungguhan. Tidak ada
soft-delete. Alurnya:
- Konfirmasi dulu.
- `POST /api/v1/bot/history/{id}/delete` memanggil `MessageRepo::deleteBotReply()`.
- Hanya pesan keluar dengan source `bot` atau `ai` yang bisa dihapus. Pesan manual
  dan pesan masuk ditolak (0 baris terhapus), jadi riwayat bot tidak bisa dipakai
  untuk menghapus pesan lain.
- id yang tidak ada dijawab 404. Setiap penghapusan dicatat di audit log
  (`bot.reply_deleted`).

Ini memakai `POST`, bukan `DELETE`, karena komentar di `routes/messages.php`
menyebut frontend belum memakai DELETE. Penghapusan massal yang sudah ada
(`/messages/bulk`) tidak diubah.

Test: `test_bot_history.php` 6/6 PASS (balasan bot dan AI terhapus dari database,
pesan manual tidak terhapus, id tidak ada = 0 baris). `botRuleSource.test.js`
menambah tes tombol dan modal. `menuHeaderLayout` sekarang juga mencakup Bot.
`npm test` 545/545. `run.php` penuh lulus, database aplikasi tidak berubah.

Belum diverifikasi di browser: tombol, modal, dan konfirmasi hapus.

## Blast & Schedule: susunan tombol konsisten dengan Devices dan WA Sender

Tombol "Buat Blast & Schedule" di Blast & Schedule sebelumnya berdiri sendiri di
atas kartu, dan filter tidak dibungkus dengan cara yang sama seperti di menu lain.

Sekarang di baris judul kartu, dalam satu wadah `card-tools`:
- filter (cari, status, bulan, tahun, dari, sampai, reset),
- tombol **Buat Blast & Schedule** (`btn btn-primary btn-sm`),
- tombol **Refresh** (`btn btn-sm`).

Ukuran dan urutannya sama dengan menu Devices dan WA Sender. Tidak ada lagi
`page-action` di atas kartu. Logika tidak berubah.

Test: `menuHeaderLayout.test.js` sekarang juga mencakup Blast (10/10). `npm test`
542/542.

Belum diverifikasi di browser.

## Bot Auto Reply: nomor pembalas di riwayat balasan ditampilkan lengkap

Kolom **Nomor** di riwayat balasan menampilkan nama kontak (kalau ada), bukan
nomornya. Sekarang kolom itu hanya menampilkan nomor pembalas, dengan format yang
sama dengan Contact Management (`target_phone` dari server, dibentuk oleh
`Validate::prettyPhone`). Nama kontak tidak lagi menggantikan nomor.

Test: `botRuleSource.test.js` 8/8 PASS, termasuk pengecekan bahwa sel Nomor memakai
`target_phone` dan tidak memakai `chat_name`. `npm test` 540/540.

Belum diverifikasi di browser.

## Bot Auto Reply: LIST RULE langsung berubah tanpa tutup modal atau refresh manual

Di modal LIST RULE, tombol Aktifkan/Nonaktifkan dan Hapus sebelumnya hanya
memuat ulang halaman di belakang modal, bukan isi daftarnya. Akibatnya status di
dalam modal baru berubah setelah modal ditutup dan dibuka lagi.

- Setelah Aktifkan, Nonaktifkan, atau Hapus, daftar langsung dimuat ulang. Label
  tombol dan badge status berubah saat itu juga.
- Selama modal terbuka, daftar diperbarui sendiri setiap 5 detik. Ini menangkap
  perubahan dari tab atau perangkat lain. Modal tidak ditutup oleh pembaruan ini.
- Polling berhenti sendiri begitu modal ditutup.
- Kata pencarian dan kategori tetap utuh saat daftar diperbarui.

Test: `tests/unit/botRuleSource.test.js` 7/7 PASS (termasuk pemuatan ulang setelah
tombol dan polling yang berhenti saat modal tertutup). Pengecekan jsdom: klik
Nonaktifkan memuat ulang daftar, label berubah jadi Aktifkan, dan modal tetap
terbuka. `npm test` 539/539.

Belum diverifikasi di browser.

## Bot Auto Reply: LIST RULE menampilkan sumber device (termasuk device terhapus)

Sebelumnya LIST RULE hanya menampilkan rule dari device yang sedang dipilih. Rule
dari device yang sudah dihapus jadi tidak terlihat, padahal masih ada di database.

Sekarang LIST RULE menampilkan rule dari **semua** device. Setiap baris punya kolom
**Sumber device**: nama device, kodenya, dan statusnya.
- **Online**: device status `connected`.
- **Offline**: device selain itu (disconnected, offline, failed).
- **Dihapus**: device sudah soft-delete. Rule-nya tetap tampil, tidak disembunyikan.

Data: `GET /api/v1/bot/rules` (`routes/replies.php`) memanggil `BotRuleList::all()`
(`lib/repository.php`). Rule AI dan rule manual digabung, masing-masing dengan
`device_id`, nama, kode, dan status device. Device yang sudah hilang sama sekali
dari tabel tetap tampil sebagai "Device tidak ditemukan".

Tombol Aktifkan dan Hapus tetap memakai endpoint per-rule yang sudah ada, jadi
rule device terhapus juga bisa dinonaktifkan atau dihapus dari sini. Kalau daftar
baru gagal dimuat, halaman memakai cara lama (device yang dipilih).

Test: `test_bot_rule_list.php` 11/11 PASS (status online/offline/dihapus, rule
device terhapus tetap ada dengan sumbernya, kategori ai/manual). Di
`tests/unit/botRuleSource.test.js` 5 tes memastikan endpoint, pemuatan, kolom,
dan label status ada. `npm test` 537/537. `run.php` penuh lulus.

Belum diverifikasi di browser.

## Test HTTP: jalan penuh di salinan app + database uji, dibersihkan setiap run

Menutup dua hal yang tertunda dari entri sebelumnya: suite HTTP sekarang
benar-benar dijalankan, dan tidak ada lagi data yang tertinggal di database
aplikasi.

**Cara kerja** (`tests/prepare_http_test.php`, dipanggil dari `run.php`):
1. Salinan app dibuat di `htdocs\wa-gateway-test\` dari `php/` (tanpa `tests/`,
   `config.php`, dan `credentials.php`). `config.php` salinannya menunjuk ke
   `wa_gateway_test`, dan base URL-nya ke `wa-gateway-test`.
2. Database `wa_gateway_test` dibangun ulang: semua tabel di-drop, lalu
   `schema.sql` dan migrasi device-id dijalankan.
3. Akun test `wagw_test` dibuat dengan password acak per run. Kredensial itu
   hanya hidup di env proses; tidak ada yang disimpan di file. Akun ini juga
   memegang `api_token` yang sama dengan `NODE_API_TOKEN` (diambil dari `.env`,
   hanya dibaca).
4. Satu device uji disediakan (`wagw_test_device`), karena beberapa suite
   mengambil device pertama yang ada.
5. Setelah run, database uji dibangun ulang lagi (teardown), jadi tidak ada sisa.

Database aplikasi tidak pernah disentuh oleh run ini: diverifikasi dengan
menghitung baris per tabel sebelum dan sesudah run penuh. Angkanya sama.

**Hasil**: `php tests/run.php` keluar dengan kode 0, "SEMUA SUITE LULUS", tanpa
skip. Semua 21 suite PHP lulus, termasuk `test_http`, `test_safety`,
`test_watchdog`, `test_ai_bot`, dan `test_schedule_http`.

**Perubahan kode pendukung:**
- `Http::$base` membaca `WAGW_BASE_URL` (`tests/harness.php`).
- Suite HTTP tidak lagi di-skip. Kalau salinan app tidak menjawab, suite itu
  di-skip dengan alasan tercetak, dan ringkasan tidak mengatakan "lulus".
- `test_prepare_http.php` (9/9): penulisan ulang config hanya mengubah blok
  database, penjaga menolak `wa_gateway`, dan pembacaan token dari `.env`.

**Catatan:** salinan `htdocs\wa-gateway-test\` tetap ada setelah run (hanya
database-nya yang dibangun ulang). Itu disengaja, supaya bisa dicek manual.
Menjalankan `run.php` lagi akan menimpanya dengan kode terbaru.

## Test: suite lulus tanpa menyentuh database aplikasi

Tindak lanjut dari perbaikan database di atas. Hasil terakhir dengan
`WA_TEST_DB_NAME=wa_gateway_test`: **semua suite lulus**, 8 suite HTTP di-skip
dengan alasan yang tercetak, `npm test` 532/532.

- **Suite HTTP di-skip secara eksplisit** (`run.php`): `test_http`,
  `test_schedule_http`, `test_template_http`, `test_xlsx_http`,
  `test_xlsx_browser`, `test_watchdog`, `test_safety`, `test_ai_bot`. Request-nya
  dijawab Apache dan menulis ke database aplikasi. Jalankan dengan
  `WAGW_HTTP_APP_DB=1` hanya bila disengaja. Sebelumnya suite ini juga gagal
  karena login (429/401), jadi tidak ada yang hilang dari hasil yang bisa
  dipercaya.
- **Tidak ada lagi ketergantungan pada device `nabil`.** `test_unit` dan
  `test_schedule` membuat fixture sendiri dan menghapusnya setelah selesai.
- **Assertion audit log** di `test_unit` menulis satu entri sendiri dulu, jadi
  tidak bergantung pada isi database dari run sebelumnya.

Yang belum: login ke suite HTTP masih memakai kredensial test yang tidak ada di
repo ini, jadi suite HTTP belum bisa dijalankan dengan benar dari sini.

## Database: test tidak lagi menulis ke database aplikasi, dan skema dilengkapi

**Akar masalah.** `config.php` menulis nama database secara tetap
(`wa_gateway`). Env `WA_TEST_DB_NAME` hanya dipakai sebagai penjaga di
`test_register.php`, jadi suite CLI tetap menulis ke database aplikasi. Hasilnya
111 device `test_aibot_*` ("Uji WA BOT AI", "Uji Endpoint AI") tertinggal di
database asli, soft-delete, dengan 222 baris `command_queue` dan 80 `ai_bots`
ikut menumpuk.

**Perbaikan kode.**
- `Db::testDbOverride()` (`lib/db.php`): kalau `WA_TEST_DB_NAME` diset **dan**
  proses CLI, koneksi diarahkan ke database itu. Apache dan hosting tidak
  terpengaruh. Kalau nilainya sama dengan database aplikasi, dilempar error:
  test menolak berjalan.
- `TestDb::pdo()` (`tests/harness.php`) memakai fungsi yang sama.
- `test_db_target.php` (11/11 PASS): tanpa env, env uji, bukan CLI, spasi,
  env = database aplikasi ditolak, dan skema memuat tabel blast serta kolom users
  Google.

**Skema.** `install/schema.sql` sekarang memuat:
- `users.email`, `users.google_id`, `uq_users_google_id`, `idx_users_email`
  (sebelumnya hanya ditambah lewat ALTER saat runtime).
- `broadcast_campaigns` dan `broadcast_recipients` (sebelumnya hanya dibuat
  saat runtime oleh `BlastMigration`).

Pemeriksaan: skema baru diterapkan ke database scratch sementara, lalu
dibandingkan dengan database aplikasi. Tabel, kolom, indeks, dan foreign key
sama semua. Scratch itu sudah dihapus.

**Data (database `wa_gateway`).** Dilakukan dalam satu transaksi, setelah backup
penuh ke `C:\xampp\backup_wa_gateway\wa_gateway_before_cleanup_20261102_130205.sql`:
- Dihapus: 111 device dengan `device_code` `test_%` dan nama "Uji ...",
  222 baris `command_queue` untuk kode itu, dan 80 `ai_bots` serta 56
  `ai_rules` (lewat CASCADE).
- Tidak disentuh: device dan data milik kamu. Ini termasuk device `TES`,
  kampanye `TES`, riwayat pesannya, dan pesan keluar ke nomor nyata. Itu tes
  manual kamu, bukan data uji saya, jadi tidak saya hapus tanpa konfirmasi.
- `ai_bots.ai_model` diubah defaultnya menjadi `gemini-3.5-flash-lite`, sesuai
  `AiBotRepo::DEFAULT_MODEL`. Data yang sudah ada tidak berubah.

**Masih terbuka.**
- Suite HTTP (`test_http`, `test_template_http`, `test_schedule_http`,
  `test_safety`, `test_watchdog`, `test_xlsx_http`, `test_ai_bot`) tetap menulis
  ke database aplikasi, karena request-nya dijawab Apache dan Apache memakai
  database aplikasi. Env tidak diteruskan ke Apache. Perlu keputusan: suite HTTP
  dijalankan terpisah atau tidak sama sekali di database aplikasi.
- `test_unit`: `findByCode('nabil')` mengandalkan device `nabil` yang hanya ada
  di database aplikasi. Harus dibuat sebagai fixture di test.
- Kredensial login test juga masih menyebabkan 429 dan 401 di suite HTTP
  (kegagalan lama, belum diperbaiki).

Test: `npm test` 532/532. Suite CLI dengan `WA_TEST_DB_NAME=wa_gateway_test`
lulus, kecuali dua assertion `nabil` yang tercatat di atas.

## Filter tanggal: tampilan lebih rapi, tanpa teks mm/dd/yyyy

Picker tanggal di filter menampilkan teks placeholder `mm/dd/yyyy` dari browser
saat belum diisi. Sekarang yang tampil hanya ikon kalender dan label **Dari** /
**Sampai** di depan input. Setelah tanggal dipilih, tanggalnya tampil.

- `filterDatePicker()` membungkus picker dalam `.date-filter`. Kelas
  `has-value` ditambahkan saat input berisi, dan teks input disembunyikan
  selama kosong lewat CSS.
- Dipakai di semua menu dengan filter tanggal, termasuk Blast & Schedule.
- Perilaku callback tidak berubah.

Test: `tests/unit/menuSearchDate.test.js` mengunci aturan CSS yang
menyembunyikan teks saat kosong dan wrapper `.date-filter` di helper.
Pengecekan jsdom: status `has-value` berubah saat tanggal dipilih, dan callback
tetap jalan. `npm test` 532/532.

Belum diverifikasi di browser.

## Blast & Schedule: pilihan tahun mulai 2026 dan seterusnya

Dropdown tahun sebelumnya hanya menampilkan tiga tahun di sekitar tahun
berjalan. Sekarang daftarnya mulai dari 2026, naik satu-satu, sampai 10 tahun
setelah tahun berjalan (saat ini 2026 sampai 2036). Tahun berjalan tidak
pernah terlewat, dan daftarnya ikut bertambah setiap tahun.

Fungsi `blastYearList()` menghasilkan daftar itu. Test:
`tests/unit/blastFilter.test.js` 12/12 PASS. `npm test` 531/531.

## Semua menu: pencarian ikon dan filter tanggal dari/sampai

Setiap menu (kecuali Bot Auto Reply) sekarang punya:
- **Pencarian berbentuk ikon.** Klik ikon, kolom muncul. Kolom kembali menjadi
  ikon saat kosong dan kehilangan fokus. Esc mengosongkan dan menutup. Kalau
  ada filter aktif, kolomnya langsung terbuka.
- **Filter tanggal dari/sampai** dengan picker kalender yang sama dengan
  halaman Jadwal.

Per menu:
- **Devices**: cari nama, device code, atau nomor. Tanggal = waktu dibuat.
- **WA Sender (Riwayat Pesan)**: cari nomor atau isi pesan. Tanggal = waktu
  dibuat.
- **Contact Management**: cari nomor atau nama (sudah ada, sekarang ikon).
  Tanggal = waktu dibuat.
- **Template Pesan**: cari nama atau isi (sudah ada, sekarang ikon). Tanggal
  = waktu dibuat.
- **Antrean**: cari nomor atau isi pesan. Tanggal = waktu masuk antrean.
- **Jadwal**: cari nomor atau isi pesan. Tanggal = **waktu jadwal** (scheduled_at),
  bukan waktu dibuat, karena itu yang dibaca operator di halaman ini.
- **Blast & Schedule**: pencarian nama sekarang ikon. Filter tanggal memakai
  picker yang sama.

Server: setiap daftar menerima `q` (cari teks, `%` dan `_` dianggap teks biasa)
dan rentang tanggal (`from`/`to`, batas atas inklusif sampai akhir hari).
Tanggal salah dijawab 422 dengan pesan per field. Jadwal memakai `date_from`/
`date_to` yang sudah ada di API.

Catatan: antrean, jadwal, dan riwayat pesan sebelumnya tidak punya pencarian
teks di API. Ketiganya sekarang menerima `q`.

Test:
- `test_menu_filters.php` 16/16 PASS: validasi, dan filter nyata di antrean,
  kontak, template, pesan, dan jadwal dengan data uji.
- `tests/unit/menuSearchDate.test.js`: setiap menu punya `searchToggle`,
  `filterDatePicker`, dan `readDateFilter`; Bot tidak disentuh.
- Perilaku pencarian ikon dicek di jsdom (buka, tutup saat kosong, Esc).
- `npm test` 529/529 PASS.

Batasan:
- Tampilan di browser belum diverifikasi (Chrome tidak tersedia di mesin ini).
- Daftar masih memuat jumlah data tetap per tampilan; belum ada "muat lebih banyak".
- Pengaturan dan Bot Auto Reply tidak diubah.

## Semua menu: filter dan tombol sejajar dengan Refresh di baris judul

Pola dari riwayat Blast & Schedule diterapkan ke menu lain. Judul di kiri;
pencarian, filter, tombol aksi, dan Refresh di kanan dalam satu baris. Baris
hanya turun di layar sempit. Bot Auto Reply tidak diubah (menunggu pembahasan).

- CSS baru `.card-tools` (kontrol di kanan judul) dan `.card-head` boleh turun
  baris. Menggantikan inline `style="flex-wrap:wrap"` dan `spacer` di setiap
  halaman.
- **Devices**: tombol "Buat Device" masuk ke baris judul, tidak lagi berdiri
  sendiri di atas kartu.
- **WA Sender**: "Buat Pesan" masuk ke baris judul "Riwayat Pesan".
- **Contact Management**: "Buat Kontak" masuk ke baris judul bersama pencarian
  dan filter sumber/kategori.
- **Template Pesan**: "Buat Template Pesan" masuk ke baris judul bersama
  pencarian. Tombol "Buat baru" yang duplikat dihapus; keduanya membuka modal
  yang sama. `templatePage.test.js` disesuaikan.
- **Antrean**: filter device, status, dan sumber sejajar dengan Refresh.
- **Jadwal**: toolbar filter (status dan device) yang dulu di bawah judul
  dipindah ke baris judul, bersama Refresh.

Logika dan handler tidak berubah; hanya susunan DOM dan kelas CSS.

Test: `tests/unit/menuHeaderLayout.test.js` 8/8 PASS. Mengunci bahwa setiap
menu punya `card-tools` di dalam `card-head`, tidak ada `page-action` di atas
kartu, dan tidak ada `flex-wrap` inline. `npm test` 519/519 PASS.

Yang belum diverifikasi: tampilan di browser. Chrome tidak tersedia di mesin
ini, jadi penempatan hanya dipastikan lewat test struktur dan sintaks.

## Blast & Schedule: filter riwayat sejajar dengan tombol Refresh

Bar filter sebelumnya dirender di baris sendiri di bawah judul, sehingga
terlihat turun dan tidak rapi. Sekarang filter ada di baris judul, di kiri
tombol Refresh. Baris hanya turun di layar sempit.

- Filter masuk ke dalam `card-head` (`blast-head`), sebelum Refresh.
- Tanggal dari/sampai memakai picker dengan ikon kalender, sama dengan
  halaman Jadwal, bukan input tanggal bawaan browser.
- Bulan dan tahun tetap dropdown dengan ukuran dan gaya yang sama dengan
  status.
- Logika filter tidak berubah; hanya tampilan.

Test: `tests/unit/blastFilter.test.js` 10/10 PASS (termasuk posisi filter
sebelum Refresh, picker tanggal, dan `flex-wrap` di CSS). `npm test` 511/511.

Yang belum diverifikasi: tampilan di browser. Chrome tidak tersedia di mesin
ini, jadi lebar dan penempatan hanya dipastikan lewat test struktur dan CSS.

## Blast & Schedule: pencarian dan filter riwayat blast

Daftar riwayat di Blast & Schedule sebelumnya hanya memuat 50 blast terbaru
tanpa filter. Sekarang ada bar pencarian di atas daftar.

- **Cari nama** blast (ketik, tunggu sebentar, langsung tersaring).
- **Status**: Berjalan, Terjadwal, Selesai, Dihentikan. Ini status yang sama
  dengan yang tampil di kartu, dihitung dengan aturan yang sama
  (`campaignState()` di JS dan `campaignListBase()` di PHP).
- **Bulan dan tahun dibuat**: memilih bulan dan/atau tahun mengisi rentang
  tanggal dari/sampai. Bulan tanpa tahun memakai tahun berjalan. Tahun saja
  berarti satu tahun penuh.
- **Dari / sampai tanggal**: rentang manual. Mengubah tanggal manual melepas
  pilihan bulan dan tahun.
- **Reset** mengosongkan semua filter.

Filter dijalankan di server (`GET /blast/campaigns?q=&state=&from=&to=`).
Browser tidak menyaring sendiri, karena daftar hanya memuat sebagian data,
jadi filter di browser tidak akan menemukan blast yang lebih lama. Total
angka di atas daftar ikut mengikuti filter ("N cocok dengan filter").

Input yang salah ditolak dengan 422 dan pesan per field: tanggal selain
`YYYY-MM-DD`, tanggal mulai setelah tanggal akhir, status yang tidak dikenal,
dan pencarian lebih dari 100 karakter.

Pencarian `%` dan `_` dianggap teks biasa, bukan wildcard SQL.
Mutation test: escape LIKE dimatikan -> `test_blast.php` 1 FAIL dari 60
(`A_B` ikut mencocokkan `AXB`); dipasang lagi -> 60/60 PASS.

Test: `test_blast.php` 60/60 PASS (pencarian, rentang inklusif sampai akhir
bulan, total mengikuti filter, status turunan, validasi).
`tests/unit/blastFilter.test.js` 7/7 PASS. `npm test` 508/508 PASS.
Perilaku UI dicek di jsdom: pilih bulan dan tahun, ketik cari, tanggal manual,
dan reset menghasilkan query yang benar.

Batasan: daftar tetap memuat 50 blast per tampilan. Blast yang lebih lama
hanya bisa dijangkau lewat filter, belum ada tombol "muat lebih banyak".

## Blast & Schedule: deduplikasi pesan masuk tanpa key.id WhatsApp

Entri sebelumnya menyisakan celah: pesan masuk tanpa `wa_message_id` tidak
bisa dideduplikasi. Dari pemeriksaan kode, `handler.js` mengirim `null` kalau
`msg.key.id` hilang, dan `retries: 3` di `reportMessage` berarti pengiriman
ulang yang sama memang bisa terjadi.

Dedupe berdasarkan isi saja tidak aman: dua pesan "ok" sah dari orang yang
sama akan terbaca duplikat. Jadi id sintetis dibuat dari device, pengirim,
waktu pesan (`messageTimestamp`), isi, dan pushName. Retry membawa timestamp
yang sama; pesan sah berikutnya punya timestamp berbeda.

- `src/whatsapp/messageId.js`: `incomingMessageId()`. Pakai `key.id` kalau ada.
  Kalau tidak, id `synth:<sha256>`. Kalau timestamp juga tidak ada, `null`
  (tidak ada dedupe), karena tanpa waktu tidak ada yang bisa dibedakan dengan
  aman.
- `handler.js` memakai helper itu untuk `wa_message_id` pesan masuk.
- Dashboard tidak perlu diubah: `findIncomingByWaId` sudah mencocokkan string
  id apa pun untuk pesan masuk.

Batasan: dua pesan sah dengan isi, pengirim, dan detik yang sama persis tetap
terbaca duplikat. Itu jarang, tapi tidak bisa dibedakan tanpa id WhatsApp.

Perlu restart Node bridge supaya perubahan ini berlaku.

Test: `tests/unit/messageId.test.js` 7/7 PASS. Termasuk id stabil untuk retry,
waktu berbeda menghasilkan id berbeda, device berbeda tidak bertabrakan, dan
`Long` dari protobuf. Mutation test: baris lama di `handler.js` dikembalikan ->
1 FAIL dari 7; dipasang lagi -> 7/7 PASS. `npm test` 501/501 PASS.

## Blast & Schedule: kunci atomik untuk auto-teruskan + deduplikasi pesan masuk

Dua celah dari entri sebelumnya, sekarang ditutup.

**1. Dua balasan bersamaan dari nomor yang sama.** Pengecekan "sudah
diteruskan" dan penandaan dulu terpisah, jadi dua balasan yang masuk
berdekatan bisa sama-sama lolos. Sekarang `autoForwardReply()` berjalan dalam
satu transaksi dan mengunci baris nomor itu dengan `SELECT ... FOR UPDATE`.
Yang kedua menunggu, lalu melihat "sudah diteruskan" dan berhenti.

**2. Pesan masuk yang dikirim ulang Node.** Sebelumnya setiap pesan masuk
disimpan lagi, dibalas lagi, dan diteruskan lagi. Sekarang `gateway.php`
mencari `wa_message_id` pesan masuk dulu (`MessageRepo::findIncomingByWaId`).
Kalau sudah ada, request dijawab `duplicate: true` tanpa menyimpan atau
memproses apa-apa. Hanya pesan `direction = 'in'` yang dicek, supaya id pesan
keluar tidak ikut menghalangi.

Test: `test_blast.php` 47/47 PASS. Termasuk:
- kunci baris: koneksi lain memegang `FOR UPDATE` pada nomor itu, dan
  `autoForwardReply` harus menunggu lalu gagal karena timeout, bukan lolos.
- pencarian `wa_message_id`: ketemu untuk pesan masuk, tidak ketemu untuk
  pesan keluar dengan id yang sama.
- urutan di gateway: cek duplikat dilakukan sebelum `recordReply`.

Mutation test, dan yang tidak tertangkap:
- `FOR UPDATE` dihapus -> test tetap PASS. Tidak tertangkap. Test kunci hanya
  membuktikan forward menunggu kunci baris. Celah waktu antara pengecekan dan
  penulisan tidak bisa dipicu secara deterministik dalam satu proses. Jaminan
  ini ada di InnoDB dan belum punya test yang bisa menangkap pelanggarannya.
- cabang duplikat di gateway belum punya test perilaku. Test hanya mengunci
  urutan pemanggilan dan keberadaan `findIncomingByWaId`.

Batasan yang masih ada: dua pesan masuk yang persis sama tetapi dengan
`wa_message_id` kosong (kalau Node tidak mengirim id) tidak terdeteksi.

Suite PHP lain: test blast, dispatch, kontak, dan schedule non-HTTP lulus.
Suite yang gagal (`test_http`, `test_schedule_http`, `test_template_http`,
`test_ai_bot`, `test_xlsx_http`, `test_safety`, `test_watchdog`) gagal karena
login HTTP: 429 (rate limit setelah percobaan login berulang) dan 401. Satu
assertion di `test_unit` (`findByCode('nabil')`) bergantung pada data device
yang hanya ada di database aplikasi, bukan di database test. Belum ada yang
diperbaiki di sini.

## Blast & Schedule: auto-teruskan hanya sekali per nomor

Aturan yang diminta: satu nomor yang membalas diteruskan ke nomor pemilik
SEKALI. Balasan berikutnya dari nomor yang sama, termasuk di kampanye lain,
tidak diteruskan lagi. Nomor yang tidak membalas tidak pernah diteruskan.

Ini mengoreksi entri di bawah: di sana tertulis "setiap balasan diteruskan",
dan itu sudah tidak berlaku.

- `BlastRepo::autoForwardReply()` memeriksa apakah nomor pengirim sudah punya
  baris `broadcast_recipients` dengan `forwarded_to_owner = 1`. Kalau sudah,
  tidak ada yang masuk antrean. Pemeriksaannya per nomor, bukan per baris
  penerima, supaya nomor yang sama di kampanye lain juga terhitung.
- Tombol Teruskan manual tidak berubah dan tetap bisa dipakai kapan saja.

Mutation test: penjaga "sudah diteruskan" dimatikan -> `test_blast.php` 2 FAIL
dari 40; dipasang lagi -> 40/40 PASS.

Catatan: kalau ada dua pesan masuk dari nomor yang sama persis bersamaan,
pemeriksaan ini belum atomik, jadi keduanya bisa lolos. Belum ditangani.

## Blast & Schedule: balasan penerima diteruskan otomatis ke nomor pemilik

Sebelumnya tombol Teruskan harus ditekan manual untuk setiap balasan.
Ternyata sudah ada kode auto-teruskan di `routes/gateway.php`, tapi tidak
pernah berhasil: (1) memakai kunci `recipient` dan `source = system`, sama
seperti bug Teruskan dulu, dan (2) `normalizePhone()` yang mengembalikan
`null` lolos dari cek `!== ''`, sehingga `recordReply(null)` melempar
TypeError untuk setiap pesan masuk yang tidak punya nomor pengirim. Request
berhenti sebelum sampai ke bagian teruskan.

Sekarang:
- Balasan baru dari penerima blast langsung masuk antrean ke nomor pemilik
  yang dipilih (`OWNER_PHONE`), memakai jalur yang sama dengan tombol Teruskan.
- Hanya balasan yang benar-benar masuk yang diteruskan. Penerima yang diam
  tidak menghasilkan apa-apa.
- Setiap balasan diteruskan, termasuk balasan kedua dari orang yang sama.
- Tidak diteruskan kalau: fitur dimatikan (`FORWARD_FEEDBACK_ENABLED`), belum
  ada nomor pemilik, atau pengirimnya adalah nomor pemilik sendiri.
- Gagal meneruskan dicatat ke error log, tapi tidak membatalkan pesan masuk
  yang sudah tersimpan.
- Logika ada di `BlastRepo::autoForwardReply()`, bukan di route.

Mutation test: guard "pengirim = pemilik" dimatikan -> `test_blast.php` 1 FAIL
dari 38; guard null di gateway dikembalikan ke `!== ''` -> 1 FAIL dari 38.
Dipasang lagi -> 38/38 PASS.

Catatan yang belum ditangani: endpoint pesan masuk belum punya deduplikasi
berdasarkan `wa_message_id`. Kalau Node mengirim ulang pesan yang sama (retry
setelah timeout), balasan itu bisa diteruskan dua kali.

## Pengaturan: kartu WA Pemilik, tersinkron dengan Blast & Schedule

Sebelumnya daftar nomor pemilik hanya bisa dilihat dan ditambah dari modal
Detail blast. Sekarang Pengaturan punya kartu **WA Pemilik** yang menampilkan
semua nomor, menandai mana yang dipilih, dan bisa menambah atau memilih nomor.

- Kartu memakai `GET /blast/owners`, `POST /blast/owners`, dan
  `PUT /blast/owners/selected`, endpoint yang sama dengan dropdown Blast.
  Karena data hanya ada di server, perubahan di satu tempat langsung terbaca
  di tempat lain: modal Detail blast mengambil daftar setiap kali dibuka, dan
  kartu Pengaturan mengambil daftar setiap kali halaman dibuka atau setelah
  tambah/pilih.
- Tidak menulis `OWNER_*` lewat `/settings`, karena endpoint itu hanya admin.

Perbaikan kecil di sekitarnya: test `pengaturanModal` untuk rotasi token
masih mencari `$id('tokBox')` di body `rotateToken()`, padahal penulisan
token sudah dipindah ke `showToken()`. Test sekarang mengikuti pemanggilan itu.

Tes: `tests/unit/pengaturanOwner.test.js` (5 tes) mengunci kartu di daftar
`sections`, pemuatan di `mount()`, pemakaian endpoint blast yang sama, dan
pemuatan ulang setelah tambah/pilih. `npm test` 494/494 PASS.

## Blast & Schedule: nomor WA pemilik bisa ditambah dari modal Detail

Sebelumnya dropdown WA Pemilik memakai `GET/PUT /settings`, yang hanya
admin. Operator mendapat 403 saat menambah atau memilih nomor, jadi tombol
Teruskan tetap tidak punya tujuan.

- Endpoint khusus blast, dibuka untuk operator (`Auth::require()`):
  `GET /blast/owners`, `POST /blast/owners` (tambah), dan
  `PUT /blast/owners/selected` (pilih dari daftar yang sudah ada).
- Daftar tersimpan di `OWNER_PHONES` (dipisah koma), yang dipilih di
  `OWNER_PHONE`. Memilih atau menambah juga menyalakan
  `FORWARD_FEEDBACK_ENABLED`.
- Dropdown punya pilihan **+ Tambah nomor baru...**. Kalau belum ada nomor,
  kolom isian langsung terbuka. Kalau sudah ada, kolom disembunyikan sampai
  dipilih.
- Nomor divalidasi dengan `Validate::normalizePhone` (0812 -> 62812). Nomor
  yang tidak valid ditolak dengan 422 dan tidak disimpan.

Tes: `tests/unit/ownerDropdown.test.js` mengunci bahwa ketiga endpoint
memakai `Auth::require()` (bukan `requireAdmin`) dan dropdown tidak lagi
memanggil `Api.settings()` atau `Api.updateSettings({OWNER_...})`.
`test_blast.php` 26/26 PASS, `npm test` 489/489 PASS.

## Blast & Schedule: tombol Hentikan

Sebelumnya blast yang sudah jalan tidak bisa dihentikan dari dashboard.
Tombol **Hentikan** (daftar blast + modal Detail, dengan konfirmasi) memanggil
`POST /blast/campaigns/{id}/cancel` -> `BlastRepo::cancelCampaign()`.

- Yang dibatalkan: jadwal `pending`, jadwal `queued` yang baris antreannya
  masih `pending`, dan baris `message_queue` itu sendiri. `cancelBatch` lama
  hanya menyentuh `pending`, jadi pesan yang sudah dipindah dispatcher ke
  antrean tetap terkirim walau "dibatalkan".
- Yang tidak bisa dibatalkan: yang sudah terkirim, dan yang sedang
  `processing` (sedang dikirim worker, paling banyak satu per device).
- Status kampanye jadi `cancelled`, tampil **Dihentikan**; tombol hanya
  muncul selama masih ada pesan yang belum terkirim. Tercatat di audit.

Mutation test: pembatalan baris antrean dimatikan -> `test_blast.php` 3 FAIL
dari 20; dipasang lagi -> 20 PASS.

## Blast & Schedule: batas anti-ban akhirnya berlaku + cek blacklist saat dispatch

Temuan: batas "pesan/menit, pesan/jam, pesan/nomor/jam" di Pengaturan
hanya dicek di WA Sender (`routes/send.php`). Blast menulis ke
`scheduled_messages`, lalu dispatch (`POST /gateway/schedules/dispatch`)
memindahkannya ke `message_queue` TANPA cek kuota - delay custom 5 detik =
~720 pesan/jam dari satu nomor, dan dua kampanye jalan bersamaan berlipat.

- Logika dispatch pindah ke `ScheduleRepo::dispatchDue()` (route tinggal
  memanggilnya dalam satu transaksi, sama seperti sebelumnya).
- Sebelum masuk antrean: nomor blacklist -> `cancelled` (nomor bisa minta
  berhenti SETELAH dijadwalkan); kuota per menit / per jam per device dan
  per penerima per jam -> DITUNDA (kembali `pending`, `scheduled_at` mundur
  60/600 detik, alasan di `error`). Tidak dibuang: blast tetap selesai,
  hanya lebih lambat.
- Kuota menghitung antrean `pending + processing + sent`. `checkSendQuota`
  lama hanya menghitung `processing + sent`, jadi pesan yang baru masuk
  antrean tidak terhitung dan satu dispatch bisa memasukkan 200 pesan.
- Respons dispatch menambah `deferred`.
- Diverifikasi: dispatch dipicu Node (`index.js` -> `ScheduleDispatcher.start()`
  tiap `SCHEDULE_POLL_INTERVAL_SEC`), bukan browser. Blast tetap jalan saat
  dashboard ditutup selama Node hidup dan hosting bisa dijangkau.

Test: `php/tests/test_dispatch_safety.php` (14 assertion, skip kalau ada
jadwal asli yang sudah due supaya tidak ikut terkirim).

Mutation test: cek kuota per menit dimatikan -> 7 FAIL dari 14; dipasang
lagi -> 14 PASS.

## Devices: detail device lengkap

Kolom Status memotong catatan gateway (`truncate(..., 40)`), jadi alasan
device offline berakhir "...". Sekarang ada tiga jalan ke modal
**Detail Device** (`#modalDeviceDetail`, `showDeviceDetail()`):

- tombol **Detail** di kolom Aksi,
- klik nama device,
- klik catatan status yang terpotong.

Modal menampilkan status + catatan gateway utuh, nama, Device ID, Device
Code, nomor, terakhir aktif (tanggal + "x lalu"), rule aktif, total pesan,
catatan device, dibuat, dan diperbarui. Teks yang bisa diklik memakai
`.link-btn` (button tanpa gaya bawaan, garis bawah saat hover) supaya bisa
dijangkau keyboard.

## Bot Auto Reply: cari rule di LIST RULE

Modal LIST RULE punya kotak cari (`#ruleSearch`). `filterRuleRows()`
mencocokkan isi rule AI, keyword, dan balasan manual (tidak peduli huruf
besar/kecil); mengetik "ai" atau "manual" saja menyaring kategori.
Disaring di browser karena kedua daftar sudah dimuat utuh untuk kartu
statistik. Polling 15 detik membaca isi kotak cari saat merender ulang, jadi
hasil cari tidak hilang. Kotak dikosongkan setiap modal dibuka.

## Blast & Schedule: tombol Kontak membuka modal List Kontak

Tombol **Kontak** di modal Blast & Schedule sekarang membuka modal **List
Kontak** (`#modalBlastContacts`): pencarian nama/nomor, tabel Nomor / Nama +
checkbox (dan centang-semua untuk yang tampil), tombol SIMPAN. Hasilnya
tampil di modal Blast sebagai "N kontak dipilih" + tombol Ubah pilihan.

- Data diambil langsung dari Contact Management setiap modal dibuka
  (`personal: 1` - tanpa grup, tanpa peserta grup, wajib bernomor - ditambah
  `blacklisted: 0`), jadi selalu sinkron. Pencarian di server.
- Centangan disimpan per nomor di draft, jadi tetap ada saat kata kunci
  berganti; Batal / X / klik luar membuang draft, hanya SIMPAN yang dipakai.
- Bug lama: mode Kontak mengirim `display_name` sebagai nama. Untuk kontak
  tanpa nama, `list()` mengisinya dengan nomor (`name_is_fallback`), jadi
  `{nama}` berubah jadi "0812-..." dan `saveFromBlast` menyimpan nomor itu
  sebagai nama kontak. `contactsToRecipients()` mengirim nama kosong.

Mutation test: pengecekan `name_is_fallback` dimatikan -> `blastPage.test.js`
1 FAIL; dipasang lagi -> 17 PASS.

## Contact Management: "Pesan Masuk" hanya chat langsung ke device, nomor wajib tampil

Temuan di data lokal: dari 58 kontak bersumber pesan masuk, 42 adalah
**peserta grup** yang tidak pernah chat ke device - `gateway.php` menyimpan
`sender_jid` setiap pesan masuk, termasuk pesan di grup. Dan 16 yang benar
chat langsung semuanya tersimpan TANPA nomor karena WhatsApp mengirim @lid.

- `ContactRepo::recordIncoming()` menggantikan `upsertFromMessage` untuk
  pengirim: pesan di grup / newsletter / broadcast tidak lagi membuat kontak
  pribadi. Kontak ber-`source = 'group'` naik jadi `whatsapp` begitu orangnya
  chat langsung.
- Kolom baru `contacts.device_id`: device yang dichat (pesan masuk) atau
  yang dipilih di Blast & Schedule. Tidak ditimpa kalau sudah ada. Kolom
  Sumber menampilkan "ke <device>" / "via <device>".
- Backfill sekali jalan saat kolom `device_id` dibuat: kontak whatsapp yang
  tidak punya pesan masuk langsung ditandai `group` (tersembunyi, TIDAK
  dihapus - blacklist mencocokkan jid), dan `device_id` diisi dari pesan
  masuk pertama. Di data lokal: 42 -> group, 16 -> device tercatat.
- Nomor asli untuk @lid: `src/whatsapp/senderPhone.js` mengambilnya dari
  `msg.key.remoteJidAlt` (chat pribadi) / `participantAlt` (grup), dengan
  cadangan `sock.signalRepository.lidMapping.getPNForLID()` (Baileys 7).
  `handler.js` mengirimnya sebagai `sender_phone`. **Perlu restart Node.**
- Kontak disimpan dengan JID nomor (`628..@s.whatsapp.net`) kalau nomornya
  diketahui. Baris @lid lama dipindah; kalau JID nomor sudah ada, digabung
  (blacklist/nama/kategori/device ikut). Tanpa ini satu orang tersimpan dua
  kali: dari chat (@lid) dan dari blast (nomor).
- Contact Management dan kartunya hanya menghitung kontak yang punya nomor.
  Kontak @lid lama muncul begitu orangnya chat lagi dan Node membaca nomornya.

Test: `test_contacts.php` (33 assertion), `senderPhone.test.js` (6),
`contactsPage.test.js` (+ sumber device).

Mutation test: pengecekan grup di `recordIncoming` dimatikan -> 1 FAIL;
`canonicalJid` dibuat selalu memakai @lid -> 3 FAIL; dipasang lagi -> 33 PASS.

`test_ai_bot.php` crash di `makeDev(NULL, 0)`: FK `fk_devices_user` menolak
`created_by = 0`. Penyebabnya login test gagal (kredensial), bukan perubahan
ini - user id 0 dipakai sebagai pemilik.

## Sidebar: Contact Management di bawah Bot Auto Reply

Urutan: Devices -> WA Sender -> Blast & Schedule -> Bot Auto Reply ->
Contact Management. `sidebarNav.test.js` mengunci urutan ini.

## Contact Management: menu baru, kontak otomatis dari Blast & Schedule

Menu **Contact Management** (`#/contacts`, di bawah Blast & Schedule):
kartu Nomor Tanpa Nama / Nomor Dengan Nama / Total Nomor, tombol **Buat
Kontak** (modal: nomor, nama, kategori, blacklist), dan tabel Nomor / Nama /
Sumber / Kategori / Aksi dengan cari + filter sumber/kategori.

- Tabel `contacts` mendapat kolom `source` (`manual` | `blast` |
  `whatsapp`, default `whatsapp` karena semua baris lama dari pesan masuk)
  dan `category`. Ditambahkan otomatis oleh `ContactRepo::ensureColumns()`
  dan ada di `schema.sql`.
- `POST /blast/campaigns` memanggil `ContactRepo::saveFromBlast()` setelah
  kampanye dibuat: nomor baru tersimpan dengan sumber Blast & Schedule, tanpa
  nama = NULL (tampil **No Name**). Kontak yang sudah ada **tidak ditimpa**
  nama maupun sumbernya; hanya nama yang masih kosong yang diisi. Gagal
  menyimpan kontak hanya dicatat, tidak membuat blast tampak gagal.
- Blast ke nomor tanpa nama sudah jalan sebelumnya (`{nama}` -> "Kak");
  tidak diubah.
- Kategori tetap: Pelanggan, Prospek, Reseller, Supplier, Lainnya
  (`ContactRepo::CATEGORIES`; test menyamakan daftar JS dengan PHP).
- Blacklist bisa diatur lagi dari modal kontak. Sejak WA Contact Saver
  dihapus, Blast dan WA Sender menolak nomor blacklist tapi tidak ada tempat
  untuk mengaturnya.
- Grup WhatsApp tidak ditampilkan (`personal=1`) dan tidak ikut dihitung.
- Endpoint baru: `GET /contacts/stats`, `POST /contacts`,
  `DELETE /contacts/{id}`; `PUT /contacts/{id}` menerima `category`, dan
  nama kosong disimpan NULL supaya kembali "No Name".

Test: `php/tests/test_contacts.php` (19 assertion), `contactsPage.test.js`.
Test PHP sempat salah sendiri: `$row['display_name'] ?? 'x'` selalu `'x'`
untuk NULL, jadi assertion "disimpan NULL" tidak akan pernah lulus.

Mutation test: `saveFromBlast` dibuat selalu menimpa nama ->
`test_contacts.php` 3 FAIL dari 19; dipasang lagi -> 19 PASS.

## WA Sender: kotak peringatan anti-ban di modal Buat Pesan dihapus

Supaya modal lebih bersih. Batasnya tetap berlaku di Node.js dan tetap
bisa diatur di Pengaturan > Batas Anti-Ban; yang dihapus hanya kotak
informasinya. `Api.settings()` di `kirim.js` ikut dibuang karena satu-satunya
pemakainya kotak itu - halaman ini sekarang satu request lebih sedikit.

Insiden: commit `7fa3ab5` sempat RUSAK. Edit yang menghapus kotak ditolak
hook, edit yang membuang `settings` lolos, lalu rantai `npm test | grep &&
commit` tetap jalan karena `grep` sukses walau ada test gagal. Kotak masih
memakai `settings` yang sudah tidak ada -> modal Buat Pesan error saat
dibuka, dan salinan XAMPP ikut rusak sampai commit berikutnya.
Assertion `fmtSec(settings.MESSAGE_DELAY_MIN)` di `frontend.test.js` dibuang
karena kotak yang dijaganya memang sudah dihapus; cek `fmtTime` tetap ada.

## Modal Buat Device: Nama Tampilan paling atas

Urutan field jadi Nama Tampilan -> Nomor HP -> Device Code -> Device ID.
Nama satu-satunya field wajib, dan `Modal.open` memfokuskan input pertama,
jadi kursor sekarang langsung di field wajib. Device ID (hanya untuk pindah
dari program lama) paling bawah. `deviceResponsive.test.js` mengunci urutan.

## Devices: tabel Riwayat Device diringkas jadi 5 kolom

Tabel 8 kolom + 5 tombol melebar di laptop dan di HP jadi 8 baris label per
device. Sekarang 5 kolom:

- **Device**: nama + `#id · device_code` (ID tetap terlihat, karena
  `devices.id` dan `device_code` sering tertukar).
- **Nomor**, **Status** (badge + "aktif x menit lalu" + catatan gateway),
  **Aktivitas** ("3 rule · 120 pesan"), **Aksi**.
- Tombol aksi dibungkus `.device-actions` (flex, wrap) - bukan `td` yang
  di-flex, karena itu merusak tata letak tabel di desktop. Di mode kartu
  tombol rata kiri selebar kartu.
- Tombol **QR** jadi `btn-primary` kalau device belum `connected`: langkah
  berikutnya pasti scan QR. Tombol "ID" diberi nama "Ubah ID";
  `data-action="device-hash"` tidak berubah karena dipakai `changeDeviceId`.

Test: `deviceResponsive.test.js` - batas "minimal 8 td" diganti 5, ditambah
test daftar kolom dan tombol QR yang ditonjolkan.

## Token bridge Node.js bisa dilihat setelah password

- `POST /settings/gateway-token/reveal {password}`: admin saja (sama dengan
  rotasi), CSRF, rate limit profil login per user, audit
  `gateway.token_revealed` / `_reveal_failed` tanpa nilai token. Berada di
  luar zona `/api/v1/gateway/*` karena itu aksi browser, bukan Node.
- Verifikasi password dipusatkan di `Auth::passwordMatches()`; reveal kunci
  Gemini ikut memakainya.
- Modal Token Bridge di Pengaturan: kotak token tersembunyi, Lihat ->
  password -> token tampil, Salin, Sembunyikan.
- Bug: `#modalToken` di `app.html` tidak pernah dibuka dari mana pun, jadi
  token baru hasil Rotasi Token ditulis ke kotak yang tidak pernah terlihat
  - operator merotasi token tanpa bisa menyalin token barunya, dan Node.js
  langsung 401. Modal itu dan wiring `mTkCopy` / `mTkRotate` dihapus; token
  hasil rotasi sekarang langsung tampil di modal Token Bridge.

## Kunci Gemini bisa dilihat setelah password, peringatan AI tanpa kunci

- `POST /auth/gemini-key/reveal {password}` mengembalikan kunci milik user
  yang login, hanya kalau password benar (`Auth::revealGeminiKey`). Id user
  dari session, tidak ada parameter id - kunci orang lain tidak bisa dibaca.
  Rate limit profil login (10/menit per user), CSRF wajib, audit
  `users.gemini_key_revealed` / `_reveal_failed` tanpa nilai kunci. Respons
  sudah `Cache-Control: no-store`.
- Pengaturan > Akun: tombol Lihat -> kolom password -> kunci tampil di kolom
  kunci; Sembunyikan mengosongkannya lagi.
- Sudah benar sebelumnya, diverifikasi: kunci per user (`users.gemini_api_key`,
  gateway memakai kunci pemilik device), dan AI tidak jalan tanpa kunci
  (`reason: no_api_key` di gateway + cek ulang di `aiBot.isEligible`).
- Bot Auto Reply: peringatan kalau ada rule AI aktif tapi pemilik device
  belum punya kunci (`aiKeyWarning`). `GET /devices/{id}/ai-rules` sekarang
  `{items, has_owner, owner_is_me, owner_has_key}` - status kunci PEMILIK
  device, bukan user yang membuka halaman, dan hanya boolean.
- `confirmDialog()` dulu memanggil `Modal.closeAll()`, jadi Hapus kunci /
  Rotasi Token dari dalam modal Akun/Token ikut menutup modal itu. Sekarang
  hanya overlay dialognya sendiri yang dihapus (sekaligus tidak lagi
  meninggalkan overlay lama di DOM).
- Test di `pengaturanModal.test.js` sempat merah karena komentar di kode
  menyebut `Modal.closeAll()` dan regex-nya ikut mencocokkan komentar.

Mutation test: `password_verify` di `revealGeminiKey` dimatikan ->
`test_gemini_reveal.php` 2 FAIL dari 7; dipasang lagi -> 7 PASS.

## Pengaturan: modal dan kotak menu responsif di HP

- Kotak menu memakai `.setting-grid` (`auto-fit, minmax(220px)`), bukan
  `grid-3`. Di bawah 560px `grid-3` dipaksa tiga kolom untuk kartu angka
  statistik, jadi kotak berisi judul + keterangan menyempit jadi ~100px.
- Tabel Aksi Terakhir jadi `table-stack` dengan `data-label`, tidak perlu
  digeser ke samping di dalam modal.
- Baris kunci Gemini: input + Simpan + Hapus dalam `.gem-row` (flex, wrap).
- Di HP, baris info `.kv` di dalam modal ditumpuk (label di atas, nilai di
  bawah) supaya Base URL dan nilai panjang lain tidak berdesakan.

## Pengaturan: kotak menu + modal per bagian

Halaman Pengaturan tidak lagi satu halaman panjang. Isinya tujuh kotak menu
(Akun, Token Bridge, Batas Anti-Ban, Ketik Manusia, WA Schedule,
Operasional, Aksi Terakhir); klik kotak membuka modal berisi form bagian
itu, dengan tombol Simpan / Ganti Password / Rotasi Token di footer modal.

- Modal dibuat `settingModal()` dan ditaruh DI DALAM node halaman, bukan
  `document.body`. Router mengganti node itu tiap navigasi, jadi modal ikut
  hilang; kalau ditempel ke body, setiap kunjungan menambah modal baru dengan
  id kembar (`set_*`, `btnSave*`) dan `$id()` mengambil yang lama.
- Tombol X + klik-luar dipasang di `settingModal()` sendiri:
  `wireModalDismiss()` hanya menyapu modal statis saat start.
- ID input dan tombol tidak berubah, jadi `wirePengaturan()` dan
  `pengaturanWiring.test.js` (yang menjalankan render sungguhan) tetap jalan.
- Checkbox "Izinkan pendaftaran akun baru" dihapus. `ALLOW_REGISTER` tidak
  ada di `Settings::writableKeys` dan tidak dibaca server mana pun -
  `/auth/register-status` menyatakan pendaftaran **selalu dibuka**. Checkbox
  itu mengaku menyembunyikan form Daftar padahal tidak pernah tersimpan.
- Typo teks ikut dibersihkan ("dianggapESSION", "Command yoritm").

Test: `tests/unit/pengaturanModal.test.js` (baru). `humanTypingDashboard`
disesuaikan dari `humanTypingCard = el(` ke `settingModal('ketik'`.

## Antrean disederhanakan, kotak statistik berjajar

- Kelas `.grid-5` dipakai Antrean dan WA Schedule tapi **tidak pernah punya
  aturan CSS**, jadi lima kotak statistik jatuh jadi satu kolom penuh
  menumpuk ke bawah. Sekarang `repeat(auto-fit, minmax(120px, 1fr))`:
  berjajar ke kanan lalu turun sendiri di layar sempit.
- Filter Device / Status / Sumber pindah ke kepala kartu tanpa label besar
  (tetap punya `aria-label`). Teks "Disimpan di MySQL..." dihapus.
- Tabel jadi 4 kolom: Waktu, Tujuan, Pesan, Status. Sumber tampil sebagai
  badge di sebelah status, alasan gagal di bawahnya; kolom Percobaan
  dihapus. `table-stack` + `data-label` supaya jadi kartu di HP.

Test: `tests/unit/antreanPage.test.js` (baru, 4 test).

## Template Pesan: pola kartu + tombol Buat + daftar, form di modal

Halaman Template Pesan disamakan dengan Devices / WA Sender:

- Satu kartu **Total Template**. Total diambil tanpa filter: `total` dari
  `/templates` ikut terfilter pencarian, jadi saat mencari kartu akan
  menampilkan jumlah hasil cari kalau tidak diambil ulang.
- Tombol **Buat Template Pesan** (dan **Buat baru** di kepala daftar)
  membuka `#modalTemplate`: Nama Template, Pesan, Bersihkan, Pratinjau,
  SIMPAN. Edit memakai modal yang sama.
- **List Template Pesan**: kotak cari, klik nama untuk melihat isi, tombol
  Edit / Hapus bertulisan (bukan ikon), `table-stack` untuk HP.
- Dibersihkan: chip placeholder, input nilai contoh, kolom Placeholder dan
  Pratinjau di tabel. Pratinjau di modal memakai nilai contoh tetap
  (`nama = Budi`), dan memperingatkan placeholder selain `{nama}`/`{nomor}`
  karena Blast & Schedule menolaknya.
- `editTemplate()` / `resetEditor()` tetap bernama sama dan tetap memakai
  `clear($id('tplPreview'))` - dijaga `renderInto.test.js`.

Test: `tests/unit/templatePage.test.js` (baru, 5 test).

## Template: fitur aktif/nonaktif dihapus, pilih template lewat centang

Menu Template Pesan tidak lagi punya kolom Status dan tombol aktif/nonaktif
(ikon X / kaca pembesar yang mudah tertekan tanpa sengaja). Pencarian tetap
ada.

- Karena template yang terlanjur nonaktif tidak bisa diaktifkan lagi dari UI,
  filter `is_active` di `/templates/picker` dan penolakan "template nonaktif"
  di import jadwal dilepas. Kolom `is_active` dan field-nya di API tetap ada.
  `test_template_http.php` sekarang mengharapkan template nonaktif tetap
  muncul di picker.
- Modal Pilih Template di Blast & Schedule: kotak cari, klik nama untuk
  preview isi (klik lagi untuk menutup), checkbox untuk memilih, tombol
  Gunakan. 1 template = isinya masuk kolom PESAN (masih bisa diedit).
  2+ template = tiap nomor dapat salah satu secara acak (`assignTemplates`),
  kolom PESAN dikunci, pilihan bisa dibatalkan.
- `BlastRepo::filterRecipients()` sebelumnya membuang `message` per nomor,
  jadi pengacakan tidak akan pernah berefek. Sekarang dipertahankan.
- Blast hanya mengganti `{nama}`/`{nomor}`; template boleh berisi `{promo}`,
  `{harga}`, dst. Sebelum dikirim, `unknownPlaceholders()` menolak pesan yang
  punya placeholder lain - tanpa itu pelanggan menerima "Diskon {promo}".

Mutation test: pengacakan di `assignTemplates` dimatikan ->
`blastPage.test.js` 1 FAIL; dipasang lagi -> 15 PASS.

## Halaman Riwayat dihapus seluruhnya

Menu, route `#/riwayat`, `js/pages/riwayat.js`, CSS `.chat-*` (tampilan
percakapan), dan `Api.conversations` / `Api.deleteMessages` dihapus.
Bookmark lama `#/riwayat` jatuh ke Devices lewat fallback Router.

- `svgArrow()` dulu tinggal di `riwayat.js` tapi dipakai pagination Antrean
  dan WA Schedule; dipindah ke `ui.js`. Tanpa itu kedua halaman itu error
  `svgArrow is not defined` begitu pindah halaman.
- Yang DIPERTAHANKAN: tabel `messages` dan endpoint `/messages` (dipakai
  Riwayat Balasan di Bot Auto Reply), `/messages/export`, `/messages/bulk`,
  `/conversations`, serta test PHP-nya. Endpoint itu tidak lagi punya tombol
  di dashboard; hapus terpisah kalau memang tidak dibutuhkan.
- Ekspor riwayat ke .xlsx ikut hilang dari UI. Bagian "ekspor Riwayat" di
  CLAUDE.md sekarang hanya berlaku untuk endpoint-nya.
- Test: `riwayatChat.test.js` dihapus, test ekspor Riwayat di
  `xlsxUpload.test.js` dihapus, `sidebarNav.test.js` menambah test bahwa
  halaman, route, script, dan CSS-nya benar-benar hilang dan `svgArrow` ada
  di `ui.js`.

Insiden saat mengerjakan: skrip edit gagal di langkah pertama, tapi `git rm`
di baris berikutnya tetap jalan karena tidak dirantai `&&`. Sesaat salinan
XAMPP memuat `riwayat.js` yang sudah tidak ada. `svgArrow` dipulihkan dari
`git show HEAD:php/js/pages/riwayat.js`, lalu semua langkah diulang.

## Nama aplikasi jadi WA Blast, judul group "Umum" dihapus

- Logo sidebar `WA·Blast`, judul login `WA-Blast`, dan `<title>` di
  `app.html`, `index.html`, `qr.html`, `404.html` jadi "WA Blast". Judul tab
  per halaman ditulis `router.js`, jadi akhirannya ikut diganti di sana.
- Sidebar utama tinggal satu daftar, jadi judul "Umum" tidak membedakan
  apa pun dan dihapus. CSS `.nav-group-title` ikut dihapus karena tidak ada
  pemakai lain.
- Yang TIDAK diganti: nama repo/folder (`wa-gateway`, path XAMPP), komentar
  header file, nama tabel/endpoint, dan teks "acuan WA Gateway" di
  Pengaturan - mengganti path XAMPP memutus test HTTP dan deploy.
- `sidebarNav.test.js`: parser menerima item tanpa judul group (group `''`),
  dan ada test baru yang menolak "Gateway" kembali di judul tampilan.

## Sidebar: Riwayat, Template, Antrean, Pengaturan pindah ke menu profil

Kartu profil di bawah sidebar sekarang `<button id="userMenuToggle">` yang
membuka `#userMenu` berisi Riwayat, Template Pesan, Antrean, dan
Pengaturan. Group Manajemen dan Sistem dihapus; sidebar utama tinggal
group Umum. Tombol Keluar tetap terlihat.

- Item tetap `.nav-item` dengan `data-nav`, jadi sorotan menu aktif dari
  Router dan auto-close sidebar di HP jalan tanpa kode tambahan. Badge
  Template dan Antrean ikut pindah.
- Menu terbuka sendiri kalau halaman aktif ada di dalamnya (saat load dan
  `hashchange`) - kalau tidak, menu yang disorot tersembunyi.
- `aria-expanded` / `aria-controls` untuk screen reader. Isi kartu diganti
  dari `<div>` ke `<span>`: `<div>` di dalam `<button>` tidak valid.
- `.user-menu[hidden] { display: none }` wajib ada: `display: flex` pada
  `.user-menu` mengalahkan atribut `hidden` bawaan browser.

## Sidebar: Bot Auto Reply pindah ke group Umum, group WhatsApp dihapus

Bot Auto Reply sekarang tepat di bawah Blast & Schedule (group Umum:
Devices -> WA Sender -> Blast & Schedule -> Bot Auto Reply). Group WhatsApp
jadi kosong, jadi judulnya ikut dihapus - judul tanpa isi hanya terlihat
seperti menu yang gagal dimuat. Route `#/bot` tidak berubah.

## Sidebar: Blast & Schedule pindah ke group Umum

Menu Blast & Schedule sekarang tepat di bawah WA Sender (group Umum:
Devices -> WA Sender -> Blast & Schedule). Group WhatsApp tinggal Bot Auto
Reply. Badge `scheduleBadge` dan route `#/blast` ikut pindah tanpa berubah;
`sidebarNav.test.js` mengunci posisi barunya.

## Semua modal responsif di HP

Satu set aturan di `app.css`, berlaku untuk semua modal (statis di
`app.html` maupun dari `buildModal()`):

- `max-height: 90dvh` (cadangan `90vh`). `vh` di HP dihitung sebelum toolbar
  browser dikurangi, jadi footer berisi tombol SIMPAN bisa tertutup.
- Footer `flex-wrap: wrap`: modal Token punya tiga tombol yang meluber di
  layar sempit.
- Judul panjang (nama Blast di modal Detail) dipatahkan, tidak mendorong
  tombol X keluar.
- Di bawah 560px: modal jadi lembar dari bawah selebar layar, padding lebih
  kecil, footer memberi ruang `safe-area-inset-bottom`, tombol footer
  merata, dan input 16px - di bawah itu Safari iOS memperbesar halaman saat
  input disentuh.
- Tabel di dalam modal sudah jadi kartu lewat container query
  `.table-wrap:has(> .table-stack)`, tidak perlu aturan baru.

Test: `tests/unit/modalResponsive.test.js` (5 test, merah sebelum CSS-nya
ditulis).

## Semua modal: tombol X dan klik di luar untuk menutup

Modal yang dibuat `buildModal()` sudah punya tombol X dan menutup saat area
blur diklik, tapi 12 modal statis di `app.html` belum - satu-satunya jalan
keluar adalah tombol Batal di bawah, yang di modal panjang harus di-scroll
dulu. `wireModalDismiss()` di `ui.js` memasang keduanya, dan `app.js`
memanggilnya untuk semua `.modal-overlay` saat start, jadi modal baru ikut
otomatis.

- Hanya klik pada overlay itu sendiri yang menutup (`e.target === overlay`);
  klik di dalam modal diabaikan.
- Modal yang sudah punya tombol `.modal-x` tidak ditambahi lagi.
- Modal QR berhenti polling sendiri begitu kelas `open` hilang, jadi aman
  ditutup lewat jalur baru ini.
- Klik di luar akan membuang isi form yang belum disimpan. Diminta user,
  tapi perlu diingat kalau ada keluhan "form saya hilang".

Mutation test: pengecekan `e.target === overlay` dihapus ->
`modalDismiss.test.js` 1 FAIL ("klik di dalam modal tidak boleh menutup");
dipasang lagi -> 4 PASS.

## Blast & Schedule: jam mulai selalu 24 jam

`<input type="time">` tampil mengikuti locale browser/Windows, jadi di
sebagian komputer muncul AM/PM dan operator tidak yakin "8" itu pagi atau
malam. Diganti dua dropdown Jam (00-23) dan Menit (00-59); `blastClock()`
menggabungkannya jadi `HH:MM`. Test di `blastPage.test.js` juga menolak
`type: 'time'` kembali dipakai.

## Blast & Schedule: dua menu digabung, buat lewat modal

Menu WA Schedule dan WA Blast jadi satu: **Blast & Schedule** (`#/blast`).
Blast sejak awal sudah menulis ke `scheduled_messages` (satu `batch_code`
`blast_{id}_{hex}` per kampanye), jadi yang digabung hanya tampilannya - cron
jadwal tetap yang mengirim.

- Halaman: kartu Pesan Terkirim / Gagal / Total, tombol **Buat Blast &
  Schedule**, daftar kampanye dengan tombol **Detail**.
- Modal: Device, Nama, Nomor WA tujuan (MANUAL / Import csv-xlsx / Kontak),
  Pesan + **Pilih Template** (modal Template Pesan: klik preview, Pakai,
  Buat baru), Tanggal + Jam Mulai, Delay (1/2/3 menit + random 0-59 detik,
  atau custom jam/menit/detik = jeda tetap), **MULAI SCHEDULE**.
- Import memakai `/schedules/preview` (tidak menulis apa pun) untuk membaca
  .xlsx di server; CSV tanpa judul kolom diberi header `nomor` di browser.
- Detail: status kirim + alasan gagal per nomor, balasan, tombol Teruskan,
  dan input WA Pemilik. Panel "Kontak yang Membalas" pindah ke sini.
- Badge `scheduleBadge` (sebelumnya tidak pernah diisi siapa pun) sekarang
  menampilkan jumlah pesan blast yang masih menunggu.
- Menu WA Schedule dilepas, tapi route `#/jadwal` tetap terdaftar: jadwal
  yang diimport dari halaman lama hanya bisa dibatalkan per batch di sana.

Bug lama yang ikut diperbaiki:

- `POST /blast/campaigns` memanggil `ApiResponse::ok($campaign, 201)` di
  file `strict_types=1`. Argumen kedua bertipe `?array`, jadi setiap kampanye
  berakhir **TypeError 500 setelah datanya tersimpan** - user melihat gagal,
  lalu mengulang, dan nomor yang sama dikirimi dua kali.
- Status di `broadcast_recipients` tidak pernah diperbarui siapa pun, jadi
  semua kampanye tampak "0 terkirim". Hitungan dan status per nomor sekarang
  diambil dari `scheduled_messages`. Pencocokan memakai
  `SUBSTRING_INDEX`/LIKE dengan `_` di-escape; tanpa itu kampanye 1 ikut
  menghitung pesan kampanye 12.
- Blast tidak memeriksa blacklist dan nomor dobel; sekarang
  `BlastRepo::filterRecipients()` menyaringnya dan jumlah yang dilewati
  dilaporkan.
- `Validate::normalizePhone()` mengembalikan `null` untuk nomor ngawur,
  sedangkan `createCampaign` hanya mengecek `''` - nomor ngawur lolos sampai
  insert gagal dengan `Column 'phone' cannot be null`.
- Delay dibatasi 65535 detik (SMALLINT UNSIGNED); di atas itu MySQL
  memotongnya diam-diam.

Test: `php/tests/test_blast.php` (baru, 13 assertion), `blastPage.test.js`
(baru), `sidebarNav.test.js` dan `jadwalPage.test.js` diperbarui untuk menu
gabungan. Test di `blastPage.test.js` sempat salah sendiri: regex `csv:`
tidak pernah cocok dengan `body.csv =`.

Mutation test: cek blacklist di `filterRecipients()` dimatikan ->
`test_blast.php` 4 FAIL dari 13; dipasang lagi -> 13 PASS.

## Bot Auto Reply: rule AI bisa banyak, kartu Konfigurasi AI dihapus

Rule AI sekarang dibuat dari modal Buat Rule yang sama dengan rule manual,
dan bisa lebih dari satu per device (tabel baru `ai_rules`, dibuat otomatis
oleh `AiRuleRepo` + ada di `schema.sql`). Gateway dan Node **tidak
berubah**: setiap create/toggle/delete menulis ulang `ai_bots.ai_instruction`
dengan gabungan rule aktif (dipisah baris kosong) dan `ai_enabled` sesuai
ada/tidaknya rule aktif. Instruksi lama di `ai_bots` di-seed sebagai rule
pertama saat tabel dibuat.

- Modal MANUAL: Keyword + Balasan, `match_type` default `contains`
  (mengandung). Modal AI: Pesan Rule.
- List Rule menampilkan rule AI dan manual sekaligus, dengan aksi
  Aktifkan/Nonaktifkan dan Hapus untuk keduanya.
- Halaman depan: pilihan device sebaris tombol, lalu **Riwayat Balasan**
  (gabungan `messages` source `bot` + `ai`, kategori Manual / AI).
- Batas total rule AI aktif 4000 karakter, dicek saat membuat dan saat
  mengaktifkan kembali.
- Endpoint baru: `GET/POST /devices/{id}/ai-rules`, `PUT /ai-rules/{id}/toggle`,
  `DELETE /ai-rules/{id}`. `Api.aiBot`/`Api.saveAiBot` dihapus dari
  `api.js` karena tidak ada pemanggil lagi; endpoint `/ai-bot` di server
  tetap ada.

Bug yang ikut terbawa dari versi sebelumnya:

- Modal Buat Rule mengirim `answer`/`type`, padahal server mengharapkan
  `reply_text`. Kartu Rule AI/Manual membaca `type` yang tidak pernah ada,
  jadi selalu 0 sementara Total 1.
- Modal List Rule punya `style="display:none"` inline. `.modal-overlay`
  hanya memakai `visibility`, jadi `Modal.open` tidak pernah bisa
  memunculkannya.
- Kartu Konfigurasi AI mengirim `system_prompt`, field yang ditolak
  `rejectUnknown`.
- Test baru di `botPage.test.js` sempat gagal karena regex di test-nya sendiri
  (escape `\s` hilang) dan karena mengharuskan `Api.toggleReply(`, padahal
  kodenya memakai referensi fungsi.

Mutation test: `sync()` di `AiRuleRepo` dimatikan -> `test_ai_rules.php`
6 FAIL dari 13; dipasang lagi -> 13 PASS.

## Bot Auto Reply: tombol Buat Rule dan List Rule tidak lagi menempel

`.page-action` bukan flex container, jadi `gap` inline yang ditambahkan
sebelumnya tidak berpengaruh apa pun - commit itu "hijau" tanpa mengubah
tampilan. Sekarang `.page-action` di `app.css` memakai `display:flex;
flex-wrap:wrap; gap:10px`, sehingga berlaku juga untuk Devices dan WA Sender.

- Ikon `list` tidak ada di daftar ikon, jadi tombol List Rule menampilkan
  ruang kosong di depan teks. Diganti ke ikon `history`.
- Kartu Konfigurasi AI dikembalikan; kartu itu ada di wireframe dan
  sempat terhapus karena salah tafsir.

## WA Sender: form Buat Pesan sebagai modal (bukan card tersembunyi)

Button "Buat Pesan" di halaman WA Sender sekarang membuka **modal form**
(seperti "Tambah Device" di Devices), bukan toggle card yang tersembunyi.
Modal `#modalSendMessage` ada di `app.html` dan di-render dinamis oleh
`kirim.js` saat button diklik, supaya data form selalu fresh (device,
pesan, nomor diisi ulang setiap kali modal dibuka).

- Modal tertanam di `app.html` dengan body kosong `#sendMessageBody`
- Button Tutup memakai `data-close` global handler dari `app.js`
- Form tidak lagi render inline di page; page hanya punya kartu statistik + Riwayat

## WA Sender: kartu Terkirim / Gagal / Total + Riwayat Pesan manual

Halaman WA Sender sekarang memakai pola yang sama dengan Devices dan hanya
untuk **pesan manual**: tiga kartu (Pesan Terkirim, Pesan Gagal, Total
Pesan), tombol **Buat Pesan** yang membuka form kirim, lalu **Riwayat Pesan**
(waktu, device, nomor, isi, status + alasan gagal). Kartu dan riwayat
diperbarui tiap 8 detik.

**Sumber datanya `message_queue`, bukan `messages`.** `/send-message` hanya
memasukkan pesan ke antrean; pesan yang gagal tidak pernah sampai ke tabel
`messages`. Kalau kartu dihitung dari `/messages`, angka Gagal akan selalu 0.

**`GET /queue/stats` menerima `?source=`** (`manual|api|broadcast|schedule|bot`,
selain itu 422). Tanpa parameter perilakunya sama seperti dulu, jadi badge
antrean di sidebar tidak berubah. `QueueRepo::stats(?string $source = null)`.

Yang keluar dari halaman ini: **antrean massal** (sumbernya `broadcast`,
bukan manual), kartu Status Antrean, dan kartu Aturan Anti-Ban. Batas
anti-ban dipindah jadi keterangan di dalam form Buat Pesan, karena di situlah
operator memutuskan mengirim atau tidak. `queueStatBoxes()` tetap di
`kirim.js` karena dipakai halaman Antrean.

Polling memanggil `loadSenderPanels()` tanpa toast; tombol Refresh memakai
fungsi yang sama dengan toast. Kalau polling memunculkan toast, operator
yang offline dapat notifikasi error tiap 8 detik.

**Mutation test:** filter `WHERE source = ?` dihapus dari `stats()`; 3
assertion di `test_http.php` FAIL (baris `schedule` ikut terhitung).
Dikembalikan, 48/48 PASS.

## Menu Dashboard dihapus, Devices jadi halaman awal

Menu dan halaman Dashboard dihapus dari sidebar. Setelah login, `#/`, dan
hash yang tidak dikenal sekarang membuka **Devices**, dan menu Devices yang
disorot. Caranya lewat `Router.home = '/devices'`; route `/` tidak didaftarkan
lagi.

**Yang hampir ikut rusak:** `dashboard.js` bukan hanya halaman Dashboard.
File itu juga menyimpan `statCard()` dan `miniStat()`, yang dipakai Devices,
WA Sender, dan WA Schedule. Kedua helper itu dipindah apa adanya ke
`js/core/ui.js` (dimuat sebelum `js/pages/*`) sebelum `dashboard.js` dihapus.
Tanpa itu ketiga halaman gagal render dengan `ReferenceError`.
`cardHead()` dan `buildDeviceStatusList()` hanya dipakai Dashboard, jadi
ikut terhapus.

Judul header default (`#pageTitle`) yang tampil sekilas sebelum router jalan
juga diganti dari "Dashboard" ke "Devices".

Endpoint `GET /dashboard/summary` dan `Api.summary()` dibiarkan: tidak ada
halaman yang memanggilnya lagi, tapi menghapusnya mengubah API PHP.

**Jebakan line ending:** `app.js` dan `app.html` di working copy memakai
CRLF. Pola penghapusan yang hanya mencari `\n` meleset di `app.js` dan
menyisakan `\r` yatim (`\r\r\n`) di `app.html`. Keduanya ketahuan karena
skrip penggantinya menolak file yang tidak berubah.

`frontend.test.js` sekarang memuat `miniStat` dari `core/ui.js`, dan
`botPage.test.js` tidak lagi membaca `dashboard.js`.

**Mutation test:** fallback sorotan router dikembalikan ke `'/'`; test
"hash kosong atau tidak dikenal jatuh ke Devices" FAIL. Dikembalikan, PASS.

## Halaman Devices responsif dari HP 320px sampai monitor lebar

- **Tabel Riwayat Device jadi kartu saat kotaknya sempit.** Tiap device satu
  blok berlabel, tombol aksi turun ke baris sendiri. Sebelumnya di HP dan
  tablet tabel 8 kolom ini hanya bisa di-scroll ke samping dan tombol
  Restart/Hapus ada di luar layar.
- **Pemicunya container query `@container (max-width: 820px)`, bukan media
  query.** Di laptop 900–1100px sidebar terlihat dan kotak tabel lebih sempit
  dari layarnya; media query 760px (percobaan pertama) tidak menangkap itu.
  `container-type` hanya dipasang di `.table-wrap:has(> .table-stack)`:
  di semua `.table-wrap`, tabel yang ada di dalam flex bisa menyusut ke 0.
- **Tiga kartu statistik tetap satu baris di HP** (`repeat(3, minmax(0, 1fr))`).
  Aturan lama `repeat(2, 1fr)` membuat kartu ketiga sendirian di baris kedua.
  Ini juga memperbaiki kartu mini di Dashboard yang memakai `.grid-3`.
  Hanya di ≤340px kartu ditumpuk; 360px adalah lebar HP Android paling umum.
- **Tombol Buat Device selebar layar di HP**, dan `.content` diletakkan di
  tengah di monitor yang lebih lebar dari 1280px.

Sel bertingkat (nama + kode device) sempat tampil berdampingan di mode kartu;
sekarang tiap anak `td` ditaruh di `grid-column: 2`.

**Verifikasi visual:** dirender di Brave headless dalam iframe 320, 360, 390,
768, dan 1000px. Screenshot pertama dengan `--window-size=360` menyesatkan:
Chromium di Windows punya lebar jendela minimum sekitar 500px, jadi layout
dihitung lebih lebar lalu dipotong. Iframe memberi viewport yang benar.

**Mutation test:** `data-label` dihapus dari satu kolom, test
"setiap kolom device punya data-label" FAIL; dikembalikan, PASS.

## Halaman Devices: kartu Online / Offline / Total

Halaman Devices sekarang mengikuti pola tiap menu: tiga kartu di atas,
tombol **Buat Device** di bawahnya (dulu "Tambah Device" di header), lalu
kartu **Riwayat Device** berisi tabel yang sama seperti sebelumnya.

**Offline berarti "tidak bisa kirim pesan sekarang"**, yaitu semua status
selain `connected`: `offline`, `disconnected`, `failed`, menunggu QR. Kalau
hanya status `offline` yang dihitung, Online + Offline tidak sama dengan Total
dan device yang menunggu scan QR terlihat seperti hilang.

Kartu ikut digambar ulang oleh polling 8 detik, jadi angka berubah begitu
device tersambung tanpa perlu refresh.

Dihitung dari halaman pertama `GET /devices?limit=100`. Kalau device lebih
dari 100, angkanya perlu endpoint agregat.

**Mutation test:** `deviceCounts()` diubah agar Offline hanya menghitung
status `offline`; 2 dari 5 test di `deviceStats.test.js` FAIL. Fix
dikembalikan, 5/5 PASS.

## Devices pindah ke paling atas sidebar

Langkah pertama rombakan menu (Device, WA Sender, Blast & Schedule, Bot Auto
Reply, Contact Management). Devices sekarang item pertama di grup "Umum", di
atas Dashboard, karena alur pakai dimulai dari scan QR. Route `#/devices` dan
`deviceBadge` tidak berubah.

`sidebarNav.test.js` ditambah dua test: Devices item pertama, dan Devices
tidak lagi ada di Manajemen. Keduanya FAIL sebelum `app.html` diubah
("item pertama sekarang: Dashboard").

## Fix: tombol "Buka di jendela baru" Link QR membuka 404

Link QR (bisa dibuka di HP) menunjuk ke `/qr.html?...` di root Apache, bukan
`/wa-gateway/qr.html?...`, jadi browser mendapat 404 Apache.

Penyebabnya sama dengan bug cron dulu: handler `POST /devices/{id}/qr-link`
membaca `$CFG` dari scope `api.php`, padahal closure tidak bisa melihatnya.
`base_url` jadi string kosong, dan yang muncul di `error.log` hanya notice
`Undefined variable: CFG`, jadi gagalnya tidak kelihatan di dashboard.
Sekarang config dibaca di dalam handler, seperti `routes/cron.php`.

`test_http.php` sebelumnya hanya memeriksa bahwa token dikembalikan, bukan
URL-nya, jadi selama ini hijau walau link-nya rusak. Ditambah assertion
"link QR memakai base_url aplikasi".

**Mutation test:** sebelum fix assertion itu FAIL dengan
`url=/qr.html?code=...`; sesudah fix 42/42 PASS.

**Catatan test:** `test_unit.php` assertion `findByCode device nyata ketemu`
mengandalkan device `nabil` ada di database. Di database yang baru dikosongkan
assertion itu gagal; itu soal data, bukan regresi.

## WA BOT: balasan otomatis pakai AI Gemini

Halaman "Balas Otomatis" sekarang bernama **WA Bot** dan punya dua jalur
jawaban. AI Gemini menjawab lebih dulu; rule keyword lama jadi cadangan dan
tetap utuh.

Operator menulis satu **rule** — aturan persona dan gaya jawaban — lalu AI
menerjemahkannya jadi jawaban untuk pertanyaan siapa pun. Rule manual tidak
perlu ditulis ulang untuk setiap variasi kalimat, dan kalau AI dimatikan atau
gagal, rule manual langsung berlaku lagi tanpa perubahan apa pun.

**Yang perlu disiapkan operator sebelum AI mau jalan:**

1. API key Gemini dari Google AI Studio, diisi di **Pengaturan > Akun**.
2. Device harus punya **Pemilik** (Edit Device > Pemilik). AI memakai kunci
   pemilik device itu, jadi kuota dibayar oleh orang yang device-nya.

Database yang sudah jadi dari versi lama perlu dua ALTER: menambah
`ai_bots` dan kolom `users.gemini_api_key`, serta menambah nilai `ai` pada
`messages.source`. Perubahan `ENUM` itu membangun ulang tabel `messages`,
sehingga jalankan saat sepi. Lihat bagian "Satu file lagi" di bawah.

Kalau salah satu belum selesai, halaman WA Bot akan memberi tahu di mana
kekurangannya, dan bot tetap berjalan dengan rule manual.

### Keputusan yang mungkin tidak jelas kalau hanya dibaca

**AI hanya di chat pribadi.** Di grup AI dilewati seluruhnya, termasuk
panggilan ke endpoint konfigurasinya. Bot yang menembak balasan ke semua orang
di grup adalah cara tercepat untuk kena ban.

**API key per pengguna, bukan global.** Kunci disimpan di
`users.gemini_api_key` dan dibaca lewat `device.created_by`. Kalau kuncinya
global, operator yang memakai device milik orang lain diam-diam memakai kuota
orang itu dan tidak ada yang sadari. Nilai kuncinya tidak pernah masuk
respons mana pun ke browser — `/auth/me` hanya melaporkan `gemini_key_set`
sebagai boolean, dan endpoint `/users` untuk dropdown pemilik tidak menyentuhnya
sama sekali.

**Device tanpa pemilik berarti AI-nya mati**, dan itu disengaja. Meminjamkan
kunci admin ke device yang tidak bertuan akan memakai kuota orang yang tidak
tahu. Pemilik bisa ditetapkan kapan saja dari Edit Device.

**Empat pengaman, masing-masing karena kegagalan nyata:**

- Cooldown 10 detik per chat. Tanpa itu, orang yang spam "halo" memicu
  beberapa panggilan API sekaligus dan beberapa pesan keluar dalam hitungan
  detik: pemborosan kuota sekaligus pola paling mudah kena ban.
- Circuit breaker: 5 kegagalan berturut-turut membuat AI dilewati selama 10
  menit. Tanpa ini, API key yang salah membuat setiap pesan masuk menunggu
  timeout penuh. Karena breaker menyimpan waktu berakhir, memperbaiki key
  tidak butuh restart Node.
- Timeout 8 detik. Gemini biasanya menjawab 1–3 detik; 15 detik terasa
  seperti kegagalan dan membuat balasan cadangan datang terlambat.
- Balasan dipotong 4000 karakter. WhatsApp memotong sendiri di angka itu juga.

**AI tidak mengingat percakapan.** Menerima rule dan satu pesan saja. Ini juga
yang membuat tidak ada tabel riwayat AI sama sekali.

### Yang dijaga test

- Rule manual tetap jalan saat AI mati, dan tidak jalan dua kali saat AI
  menyala. Ini bug yang paling mahal: bukan "AI tidak menjawab", tapi "rule
  manual ikut hilang".
- Device milik satu pengguna memakai kunci yang milik pengguna itu, bukan
  kunci orang lain.
- Nilai kunci Gemini tidak muncul di respons apa pun: simpan, `/auth/me`,
  `/settings`, audit log, daftar device, dan daftar user.
- Grup, pesan tanpa teks, dan pesan dari akun sendiri tidak pernah menyentuh AI.

Node 274/274, PHP 13 suite / 906 assertion.

### Validasi dengan mutation test

Tiga fix di fitur ini dibuktikan dengan mematikan fix-nya dulu dan melihat test
gagal:

| Yang dimatikan | Test yang menangkap |
|---|---|
| `noteFailure()` di handler | `lima kegagalan AI membuka breaker` |
| Penulisan cooldown (digeser mundur) | dua test cooldown |
| `last_used_at` di `markUsed` | `markUsed mengisi last_used_at` |

Yang pertama awalnya **tidak** tertangkap, dan itu yang memunculkan testnya: circuit
breaker tidak punya test sama sekali di sisi handler. Test baru ditambahkan
setelah itu. Versi pertama test-nya sendiri juga hijau untuk alasan yang salah
- pesan pemeriksaan memakai nomor yang kebetulan sedang cooldown, bukan yang
terkena breaker - lalu diperbaiki ke nomor baru.

### Satu file lagi di folder install

Folder `php/install/` sekarang tinggal dua file: `schema.sql` dan
`migration-2026-10-device-id.sql`.

Tiga migration lain dihapus: `-schedule`, `-templates`, dan `-ai-bot`. Semuanya
isinya `CREATE TABLE` atau `ALTER TABLE ADD COLUMN` yang hasilnya **sudah ada
di `schema.sql`**. Yang tetap ada di sana berarti file itu tidak menambah
apa pun selain pekerjaan untuk dijaga.

Yang tersisa `migration-2026-10-device-id.sql` berbeda sifatnya. Isinya mengubah
foreign key jadi `ON UPDATE CASCADE` - dan mengubah definisi FK di `schema.sql`
tidak akan mengubah FK di database yang **sudah jadi**. Jadi migrasi itu bukan
duplikat, satu-satunya cara menaikkan versi instalasi lama.

### `ai_bots` sempat hilang dari `schema.sql`

Ini yang baru ketahuan waktu diminta menggabungkan file, dan cukup
serius: saat pertama kali menambah fitur WA BOT, `gemini_api_key` dan nilai enum
`ai` ikut masuk ke `schema.sql`, tapi tabel `ai_bots` **tidak**.

Test tetap hijau karena migrasi sudah dijalankan di database yang hidup. Test
tidak pernah membangun database dari nol, jadi tidak akan menangkap ini — dan
inilah yang akan terjadi pada setiap orang yang memasang WA-Gateway di server
baru: dashboard bisa dibuka, form AI bisa diisi, lalu `POST /ai-bot` gagal
dengan tabel tidak ditemukan.

Sekarang `schema.sql` sudah dibuktikan dengan cara menjalankan file itu di
database kosong (`wagw_fresh`) lalu memeriksa 13 tabel, kolom `gemini_api_key`,
nilai enum `ai`, dan `fk_ai_bots_device` dengan `UPDATE_RULE = CASCADE`.
Jalankan ulang di database yang sudah berisi data juga aman: `schema.sql`
tidak punya satu pun `DROP`, `TRUNCATE`, `DELETE`, `ALTER`, atau `INSERT` -
hanya 13 `CREATE TABLE IF NOT EXISTS`.

Test yang mengunci `ai_bots` di `schema.sql` sudah ditambahkan ke
`test_ai_bot.php` supaya tabel ini tidak bisa hilang diam-diam lagi. Yang
diperiksa bukan hanya tabelnya ada, tapi juga persis sama dengan yang dibuat
migrasi: kolom, kunci unik, dan aturan foreign key.

### User uji yang tertinggal di dropdown Pemilik

`uji_aibot_b_040bc8` ("User Uji AI B") bertahan di tabel `users` dari suite
yang berhenti di tengah pengembangan. Bahayanya lebih besar daripada device
uji yang tertinggal: dia muncul di **dropdown Pemilik Device**, dan kalau
operator tidak sengaja memilihnya, AI device itu tidak akan pernah menjawab —
karena user itu tidak punya kunci Gemini. Yang lebih buruk, tidak ada apa pun
di layar yang mengatakannya.

Penyebabnya adalah jebakan logika: penghapusan user uji dijaga variabel
`$tempUserB`, dan variabel itu hanya `true` kalau **tidak ada** user aktif lain.
Begitu sisa dari run sebelumnya ada, variabelnya `false` — jadi sisa itu dipakai
sebagai user kedua pada run berikutnya, dan penghapusannya dilewati. Sekali
tertinggal, selalu terbawa.

Perbaikannya tiga lapis:

- Sisa user uji **disapu di awal**, sebelum user kedua dipilih. Ini bagian yang
  sebenarnya menutup lubangnya: user dari run sebelumnya tidak pernah dipakai.
- `register_shutdown_function` membersihkan user uji miliknya sendiri kalau
  suite berhenti di tengah jalan. `exit()` maupun fatal error sama-sama
  memicu shutdown function, jadi tidak ada jalur keluar yang meninggalkan user.
- Assertion di bagian akhir suite memeriksa tidak ada `User Uji AI B` yang
  tertinggal, supaya kebocoran berikutnya ketahuan di run yang sama.

Validasi: user uji `uji_aibot_b_sisip` sengaja disisipkan sebelum menjalankan
suite, dan suite tetap hijau sementara user itu terhapus. Nilai assertion
sudah nol **sebelum** shutdown function berjalan, jadi yang diuji memang
sapuan di awal, bukan pembersihan di akhir.

### Device uji yang tertinggal di dashboard

Suite WA BOT sempat meninggalkan `test_aibot_6f04413a` sebagai device yang
**masih terlihat** di dashboard: status `waiting_scan`, tanpa nomor HP, tidak
bertuan. Jadi operator melihat dua session padahal hanya satu yang nyata, dan
device asing itu tidak bisa dibedakannya dari device asli.

Penyebabnya suite yang berhenti di tengah jalan sebelum baris pembersihannya
dieksekusi — `Repo::devices()->delete()` ada di akhir tiap bagian, jadi begitu
satu assertion gagal sebelum titik itu, device-nya tertinggal. Efek sampingnya
setiap device uji membakar satu nomor `AUTO_INCREMENT`, dan sekarang ID yang
terpakai meloncat ke jutaan.

Dihapus lewat `Repo::devices()->delete()` supaya jalur resmi ikut jalan: antrean
dibatalkan, `deleted_at` diisi, dan `delete_session` masuk antrean untuk Node -
folder `sessions/test_aibot_6f04413a` pun hilang sendiri tanpa perlu dihapus
manual.

Tiga folder `sessions/zz_http_*` juga dibersihkan. Semuanya kosong dan sudah
tidak punya baris di database; tidak ada kode di repo yang lagi menghasilkan
nama itu, jadi itu sisa versi test yang lama.

Assertion baru di `test_ai_bot.php` memeriksa tidak ada `test_aibot_%` yang
masih `deleted_at IS NULL`. Diletakkan di bagian paling akhir dengan sengaja:
kalau suite berhenti sebelum sections sebelumnya, device tertinggal akan
ternyata sendiri pada suite berikutnya — jadi tidak bisa diam-diam lagi.

### API Key Gemini dihapus oleh test suite

**`php tests\run.php` menghapus API key Gemini asli operator.** Setiap kali
suite dijalankan, `test_ai_bot.php` menulis dan meng-`NULL`-kan
`gemini_api_key` milik user yang sedang login — yaitu akun admin asli,
karena endpoint kunci Gemini diuji lewat HTTP dan ikut session.

Gejalanya persis seperti yang dilaporkan: key "selalu ter-reset sendiri"
tepat setelah test dijalankan, padahal tidak ada yang menyentuh
dashboard.

Penyebabnya tidak bisa dihindari dengan memakai user khusus uji: endpoint
itu membaca kunci dari session, jadi mengujinya berarti memakai akun
sungguhan. Yang bisa dilakukan adalah **menyimpan nilai asli sebelum
suite berjalan dan memulihkannya selalu** — lewat
`register_shutdown_function`, yang jalan baik untuk `exit()` maupun fatal
error. Suite yang berhenti di tengah jalan tidak lagi meninggalkan kunci
owner dalam keadaan kosong.

Validasi: kunci palsu dipasang di user id 3, lalu seluruh 13 suite
dijalankan. Kunci tetap utuh setelah selesai, dan nilai simulasi itu
selesai dikosongkan supaya tidak ada data palsu tertinggal.

### Placeholder kunci masih menyebut format lama

Placeholder di Pengaturan > Akun menulis `'AIza...'`. Itu format key
lama: Google sudah pindah ke Auth key berawalan `AQ.` pada 2026, dan key
baru dari AI Studio keluar seperti itu. Placeholder yang menyebut format
lama membuat operator mengira kuncinya salah padahal kuncinya benar
saja, cuma berbeda awalan.

Placeholder sekarang tidak menyebut format apa pun — hanya "Tempel dari
Google AI Studio". Format kunci akan berubah lagi; asal kuncinya tidak.

Test memeriksa **nilai placeholder**, bukan seluruh isi file. Kalau yang
dicari string `AIza` di seluruh file, komentar penjelas pun ikut membuat
test gagal — dan itu mendorong orang commenting format basi supaya tidak
dibersihkan.

### Model AI diganti ke `gemini-3.5-flash-lite`

Model default diubah dari `gemini-2.5-flash` ke `gemini-3.5-flash-lite`
(GA sejak Juli 2026). Model ini memang lebih murah — sekitar $0,30 per 1M
token input dibanding 2.5 Flash — dan merupakan pengganti resmi untuk
2.5 Flash, jadi tidak ada alasan menahannya.

Model ada di **tiga** tempat: konstanta `AiBotRepo::DEFAULT_MODEL`, DEFAULT
kolom di `schema.sql`, dan fallback di `aiBot.js`. `schema.sql` **tertinggal**
di 2.5 Flash, jadi instalasi baru diam-diam akan memakai model yang berbeda
dari development. Ketiganya sekarang disatukan dan ada test yang menjaga
ketiganya sama — termasuk assertion lama yang tadinya menulis nama model
secara manual, sekarang semuanya memakai konstanta.

Timeout panggilan Gemini dinaikkan dari 8 ke 12 detik, karena model baru
tidak selalu secepat 2.5 Flash. Konsekuensinya: kalau AI sedang lambat,
rule manual baru menjawab setelah 12 detik, bukan 8.

### Menu flow WA Bot untuk IoT dan website

Menu bertingkat di WhatsApp: pelanggan mengetik `menu`, lalu memilih dengan
mengetik nomor. Urutan di `handler.js` sekarang **menu flow → AI → rule
manual**, jadi menu menang dulu.

Isi menu ditulis untuk **IoT dan pembuatan website** sesuai bidang usaha
owner. Dua submenu: **IoT** (Smart Home, Sensor & Monitoring, Otomasi &
Integrasi) dan **Website** (Website & Landing Page, Toko Online, Perbaikan
& Perawatan), plus Cara Pesan dan Tanya Harga.

Sesi percakapan disimpan per nomor dengan TTL 15 menit. Kalau pelanggan
diam lebih dari itu, state direset dan `1`/`2`/`3` lagi tidak akan terbaca
sebagai pilihan menu — dia akan jatuh ke AI atau rule manual, sesuai
urutan di atas.

**Tidak ada angka harga di menu.** Owner belum menetapkan harga, dan angka
yang dikarang akan jadi janji yang salah ke pelanggan. Menu Tanya Harga
mengarahkan ke konsultasi admin, dan `tests/unit/menuFlow.test.js` menjaga
supaya tidak ada `Rp`/`rb`/`juta` yang masuk diam-diam lagi. Test itu
sudah dibuktikan: menyisipkan `Rp 50.000` membuatnya gagal.

### Dua hal yang perlu diketahui sebelum dipakai

**`halo` tidak pernah sampai ke AI.** Di `menuFlow.js`, teks `halo` (dan
`menu`, `0`, `kembali`) langsung memicu menu. Pelanggan yang menyapa akan
selalu mendapat menu, bukan jawaban AI. Kalau ini bukan yang diinginkan,
hapus `halo` dari daftar pemicu - tapiIngat ini jugaRemove membuat sapaan
pembeli tidak mendapat jawaban sama sekali.

**Menunya tidak ada sakelarnya.** Aktif selama Node berjalan, tanpa toggle
di dashboard. Menonaktifkannya berarti mengubah kode.

### Tombol menu salah di desktop: layar jadi hitam

Tombol hamburger **muncul di desktop**, dan diklik hasilnya bukan sidebar
terbuka tapi **seluruh layar jadi hitam**. Di HP semuanya normal, jadi tidak
ketahuan kalau hanya diuji di layar kecil.

Penyebabnya urutan cascade, bukan salah ketik. Di `app.css`:

```
baris 436   .menu-toggle { display: none; }
baris 527   .btn        { display: inline-flex; }
```

Kedua selector punya specificity sama-sama **0,1,0** — satu kelas. Specificity
sama berarti yang menang adalah yang ditulis **terakhir**, dan `.btn` ditulis
90 baris kemudian. Jadi tombolnya selalu tampil di desktop.

Setelah itu, klik-nya berefek di tempat yang salah:

| Yang di-toggle | Kenapa kelihatan |
|---|---|
| `sidebar.classList.toggle('open')` | Rules `.sidebar.open` **hanya ada di dalam** `@media (max-width: 900px)` → di desktop tidak ada efek sama sekali |
| `backdrop.classList.toggle('open')` | `.overlay-backdrop.open` **tidak** dibatasi media query → overlay gelap menutup layar |

Jadi yang tampil cuma bagian yang tidak berguna: sidebar tidak bergerak, layar
jadi hitam.

**Perbaikan CSS.** Selector hide jadi `.main-head .menu-toggle` —
specificity 0,2,0, menang dari `.btn` tanpa bergantung pada urutan file.
Media query memakai selector yang **sama persis**, jadi yang menentukan hanya
urutan cascade, bukan tebak-tebakan specificity.

**Perbaikan kedua, di JS.** Tombol sekarang menolak bekerja di lebar > 900px,
dan `resize` menutup sidebar saat jendela melewati batas dari HP ke desktop.
Tanpa itu, sidebar yang dibuka di HP lalu jendela diperlebar akan meninggalkan
`.overlay-backdrop.open`: `.sidebar.open` memang tidak berlaku lagi, tapi
overlay gelap tetap menutup layar — dan satu-satunya jalan keluar adalah
resize sekali lagi.

**Test.** `tests/unit/sidebarDesktop.test.js`, sembilan test. Empat memeriksa
CSS (specificity rule hide harus lebih tinggi dari `.btn`, selector hide dan
show harus sama, `.sidebar.open` harus di dalam media query, overlay hidden
secara default), lima menjalankan `initSidebar()` sungguhan di `new Function`
dengan DOM dan window palsu: klik di desktop tidak memunculkan overlay, klik di
HP tetap membuka, resize menutup overlay, resize biasa tidak berpengaruh,
`hashchange` di desktop tidak menyentuh apa pun.

Validasi dengan mutation test: selector dikembalikan ke `.menu-toggle` yang
satu kelas, dan test specificity gagal dengan pesan yang menyebut kedua nilai
specificity-nya.

### Tombol Edit Device mati total

`fillOwnerSelect()` meng-iterate `activeUsers()` dengan `for...of`, dan
`activeUsers()` mengembalikan **Promise**. Promise tidak iterable, jadi browser
melempar:

```
TypeError: activeUsers is not a function or its return value is not iterable
```

Pelemparannya terjadi di `openEditDevice()` **sebelum** baris `Modal.open()`,
jadi baris itu tidak pernah dieksekusi. Akibatnya tombol Edit tidak membuka
modal sama sekali: tidak ada error di layar, tidak ada toast, tidak ada apa
pun. Tombolnya kelihatan biasa saja.

Yang diperbaiki: `fillOwnerSelect()` jadi sinkron dan hanya memasang versi
minimal dropdown, lalu perakitannya dipindah ke `.then()`. Modal terbuka
segera tanpa menunggu daftar user.

**Kenapa test yang ada tidak menangkapnya.** Semua test `devices.js` yang
terdiri hanya membaca teks file. Grep sumber tidak bisa membedakan "memanggil
fungsi yang synchronous" dari "memanggil fungsi yang mengembalikan Promise" -
keduanya terlihat sama di diff. Bug ini lolos bukan karena sulit dilihat,
tapi karena tidak ada test yang menjalankan kodenya sama sekali.

Sekarang ada `tests/unit/deviceEditModal.test.js` yang memuat `devices.js`
sungguhan ke `new Function` dengan `document`/`Api`/`Modal` palsu, lalu
memanggil `openEditDevice()` sungguhan. Enam test: modal harus terbuka,
dropdown terisi setelah data datang, modal tetap terbuka saat `/users` gagal,
pemilik lama tidak hilang, dan dua guard statis untuk pola yang salah.

**Dua masalah lain yang ikut tertangkap saat memperbaiki ini:**

**Pemilik bisa terlepas diam-diam.** Kalau dropdown hanya berisi "Tanpa
pemilik" selama daftar user gagal dimuat, operator yang menekan Simpan akan
melepas pemilik device itu — dan AI device tersebut langsung mati tanpa ada
yang berubah. Sekarang pemilik yang sedang dipakai selalu mendapat opsi,
walufilist belum datang.

**Cache users yang gagal tidak pernah expired.** `Api.users()` yang menolak
daftar kosong ke cache, jadi dropdown tetap kosong sampai
halaman di-reload. Sekarang cache dibuang saat gagal supaya percobaan
berikutnya mengulang.

Node 281/281, PHP 13 suite.

### Jebakan yang ditemukan di luar fitur ini

- **Guard `ENUM` di migrasi Device ID pola `IF(COUNT(*)=0,1,0)` benar,
  tapi disalin terbalik ke migrasi AI.** Yang dihitung adalah baris yang
  perlu diubah, jadi rumusnya harus `> 0`. Akibatnya migrasi berjalan tanpa
  error dan tanpa efek: jenis kegagalan yang paling mahal karena terlihat
  berhasil.
- **`isEligible` mengembalikan objek, bukan boolean.** `if
  (!aiBot.isEligible(...))` selalu salah karena objeknya selalu truthy.
  Guard tidak pernah bekerja, dan AI tetap dipanggil untuk device yang
  AI-nya mati — lengkap dengan request ke Gemini memakai kunci yang memang
  tidak boleh dipakai.
- **`WA_TEST_DB_NAME` tidak mengarahkan koneksi.** Env var itu hanya dipakai
  sebagai penjaga di `test_register.php`. Koneksi test tetap ke database yang
  disebut `config.php`. Migrasi yang diterapkan ke `wa_gateway_test` tidak
  akan terlihat oleh test.
- **Menjalankan suite yang butuh login berulang kali menyisakan bucket rate
  limit**, dan suite berikutnya di `run.php` ikut gagal karena itu. Kalau
  lihat kegagalan misterius di `test_http`, jalankan suite itu sendiri dulu
  sebelum mencari bug di produk.

Dua bagian berbeda ada di project ini, dan keduanya sekarang sudah satu repo:

- **Node.js / Baileys** (root repo) — bridge WhatsApp, berjalan di VPS.
- **PHP / MySQL** (`php/`) — dashboard + API, berjalan di hosting cPanel.

Keduanya dulu terpisah: PHP ada di `C:\xampp\htdocs\wa-gateway\` di luar
version control sama sekali, sementara repo Node belum punya commit. Sekarang
digabung supaya fix di satu sisi tidak lepas dari sisi lain.

## Arsitektur

```
WhatsApp  <-->  Node.js + Baileys (VPS)  -->  HTTPS + Bearer token
                                                     |
                                                     v
                                        api.php + MySQL (hosting)
                                                     |
                                                     v
                                              dashboard (browser)
```

Arahnya satu jalan dan sengaja begitu: shared hosting biasanya memblokir
outbound ke IP/port non-standar. Kalau PHP yang memulai request ke VPS,
koneksinya timeout. Jadi Node selalu yang menghubungi hosting.

Semua request dari Node memakai header `Authorization: Bearer <GATEWAY_TOKEN>`.

Repo ini monorepo. `php/` berisi control plane yang jalan di hosting; sisanya
bridge Node.js yang jalan di VPS. Cara deploy ada di [README.md](README.md).

---

## Fase 1 — Backend PHP

Dibangun dari nol. 10 tabel MySQL, tanpa Composer, PHP 7.4 compatible.
Berada di `php/`.

**Library** (`lib/`): `db`, `response`, `settings`, `ratelimit`, `validate`,
`auth`, `apitoken`, `audit`, `router`, `repository`. Semua tanpa dependency
eksternal.

**Tabel**: `users`, `devices`, `auto_replies`, `messages`, `contacts`,
`command_queue`, `message_queue`, `api_rate_limit`, `settings`, `audit_logs`.

`install/schema.sql` aman dijalankan berulang (`CREATE TABLE IF NOT EXISTS` +
`INSERT IGNORE`).

## Fase 2 — Dashboard

Delapan halaman: Login, Dashboard, Devices, Riwayat, WA Sender, Contact Saver,
Antrean, Pengaturan. Sidebar kiri.

## Fase 3 — Perbaikan awal

**Bug router.** `page.mount()` dipanggil sebelum node masuk DOM, jadi tidak
semuanya ter-render. Diganti `result.mount()` setelah node masuk DOM.

**Cache `.htaccess`** serving versi JS lama. Header cache diperbaiki.

## Fase 4 — Node.js bridge

File: `src/config.js`, `src/gateway/{client,poller,worker}.js`,
`src/whatsapp/{sessionManager,handler}.js`, rewrite `index.js`.

Berhasil: bootstrap, health endpoint, pull `command_queue`, push status,
push QR, push message, atomic message queue claim.

**`syncFullHistory: false` wajib** di `makeWASocket`. Default Baileys adalah
`true`, yang membuat Baileys meminta full history sync. Untuk koneksi yang belum
terdaftar (belum scan QR) WhatsApp menolak dan menutup socket dengan
`428 Connection Terminated` — gejalanya QR tidak pernah muncul sama sekali.
Jangan hapus baris ini.

## Fase 5 — Pairing QR

**Bug "Memuat..." di `qr.html`.** Route `/api/v1/qr/{code}/{token}` ada di
router tapi tidak masuk daftar zona publik, jadi ikut kena `Auth::require()`
dan selalu balas `401`. Diperbaiki dengan mengecualikan pola QR sebelum guard
session; token tetap dicek di dalam handler dengan `hash_equals`.

**`install.php` dihapus** setelah instalasi. Sempat masih HTTP 200, padahal
file itu bisa membuat ulang database.

**`QR_SHARE_TOKEN` dirotasi** karena sempat tercetak di terminal.

Hasil akhir: device terhubung dan pesan masuk real-time. Nomor HP
disensor di changelog ini karena repo bisa jadi publik - nomor aslinya
ada di `.env` lokal dan tidak boleh ikut tersalin ke riwayat git.

---

# Perubahan setelah versi pertama bekerja

## Loop resurrect `/gateway/events/status`

Handler status memanggil `Repo::devices()->create()` kalau `findByCode()`
tidak menemukan device. Tapi `findByCode()` menyaring `deleted_at IS NULL`,
sehingga device yang sudah di-soft-delete **selalu** "tidak ditemukan".

Akibatnya: `create()` → `deleted_at = NULL` lagi **dan** enqueue
`create_session` → Node bikin QR → status report → loop. Device yang sudah
dihapus dari dashboard membuat QR tanpa henti.

Perbaikan: laporan status diabaikan untuk device yang tidak terdaftar.
Laporan status tidak boleh mengubah daftar device.

## `unhandledRejection` yang bisa menjatuhkan seluruh Node

`Gateway.reportQr()` dipanggil tanpa try/catch di dalam handler
`connection.update` — yang merupakan async listener di EventEmitter biasa,
jadi tidak ada yang await. Error jadi `unhandledRejection` → Node keluar →
**semua device mati**, bukan cuma device yang bermasalah.

Perbaikan:(reportQrSafe()` dan `reportStatusSafe()`, dipakai di semua jalur
pelaporan.

## Zombie device setelah Node mati

Kalau proses Node mati, tidak ada yang mengubah status di database. Dashboard
tetap menampilkan `connected` padahal tidak ada yang benar-benar terhubung.

Perbaikan dua sisi:
- **Node**: heartbeat melapor **semua** sesi yang hidup dengan status
  sebenarnya, bukan cuma yang `connected`. Sebelumnya device yang menunggu
  scan QR tidak pernah heartbeat, sehingga `last_seen_at` selalu basi.
- **PHP**: `DeviceRepo::markStaleOffline()` menandai device jadi `offline`
  kalau heartbeat-nya basi >2 menit. Dipanggil dari `list()`, jadi dashboard
  selalu menampilkan kenyataan.

## Antrean pesan tertahan selamanya

`attempts` sengaja tidak naik saat pesan ditunda, supaya device yang belum
connect tidak menghabiskan budget retry. Tapi tanpa batas waktu, satu pesan
yang device-nya tidak pernah kembali akan ditunda tanpa henti: status tetap
`pending`, tidak pernah `failed`, dan tidak pernah muncul sebagai masalah di
halaman Antrean.

Perbaikan: `QUEUE_MAX_WAIT_OFFLINE_SEC` (default 6 jam). Setelah itu pesan
di-fail dengan alasan yang jelas.

## `DeviceRepo::delete()` tidak membatalkan antrean

Perbaikan: soft delete sekarang membatalkan `command_queue` dan
`message_queue` yang masih pending/processing untuk device tersebut, dan
enqueue `delete_session` supaya Node menutup socket-nya.

## Bug zona waktu — 5 jam

Aplikasi **tidak pernah** memanggil `date_default_timezone_set()`. PHP jatuh
ke `date.timezone` dari php.ini (Europe/Berlin), sementara MySQL memakai zona
sistem (Asia/Jakarta).

Akibatnya di tabel yang sama: `created_at` (default MySQL) dan `last_seen_at`
(tulis PHP) berbeda beberapa jam. `UNIX_TIMESTAMP()` cocok, jadi bugnya
tersembunyi. Angka "hari ini" dan agregasi dashboard tidak bisa dipercaya.

Perbaikan: zona diset di `config.php` (bukan di `api.php`, supaya cron dan
test ikut benar), dan `Db::connect()` menjalankan `SET time_zone` dengan
offset numerik agar sama dijamin.

## Endpoint cron tidak bisa dipakai sama sekali

`/cron/retention` punya validasi `X-Cron-Token` sendiri, tapi route-nya tetap
kena `Auth::require()`. Job cron tidak punya session → selalu dapat 401.
Komentar di kode mengklaim dipanggil dari cPanel cron, padahal mustahil.

Perbaikan: route cron dikecualikan dari session guard (validasi token tetap di
handler via `hash_equals`).

`cron_token` juga masih bernilai contoh `GANTI-DENGAN-TOKEN-RANDOM-SOBEL`.
Sekarang di-generate secara acak, dan handler secara eksplisit **menolak** nilai
contoh itu — jadi kalau lupa diganti, endpoint mati, bukan terbuka ke siapa
pun yang bisa baca source.

`command_queue` ikut dipurge (tumbuh tanpa batas sebelumnya).

## Closure handler tidak bisa melihat variabel top-level

`$CFG` dan `$BASE` ada di global scope, tapi closure handler tidak
tidak melihat keduanya. `$CFG['cron_token']` terbaca `''`, jadi cron
menolak semua token tanpa error yang mencurigakan. Terverifikasi lewat log:
`GLOBALS_CFG=set / local_CFG=UNSET`.

Perbaikan: cron membaca config di dalam handler. Pola "bergantung pada variabel
scope luar di dalam closure" rapuh dan sebaiknya tidak diulang.

## `markStaleOffline()` casting salah

`(int) Db::query(...)` — `Db::query()` mengembalikan `PDOStatement`, bukan
jumlah baris. Hasilnya `1`/`0` yang tidak berguna plus PHP notice
`Object of class PDOStatement could not be converted to int` setiap dashboard
dimuat. Diperbaiki ke `->rowCount()`.

## `OFFLINE_AFTER_SEC` diabaikan

Ada di whitelist `Settings::writableKeys()`, tampil di halaman Pengaturan,
diedit user — tapi `markStaleOffline()` hardcode 120 detik. Setting jadi
hiasan. Sekarang dibaca dari settings.

## Pesan `failed` di Riwayat tidak pernah menampilkan alasannya

`js/pages/riwayat.js` menampilkan `m.error` saat status `failed`, tapi kolom
`error` tidak pernah ditulis ke tabel `messages`. `worker.js` sudah mengirim
`error`, PHP tidak meneruskannya.

**Status: belum diperbaiki.**

## Delivery / read receipt belum pernah ditulis

Schema sudah punya enum `delivered` dan `read`, label badge di UI sudah ada,
`wa_message_id` sudah ada. Yang belum ada: listener `messages.update` di
Node, endpoint receipt, dan `UPDATE messages SET status`. Badge-nya akan
tampil tapi tidak akan pernah terisi.

**Status: belum diperbaiki.**

---

# Keamanan

## `bulkDelete()` bisa menghapus SELURUH riwayat

Bug yang paling berbahaya di daftar ini.

```php
$where = ['1=1'];
// filter kosong -> tidak ada yang masuk $where
return Db::query('DELETE FROM messages WHERE ' . implode(' AND ', $where));
// -> DELETE FROM messages WHERE 1=1
```

Filter kosong bukan berarti "hapus semua" — itu berarti request-nya tidak
lengkap. Tidak ada guard.

Perbaikan: request tanpa filter yang bermakna ditolak dengan pesan jelas,
`device_id <= 0` ditolak, tanggal divalidasi dengan `checkdate()`.

## Mismatch method `messages/bulk`

`api.php` mendaftarkan `DELETE`, tapi `js/core/api.js` memanggil `Api.post()`.
Tombol "Hapus" di halaman Riwayat selalu gagal dengan 405. Diperbaiki ke
`POST`, dan `DELETE` sekarang ditolak 405 supaya hanya ada satu method yang
benar.

## `index.js.bak` berisi kredensial plaintext

Login admin di-hardcode langsung di kode lama (`if (username === ... && password === ...)`)
dan file `.bak`-nya tidak ter-ignore git, jadi passwordnya bisa ikut
ter-commit. Sekarang `*.bak` di-ignore, dan password admin untuk test
dipindah ke `tests/credentials.php` yang juga gitignored — bukan
ditulis di file test, karena file test selalu ikut ter-commit.

**Status: file masih ada di disk, belum dihapus.**

## `randomDelayMs()` tidak pernah dipanggil — anti-ban tidak berfungsi

`MESSAGE_DELAY_MIN` / `MESSAGE_DELAY_MAX` tampil di halaman Pengaturan
("Delay antar pesan 3-7 detik") dan seeded di schema, tapi tidak ada satu pun
pemanggil. Worker mengirim pesan dalam loop rapat tanpa jeda, lalu poll lagi
700ms kemudian.

Perbaikan: `src/gateway/antiBan.js` (fungsi murni + sanitasi setting) dan jeda
di worker — hanya di antara pesan, tidak setelah yang terakhir, dan tetap
jalan meski pengiriman gagal (skip-after-failure justru memicu throttle).

> **Catatan koreksi (lihat bagian "Anti-ban tidak jalan di produksi" di bawah).**
> Perbaikan di atas dipasang ke `runBatch()`, yang saat itu **hanya dipanggil
> test**. Produksi menjalankan `tick()` yang punya loop sendiri tanpa jeda.
> jadi bug-nya belum benar-benar hilang saat entri ini ditulis.

## `cron_token` masih nilai contoh

Diganti acak. Lihat bagian cron di atas.

---

## Registrasi user normal (tanpa sakelar)

Dulu ada `ALLOW_REGISTER` di `settings`, dan registrasi ditolak kalau flag itu
false. Jadi tidak ada yang bisa mendaftar tanpa menyalakan sakelar dulu lewat
database.

Sekarang flag itu dihapus seluruhnya: dari kode, dari
`Settings::writableKeys()`, dan dari database. `POST /api/v1/auth/register`
selalu terbuka, dan form Daftar selalu tampil di halaman login.
`GET /auth/register-status` masih ada — sekarang hanya melaporkan
`first_user`, bukan membuka/menutup akses.

Yang tetap membatasi, karena pendaftaran terbuka tidak berarti tanpa kontrol:

| Yang dijaga | Nilai |
|---|---|
| Rate limit | 3 permintaan/menit **per IP** |
| Role | Tidak boleh dikirim dari request (422). User pertama `admin`, sisanya `operator` |
| Password | bcrypt, minimal 8 karakter, tidak boleh sama dengan username |
| Username | 3-64 karakter, huruf/angka/titik/underscore/strip |

Rate limit sengaja **per IP**, bukan per username. Kalau per username,
penyerang cukup ganti username tiap request untuk mendapat bucket baru dan
batasnya jadi tidak berguna. Ini bug yang ketemu dan diperbaiki saat mengerjakan
fitur ini.

Konsekuensi yang harus disadari: kalau dashboard dipublikasikan, siapa pun
bisa membuat akun operator. Rate limit menahan volume, bukan niat.

## Rate limit registrasi per IP, bukan per username

Lihat di atas. Ini terverifikasi: 3 request pertama `201`, sisanya `429`.

## Test registrasi

`php/tests/test_register.php`, 57 assertion, database uji terpisah
(`WA_TEST_DB_NAME`). Skenario tabel kosong hanya boleh jalan di DB uji —
versi sebelumnya `TRUNCATE users` pada database sungguhan dan sempat
menghapus akun admin.

## `tick()` mengirim tanpa jeda — anti-ban tidak jalan di produksi

Ini bug paling serius yang ditemukan, dan masuk kategori bug yang sama seperti
`randomDelayMs()`: **angka tampil di UI, tidak ada yang memakainya.**

`worker.js` punya dua jalur kirim:

| Fungsi | Dipanggil oleh | Ada jeda? |
|---|---|---|
| `runBatch()` | test saja | Ya |
| `tick()` | `index.js` → `Worker.start()` — **produksi** | Tidak sama sekali |

`tick()` punya loop sendiri:

```js
for (const q of items) { await sendOne(q, {}); }
```

Seluruh batch dikirim rapat-rapat, lalu poll lagi 700ms kemudian. Persis pola
yang paling cepat membuat nomor kena ban.

Yang membuatnya menyesatkan: **34/34 test tetap hijau.** Semua test memanggil
`runBatch()`, sedangkan produksi menjalankan loop yang lain. Test mengukur kode
yang tidak pernah dieksekusi.

Perbaikan: `tick()` sekarang memanggil `runBatch()`, jadi tidak ada jalur kirim
kedua yang bisa melewatkan jeda.

Regresi ditambahkan: `tests/unit/worker.test.js` memanggil `tick()` — jalur
yang dipakai produksi — lalu memastikan jeda benar-benar dipanggil. Dibuktikan
dengan **mutation test**: loop lama dipasang kembali → test gagal
(`delays.length` 0). Dipasang lagi → lolos.

Yang sudah bekerja sejak awal dan tidak berubah: kuota 20/menit, 500/jam,
10/nomor/jam ditegakkan di `php/api.php` (`checkSendQuota`,
`checkRecipientQuota`), dan retry 3x di `repository.php::markResult()`.
Kalau ada yang perlu diperiksa, kuota yang menahan — bukan delay.

Belum terukur: jeda 3-7 detik asli belum diuji lewat pengiriman Baileys
sungguhan. Yang diuji adalah keputusan menundanya, bukan durasi wall-clock.

## "Delay antar pesan" tampil NaN

Bukan data rusak — `MESSAGE_DELAY_MIN`/`MAX` di database benar (`3000`/`7000`).
Yang salah format tampilnya.

`miniStat()` memaksa semua nilai lewat `fmtNum()`, dan `fmtNum()` memanggil
`Number()`. Nilai yang masuk ke sana adalah string rentang dari `fmtTime()`:

```
fmtTime('3000') + ' - ' + fmtTime('7000')  ->  "3 - 7"
fmtNum("3 - 7")                             ->  Number("3 - 7")  ->  NaN
```

Jadi tampilannya `NaN`, sementara angka mentah tidak pernah sampai ke user.

Perbaikan dua bagian:

- `fmtSec()` baru di `helpers.js` — ubah ms ke detik dengan satuan
  (`3000` → `"3 detik"`), dan tidak menghasilkan `NaN` untuk input buruk.
- `miniStat()` tidak lagi memaksa `fmtNum()` pada string non-numerik, tapi
  nilai kosong (`undefined`/`null`/`""`) tetap jadi `"0"` seperti perilaku lama.

Regresi dari perbaikan pertama: `undefined` sempat tampil sebagai teks
`"undefined"` di kartu dashboard (sebelumnya `0`). Test frontend
menangkapnya sebelum commit.

## Test frontend baru

`tests/unit/frontend.test.js`, 7 test. File frontend bukan modul (script
browser dengan global function), jadi dimuat lewat `new Function()` dengan
stub `el()`/`document` supaya bisa diuji di Node tanpa browser.

Menutup: `fmtSec()` untuk input buruk, `miniStat()` tidak pernah menghasilkan
`NaN`/`undefined`, nilai kosong tetap `"0"`, dan guard statis bahwa `kirim.js`
tidak memakai `fmtTime()` untuk nilai numerik.

## WA SCHEDULE — import daftar lalu kirim terjadwal

Kotak **WA Schedule** (import XLS → jadwalkan pesan), bukan contact saver.

Alur data mengikuti arsitektur satu arah repo:

```
Dashboard (hosting)                    VPS (Node.js)
api.php  <- scheduled_messages        scheduleDispatcher.js  (loop 15s)
  POST /gateway/schedules/dispatch <-'
  '+ SATU TRANSAKSI: claimDue() atomik -> message_queue + next_attempt_at berjarak
                                        |
                                        v
                                  worker.js -> WhatsApp
```

Pemindahan jadwal → antrean sengaja di `api.php` **dalam satu transaksi**,
bukan dipecah di Node. Kalau Node yang memutuskan "due" lalu melapor, ada jeda
di mana dua proses bisa mengambil jadwal yang sama → **pesan terkirim dua kali**.

### Bagian baru

| File | Isi |
|---|---|
| `php/lib/schedule.php` | Parse header/CSV/TSV, normalisasi nomor, hitung jadwal berjarak |
| `php/js/core/sheet.js` | Parser CSV/TSV di browser + template unduh |
| `php/js/pages/jadwal.js` | Halaman Jadwal |
| `src/gateway/scheduleDispatcher.js` | Loop 15 detik di Node |
| `php/install/migration-2026-10-schedule.sql` | Tabel `scheduled_messages` |

### Bug yang ditemukan test, bukan dari review manual

1. **Baris import yang ditolak hilang dari respons** — user tidak pernah tahu
   baris mana di Excel yang salah.
2. **`ScheduleRepo::updatePending()`** — urutan nama kolom dan nilai bergeser,
   `PUT` balas **500**, jadi jadwal sama sekali tidak bisa diedit.
3. **`Sheet.normalizePhoneCell()`** menambah prefiks `62` dua kali:
   `081234567890` → `626281234567890`. Nomor yang tidak bisa dikirim ke siapa pun.
4. **Test suite saling sabot** — suite baru memakai rate-limit window yang sama,
   membuat 3 suite lain **hijau** dilaporkan `FAIL` (`429`). Diperbaiki dengan
   `reset_rate_limit()`.

### Yang dijaga test

- Jarak antar pesan **benar-benar dihitung**: dua pesan due bersamaan →
  `next_attempt_at` berbeda **tepat 60 detik**, pesan pertama langsung, bukan
  semua menumpuk.
- Dispatch **idempoten** — panggilan kedua menambah 0 baris antrean.
- Device terhapus → jadwal jadi `failed` **dengan alasan**, bukan menggantung.
- Nomor di **blacklist** ditolak di server saat import, bukan hanya di preview.
- `HEADER_ALIASES` PHP vs JS dibandingkan **otomatis** tiap test, jadi keduanya
  tidak bisa berbeda diam-diam.

### Verifikasi manual di server Apache lokal

Dijalankan langsung ke `http://localhost/wa-gateway/`, bukan ke test harness:

| Yang diuji | Hasil |
|---|---|
| Import CSV 3 baris | HTTP 201, 3 pesan |
| Nomor `0812…` | jadi `6281234567890`, bukan `6262…` |
| Jarak antar pesan | 14:20:42 → 14:21:42 → 14:22:42 (tepat 60 detik) |
| Dispatch | hanya **1** pesan due yang masuk antrean, 2 sisanya masih menunggu |
| Dispatch kedua | 0 tambahan, antrean tetap 1 |
| Status jadwal | `queued` 1, `pending` 2 (tidak menggantung) |

### Batasan yang perlu diketahui

- `.xlsx` asli tidak bisa dibaca tanpa library. Yang didukung **CSV** (*Save As*
  dari Excel) atau **TSV** (copy-paste). Tombol **Unduh Template** disediakan,
  dan test menjamin template itu harus bisa diimpor ulang.
- Migrasi wajib dijalankan di hosting:
  `php/install/migration-2026-10-schedule.sql`. Instalasi baru otomatis dapat
  dari `schema.sql`.

---

## WA Schedule — satu tanggal, N pesan disebar otomatis

Versi pertama memaksa kolom `tanggal` **dan** `jam` ada di setiap baris file.
Artinya alur broadcast yang sebenarnya dipakai orang mustahil: pilih satu
tanggal, unggah daftar, dan sistem yang sebarkan waktunya.

Lebih buruk, `delay_min_sec`/`delay_max_sec` **tidak pernah dipakai menghitung
waktu** — `createBulk()` menulis `scheduled_at` apa adanya dari file. Jadi
"jarak antar pesan" yang tampil di Pengaturan hanya metadata. Ini kelas bug
yang sama seperti `MESSAGE_DELAY_MIN`: angka tampil, tidak berefek. Difference-nya
saja, di versi pertama test tetap hijau karena gap-nya memang tidak diuji.

### Yang ditambahkan

| Lapis | Perubahan |
|---|---|
| `lib/schedule.php` | `normalizeBaseTime()`, `applyGap()`, kolom tanggal jadi opsional, `has_dates` |
| `api.php` | `start_at` diterima di `import`/`preview`, `sched_spread()` |
| `js/core/sheet.js` | Parser tidak mewajibkan tanggal, `templateSimple()` |
| `js/pages/jadwal.js` | Input **Tanggal Mulai**, kirim `start_at`, template dua versi |

### Dua sumber waktu, keduanya dipercaya dari sumbernya

| Isi file | Yang dipakai |
|---|---|
| Punya kolom `tanggal`/`jam`/`kapan` | Waktu itu apa adanya — **tidak** dihitung ulang |
| Tidak punya, ada `Tanggal Mulai` | Dihitung dari titik itu memakai jarak |

Kalau file bertanggal ikut di-"sebar", pilihan eksplisit user ditimpa.
`applyGap(..., spread: false)` ada supaya jalur itu tidak terpakai; test
menassert-nya.

### Yang dijaga test

- 3 pesan dari 1 tanggal → `14:38:00`, `14:39:00`, `14:40:00` (gap 60s).
- Tidak ada dua pesan pada detik yang sama.
- Rentang acak 30-90 dipakai: semua jarak di dalam rentang.
- Baris cacat **tidak** memakai satu slot jeda pun.
- 200 pesan × 60s tetap menaik.
- Tanpa tanggal **dan** tanpa `Tanggal Mulai` → ditolak, dengan pesan yang
  menyebut kedua jalan keluar.
- File bertanggal tidak di-spread.
- `start_at` tidak valid → 422.
- Preview mengembalikan waktu yang sudah berjarak dan tidak menulis apa pun.

Mutation test: `applyGap()` dimatikan → 4 assertion gagal, ketiganya
menunjukkan `["14:30:48","14:30:48","14:30:48"]` — tiga pesan keluar pada
detik yang sama persis, pola paling cepat bikin nomor kena ban.

### Bug yang ditemukan test (lagi sabotage, bukan kode)

`$batch` di `test_schedule_http.php` tertimpa variabel milik suite lain, lalu
ikut dihapus di blok pembersihan. Akibatnya `cancel batch` di grup berikutnya
menerima batch yang sudah tidak ada — **lulus karena salah alasan**. Nama
variabel dipisah dan alasannya ditulis di komentar supaya tidak terulang.

Dua kegagalan lain di smoke test manual juga salah di test-nya sendiri:
statement SQL mengambil tiga kolom tapi `FETCH_COLUMN` dipakai, jadi yang
dibandingkan `import_row`, bukan `scheduled_at` — assertion diam-diam salah
walaupun hijau.

## Uji nyata — WA Sender dan WA Schedule

Di sini bukan test harness: pesan dikirim beneran lewat WhatsApp ke nomor
sendiri, lalu hasilnya dibuktikan sampai punya `wa_message_id` asli.

### Dua bug yang HANYA ketahuan karena benar-benar mengirim

**1. Worker mati permanen saat token bridge 401.**

`tick()` memanggil `stop()` saat dapat 401, dan tidak pernah mencoba lagi.
Node sempat start 11:34 saat token belum cocok → worker berhenti diam-diam.
Device tetap `connected` dan `last_seen_at` tetap segar (itu jalur event
WhatsApp, terpisah dari worker), jadi dashboard tampak sehat. Pesan menumpuk
di antrean tanpa pernah terkirim — dan tidak ada error yang terlihat.

Diperbaiki lengkap di bagian "Worker mati permanen saat token bridge 401" di
bawah.

Perbaikan ada di bagian bawah daftar ini.

**2. Jadwal yang sukses terkirim tetap `queued` selamanya.**

`/gateway/schedules/dispatch` mengisi `scheduled_messages.queue_id`, tapi
tidak ada jalur yang meneruskan hasil pengiriman balik ke jadwal.
`ScheduleRepo::markResult()` hanya terpanggil di jalur gagal (device hilang,
gagal insert). Akibatnya:

- dashboard menampilkan "Masuk antrean" padahal pesannya sudah sampai
- `cancel()` menolak baris `queued`, jadi user tidak bisa membersihkan
- statistik jadwal selalu salah
- test tetap hijau karena tidak ada yang mengeceknya

Perbaikan: `/gateway/queue/{id}/result` sekarang meneruskan hasil ke
`scheduled_messages` lewat `queue_id`.

### Bug data-loss: nomor duplikat dibuang tanpa laporan

`sched_drop_blacklisted()` membuang nomor yang sudah muncul di baris
sebelumnya dengan `continue` polos — tidak masuk `rejected`, tidak masuk
`duplicates`, tidak masuk `overflow`. Hasil import file 5 baris dengan satu
nomor dobel:

```
created: 1, total_rows: 2, rejected: [], duplicates: 0, overflow: 0
```

Tidak ada cara pengguna tahu satu baris hilang. Untuk daftar broadcast yang
memang sering punya nomor dobel, ini kehilangan data tanpa jejak.

Perbaikan: baris duplikat dilaporkan sebagai `rejected` dengan nomor baris
dan alasannya, dan `message` menyebut berapa baris yang tidak jadi jadwal.

### Bukti di dunia nyata

| Yang diukur | Hasil |
|---|---|
| WA Sender | pesan keluar dari antrean → `sent`, `wa_message_id` asli |
| Schedule pesan 1 | dikirim tepat pada waktunya |
| Schedule pesan 2 | dikirim **62 detik** setelahnya (gap 60 + delay dispatch 15 detik) |
| `wa_message_id` | `3EB0FA9E6BC445AF8C0D2A` dan `3EB0B8F31596E90DBEB9A7` |
| Status jadwal | `sent`, bukan menggantung di `queued` |

Jadi jarak antar pesan terbukti jalan di produksi, bukan hanya di test.

### Test yang ditambahkan

`test_schedule_http.php` +24 assertion:

- dispatch → `queue_id` terisi, status jadi `queued`
- worker lapor sukses → jadwal jadi `sent` **dan `sent_at` terisi**
- worker lapor gagal → jadwal jadi `failed` **dengan alasan**
- jadwal yang sudah terkirim tidak bisa dibatalkan, tapi tetap bisa DIHAPUS
- nomor dobel dilaporkan, bukan dibuang diam-diam
- preview dan import melaporkan hal yang sama

## Worker mati permanen saat token bridge 401

Bug yang ditemukan waktu uji nyata: pesan 107 masuk antrean tapi tidak pernah
terkirim. Log Node menunjukky penyebabnya:

```
[worker] FATAL: token bridge tidak valid.
[poller] FATAL: token bridge tidak valid. Hentikan polling.
```

Tiga modul — `worker.js`, `poller.js`, `scheduleDispatcher.js` — memanggil
`stop()` begitu dapat 401, lalu **tidak pernah mencoba lagi**. Node sempat start
pada 11:34 saat token di `.env` belum cocok dengan `settings.NODE_API_TOKEN`.
Efeknya:

- Pengiriman mati sampai proses Node di-restart manual
- **Device tetap `connected` dan `last_seen_at` tetap segar**, karena itu
  jalur event WhatsApp yang terpisah dari worker. Dashboard terlihat sehat
  sementara pesan menumpuk di antrean tanpa pernah keluar
- `/health` tetap menjawab `status: ok`, jadi uptime monitor tidak pernah
  melihat masalah

### Perbaikan

`src/gateway/bridgeHealth.js` — satu helper dipakai ketiga modul:

| Aturan | Kenapa |
|---|---|
| 401 tidak pernah menghentikan apa pun | Token salah bisa diperbaiki dari dashboard |
| Jeda naik: 2s → 4s → 8s … → 120s | Tidak membanjiri API/log saat bridge mati lama, tetap pulih cepat kalau hanya sesaat |
| Pemberitahuan 1× saat masuk degraded, lalu diulang tiap 12× | Tidak spam log, tapi operator tidak lupa masalah yang masih berjalan |
| Error **yang sama** berulang = satu masalah | Satu outage 10 menit tidak dilaporkan sebagai ratusan masalah |
| Sukses pertama = reset semua + lapor pemulihan | Pemulihan tidak diam-diam |

`/health` sekarang menjawab `status: 'degraded'` dan menambah field `bridge`
(failures, lastError, degradedForSec, nextDelayMs) plus `worker` dan `poller`
yang jujur soal keadaan loop.

### Bukti di dunia nyata

Token sengaja dirusak di PHP, dipulihkan 45 detik kemudian, **tanpa restart
Node**:

| | |
|---|---|
| Token salah | `status: degraded`, `failures: 8`, `lastError: "Token API tidak valid."`, `worker: true` |
| Log | `[bridge] Jembatan ke api.php bermasalah (1x berturut-turut): … Trying lagi dalam 2 detik.` — bukan `FATAL` |
| Backoff | tumbuh sampai ceiling 120 detik |
| Token dikembalikan | `status: ok`, `failures: 0` |
| Log | `[bridge] Jembatan pulih setelah 77 detik (sebelumnya: Token API tidak valid.).` |
| Restart? | **Tidak.** `StartTime` Node sama, uptime kontinyu 963 → 1008 → 1054 |
| Setelah pulih | pesan nyata terkirim lagi tanpa restart, `wa_message_id` asli |

### Test

`tests/unit/bridgeHealth.test.js`, 19 test: backoff naik & berbatas, error sama
dihitung satu masalah, notifikasi transisi tidak spam, snapshot tidak bocor
state internal, dan ketiga modul terbukti tidak `stop()` saat 401 lalu pulih
otomatis.

Test lama `scheduleDispatcher.test.js` ikut ditulis ulang — sebelumnya ada test
bernama *"ApiError 401 menghentikan loop"* yang **mengunci perilaku salah itu**.
Test yang mengunci bug hampir lebih berbahaya daripada tidak ada test.

## WA Schedule pindah ke group "WhatsApp" di sidebar

Menu `WA Schedule` sebelumnya ada di group **Manajemen**, padahal itu fitur
WhatsApp — import daftar lalu kirim terjadwal. Menu yang salah tempat bikin
fitur yang paling sering dipakai untuk broadcast justru tidak kelihatan.

Posisi baru mengikuti urutan pakai: kirim manual → broadcast terjadwal →
Contacts. Ini juga sesuai urutan di diagram arsitektur
(WA SENDER / WA BOT / WA SCHEDULE / WA CONTACT SAVER).

Route `#/jadwal` tidak berubah, dan `scheduleBadge` ikut pindah bersama itemnya
— kalau badge tidak ikut, jadwal yang menunggu akan terlihat seperti tidak ada
pesan tertunda.

### Test

`tests/unit/sidebarNav.test.js`, 11 test. Parser sidebar dari `app.html`
(regex, tanpa dependency) lalu memeriksa:

- `WA Schedule` ada di group `WhatsApp`, tidak ada di `Manajemen`
- hanya muncul **satu kali** di seluruh sidebar
- urutan di group WhatsApp: Sender → Schedule → Contact Saver
- badge `scheduleBadge` masih menempel di dalam tag `<a>` WA Schedule
- route tetap `/jadwal`
- setiap route nav unik dan diawali `/`
- tidak ada item nav sebelum judul group pertama (item yang menggantung)

Yang menguji **posisi**, bukan hanya keberadaan: file yang isinya benar tapi
salah tempat akan lolos kalau yang diperiksa cuma "ada tidak".

Parser label di test sempat salah: regex `>([^<]+)<` mengambil isi `<svg>`
karena nama menu ada SESUDAH icon. Diperbaiki dengan membuang `<svg>` dan
badge dulu sebelum sisa tag dibersihkan.

## Template Pesan — potongan teks yang dipakai ulang

Menu **Template Pesan** di sidebar: simpan sekali, pakai berulang di WA Sender
dan WA Schedule. Placeholder `{nama}`, `{produk}`, `{kode}`, `{tanggal}`, `{jam}`,
`{link}`, dll.

Bentuknya sengaja datar — satu template = satu nama + satu teks. Tidak ada
jadwal, tidak ada device, tidak ada aturan pengiriman.

### Pratinjau = hasil kirim, bukan "// perkiraan"

Pratinjau memanggil endpoint yang sama (`Template::render`) dengan penyimpanan,
bukan logika terpisah. Kalau pratinjau dibuat terpisah, keduanya pasti
simpang dan user akan kaget saat pesan aslinya terkirim.

### Placeholder kosong dibuang, bukan terkirim apa adanya

`Halo {nama}` yang tidak diisi `nama`-nya menghasilkan `Halo`, bukan
`Halo {nama}` yang sampai ke pelanggan. Bot yang mengirim `{nama}` mentah
terlihat rusak; yang mengirim spasi doang masih terbaca "lorem". Placeholder
tak dikenal juga **dilaporkan** (header peringatan + daftar di UI), bukan
diam-diam lolos.

### Schema & migrasi

`message_templates` — `name` UNIQUE (mencegah "Promo" disimpan lima kali),
`body` LONGTEXT, `is_active`, `usage_count`. Migrasi
`php/install/migration-2026-10-templates.sql` aman diulang, plus 3 template
contoh bawaan.

### Bug yang ditemukan (bukan dari kode baru, tapi ketahuan saat menulisnya)

**`Math.pow` di PHP** (`repository.php`, `QueueRepo::markResult`). Itu
JavaScript. PHP tidak punya `Math`, jadi baris backoff retry jadi non-numeric —
pesan yang gagal kirim **tidak pernah dijadwalkan ulang dengan jeda yang benar**.
Ternyata sudah lama ada di produksi. Diperbaiki ke operator pangkat PHP dan
dibatasi (10s → 40s → 90s, lalu tetap 90s).

Test suite punya dua bug dari test HTTP baru:
- `$JAR` diisi `Http::jar('nama')` (path) lalu `Http::req()` memanggil
  `jar()` lagi dengan path itu sebagai nama → cookie jadi path ganda → semua
  endpoint 401. Sekarang dipakai NAMA, bukan path.
- Pemeriksaan "server hidup" membandingkan dengan 200; `/auth/login` cuma
  POST jadi GET balas 405 — server-nya hidup. Sekarang hanya bail kalau kode 0
  (tidak ada respons).

### Test

`test_template.php` (28 assertion) + `test_template_http.php` (42 assertion),
keduanya sudah masuk `run.php`.

Yang dijaga di HTTP: guard auth semua endpoint, nama ganda ditolak dengan pesan
yang menyebut template yang bentrok, placeholder tak dikenal dilaporkan tapi
template tetap tersimpan, pratinjau persis sama dengan hasil kirim, preview
tidak menulis apa pun, nonaktif tidak muncul di picker, ubah-ke-nama-terpakai
ditolak, hapus dua kali → 404.

## Tombol Edit di Template Pesan error

```
Failed to execute 'appendChild' on 'Node': parameter 1 is not of type 'Node'
```

Penyebabnya satu baris: `renderInto($id('tplPreview'), null)` → `appendChild(null)`.

Efeknya bukan cuma pesan di console — **handler berhenti di baris itu**, jadi
setelah `$id('tplName').value` ke-set, sisa `editTemplate()` tidak jalan:
form tidak terisi lengkap dan halaman tidak ke-scroll ke atas.

Perbaikan dua lapis:

- `renderInto()` sekarang memeriksa `container` dan `node` sebelum
  `appendChild`. Dipakai semua halaman, jadi helper-nya yang menahan —
  bukan tiap halaman yang harus ingat tidak boleh mengirim `null`.
- Pemanggilnya diubah ke `clear($id('tplPreview'))`. Maksudnya jelas dan
  tidak bisa disalahartikan sebagai "gambar dengan node kosong".

### Test yang sempat tidak bisa gagal

Guard pertama memakai `renderInto\(\s*[^,)]+\s*,\s*null\s*\)`. Pola itu **tidak
pernah bisa cocok** karena `[^,)]+` tidak bisa melewati `)` di
`$id('tplPreview')` — jadi testnya hijau terus tanpa memeriksa apa pun.

Pola diperbaiki (mengizinkan satu tingkat kurung bersarang) dan diberi
**self-test** yang membuktikan polanya bisa menangkap contoh yang benar-benar
rusak, dan tidak terlalu longgar (`renderInto(a, b, null)` ikut tertangkap di
percobaan pertama).

Test yang tidak bisa gagal lebih berbahaya dari tidak ada test: ia memberi
rasa aman yang palsu, dansomeone akan mengandalkannya.

Mutation test: `renderInto(..., null)` dikembalikan di `editTemplate()` →
2 test gagal. Dipasang lagi → hijau.

## Device tidak pernah connect sendiri setelah Node restart

Baru ketahuan waktu mau uji Template Pesan: Node sudah mati 17 jam, dan
setelah restart device tetap `offline`. Log-nya:

```
[bootstrap] 1 device terdaftar di api.php
[bootstrap] lewati nabil (status: offline)
```

`index.js` melewati device berstatus `offline` dengan logika "device yang
sengaja mati tidak auto-start". Tapi status `offline` itu **di-set otomatis
oleh watchdog** saat heartbeat basi — termasuk ketika Node-nya sendiri yang
mati.

Jadi ada lingkaran: Node mati → watchdog tandai `offline` → restart Node →
bootstrap baca `offline` sebagai alasan untuk tidak start → device tidak
pernah connect lagi sampai operator menekan tombol manual di dashboard.

Tiap restart Node butuh intervensi manual. Itu sebabnya pengetesan Template
Pesan sempat mentok: gateway hidup, bridge sehat, tapi tidak ada device.

Perbaikan:

- `offline` **tidak lagi** dipakai sebagai alasan melewati device. Yang tetap
  dilewati hanya `disconnected` dan `failed` — dua-duanya keputusan operator
  (dimatikan sendiri / QR gagal), bukan Consequences watchdog.
- `SessionManager.start()` dibungkus `try/catch`. Satu device yang gagal
  connect tidak boleh menghentikan device lain atau prosesnya; dashboard
  masih harus bisa menyuruh operator memperbaikinya.

Test `tests/unit/bootstrapDevice.test.js`, 6 assertion. Mutation test:
`offline` dikembalikan ke daftar skip → test gagal.

## Uji nyata — Template Pesan

Bukan test harness. Template diambil dari database, placeholder diisi, hasil
render dikirim ke WhatsApp sungguhan, lalu **isi yang benar-benar terkirim
dibandingkan dengan pratinjau**.

| Yang diukur | Hasil |
|---|---|
| Template bawaan | 3, terbaca dari DB |
| Placeholder terdeteksi | `nama, produk, kode, tanggal, jam` |
| Pratinjau | "Halo Budi, ada promo khusus hari ini di Kaos Polos! Kode promo: PROMO10. Berlaku sampai 09/10/2026 jam 23:59." |
| Dikirim | HTTP 202 → antrean 180 → `sent` |
| `wa_message_id` | `3EB0E17BD4AF2A1E73ADC6` (asl dari WhatsApp) |
| Teks terkirim | **persis sama dengan pratinjau** |
| Placeholder tak dikenal (`{ngarang}`) | dilaporkan `unknown`, tapi tidak ikut terkirim |
| Placeholder diisi | tetap tampil utuh |

Yang paling penting baris terakhir tabel pertama: kalau teks yang terkirim
berbeda dari pratinjau, fitur ini tidak berguna karena user tidak bisa
berbeda dari pratinjau, fitur ini tidak berguna karena user tidak bisa
percaya pada apa yang dilihatnya.

## CLAUDE.md + .claude/settings.json untuk pindah ke Claude Code

Repositori ini sekarang punya konfigurasi Claude Code. Yang ditulis ke
`CLAUDE.md` bukan deskripsi kode (Claude bisa baca sendiri), tapi pengetahuan
yang costing banyak kesalahan:

- **Jebakan XAMPP.** Test PHP dan HTTP test menjalankan kode di
  `C:\xampp\htdocs\wa-gateway\`, bukan di repo. Edit repo tanpa menyalin =
  test hijau tapi browser masih versi lama.
- **Token bridge harus tiga tempat sama**: `.env`, `settings.NODE_API_TOKEN`,
  `users.api_token`.
- **`syncFullHistory` harus false** — kalau tidak, `428 Connection
  Terminated`.
- **`offline` bukan alasan melewati device di bootstrap** — status itu di-set
  watchdog otomatis.
- **`test_register.php` me-`TRUNCATE users`** dan TIDAK ikut `run.php`.
- PHP 7.4, tanpa Composer, tanpa build step.
- Commit + push setelah setiap perubahan; bahasa Indonesia untuk UI, komentar,
  dan pesan commit.

`.claude/settings.json` berisi permission per-perintah (test, git, curl,
sync XAMPP) plus **deny** untuk file rahasia dan `git push --force`,
`TRUNCATE`, `DROP DATABASE`. `WA_TEST_DB_NAME` diset di `env` supaya test
tidak pernah ikut database produksi.

`.gitignore` dapat tambahan `.opencode/` dan `.claude/settings.local.json`.
`.opencode/` sebelumnya tidak ter-track tapi juga tidak ter-ignore — `git
add -A` sudah hampir memassuk 170+ file tooling.

---

# Test suite

Versi pertama tidak punya test yang bisa direproduksi. Klaim "143 PASS /
124 PASS / 7 PASS" yang pernah dipakai tidak bisa diulang karena skripnya
tidak pernah disimpan di repo — angka itu tidak ada dasarnya.

Sekarang ada dua suite, keduanya persisten:

**PHP** — `php tests/run.php`, 8 suite, 603 assertion:

| Suite | Assertion | Fokus |
|---|---|---|
| `test_unit.php` | 86 | Validasi, router, envelope respons, integrasi DB, zona waktu |
| `test_http.php` | 41 | Guard auth, CSRF, zona QR, loop resurrect, konsistensi token bridge |
| `test_schedule.php` | 235 | Parse header/CSV/TSV, normalisasi nomor, jadwal berjarak |
| `test_schedule_http.php` | 139 | Import, satu tanggal → N pesan, dispatch, propagasi hasil, duplikat |
| `test_template.php` | 28 | Placeholder, render, batas panjang, validasi nama |
| `test_template_http.php` | 42 | CRUD template, nama ganda, picker, pratinjau |
| `test_watchdog.php` | 11 | Heartbeat basi vs segar vs status jujur |
| `test_safety.php` | 21 | Token cron, guard hapus riwayat, filter |

Plus `test_register.php` — 57 assertion, **belum** masuk `run.php` (butuh
`WA_TEST_DB_NAME` dan tidak boleh ikut database produksi):

```bat
set WA_TEST_DB_NAME=wa_gateway_test
php tests\test_register.php
```

- **Node** — `npm test`, 177 test, `node --test` bawaan (nol dependency baru):

| File | Fokus |
|---|---|
| `tests/smoke/config.test.js` | Characterisation test `src/config.js` |
| `tests/unit/antiBan.test.js` | Fungsi jeda + sanitasi setting |
| `tests/unit/worker.test.js` | Worker memakai jeda **di jalur produksi (`tick()`)** |
| `tests/unit/frontend.test.js` | `fmtSec()`/`miniStat()` tidak menghasilkan `NaN` |
| `tests/unit/bridgeHealth.test.js` | Tidak mati saat 401, backoff, pemulihan otomatis |
| `tests/unit/renderInto.test.js` | `renderInto()` tahan null + guard tidak bisa gagal |
| `tests/unit/sidebarNav.test.js` | Posisi menu sidebar + badge ikut pindah |
| `tests/unit/scheduleDispatcher.test.js` | Dispatcher tidak bisa kirim dua kali |
| `tests/unit/sheet.test.js` | Parser CSV/TSV + normalisasi nomor |
| `tests/unit/sheetStartAt.test.js` | Kolom tanggal opsional + template bisa diimpor ulang |
| `tests/unit/jadwalPage.test.js` | Halaman jadwal |
| `tests/unit/dependencies.test.js` | Hygiene dependency |

## Validasi dengan mutation test

Test yang lulus tanpa menguji apa pun lebih berbahaya dari test yang gagal.
Karena itu tiap fix penting diverifikasi dengan **mematikan fix-nya sementara**
dan memastikan test gagal:

| Fix | Hasil saat dimatikan |
|---|---|
| Loop resurrect | Gagal: `deleted_at=NULL` (device di-resurrect) + `create_session` dibuat |
| Zona QR publik | Gagal: `401 "Anda harus login terlebih dahulu"` — persis gejala "Memuat..." |
| Jeda anti-ban | Gagal: 3 test, `delays.length` 0 |
| `tick()` lewat `runBatch()` | Gagal: 2 test, `delays.length` 0 — jeda tidak jalan di produksi |
| `fmtSec()` + `miniStat()` | Gagal: `NaN` + regresi `undefined` tampil sebagai teks |
| `applyGap()` (sebar dari 1 tanggal) | Gagal: 4 test — 3 pesan pada detik yang sama |

Awalnya test resurrect **lulus padahal bug-nya masih ada**, karena path-nya
salah (`/gateway/status` tidak pernah ada; yang benar
`/gateway/events/status`). Test yang "lulus" karena salah alamat adalah
kelompok test paling berbahaya.

Kasus `tick()` adalah contoh kedua dari pola yang sama: test hijau karena
yang diuji bukan jalur yang dijalankan produksi. Karena itu test baru sengaja
memanggil `tick()` — bukan `runBatch()` — supaya tidak bisa lolos lagi.

---

# Ringkasan status

**Selesai dan terverifikasi**

- Pairing WhatsApp (device `nabil`, nomor disensor)
- Rename device_code + persistensi session saat restart
- Kirim pesan end-to-end dengan `wa_message_id` asli dari WhatsApp
- Test suite persisten di kedua sisi, tervalidasi mutation test
- Semua bug di daftar di atas

**Belum selesai**

- Delivery / read receipt (semua sudah disiapkan, tinggal 3 bagian)
- `messages.error` tidak pernah ditulis → Riwayat tidak menampilkan alasan gagal
- `index.js.bak` masih di disk (sudah di-ignore)
- `cron_token` masih di `config.php` (untuk produksi sebaiknya environment variable)
- `GATEWAY_BASE_URL` dan `base_url` masih `localhost` — wajib diubah saat deploy
- `test_register.php` belum masuk `run.php`
- `config.maxRetryAttempts` di Node (`src/config.js`) mati — keputusan retry
  diambil PHP dari `MAX_RETRY_ATTEMPTS`. Tidak berbahaya, tapi duplikat
- `.xlsx` asli tidak bisa diimport (butuh library); hanya CSV/TSV
- XAMPP menyajikan salinan terpisah, bukan symlink — kode harus disalin manual
  tiap perubahan. Tidak ada script sync di repo
- Media sending (gambar/audio/dokumen/sticker) — butuh kolom baru di 2 tabel,
  endpoint upload di PHP, dan `downloadMediaMessage` di Node. Proyek tersendiri.
- Contact saver hanya mencatat orang yang **sudah chat** ke device, tidak
  mengambil dari address book
- Auto-reply bot bypass rate limit dan blacklist (nilai yang sama dengan
  pesan manual harusnya ikut dibatasi)

**Belum diuji**

- Auto-reply bot: tidak pernah ada test yang memicu balasan otomatis
- Antrean message_queue end-to-end di bawah beban (batch besar, device mati
  di tengah pengiriman)
- Jalur ekspor CSV 441+ baris (test `exportCsv` hanya data kecil)
- Jeda 3-7 detik diukur hanya sebagai keputusan menunda, bukan durasi
  wall-clock pada pengiriman Baileys sungguhan
- Registrasi end-to-end lewat browser (UI form Daftar) — API-nya sudah diuji
  langsung terhadap server Apache lokal
## Riwayat: tampilan Percakapan (chat)

Halaman Riwayat hanya punya tabel pesan flat, jadi sulit mengikuti satu
nomor dari awal sampai akhir. Ditambah tombol **Tabel | Percakapan**:

- Tampilan Percakapan: daftar nomor di kiri (urut dari yang paling baru,
  dengan pesan terakhir dan jumlah pesan), klik satu nomor untuk membuka
  gelembung chat di kanan (pesan masuk di kiri, keluar di kanan).
- Backend: `MessageRepo::conversations()` + `GET /api/v1/conversations`.
  Dikelompokkan per `chat_jid` di SQL, dengan `LIMIT` pada jumlah percakapan.
  Isi chat memakai `/messages?chat_jid=...` yang sudah ada.
- Filter yang berlaku di tampilan Percakapan: device dan cari. Arah, sumber,
  dan rentang tanggal hanya berlaku di tampilan Tabel.
- Isi satu chat dibatasi 200 pesan terakhir (batas `list()`).
- Daftar dipisah jadi bagian **Grup** dan **Kontak** (memakai `is_group` dari
  API). Di grup, pesan masuk menampilkan nama pengirimnya, dan header chat
  diberi label Grup/Kontak.

**Status test:** test (`tests/unit/riwayatChat.test.js`) ditulis **setelah**
implementasi, bukan sebelumnya, dan bersifat statis (membaca sumber). Belum
ada mutation test untuk fitur ini. `npm test` 189/189 dan `php tests\run.php`
semua suite lulus.

## Percakapan: grup tidak punya nama, dan tab Grup/Kontak tidak terpisah

Dua masalah di tampilan Percakapan:

- **Nama grup tidak pernah tersimpan.** Event pesan memakai `sender_jid`
  (pengirim) untuk mengisi `contacts`, jadi grup tidak punya baris sendiri.
  Daftar menampilkan nama pengirim terakhir atau ID grup.
- **Nomor chat keluar salah.** Percakapan yang hanya berisi pesan keluar
  diberi nomor dari `sender_jid`, yaitu akun sendiri.

Perbaikan:

- Node mengambil subject grup lewat `groupMetadata()` (di-cache 1 jam) dan
  mengirimnya sebagai `chat_name`. PHP menyimpannya ke `contacts` dengan JID
  grup sebagai kunci.
- `conversations()` dan `list()` memakai nama dari `contacts`. Nomor chat
  personal diambil dari `chat_jid`.
- Tab **Grup** / **Kontak** untuk memilih daftar. Filter `chat_type=group|contact`.
- Export: "Export semua grup/kontak" untuk tab aktif, dan "Export chat ini"
  untuk satu percakapan. Kolom CSV baru `chat` dan `jenis_chat`.

**Yang perlu diketahui:**

- Node harus di-restart supaya `handler.js` yang baru dipakai.
- Nama grup baru terisi saat ada pesan baru di grup itu. Grup lama tampil
  "Grup tanpa nama" sampai ada pesan masuk berikutnya.

## Percakapan masih menampilkan ID dan grup tanpa nama

Dua gejala setelah fix sebelumnya:

- **Grup lama tetap "Grup tanpa nama".** Nama grup hanya terkirim saat ada
  pesan baru masuk ke grup itu.
- **Kontak tampil sebagai ID.** Nama kontak diambil dari pesan terakhir saja.
  Kalau pesan terakhirnya keluar (tidak punya `sender_name`), nama dari pesan
  masuk sebelumnya tidak dipakai.

Perbaikan:

- Saat sambungan terbuka, Node memanggil `groupFetchAllParticipating()` dan
  mengirim semua nama grup ke `POST /api/v1/gateway/events/chats`. Dikirim
  di latar belakang, dan gagalnya tidak mengganggu status "connected".
- Nama percakapan personal: `contacts.display_name`, lalu nama dari pesan
  masuk terakhir. Grup hanya memakai nama dari `contacts`, tidak pernah dari
  nama pengirim.

**Yang tetap terbatas:** kontak dengan JID `@lid` yang belum pernah kirim
pesan masuk dengan nama tetap tampil sebagai ID. WhatsApp tidak memberi nomor
atau nama untuk kontak itu.

**Perlu:** restart Node supaya sinkron nama grup berjalan.

**Hasil setelah restart Node:** 159 nama grup terkirim, dan 14 grup di daftar
semuanya bernama. Saluran (`@newsletter`) dan `status@broadcast` disembunyikan
dari daftar percakapan supaya tidak masuk tab Kontak.

## Aksesibilitas: kontras teks sekunder, fokus keyboard, reduced motion

- `--text-3` diganti dari `#6b6480` ke `#8a829f`. Nilai lama hanya 3.0–3.5:1
  di atas latar gelap, di bawah 4.5:1 WCAG. Dipakai untuk waktu dan keterangan.
- `:focus-visible` memberi cincin fokus `var(--accent)` ke semua elemen
  interaktif, supaya navigasi keyboard terlihat.
- `prefers-reduced-motion` mematikan animasi dan transisi untuk pengguna yang
  memintanya.

## Ganti tampilan ke palet design-system

Tampilan memakai palet dari `design-system/wa-gateway/MASTER.md`:

- Latar `#0F172A`, kartu `#1B2336`, aksen hijau `#22C55E`, merah `#EF4444`.
  Teks utama `#F8FAFC`, teks sekunder `#CBD5E1`, teks kecil `#94A3B8`.
  Semua pasangan teks utama lulus 4.5:1.
- Font Fira Sans dan Fira Code, dimuat dari Google Fonts di semua halaman.
- Warna yang sebelumnya ditulis langsung di CSS (rgba hijau, merah, ungu, dan
  latar lama) sekarang memakai variabel `--accent-rgb`, `--danger-rgb`,
  `--info-rgb`, `--bg-rgb`, dan `--on-accent`. Ganti tema cukup di `:root`.
- Halaman login dan QR ikut memakai token yang sama. Kotak QR tetap putih
  supaya bisa dipindai.
- `--warn` (oranye) dan `--info` (biru langit) bukan bagian palet. Keduanya
  dipertahankan sebagai warna status, dan `--info` disetel ke `#38BDF8`.

## Dashboard: light default, dark bisa dipilih

- Default light: latar `#F1F5F9`, kartu putih, aksen hijau gelap `#15803D`
  (5.0:1 di atas putih). Teks sekunder `#5B6779` (5.2:1 di atas latar).
- Dark lewat `<html data-theme="dark">` dengan palet design-system sebelumnya.
  Pilihan disimpan di `localStorage` (`wagw-theme`). Skrip kecil di `<head>`
  memasang tema sebelum CSS dimuat, supaya tidak berkedip.
- Tombol ganti tema di header dashboard dan halaman login memakai tema yang sama.
- Overlay hover dan modal memakai `--tint-rgb` / `--shade-rgb`, supaya berbalik
  sesuai tema. Input memakai `--field`.
- Belum diverifikasi di browser karena Chrome tidak terpasang. Test: `npm test`
  197/197, semua suite PHP lulus.

## Light mode: header tabel dan avatar tidak terbaca

- Header tabel (`thead th`) memakai overlay gelap 32%, sehingga di light mode
  menjadi abu-abu gelap dengan teks abu-abu. Sekarang pakai `--thead-bg`
  (ringan di light, gelap di dark).
- Avatar memakai gradasi hijau ke abu-abu terang (`--purple` di light), dengan
  teks putih. Sekarang gradasi hijau ke hijau gelap.
- `--surface` dan `--surface-2` di light mode memakai `--tint-rgb` (slate gelap)
  karena penggantian global. Akibatnya kartu dan sidebar jadi gelap dengan teks
  gelap. Sekarang pakai putih literal.

## Balas otomatis pindah ke sidebar

Rule balasan otomatis dulu hanya bisa diatur lewat tombol "Rule" di baris
Device, lewat modal. Sekarang ada halaman sendiri, **Balas Otomatis**, di sidebar.

- Halaman memilih device lewat dropdown, lalu menampilkan daftar rule dengan
  keyword, tipe, jam, prioritas, status, dan jumlah kali kena.
- Tambah, ubah, aktif/nonaktif, dan hapus rule memakai endpoint `/replies`
  yang sudah ada. Tidak ada perubahan di backend.
- Tombol Rule dan modal `modalReply` dihapus dari Device.

**Bug yang sempat terjadi saat pemindahan:** `wireDeviceModals()` menunggu
elemen `mRySubmit`. Setelah modal Rule dihapus, pengecekan itu gagal dan
handler tambah device, edit device, dan refresh QR ikut tidak dipasang. ID itu
sudah dibuang dari daftar, dan `tests/unit/botPage.test.js` mengunci hal ini.

Menu **Balas Otomatis** dipindah ke grup sidebar **WhatsApp**, di bawah WA Contact Saver.

## Skema: instalasi baru tidak punya tabel template

`README` menyuruh instalasi baru hanya memakai `php/install/schema.sql`. Tapi
tabel `message_templates` hanya ada di `migration-2026-10-templates.sql`, jadi
instalasi baru tidak punya tabelnya dan halaman Template Pesan error.

Perbaikan: `message_templates` beserta contoh datanya dimasukkan ke `schema.sql`.
Migrasi tetap ada untuk database yang sudah berjalan, dan aman diulang.

**Yang belum:** tabel `scheduled_messages` masih didefinisikan di dua file
(`schema.sql` dan `migration-2026-10-schedule.sql`). Kolomnya sama, tapi rawan
berbeda kalau salah satu diubah. Belum diverifikasi ke database yang sedang berjalan.

## Refactor api.php: rute dipisah per area

`api.php` berisi 2.400 baris dan 66 route dalam satu file. Sekarang rutenya
dipindah ke `php/routes/` per area: `auth`, `devices`, `replies`, `messages`,
`contacts`, `send`, `schedule`, `gateway`, `settings`, `cron`. `api.php` tinggal
berisi guard, router, dan dispatch. Isi route tidak diubah; jumlah route tetap 66.

- Guard dan dispatch tetap di `api.php`, jadi keamanan route tidak berubah.
- Regresi yang sempat terjadi: `cron.php` memakai `__DIR__` dan tidak menemukan
  `config.php`. Sekarang `dirname(__DIR__)`. Test cron kembali hijau.
- Test statis membaca `api.php` + semua file di `routes/` lewat `readApi()`.

**Deploy:** folder `php/routes/` harus ikut disalin ke XAMPP dan ke hosting,
bersama `api.php`. Tanpa folder itu, semua route error 500.

## Menu WA Contact Saver dihapus, tabel `contacts` tetap

Halaman Contact Saver dihapus dari dashboard. Yang **dihapus hanya tempat
mengelolanya** — data dan semua mechanismenya tetap jalan.

### Yang sengaja TIDAK dihapus, dan kenapa

Tabel `contacts` bukan milik Contact Saver saja. Dua fitur lain membacanya:

**Nama percakapan di Riwayat.** `Repo::messages()->conversations()` melakukan
`LEFT JOIN contacts ct ON ct.jid = lm.chat_jid`, lalu memakai `ct.display_name`
sebagai `chat_name`. Untuk grup, itu **satu-satunya** sumber nama — tanpa
tabel ini, setiap grup tampil sebagai `628123-1600@g.us`.

**Blacklist nomor.** `isBlacklisted()` dipanggil di empat tempat:
`routes/send.php` (kirim manual), `routes/schedule.php` tiga kali (buat,
ubah, import). Kalau tabelnya ikut dihapus, proteksi ini hilang untuk
broadcast — dan tidak ada lagi tempat untuk managesinya.

Jadi penghapusan ini berhenti di lapisan UI:

| Yang dihapus | Yang dipertahankan |
|---|---|
| Item sidebar `WA Contact Saver` | tabel `contacts` |
| `Router.register('/kontak', …)` | `ContactRepo` (`upsertFromMessage`, `isBlacklisted`, `list`) |
| `php/js/pages/kontak.js` | route API `/contacts` |
| `<script>` kontak.js di `app.html` | auto-save dari `reportMessage` |

### Konsekuensi yang perlu diterima

**Blacklist tidak bisa ditambah atau dilepas dari dashboard.** Proteksinya
masih bekerja, tapi satu-satunya cara mengelolanya sekarang adalah SQL manual:

```sql
INSERT INTO contacts (jid, phone_number, is_blacklisted, created_at)
VALUES ('628xxx@s.whatsapp.net', '628xxx', 1, NOW())
ON DUPLICATE KEY UPDATE is_blacklisted = 1;
```

Ini konsekuensi langsung dari permintaan, bukan efek samping yang tidak
terduga — tapi sebaiknya diketahui sebelum nanti benar-benar dibutuhkan.

### Kartu "Kontak" juga dihapus dari Dashboard

Lanjutan: kartu yang memuat **Total kontak**, **Blacklist**, dan **Tanpa
nomor** dihapus dari Dashboard.

Dua hal yang ikut dikerjakan karena menyisakan masalah kalau tidak:

**`const c = s.contacts || {}` dihapus.** Variabel itu hanya dipakai kartu
tersebut. Meninggalkannya berarti ada pembacaan yang tidak pernah
menghasilkan apa pun.

**Wrapper `grid grid-2` dibuka.** Kartu Kontak dan kartu Balasan Otomatis
tadi berbagi satu baris dua kolom. Setelah kartu Kontak dihapus, baris itu
cuma berisi satu kartu dengan setengah lebar kosong di sebelahnya — itu
kelihatan seperti layout rusak, bukan disengaja. Kartu Balasan Otomatis
sekarang berdiri sendiri selebar halaman.

`GET /summary` **masih mengembalikan** blok `contacts`. Tidak ada UI yang
memakainya lagi, tapi endpoint itu dipakai dashboard dan mengubah bentuk
responsnya berarti menyentuh lebih dari sekadar fitur yang sudah dihapus.

### Test

`sidebarNav.test.js` diuji ulang: urutan group WhatsApp sekarang
`Sender → Schedule → Balas Otomatis`, plus assertion baru yang memastikan
tidak ada tautan `#/kontak` yang tersisa di `app.html`. Assertion kedua itu
yang menangkap tautan rusak — assertion urutan saja tidak melihatnya, karena
menu dan tautannya bisa mati dengan urutan tetap benar.

Node 231/231, PHP 835/835 dari 12 suite.

## Penutup CSV → Excel: dokumentasi

Tidak ada perubahan kode. Task ini menutup enam task sebelumnya.

### Yang masih menyebut CSV, dan itu memang benar

Sisa kata "CSV" di `php/js/pages/jadwal.js`, `php/lib/schedule.php`, dan
`php/tests/test_schedule_http.php` semuanya tentang **jalur cadangan yang
masih dipakai** — `accept: '.xlsx,.xls,.csv,.tsv,.txt'` menyatakan file apa
saja yang diterima, dan test suite menguji jalur CSV karena operator masih
memakainya.

Yang hilang semua: `Export CSV`, `Save As > CSV`, dan `File (CSV)`.

### README

Ditambah bagian "Format file jadwal dan riwayat: Excel" di Catatan
operasional — bukan hanya di CHANGELOG. Dua jebakan Excel (nomor jadi
scientific notation, tanggal jadi angka serial) adalah hal yang operator
temukan paling dulu, dan README dibaca orang yang belum pernah membuka
CHANGELOG.

Jumlah library di `php/` dan jumlah suite di `php/tests/` juga dikoreksi —
keduanya masih angka dari beberapa task yang lalu.

### CLAUDE.md

Tiga hal yang ditambahkan di "Yang sering jadi jebakan":

- **Posisi kolom dari atribut sel, bukan urutan.** Ini yang menentukan
  benar-tidaknya seluruh modul `Xlsx`, dan mudah dilanggar saat refactor.
- **Tanggal dari Excel itu angka.** 46306 dari basis 1899-12-30, dengan
  batas atas 2958465 — tanpa batas itu, `1400` di kolom jam jadi tanggal
  di tahun 2153.
- **Jalur CSV/TSV/paste jangan dihapus.** Yang menjaga dua jalur itu ada
  justru karena keduanya hidup berdampingan.

Ditambahkan juga catatan penjaga bom waktu di `test_schedule_http.php`,
supaya whoever menjalankan suite itu tahu baca assertion itu dulu sebelum
mengira ada masalah kode.

## Dashboard menerima dan mengunduh `.xlsx`

Bagian yang dilihat operator. Server sudah bisa baca dan tulis `.xlsx` sejak
Task 1–3, tapi selama tombol **Pilih File** masih hanya menerima `.csv`, tidak
satu pun pekerjaan itu terlihat oleh siapa pun.

### Dua jalur baca di halaman WA Schedule

| File | Dibaca sebagai | Preview dihitung |
|---|---|---|
| `.xlsx` / `.xls` | base64, dikirim apa adanya | **server** |
| `.csv`, `.tsv`, `.txt`, paste | teks, di-parse di browser | browser |

Browser tidak punya library ZIP/XML, jadi `.xlsx` **tidak bisa** di-parse di
sisi browser. File-nya dikirim mentah; server yang membaca.

Jalur CSV/paste **tidak dihapus** — menyalin blok dari Excel menghasilkan
tab-separated, dan banyak operator masih punya file CSV lama. Menghapusnya
akan jadi regresi, bukan penyederhanaan.

### Dua hal yang harus beres, dan tidak akan ketahuan tanpa sengaja diuji

**`pickedFile` harus di-reset setiap kali operator memilih file baru.** Kalau
tidak, file lama ikut terkirim saat operator mengosongkan textarea lalu
mengetik data baru — dan yang terkirim bukan yang terlihat di layar.

**Dialog konfirmasi harus tahu jumlah baris untuk jalur `.xlsx`.** Jalur ini
tidak punya `rows` di payload karena browser tidak pernah menghitungnya.
Tanpa perbaikan, dialog menampilkan **"Simpan 0 pesan"** padahal preview di
atasnya jelas menunjukkan 12 baris valid. Jumlahnya diambil dari hasil
preview yang disimpan di draft.

### Test

`tests/unit/xlsxUpload.test.js`, 19 assertion — membaca sumber: apa yang
diterima input file, field mana yang dikirim, dan label apa yang dilihat user.

`php/tests/test_xlsx_browser.php`, 20 assertion — menyimulasikan yang
sebenarnya dilakukan browser: `readAsDataURL` → ambil bagian setelah koma →
kirim ke server. Membuktikan base64 tidak merusak byte, dan file `.xlsx` yang
benar-benar dibuat Excel (sel kosong dihapus, angka ditulis `<v>`) tetap
terbaca setelah melewati base64.

Node 230/230, PHP 835/835 dari 12 suite.

### Dua skenario test yang saya tulis salah

Keduanya menolak perilaku yang **benar**, jadi hampir membetulkan kode yang
tidak salah:

1. Nomor ditaruh di kolom B padahal kolom A = `nomor`, jadi server menjawab
   "nomor tidak valid" — dan itu memang jawaban yang benar.
2. Baris dengan kolom `pesan` kosong ditolak dengan "pesan kosong" — juga
   benar. Yang saya maksud adalah sel kosong di tengah **tidak boleh
   menggeser kolom**, jadi skenarionya diganti: kolom `catatan` yang kosong,
   sementara kolom `tanggal` benar-benar kosong dan waktunya diambil dari
   "Tanggal Mulai" — alur yang sah dan harus tetap valid.

Kalau kedua skenario dibiarkan, test akan mengunci perilaku yang salah.

### Dua test lama yang harus diperbarui, bukan dihapus

`jadwalPage.test.js` mengunci `accept: '.csv` — masih benar sebagai penjaga
jalur cadangan, tapi tidak lagi Capture `.xlsx`. Sekarang memeriksa keduanya.

`riwayatChat.test.js` mengunci nama fungsi `exportCsv`. Nama fungsi memang
berubah mengikuti format file; yang dijaga (cakupan export) tetap sama.

## Template jadwal diunduh sebagai `.xlsx`

`GET /schedules/template.xlsx?with_date=1|0`. Dua versi tetap ada — dengan
kolom tanggal/jam, dan tanpa — dan dialog pilihan di browser **tidak berubah**
sama sekali. Yang berubah hanya file yang diunduh.

`Sheet.template()` dan `Sheet.templateSimple()` di `php/js/core/sheet.js`
**dihapus**. Alasannya bukan soal selera: `.xlsx` itu ZIP berisi XML, dan tidak ada
library ZIP/XML di sisi browser. Template harus dibuat server.

Isi contoh dipindah ke `Schedule::templateRows(bool $withDate)`, supaya format
file bisa berubah tanpa mengubah contoh yang harus dibaca operator. Contohnya
sengaja memuat koma DAN tanda petik, karena pesan WhatsApp memang begitu —
kalau escaping-nya rusak, kolom terbelah saat diimpor dan operator mengira
format template-nya yang salah.

`Api.text()` diganti `Api.blob()`. Response biner harus dipakai apa adanya;
kalau diubah jadi teks di tengah jalan, file rusak dan Excel melaporkan
"format tidak didukung", bukan "file kosong".

### Test template tidak dihapus, tapi pindah tempat

Dua test "template harus bisa diimpor ulang" dihapus dari sisi JS karena
`Sheet.template()` tidak ada lagi. Menjaga standar itu **tidak** berarti
menurunkannya: `test_schedule.php` sekarang memverifikasi
`Schedule::templateRows()` lewat `Schedule::itemsFromXlsx()`, termasuk versi
tanpa tanggal yang butuh `start_at`. Kalau template tidak bisa diimpor ulang,
test itu gagal — sama seperti sebelumnya.

Ditambah test yang memastikan tidak ada sisa fungsi template di `sheet.js`,
supaya tidak ada pemanggil yang masih mengira template dibuat di browser.

### Bom waktu di `test_schedule_http.php` — untuk kedua kalinya

Suite ini gagal lagi setelah tengah malam, dan penyebabnya **berbeda** dari
yang sebelumnya. Kalau sebelumnya masalahnya jam hardcode, kali ini tanggalnya:
`09/10/2026` sudah jadi kemarin.

Dua lokasi yang belum saya tangani: import CSV mentah dan satu baris `rows`.
Keduanya memakai tanggal hardcode di dalam isi file, sementara baris lain
sudah saya ubah ke `time() + N`.

Perbaikannya: `$bulan` sekarang selalu `+2 days`, bukan "hari ini". Tanggal
hari ini terlihat aman karena jamnya masih pagi — tapi suite yang dijalankan
setelah pukul 16:00 akan terseret lagi.

### Penjaga supaya bom ini tidak terulang ketiga kalinya

Ditambah assertion tepat sebelum dispatch: **tidak boleh ada jadwal uji yang
sudah due**. Kalau ada, assertion itu gagal duluan dengan pesan yang menyebut
waktu dan isi barisnya — bukan kegagalan diam-diam yang baru muncul di
assertion lain yang tidak punya hubungannya.

Sudah dibuktikan: memaksa `$bulan` tiga hari ke belakang membuat penjaga
menyala dan menyebut barisnya, sementara pesan lamanya
(`antrean bertambah 1`) tidak memberi petunjuk apa pun.

## Ekspor Riwayat jadi `.xlsx`

`GET /messages/export` sekarang mengirim file Excel, bukan CSV. Header kolom
**tidak berubah** — 14 kolom dengan nama yang sama seperti sebelumnya, jadi
file lama dan baru bisa dibandingkan apples-to-apples.

`MessageRepo::exportCsv()` diganti `exportXlsx()`. Batas 10.000 baris
dipertahankan. BOM UTF-8 yang dulu ditulis manual (`\xEF\xBB\xBF`) dihapus:
BOM itu hanya perlu untuk CSV karena Excel menebak encoding file teks,
sedangkan encoding di dalam `.xlsx` ditentukan oleh header XML-nya.

### Dua lapis test

`test_xlsx.php` (repo, tanpa HTTP) memeriksa **file hasilnya**: benar-benar ZIP,
14 kolom dengan nama yang benar, teks pesan utuh termasuk koma, kutip, `&`, dan
`<`, arah diterjemahkan ke `masuk`/`keluar`, jenis chat ke `grup`/`kontak`,
dan filter device tidak membocorkan pesan device lain.

`test_xlsx_http.php` memeriksa **route-nya**: MIME, nama file, dan supaya
`text/csv` benar-benar hilang dari header.

Pemisahan itu perlu karena mutasi MIME tidak menyentuh isi file sama sekali.
Isi file tetap hijau, hanya `Content-Type` yang salah — dan di browser
gejalanya file `.xlsx` terbuka sebagai teks. Assertion yang salah tempat akan
lolos.

### Test harness harus bisa membaca header

`Http::req()` sekarang mengembalikan kunci `headers` berisi blok header
mentah. Sebelumnya tidak ada, jadi MIME tidak bisa diuji sama sekali.

Menambah kunci baru (bukan mengganti) supaya puluhan suite yang sudah ada
tidak ikut pecah.

### Bug di test yang baru

`Http::jar()` menerima **nama**, bukan path, dan `req()` memanggil
`Http::jar()` sendiri. Suite pertama mengirim `tempnam(...)` sebagai nama jar;
path-nya jadi ganda dan cookie session tidak pernah tersimpan. Gejalanya 401
di setiap request dengan pesan yang tidak menyesatkan.

Suite juga sempat salah mengira kunci penolakan di respons import itu
`rejected_count`; yang dipakai route adalah array `rejected`.

## Import jadwal dari file .xlsx

`POST /schedules/preview` dan `/import` sekarang menerima `file_base64` —
file `.xlsx` yang dikirim browser apa adanya, tanpa parsing di sisi browser.

`Schedule::itemsFromXlsx()` mengikuti `itemsFromCsv()` persis sampai ke
bentuk kembalannya, karena hasilnya langsung dipakai route yang sama. Kalau
bentuknya beda, preview akan melaporkan field yang tidak ada saat import.

### Tanggal dari Excel itu angka, bukan teks

Kolom yang diformat sebagai Tanggal di Excel menyimpan **angka**:
2026-10-10 = 46306, dihitung dari basis 1899-12-30 (bukan 12-31 — Excel punya
lompatan hari di 1900 yang sudah jadi bagian dari format).

Tanpa penanganan ini, angka itu ditolak sebagai "waktu kirim tidak valid". Dan
kalau sampai lolos ke suatu tempat tanpa diperiksa, jauh lebih buruk: jadwalnya
mendarat di tahun 1902, karena angka sekecil itu dibaca sebagai offset hari
yang nyaris nol.

Konversinya sengaja BATAS: `excelSerialToDate()` menolak serial di luar
1..2958465. Tanpa batas atas, `1400` di kolom jam ikut dikira tanggal dan jadi
tahun 2153 — dan operator tidak akan pernah diberi tahu jadwalnya salah hari.

Konversi hanya berlaku untuk nilai yang benar-benar berbentuk serial
(1–6 digit). Nilai lain dibiarkan apa adanya supaya `parseWhen()` yang
menolaknya dengan pesan yang benar.

### Base64 strict

`base64_decode($v, true)` — mode strict. Tanpa itu, input yang rusak jadi byte
acak yang mungkin kebetulan lolos, dan pesan errornya blames file yang
padahal tidak pernah sampai dalam keadaan utuh.

`.xlsx` + `csv`, atau `.xlsx` + `rows`, ditolak 422. Diam-diam mengabaikan
salah satunya lebih buruk daripada menolak.

### Test

`php/tests/test_xlsx_http.php`, 34 assertion, suite baru di `run.php`.
`test_schedule.php` naik dari 235 ke 265 assertion.

Test import `.xlsx` merakit file-nya sendiri dengan `ZipArchive`, karena
`Xlsx::write()` selalu menulis inline string. Kalau tidak, test cuma
membuktikan writer dan reader saling kompatibel — bukan bahwa file dari Excel
bisa dibaca.

Serial Excel dihitung dari tanggal, bukan ditulis tangan. Dua jebakan yang
sudah memakan waktu: `diff()` ikut memperhitungkan jam (selisihnya meleset
satu hari), dan basisnya harus dalam zona waktu yang sama.

### Dua bug di test-nya sendiri

**`test_credentials()` mengembalikan `[username, password]`, bukan array dengan
kunci.** Suite pertama ditulis `$creds['user']`, jadi login terkirim tanpa
password dan semuanya dibalas 401/422 — pesan yang sama sekali tidak
menyebut kredensial.

**`Http::jar()` menerima NAMA, bukan path.** Suite pertama mengirim
`tempnam(...)` sebagai nama jar; `req()` memanggil `Http::jar()` sendiri,
jadi path-nya jadi ganda dan cookie session tidak pernah tersimpan.

Keduanya berujung sama: 401 di setiap request, dan tidak ada jejak ke sebabnya
di pesan mana pun.

## Modul `Xlsx`: tulis dan baca .xlsx tanpa library

Fondasi untuk mengganti CSV dengan Excel. `php/lib/xlsx.php`, 52 assertion,
sudah masuk `tests/run.php`.

`.xlsx` itu ZIP berisi XML. Batas "tanpa Composer" ternyata tidak menghalangi:
`ZipArchive` dan `SimpleXMLElement` sudah ada di XAMPP, dan spike tulis-baca
sebelum modul ini ditulis menghasilkan file 1.709 byte yang isinya kembali
utuh. Yang tetap butuh library hanya membaca `.xlsx` di browser — dan itu
memang tidak dilakukan, file-nya dikirim mentah ke server.

Modul ini sengaja tidak tahu apa itu jadwal, pesan, atau device. Yang
dipanggilnya hanya ZIP dan XML; pemetaan header dan validasi tetap milik
`Schedule`.

### Posisi kolom dibaca dari atribut sel, bukan urutan

Ini keputusan yang menentukan benar-tidaknya seluruh modul. Sel kosong di
tengah **tidak boleh** menggeser kolom setelahnya — kalau iya, nomor HP masuk
ke kolom pesan dan import gagal dengan pesan yang sama sekali tidak menunjuk
masalahnya.

Bentuk XML-nya menentukan: `Xlsx::read` mengambil nomor kolom dari `r="B3"`, bukan
dari urutan `<c>` muncul. Sel kosong tidak punya elemen `<c>` sama sekali,
sehingga urutan tidak pernah bisa menghitung posisi yang benar.

### Bug yang ketahuan karena test, bukan karena review

**`registerXPathNamespace()` tidak diwarisi elemen anak.** Versi pertama
`parseSheet()` mendaftarkan namespace di dokumen root lalu memanggil
`$rowNode->xpath('x:c')` pada tiap baris. Hasilnya array kosong tanpa error, dan
**semua baris hilang** tanpa exception.

Perbaikannya pindah ke `DOMXPath`, yang cukup mendaftarkan namespace sekali di
objeknya sendiri.

### Test yang ternyata tidak bisa membedakan

Assertion round-trip pertama semuanya memakai file dari `Xlsx::write()` — dan
file itu selalu menulis `<c r="A1">` untuk tiap sel termasuk yang kosong,
sehingga urutan kemunculan identik dengan posisi kolom. Membalik `read()` supaya
mengabaikan referensi kolom **tidak** membuat test gagal. Itu bukti test-nya
belum menangkap apa pun.

Excel yang sesungguhnya menghapus sel kosong dari XML. Sekarang test merakit
`.xlsx` sendiri dengan `ZipArchive`, dengan `<c r="C2">` sementara `A2` dan `B2`
tidak ada sama sekali. Setelah itu mutasi yang sama gagal dengan 4 assertion.

### Test yang menyebut "kosong" tapi menguji hal lain

`ZipArchive::addFromString()` menolak ZIP tanpa entry sama sekali, dan
`Xlsx::read()` menolak hasilnya sebelum sempat melempar. Jadi test "sheet kosong
tidak melempar" gagal bukan karena penulisnya salah, tapi karena file yang
dihasilkan bukan ZIP. Perbaikannya: sheet kosong tetap ditulis satu sel kosong.

### Bug terpisah: bom waktu di `test_schedule_http.php`

Suite itu gagal **sebelum** modul ini ada — dibuktikan dengan `git stash`.
Penyebabnya bukan state database: `test_schedule_http.php` menjadwalkan beberapa
baris dengan tanggal hardcode seperti `09/10/2026 14:30`, lalu memanggil
dispatch yang mengambil semua jadwal yang sudah due. Begitu jam 14:30 lewat,
jadwal-jadwal uji ikut ter-claim, statusnya jadi `queued`, dan assertion yang
bergantung pada "masih pending" ikut gagal.

Jadi suite itu punya bom waktu: hijau sepanjang pagi, gagal setelah jamnya
lewat, dan pesannya (`antrean bertambah 1`, `PUT jadwal pending -> 200`) sama
sekali tidak menyebut tanggal.

Semua waktu di suite itu sekarang dihitung dari `time() + N`. Detik juga
dinolkan karena server menyimpan jadwal pada presisi menit — kalau tidak,
`16:58:07` vs `16:58:00` jadi assertion yang selalu gagal tanpa alasan.

## Device Code bisa diedit dari dashboard

Modal Edit Device sekarang punya field **Device Code**.

`'PUT /devices/{id}'` sudah menerima `device_code` sejak awal — memindahkan
`command_queue`, `message_queue`, dan `scheduled_messages` ke kode baru dalam
satu transaksi, plus mengembalikan penanda `code_changed`. Yang tidak ada
adalah **form-nya**: modal cuma berisi Nama, Nomor HP, dan Catatan. Jadi
kemampuan itu ada di server tapi operator tidak pernah bisa menyentuhnya.

Yang ditambahkan:

- Field Device Code di modal Edit Device, diisi kode yang sedang dipakai.
- Peringatan di dalam modal: device code adalah nama folder session di VPS.
- Pesan toast yang menyebut kode lama dan kode baru saat diganti, karena
  antrean ikut berpindah dan itu bukan hal yang terlihat.
- QR dimuat ulang setelah kode diganti, supaya tautan yang sudah dibagikan
  tidak menunjuk kode yang sudah tidak ada.

### Dua aturan yang menjaga form ini tidak merusak device

**`device_code` hanya dikirim kalau berubah.** Kalau selalu dikirim, kode lama
terkirim ulang setiap kali operator hanya ingin mengubah Nama. Server akan
melihatnya sebagai bentrok dengan device itu sendiri, dan operator akan
mengira device-nya yang bermasalah. Kode lama disimpan sebagai atribut
`data-code` di modal supaya bisa dibandingkan.

**Kode kosong ditolak di sisi klien** sebelum request dikirim. Mengirim string
kosong akan melewati validasi format di server (`""` lolos sebagai kode yang
sah) lalu menggagalkan update dengan pesan "Tidak ada field yang diubah" —
pesan yang tidak menjelaskan apa pun.

### Istilah yang diperbaiki

Pesan bentrok `device_code` sebelumnya berbunyi `Device ID "..." sudah dipakai
device lain.` Sekarang `Device code "..." sudah dipakai device lain.`

Setelah kolom ID (angka) dapat UI sendiri, "Device ID" jadi dua arti. Operator
yang mendapat pesan ini akan pergi menebak kolom angka.

### Test

`tests/unit/deviceCodeEdit.test.js`, 12 assertion. Semuanya membaca sumber
(`app.html`, `devices.js`, `routes/devices.php`) karena yang hilang adalah
form — route-nya sudah benar sejak awal, jadi test route saja akan tetap hijau
walaupun field-nya dihapus.

Mutasi yang dilakukan: field `mEdCode` dihapus dari `app.html`, lalu suite
dijalankan. Dua assertion gagal, termasuk assertion utama yang memastikan
field itu ada. Setelah form dikembalikan, suite hijau.

Ada juga assertion yang mengecek tidak ada `id="m..."` yang dipakai dua kali di
`app.html`. Kalau modal Tambah dan modal Edit memakai id yang sama,
`$id('mEdCode')` di halaman Edit bisa mengambil input dari modal yang salah,
dan `device_code` yang terkirim selalu kosong — gejalanya subtle dan sulit
dibacakan dari request yang gagal.

Verifikasi HTTP langsung ke Apache: 15 pemeriksaan hijau, termasuk kode yang
sama tidak dianggap bentrok, kode yang dipakai device lain ditolak 409, dan
device code tidak valid ditolak 422.

## `devices.id` bisa dipindah sendiri

Owner yang pindah ke program baru mendapat `devices.id` yang berbeda, padahal
ia ingin identitas device lama ikut terbawa. Sebelumnya tidak ada cara
memilih nomor: `devices.id` murni `AUTO_INCREMENT`, dan tabel Devices tidak
pernah menampilkan angkanya — cuma `device_code` (string, nama folder session
di VPS). Kedua hal itu sering tertukar, jadi keduanya sekarang dipisah jelas.

- Kolom **ID** baru di tabel Devices, mono, terpisah dari kolom Device.
- Tombol **ID** di baris device untuk memindahkan nomor.
- Field **Device ID (opsional)** di modal Tambah Device.
- `PUT /devices/{id}/device-id` untuk memindahkan device yang sudah ada.
- `POST /devices` menerima `device_id` opsional. Kosong = `AUTO_INCREMENT`
  yang memilih, seperti sebelumnya.

### Dua id yang tidak boleh dicampur

- `devices.id` — kolom `INT`, identitas di database.
- `devices.device_code` — string, nama folder session di VPS.

Yang dipindah di fitur ini hanya `id`. `device_code` punya alur penggantian
sendiri yang sudah ada — dan sekarang juga punya formnya di modal Edit Device
(lihat bagian Device Code di atas).

### Foreign key adalah syarat, bukan detail

`messages.device_id` dan `auto_replies.device_id` menunjuk `devices.id` dengan
aturan default `ON UPDATE RESTRICT`. Artinya `UPDATE devices SET id = 20`
ditolak MySQL dengan error 1451 selama FK masih RESTRICT — endpoint pemindah
id akan selalu gagal.

- `php/install/migration-2026-10-device-id.sql` mengubah keduanya jadi
  `ON UPDATE CASCADE`. `AUTO_INCREMENT` sengaja dibiarkan: device baru tetap
  bisa dibuat tanpa mengisi id, dan id yang diisi manual boleh lebih kecil
  dari counter selama tidak bentrok.
- `schema.sql` untuk instalasi baru sudah memakai aturan yang sama.
- Migration aman diulang: setiap `ALTER` hanya jalan kalau FK-nya belum
  CASCADE.

### Yang ditolak, dan kenapa

- ID yang sudah dipakai device lain → **409**. Update di sini akan menimpa
  device lain *dan* cascade seluruh riwayat ke device itu. Pesannya menyebut
  nomor yang bentrok, bukan cuma "sudah dipakai", supaya operator tidak
  perlu menebak device mana yang menghalangi.
- ID bukan bilangan bulat positif (`0`, `-5`, `3.5`) → **422**.
- ID yang sama dengan id sekarang → **422**, bukan 409: ini kesalahan input,
  bukan bentrok dengan device lain.
- Device yang soft-deleted tetap menempati nomornya, jadi pengecekan id yang
  terpakai tidak memfilter `deleted_at`. Kalau difilter, `INSERT` akan
  bentrok dengan `UNIQUE` key dengan pesan yang tidak jelas.

### Test

`php/tests/test_device_id.php`, 41 assertion, sudah masuk `tests/run.php`.

Mutasi yang dilakukan untuk memastikan test-nya benar-benar bekerja:
`fk_msg_device` dikembalikan ke `ON DELETE SET NULL` (tanpa
`ON UPDATE CASCADE`), lalu suite dijalankan. Hasilnya assertion FK gagal
**dan** `updateId()` lempar `PDOException 1451` — persis error yang akan
diterima di produksi kalau migration tidak dijalankan. Setelah FK dipulihkan
kembali ke CASCADE, suite hijau.

### Bug di test-nya sendiri

Assertion "semua device uji dibersihkan" sempat gagal padahal kodenya benar.
Penyebabnya bukan logika cleanup, tapi sisa baris dari run sebelumnya yang
mati di tengah (run mutasi). Assertion itu sendiri wajar — hanya saja ia
tidak bisa membedakan "cleanup gagal" dari "run lalu lalu gagal".

Solusinya bukan meng-longgarkan assertion, tapi membersihkan sisa `zz_id_*`
di awal suite. Suite sekarang bisa dijalankan dua kali berturut-turut dengan
hasil sama.

### Catatan

Suite integrasi memakai database yang sedang berjalan, bukan database uji
terpisah, karena `TestDb` membaca `config.php`. Konsekuensinya test
`test_device_id.php` butuh FK sudah CASCADE; kalau dijalankan di instalasi
yang migration-nya belum di-import, assertion FK akan gagal dengan pesan
yang memang menjelaskan apa yang harus dilakukan.

## 2026-10-12 - Preset interval WA Schedule di Pengaturan

### Masalah
- Operator ingin "kirim ke nomor-nomor tiap 5 menit". Satu-satunya cara
  adalah mengisi dua field berlabel "Jarak minimum terjadwal (detik)" dan
  "Jarak maksimum terjadwal (detik)" dengan angka 300. Tidak ada apa pun
  di layar yang memberitahu bahwa 300 = 5 menit, jadi operator harus
  menghitung sendiri di kepalanya dan tidak punya cara memeriksa apakah
  angka yang ia ketik sudah benar.
- Setting-nya sendiri sudah ada sejak awal (`SCHEDULE_GAP_MIN_SEC` /
  `SCHEDULE_GAP_MAX_SEC`) dan sudah dibaca form WA Schedule sebagai
  bawaan. Yang hilang adalah cara memakainya tanpa konversi mental.

### Yang berubah
- `php/js/pages/pengaturan.js`
  - `SCHEDULE_PRESET_MENIT = [1, 3, 5, 10, 30]` - daftar dalam MENIT,
    bukan detik, supaya labelnya yang dibaca operator bukan angkanya.
  - `applySchedulePreset(sec)` mengisi minimum DAN maksimum sekaligus
    dari satu nilai. Kalau hanya minimum yang terisi, batas atas tetap
    nilai lama dan hasilnya tetap rentang acak.
  - Tombol preset `chip-btn` di bawah form jarak, dengan
    `data-sec` dihitung `menit * 60`.
  - Peringatan di bawah preset: jeda tetap (min = maks) berbeda dari
    jeda acak, dan preset 1 menit hanya untuk sedikit penerima.
- `php/css/app.css`
  - `.chip-btn` (tombol pill yang bisa diklik) dan `.preset-row` /
    `.preset-label`. Warna diambil dari custom property yang sama dengan
    `.chip`, bukan ditulis ulang per kelas.

### Keputusan
- **Preset, bukan mode "satu field".** Mode satu field ("isi 5 menit")
  terlihat lebih sederhana, tapi ia menyembunyikan nilai yang benar-benar
  dipakai gateway. Dua angka yang sama masih bisa diperiksa operator,
  satu angka tidak bisa.
- **Tidak ikut menyimpan.** Klik preset hanya mengisi field. Operator
  tetap menekan Simpan seperti biasa - kalau preset ikut menyimpan, satu
  klik tidak sengaja bisa menimpa pengaturan yang sudah benar.
- **Preset 1 menit tetap ada**, dengan peringatan. Ia berguna untuk
sedikit penerima; yang berbahaya adalah dipakai diam-diam ke banyak nomor.

### Validasi dengan mutation test
- Baris `max.value = String(sec);` sengaja dihapus dari
  `applySchedulePreset()`. `schedulePreset.test.js` gagal pada 2
  assertion dengan pesan "maksimum HARUS ikut terisi". Baris dipasang
  lagi, 9/9 hijau.

### Test
- `tests/unit/schedulePreset.test.js` (baru, 9 assertion)
- `npm test` 325/325 PASS
- `php tests/run.php` 13 suite LULUS

### Catatan
- Dua koreksi yang saya lakukan sendiri selama pengerjaan: labelnya
  sebenarnya sudah menyebut "(detik)", dan setting-nya sebenarnya sudah
  terhubung ke form. Yang hilang hanya preset dan petunjuk konversinya.

### Bug: halaman Pengaturan gagal total setelah preset ditambahkan

**Gejala:** `Failed to execute 'appendChild' on 'Node': parameter 1 is not
of type 'Node'.` Halaman **Pengaturan** tidak render sama sekali - bukan
hanya preset yang hilang, tapi seluruh isinya.

**Penyebab:** susunan anak di `el()`, bukan salah ketik nama. Baris
preset ditulis dengan `.map()` sebagai satu anak di dalam daftar anak:

```js
el('div', {...}, [
  el('span', ...),
  SCHEDULE_PRESET_MENIT.map(function (menit) { return el('button', ...) })
])
```

`el()` hanya meratakan SATU level:

```js
(Array.isArray(children) ? children : children ? [children] : [])
  .forEach(function (c) {
    node.appendChild(typeof c === 'object' ? c : document.createTextNode(String(c)));
  });
```

Array hasil `.map()` lolos `typeof c === 'object'` dan langsung
diteruskan ke `appendChild()`, yang memang menolak array. Perbaikannya
satu tanda: **spread** (`...SCHEDULE_PRESET_MENIT.map(...)`).

**Kenapa test sebelumnya tidak menangkapnya:** sembilan assertion di
`schedulePreset.test.js` semuanya membaca TEKS file - mencocokkan
deklarasi daftar preset, pola `data-sec`, keberadaan gaya CSS. Semuanya
hijau sementara halamannya tidak bisa dibuka sama sekali. Test statis
membuktikan kodenya TULIS benar, bukan bahwa DOM-nya terbentuk.

**Test baru:** `tests/unit/schedulePresetRender.test.js` (5 assertion).
`el()` asli dimuat dari `core/helpers.js` ke sandbox dengan `document`
palsu yang **melempar TypeError kalau appendChild menerima non-Node** -
meniru perilaku browser. Baris preset dibangun dari kode di
`pengaturan.js` apa adanya, lalu diperiksa:

1. Tidak melempar error Node.
2. Tidak ada array yang masuk `appendChild()`.
3. Jumlah tombol anak langsung = 5, dengan `data-sec` 60/180/300/600/1800.
4. Label tombol menyebut menit.
5. Guard sandbox benar-benar menolak array, null, dan string.

**Validasi dengan mutation test:** tanda `...` dihapus.
`schedulePresetRender.test.js` gagal pada 4 assertion dengan pesan yang
sama persis dengan yang dilihat operator di browser:
`Failed to execute 'appendChild' on 'Node': parameter 1 is not of type
'Node'.` Tanda dipasang lagi, 5/5 hijau.

**Pelajaran yang dicatat:** sebelum commit, verifikasi "halaman benar-benar
bisa dibuka" tidak cukup digantikan oleh assertion yang hanya membaca
kode. Test yang memanggil kodenya sendiri jauh lebih murah daripada
menunggu operator melaporkan halaman rusak - dan pengguna yang hampir
saja melaporkannya.

### Test
- `npm test` 330/330 PASS (naik dari 325)
- `php tests/run.php` 13 suite LULUS

## 2026-10-12 - Ketik manusia: indikator "sedang mengetik" + jeda sebelum kirim

### Masalah
- Ketiga jalur balasan mengirim pesan dengan \`await sock.sendMessage(...)\`
  tepat setelah pesan masuk diproses. Balasan tiba dalam ~80 milidetik.
- Balasan instan adalah sinyal bot paling mencolok yang ada - lebih keras
  daripada jumlah pesan per jam, dan tidak bisa disembunyikan oleh jeda antar
  pesan yang sudah ada di worker (itu jeda antar pesan broadcast, bukan jeda
  sebelum membalas).

### Yang berubah
- \`src/whatsapp/humanTyping.js\` (baru)
  - \`resolveConfig\`, \`pickReactionMs\`, \`pickTypingMs\`, \`sendHumanLike\`,
    \`loadConfig\`.
  - Urutan: jeda reaksi -> \`composing\` -> jeda ketik -> kirim -> \`available\`.
- \`src/whatsapp/handler.js\`
  - \`balasViaHuman()\` membungkus \`sendMessage\` di ketiga jalur: rule manual,
    menu flow, dan AI. Tidak ada \`sock.sendMessage\` langsung yang tersisa.
- \`php/js/pages/pengaturan.js\` - kartu baru **Ketik Manusia** dengan 7 field.
- \`php/lib/settings.php\` - 7 kunci masuk \`Settings::writableKeys\`.
- \`php/install/schema.sql\` - 7 kunci di-seed.

### Keputusan
- **Berlaku untuk semua jalur, bukan AI saja.** Kalau hanya AI yang memakai,
  rule manual dan menu - yang justru paling sering dikirim - tetap instan.
  Perbedaan kecepatan antar jalur lebih mencurigakan daripada semuanya
  konsisten.
- **Kecepatan ketik mengikuti panjang balasan** (40-70 ms per karakter),
  bukan angka tetap. Balasan 300 karakter yang terkirim dalam 1 detik sama
  saja terlihat seperti bot.
- **Plafon 25 detik.** WhatsApp menghapus indikator composing sekitar itu.
  Setelahnya jeda panjang terlihat tanpa indikator, dan justru lebih
  mencurigakan.
- **Kegagalan presence tidak boleh menggagalkan pengiriman.** Presence tidak
  didukung untuk chat \`@lid\` dan sebagian grup; operator tidak boleh
  kehilangan balasan hanya karena indikatornya tidak bisa ditampilkan.
- **Cache settings 60 detik.** Tanpa cache, setiap pesan masuk memanggil
  \`/settings\` ke api.php. Hasil GAGAL sengaja tidak di-cache, supaya
  pemulihannya terjadi di pesan berikutnya, bukan setelah 60 detik diam.
- **Default aktif.** Kalau modul gagal total, perilaku lama (balasan instan)
  yang muncul - dan itu justru yang tidak diinginkan.

### Catatan jujur soal "anti ban"
Yang benar-benar menurunkan risiko adalah **jeda sebelum kirim**. Indikator
"sedang mengetik" hanya dilihat lawan bicara di layarnya; tidak ada yang
dikirim ke server WhatsApp untuk keperluan itu. Modul ini mengurangi satu
sinyal bot yang paling keras, bukan menghilangkannya.

### Validasi dengan mutation test
- M1 kartu tidak masuk daftar render -> gagal 1 assertion
- M2 \`btnSaveHumanTyping\` tidak ada di daftar \`need\` -> gagal 1 assertion
- M3 satu kunci tidak dikirim saat simpan -> gagal 1 assertion
- M4 batas bawah simpan 1 (switch tidak bisa dimatikan) -> gagal 1 assertion
- Keempatnya dikembalikan, 9/9 hijau

### Test
- \`tests/unit/humanTyping.test.js\` (baru, 14 assertion) - menjalankan
  \`sendHumanLike\` sungguhan dengan socket palsu dan sleep palsu
- \`tests/unit/humanTypingDashboard.test.js\` (baru, 9 assertion) - kontrak
  antara Node, dashboard, dan schema
- \`tests/unit/handlerAiFlow.test.js\` - \`fakeGateway\` dapat
  \`getAllSettings\` yang mematikan ketik-manusia + penjaga durasi
- \`npm test\` 354/354 PASS
- \`php tests/run.php\` 13 suite LULUS

### Regresi yang sempat muncul tanpa terdeteksi
Menyambungkan handler ke jeda nyata membuat \`handlerAiFlow.test.js\` berjalan
**24,9 detik** dengan semua assertion hijau. Lambatnya tidak muncul di
test mana pun - hanya di \`duration_ms\`, yang tidak pernah dibaca.

Diperbaiki dengan \`getAllSettings()` yang mengembalikan \`HUMAN_TYPING: '0'\`
di fakeGateway, plus test penjaga yang mengukur satu balasan dan menuntut
di bawah 1 detik. Sekarang suite itu 0,3 detik.

Pelajaran: \`sleep` yang tidak disuntik ke test akan menjadi biaya diam
yang tidak terlihat. Modul yang menambah waktu harus selalu punya
\`deps.sleep\` yang bisa dipalsukan.

## 2026-10-12 - Fix: preset WA Schedule tidak mengubah apa-apa saat diklik

### Gejala
Operator melaporkan: "Preset menit untuk wa schedule di pengaturan,
masih bug kalo di pencet presetnya tidak mengubah apa apa."

### Penyebab 1 (akar sebenarnya)
\`applySchedulePreset()\` dideklarasikan DI DALAM \`PagePengaturan.render()\`,
padahal dipanggil dari \`wirePengaturan()\` yang berada di level modul.

Saat preset diklik, browser melempar:

    ReferenceError: applySchedulePreset is not defined

Karena listener-nya sudah terpasang, kliknya terlihat berhasil tanpa error
yang terlihat - padahal tidak ada yang terjadi. Persis gejala yang
dilaporkan: "tidak mengubah apa-apa".

Yang membuat ini lolos commit sebelumnya: \`schedulePreset.test.js\`
memanggil \`applySchedulePreset\` dengan cara mengekstrak fungsi itu
langsung dari teks file. Fungsi diekstrak sebagai kode mandiri, jadi
PENEMPATANNYA sama sekali tidak ikut diuji. Semua assertion hijau sementara
halaman benar-benar tidak bisa memakai fiturnya sendiri.

**Perbaikan:** blok \`SCHEDULE_PRESET_MENIT\` dan
\`applySchedulePreset()\` dipindahkan ke level modul, dengan komentar
yang menjelaskan kenapa tidak boleh ditaruh di dalam \`render()\`.

### Penyebab 2 (baru ketahuan saat Investigasi)
\`wirePengaturan()\` dijaga flag \`_wired\` supaya hanya jalan sekali:

    if (!PagePengaturan._wired) { wirePengaturan(); PagePengaturan._wired = true; }

Router memanggil \`page.render()\` pada SETIAP navigasi lalu mengganti isi
outlet dengan node baru. Semua tombol dibangun ulang setiap kali halaman
dibuka, jadi listener yang terpasang menunjuk ke element dari kunjungan
pertama yang sudah lepas dari DOM. Efeknya: setelah pindah halaman sekali,
SEMUA tombol Simpan di halaman ini mati - bukan cuma preset.

Tombol Simpan Kunci Gemini tetap berfungsi karena memakai \`onclick:\`
di dalam \`el()\`, yang menempel ke element-nya sendiri. Perilaku campuran seperti itu membuat gejalanya jauh lebih membingungkan.

**Perbaikan:** \`wirePengaturan()\` dipanggil dari \`mount()\`, yang
dipanggil router SETELAH node masuk DOM. Flag \`_wired\` dihapus.

**Kenapa \`devices.js\` tidak kena** dan boleh tetap memakai flag:
\`wireDeviceModals()\` menambai modal yang ada di \`app.html\`, DI LUAR node
halaman. Element itu tidak pernah dibangun ulang, jadi wiring sekali
memang benar di sana.

### Test
\`tests/unit/pengaturanWiring.test.js\` (baru, 5 assertion). Bukan test
statis: halaman \`pengaturan.js\` dijalankan di sandbox \`vm\` dengan
\`$id()\`/\`$all()\` yang mengembalikan element BARU setiap dipanggil -
persis meniru router yang membangun ulang DOM. Yang diperiksa:

1. Tombol preset punya listener di setiap kunjungan halaman.
2. Semua tombol Simpan punya listener di kunjungan kedua.
3. Tidak ada listener ganda pada satu element.
4. Klik preset mengisi kedua field jarak (menangkap ReferenceError di atas).
5. \`wirePengaturan()\` dipanggil dari \`mount()\`, tanpa flag sekali-saat.

### Validasi dengan mutation test
- M1 blok preset dikembalikan ke dalam \`render()\` -> 1 assertion gagal
  (klik preset mengisi kedua field)
- M2 flag \`_wired\` dipulihkan -> 4 assertion gagal
- Keduanya dikembalikan, 5/5 hijau

### Pelajaran
Dua test yang saya tulis untuk preset ini semuanya membaca TEKS file atau
mengekstrak kode, tidak satu pun MENJALANKAN halaman. Kesalahan penempatan
fungsi - bug yang paling mungkin terjadi dan paling mungkin lolos - tidak
bisa dilihat oleh test yang tidak mengeksekusi halaman.

Test ketiga harus menjalankan halaman sungguhan sejak awal.

## 2026-10-12 - Template pesan dipakai di WA Schedule

### Masalah
- \`Api.templatePicker()\` dan \`GET /api/v1/templates/picker\` sudah ada
  sejak awal, tapi TIDAK ADA satu pun halaman yang memanggilnya. Daftar
  template tidak pernah muncul di mana pun - bukan di WA Schedule, bukan di
  Kirim.
- \`itemFromRow()\` sudah menerima \`defaults['message']\` untuk baris yang
  pesannya kosong, tapi tidak ada cara mengisinya dari UI. Jalur pembawaan
  pesan tanpa kolom PESAN sudah ada di server dan tidak pernah terpakai.

### Yang berubah
- \`php/routes/schedule.php\`
  - Import/preview menerima \`template_id\`,diselesaikan di SERVER.
  - Template nonaktif ditolak; template dengan placeholder ditolak dengan
    pesan yang menyebut nama placeholdernya.
  - \`template_id\` masuk whitelist \`rejectUnknown\` di dua endpoint.
- \`php/lib/schedule.php\`
  - \`missingColumns()\` punya argumen ketiga \`$requireMessage\`.
  - \`needsMessageColumn()\`: kolom PESAN tidak wajib kalau ada pesan bawaan.
  - Tiga call site (xlsx, csv, rows) ikut aturan yang sama.
- \`php/js/core/sheet.js\` - \`toRows(raw, {requireMessage})\`
- \`php/js/pages/jadwal.js\`
  - Dropdown **Pesan (opsional)** diisi dari \`Api.templatePicker()\`
  - \`template_id\` dikirim di kedua jalur (.xlsx dan tempel)
  - Help text menyebut aturan placeholder

### Keputusan
- **Template diselesaikan di server.** Endpoint picker sengaja hanya
  mengirim id + nama, supaya daftar template tidak mengunduh seluruh isi
  pesan milik semua user ke browser. Kalau dropdown ini mengambil body dari
  sisi client, keputusan itu jadi tidak ada artinya.
- **Baris yang sudah punya pesan TIDAK ditimpa template.** Mengganti
  template diam-diam menimpa pesan yang sudah diketik per nomor di Excel
  adalah cara paling cepat membuat operator salah kirim broadcast. Baris
  kosong yang dapat template.
- **Template ber-placeholder DITOLAK, bukan diisi kosong.** Broadcast ke
  banyak nomor tidak punya data per penerima. Mengisi placeholder dengan
  kosong menghasilkan kalimat rusak ("Promo:  Special"), dan mengirim
  \`{promo}\` mentah lebih buruk lagi - pelanggan membaca kurung kurawal.
  Menolak lebih jujur daripada menebak.
- **Kolom NOMOR tetap wajib.** Relaxation hanya untuk kolom PESAN; kalau
  nomor ikut jadi opsional, file yang isinya cuma tanggal lolos ke server
  lalu ditolak di sana dengan pesan yang jauh lebih membingungkan.

### Test
- \`php/tests/test_schedule.php\` +10 assertion
- \`php/tests/test_schedule_http.php\` +14 assertion (buat template, import
  dengan dan tanpa kolom pesan, campuran, template ngawur, placeholder,
  dan cleanup)
- \`tests/unit/scheduleTemplate.test.js\` baru (7 assertion), menjalankan
  \`Sheet.toRows\` sungguhan lewat sandbox vm
- \`npm test\` 366/366 PASS
- \`php tests/run.php\` 13 suite LULUS

### Validasi dengan mutation test
- M1 \`template_id\` tidak dikirim di jalur .xlsx -> 1 assertion gagal
- M2 kolom nomor ikut dilonggarkan saat `requireMessage:false\` -> 1 gagal
- M3 kolom pesan tetap wajib walau ada pesan bawaan (PHP) -> 8 gagal
- Ketiganya dikembalikan, semua hijau

### Bug: WA Schedule gagal render - "templates.map is not a function"

**Gejala:** \`(templates || []).map is not a function\`. Halaman WA Schedule
tidak muncul sama sekali.

**Penyebab:** endpoint \`/templates/picker\` membalas
\`{success, data:{items:[...]}}\`. \`Api.request()\` hanya membongkar
envelope sampai \`data\`, jadi yang sampai ke halaman adalah
**objek** \`{items: [...]}\` - bukan array. Menulis
\`(templates || []).map(...)\` memanggil \`.map()\` pada objek, dan
itu langsung melempar.

Yang membuatnya tidak ketahuan: \`|| []\` terlihat seperti penjaga
keamanan, padahal justru menipu - nilainya truthy, jadi penjaganya tidak
aktif dan error terjadi di baris berikutnya.

**Perbaikan:** \`templateOptions()\` di jadwal.js menormalkan bentuk
respons (objek \`{items}\`, array polos, null, atau bentuk rusak) sebelum
dipetakan. Entri tanpa id dilewati, bukan dibuatkan option ber-value
\`"undefined"\` - nilai itu akan terkirim ke server sebagai id template
dan ditolak dengan pesan yang tidak menjelaskan apa pun.

### Test
\`tests/unit/scheduleTemplate.test.js\` +3 assertion yang MENJALANKAN
\`templateOptions()\`:

1. Bentuk resmi \`{items:[...]}\` menghasilkan opsi bawaan + N template.
2. Enam bentuk respons lain (array, null, undefined, \`{}\`, string,
   \`{items:'ngawur'}\`) tetap menghasilkan opsi bawaan - bentuk respons
   akan berubah suatu saat, dan tidak boleh menjatuhkan halaman.
3. Entri tanpa id tidak menghasilkan \`value="undefined"\`.

### Validasi dengan mutation test
- M1 \`payload.items\` tidak dibaca (bug aslinya) -> 2 assertion gagal
- M2 entri tanpa id tidak dilewati -> 1 assertion gagal
- Keduanya dikembalikan, 10/10 hijau

### Pelajaran
Ini bug keempat berturut-turut yang lolos dari test. Bedanya dengan yang
lalu: test kali ini MEMANG MENJALANKAN kodenya dengan \`el()\` palsu,
bukan hanya membaca teks file. Assertion \`Api.templatePicker()\` ada di
commit sebelumnya sudah hijau selama ini karena hanya membuktikan
endpoint-nya dipanggil - bukan bentuk apa yang dikembalikannya.

Bentuk respons adalah kontrak, dan kontrak itu harus diuji, bukan
diasumsikan.

## 2026-10-12 - WA Schedule: mode input terpisah + picker tanggal dan jam

### Permintaan
1. "buat terpisah ... bisa menggunakan file dan kita juga bisa mengisi
   manual" - dua sumber input ditumpuk dalam satu form.
2. "untuk tanggal mulai kasih pilihan yang biasa, jadi kita tinggal pilih
   tanggal berapa, bulan apa, dan jam berapa" - sebelumnya satu field teks
   dengan placeholder "09/10/2026 14:30".

### Yang berubah
- \`php/js/pages/jadwal.js\`
  - Mode **Upload File** / **Isi Manual** dengan wadah terpisah.
    Berpindah mode mengosongkan SUMBER YANG DITINGGALI - bukan yang baru
    dipilih, supaya pekerjaan yang sedang diketik tidak ikut terhapus.
  - \`schedStartDate\` (\`type=date\`) + \`schedStartTime\`
    (\`type=time\`) menggantikan field teks, plus tombol **Sekarang**.
  - \`gabungTanggalMulai()\`, \`isiTanggalMulaiSekarang(now)\`
  - \`setInputMode(mode, hal)\` disinkronkan dari \`mount()\`
  - \`hasDateCol\` memakai \`!= null\`, bukan \`!== null\`
- \`php/css/app.css\` - \`.seg\` / \`.seg-btn\` / \`.seg-btn.is-active\`

### Keputusan
- **Native \`<input type=date>\` dan \`type=time\`**, bukan komponen kalender
  sendiri. Repo ini sudah memakainya di Riwayat dan WA Bot, jadi tidak ada
  gaya baru. Konsekuensinya: teks "besok 09:00" yang dulu diterima
  \`strtotime()\` tidak bisa diketik lagi - tapi justru inilah yang diminta,
  dan picker tidak bisa salah ketik format.
- **Tanggal saja dianggap belum diisi.** \`strtotime('2026-10-14')\` memakai
  jam SEKARANG, jadi jadwal bisa terkirim hari ini saat operator mengira
  belum diisi berarti "nanti".
- **Tombol Sekarang memakai komponen waktu lokal**, bukan \`toISOString()\`
  yang selalu UTC - di WIB hasilnya bisa tertanggal sehari lebih awal dari
  yang terlihat di layar operator.
- **Berkas yang ditinggali dibuang, yang baru dipilih dipertahankan.**
  Menghapus textarea saat operator baru berpindah ke mode Manual berarti
  memdestroy pekerjaan yang sedang diketik.
- **Judul kartu tidak lagi menyebut "Wajib: nomor, pesan"** - itu tidak lagi
  selalu benar begitu template dipilih.

### Test
\`tests/unit/jadwalInputMode.test.js\` (baru, 9 assertion) yang
MENJALANKAN \`jadwal.js\` di sandbox \`vm\`, merender, lalu menekan
tombolnya.

Test ini langsung menangkap satu bug yang saya buat sendiri: \`inputMode\`
semula ditulis sebagai \`PageJadwal.inputMode = 'file'\` di baris top-level
SEBELUM \`const PageJadwal\` ada - ReferenceError, halaman mati total.
Kelas bug yang sama seperti \`applySchedulePreset\` dulu.

Assertion tambahan yang lahir dari kejujuran test:
- \`M3\` (ubah ke \`toISOString()\`)awalnya LULUS, karena jam 23:40 lokal
  di UTC+7 jatuh di tanggal yang sama dalam UTC. Mutasinya tidak
  terdeteksi di jam mesin. Ditambahkan assertion terpisah yang memeriksa
  fungsi tidak memakai \`toISOString()\`, tanpa bergantung zona waktu.
- **Nama icon salah tidak pernah ketahuan.** `icon()\` mengembalikan
  \`ICONS[name] || ''\` - icon yang tidak ada menghasilkan `<svg>\` kosong
  tanpa error. `icon('upload')\` dan `icon('clock')\` tidak ada; keduanya
  diganti `schedule\` (yang memang gambar jam) dan tanpa ikon. Test
  sekarang memeriksa SETIUP nama icon yang dipakai halaman ini benar-benar
  ada di ICONS.

### Validasi dengan mutation test
- M1 sumber yang ditinggali tidak dikosongkan -> 1 assertion gagal
- M2 tanggal saja dianggap cukup -> 1 assertion gagal
- M3 jam pakai \`toISOString()\` (UTC) -> 1 assertion gagal
- M4 input tanggal bukan \`type=date\` -> 1 assertion gagal
- Keempatnya dikembalikan, 9/9 hijau

### Test yang diperbaiki (bukan regresi)
\`test_template_http.php\` gagal dengan "sisa template uji dibersihkan
(tinggal 2 template)". itu BUKAN dari perubahan hari ini: di database
hanya ada \`Salam Pembuka\` dan \`Pengetesan\`, sementara \`Promo Harian\`
dan \`Pengingat Bayar\` sudah tidak ada -ada yang menghapus lewat halaman
Template Pesan saat sesi ini berjalan.

Assertion lamanya \`COUNT(*) >= 3\` mengasumsikan tiga contoh bawaan selalu
ada, jadi suite ini akan gagal setiap kali operator mengelola template
sendiri - yaitu penggunaan normal fitur itu. Sekarang yang diperiksa
adalah benar-benar niatnya: tidak ada baris yang cocok dengan pola
nama milik suite ini. Pola template milik operator tetap boleh ada.

### Test
- \`npm test\` 378/378 PASS
- \`php tests/run.php\` 13 suite LULUS

## 2026-10-12 - Tanggal mulai WA Schedule jadi lima dropdown

### Permintaan
"untuk tanggal, bulan, waktu dan tahun jadikan ada dropdownnya biar enak,
jadi tanpa ngetik ngetik lagi" - sebelumnya satu field teks.

### Yang berubah
- \`php/js/pages/jadwal.js\`
  - Lima dropdown: \`schedDay\`, \`schedMonth\`, \`schedYear\`,
    \`schedHour\`, \`schedMinute\`
  - \`BULAN_NAMA\` - 12 nama bulan Bahasa Indonesia, bukan angka
  - \`hariDalamBulan(tahun, bulan)\`
  - \`duaDigit(n)\`, \`opsiAngka(dari, sampai, pad)\`
  - \`sesuaikanHariDalamBulan()\` - dipanggil setiap bulan/tahun berubah
  - Tombol **Sekarang** mengisi kelima dropdown
- \`tests/unit/jadwalInputMode.test.js\` 9 -> 18 assertion

### Keputusan
- **Bulan pakai nama, bukan angka.** "10" ambigu - Oktober atau November
  tergantung localize browser.
- **Dropdown hari menyusut mengikuti bulan dan tahun.** Kalau daftarnya
  dibuat sekali saat render, operator bisa memilih 31 lalu|Februari, dan
  yang terkirim bukan tanggal yang diklik.
- **Hari terpilih dijepit, bukan dibuang.** Pindah dari Oktober (pilih 31)
  ke Februari harus membuat hari jadi 28, bukan meninggalkan select
  menunjuk opsi yang tidak ada - browser menampilkannya kosong, jadi
  tanggal hilang diam-diam.
- **Hari yang masih sah dipertahankan.** Memilih bulan lain tidak boleh
  menghapus tanggal yang sudah diketik.
- **Tahun kabisat lengkap.** Habis dibagi 4 TAPI habis dibagi 100 harus
  dibagi 400. 1900 dan 2100 bukan kabisat; 2000 adalah. Test menjaga ketiganya
  karena aturan sesederhana \`% 4 === 0\` terlihat benar dan diam-diam salah
  untuk tiga tahun dalam setiap empat abad.
- **Hari, bulan, tahun ditampilkan natural** ("1", "10"); padding dilakukan
  di \`gabungTanggalMulai()\`, bukan di daftar opsi. Jam dan menit tetap
  dua digit - "00" lebih enak dibaca daripada "0".

### Kenapa testnya diperluas
Mutation "daftar hari tidak menyesuaikan bulan" awalnya LULUS, padahal itu
persis masalah yang paling mungkin dikeluhkan operator. Penyebabnya test hanya
menguji \`hariDalamBulan()\` benar - bukan bahwa hasilnya benar-benar
dipakai untuk membangun ulang daftar. Ditiga test tambahan yang menjalankan
dropdown-nya benar-benar berubah.

Test lain yang lahir dari kejujuran: \`replaceChildren()\` di sandbox
mengabaikan argumennya, jadi test apa pun yang memakainya melihat daftar
kosong. Itu test yang lulus untuk alasan salah, bukan karena kodenya benar.

### Validasi dengan mutation test
- M1 validasi tanggal di bulannya dihapus -> 2 assertion gagal
- M2 aturan kabisat disederhanakan jadi %4 -> 1 assertion gagal
- M3 \`duaDigit()\` dihapus -> 3 assertion gagal
- M4 salah satu dropdown kosong tetap dianggap sah -> 1 assertion gagal
- M5 daftar hari tidak menyesuaikan bulan -> 1 assertion gagal
- M6 tombol Sekarang tidak mengisi hari -> 1 assertion gagal
- Keenamnya dikembalikan, 18/18 hijau

### Test
- \`npm test\` 387/387 PASS
- \`php tests/run.php\` 13 suite LULUS

## 2026-10-12 - Kembali ke picker kalender, dengan ikon yang selalu terlihat

### Klarifikasi permintaan
Gambar yang dikirim operator memperlihatkan **kalender sungguhan** yang
terbuka dari input tanggal, dan **pemilih jam**. Jadi yang diminta bukan
lima dropdown angka - tapi \`<input type=date>\` dan \`<input type=time>\`
dengan ikon kalender dan jam.

Lima dropdown yang dibuat di commit sebelumnya (\`6a56202\`) karena itu
dibatalkan, termasuk \`BULAN_NAMA\`, \`opsiAngka()\`,
\`sesuaikanHariDalamBulan()\`, dan \`schedDay\`/\`schedMonth\`/\`schedYear\`/
\`schedHour\`/\`schedMinute\`.

### Yang berubah
- \`php/js/core/helpers.js\` - dua icon baru: \`calendar\`, \`clock\`
- \`php/js/pages/jadwal.js\`
  - \`pickerField(namaIcon, tipe, id, label)\` - input + ikon + label
  - \`gabungTanggalMulai()\` membaca \`schedStartDate\` + \`schedStartTime\`
    dan memvalidasi format TANGGAL dan JAM
  - \`isiTanggalMulaiSekarang(now)\` mengisi kedua picker
- \`php/css/app.css\` - \`.picker-field\`, \`.picker-icon\`, \`.picker-hint\`

### Keputusan
- **Ikon dibuat terlihat, bukan mengandalkan penanda bawaan browser.**
  Penanda \`::-webkit-calendar-picker-indicator\` hanya muncul saat hover
  atau fokus, jadi banyak operator mengira field itu teks biasa yang harus
  diketik - lalu mengetik format yang salah.
- **Penanda bawaan browser TIDAK disembunyikan.** Dia justru pintasan
  tercepat untuk memilih tanggal. Test menjaga aturan ini karena
  \`display: none\` di sana akan membuat operator harus klik dua kali.
- **Validasi formatditambah.** Dua digit saja tidak cukup: "99:99" lolos
  pola \`HH:MM\` tapi tidak pernah ada, dan import ditolak dengan "tanggal
  mulai tidak valid" yang tidak menjelaskan apa pun. Sekarang jam dan
  menit punya batas 23 dan 59.
- **Validasi tanggal per-bulan tetap ada.** Browser tidak pernah
  menghasilkan tanggal yang tidak ada lewat \`type=date\`, tapi aturan
  kabisat yang benar tetap dijaga test (1900 dan 2100 bukan kabisat,
  2000 adalah) sebagai pengaman bila format datang dari sumber lain.

### Test
\`tests/unit/jadwalInputMode.test.js\` disesuaikan: 18 -> 14 assertion.
Empat test khusus dropdown dihapus, lima ditambahkan:

1. \`type=date\` dan \`type=time\` benar-benar dipakai.
2. Ada \`.picker-field\` dengan ikon untuk tanggal dan jam.
3. \`calendar\` dan \`clock\` ada di ICONS (nama salah menghasilkan
   \`<svg>\` kosong tanpa error).
4. Penanda kalender bawaan browser tidak di-\`display: none\`.
5. Lima pasangan tanggal/jam salah format semuanya ditolak.

### Validasi dengan mutation test
- M1 ikon picker tidak dirender -> 1 assertion gagal
- M2 validasi jam dihapus (99:99 lolos) -> 1 assertion gagal
- M3 validasi tanggal per-bulan dihapus -> 1 assertion gagal
- M4 tanggal kosong tidak diperiksa -> **LULUS**, dan itu memang benar:
  kedua jalur mengembalikan \`''\` (regex HH:MM sudah menolak string
  kosong), jadi mutasinya setara dan bukan celah nyata
- M5 tombol Sekarang pakai \`toISOString()\` -> 1 assertion gagal
- M6 penanda kalender disembunyikan di CSS -> 1 assertion gagal

### Test
- \`npm test\` 383/383 PASS
- \`php tests/run.php\` 13 suite LULUS

## 2026-11-02 - Test AI stabil; pagination detail blast dan cari LIST RULE di server

### Yang berubah
- `tests/unit/handlerAiFlow.test.js` - assertion waktu nyata (`Date.now() < 1000`)
  diganti pemeriksaan penyebabnya: `humanTyping.loadConfig(gw).enabled` harus
  `false`. Alasan: assertion waktu gagal kalau mesin sedang sibuk, dan suite ini
  jalan paralel dengan file lain di `npm test`.
- `php/lib/repository.php` (`BotRuleList`) - `filter()` menyaring rule di server
  dengan aturan yang sama dengan `filterRuleRows()` di browser. `paginate()`
  dan `page($limit, $offset, $q)` memakai total hasil cari, bukan semua rule.
- `php/routes/replies.php` - `GET /api/v1/bot/rules` menerima `q`.
- `php/js/pages/bot.js` - kotak cari LIST RULE dikirim ke server (ditunda 300 ms,
  kembali ke halaman pertama). Rule di halaman lain sekarang ikut tercari.
- `php/js/pages/blast.js` - detail kampanye memuat nomor per halaman (20, bisa
  diganti) dengan pager. Sebelumnya `limit: 200` memotong kampanye besar tanpa
  peringatan. Jumlah "membalas" diambil dari server, bukan dihitung dari halaman
  yang tampil.

### Validasi dengan mutation test
- M1 `handlerAiFlow`: `HUMAN_TYPING` dinyalakan di fakeGateway -> test gagal dengan
  pesan "HUMAN_TYPING di fakeGateway harus 0" (dijalankan, lalu dikembalikan)
- M2 `BotRuleList::page()` mengabaikan `$q` -> 2 assertion gagal di
  `test_bot_rule_list.php` (dijalankan, lalu dikembalikan)
- Mutasi di `blast.js` dan `bot.js` belum dijalankan; test untuk keduanya
  berbasis pemeriksaan teks sumber.

### Flaky `handlerAiFlow`
Tidak berhasil direproduksi: 5 run serial, 3 run `npm test` penuh, dan 10 run
paralel, semuanya hijau. Perbaikan di atas dipilih karena assertion waktu adalah
satu-satunya yang bergantung pada beban mesin. Ini perbaikan berdasarkan analisis,
belum terbukti menghentikan kegagalan.

### Test
- `npm test`: 515/515 PASS
- `php tests/run.php`: SEMUA SUITE LULUS (0 skip; salinan XAMPP sudah diperbarui)

## 2026-11-02 - Mutation test untuk perubahan JS Blast dan Bot

Mutation test untuk `blast.js` dan `bot.js` (sebelumnya belum dijalankan).
Setiap mutasi diterapkan ke salinan kerja, test relevan dijalankan, lalu file
dikembalikan dan diverifikasi identik dengan cadangan.

### Hasil awal: 4 dari 9 tertangkap
Lolos: M4 (id pager diganti mirip), M6-M9 (pemeriksaan teks di seluruh file,
bukan di fungsi yang relevan).

### Setelah test diperkuat: 9 dari 9 tertangkap
- M1 detail blast kembali `limit: 200`
- M2 jumlah membalas tanpa `status: 'replied'`
- M3 jumlah membalas dihitung dari halaman aktif
- M4 id pager diganti `blastDetailPagerX`
- M5 `rulePaging` tanpa `q`
- M6 `q` tidak dari kotak cari
- M7 ganti kata cari tanpa reset ke halaman 1
- M8 kotak cari kembali memasang `renderRuleList`
- M9 daftar dari server disaring ulang di browser

### Test
- `tests/unit/botRuleSource.test.js`: tiga test baru, dibatasi ke isi fungsi
  `onRuleSearch` dan `openRuleList`
- `tests/unit/blastDetailLive.test.js`: satu test baru untuk id pager yang tepat
- `npm test`: lihat hasil di bagian verifikasi commit

## 2026-11-02 - Kontras tema: danger mode gelap diperbaiki, dijaga test

Audit kontras WCAG AA (4.5:1) untuk token di `php/css/app.css`, light dan dark.
Hampir semua token sudah lulus. Satu pasangan gagal:

- `--danger` mode gelap `#EF4444` di kartu `#1B2336` = 4.16:1 -> `#F87171`
  (5.66:1 di kartu, 6.45:1 di latar)

Test baru `tests/unit/themeContrast.test.js` membaca token langsung dari
`app.css` dan memeriksa 13 pasangan teks/komponen di kedua mode.

### Validasi dengan mutation test
- M1 `--danger` mode gelap dikembalikan ke `#EF4444` -> 2 test gagal (dijalankan,
  lalu file dipulihkan dan diverifikasi identik)

### Catatan audit
- Token warna dan font sudah mengikuti palet dari design-system (Fira Sans/Code).
  Tidak ada perubahan palet lain.
- Fokus pada `.date-filter` sudah diberi cincin lewat `:focus-within`.
- `prefers-reduced-motion` sudah ada sebagai aturan global (`app.css`).

### Test
- `npm test`: 522/522 PASS
- `php tests/run.php`: SEMUA SUITE LULUS

## 2026-11-03 - Bot Auto Reply hanya membalas lewat rule

Gejala: bot membalas padahal tidak ada rule yang dibuat, dan rule yang
dinonaktifkan tetap dipakai.

Penyebab, ada tiga:
- **Menu bawaan** (`menuFlow.js`) membalas `halo`, `menu`, `0`, dan `kembali`
  dengan teks hardcoded, tanpa rule. Sesudah sesi menu aktif, pesan apa pun
  dibalas "Pilihan tidak valid", sehingga rule manual tidak sempat dicek.
- **Migrasi otomatis di `AiRuleRepo::ensureTable()`** menyalin setiap baris
  `ai_bots` yang punya instruksi menjadi rule aktif di setiap request pertama
  per proses. Baris lama dari jalur PUT yang sudah tidak berlaku jadi hidup lagi.
- **Endpoint `PUT /devices/{id}/ai-bot`** menulis `ai_enabled` dan
  `ai_instruction` langsung ke `ai_bots`, melewati `ai_rules`. Tidak ada UI
  yang memakainya lagi (kartu Konfigurasi AI sudah dihapus).

### Yang berubah
- `src/whatsapp/handler.js` - langkah menu flow dan `replyWithMenu` dihapus.
  `src/whatsapp/menuFlow.js` dan `tests/unit/menuFlow.test.js` dihapus.
- `php/routes/gateway.php` - `GET /gateway/ai-bot/{code}` membaca instruksi
  dari `ai_rules` (rule aktif). Tanpa rule aktif, `reason` = `disabled`.
  `ai_bots.ai_enabled` tidak lagi dibaca.
- `php/lib/repository.php` - migrasi `ai_bots -> ai_rules` di `ensureTable()`
  dihapus. `AiRuleRepo::activeInstruction()` ditambahkan.
- `php/routes/devices.php` - route `GET` dan `PUT /devices/{id}/ai-bot` dihapus.
- `php/install/migration-2026-11-ai-source.sql` - SQL pembersihan untuk database
  hosting. Jalankan SEKALI di hosting. Aman diulang.

### Validasi dengan mutation test
- M1 backfill migrasi dikembalikan ke `ensureTable()` -> 2 assertion gagal di
  `test_ai_bot.php` (`ai_bots aktif tanpa ai_rules -> enabled false` dan
  `reason disabled`). Dijalankan, lalu file dipulihkan dan diverifikasi identik.

### Test
- `npm test`: 498/498 PASS (termasuk 2 test baru: tanpa rule, rule nonaktif)
- `php tests/run.php`: SEMUA SUITE LULUS
- Test lama untuk `ai-bot` PUT dihapus, digantikan skenario rule di `ai_rules`.

## 2026-11-03 - Grafik volume chat di Home (harian, bulanan, tahunan)

Grafik batang di bagian bawah Home, dengan pesan masuk dan keluar per bucket.
Tiga rentang: harian (30 hari), bulanan (12 bulan), tahunan (5 tahun).
Diperbarui bersamaan dengan kartu ringkasan tiap 10 detik, memakai polling Home
yang sudah ada.

### Yang berubah
- `php/lib/repository.php` - `HomeRepo::chatVolume(range)`. Bucket tanpa pesan
  tetap ada dengan angka 0, supaya grafik tidak melompat. Rentang tidak dikenal
  jatuh ke harian.
- `php/routes/settings.php` - `GET /api/v1/home/chat-volume?range=day|month|year`
- `php/js/core/api.js` - `Api.chatVolume(range)`
- `php/js/pages/home.js` - kerangka kartu grafik, tab rentang, dan SVG batang
  bertumpuk (masuk di bawah, keluar di atas). Dibuat dengan `createElementNS`.
  Skala minimal 1, jadi tidak pernah 0 atau NaN.
- `php/css/app.css` - gaya grafik. Warna lewat custom property (`--accent`,
  `--info`, `--border`, `--text-3`). Responsif: tab turun baris di layar sempit,
  dan grafik digulir ke samping dengan `min-width: 560px` supaya teks sumbu tetap
  terbaca.

### Validasi
- Test PHP (`test_home_overview.php`): 30 / 12 / 5 bucket, pesan uji masuk ke
  bucket hari ini dan bulan ini dengan angka yang tepat, bucket berurutan,
  rentang tidak dikenal jatuh ke harian.
- Test JS (`tests/unit/homeChart.test.js`): endpoint, tiga tab, polling, SVG tanpa
  innerHTML, kelas CSS, dan skala tidak pernah 0/NaN.
- Render dicek dengan DOM palsu (skrip sementara, tidak di-commit): data kosong
  tampil keadaan kosong, jumlah batang sama dengan jumlah bucket yang punya angka,
  koordinat batang tidak keluar dari area plot, dan bucket tanpa angka tidak
  menghasilkan NaN.
- Mutation test: skala minimum 1 dihapus -> 1 test gagal (dijalankan, lalu file
  dipulihkan dan diverifikasi identik).
- `npm test`: 505/505 PASS. `php tests/run.php`: SEMUA SUITE LULUS.

### Belum diuji
- Tampilan nyata di browser dan di layar HP. Chrome tidak tersedia di mesin ini.
  Ukuran dan keterbacaan grafik di layar sempit perlu dicek manual.
- Zona waktu: bucket harian memakai tanggal PHP, sedangkan pengelompokan di
  database memakai tanggal server MySQL. Kalau keduanya beda zona, pesan dekat
  tengah malam bisa masuk ke hari yang berbeda.

## 2026-11-03 - Grafik chat hanya menghitung chat pribadi ke device

Grafik volume chat sebelumnya menghitung semua pesan, termasuk grup, newsletter,
broadcast, dan pesan dari device yang sudah dihapus. Sekarang hanya dihitung:

- chat pribadi (bukan `@g.us`, `@newsletter`, `@broadcast`)
- ke device yang masih ada di menu Devices (`devices.deleted_at IS NULL`)

Berlaku untuk pesan masuk dan keluar. Subjudul grafik ikut diperbarui.

### Validasi
- Test PHP (`test_home_overview.php`) sekarang menyisipkan pesan grup dan pesan
  tanpa device. Masuk tetap bertambah 2 (bukan 4). Gagal dulu sebelum perbaikan.
- Mutation test: filter grup dinonaktifkan -> masuk menjadi 3 dan test gagal
  (dijalankan, lalu file dipulihkan dan diverifikasi identik).
- `npm test`: 505/505 PASS. `php tests/run.php`: SEMUA SUITE LULUS.

### Catatan
- Pesan keluar ke grup juga tidak dihitung, karena yang diminta adalah grafik
  chat pribadi. Kalau ingin keluar ke grup ikut, beri tahu.

## 2026-11-03 - Grafik chat per device (bukan gabungan global)

Grafik volume chat sekarang satu grafik per device di menu Devices. Chat masuk
dan keluar hanya dihitung dari device itu sendiri.

### Yang berubah
- `HomeRepo::chatVolume()` diganti `chatVolumeByDevice()`. Satu query dikelompokkan
  per device. Device tanpa pesan tetap muncul dengan bucket 0. Device yang sudah
  dihapus tidak muncul.
- Route `GET /api/v1/home/chat-volume` mengembalikan `devices[]`, masing-masing
  dengan `id`, `name`, `code`, dan `buckets`.
- `php/js/pages/home.js` - satu kartu per device: nama, kode, total masuk dan
  keluar, lalu grafik batang. Grid menyesuaikan lebar layar (kartu minimal 520 px).
- `php/css/app.css` - gaya kartu device.
- Filter grup, newsletter, dan broadcast tetap berlaku.

### Validasi
- Test PHP: dua device uji dan satu device yang dihapus. Pesan grup, pesan dari device
  yang dihapus, dan pesan tanpa device tidak dihitung. Device B tetap 0.
- Mutation test: semua pesan dipaksa ke device pertama -> 3 assertion gagal
  (dijalankan, lalu file dipulihkan dan diverifikasi identik).
- Render kartu per device dicek dengan DOM palsu (skrip sementara, tidak di-commit).
- `npm test`: 505/505 PASS. `php tests/run.php`: SEMUA SUITE LULUS.

### Belum diuji
- Tampilan di browser dan HP. Chrome tidak tersedia di mesin ini.

## 2026-11-03 - Grafik Home: chat per menu asal (WA Sender, Blast, Schedule, Bot, AI)

Grafik sekarang menampilkan total chat dari menu-menu, bukan chat pribadi global
dan bukan per device. Satu grafik tumpuk per bucket waktu, dengan warna per seri.

### Seri
- **Masuk**: pesan masuk dari chat pribadi.
- **WA Sender**: pesan keluar dengan `source = manual` (halaman Kirim).
- **Blast**: `source = broadcast`.
- **Schedule**: `source = schedule`.
- **Bot Auto Reply**: `source = bot`.
- **AI**: `source = ai`.
- **Lainnya**: `source = api` dan `system`.

Yang dibuang tetap sama: grup, newsletter, broadcast (status), dan pesan dari
device yang sudah dihapus.

### Yang berubah
- `HomeRepo::chatVolumeBySource()` menggantikan `chatVolumeByDevice()`. Konstanta
  `CHAT_SERIES` dipakai frontend untuk urutan tumpukan dan legenda.
- `php/js/pages/home.js` - `chartBody`, `chartMax`, dan `chartSvg` untuk tumpukan
  per seri. Total per seri ditampilkan sebagai chip di atas grafik.
- `php/css/app.css` - token `--chart-*` untuk mode terang dan gelap. Kelas kartu
  per device dihapus.

### Validasi
- Test PHP: setiap sumber terhitung di kelompoknya sendiri. Pesan ke grup, pesan
  dari device yang dihapus, dan pesan tanpa device tidak ikut.
- Mutation test: `broadcast` dipetakan ke WA Sender -> 2 assertion gagal.
- Render dicek dengan DOM palsu (skrip sementara): segmen per seri sesuai angka,
  tumpukan tidak keluar dari area plot, dan tidak ada NaN.
- `npm test`: 505/505 PASS. `php tests/run.php`: SEMUA SUITE LULUS.

### Belum diuji
- Tampilan di browser dan HP. Chrome tidak tersedia di mesin ini.
- Pesan keluar dari halaman Kirim ke grup tetap tidak dihitung, sama seperti
  sebelumnya.

## 2026-11-03 - Grafik Home: pesan keluar total, pesan masuk per menu

Dua jenis total, bukan dipisah per menu:
- **Pesan keluar**: satu total dari semua menu (WA Sender, Blast, Schedule, Bot, AI).
- **Pesan masuk**: dihitung ke menu yang menerimanya.
  - **Bot Auto Reply**: chat masuk yang dibalas bot atau AI dalam 10 menit.
  - **Blast & Schedule**: balasan dari nomor yang sebelumnya menerima pesan blast atau schedule (dalam 7 hari).
  - WA Sender tidak punya pesan masuk.

Setiap pesan masuk hanya dihitung sekali. Kalau nomor itu penerima blast, dihitung ke Blast, bukan ke Bot.
Pesan masuk yang tidak cocok dengan dua aturan itu tidak dihitung di grafik.

### Yang berubah
- `HomeRepo::chatVolume()` menggantikan `chatVolumeBySource()`. Seri: `keluar`, `masuk_bot`, `masuk_blast`.
- `php/js/pages/home.js` - dua batang per tanggal: keluar di kiri, masuk ditumpuk di kanan (Bot di bawah, Blast di atas).
- `php/css/app.css` - token `--chart-keluar`, `--chart-bot`, `--chart-blast` untuk mode terang dan gelap.

### Validasi
- Test PHP: kasus blast, bot, balasan yang sudah masuk blast (tidak dobel ke bot), grup, dan device terhapus.
- Mutation test: aturan anti-duplikasi dihapus -> masuk Bot menjadi 2 dan test gagal.
- Render dicek dengan DOM palsu: batang sesuai jumlah bucket, total chip benar, tidak ada NaN.
- `npm test` 505/505, `php tests/run.php` semua lulus.

### Catatan
- Aturan atribusi (7 hari, 10 menit) adalah pilihan. Kalau perlu jangka waktu lain, tinggal ubah konstanta di query.
- Tampilan di browser belum diuji.

## 2026-11-03 - Detail rule di LIST RULE (manual dan AI)

Tiap baris LIST RULE punya tombol **Detail**. Modal yang terbuka menampilkan:
kategori, status (Aktif/Nonaktif), tanggal dibuat dan diperbarui, device beserta
status device, dan isi lengkap rule. Untuk rule manual, kata kunci dan balasan
ditampilkan terpisah.

### Yang berubah
- `BotRuleList::all()` mengambil `created_at` dan `updated_at`. Rule manual juga
  mengembalikan `keyword` dan `reply_text` terpisah.
- `php/js/pages/bot.js` - tombol Detail, `openRuleDetail()`, dan `raw` di tiap baris.
- `php/app.html` - modal `modalRuleDetail`.

### Validasi
- Test PHP (`test_bot_rule_list.php`): created_at ada, updated_at ada, keyword dan
  balasan terpisah untuk rule manual. Gagal dulu sebelum perbaikan.
- Mutation test: `created_at` dihapus dari query AI -> 1 assertion gagal
  (dijalankan, lalu file dipulihkan dan diverifikasi identik).
- Test JS (`botRuleSource.test.js`): tombol Detail ada di baris, modal ada di
  app.html, dan isi detail memuat status, dibuat, diperbarui, dan kosong-aman "-".
- `npm test` 509/509, `php tests/run.php` semua lulus.

### Belum diuji
- Tampilan modal di browser dan HP.

## 2026-11-03 - Balasan AI tersimpan sebagai source = ai

Gejala: balasan AI yang sudah terkirim tercatat sebagai `manual`, sehingga terhitung
sebagai WA Sender. Penyebabnya: daftar sumber yang diizinkan di
`POST /gateway/events/message` tidak memuat `ai`, jadi nilainya diganti `manual`.

### Yang berubah
- `php/routes/gateway.php` - `ai` ditambahkan ke daftar sumber.
- `php/tests/test_ai_bot.php` - test: pesan keluar dengan source ai harus tersimpan
  sebagai ai. Status balasan create adalah 201.

### Validasi
- Gagal dulu: pesan tersimpan sebagai `manual`. Setelah perbaikan: lulus.
- Dibuktikan dengan uji nyata: balasan AI dari device uji sudah terkirim dan
  `hit_count` ai_bots bertambah.
- `npm test` lulus, `php tests/run.php` semua lulus.

### Catatan
- Balasan AI yang sudah terlanjur tersimpan sebagai `manual` tidak diubah otomatis.

## 2026-11-03 - Rule manual didahulukan dari AI

Sebelumnya AI dicek lebih dulu. Selama AI aktif, rule manual tidak pernah terpakai,
karena AI menjawab setiap pesan chat pribadi.

Sekarang: rule manual dicek dulu. Kalau kata kunci cocok, balasannya dari rule itu dan
AI tidak dipanggil. AI hanya menjawab pesan yang tidak cocok dengan rule manual apa pun.

### Yang berubah
- `src/whatsapp/handler.js` - urutan dibalik. Kegagalan membaca rule tidak lagi
  menghentikan pemrosesan; AI tetap dicoba.
- `tests/unit/handlerAiFlow.test.js` - test "AI berhasil" memakai teks yang tidak cocok
  rule. Test baru: kata kunci cocok -> AI tidak dipanggil.

### Validasi
- `npm test` 510/510 PASS.
- Mutation test untuk urutan belum dijalankan.

### Catatan
- Perubahan ini berlaku setelah proses Node direstart.

## 2026-11-03 - Nomor pembalas untuk chat @lid di Riwayat bot

Gejala: kolom nomor pembalas di Riwayat balasan kosong (`-`) untuk chat yang memakai ID `@lid`.

Penyebab: nomor dihitung dari `chat_jid`. Untuk `@lid`, bagian sebelum `@` adalah ID
WhatsApp, bukan nomor telepon. `prettyPhone()` menolak atau menghasilkan angka yang salah.

Perbaikan: chat `@lid` tidak dihitung dari ID-nya. Nomornya diambil dari `sender_phone`
pesan masuk terakhir di chat yang sama (Node sudah menyimpannya saat menerima pesan).

### Validasi
- Gagal dulu: nomor kosong (`NULL`), lalu sempat terisi angka acak dari ID. Setelah
  perbaikan: nomor pengirim yang benar.
- `test_bot_history.php` 9/9, `php tests/run.php` semua lulus, `npm test` 510/510.
- Riwayat balasan dari chat `@lid` yang belum punya pesan masuk tersimpan tetap
  tampil dengan `-`.

## 2026-11-03 - Tombol Simpan kontak di Riwayat balasan bot

Balasan bot tidak menyimpan kontak secara otomatis, karena penanya belum tentu
ingin dihubungi lagi. Sebagai gantinya, tiap baris Riwayat punya tombol
**Simpan kontak** yang menyimpan nomor pembalas ke Contact Management.

### Yang berubah
- `php/js/pages/bot.js` - tombol Simpan kontak di kolom Aksi. Memakai `POST /contacts`
  yang sudah ada. Kalau kontak sudah ada (409) muncul "Kontak ini sudah ada". Tombol
  nonaktif kalau nomor pembalas belum diketahui.
- `tests/unit/botPage.test.js` - tombol ada di baris Riwayat, memanggil Api.createContact,
  menangani 409, dan nonaktif tanpa nomor.

### Validasi
- Mutation test: cabang 409 dinonaktifkan -> test gagal (dijalankan, lalu file dipulihkan).
- `npm test` lulus.

### Belum diuji
- Tampilan dan klik tombol di browser.

## 2026-11-03 - Kategori kontak bisa ditambah dari Contact Management

Sebelumnya kategori kontak tetap (pelanggan, prospek, reseller, supplier, lainnya).
Sekarang disimpan di tabel `contact_categories`, dan operator bisa menambah kategori baru.

### Yang berubah
- `php/lib/repository.php` (ContactRepo) - tabel dibuat otomatis dengan lima kategori
  bawaan. `categories()`, `categoryValues()`, dan `createCategory()`. Nama dinormalisasi
  menjadi nilai huruf kecil, dan nama yang sama ditolak (cek di kode dan primary key).
- `php/routes/contacts.php` - `GET /contacts/categories` dan `POST /contacts/categories`.
  Validasi kategori kontak sekarang memakai daftar dari database.
- `php/app.html` dan `php/js/pages/contacts.js` - tombol **+ Kategori baru** di modal kontak.
  Kategori baru langsung terpilih dan muncul di filter.
- `php/js/core/api.js` - `contactCategories()` dan `createContactCategory()`.

### Validasi
- `test_contacts.php` 38/38 (kategori baru tersimpan, muncul di daftar, bawaan tetap ada,
  nama sama ditolak, nama kosong ditolak).
- `php tests/run.php` semua lulus. `npm test` lulus.

### Belum diuji
- Dialog nama kategori memakai `window.prompt`. Tampilan dan alurnya di browser belum dicek.

## 2026-11-03 - Tata letak dropdown kategori dan tombol Kategori baru

Tombol **+ Kategori baru** turun ke baris sendiri karena dropdown memakai lebar penuh.
Sekarang dropdown dan tombol dibungkus dalam `.inline-field` (flex). Dropdown mengisi sisa
ruang, dan di layar sempit (maks 420 px) tersusun vertikal.

- `php/app.html` - pembungkus `.inline-field`.
- `php/css/app.css` - aturan `.inline-field`.

Belum dilihat di browser.

## 2026-11-03 - Modal Kelola Kategori: daftar, detail, dan hapus

Tombol **Kelola Kategori** di Contact Management membuka modal yang berisi daftar
kategori, jumlah kontak per kategori, dan tombol Detail serta Hapus.

### Aturan hapus
- Kategori yang masih dipakai kontak tidak bisa dihapus. Pesan menyebut jumlah kontaknya.
- Kategori bawaan (pelanggan, prospek, reseller, supplier, lainnya) tidak bisa dihapus.
- Tombol Hapus dinonaktifkan untuk kategori bawaan.

### Yang berubah
- `php/lib/repository.php` (ContactRepo) - `categories()` menyertakan jumlah pemakai dan
  penanda bawaan. `deleteCategory()` dengan kode: default, not_found, in_use.
- `php/routes/contacts.php` - `DELETE /contacts/categories/{value}` (409 atau 404).
- `php/app.html` - modal Kategori Kontak dan modal Detail Kategori.
- `php/js/pages/contacts.js` - tombol Kelola Kategori, daftar, detail, dan hapus.

### Validasi
- `test_contacts.php` 45/45. Mutation test: pemeriksaan "masih dipakai" dinonaktifkan ->
  2 test gagal (dijalankan, lalu file dipulihkan dan diverifikasi identik).
- `php tests/run.php` semua lulus. `npm test` lulus.

### Belum diuji
- Tampilan modal dan konfirmasi hapus di browser.

## 2026-11-03 - Tinggi dropdown kategori dan tombol sejajar di modal kontak

Dropdown kategori di modal Ubah/Buat Kontak lebih tinggi dari tombol **+ Kategori baru**,
karena padding select lebih besar. Dengan `align-items: center`, keduanya tidak sejajar.

- `php/css/app.css` - `.inline-field` memakai `align-items: stretch`, sehingga tombol
  mengikuti tinggi dropdown.

Belum dilihat di browser.

## 2026-11-03 - Kategori di modal kontak memakai modal daftar, bukan dropdown

Di modal Ubah/Buat Kontak, dropdown kategori diganti tombol **Pilih kategori**. Tombol itu
membuka modal Kategori Kontak yang sama dengan menu Kelola Kategori, dalam mode pilih:
setiap baris punya tombol **Pilih**, dan ada pilihan **Tanpa kategori**. Detail dan Hapus
tetap tersedia. Daftar dan label di modal kontak ikut diperbarui setelah kategori
ditambah atau dihapus.

### Yang berubah
- `php/app.html` - dropdown `cCategory` diganti input tersembunyi + tombol `cCategoryPick`.
  Modal kategori dipindah ke akhir `<body>` supaya tampil di atas modal kontak.
- `php/js/pages/contacts.js` - `openKategoriModal({pick})`, `pilihKategori()`,
  `refreshCategoryField()`. Mode pilih menampilkan tombol Pilih di tiap baris.

### Belum diuji
- Tampilan dan urutan tumpukan modal di browser.

## 2026-11-03 - Modal Kategori Baru menggantikan dialog prompt

Tombol **+ Kategori baru** di Kelola Kategori (dan di modal daftar kategori kontak) sekarang
membuka modal sendiri, bukan `window.prompt`. Modal berisi kolom nama (maks 32 karakter),
pesan bantuan, error inline, dan tombol Batal serta SIMPAN. Enter juga menyimpan.

- Nama kosong menampilkan error di modal. Nama yang sudah ada (409) juga tampil di modal.
- Kalau dibuka dari modal kontak yang sedang terbuka, kategori baru langsung dipilih.
- Modal kategori memakai gaya yang sama: header bergradien halus, sudut membulat, dan bayangan.

Belum dilihat di browser.

## 2026-11-03 - Verifikasi lanjutan: flaky test dan mutation test UI

- **`handlerAiFlow` (flaky):** dijalankan 12 kali berurutan dan 18 kali paralel. Semuanya
  lulus. Kegagalan sebelumnya tidak bisa direproduksi. Assertion waktu yang rapuh sudah
  diganti sebelumnya, tapi perbaikannya tetap berdasarkan analisis, belum dibuktikan.
- **Mutation urutan rule-first (`handler.js`):** cabang rule manual dinonaktifkan ->
  7 test gagal. File dipulihkan dan diverifikasi identik.
- **Test statis UI kategori (`tests/unit/kategoriUi.test.js`, 9 test):** elemen modal,
  mode pilih, penanganan 409, `Api.del` dengan nilai terenkode, dan tidak adanya
  `window.prompt`.
  - Mutation penanganan 409 dihapus -> 1 test gagal.
  - Mutation `window.prompt` dikembalikan -> 1 test gagal.
  - Kedua file dipulihkan dan diverifikasi identik.
- `npm test` lulus.
