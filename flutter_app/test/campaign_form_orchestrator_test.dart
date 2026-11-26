import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_app/screens/helpers/campaign_form_orchestrator.dart';

void main() {
  group('CampaignFormOrchestrator Unit Tests', () {
    test('parseManualNumbers correctly parses multiple formats', () {
      const text = '''
08123456789, Budi
08987654321; Siti
08111111111
''';
      final res = CampaignFormOrchestrator.parseManualNumbers(text);
      expect(res.length, 3);
      expect(res[0]['phone'], '08123456789');
      expect(res[0]['name'], 'Budi');
      expect(res[1]['phone'], '08987654321');
      expect(res[1]['name'], 'Siti');
      expect(res[2]['phone'], '08111111111');
      expect(res[2]['name'], '');
    });

    test('findUnknownPlaceholders detects unauthorized placeholders', () {
      const validText = 'Halo {nama}, nomor Anda {nomor}';
      expect(CampaignFormOrchestrator.findUnknownPlaceholders(validText), isEmpty);

      const invalidText = 'Halo {nama}, promo {diskon} untuk kode {voucher}';
      final unknown = CampaignFormOrchestrator.findUnknownPlaceholders(invalidText);
      expect(unknown, contains('diskon'));
      expect(unknown, contains('voucher'));
      expect(unknown, isNot(contains('nama')));
    });

    test('calculateDelay presets and custom calculation', () {
      final preset1m = CampaignFormOrchestrator.calculateDelay(
        preset: '1',
        customH: '',
        customM: '',
        customS: '',
      );
      expect(preset1m?.min, 60);
      expect(preset1m?.max, 119);

      final custom = CampaignFormOrchestrator.calculateDelay(
        preset: 'custom',
        customH: '0',
        customM: '2',
        customS: '30',
      );
      expect(custom?.min, 150);
      expect(custom?.max, 150);

      final tooShort = CampaignFormOrchestrator.calculateDelay(
        preset: 'custom',
        customH: '0',
        customM: '0',
        customS: '2',
      );
      expect(tooShort, isNull);
    });

    test('formatStartAt produces valid timestamp string', () {
      final date = DateTime(2026, 11, 20);
      final formatted = CampaignFormOrchestrator.formatStartAt(date, 9, 30);
      expect(formatted, '2026-11-20 09:30:00');
    });

    test('validateForm catches all invalid edge cases', () {
      final validRecipients = [
        {'phone': '08123456789', 'name': 'Test'}
      ];

      // Missing device
      var err = CampaignFormOrchestrator.validateForm(
        deviceCode: null,
        recipients: validRecipients,
        message: 'Pesan',
        templateBodies: [],
        startDate: null,
        hour: null,
        delay: (min: 60, max: 120),
        recurrence: 'once',
        weeklyDays: {},
      );
      expect(err, anyOf(equals('Pilih device dulu.'), equals('blast.err_pick_device_first')));

      // Empty recipients
      err = CampaignFormOrchestrator.validateForm(
        deviceCode: 'DEV01',
        recipients: [],
        message: 'Pesan',
        templateBodies: [],
        startDate: null,
        hour: null,
        delay: (min: 60, max: 120),
        recurrence: 'once',
        weeklyDays: {},
      );
      expect(err, anyOf(equals('Belum ada nomor tujuan.'), equals('blast.err_no_recipients')));

      // Empty message
      err = CampaignFormOrchestrator.validateForm(
        deviceCode: 'DEV01',
        recipients: validRecipients,
        message: '',
        templateBodies: [],
        startDate: null,
        hour: null,
        delay: (min: 60, max: 120),
        recurrence: 'once',
        weeklyDays: {},
      );
      expect(err, anyOf(equals('Isi pesan dulu.'), equals('blast.err_empty_message')));

      // Weekly without days
      err = CampaignFormOrchestrator.validateForm(
        deviceCode: 'DEV01',
        recipients: validRecipients,
        message: 'Halo {nama}',
        templateBodies: [],
        startDate: null,
        hour: null,
        delay: (min: 60, max: 120),
        recurrence: 'weekly',
        weeklyDays: {},
      );
      expect(err, anyOf(equals('Pilih minimal satu hari pengiriman.'), equals('blast.err_pick_weekly_days')));

      // All valid
      err = CampaignFormOrchestrator.validateForm(
        deviceCode: 'DEV01',
        recipients: validRecipients,
        message: 'Halo {nama}',
        templateBodies: [],
        startDate: null,
        hour: null,
        delay: (min: 60, max: 120),
        recurrence: 'once',
        weeklyDays: {},
      );
      expect(err, isNull);
    });
  });
}
