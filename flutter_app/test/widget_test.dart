import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';
import 'package:flutter_app/core/theme/theme_notifier.dart';
import 'package:flutter_app/core/router/auth_notifier.dart';
import 'package:flutter_app/providers/device_provider.dart';
import 'package:flutter_app/providers/home_provider.dart';
import 'package:flutter_app/providers/blast_provider.dart';

void main() {
  testWidgets('Core providers initialization smoke test', (WidgetTester tester) async {
    final themeNotifier = ThemeNotifier();
    final authNotifier = AuthNotifier();
    final deviceProvider = DeviceProvider();
    final homeProvider = HomeProvider();
    final blastProvider = BlastProvider();

    await tester.pumpWidget(
      MultiProvider(
        providers: [
          ChangeNotifierProvider<ThemeNotifier>.value(value: themeNotifier),
          ChangeNotifierProvider<AuthNotifier>.value(value: authNotifier),
          ChangeNotifierProvider<DeviceProvider>.value(value: deviceProvider),
          ChangeNotifierProvider<HomeProvider>.value(value: homeProvider),
          ChangeNotifierProvider<BlastProvider>.value(value: blastProvider),
        ],
        child: const MaterialApp(
          home: Scaffold(
            body: Text('WA-Blast Providers Ready'),
          ),
        ),
      ),
    );

    expect(find.text('WA-Blast Providers Ready'), findsOneWidget);

    blastProvider.dispose();
    homeProvider.dispose();
    deviceProvider.dispose();
    authNotifier.dispose();
  });
}
