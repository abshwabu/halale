import 'package:flutter/material.dart';
import 'core/api/api_client.dart';
import 'core/models/models.dart';
import 'core/security/device_security_service.dart';
import 'features/proposals/proposals_screen.dart';
import 'features/seeker/profiles_screen.dart';
import 'features/seeker/verification_screen.dart';
import 'features/wali/wali_verification_screen.dart';

class NikahApp extends StatefulWidget {
  const NikahApp({
    super.key,
    required this.apiClient,
    required this.securityService,
    required this.deviceFingerprint,
  });

  final NikahApiClient apiClient;
  final DeviceSecurityService securityService;
  final String deviceFingerprint;

  @override
  State<NikahApp> createState() => _NikahAppState();
}

class _NikahAppState extends State<NikahApp> {
  UserCapabilities? _capabilities;
  bool _attested = false;
  String? _error;
  int _tabIndex = 0;

  @override
  void initState() {
    super.initState();
    _bootstrap();
  }

  Future<void> _bootstrap() async {
    await widget.securityService.initialize(
      apiClient: widget.apiClient,
      currentScreenName: 'root_shell',
    );

    try {
      final attested = await widget.securityService.attestDevice(
        apiClient: widget.apiClient,
        deviceFingerprint: widget.deviceFingerprint,
      );
      final capabilities = await widget.apiClient.fetchCapabilities();
      setState(() {
        _attested = attested;
        _capabilities = capabilities;
        _error = null;
      });
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    }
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
    if (_error != null) {
      return Scaffold(
        body: Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Text(_error!, textAlign: TextAlign.center),
          ),
        ),
      );
    }

    final caps = _capabilities;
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
          apiClient: widget.apiClient,
          securityService: widget.securityService,
          onUpdated: _bootstrap,
        ),
      ));
    } else {
      tabs.add((
        label: 'Verification',
        icon: Icons.verified_user_outlined,
        screen: SeekerVerificationScreen(
          apiClient: widget.apiClient,
          securityService: widget.securityService,
          capabilities: caps,
          onUpdated: _bootstrap,
        ),
      ));
    }

    if (caps.permissions.canBrowseSeekers) {
      tabs.add((
        label: 'Profiles',
        icon: Icons.people_outline,
        screen: SeekerProfilesScreen(
          apiClient: widget.apiClient,
          capabilities: caps,
        ),
      ));
    }

    tabs.add((
      label: 'Proposals',
      icon: Icons.handshake_outlined,
      screen: ProposalsScreen(
        apiClient: widget.apiClient,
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
            padding: const EdgeInsets.symmetric(horizontal: 12),
            child: Center(
              child: Icon(
                _attested ? Icons.shield : Icons.shield_outlined,
                color: _attested ? Colors.teal : Colors.orange,
              ),
            ),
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
