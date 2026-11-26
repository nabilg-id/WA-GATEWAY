import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_app/providers/home_provider.dart';

void main() {
  group('HomeProvider Unit Tests', () {
    late HomeProvider provider;

    setUp(() {
      provider = HomeProvider();
    });

    tearDown(() {
      provider.dispose();
    });

    test('Initial state is correct', () {
      expect(provider.loaded, isFalse);
      expect(provider.isAutoRefreshing, isFalse);
      expect(provider.customizerConfig, isNull);
      expect(provider.overview, isNull);
      expect(provider.errorMessage, isNull);
      expect(provider.isMaintenanceActive, isFalse);
      expect(provider.menuMap, isEmpty);
      expect(provider.rawBannerUrl, isNull);
    });

    test('Auto refresh timer start and stop', () {
      provider.startAutoRefresh();
      provider.stopAutoRefresh();
      // Should not throw
      expect(provider.isAutoRefreshing, isFalse);
    });
  });
}
