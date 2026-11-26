import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../router/auth_notifier.dart';
import '../widgets/folk_page_transition.dart';
import '../../screens/splash_screen.dart';
import '../../screens/login_screen.dart';
import '../../screens/register_screen.dart';
import '../../screens/dashboard_shell.dart';
import '../../screens/home_screen.dart';
import '../../screens/devices_screen.dart';
import '../../screens/send_message_screen.dart';
import '../../screens/contacts_screen.dart';
import '../../screens/blast_screen.dart';
import '../../screens/bot_screen.dart';
import '../../screens/reports_screen.dart';
import '../../screens/lainnya_screen.dart';
import '../../screens/template_screen.dart';
import '../../screens/antrean_screen.dart';
import '../../screens/settings_screen.dart';
import '../../screens/users_screen.dart';
import '../../screens/profile_screen.dart';

CustomTransitionPage<void> _buildFolkPage({
  required LocalKey key,
  required Widget child,
}) {
  return CustomTransitionPage<void>(
    key: key,
    child: child,
    transitionDuration: const Duration(milliseconds: 320),
    reverseTransitionDuration: const Duration(milliseconds: 260),
    transitionsBuilder: folkTransitionsBuilder,
  );
}

GoRouter createRouter(AuthNotifier authNotifier) {
  return GoRouter(
    initialLocation: '/splash',
    refreshListenable: authNotifier,
    redirect: (context, state) {
      final isAuth = authNotifier.isAuthenticated;
      final isGoingToAuth = state.matchedLocation == '/login' || state.matchedLocation == '/register';
      final isGoingToSplash = state.matchedLocation == '/splash';

      if (!isAuth && !isGoingToAuth && !isGoingToSplash) {
        return '/login';
      }

      if (isAuth && isGoingToAuth) {
        return '/dashboard/home';
      }

      return null;
    },
    routes: [
      GoRoute(
        path: '/splash',
        pageBuilder: (context, state) => _buildFolkPage(
          key: state.pageKey,
          child: const SplashScreen(),
        ),
      ),
      GoRoute(
        path: '/login',
        pageBuilder: (context, state) => _buildFolkPage(
          key: state.pageKey,
          child: const LoginScreen(),
        ),
      ),
      GoRoute(
        path: '/register',
        pageBuilder: (context, state) => _buildFolkPage(
          key: state.pageKey,
          child: RegisterScreen(
            initialData: state.extra as Map<String, dynamic>?,
          ),
        ),
      ),
      StatefulShellRoute.indexedStack(
        builder: (context, state, navigationShell) => DashboardShell(
          navigationShell: navigationShell,
        ),
        branches: [
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/dashboard/home',
              pageBuilder: (context, state) => _buildFolkPage(
                key: state.pageKey,
                child: const HomeScreen(),
              ),
            ),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/dashboard/devices',
              pageBuilder: (context, state) => _buildFolkPage(
                key: state.pageKey,
                child: const DevicesScreen(),
              ),
            ),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/dashboard/kirim',
              pageBuilder: (context, state) => _buildFolkPage(
                key: state.pageKey,
                child: const SendMessageScreen(),
              ),
            ),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/dashboard/blast',
              pageBuilder: (context, state) => _buildFolkPage(
                key: state.pageKey,
                child: const BlastScreen(),
              ),
            ),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/dashboard/bot',
              pageBuilder: (context, state) => _buildFolkPage(
                key: state.pageKey,
                child: const BotScreen(),
              ),
            ),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/dashboard/contacts',
              pageBuilder: (context, state) => _buildFolkPage(
                key: state.pageKey,
                child: const ContactsScreen(),
              ),
            ),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/dashboard/laporan',
              pageBuilder: (context, state) => _buildFolkPage(
                key: state.pageKey,
                child: const ReportsScreen(),
              ),
            ),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/dashboard/lainnya',
              pageBuilder: (context, state) => _buildFolkPage(
                key: state.pageKey,
                child: const LainnyaScreen(),
              ),
            ),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/dashboard/template',
              pageBuilder: (context, state) => _buildFolkPage(
                key: state.pageKey,
                child: const TemplateScreen(),
              ),
            ),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/dashboard/antrean',
              pageBuilder: (context, state) => _buildFolkPage(
                key: state.pageKey,
                child: const AntreanScreen(),
              ),
            ),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/dashboard/pengaturan',
              pageBuilder: (context, state) => _buildFolkPage(
                key: state.pageKey,
                child: const SettingsScreen(),
              ),
            ),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/dashboard/users',
              pageBuilder: (context, state) => _buildFolkPage(
                key: state.pageKey,
                child: const UsersScreen(),
              ),
            ),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/dashboard/profile',
              pageBuilder: (context, state) => _buildFolkPage(
                key: state.pageKey,
                child: const ProfileScreen(),
              ),
            ),
          ]),
        ],
      ),
    ],
  );
}
