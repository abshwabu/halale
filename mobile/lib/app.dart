import 'package:flutter/material.dart';
import 'core/api/api_client.dart';
import 'core/models/models.dart';
import 'core/security/device_security_service.dart';
import 'core/theme/nikah_theme.dart';
import 'features/auth/login_screen.dart';
import 'features/proposals/proposals_screen.dart';
import 'features/seeker/profiles_screen.dart';
import 'features/seeker/verification_screen.dart';
import 'features/wali/wali_verification_screen.dart';

class NikahApp extends StatefulWidget {
  const NikahApp({
    super.key,
    required this.apiBaseUrl,
    required this.securityService,
    required this.deviceFingerprint,
    this.initialToken = '',
  });

  final String apiBaseUrl;
  final DeviceSecurityService securityService;
  final String deviceFingerprint;
  final String initialToken;

  @override
  State<NikahApp> createState() => _NikahAppState();
}

class _NikahAppState extends State<NikahApp> {
  String _token = '';
  NikahApiClient? _apiClient;
  UserCapabilities? _capabilities;
  bool _attested = false;
  String? _error;
  int _tabIndex = 0;

  @override
  void initState() {
    super.initState();
    _token = widget.initialToken;
    if (_token.isNotEmpty) {
      _attachClientAndBootstrap(_token);
    }
  }

  Future<void> _attachClientAndBootstrap(String token) async {
    final client = NikahApiClient(
      baseUrl: widget.apiBaseUrl,
      authToken: token,
      deviceFingerprint: widget.deviceFingerprint,
    );

    setState(() {
      _token = token;
      _apiClient = client;
      _capabilities = null;
      _error = null;
      _tabIndex = 0;
    });

    await widget.securityService.initialize(
      apiClient: client,
      currentScreenName: 'root_shell',
    );

    try {
      final attested = await widget.securityService.attestDevice(
        apiClient: client,
        deviceFingerprint: widget.deviceFingerprint,
      );
      final capabilities = await client.fetchCapabilities();
      if (!mounted) return;
      setState(() {
        _attested = attested;
        _capabilities = capabilities;
        _error = null;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _error = e.message);
    } catch (_) {
      if (!mounted) return;
      setState(() => _error = 'Could not connect to server.');
    }
  }

  Future<void> _refreshCapabilitiesSilently() async {
    final client = _apiClient;
    if (client == null) return;
    try {
      final capabilities = await client.fetchCapabilities();
      if (!mounted) return;
      setState(() {
        _capabilities = capabilities;
      });
    } catch (_) {}
  }

  Future<void> _logout() async {
    try {
      await _apiClient?.logout();
    } catch (_) {}
    if (!mounted) return;
    setState(() {
      _token = '';
      _apiClient = null;
      _capabilities = null;
      _error = null;
      _tabIndex = 0;
    });
  }

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Nikah',
      debugShowCheckedModeBanner: false,
      theme: NikahTheme.light(),
      home: _buildHome(),
    );
  }

  Widget _buildHome() {
    if (_token.isEmpty || _apiClient == null) {
      return LoginScreen(
        apiBaseUrl: widget.apiBaseUrl,
        deviceFingerprint: widget.deviceFingerprint,
        onLoggedIn: _attachClientAndBootstrap,
      );
    }

    if (_error != null) {
      return Scaffold(
        appBar: AppBar(
          title: const Text('Nikah'),
          actions: [IconButton(onPressed: _logout, icon: const Icon(Icons.logout_outlined))],
        ),
        body: Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(_error!, textAlign: TextAlign.center, style: const TextStyle(color: NikahColors.textSecondary)),
                const SizedBox(height: 16),
                FilledButton(
                  onPressed: () => _attachClientAndBootstrap(_token),
                  child: const Text('Retry'),
                ),
              ],
            ),
          ),
        ),
      );
    }

    final caps = _capabilities;
    final client = _apiClient!;
    if (caps == null) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }

    // Order tabs so verified users land directly on the most useful screen.
    final tabs = <({String label, IconData icon, IconData activeIcon, Widget screen})>[];

    if (caps.permissions.canBrowseSeekers) {
      tabs.add((
        label: 'Matches',
        icon: Icons.people_outline,
        activeIcon: Icons.people,
        screen: SeekerProfilesScreen(
          apiClient: client,
          capabilities: caps,
        ),
      ));
    }

    tabs.add((
      label: 'Proposals',
      icon: Icons.handshake_outlined,
      activeIcon: Icons.handshake,
      screen: ProposalsScreen(
        apiClient: client,
        securityService: widget.securityService,
        capabilities: caps,
      ),
    ));

    if (caps.permissions.canVerifyAsWali) {
      tabs.add((
        label: 'Wali',
        icon: Icons.verified_user_outlined,
        activeIcon: Icons.verified_user,
        screen: WaliVerificationScreen(
          apiClient: client,
          securityService: widget.securityService,
          onUpdated: _refreshCapabilitiesSilently,
        ),
      ));
    } else {
      tabs.add((
        label: 'Verify',
        icon: Icons.verified_user_outlined,
        activeIcon: Icons.verified_user,
        screen: SeekerVerificationScreen(
          apiClient: client,
          securityService: widget.securityService,
          capabilities: caps,
          onUpdated: _refreshCapabilitiesSilently,
        ),
      ));
    }

    final safeIndex = _tabIndex.clamp(0, tabs.length - 1);

    return Scaffold(
      appBar: AppBar(
        title: Text(tabs[safeIndex].label),
        actions: [
          Tooltip(
            message: _attested ? 'Device attested' : 'Device protected (FLAG_SECURE)',
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 8),
              child: Icon(
                Icons.shield_outlined,
                size: 20,
                color: _attested ? NikahColors.primary : NikahColors.textSecondary,
              ),
            ),
          ),
          IconButton(
            tooltip: 'Sign Out',
            onPressed: _logout,
            icon: const Icon(Icons.logout_outlined, size: 20),
          ),
        ],
      ),
      body: AnimatedSwitcher(
        duration: const Duration(milliseconds: 220),
        switchInCurve: Curves.easeOutCubic,
        switchOutCurve: Curves.easeInCubic,
        child: KeyedSubtree(
          key: ValueKey(tabs[safeIndex].label),
          child: tabs[safeIndex].screen,
        ),
      ),
      bottomNavigationBar: Container(
        decoration: const BoxDecoration(
          border: Border(top: BorderSide(color: NikahColors.border)),
        ),
        child: NavigationBar(
          selectedIndex: safeIndex,
          onDestinationSelected: (i) => setState(() => _tabIndex = i),
          destinations: tabs
              .map(
                (t) => NavigationDestination(
                  icon: Icon(t.icon, size: 24),
                  selectedIcon: Icon(t.activeIcon, size: 24, color: NikahColors.primary),
                  label: t.label,
                ),
              )
              .toList(),
        ),
      ),
    );
  }
}
