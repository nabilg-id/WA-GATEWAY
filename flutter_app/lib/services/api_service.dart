import 'dart:convert';
import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';
import '../core/constants.dart';
import '../models/models.dart';

class ApiService {
  static final ApiService _instance = ApiService._internal();
  factory ApiService() => _instance;
  ApiService._internal();

  String _baseUrl = AppConstants.defaultBaseUrl;
  String? _csrfToken;
  String? _cookie;
  UserModel? _currentUser;

  String get baseUrl => _baseUrl;
  UserModel? get currentUser => _currentUser;
  bool get isAuthenticated => _currentUser != null;

  Future<void> updateCurrentUserLocal(UserModel updated) async {
    _currentUser = updated;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('user_data', jsonEncode(updated.toJson()));
  }

  Future<void> init() async {
    final prefs = await SharedPreferences.getInstance();
    _baseUrl = prefs.getString('base_url') ?? AppConstants.defaultBaseUrl;
    _csrfToken = prefs.getString('csrf_token');
    _cookie = prefs.getString('session_cookie');
    
    final userJson = prefs.getString('user_data');
    if (userJson != null) {
      try {
        _currentUser = UserModel.fromJson(jsonDecode(userJson));
      } catch (_) {}
    }
  }

  Future<void> setBaseUrl(String url) async {
    _baseUrl = url.replaceAll(RegExp(r'/+$'), '');
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('base_url', _baseUrl);
  }

  String _apiUrl(String path) {
    final base = _baseUrl.endsWith('/') ? _baseUrl : '$_baseUrl/';
    return '$base${path.startsWith('/') ? path.substring(1) : path}';
  }

  Map<String, String> _headers([bool withCsrf = false]) {
    final headers = <String, String>{
      'Content-Type': 'application/json',
      'Accept': 'application/json',
    };
    if (_cookie != null && _cookie!.isNotEmpty) {
      headers['Cookie'] = _cookie!;
    }
    if (withCsrf && _csrfToken != null && _csrfToken!.isNotEmpty) {
      headers['X-CSRF-Token'] = _csrfToken!;
    }
    return headers;
  }

  static String parseErrorMessage(dynamic data, String fallback) {
    if (data == null) return fallback;
    if (data is Map) {
      final err = data['error'];
      if (err is String && err.isNotEmpty) return err;
      if (err is Map) {
        if (err['message'] is String && (err['message'] as String).isNotEmpty) {
          return err['message'];
        }
        if (err['fields'] is Map && (err['fields'] as Map).isNotEmpty) {
          return (err['fields'] as Map).values.first.toString();
        }
        if (err['fields'] is List && (err['fields'] as List).isNotEmpty) {
          return (err['fields'] as List).first.toString();
        }
      }
      final meta = data['meta'];
      if (meta is Map) {
        if (meta['fields'] is Map && (meta['fields'] as Map).isNotEmpty) {
          return (meta['fields'] as Map).values.first.toString();
        }
        if (meta['fields'] is List && (meta['fields'] as List).isNotEmpty) {
          return (meta['fields'] as List).first.toString();
        }
      }
      final msg = data['message'];
      if (msg is String && msg.isNotEmpty) return msg;
    } else if (data is String && data.isNotEmpty) {
      return data;
    }
    return fallback;
  }

  String _parseErrorMessage(dynamic data, String fallback) => parseErrorMessage(data, fallback);

  Future<void> _saveCookies(http.Response response) async {
    final rawCookie = response.headers['set-cookie'];
    if (rawCookie != null && rawCookie.isNotEmpty) {
      // Server bisa mengirim beberapa wagw_sid; yang terakhir adalah sesi yang berlaku.
      final matches = RegExp(r'wagw_sid=[^;,]+').allMatches(rawCookie).toList();
      if (matches.isNotEmpty) {
        _cookie = matches.last.group(0);
        final prefs = await SharedPreferences.getInstance();
        await prefs.setString('session_cookie', _cookie!);
      }
    }
  }

  // --------------------------------------------------------------------------
  // AUTH
  // --------------------------------------------------------------------------
  Future<Map<String, dynamic>> login(String username, String password) async {
    final uri = Uri.parse(_apiUrl('/api/v1/auth/login'));
    try {
      final res = await http.post(
        uri,
        headers: _headers(),
        body: jsonEncode({'username': username, 'password': password}),
      );

      await _saveCookies(res);
      final data = jsonDecode(res.body);

      if (res.statusCode == 200 && data['success'] == true) {
        _csrfToken = data['data']['csrf'];
        _currentUser = UserModel.fromJson(data['data']['user']);

        final prefs = await SharedPreferences.getInstance();
        if (_csrfToken != null) await prefs.setString('csrf_token', _csrfToken!);
        await prefs.setString('user_data', jsonEncode(_currentUser!.toJson()));

        // Async validate session — do not block login on this
        validateSession().ignore();
        return {'ok': true, 'user': _currentUser};
      } else {
        final err = data['error'];
        final errMsg = (err is Map) ? (err['message'] ?? 'Login gagal') : (err?.toString() ?? 'Login gagal');
        return {
          'ok': false,
          'error': errMsg,
        };
      }
    } catch (e, st) {
      if (kDebugMode) {
        print('[LOGIN ERROR] $e\n$st');
      }
      return {'ok': false, 'error': 'Koneksi gagal ke $_baseUrl: $e'};
    }
  }

  /// Login atau registrasi via Google ID Token (Mobile App Google Sign In)
  Future<Map<String, dynamic>> loginWithGoogle({
    required String idToken,
    String action = 'auto',
    String? username,
    String? fullName,
    String? phone,
    String? gender,
    String? birthDate,
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/auth/google'));
    try {
      final body = <String, dynamic>{
        'credential': idToken,
        'action': action,
      };
      if (username != null && username.isNotEmpty) body['username'] = username;
      if (fullName != null && fullName.isNotEmpty) body['full_name'] = fullName;
      if (phone != null && phone.isNotEmpty) body['phone'] = phone;
      if (gender != null && gender.isNotEmpty) body['gender'] = gender;
      if (birthDate != null && birthDate.isNotEmpty) body['birth_date'] = birthDate;

      final res = await http.post(
        uri,
        headers: _headers(),
        body: jsonEncode(body),
      );

      await _saveCookies(res);
      final data = jsonDecode(res.body);

      if (res.statusCode == 200 && data['success'] == true) {
        _csrfToken = data['data']['csrf'];
        _currentUser = UserModel.fromJson(data['data']['user']);

        final prefs = await SharedPreferences.getInstance();
        if (_csrfToken != null) await prefs.setString('csrf_token', _csrfToken!);
        await prefs.setString('user_data', jsonEncode(_currentUser!.toJson()));

        validateSession().ignore();
        return {'ok': true, 'user': _currentUser};
      } else {
        final err = data['error'];
        final errMsg = (err is Map) ? (err['message'] ?? 'Login Google gagal') : (err?.toString() ?? 'Login Google gagal');
        final isUnregistered = data['meta']?['unregistered'] == true ||
            data['data']?['unregistered'] == true ||
            data['unregistered'] == true;
        final googleProfile = data['meta']?['google_profile'] ??
            data['data']?['google_profile'] ??
            data['google_profile'];

        return {
          'ok': false,
          'error': errMsg,
          'unregistered': isUnregistered,
          'google_profile': googleProfile,
        };
      }
    } catch (e, st) {
      if (kDebugMode) {
        print('[GOOGLE LOGIN ERROR] $e\n$st');
      }
      return {'ok': false, 'error': 'Koneksi gagal ke $_baseUrl: $e'};
    }
  }

  Future<Map<String, dynamic>> register({
    required String username,
    required String password,
    required String phone,
    String fullName = '',
    String? gender,
    String? birthDate,
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/auth/register'));
    try {
      final body = <String, dynamic>{
        'username': username,
        'password': password,
        'phone': phone,
      };
      if (fullName.isNotEmpty) body['full_name'] = fullName;
      if (gender != null && gender.isNotEmpty) body['gender'] = gender;
      if (birthDate != null && birthDate.isNotEmpty) body['birth_date'] = birthDate;

      final res = await http.post(
        uri,
        headers: _headers(),
        body: jsonEncode(body),
      );
      final data = jsonDecode(res.body);
      if ((res.statusCode == 200 || res.statusCode == 201) && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      } else {
        return {
          'ok': false,
          'error': _parseErrorMessage(data, 'Pendaftaran gagal'),
        };
      }
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi gagal: $e'};
    }
  }

  Future<bool> validateSession() async {
    if (_cookie == null || _csrfToken == null) {
      return false;
    }

    try {
      final uri = Uri.parse(_apiUrl('/api/v1/auth/me'));
      final res = await http.get(uri, headers: _headers(true))
          .timeout(const Duration(seconds: 10));
      final data = jsonDecode(res.body);

      if (res.statusCode == 200 && data['success'] == true) {
        // /auth/me mengembalikan field user langsung di data (tidak dibungkus 'user').
        _currentUser = UserModel.fromJson(data['data']);
        final prefs = await SharedPreferences.getInstance();
        await prefs.setString('user_data', jsonEncode(_currentUser!.toJson()));
        return true;
      } else {
        await logout();
        return false;
      }
    } catch (_) {
      await logout();
      return false;
    }
  }

  /// Sinkronkan profil user terbaru dari server (/api/v1/auth/me) tanpa logout jika gagal
  Future<UserModel?> refreshCurrentUser() async {
    try {
      final uri = Uri.parse(_apiUrl('/api/v1/auth/me'));
      final res = await http.get(uri, headers: _headers(true))
          .timeout(const Duration(seconds: 10));
      final data = jsonDecode(res.body);

      if (res.statusCode == 200 && data['success'] == true) {
        final updated = UserModel.fromJson(data['data']);
        await updateCurrentUserLocal(updated);
        return updated;
      }
    } catch (_) {}
    return _currentUser;
  }

  Future<void> logout() async {
    try {
      final uri = Uri.parse(_apiUrl('/api/v1/auth/logout'));
      await http.post(uri, headers: _headers(true));
    } catch (_) {}

    _currentUser = null;
    _csrfToken = null;
    _cookie = null;

    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('csrf_token');
    await prefs.remove('session_cookie');
    await prefs.remove('user_data');
  }

  // --------------------------------------------------------------------------
  // PERANGKAT
  // --------------------------------------------------------------------------
  Future<List<DeviceModel>> getDevices({String? search}) async {
    String path = '/api/v1/devices?limit=200';
    if (search != null && search.trim().isNotEmpty) {
      path += '&search=${Uri.encodeComponent(search.trim())}';
    }
    final uri = Uri.parse(_apiUrl(path));
    try {
      final res = await http.get(uri, headers: _headers());
      if (res.statusCode == 200) {
        final json = jsonDecode(res.body);
        if (json['success'] == true && json['data']?['items'] != null) {
          final list = json['data']['items'] as List;
          return list.map((e) => DeviceModel.fromJson(e)).toList();
        }
      }
    } catch (_) {}
    return [];
  }

  Future<Map<String, dynamic>> getDeviceQr(int id) async {
    final uri = Uri.parse(_apiUrl('/api/v1/devices/$id/qr'));
    try {
      final res = await http.get(uri, headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal memuat QR')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> createDevice({
    required String deviceCode,
    required String name,
    String? phoneNumber,
    String? deviceId,
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/devices'));
    try {
      final body = <String, dynamic>{
        'device_code': deviceCode,
        'name': name,
      };
      if (phoneNumber != null && phoneNumber.trim().isNotEmpty) {
        body['phone_number'] = phoneNumber.trim();
      }
      if (deviceId != null && deviceId.trim().isNotEmpty) {
        body['device_id'] = deviceId.trim();
      }
      final res = await http.post(
        uri,
        headers: _headers(true),
        body: jsonEncode(body),
      );
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 || res.statusCode == 201) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal membuat device')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> updateDevice(int id, {
    String? name,
    String? deviceCode,
    String? phoneNumber,
    String? notes,
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/devices/$id'));
    try {
      final body = <String, dynamic>{};
      if (name != null) body['name'] = name;
      if (deviceCode != null) body['device_code'] = deviceCode;
      if (phoneNumber != null) body['phone_number'] = phoneNumber;
      if (notes != null) body['notes'] = notes;

      final res = await http.put(
        uri,
        headers: _headers(true),
        body: jsonEncode(body),
      );
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal memperbarui device')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> updateDeviceId(int oldId, String newId) async {
    final uri = Uri.parse(_apiUrl('/api/v1/devices/$oldId/device-id'));
    try {
      final res = await http.put(
        uri,
        headers: _headers(true),
        body: jsonEncode({'device_id': newId}),
      );
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal mengubah Device ID')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> restartDevice(int id) async {
    final uri = Uri.parse(_apiUrl('/api/v1/devices/$id/restart'));
    try {
      final res = await http.post(uri, headers: _headers(true));
      final data = jsonDecode(res.body);
      if ((res.statusCode == 200 || res.statusCode == 202) && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal me-restart device')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> deleteDevice(int id) async {
    final uri = Uri.parse(_apiUrl('/api/v1/devices/$id'));
    try {
      final res = await http.delete(uri, headers: _headers(true));
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal menghapus device')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> requestPairingCode(int deviceId, String phoneNumber) async {
    final cleanPhone = phoneNumber.replaceAll(RegExp(r'\D'), '');
    if (cleanPhone.length < 9) {
      return {'ok': false, 'error': 'Nomor WhatsApp tidak valid (minimal 9 digit)'};
    }

    final uri = Uri.parse(_apiUrl('/api/v1/devices/$deviceId/pairing-code'));
    try {
      final res = await http.post(
        uri,
        headers: _headers(true),
        body: jsonEncode({'phone_number': cleanPhone}),
      );
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        final code = data['data']?['code'];
        return {
          'ok': true,
          'code': code,
          'phone': cleanPhone,
          'message': data['data']?['message'],
        };
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal meminta kode pairing')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> getPairingCode(int deviceId) async {
    final uri = Uri.parse(_apiUrl('/api/v1/devices/$deviceId/pairing-code'));
    try {
      final res = await http.get(uri, headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal memuat kode')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  // --------------------------------------------------------------------------
  // KIRIM PESAN & LAPORAN
  // --------------------------------------------------------------------------
  Future<Map<String, dynamic>> sendMessage({
    required String deviceCode,
    required String to,
    required String text,
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/send-message'));
    try {
      final res = await http.post(
        uri,
        headers: _headers(true),
        body: jsonEncode({
          'device_code': deviceCode,
          'to': to,
          'text': text,
        }),
      );
      final data = jsonDecode(res.body);
      if ((res.statusCode == 200 || res.statusCode == 202) && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      } else {
        return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal mengirim pesan')};
      }
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> getLaporan({int limit = 50}) async {
    final uri = Uri.parse(_apiUrl('/api/v1/messages?limit=$limit'));
    try {
      final res = await http.get(uri, headers: _headers());
      if (res.statusCode == 200) {
        final data = jsonDecode(res.body);
        if (data['success'] == true) {
          final items = data['data']?['items'] ?? [];
          return {'ok': true, 'items': items};
        }
      }
    } catch (_) {}
    return {'ok': false, 'items': []};
  }

  // --------------------------------------------------------------------------
  // 1. BUKU KONTAK (PHONEBOOK)
  // --------------------------------------------------------------------------
  /// Riwayat WA Sender: antrean manual (source=manual), sama seperti halaman kirim di PHP.
  Future<({List<Map<String, dynamic>> items, int total})> getSendHistory({String q = '', int limit = 20, int offset = 0}) async {
    final uri = Uri.parse(_apiUrl('/api/v1/queue')).replace(queryParameters: {
      'source': 'manual',
      'limit': '$limit',
      'offset': '$offset',
      if (q.isNotEmpty) 'q': q,
    });
    try {
      final res = await http.get(uri, headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data is Map && data['success'] == true && data['data'] is Map) {
        final items = List<Map<String, dynamic>>.from(data['data']['items'] ?? []);
        return (items: items, total: (data['data']['total'] as num?)?.toInt() ?? items.length);
      }
    } catch (_) {}
    return (items: <Map<String, dynamic>>[], total: 0);
  }

  Future<List<ContactModel>> getContacts({String q = '', int limit = 100}) async {
    final uri = Uri.parse(_apiUrl('/api/v1/contacts?personal=1&limit=$limit&search=$q'));
    try {
      final res = await http.get(uri, headers: _headers());
      if (res.statusCode == 200) {
        final data = jsonDecode(res.body);
        if (data['success'] == true && data['data']?['items'] != null) {
          final list = data['data']['items'] as List;
          return list.map((e) => ContactModel.fromJson(e)).toList();
        }
      }
    } catch (_) {}
    return [];
  }

  /// Statistik kontak (no_name, with_name, total).
  Future<Map<String, dynamic>> getContactStats() async {
    try {
      final res = await http.get(Uri.parse(_apiUrl('/api/v1/contacts/stats')), headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return Map<String, dynamic>.from(data['data'] ?? {});
      }
    } catch (_) {}
    return {};
  }

  /// Kontak dengan filter lengkap & pagination persis PageContacts di web.
  Future<({List<ContactModel> items, int total})> getContactsPage({
    int limit = 20,
    int offset = 0,
    String? search,
    String? source,
    String? category,
    String? dateFrom,
    String? dateTo,
  }) async {
    final q = <String, String>{
      'personal': '1',
      'limit': '$limit',
      'offset': '$offset',
    };
    if (search != null && search.isNotEmpty) q['search'] = search;
    if (source != null && source.isNotEmpty) q['source'] = source;
    if (category != null && category.isNotEmpty) q['category'] = category;
    if (dateFrom != null && dateFrom.isNotEmpty) q['date_from'] = dateFrom;
    if (dateTo != null && dateTo.isNotEmpty) q['date_to'] = dateTo;

    final uri = Uri.parse(_apiUrl('/api/v1/contacts')).replace(queryParameters: q);
    try {
      final res = await http.get(uri, headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        final list = (data['data']?['items'] as List? ?? []).map((e) => ContactModel.fromJson(e)).toList();
        final total = (data['data']?['total'] as num?)?.toInt() ?? list.length;
        return (items: list, total: total);
      }
    } catch (_) {}
    return (items: <ContactModel>[], total: 0);
  }

  Future<Map<String, dynamic>> addContact({
    required String phone,
    required String name,
    String? category,
    bool isBlacklisted = false,
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/contacts'));
    try {
      final res = await http.post(
        uri,
        headers: _headers(true),
        body: jsonEncode({
          'phone_number': phone,
          'display_name': name,
          if (category != null && category.isNotEmpty) 'category': category,
          'is_blacklisted': isBlacklisted,
        }),
      );
      final data = jsonDecode(res.body);
      if ((res.statusCode == 200 || res.statusCode == 201) && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal menambah kontak')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> updateContact(
    int id, {
    String? name,
    String? category,
    bool? isBlacklisted,
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/contacts/$id'));
    try {
      final body = <String, dynamic>{};
      if (name != null) body['display_name'] = name;
      if (category != null) body['category'] = category;
      if (isBlacklisted != null) body['is_blacklisted'] = isBlacklisted;

      final res = await http.put(uri, headers: _headers(true), body: jsonEncode(body));
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal memperbarui kontak')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> deleteContact(int id) async {
    final uri = Uri.parse(_apiUrl('/api/v1/contacts/$id'));
    try {
      final res = await http.delete(uri, headers: _headers(true));
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true, 'message': data['data']?['message'] ?? 'Kontak dihapus'};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal menghapus kontak')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> createContactCategory(String label) async {
    final uri = Uri.parse(_apiUrl('/api/v1/contacts/categories'));
    try {
      final res = await http.post(uri, headers: _headers(true), body: jsonEncode({'label': label}));
      final data = jsonDecode(res.body);
      if ((res.statusCode == 200 || res.statusCode == 201) && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal menambah kategori')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> deleteContactCategory(String value) async {
    final uri = Uri.parse(_apiUrl('/api/v1/contacts/categories/$value'));
    try {
      final res = await http.delete(uri, headers: _headers(true));
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal menghapus kategori')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  // --------------------------------------------------------------------------
  // USER MANAGEMENT (/api/v1/accounts)
  // --------------------------------------------------------------------------
  Future<List<Map<String, dynamic>>> getAccounts() async {
    try {
      final res = await http.get(Uri.parse(_apiUrl('/api/v1/accounts')), headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return List<Map<String, dynamic>>.from(data['data'] ?? []);
      }
    } catch (_) {}
    return [];
  }

  Future<Map<String, dynamic>> createAccount({
    required String username,
    required String password,
    required String fullName,
    required String role,
    String? subscriptionTier,
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/accounts'));
    try {
      final body = <String, dynamic>{
        'username': username,
        'password': password,
        'full_name': fullName,
        'role': role,
      };
      if (subscriptionTier != null && subscriptionTier.isNotEmpty) {
        body['subscription_tier'] = subscriptionTier;
      }
      final res = await http.post(uri, headers: _headers(true), body: jsonEncode(body));
      final data = jsonDecode(res.body);
      if ((res.statusCode == 200 || res.statusCode == 201) && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal menambah user')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> updateAccount(
    int id, {
    String? fullName,
    String? role,
    String? status,
    String? newPassword,
    String? subscriptionTier,
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/accounts/$id'));
    try {
      final body = <String, dynamic>{};
      if (fullName != null) body['full_name'] = fullName;
      if (role != null) body['role'] = role;
      if (status != null) body['status'] = status;
      if (newPassword != null && newPassword.isNotEmpty) body['new_password'] = newPassword;
      if (subscriptionTier != null && subscriptionTier.isNotEmpty) {
        body['subscription_tier'] = subscriptionTier;
      }

      final res = await http.put(uri, headers: _headers(true), body: jsonEncode(body));
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal memperbarui user')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> deleteAccount(int id) async {
    final uri = Uri.parse(_apiUrl('/api/v1/accounts/$id'));
    try {
      final res = await http.delete(uri, headers: _headers(true));
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true, 'message': data['data']?['message'] ?? 'Akun dihapus'};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal menghapus akun')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  // --------------------------------------------------------------------------
  // SERVER MANAGEMENT (/api/v1/servers)
  // --------------------------------------------------------------------------
  Future<List<Map<String, dynamic>>> getServers() async {
    try {
      final res = await http.get(Uri.parse(_apiUrl('/api/v1/servers')), headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return List<Map<String, dynamic>>.from(data['data'] ?? []);
      }
    } catch (_) {}
    return [];
  }

  Future<Map<String, dynamic>> createServer({
    required String name,
    required String host,
    required int port,
    String status = 'standby',
    String notes = '',
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/servers'));
    try {
      final res = await http.post(
        uri,
        headers: _headers(true),
        body: jsonEncode({
          'name': name,
          'host': host,
          'port': port,
          'status': status,
          'notes': notes,
        }),
      );
      final data = jsonDecode(res.body);
      if ((res.statusCode == 200 || res.statusCode == 201) && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal menambah server')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> updateServer(
    int id, {
    String? name,
    String? host,
    int? port,
    String? status,
    String? notes,
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/servers/$id'));
    try {
      final body = <String, dynamic>{};
      if (name != null) body['name'] = name;
      if (host != null) body['host'] = host;
      if (port != null) body['port'] = port;
      if (status != null) body['status'] = status;
      if (notes != null) body['notes'] = notes;

      final res = await http.put(uri, headers: _headers(true), body: jsonEncode(body));
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal memperbarui server')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> activateServer(int id) async {
    final uri = Uri.parse(_apiUrl('/api/v1/servers/$id/activate'));
    try {
      final res = await http.post(uri, headers: _headers(true));
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal mengaktifkan server')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> deleteServer(int id) async {
    final uri = Uri.parse(_apiUrl('/api/v1/servers/$id'));
    try {
      final res = await http.delete(uri, headers: _headers(true));
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal menghapus server')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> testServerConnection(String host, int port) async {
    final uri = Uri.parse(_apiUrl('/api/v1/servers/test-connection'));
    try {
      final res = await http.post(uri, headers: _headers(true), body: jsonEncode({'host': host, 'port': port}));
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal tes koneksi')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  // --------------------------------------------------------------------------
  // SETTINGS & SYSTEM CONFIG (/api/v1/settings)
  // --------------------------------------------------------------------------
  Future<Map<String, dynamic>> getSettings() async {
    try {
      final res = await http.get(Uri.parse(_apiUrl('/api/v1/settings')), headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return Map<String, dynamic>.from(data['data'] ?? {});
      }
    } catch (_) {}
    return {};
  }

  Future<Map<String, dynamic>> updateSettings(Map<String, dynamic> patch) async {
    final uri = Uri.parse(_apiUrl('/api/v1/settings'));
    try {
      final res = await http.put(uri, headers: _headers(true), body: jsonEncode(patch));
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal menyimpan pengaturan')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> saveGeminiKey(String key) async {
    final uri = Uri.parse(_apiUrl('/api/v1/auth/gemini-key'));
    try {
      final res = await http.put(uri, headers: _headers(true), body: jsonEncode({'api_key': key}));
      dynamic data;
      try {
        data = jsonDecode(res.body);
      } catch (_) {
        data = null;
      }
      if (res.statusCode == 200 && data is Map && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal menyimpan kunci')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> revealGeminiKey(String password) async {
    final uri = Uri.parse(_apiUrl('/api/v1/auth/gemini-key/reveal'));
    try {
      final res = await http.post(uri, headers: _headers(true), body: jsonEncode({'password': password}));
      dynamic data;
      try {
        data = jsonDecode(res.body);
      } catch (_) {
        data = null;
      }
      if (res.statusCode == 200 && data is Map && data['success'] == true) {
        final d = data['data'];
        final apiKey = (d is Map) ? d['api_key']?.toString() : null;
        return {'ok': true, 'api_key': apiKey};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal melihat kunci')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  Future<Map<String, dynamic>> clearGeminiKey() async {
    final uri = Uri.parse(_apiUrl('/api/v1/auth/gemini-key'));
    try {
      final res = await http.put(uri, headers: _headers(true), body: jsonEncode({'clear': true}));
      dynamic data;
      try {
        data = jsonDecode(res.body);
      } catch (_) {
        data = null;
      }
      if (res.statusCode == 200 && data is Map && data['success'] == true) {
        return {'ok': true};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal menghapus kunci')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  /// Unggah foto profil pengguna ke server hosting (/api/v1/auth/avatar-upload).
  Future<Map<String, dynamic>> uploadAvatar(String filePath) async {
    final uri = Uri.parse(_apiUrl('/api/v1/auth/avatar-upload'));
    try {
      final req = http.MultipartRequest('POST', uri);
      final headers = _headers(true);
      headers.remove('Content-Type'); // MultipartRequest menetapkan boundary sendiri
      req.headers.addAll(headers);

      req.files.add(await http.MultipartFile.fromPath('avatar', filePath));
      final streamedRes = await req.send();
      final res = await http.Response.fromStream(streamedRes);
      final data = jsonDecode(res.body);

      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true, 'avatar_url': data['data']?['avatar_url']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal mengunggah foto profil')};
    } catch (e) {
      return {'ok': false, 'error': 'Gagal unggah foto: $e'};
    }
  }

  /// Update profil pengguna (nama lengkap, nama bisnis, avatar_url)
  Future<Map<String, dynamic>> updateProfile({
    required String fullName,
    String? businessName,
    String? avatarUrl,
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/auth/profile'));
    try {
      final body = <String, dynamic>{
        'full_name': fullName,
      };
      if (businessName != null) body['business_name'] = businessName;
      if (avatarUrl != null) body['avatar_url'] = avatarUrl;

      final res = await http.post(uri, headers: _headers(true), body: jsonEncode(body));
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return {'ok': true, 'data': data['data']};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal memperbarui profil')};
    } catch (e) {
      return {'ok': false, 'error': 'Koneksi error: $e'};
    }
  }

  // --------------------------------------------------------------------------
  // 2. WA BLAST / BROADCAST
  // --------------------------------------------------------------------------
  /// Statistik blast & schedule (sama dengan Api.blastStats di blast.js).
  Future<Map<String, dynamic>> getBlastStats() async {
    try {
      final res = await http.get(Uri.parse(_apiUrl('/api/v1/blast/stats')), headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) return Map<String, dynamic>.from(data['data']);
    } catch (_) {}
    return {};
  }

  /// Daftar kampanye dengan filter bulan/tahun/tanggal/cari dan pagination.
  Future<({List<BlastCampaignModel> items, int total})> getBlastCampaignsPage({
    int limit = 20,
    int offset = 0,
    Map<String, String> filter = const {},
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/blast/campaigns')).replace(queryParameters: {
      'limit': '$limit',
      'offset': '$offset',
      ...filter,
    });
    try {
      final res = await http.get(uri, headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data is Map && data['success'] == true && data['data'] is Map && data['data']['items'] is List) {
        final items = (data['data']['items'] as List).map((e) => BlastCampaignModel.fromJson(e)).toList();
        return (items: items, total: (data['data']['total'] as num?)?.toInt() ?? items.length);
      }
    } catch (_) {}
    return (items: <BlastCampaignModel>[], total: 0);
  }

  /// Buat blast/jadwal. Payload sama persis dengan submit() di blast.js.
  /// [recipients] berisi {phone, name} (name boleh kosong).
  Future<({bool ok, String? error, dynamic data})> createBlast({
    required String deviceCode,
    required String message,
    required List<Map<String, String>> recipients,
    required int delayMinSec,
    required int delayMaxSec,
    String? name,
    String? startAt,
    String recurrenceType = 'once',
    String recurrenceDays = '',
  }) {
    return _write('POST', '/api/v1/blast/campaigns', {
      if (name != null && name.isNotEmpty) 'name': name,
      'device_code': deviceCode,
      'message': message,
      'recipients': recipients,
      'delay_min_sec': delayMinSec,
      'delay_max_sec': delayMaxSec,
      if (startAt != null && startAt.isNotEmpty) 'start_at': startAt,
      'recurrence_type': recurrenceType,
      'recurrence_days': recurrenceDays,
    });
  }

  Future<({bool ok, String? error, dynamic data})> cancelBlast(int id) =>
      _write('POST', '/api/v1/blast/campaigns/$id/cancel');

  Future<({bool ok, String? error, dynamic data})> releasePendingBlast(int id) =>
      _write('POST', '/api/v1/blast/$id/release-pending');

  /// Nomor tujuan kampanye (detail modal). Sama dengan Api.blastRecipients di blast.js.
  Future<({List<Map<String, dynamic>> items, int total})> getBlastRecipients(int campaignId,
      {int limit = 20, int offset = 0}) async {
    final uri = Uri.parse(_apiUrl('/api/v1/blast/campaigns/$campaignId/recipients')).replace(queryParameters: {
      'limit': '$limit',
      'offset': '$offset',
    });
    try {
      final res = await http.get(uri, headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data is Map && data['success'] == true && data['data'] is Map) {
        final items = List<Map<String, dynamic>>.from(data['data']['items'] ?? []);
        return (items: items, total: (data['data']['total'] as num?)?.toInt() ?? items.length);
      }
    } catch (_) {}
    return (items: <Map<String, dynamic>>[], total: 0);
  }

  /// Nomor WA pemilik untuk meneruskan balasan: {items, selected}.
  Future<({List<String> items, String selected})> getBlastOwners() async {
    try {
      final res = await http.get(Uri.parse(_apiUrl('/api/v1/blast/owners')), headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data is Map && data['success'] == true && data['data'] is Map) {
        return (
          items: List<String>.from(data['data']['items'] ?? []),
          selected: (data['data']['selected'] ?? '').toString(),
        );
      }
    } catch (_) {}
    return (items: <String>[], selected: '');
  }

  Future<({bool ok, String? error, dynamic data})> addBlastOwner(String number) =>
      _write('POST', '/api/v1/blast/owners', {'number': number});

  Future<({bool ok, String? error, dynamic data})> selectBlastOwner(String number) =>
      _write('PUT', '/api/v1/blast/owners/selected', {'number': number});

  Future<({bool ok, String? error, dynamic data})> forwardBlastFeedback(int recipientId) =>
      _write('POST', '/api/v1/blast/feedbacks/$recipientId/forward');

  /// Daftar jadwal (dulu halaman Jadwal di PHP): device_code, status, q, date_from, date_to.
  Future<({List<Map<String, dynamic>> items, int total})> getSchedules({
    int limit = 20,
    int offset = 0,
    Map<String, String> filter = const {},
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/schedules')).replace(queryParameters: {
      'limit': '$limit',
      'offset': '$offset',
      ...filter,
    });
    try {
      final res = await http.get(uri, headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data is Map && data['success'] == true && data['data'] is Map) {
        final items = List<Map<String, dynamic>>.from(data['data']['items'] ?? []);
        return (items: items, total: (data['data']['total'] as num?)?.toInt() ?? items.length);
      }
    } catch (_) {}
    return (items: <Map<String, dynamic>>[], total: 0);
  }

  Future<({bool ok, String? error, dynamic data})> cancelSchedule(int id) =>
      _write('POST', '/api/v1/schedules/$id/cancel');

  Future<({bool ok, String? error, dynamic data})> deleteSchedule(int id) =>
      _write('DELETE', '/api/v1/schedules/$id');

  /// Pratinjau impor jadwal dari file (tidak menulis apa pun di server).
  Future<({bool ok, String? error, dynamic data})> previewScheduleImport(Map<String, dynamic> body) =>
      _write('POST', '/api/v1/schedules/preview', body);

  /// Daftar ringkas template untuk picker: [{id, name}].
  Future<List<Map<String, dynamic>>> getTemplatePicker() async {
    try {
      final res = await http.get(Uri.parse(_apiUrl('/api/v1/templates/picker')), headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return List<Map<String, dynamic>>.from(data['data']['items'] ?? []);
      }
    } catch (_) {}
    return [];
  }

  /// Isi lengkap satu template (untuk pilih dan preview).
  Future<Map<String, dynamic>?> getTemplate(int id) async {
    try {
      final res = await http.get(Uri.parse(_apiUrl('/api/v1/templates/$id')), headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) return Map<String, dynamic>.from(data['data']);
    } catch (_) {}
    return null;
  }

  Future<({bool ok, String? error, dynamic data})> createTemplate(String name, String body) =>
      _write('POST', '/api/v1/templates', {'name': name, 'body': body});

  /// Daftar lengkap template (sama dengan halaman Template di PHP): cari, rentang tanggal, pagination.
  Future<({List<Map<String, dynamic>> items, int total})> getTemplates({
    int limit = 20,
    int offset = 0,
    Map<String, String> filter = const {},
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/templates')).replace(queryParameters: {
      'limit': '$limit',
      'offset': '$offset',
      ...filter,
    });
    try {
      final res = await http.get(uri, headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data is Map && data['success'] == true && data['data'] is Map) {
        final items = List<Map<String, dynamic>>.from(data['data']['items'] ?? []);
        return (items: items, total: (data['data']['total'] as num?)?.toInt() ?? items.length);
      }
    } catch (_) {}
    return (items: <Map<String, dynamic>>[], total: 0);
  }

  /// Pratinjau dari server: hasilnya persis yang akan terkirim. Nilai contoh nama=Budi, nomor=628...
  Future<({bool ok, String? error, dynamic data})> previewTemplate(String body) =>
      _write('POST', '/api/v1/templates/preview', {
        'body': body,
        'values': {'nama': 'Budi', 'nomor': '6281234567890'},
      });

  Future<({bool ok, String? error, dynamic data})> updateTemplate(int id, String name, String body) =>
      _write('PUT', '/api/v1/templates/$id', {'name': name, 'body': body});

  Future<({bool ok, String? error, dynamic data})> deleteTemplate(int id) =>
      _write('DELETE', '/api/v1/templates/$id');

  /// Daftar antrean pesan (sama dengan halaman Antrean di PHP): device, status, sumber, cari, tanggal.
  Future<({List<Map<String, dynamic>> items, int total})> getQueue({
    int limit = 20,
    int offset = 0,
    Map<String, String> filter = const {},
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/queue')).replace(queryParameters: {
      'limit': '$limit',
      'offset': '$offset',
      ...filter,
    });
    try {
      final res = await http.get(uri, headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data is Map && data['success'] == true && data['data'] is Map) {
        final items = List<Map<String, dynamic>>.from(data['data']['items'] ?? []);
        return (items: items, total: (data['data']['total'] as num?)?.toInt() ?? items.length);
      }
    } catch (_) {}
    return (items: <Map<String, dynamic>>[], total: 0);
  }

  /// Statistik antrean: pending, processing, sent, failed, cancelled, total.
  Future<Map<String, dynamic>> getQueueStats() async {
    try {
      final res = await http.get(Uri.parse(_apiUrl('/api/v1/queue/stats')), headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) return Map<String, dynamic>.from(data['data']);
    } catch (_) {}
    return {};
  }

  /// Kontak personal aktif (bukan blacklist) untuk picker blast.
  Future<({List<Map<String, dynamic>> items, int total})> getPersonalContacts({
    int limit = 500,
    int offset = 0,
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/contacts')).replace(queryParameters: {
      'personal': '1',
      'blacklisted': '0',
      'limit': '$limit',
      'offset': '$offset',
    });
    try {
      final res = await http.get(uri, headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data is Map && data['success'] == true && data['data'] is Map) {
        final items = List<Map<String, dynamic>>.from(data['data']['items'] ?? []);
        return (items: items, total: (data['data']['total'] as num?)?.toInt() ?? items.length);
      }
    } catch (_) {}
    return (items: <Map<String, dynamic>>[], total: 0);
  }

  /// Kategori kontak: [{value, label, usage}].
  Future<List<Map<String, dynamic>>> getContactCategories() async {
    try {
      final res = await http.get(Uri.parse(_apiUrl('/api/v1/contacts/categories')), headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return List<Map<String, dynamic>>.from(data['data'] ?? []);
      }
    } catch (_) {}
    return [];
  }

  Future<Map<String, dynamic>?> getChatVolume(String range) async {
    final uri = Uri.parse(_apiUrl('/api/v1/home/chat-volume?range=$range'));
    try {
      final res = await http.get(uri, headers: _headers());
      if (res.statusCode == 200) {
        final data = jsonDecode(res.body);
        if (data['success'] == true && data['data'] != null) {
          return Map<String, dynamic>.from(data['data']);
        }
      }
    } catch (_) {}
    return null;
  }

  /// Data laporan untuk preview/tabel. Mengembalikan {headers, rows, title}.
  Future<Map<String, dynamic>?> getReportData(String module, {Map<String, String> filter = const {}}) async {
    final q = {'type': module, ...filter};
    final uri = Uri.parse(_apiUrl('/api/v1/reports/data')).replace(queryParameters: q);
    try {
      final res = await http.get(uri, headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data['success'] == true) {
        return Map<String, dynamic>.from(data['data']);
      }
    } catch (_) {}
    return null;
  }

  /// Unduh file laporan (xlsx/csv) sebagai byte mentah.
  Future<List<int>?> downloadReport(String module, String format, {Map<String, String> filter = const {}}) async {
    final q = {'type': module, 'format': format, ...filter};
    final uri = Uri.parse(_apiUrl('/api/v1/reports/export')).replace(queryParameters: q);
    try {
      final res = await http.get(uri, headers: _headers());
      if (res.statusCode == 200) return res.bodyBytes;
    } catch (_) {}
    return null;
  }

  /// Aksi tulis (POST/PUT/DELETE) ke endpoint bot. Mengembalikan (ok, pesan error).
  Future<({bool ok, String? error, dynamic data})> _write(String method, String path, [Map<String, dynamic>? body]) async {
    final uri = Uri.parse(_apiUrl(path));
    final payload = body == null ? null : jsonEncode(body);
    try {
      final http.Response res = switch (method) {
        'POST' => await http.post(uri, headers: _headers(true), body: payload),
        'PUT' => await http.put(uri, headers: _headers(true), body: payload),
        'DELETE' => await http.delete(uri, headers: _headers(true)),
        _ => throw ArgumentError(method),
      };
      final data = res.body.isEmpty ? null : jsonDecode(res.body);
      if (res.statusCode >= 200 && res.statusCode < 300 && data?['success'] == true) {
        return (ok: true, error: null, data: data['data']);
      }
      final err = data?['error'];
      final msg = err is Map ? err['message']?.toString() : err?.toString();
      return (ok: false, error: msg ?? 'Gagal (${res.statusCode})', data: null);
    } catch (e) {
      return (ok: false, error: 'Koneksi gagal: $e', data: null);
    }
  }

  // ----- Rule kata kunci (manual) -----
  Future<({bool ok, String? error, dynamic data})> createReply(int deviceId, Map<String, dynamic> body) =>
      _write('POST', '/api/v1/devices/$deviceId/replies', body);
  Future<({bool ok, String? error, dynamic data})> updateReply(int id, Map<String, dynamic> body) =>
      _write('PUT', '/api/v1/replies/$id', body);
  Future<({bool ok, String? error, dynamic data})> toggleReply(int id) =>
      _write('PUT', '/api/v1/replies/$id/toggle');
  Future<({bool ok, String? error, dynamic data})> deleteReply(int id) =>
      _write('DELETE', '/api/v1/replies/$id');

  // ----- Rule AI -----
  Future<({bool ok, String? error, dynamic data})> createAiRule(int deviceId, String instruction) =>
      _write('POST', '/api/v1/devices/$deviceId/ai-rules', {'instruction': instruction});
  Future<({bool ok, String? error, dynamic data})> updateAiRule(int id, String instruction) =>
      _write('PUT', '/api/v1/ai-rules/$id', {'instruction': instruction});
  Future<({bool ok, String? error, dynamic data})> toggleAiRule(int id) =>
      _write('PUT', '/api/v1/ai-rules/$id/toggle');
  Future<({bool ok, String? error, dynamic data})> deleteAiRule(int id) =>
      _write('DELETE', '/api/v1/ai-rules/$id');

  // ----- Menu Flow Bot -----
  Future<({bool ok, String? error, dynamic data})> installFlowBot(int deviceId, String botName, String orgName) =>
      _write('POST', '/api/v1/devices/$deviceId/flow-bot/install', {'bot_name': botName, 'org_name': orgName});

  Future<HomeOverview?> getHomeOverview() async {
    final uri = Uri.parse(_apiUrl('/api/v1/home/overview'));
    try {
      final res = await http.get(uri, headers: _headers());
      if (res.statusCode == 200) {
        final data = jsonDecode(res.body);
        if (data['success'] == true && data['data'] != null) {
          return HomeOverview.fromJson(data['data']);
        }
      }
    } catch (_) {}
    return null;
  }

  // --------------------------------------------------------------------------
  Future<BotRulePage> getBotRulesPage({int limit = 20, int offset = 0, String q = ''}) async {
    final uri = Uri.parse(_apiUrl('/api/v1/bot/rules')).replace(queryParameters: {
      'limit': '$limit',
      'offset': '$offset',
      if (q.isNotEmpty) 'q': q,
    });
    try {
      final res = await http.get(uri, headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data is Map && data['success'] == true && data['data'] is Map && data['data']['items'] is List) {
        final items = (data['data']['items'] as List).map((e) => BotRuleModel.fromJson(e)).toList();
        return BotRulePage(items: items, total: (data['data']['total'] as num?)?.toInt() ?? items.length);
      }
    } catch (_) {}
    return const BotRulePage(items: [], total: 0);
  }

  Future<List<BotRuleModel>> getBotRules({int limit = 50}) async {
    final uri = Uri.parse(_apiUrl('/api/v1/bot/rules?limit=$limit'));
    try {
      final res = await http.get(uri, headers: _headers());
      if (res.statusCode == 200) {
        final data = jsonDecode(res.body);
        if (data['success'] == true && data['data']?['items'] != null) {
          final list = data['data']['items'] as List;
          return list.map((e) => BotRuleModel.fromJson(e)).toList();
        }
      }
    } catch (_) {}
    return [];
  }

  // --------------------------------------------------------------------------
  // App Customizer (Banner & Icon Kustom)
  // --------------------------------------------------------------------------
  Future<Map<String, dynamic>?> getAppCustomizer() async {
    final prefs = await SharedPreferences.getInstance();
    final uri = Uri.parse(_apiUrl('/api/v1/app/customizer'));
    try {
      final res = await http.get(uri, headers: _headers());
      if (res.statusCode == 200) {
        final data = jsonDecode(res.body);
        if (data['success'] == true && data['data'] != null) {
          final map = Map<String, dynamic>.from(data['data']);
          await prefs.setString('app_customizer_cache', jsonEncode(map));
          return map;
        }
      }
    } catch (_) {}

    // Fallback ke local cache jika offline atau gagal konek
    final cached = prefs.getString('app_customizer_cache');
    if (cached != null) {
      try {
        return Map<String, dynamic>.from(jsonDecode(cached));
      } catch (_) {}
    }
    return null;
  }

  // --------------------------------------------------------------------------
  // BILLING & PAYMENT GATEWAY (PAYWUZ)
  // --------------------------------------------------------------------------
  Future<Map<String, dynamic>> getBillingConfig() async {
    final uri = Uri.parse(_apiUrl('/api/v1/billing/config'));
    try {
      final res = await http.get(uri, headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data is Map && data['success'] == true && data['data'] is Map) {
        return {'ok': true, 'data': Map<String, dynamic>.from(data['data'])};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal memuat konfigurasi paket')};
    } catch (e) {
      return {'ok': false, 'error': 'Gagal terhubung ke server: $e'};
    }
  }

  Future<Map<String, dynamic>> createBillingInvoice({
    required String plan,
    required String paymentMethod,
  }) async {
    final uri = Uri.parse(_apiUrl('/api/v1/billing/create'));
    try {
      final res = await http.post(
        uri,
        headers: _headers(true),
        body: jsonEncode({
          'plan': plan,
          'payment_method': paymentMethod,
        }),
      );
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data is Map && data['success'] == true && data['data'] is Map) {
        return {'ok': true, 'data': Map<String, dynamic>.from(data['data'])};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal membuat tagihan pembayaran')};
    } catch (e) {
      return {'ok': false, 'error': 'Gagal membuat tagihan: $e'};
    }
  }

  Future<Map<String, dynamic>> getBillingStatus(String orderId) async {
    final uri = Uri.parse(_apiUrl('/api/v1/billing/status/${Uri.encodeComponent(orderId)}'));
    try {
      final res = await http.get(uri, headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data is Map && data['success'] == true && data['data'] is Map) {
        final d = Map<String, dynamic>.from(data['data']);
        if (d['status'] == 'paid') {
          await refreshCurrentUser();
        }
        return {'ok': true, 'data': d};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal memeriksa status pembayaran')};
    } catch (e) {
      return {'ok': false, 'error': 'Gagal memeriksa status: $e'};
    }
  }

  Future<Map<String, dynamic>> cancelBillingInvoice(String orderId) async {
    final uri = Uri.parse(_apiUrl('/api/v1/billing/cancel/${Uri.encodeComponent(orderId)}'));
    try {
      final res = await http.post(uri, headers: _headers(true), body: jsonEncode({}));
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data is Map && data['success'] == true) {
        return {'ok': true};
      }
      return {'ok': false, 'error': _parseErrorMessage(data, 'Gagal membatalkan tagihan')};
    } catch (e) {
      return {'ok': false, 'error': 'Gagal membatalkan: $e'};
    }
  }

  Future<List<Map<String, dynamic>>> getBillingHistory() async {
    final uri = Uri.parse(_apiUrl('/api/v1/billing/history'));
    try {
      final res = await http.get(uri, headers: _headers());
      final data = jsonDecode(res.body);
      if (res.statusCode == 200 && data is Map && data['success'] == true && data['data'] is List) {
        return (data['data'] as List).map((e) => Map<String, dynamic>.from(e as Map)).toList();
      }
    } catch (_) {}
    return [];
  }
}
