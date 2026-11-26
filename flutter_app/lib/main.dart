import 'package:flutter/material.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import 'core/theme/app_theme.dart';
import 'core/theme/theme_notifier.dart';
import 'core/router/app_router.dart';
import 'core/router/auth_notifier.dart';
import 'core/widgets/folk_theme_reveal.dart';
import 'providers/device_provider.dart';
import 'providers/home_provider.dart';
import 'providers/blast_provider.dart';
import 'services/api_service.dart';

void main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await EasyLocalization.ensureInitialized();
  await ApiService().init();

  final themeNotifier = ThemeNotifier();
  await themeNotifier.init();

  runApp(
    EasyLocalization(
      supportedLocales: const [Locale('id'), Locale('en')],
      path: 'assets/translations',
      fallbackLocale: const Locale('id'),
      startLocale: const Locale('id'),
      child: WaBlastApp(themeNotifier: themeNotifier),
    ),
  );
}

class WaBlastApp extends StatefulWidget {
  final ThemeNotifier themeNotifier;

  const WaBlastApp({super.key, required this.themeNotifier});

  @override
  State<WaBlastApp> createState() => _WaBlastAppState();
}

class _WaBlastAppState extends State<WaBlastApp> {
  late final AuthNotifier _authNotifier;
  late final DeviceProvider _deviceProvider;
  late final HomeProvider _homeProvider;
  late final BlastProvider _blastProvider;
  late final GoRouter _router;

  @override
  void initState() {
    super.initState();
    _authNotifier = AuthNotifier();
    _deviceProvider = DeviceProvider();
    _homeProvider = HomeProvider();
    _blastProvider = BlastProvider();
    _router = createRouter(_authNotifier);
  }

  @override
  void dispose() {
    _authNotifier.dispose();
    _deviceProvider.dispose();
    _homeProvider.dispose();
    _blastProvider.dispose();
    _router.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return MultiProvider(
      providers: [
        ChangeNotifierProvider<AuthNotifier>.value(value: _authNotifier),
        ChangeNotifierProvider<ThemeNotifier>.value(value: widget.themeNotifier),
        ChangeNotifierProvider<DeviceProvider>.value(value: _deviceProvider),
        ChangeNotifierProvider<HomeProvider>.value(value: _homeProvider),
        ChangeNotifierProvider<BlastProvider>.value(value: _blastProvider),
      ],
      child: Consumer<ThemeNotifier>(
        builder: (ctx, theme, _) => MaterialApp.router(
          title: 'WA-Blast Mobile',
          debugShowCheckedModeBanner: false,
          theme: buildLightTheme(theme.currentPalette),
          darkTheme: buildDarkTheme(theme.currentPalette),
          themeMode: theme.themeMode,
          themeAnimationDuration: Duration.zero,
          routerConfig: _router,
          localizationsDelegates: context.localizationDelegates,
          supportedLocales: context.supportedLocales,
          locale: context.locale,
          builder: (context, child) {
            return FolkThemeRevealOverlay(
              child: child ?? const SizedBox.shrink(),
            );
          },
        ),
      ),
    );
  }
}
