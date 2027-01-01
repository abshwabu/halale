import 'package:flutter/material.dart';
import 'app.dart';
import 'core/security/device_security_service.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();

  const apiBaseUrl = String.fromEnvironment('API_BASE_URL', defaultValue: 'https://nikah.yenesuq.com');
  const initialToken = String.fromEnvironment('API_TOKEN', defaultValue: '');
  const deviceFingerprint = String.fromEnvironment('DEVICE_FINGERPRINT', defaultValue: 'flutter-device-001');

  final securityService = DeviceSecurityService();

  runApp(
    NikahApp(
      apiBaseUrl: apiBaseUrl,
      securityService: securityService,
      deviceFingerprint: deviceFingerprint,
      initialToken: initialToken,
    ),
  );
}
