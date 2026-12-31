import 'package:flutter/material.dart';
import 'core/api/api_client.dart';
import 'core/models/models.dart';
import 'core/security/device_security_service.dart';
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
    } catch (e) {
      if (!mounted) return;
      setState(() => _error = 'Network error: $e');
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
    } catch (_) {
      // Keep existing UI state intact if background refresh fails.
    }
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
      title: 'Nikah Supervised Matchmaking',
      theme: ThemeData(colorSchemeSeed: Colors.teal, useMaterial3: true),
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
          actions: [IconButton(onPressed: _logout, icon: const Icon(Icons.logout))],
        ),
        body: Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(_error!, textAlign: TextAlign.center),
                const SizedBox(height: 12),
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

    // Tabs are derived strictly from server-computed capabilities.
    final tabs = <({String label, IconData icon, Widget screen})>[];

    if (caps.permissions.canVerifyAsWali) {
      tabs.add((
        label: 'Wali Verify',
        icon: Icons.verified_user_outlined,
        screen: WaliVerificationScreen(
          apiClient: client,
          securityService: widget.securityService,
          onUpdated: _refreshCapabilitiesSilently,
        ),
      ));
    } else {
      tabs.add((
        label: 'Verification',
        icon: Icons.verified_user_outlined,
        screen: SeekerVerificationScreen(
          apiClient: client,
          securityService: widget.securityService,
          capabilities: caps,
          onUpdated: _refreshCapabilitiesSilently,
        ),
      ));
    }

    if (caps.permissions.canBrowseSeekers) {
      tabs.add((
        label: 'Profiles',
        icon: Icons.people_outline,
        screen: SeekerProfilesScreen(
          apiClient: client,
          capabilities: caps,
        ),
      ));
    }

    tabs.add((
      label: 'Proposals',
      icon: Icons.handshake_outlined,
      screen: ProposalsScreen(
        apiClient: client,
        securityService: widget.securityService,
        capabilities: caps,
      ),
    ));

    final safeIndex = _tabIndex.clamp(0, tabs.length - 1);

    return Scaffold(
      appBar: AppBar(
        title: Text(tabs[safeIndex].label),
        actions: [
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 8),
            child: Center(
              child: Icon(
                _attested ? Icons.shield : Icons.shield_outlined,
                color: _attested ? Colors.teal : Colors.orange,
              ),
            ),
          ),
          IconButton(
            tooltip: 'Sign Out',
            onPressed: _logout,
            icon: const Icon(Icons.logout),
          ),
        ],
      ),
      body: tabs[safeIndex].screen,
      bottomNavigationBar: NavigationBar(
        selectedIndex: safeIndex,
        onDestinationSelected: (i) => setState(() => _tabIndex = i),
        destinations: tabs
            .map((t) => NavigationDestination(icon: Icon(t.icon), label: t.label))
            .toList(),
      ),
    );
  }
}
