import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_app/providers/device_provider.dart';

void main() {
  group('DeviceProvider Unit Tests', () {
    late DeviceProvider provider;

    setUp(() {
      provider = DeviceProvider();
    });

    tearDown(() {
      provider.dispose();
    });

    test('Initial state is correct', () {
      expect(provider.devices, isEmpty);
      expect(provider.rawDevices, isEmpty);
      expect(provider.isLoading, isFalse);
      expect(provider.isAutoRefreshing, isFalse);
      expect(provider.searchQuery, isEmpty);
      expect(provider.totalCount, 0);
      expect(provider.onlineCount, 0);
      expect(provider.offlineCount, 0);
    });

    test('Search query updating and clearing works correctly', () {
      provider.setSearchQuery('Kantor');
      expect(provider.searchQuery, 'Kantor');

      provider.setSearchQuery('');
      expect(provider.searchQuery, isEmpty);
    });
  });
}
