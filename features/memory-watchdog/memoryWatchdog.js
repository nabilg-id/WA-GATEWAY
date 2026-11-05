'use strict';

/**
 * Memory Watchdog untuk VPS kecil (1 vCPU, 1 GB RAM).
 */

const DEFAULT_WARNING_MB = 650;
const DEFAULT_CRITICAL_MB = 780;
const CHECK_INTERVAL_MS = 15000;

let intervalId = null;

function getMemoryUsage() {
  const mem = process.memoryUsage();
  return {
    rssMb: Math.round(mem.rss / 1024 / 1024),
    heapUsedMb: Math.round(mem.heapUsed / 1024 / 1024),
    heapTotalMb: Math.round(mem.heapTotal / 1024 / 1024),
  };
}

function check(options = {}) {
  const mem = getMemoryUsage();
  const warningMb = options.warningMb || DEFAULT_WARNING_MB;
  const criticalMb = options.criticalMb || DEFAULT_CRITICAL_MB;
  const onCritical = options.onCritical || null;

  if (mem.rssMb >= warningMb && mem.rssMb < criticalMb) {
    if (typeof global.gc === 'function') {
      try {
        global.gc();
      } catch (_) {}
    }
  }

  if (mem.rssMb >= criticalMb) {
    console.error(
      `[MemoryWatchdog] ALARM: Penggunaan memory ${mem.rssMb}MB melampaui batas kritis ${criticalMb}MB! ` +
      `Memulai graceful restart untuk melindungi session...`
    );
    if (typeof onCritical === 'function') {
      onCritical(mem);
    }
  }

  return mem;
}

function startWatchdog(options = {}) {
  if (intervalId) return;
  intervalId = setInterval(() => check(options), options.intervalMs || CHECK_INTERVAL_MS);
  if (intervalId.unref) {
    intervalId.unref();
  }
}

function stopWatchdog() {
  if (intervalId) {
    clearInterval(intervalId);
    intervalId = null;
  }
}

module.exports = {
  check,
  startWatchdog,
  stopWatchdog,
  getMemoryUsage,
  DEFAULT_WARNING_MB,
  DEFAULT_CRITICAL_MB,
};
