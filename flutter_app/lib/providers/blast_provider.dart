import 'dart:async';
import 'package:flutter/foundation.dart';
import '../models/models.dart';
import '../services/api_service.dart';

/// Provider state management untuk layar Blast & Schedule.
/// Mengenkapsulasi pagination, filter status & tanggal, pencarian,
/// statistik blast, aksi pembatalan, dan polling auto-refresh berkala (12 detik).
class BlastProvider extends ChangeNotifier {
  final ApiService _apiService;

  BlastProvider({ApiService? apiService}) : _apiService = apiService ?? ApiService();

  static const int pageSize = 20;

  // Filter state
  String _searchQuery = '';
  String _state = ''; // '' | berjalan | terjadwal | selesai | dihentikan
  int? _month;
  int? _year;
  DateTime? _from;
  DateTime? _to;

  // Data state
  Map<String, dynamic> _stats = {};
  List<BlastCampaignModel> _items = [];
  int _total = 0;
  int _offset = 0;
  bool _loading = true;
  bool _hasDevices = true;
  bool _isAutoRefreshing = false;
  DateTime _lastUpdated = DateTime.now();
  Timer? _autoRefreshTimer;
  String? _errorMessage;
  bool _disposed = false;

  // Getters
  List<BlastCampaignModel> get items => List.unmodifiable(_items);
  Map<String, dynamic> get stats => _stats;
  int get total => _total;
  int get offset => _offset;
  bool get loading => _loading;
  bool get hasDevices => _hasDevices;
  bool get isAutoRefreshing => _isAutoRefreshing;
  DateTime get lastUpdated => _lastUpdated;
  String? get errorMessage => _errorMessage;

  String get searchQuery => _searchQuery;
  String get stateFilter => _state;
  int? get monthFilter => _month;
  int? get yearFilter => _year;
  DateTime? get fromFilter => _from;
  DateTime? get toFilter => _to;

  int get fromItem => _total == 0 ? 0 : _offset + 1;
  int get toItem => _offset + _items.length;

  static String _ymd(DateTime d) =>
      '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  Map<String, String> get filter {
    final f = <String, String>{};
    if (_searchQuery.trim().isNotEmpty) f['q'] = _searchQuery.trim();
    if (_state.isNotEmpty) f['state'] = _state;
    if (_month != null || _year != null) {
      final y = _year ?? DateTime.now().year;
      if (_month == null) {
        f['date_from'] = '$y-01-01';
        f['date_to'] = '$y-12-31';
      } else {
        final last = DateTime(y, _month! + 1, 0).day;
        final mm = _month!.toString().padLeft(2, '0');
        f['date_from'] = '$y-$mm-01';
        f['date_to'] = '$y-$mm-${last.toString().padLeft(2, '0')}';
      }
    }
    if (_from != null) f['date_from'] = _ymd(_from!);
    if (_to != null) f['date_to'] = _ymd(_to!);
    return f;
  }

  bool get isFiltered => filter.isNotEmpty;

  int get filterCount {
    var c = 0;
    if (_state.isNotEmpty) c++;
    if (_month != null) c++;
    if (_year != null) c++;
    if (_from != null || _to != null) {
      if (_month == null && _year == null) c++;
    }
    return c;
  }

  /// Memulai auto-refresh berkala (default 12 detik).
  void startAutoRefresh({Duration interval = const Duration(seconds: 12)}) {
    _autoRefreshTimer?.cancel();
    _autoRefreshTimer = Timer.periodic(interval, (_) {
      if (!_disposed && !_loading && !_isAutoRefreshing) {
        silentRefresh();
      }
    });
  }

  /// Menghentikan auto-refresh berkala.
  void stopAutoRefresh() {
    _autoRefreshTimer?.cancel();
    _autoRefreshTimer = null;
  }

  /// Memuat penuh data kampanye dan statistik.
  Future<void> load({int offset = 0, bool silent = false}) async {
    if (!silent) {
      _loading = true;
      _errorMessage = null;
      notifyListeners();
    }

    try {
      final devices = await _apiService.getDevices();
      final stats = await _apiService.getBlastStats();
      final page = await _apiService.getBlastCampaignsPage(
        limit: pageSize,
        offset: offset,
        filter: filter,
      );

      if (_disposed) return;

      _hasDevices = devices.isNotEmpty;
      _stats = stats;
      _items = page.items;
      _total = page.total;
      _offset = offset;
      _lastUpdated = DateTime.now();
    } catch (e) {
      if (_disposed) return;
      _errorMessage = e.toString();
    } finally {
      if (!_disposed) {
        _loading = false;
        notifyListeners();
      }
    }
  }

  /// Silent refresh berkala di latar belakang tanpa skeleton loading.
  Future<void> silentRefresh() async {
    if (_isAutoRefreshing || _disposed) return;
    _isAutoRefreshing = true;
    notifyListeners();

    try {
      final devices = await _apiService.getDevices();
      final stats = await _apiService.getBlastStats();
      final page = await _apiService.getBlastCampaignsPage(
        limit: pageSize,
        offset: _offset,
        filter: filter,
      );

      if (_disposed) return;

      _hasDevices = devices.isNotEmpty;
      _stats = stats;
      _items = page.items;
      _total = page.total;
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

  /// Cek cepat status keberadaan perangkat.
  Future<void> refreshDevices() async {
    try {
      final devices = await _apiService.getDevices();
      if (_disposed) return;
      final had = _hasDevices;
      _hasDevices = devices.isNotEmpty;
      if (had != _hasDevices) {
        notifyListeners();
      }
    } catch (_) {}
  }

  /// Update query pencarian.
  void setSearchQuery(String q) {
    if (_searchQuery == q) return;
    _searchQuery = q;
    _offset = 0;
    load(offset: 0);
  }

  /// Terapkan filter state, tanggal, bulan, tahun.
  void setFilters({
    String? state,
    int? month,
    int? year,
    DateTime? from,
    DateTime? to,
  }) {
    if (state != null) _state = state;
    _month = month;
    _year = year;
    _from = from;
    _to = to;
    _offset = 0;
    load(offset: 0);
  }

  /// Reset semua filter ke default.
  void resetFilters() {
    _searchQuery = '';
    _state = '';
    _month = null;
    _year = null;
    _from = null;
    _to = null;
    _offset = 0;
    load(offset: 0);
  }

  /// Navigasi halaman berikutnya.
  Future<void> nextPage() async {
    if (_offset + pageSize < _total) {
      await load(offset: _offset + pageSize);
    }
  }

  /// Navigasi halaman sebelumnya.
  Future<void> prevPage() async {
    if (_offset - pageSize >= 0) {
      await load(offset: _offset - pageSize);
    }
  }

  /// Batalkan kampanye blast.
  Future<({bool ok, String? error, dynamic data})> cancelCampaign(int campaignId) async {
    final res = await _apiService.cancelBlast(campaignId);
    if (res.ok) {
      await load(offset: _offset, silent: true);
    }
    return res;
  }

  @override
  void dispose() {
    _disposed = true;
    _autoRefreshTimer?.cancel();
    _autoRefreshTimer = null;
    super.dispose();
  }
}
