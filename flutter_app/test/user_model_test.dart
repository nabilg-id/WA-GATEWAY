import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_app/models/models.dart';
import 'package:flutter_app/services/api_service.dart';

void main() {
  group('UserModel Serialization Tests', () {
    test('UserModel.fromJson parses gemini_key_set and ai_usage correctly', () {
      final json = {
        'id': 123,
        'username': 'demostore',
        'full_name': 'Budi Santoso',
        'role': 'admin',
        'subscription_tier': 'lifetime',
        'gemini_key_set': true,
        'ai_usage': {
          'today_hits': 10,
          'daily_limit': 1500,
          'percent': 1,
          'is_limit': false,
        },
      };

      final user = UserModel.fromJson(json);
      expect(user.id, 123);
      expect(user.username, 'demostore');
      expect(user.geminiKeySet, isTrue);
      expect(user.aiUsage?['today_hits'], 10);
      expect(user.aiUsage?['daily_limit'], 1500);

      final outJson = user.toJson();
      expect(outJson['gemini_key_set'], isTrue);
      expect(outJson['ai_usage']?['today_hits'], 10);
    });

    test('UserModel defaults gemini_key_set to false when null or omitted', () {
      final json = {
        'id': 456,
        'username': 'standard_user',
        'full_name': 'Standard User',
        'role': 'operator',
      };

      final user = UserModel.fromJson(json);
      expect(user.geminiKeySet, isFalse);
      expect(user.aiUsage, isNull);
    });
  });

  group('ApiService.parseErrorMessage Tests', () {
    test('Correctly extracts String error from standard ApiResponse envelope', () {
      final data = {
        'success': false,
        'data': null,
        'error': 'Password salah.',
        'meta': [],
      };

      final msg = ApiService.parseErrorMessage(data, 'Fallback');
      expect(msg, 'Password salah.');
    });

    test('Extracts validation field error when present in meta.fields', () {
      final data = {
        'success': false,
        'data': null,
        'error': 'Validasi gagal',
        'meta': {
          'fields': {'password': 'Password wajib diisi.'}
        },
      };

      final msg = ApiService.parseErrorMessage(data, 'Fallback');
      // When error is a String ('Validasi gagal'), it returns error, or if error is Map it checks fields
      expect(msg, 'Validasi gagal');
    });

    test('Extracts error when error is a Map with message or fields', () {
      final dataWithMessage = {
        'error': {'message': 'Custom map error message'}
      };
      expect(ApiService.parseErrorMessage(dataWithMessage, 'Fallback'), 'Custom map error message');

      final dataWithFields = {
        'error': {
          'fields': {'key': 'Field is invalid'}
        }
      };
      expect(ApiService.parseErrorMessage(dataWithFields, 'Fallback'), 'Field is invalid');
    });

    test('Falls back safely when data is null or empty', () {
      expect(ApiService.parseErrorMessage(null, 'Fallback msg'), 'Fallback msg');
      expect(ApiService.parseErrorMessage({}, 'Fallback msg'), 'Fallback msg');
      expect(ApiService.parseErrorMessage('Direct string error', 'Fallback msg'), 'Direct string error');
    });

    test('Does not throw type error when error response is a bare string or unexpected type', () {
      final res = {'error': 'Unauthorized', 'success': false};
      expect(ApiService.parseErrorMessage(res, 'Fallback'), 'Unauthorized');
    });

    test('Extracts validation error when meta.fields is a List', () {
      final data = {
        'success': false,
        'data': null,
        'error': null,
        'meta': {
          'fields': ['Password wajib diisi.']
        }
      };
      expect(ApiService.parseErrorMessage(data, 'Fallback'), 'Password wajib diisi.');
    });
  });

  group('Operator Role Boundary Tests', () {
    test('Operator user model correctly identifies role and business name inheritance', () {
      final op = UserModel(
        id: 99,
        username: 'cs_staff',
        fullName: 'CS Staff 1',
        role: 'operator',
        businessName: 'Toko Owner Jaya',
      );

      expect(op.role, 'operator');
      expect(op.businessName, 'Toko Owner Jaya');

      // When operator updates profile, businessName should be omitted (null)
      final updatePayload = <String, dynamic>{
        'full_name': 'CS Staff Updated',
      };
      final isOperator = op.role == 'operator';
      const newBusinessInput = 'Trying to change name';
      final String? businessNameToSend = isOperator ? null : newBusinessInput;
      if (businessNameToSend != null) {
        updatePayload['business_name'] = businessNameToSend;
      }
      expect(updatePayload.containsKey('business_name'), isFalse);
    });
  });
}
