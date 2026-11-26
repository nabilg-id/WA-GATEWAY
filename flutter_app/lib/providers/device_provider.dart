import 'dart:async';
import 'package:flutter/foundation.dart';
import '../models/models.dart';
import '../services/api_service.dart';

/// Provider terpusat untuk mengelola state perangkat WhatsApp,
/// auto-refresh interval, pencarian/filter, dan aksi manajemen perangkat.
class DeviceProvider extends ChangeNotifier {
  final ApiService _api = ApiService();

  List<DeviceModel> _devices = [];
  bool _isLoading = false;
  bool _isAutoRefreshing = false;
  String _searchQuery = '';
  DateTime? _lastUpdated;
  Timer? _autoRefreshTimer;
  bool _disposed = false;

  // Getters
  List<DeviceModel> get devices => _filteredDevices();
  List<DeviceModel> get rawDevices => List.unmodifiable(_devices);
  bool get isLoading => _isLoading;
  bool get isAutoRefreshing => _isAutoRefreshing;
  String get searchQuery => _searchQuery;
  DateTime? get lastUpdated => _lastUpdated;

  int get totalCount => _devices.length;
  int get onlineCount => _devices.where((d) => d.status == 'connected').length;
  int get offlineCount => totalCount - onlineCount;

  List<DeviceModel> _filteredDevices() {
    if (_searchQuery.trim().isEmpty) {
      return List.unmodifiable(_devices);
    }
    final q = _searchQuery.toLowerCase();
    return _devices.where((d) {
      final name = d.name.toLowerCase();
      final code = d.deviceCode.toLowerCase();
      final phone = (d.phoneNumber ?? '').toLowerCase();
      final idStr = d.id.toString();
      return name.contains(q) || code.contains(q) || phone.contains(q) || idStr.contains(q);
    }).toList();
  }

  /// Memulai polling refresh berkala (default 10 detik).
  void startAutoRefresh({Duration interval = const Duration(seconds: 10)}) {
    _autoRefreshTimer?.cancel();
    _autoRefreshTimer = Timer.periodic(interval, (_) {
      if (!_disposed && !_isLoading && !_isAutoRefreshing) {
        silentRefresh();
      }
    });
  }

  /// Menghentikan polling auto-refresh.
  void stopAutoRefresh() {
    _autoRefreshTimer?.cancel();
    _autoRefreshTimer = null;
  }

  /// Mengubah kata kunci pencarian.
  void setSearchQuery(String query) {
    if (_searchQuery == query) return;
    _searchQuery = query;
    _safeNotifyListeners();
  }

  /// Refresh tanpa menampilkan full-screen loading spinner (untuk timer/background).
  Future<void> silentRefresh() async {
    if (_isAutoRefreshing || _disposed) return;
    _isAutoRefreshing = true;
    _safeNotifyListeners();

    try {
      final list = await _api.getDevices();
      if (!_disposed) {
        _devices = list;
        _lastUpdated = DateTime.now();
      }
    } catch (e) {
      debugPrint('[DeviceProvider] silentRefresh error: $e');
    } finally {
      if (!_disposed) {
        _isAutoRefreshing = false;
        _safeNotifyListeners();
      }
    }
  }

  /// Mengambil daftar perangkat dari API (dengan loading spinner).
  Future<void> loadDevices() async {
    if (_isLoading || _disposed) return;
    _isLoading = true;
    _safeNotifyListeners();

    try {
      final list = await _api.getDevices();
      if (!_disposed) {
        _devices = list;
        _lastUpdated = DateTime.now();
      }
    } catch (e) {
      debugPrint('[DeviceProvider] loadDevices error: $e');
    } finally {
      if (!_disposed) {
        _isLoading = false;
        _safeNotifyListeners();
      }
    }
  }

  /// Membuat perangkat baru.
  Future<Map<String, dynamic>> createDevice({
    required String deviceCode,
    required String name,
    String? phoneNumber,
    String? deviceId,
  }) async {
    final res = await _api.createDevice(
      deviceCode: deviceCode,
      name: name,
      phoneNumber: phoneNumber,
      deviceId: deviceId,
    );
    if (res['ok'] == true) {
      await loadDevices();
    }
    return res;
  }

  /// Mengubah nama atau metadata perangkat.
  Future<Map<String, dynamic>> updateDevice(
    int id, {
    String? name,
    String? deviceCode,
    String? phoneNumber,
    String? notes,
  }) async {
    final res = await _api.updateDevice(
      id,
      name: name,
      deviceCode: deviceCode,
      phoneNumber: phoneNumber,
      notes: notes,
    );
    if (res['ok'] == true) {
      await silentRefresh();
    }
    return res;
  }

  /// Mengubah device ID / code.
  Future<Map<String, dynamic>> updateDeviceId(
    int id,
    String newDeviceId,
  ) async {
    final res = await _api.updateDeviceId(id, newDeviceId);
    if (res['ok'] == true) {
      await silentRefresh();
    }
    return res;
  }

  /// Me-restart koneksi socket / session perangkat.
  Future<Map<String, dynamic>> restartDevice(int id) async {
    final res = await _api.restartDevice(id);
    if (res['ok'] == true) {
      await silentRefresh();
    }
    return res;
  }

  /// Menghapus perangkat.
  Future<Map<String, dynamic>> deleteDevice(int id) async {
    final res = await _api.deleteDevice(id);
    if (res['ok'] == true) {
      _devices.removeWhere((item) => item.id == id);
      _safeNotifyListeners();
      await silentRefresh();
    }
    return res;
  }

  void _safeNotifyListeners() {
    if (!_disposed) {
      notifyListeners();
    }
  }

  @override
  void dispose() {
    _disposed = true;
    _autoRefreshTimer?.cancel();
    _autoRefreshTimer = null;
    super.dispose();
  }
}
