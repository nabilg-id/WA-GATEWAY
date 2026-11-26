# Kode OTP WhatsApp (Untuk Pengembangan Selanjutnya)

Fitur verifikasi OTP WhatsApp via WA Gateway (Website, Mobile, Extension).

## Yang Sudah Disiapkan
- `otp.php`: Service OTP 6 digit (`OtpService::send` & `OtpService::verify`) dengan masa berlaku 10 menit, maksimal 5x salah, dan rate limit:
  - **3x / 10 menit per nomor**
  - **10x / 10 menit per IP**
- Endpoint yang dibutuhkan di `php/routes/auth.php`:
  - `POST /api/v1/auth/otp/send`
  - `POST /api/v1/auth/otp/verify`
  - Validasi `otp_code` di `POST /api/v1/auth/register`
- UI form OTP sudah pernah diuji di `php/ext_auth.php` dan `php/index.html` (commit `4b320c5` & `36dc257`).
