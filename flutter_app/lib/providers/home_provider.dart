import 'dart:async';
import 'package:flutter/foundation.dart';
import 'package:easy_localization/easy_localization.dart';
import '../models/models.dart';
import '../services/api_service.dart';

/// Provider state management untuk layar Home (Dashboard Overview).
/// Mengenkapsulasi data overview, app customizer, maintenance mode,
/// dan polling auto-refresh berkala (15 detik) tanpa re-render berlebih.
class HomeProvider extends ChangeNotifier {
  final ApiService _apiService;

  HomeProvider({ApiService? apiService}) : _apiService = apiService ?? ApiService();

  bool _loaded = false;
  bool _isAutoRefreshing = false;
  DateTime _lastUpdated = DateTime.now();
  Timer? _autoRefreshTimer;
  Map<String, dynamic>? _customizerConfig;
  HomeOverview? _overview;
  String? _errorMessage;
  bool _disposed = false;

  // Getters
  bool get loaded => _loaded;
  bool get isAutoRefreshing => _isAutoRefreshing;
  DateTime get lastUpdated => _lastUpdated;
  Map<String, dynamic>? get customizerConfig => _customizerConfig;
  HomeOverview? get overview => _overview;
  String? get errorMessage => _errorMessage;

  // Maintenance Helpers
  Map<String, dynamic>? get maintenanceConfig =>
      _customizerConfig?['maintenance'] as Map<String, dynamic>?;

  bool get isMaintenanceActive {
    final m = maintenanceConfig;
    if (m == null) return false;
    final enabled = m['enabled'];
    return enabled == true || enabled == 1 || enabled == '1';
  }

  String resolveMaintenanceTitle({required bool isEn}) {
    final m = maintenanceConfig;
    if (m == null) return 'maintenance.default_title'.tr();

    final titleId = m['title_id']?.toString().trim();
    final titleEn = m['title_en']?.toString().trim();
    final legacyTitle = m['title']?.toString().trim();

    if (isEn) {
      if (titleEn != null && titleEn.isNotEmpty) return titleEn;
      return 'maintenance.default_title'.tr();
    } else {
      if (titleId != null && titleId.isNotEmpty) return titleId;
      if (legacyTitle != null && legacyTitle.isNotEmpty) return legacyTitle;
      return 'maintenance.default_title'.tr();
    }
  }

  String resolveMaintenanceMessage({required bool isEn}) {
    final m = maintenanceConfig;
    if (m == null) return 'maintenance.default_desc'.tr();

    final messageId = m['message_id']?.toString().trim();
    final messageEn = m['message_en']?.toString().trim();
    final legacyMsg = m['message']?.toString().trim();

    if (isEn) {
      if (messageEn != null && messageEn.isNotEmpty) return messageEn;
      return 'maintenance.default_desc'.tr();
    } else {
      if (messageId != null && messageId.isNotEmpty) return messageId;
      if (legacyMsg != null && legacyMsg.isNotEmpty) return legacyMsg;
      return 'maintenance.default_desc'.tr();
    }
  }

  // App Customizer Helpers
  Map<String, Map<String, dynamic>> get menuMap {
    final customMenus = _customizerConfig?['menus'] as List<dynamic>?;
    final Map<String, Map<String, dynamic>> map = {};
    if (customMenus != null) {
      for (final m in customMenus) {
        if (m is Map) {
          final r = m['route']?.toString();
          if (r != null) {
            map[r] = Map<String, dynamic>.from(m);
          }
        }
      }
    }
    return map;
  }

  String? get rawBannerUrl => _customizerConfig?['banner_url'] as String?;

  /// Memulai polling refresh otomatis (default 15 detik).
  void startAutoRefresh({Duration interval = const Duration(seconds: 15)}) {
    _autoRefreshTimer?.cancel();
    _autoRefreshTimer = Timer.periodic(interval, (_) {
      if (!_disposed && _loaded && !_isAutoRefreshing) {
        silentRefresh();
      }
    });
  }

  /// Menghentikan polling refresh.
  void stopAutoRefresh() {
    _autoRefreshTimer?.cancel();
    _autoRefreshTimer = null;
  }

  /// Memuat penuh data overview awal (overview + refresh user + app customizer).
  Future<void> loadOverview({bool force = false}) async {
    if (_loaded && !force && _isAutoRefreshing) return;

    _errorMessage = null;
    try {
      final results = await Future.wait([
        _apiService.getHomeOverview(),
        _apiService.refreshCurrentUser(),
        _apiService.getAppCustomizer(),
      ]);

      if (_disposed) return;

      if (results[0] is HomeOverview) {
        _overview = results[0] as HomeOverview;
      }
      if (results.length > 2 && results[2] is Map<String, dynamic>) {
        _customizerConfig = results[2] as Map<String, dynamic>;
      }
      _loaded = true;
      _lastUpdated = DateTime.now();
      notifyListeners();
    } catch (e) {
      if (_disposed) return;
      _errorMessage = e.toString();
      _loaded = true;
      notifyListeners();
    }
  }

  /// Silent refresh berkala di latar belakang tanpa me-reset status loading utama.
  Future<void> silentRefresh() async {
    if (_isAutoRefreshing || _disposed) return;
    _isAutoRefreshing = true;
    notifyListeners();

    try {
      final results = await Future.wait([
        _apiService.getHomeOverview(),
        _apiService.getAppCustomizer(),
      ]);

      if (_disposed) return;

      if (results[0] is HomeOverview) {
        _overview = results[0] as HomeOverview;
      }
      if (results.length > 1 && results[1] is Map<String, dynamic>) {
        _customizerConfig = results[1] as Map<String, dynamic>;
      }
      _lastUpdated = DateTime.now();
    } catch (e) {
      _errorMessage = e.toString();
    } finally {
      if (!_disposed) {
        _isAutoRefreshing = false;
        notifyListeners();
      }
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
