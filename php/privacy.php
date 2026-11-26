<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kebijakan Privasi / Privacy Policy - WABlast: WhatsApp Bulk Sender (id.co.mikro.wablast)</title>
    <link rel="icon" type="image/png" href="img/favicon.png">
    <style>
        :root {
            --bg-page: #F8FAFC;
            --surface-card: #FFFFFF;
            --primary: #059669;
            --primary-dark: #065F46;
            --badge-bg: #ECFDF5;
            --badge-border: #A7F3D0;
            --text-heading: #0F172A;
            --text-body: #334155;
            --text-muted: #64748B;
            --border-color: #E2E8F0;
            --box-bg: #F1F5F9;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
        }

        body {
            background-color: var(--bg-page);
            color: var(--text-body);
            line-height: 1.65;
            padding: 30px 16px;
        }

        .container {
            max-width: 860px;
            margin: 20px auto;
            background: var(--surface-card);
            border-radius: 16px;
            border: 1px solid var(--border-color);
            padding: 44px;
            box-shadow: 0 4px 20px -2px rgba(0, 0, 0, 0.05);
        }

        .header {
            text-align: center;
            margin-bottom: 28px;
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 24px;
        }

        .lang-switch {
            display: inline-flex;
            background: #E2E8F0;
            border-radius: 20px;
            padding: 3px;
            margin-bottom: 16px;
        }

        .lang-btn {
            padding: 6px 16px;
            border-radius: 16px;
            border: none;
            cursor: pointer;
            font-size: 13px;
            font-weight: 700;
            background: transparent;
            color: var(--text-muted);
            transition: all 0.2s ease;
        }

        .lang-btn.active {
            background: var(--surface-card);
            color: var(--primary);
            box-shadow: 0 2px 6px rgba(0,0,0,0.08);
        }

        .badge {
            display: inline-block;
            background: var(--badge-bg);
            color: var(--primary);
            padding: 5px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.5px;
            margin-bottom: 12px;
            border: 1px solid var(--badge-border);
        }

        .header h1 {
            font-size: 28px;
            font-weight: 800;
            color: var(--text-heading);
            margin-bottom: 8px;
            letter-spacing: -0.5px;
        }

        .header p {
            color: var(--text-muted);
            font-size: 14px;
        }

        .app-meta-box {
            background: #F8FAFC;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 16px 20px;
            margin-bottom: 28px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            font-size: 13.5px;
        }

        .app-meta-box div span {
            color: var(--text-muted);
            display: block;
            font-size: 11.5px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }

        h2 {
            font-size: 18px;
            font-weight: 700;
            color: var(--primary-dark);
            margin: 28px 0 12px;
            border-bottom: 1px solid #F1F5F9;
            padding-bottom: 6px;
        }

        p, li {
            color: var(--text-body);
            font-size: 15px;
            margin-bottom: 12px;
        }

        strong {
            color: var(--text-heading);
        }

        ul {
            padding-left: 24px;
            margin-bottom: 16px;
        }

        li {
            margin-bottom: 8px;
        }

        .contact-box {
            background: var(--box-bg);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 22px;
            margin-top: 28px;
        }

        .contact-box p {
            margin-bottom: 8px;
        }

        .contact-box p:last-child {
            margin-bottom: 0;
        }

        .footer {
            text-align: center;
            margin-top: 36px;
            padding-top: 20px;
            border-top: 1px solid var(--border-color);
            font-size: 13px;
            color: var(--text-muted);
        }

        a {
            color: var(--primary);
            font-weight: 600;
            text-decoration: none;
        }

        a:hover {
            text-decoration: underline;
        }

        .lang-section {
            display: block;
        }

        .hidden {
            display: none !important;
        }

        @media (max-width: 640px) {
            body { padding: 16px 12px; }
            .container { padding: 24px 18px; }
            .header h1 { font-size: 23px; }
            .app-meta-box { grid-template-columns: 1fr; }
            h2 { font-size: 17px; }
            p, li { font-size: 14px; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="lang-switch">
                <button type="button" class="lang-btn active" id="btn-id" onclick="setLang('id')">Bahasa Indonesia</button>
                <button type="button" class="lang-btn" id="btn-en" onclick="setLang('en')">English</button>
            </div>
            <br>
            <span class="badge">GOOGLE PLAY COMPLIANT LEGAL DOCUMENT</span>
            <h1 id="main-title">Kebijakan Privasi WABlast: WhatsApp Bulk Sender</h1>
            <p id="sub-title">Terakhir diperbarui: 19 November 2026</p>
        </div>

        <div class="app-meta-box">
            <div>
                <span id="meta-lbl-app">Nama Aplikasi / Application Name:</span>
                <strong>WABlast: WhatsApp Bulk Sender</strong>
            </div>
            <div>
                <span id="meta-lbl-pkg">ID Paket Android / Application ID:</span>
                <code>id.co.mikro.wablast</code>
            </div>
            <div>
                <span id="meta-lbl-dev">Pengembang / Developer Entity:</span>
                <strong>WABlast / Mikro Official</strong>
            </div>
            <div>
                <span id="meta-lbl-contact">Kontak Privasi / Privacy Email:</span>
                <a href="mailto:support@mikro.co.id">support@mikro.co.id</a>
            </div>
        </div>

        <!-- ======================= INDONESIAN VERSION ======================= -->
        <div id="content-id" class="lang-section">
            <p>Selamat datang di <strong>WA-Blast</strong> ("Aplikasi", "Layanan", "kami"). Kami berkomitmen penuh untuk menghormati, memprioritaskan, dan melindungi privasi serta keamanan data setiap pengguna. Kebijakan Privasi ini menjelaskan secara transparan bagaimana kami mengumpulkan, menggunakan, menyimpan, membagikan, dan melindungi informasi pribadi Anda saat menggunakan aplikasi seluler Android <strong>WA-Blast</strong> (<code>id.co.mikro.wablast</code>) serta platform web pendukung di <a href="https://wablast.mikro.co.id" target="_blank" rel="noopener noreferrer">https://wablast.mikro.co.id</a>.</p>

            <h2>1. Informasi yang Kami Kumpulkan</h2>
            <p>Untuk menjalankan fungsi operasional WhatsApp Gateway, manajemen pengiriman pesan massal terjadwal, dan autentikasi akun, kami mengumpulkan kategori data berikut:</p>
            <ul>
                <li><strong>Informasi Profil & Akun:</strong> Alamat email, nama lengkap, nama bisnis/organisasi, dan nomor telepon yang Anda daftarkan saat pendaftaran akun atau saat login melalui Google Sign-In. Kredensial kata sandi selalu di-hash satu arah (one-way hashing) dan tidak dapat dibaca oleh staf kami.</li>
                <li><strong>Data Kontak & Penerima Pesan:</strong> Daftar nomor telepon dan nama kontak yang Anda masukkan secara sadar untuk keperluan pengiriman pesan broadcast, template pesan, atau otomatisasi balasan. Kami hanya memproses kontak yang Anda berikan.</li>
                <li><strong>Sesi Koneksi Perangkat WhatsApp:</strong> Token sesi terenkripsi yang dihasilkan melalui pemindaian QR Code resmi WhatsApp Web untuk menghubungkan perangkat Anda ke gateway pengiriman.</li>
                <li><strong>Data Transaksi & Log Pesan:</strong> Waktu pengiriman pesan, status pengiriman (terkirim, pending, atau gagal), dan isi teks template pesan yang Anda buat.</li>
                <li><strong>Data Teknis & Keamanan:</strong> Alamat IP, jenis perangkat, dan log interaksi dasar yang dikumpulkan semata-mata untuk mencegah penyalahgunaan API, brute force, dan keamanan server (rate limiting).</li>
            </ul>

            <h2>2. Tujuan Penggunaan Informasi</h2>
            <p>Kami hanya menggunakan informasi pribadi Anda untuk tujuan yang sah dan terbatas pada:</p>
            <ul>
                <li>Mengautentikasi identitas Anda dan mengelola akses akun Anda.</li>
                <li>Mengeksekusi pengiriman broadcast pesan WhatsApp dan jadwal pesan sesuai instruksi eksplisit Anda.</li>
                <li>Menjaga koneksi sesi perangkat WhatsApp yang terhubung secara aman.</li>
                <li>Menyediakan statistik kuota pesan, riwayat pengiriman, dan pelaporan operasional secara realtime.</li>
                <li>Memberikan layanan bantuan teknis dan menanggapi pertanyaan dukungan Anda.</li>
                <li>Mendeteksi, mencegah, dan memitigasi aktivitas berbahaya, serangan siber, atau pelanggaran ketentuan layanan.</li>
            </ul>

            <h2>3. Pengungkapan & Pembagian Data kepada Pihak Ketiga</h2>
            <p>Kami <strong>TIDAK PERNAH</strong> menjual, menyewakan, memperdagangkan, atau memonetisasi data pribadi maupun data kontak pelanggan Anda kepada pihak ketiga atau broker data periklanan.</p>
            <p>Kami hanya membagikan data kepada penyedia layanan pihak ketiga tepercaya berikut yang diperlukan untuk menjalankan fungsi aplikasi:</p>
            <ul>
                <li><strong>Google Sign-In (Google LLC):</strong> Digunakan untuk memfasilitasi autentikasi akun Google yang aman.</li>
                <li><strong>WhatsApp / Meta Platforms, Inc.:</strong> Pesan dikirimkan melalui protokol gateway WhatsApp sesuai instruksi Anda.</li>
                <li><strong>Penyedia Infrastruktur Cloud / Hosting:</strong> Server VPS dan database kami dihosting di penyedia pusat data berstandar keamanan tinggi dengan akses terbatas dan firewall ketat.</li>
            </ul>

            <h2>4. Penyimpanan & Keamanan Data (Data Security)</h2>
            <p>Keamanan data pengguna adalah prioritas mutlak kami:</p>
            <ul>
                <li><strong>Enkripsi Saat Transit:</strong> Seluruh komunikasi antara aplikasi Android, antarmuka web, dan server backend kami dienkripsi penuh menggunakan protokol HTTPS dengan sertifikat SSL/TLS 1.3 yang valid.</li>
                <li><strong>Enkripsi Penyimpanan:</strong> Kredensial kata sandi dan token sesi disimpan dalam format terenkripsi menggunakan algoritma hashing modern.</li>
                <li><strong>Isolasi Tenant:</strong> Sistem kami menerapkan isolasi data multi-tenant yang ketat, memastikan setiap pengguna hanya memiliki akses ke perangkat, kontak, dan pesan milik akunnya sendiri.</li>
            </ul>

            <h2>5. Retensi & Penghapusan Data (Data Retention & Deletion)</h2>
            <p>Anda memiliki hak penuh untuk mengelola dan meminta penghapusan data pribadi Anda kapan saja:</p>
            <ul>
                <li><strong>Penghapusan Mandiri:</strong> Anda dapat menghapus kontak, riwayat antrean pesan, template broadcast, atau memutuskan sesi perangkat WhatsApp Anda kapan saja langsung dari dalam aplikasi seluler atau dashboard web.</li>
                <li><strong>Permintaan Penghapusan Akun Permanen:</strong> Anda dapat meminta penghapusan akun beserta seluruh data pribadi, kontak, dan riwayat pesan secara permanen dari server kami melalui menu profil di aplikasi atau dengan mengirimkan email permohonan ke <a href="mailto:support@mikro.co.id">support@mikro.co.id</a> dengan subjek "Permintaan Penghapusan Akun". Kami akan memproses penghapusan data secara tuntas dalam waktu maksimal 30 hari kalender.</li>
            </ul>

            <h2>6. Privasi Anak-Anak (Children's Privacy)</h2>
            <p>Aplikasi WA-Blast dirancang khusus untuk keperluan komunikasi bisnis dan produktivitas bagi pengguna yang telah berusia <strong>18 tahun ke atas</strong>. Kami tidak secara sengaja mengumpulkan informasi pribadi dari anak-anak di bawah usia 13 tahun (atau batas usia yang berlaku di wilayah hukum Anda). Jika kami mengetahui bahwa kami secara tidak sengaja mengumpulkan data anak di bawah umur, kami akan segera menghapus data tersebut dari server kami.</p>

            <h2>7. Perubahan Kebijakan Privasi</h2>
            <p>Kami dapat memperbarui Kebijakan Privasi ini dari waktu ke waktu untuk mencerminkan perubahan pada layanan kami atau regulasi yang berlaku. Versi terbaru akan selalu dipublikasikan pada halaman ini dengan tanggal pembaruan yang tercantum di bagian atas.</p>

            <h2>8. Kontak & Pertanyaan Privasi</h2>
            <div class="contact-box">
                <p>Jika Anda memiliki pertanyaan, masukan, atau permohonan terkait privasi data dan hak pengguna Anda, silakan hubungi kami melalui:</p>
                <p><strong>Email Dukungan:</strong> <a href="mailto:support@mikro.co.id">support@mikro.co.id</a></p>
                <p><strong>Portal Web Resmi:</strong> <a href="https://wablast.mikro.co.id" target="_blank" rel="noopener noreferrer">https://wablast.mikro.co.id</a></p>
                <p><strong>Entitas Pengembang:</strong> WA-Blast / Mikro Official, Indonesia</p>
            </div>
        </div>

        <!-- ======================= ENGLISH VERSION ======================= -->
        <div id="content-en" class="lang-section hidden">
            <p>Welcome to <strong>WA-Blast</strong> ("Application", "Service", "we", "us", or "our"). We are committed to protecting and respecting your personal privacy and data security. This Privacy Policy transparently explains how we collect, use, store, share, and protect your information when you use our Android mobile application <strong>WA-Blast</strong> (Package ID: <code>id.co.mikro.wablast</code>) and our web platform at <a href="https://wablast.mikro.co.id" target="_blank" rel="noopener noreferrer">https://wablast.mikro.co.id</a>.</p>

            <h2>1. Information We Collect</h2>
            <p>To provide WhatsApp Gateway functionality, scheduled bulk messaging, and account management, we collect the following categories of data:</p>
            <ul>
                <li><strong>Account & Profile Information:</strong> Email address, full name, business name, and phone number provided upon registration or via Google Sign-In. Passwords are cryptographically one-way hashed and never stored in plain text.</li>
                <li><strong>Contacts & Recipient Data:</strong> Phone numbers and recipient names knowingly uploaded or provided by you for sending broadcast messages, template dispatching, or auto-reply automation.</li>
                <li><strong>Device Connection Sessions:</strong> Encrypted session tokens generated through official WhatsApp Web QR code pairing to link your WhatsApp session to our gateway engine.</li>
                <li><strong>Message Logs & Transaction History:</strong> Timestamps of dispatch, delivery status (sent, pending, failed), and message template content created by you.</li>
                <li><strong>Technical & Security Diagnostics:</strong> IP address, device model, and essential access logs collected solely for rate limiting, DDoS protection, and abuse prevention.</li>
            </ul>

            <h2>2. How We Use Your Information</h2>
            <p>We use your information strictly for legitimate operational purposes:</p>
            <ul>
                <li>To authenticate your identity and provide secure access to your account.</li>
                <li>To execute and deliver WhatsApp broadcast campaigns and scheduled messages per your explicit instructions.</li>
                <li>To maintain and manage your connected WhatsApp device sessions securely.</li>
                <li>To display realtime message quotas, delivery statistics, and performance reporting.</li>
                <li>To provide technical assistance and respond to your customer support requests.</li>
                <li>To detect, prevent, and mitigate fraud, unauthorized access, or violations of our Terms of Service.</li>
            </ul>

            <h2>3. Data Sharing & Third-Party Disclosure</h2>
            <p>We <strong>NEVER</strong> sell, rent, lease, or monetize your personal information or contact lists to any advertisers, third parties, or data brokers.</p>
            <p>We only share data with trusted third-party service providers essential for application functionality:</p>
            <ul>
                <li><strong>Google Sign-In (Google LLC):</strong> Utilized for secure authentication via your Google Account.</li>
                <li><strong>WhatsApp / Meta Platforms, Inc.:</strong> Messages are transmitted through WhatsApp communication infrastructure as directed by you.</li>
                <li><strong>Cloud & Hosting Infrastructure Providers:</strong> Our secure VPS servers and databases are hosted in high-tier data centers protected by rigorous access controls and firewalls.</li>
            </ul>

            <h2>4. Data Storage & Security (Encryption)</h2>
            <p>The security of your information is our highest priority:</p>
            <ul>
                <li><strong>Encryption in Transit:</strong> All communications between the mobile app, web interface, and server APIs are encrypted using HTTPS with industry-standard SSL/TLS 1.3 certificates.</li>
                <li><strong>Storage Encryption:</strong> Sensitive credentials and session tokens are encrypted using modern cryptographic hashing and protection.</li>
                <li><strong>Tenant Isolation:</strong> Our system enforces strict multi-tenant boundary checks, ensuring each user can only access their own devices, contacts, and message logs.</li>
            </ul>

            <h2>5. Data Retention & Deletion Rights</h2>
            <p>You have full ownership and control over your personal and operational data:</p>
            <ul>
                <li><strong>Self-Service Deletion:</strong> You can delete contacts, campaign logs, message templates, or disconnect your WhatsApp device session at any time directly within the mobile app or web dashboard.</li>
                <li><strong>Permanent Account Deletion:</strong> You may request permanent deletion of your account and all associated personal data from our servers via the profile settings menu or by emailing <a href="mailto:support@mikro.co.id">support@mikro.co.id</a> with the subject "Account Deletion Request". We will completely purge your data within 30 calendar days.</li>
            </ul>

            <h2>6. Children's Privacy</h2>
            <p>WA-Blast is intended strictly for business professionals, entrepreneurs, and adults aged <strong>18 and older</strong>. We do not knowingly solicit or collect personal information from children under the age of 13 (or under the applicable age of consent). If we become aware that a child has provided us with personal information, we will delete it promptly from our systems.</p>

            <h2>7. Changes to This Privacy Policy</h2>
            <p>We may update this Privacy Policy periodically to reflect enhancements in our services or changes in legal regulations. The latest version will always be published on this page with the updated revision date at the top.</p>

            <h2>8. Contact & Privacy Inquiries</h2>
            <div class="contact-box">
                <p>If you have any questions, feedback, or requests regarding this Privacy Policy or your data rights, please contact us at:</p>
                <p><strong>Support Email:</strong> <a href="mailto:support@mikro.co.id">support@mikro.co.id</a></p>
                <p><strong>Official Web Portal:</strong> <a href="https://wablast.mikro.co.id" target="_blank" rel="noopener noreferrer">https://wablast.mikro.co.id</a></p>
                <p><strong>Developer Entity:</strong> WA-Blast / Mikro Official, Indonesia</p>
            </div>
        </div>

        <div class="footer">
            &copy; 2026 WABlast: WhatsApp Bulk Sender (id.co.mikro.wablast) &middot; All Rights Reserved.
        </div>
    </div>

    <script>
        function setLang(lang) {
            const idContent = document.getElementById('content-id');
            const enContent = document.getElementById('content-en');
            const btnId = document.getElementById('btn-id');
            const btnEn = document.getElementById('btn-en');
            const mainTitle = document.getElementById('main-title');
            const subTitle = document.getElementById('sub-title');

            if (lang === 'en') {
                idContent.classList.add('hidden');
                enContent.classList.remove('hidden');
                btnId.classList.remove('active');
                btnEn.classList.add('active');
                mainTitle.innerText = 'WABlast: WhatsApp Bulk Sender Privacy Policy';
                subTitle.innerText = 'Last updated: November 19, 2026';
            } else {
                enContent.classList.add('hidden');
                idContent.classList.remove('hidden');
                btnEn.classList.remove('active');
                btnId.classList.add('active');
                mainTitle.innerText = 'Kebijakan Privasi WABlast: WhatsApp Bulk Sender';
                subTitle.innerText = 'Terakhir diperbarui: 19 November 2026';
            }
        }
    </script>
</body>
</html>
