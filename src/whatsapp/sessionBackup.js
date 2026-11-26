/**
 * sessionBackup.js
 * Utilitas untuk membaca dan menulis berkas sesi Baileys
 * (digunakan untuk backup dan restore sesi tanpa akses SSH/terminal).
 */

const fs = require('fs');
const path = require('path');
const zlib = require('zlib');

const SESSIONS_DIR = path.join(process.cwd(), 'sessions');

/**
 * Validasi dan sanitize device_code agar aman dari path traversal
 * @param {string} deviceCode
 */
function getSanitizedSessionPath(deviceCode) {
  if (!deviceCode || typeof deviceCode !== 'string') {
    throw new Error('Device code tidak valid');
  }
  const clean = path.basename(deviceCode);
  if (!clean || clean === '.' || clean === '..') {
    throw new Error('Device code tidak valid');
  }
  return path.join(SESSIONS_DIR, clean);
}

/**
 * Membaca semua file sesi untuk satu deviceCode,
 * mengompresinya menjadi bundle terenkapsulasi JSON/GZIP-Base64.
 *
 * @param {string} deviceCode
 * @returns {Promise<{ deviceCode: string, fileCount: number, bundleGzipBase64: string }>}
 */
async function exportSession(deviceCode) {
  const dirPath = getSanitizedSessionPath(deviceCode);

  if (!fs.existsSync(dirPath)) {
    throw new Error(`Folder sesi untuk ${deviceCode} tidak ditemukan di server Node.js.`);
  }

  const entries = await fs.promises.readdir(dirPath, { withFileTypes: true });
  const filesObj = {};
  let count = 0;

  for (const entry of entries) {
    if (entry.isFile()) {
      const filePath = path.join(dirPath, entry.name);
      // Baca file auth Baileys (creds.json, app-state-sync-key-*, pre-key-*, dll)
      const data = await fs.promises.readFile(filePath);
      filesObj[entry.name] = data.toString('base64');
      count++;
    }
  }

  if (count === 0) {
    throw new Error(`Tidak ada berkas sesi yang ditemukan di dalam folder ${deviceCode}.`);
  }

  const jsonStr = JSON.stringify(filesObj);
  const compressed = zlib.gzipSync(Buffer.from(jsonStr, 'utf8'));

  return {
    deviceCode,
    fileCount: count,
    bundleGzipBase64: compressed.toString('base64'),
    exportedAt: new Date().toISOString()
  };
}

/**
 * Mengimpor berkas sesi dari bundle dan menyimpannya ke folder sesi deviceCode.
 *
 * @param {string} deviceCode
 * @param {string} bundleGzipBase64
 * @returns {Promise<{ restoredFiles: number }>}
 */
async function importSession(deviceCode, bundleGzipBase64) {
  if (!bundleGzipBase64 || typeof bundleGzipBase64 !== 'string') {
    throw new Error('Payload bundle sesi tidak valid');
  }

  const dirPath = getSanitizedSessionPath(deviceCode);
  if (!fs.existsSync(dirPath)) {
    await fs.promises.mkdir(dirPath, { recursive: true });
  }

  const compressed = Buffer.from(bundleGzipBase64, 'base64');
  const decompressed = zlib.gunzipSync(compressed);
  const filesObj = JSON.parse(decompressed.toString('utf8'));

  if (!filesObj || typeof filesObj !== 'object') {
    throw new Error('Format bundle sesi tidak valid.');
  }

  let count = 0;
  for (const [rawName, base64Data] of Object.entries(filesObj)) {
    // Sanitasi nama file untuk mencegah path traversal
    const safeName = path.basename(rawName);
    if (!safeName || safeName === '.' || safeName === '..') {
      continue;
    }

    const filePath = path.join(dirPath, safeName);
    const buf = Buffer.from(base64Data, 'base64');
    await fs.promises.writeFile(filePath, buf);
    count++;
  }

  return { restoredFiles: count };
}

module.exports = {
  exportSession,
  importSession,
  SESSIONS_DIR,
};

