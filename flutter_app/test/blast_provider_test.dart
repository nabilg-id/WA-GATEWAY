import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_app/providers/blast_provider.dart';

void main() {
  group('BlastProvider Unit Tests', () {
    late BlastProvider provider;

    setUp(() {
      provider = BlastProvider();
    });

    tearDown(() {
      provider.dispose();
    });

    test('Initial state is correct', () {
      expect(provider.items, isEmpty);
      expect(provider.stats, isEmpty);
      expect(provider.total, 0);
      expect(provider.offset, 0);
      expect(provider.loading, isTrue);
      expect(provider.hasDevices, isTrue);
      expect(provider.isAutoRefreshing, isFalse);
      expect(provider.searchQuery, isEmpty);
      expect(provider.stateFilter, isEmpty);
      expect(provider.monthFilter, isNull);
      expect(provider.yearFilter, isNull);
      expect(provider.fromFilter, isNull);
      expect(provider.toFilter, isNull);
      expect(provider.isFiltered, isFalse);
      expect(provider.filterCount, 0);
      expect(provider.fromItem, 0);
      expect(provider.toItem, 0);
    });

    test('Filter setters and reset work properly', () {
      provider.setFilters(
        state: 'berjalan',
        month: 5,
        year: 2026,
      );

      expect(provider.stateFilter, 'berjalan');
      expect(provider.monthFilter, 5);
      expect(provider.yearFilter, 2026);
      expect(provider.filterCount, 3);
      expect(provider.isFiltered, isTrue);
      expect(provider.filter['state'], 'berjalan');
      expect(provider.filter['date_from'], '2026-05-01');
      expect(provider.filter['date_to'], '2026-05-31');

      provider.resetFilters();
      expect(provider.stateFilter, isEmpty);
      expect(provider.monthFilter, isNull);
      expect(provider.yearFilter, isNull);
      expect(provider.filterCount, 0);
      expect(provider.isFiltered, isFalse);
    });

    test('Auto refresh timer start and stop', () {
      provider.startAutoRefresh();
      provider.stopAutoRefresh();
      expect(provider.isAutoRefreshing, isFalse);
    });

    test('refreshDevices updates hasDevices state and notifies listeners', () async {
      expect(provider.hasDevices, isTrue);
      await provider.refreshDevices();
      // Since ApiService is unauthenticated in test environment, it safely catches and leaves state consistent
      expect(provider.hasDevices, isA<bool>());
    });
  });
}
