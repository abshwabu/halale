import 'package:flutter/material.dart';
import 'app.dart';
import 'core/api/api_client.dart';
import 'core/security/device_security_service.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();

  const apiBaseUrl = String.fromEnvironment('API_BASE_URL', defaultValue: 'http://10.0.2.2:8000');
  const authToken = String.fromEnvironment('API_TOKEN', defaultValue: '');
  const deviceFingerprint = String.fromEnvironment('DEVICE_FINGERPRINT', defaultValue: 'flutter-device-001');

  final apiClient = NikahApiClient(
    baseUrl: apiBaseUrl,
    authToken: authToken,
    deviceFingerprint: deviceFingerprint,
  );

  final securityService = DeviceSecurityService();

  runApp(
    NikahApp(
      apiClient: apiClient,
      securityService: securityService,
      deviceFingerprint: deviceFingerprint,
    ),
  );
}
