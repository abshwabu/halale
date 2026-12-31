import 'package:flutter/material.dart';
import 'device_security_service.dart';

/// Wraps sensitive screens (photos, supervised chat, identity verification).
/// On iOS, obscures content immediately whenever UIScreen.isCaptured becomes true.
class ScreenPrivacyGuard extends StatelessWidget {
  const ScreenPrivacyGuard({
    super.key,
    required this.securityService,
    required this.child,
  });

  final DeviceSecurityService securityService;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<bool>(
      valueListenable: securityService.isScreenCaptured,
      builder: (context, captured, _) {
        if (!captured) {
          return child;
        }

        return Stack(
          children: [
            child,
            Positioned.fill(
              child: Material(
                color: Colors.black,
                child: Center(
                  child: SingleChildScrollView(
                    padding: const EdgeInsets.all(24),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: const [
                        Icon(Icons.privacy_tip_outlined, color: Colors.white, size: 56),
                        SizedBox(height: 16),
                        Text(
                          'Screen capture detected',
                          style: TextStyle(color: Colors.white, fontSize: 20, fontWeight: FontWeight.bold),
                        ),
                        SizedBox(height: 8),
                        Text(
                          'Photos, identity records, and supervised chats are hidden while screen recording or mirroring is active.',
                          textAlign: TextAlign.center,
                          style: TextStyle(color: Colors.white70),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ],
        );
      },
    );
  }
}
