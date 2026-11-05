# Auto Memory Watchdog & Self-Healing (Fitur Cadangan)

Fitur ini dirancang khusus untuk lingkungan VPS dengan resource terbatas (seperti **1 vCPU / 1 GB RAM**) guna mencegah crash `Out-Of-Memory (OOM)` saat menangani multi-sesi WhatsApp Baileys dan broadcast blast.

## File yang Tersedia di Folder Ini:
1. `memoryWatchdog.js` - Modul watchdog memori dengan fitur:
   - Polling memori secara berkala (default tiap 15 detik).
   - Warning threshold (default 500 MB).
   - Trigger manual `global.gc()` jika Node dijalankan dengan flag `--expose-gc` (default 650 MB).
   - Graceful restart jika pemakaian memori terus naik melewati batas kritis (default 780 MB) untuk mencegah kernel OOM Killer mematikan proses secara paksa.
2. `ecosystem.config.js` - Konfigurasi PM2 production ready dengan opsi:
   - `max_memory_restart: '750M'`
   - Flag Node `--expose-gc` dan `--max-old-space-size=768`
3. `memoryWatchdog.test.js` - Unit test suite lengkap untuk watchdog.

---

## Cara Mengaktifkan Kembali Fitur Ini ke Core Project:

### Langkah 1: Pindahkan/Salin Modul ke `src/gateway/`
Salin `memoryWatchdog.js` ke folder `src/gateway/`:
```bash
cp features/memory-watchdog/memoryWatchdog.js src/gateway/
```

### Langkah 2: Panggil di `index.js`
Tambahkan pemanggilan watchdog di `index.js` setelah inisialisasi server:
```javascript
const { startMemoryWatchdog } = require('./src/gateway/memoryWatchdog');

// Jalankan watchdog
startMemoryWatchdog({
  intervalMs: 15000,
  warnThresholdMb: 500,
  gcThresholdMb: 650,
  restartThresholdMb: 780,
  onRestart: async (stats) => {
    console.error('[Watchdog] Critical memory reached, restarting gracefully...', stats);
    // Tambahkan notifikasi webhook jika diperlukan
  }
});
```

### Langkah 3: Menjalankan dengan PM2 (Rekomendasi di VPS)
Pindahkan `ecosystem.config.js` ke root project:
```bash
cp features/memory-watchdog/ecosystem.config.js ./
pm2 start ecosystem.config.js
pm2 save
```

