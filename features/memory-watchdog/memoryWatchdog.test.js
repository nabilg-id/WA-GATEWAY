'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const memoryWatchdog = require('../../src/gateway/memoryWatchdog');

test('getMemoryUsage mengembalikan angka MB yang valid', () => {
  const mem = memoryWatchdog.getMemoryUsage();
  assert.equal(typeof mem.rssMb, 'number');
  assert.ok(mem.rssMb > 0, 'RSS harus > 0 MB');
  assert.equal(typeof mem.heapUsedMb, 'number');
  assert.ok(mem.heapUsedMb > 0, 'heapUsed harus > 0 MB');
});

test('check memicu onCritical saat ambang batas terlampaui', () => {
  let criticalCalled = false;
  memoryWatchdog.check({
    warningMb: 1,
    criticalMb: 2,
    onCritical: (mem) => {
      criticalCalled = true;
      assert.ok(mem.rssMb >= 2, 'rssMb harus melampaui batas kritis');
    },
  });
  assert.ok(criticalCalled, 'onCritical harus dipanggil saat batas terlampaui');
});

test('check tidak memicu onCritical saat memory di bawah batas', () => {
  let criticalCalled = false;
  memoryWatchdog.check({
    warningMb: 99999,
    criticalMb: 100000,
    onCritical: () => {
      criticalCalled = true;
    },
  });
  assert.equal(criticalCalled, false, 'onCritical tidak boleh dipanggil jika memory normal');
});
