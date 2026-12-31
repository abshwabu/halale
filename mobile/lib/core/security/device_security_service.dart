import 'dart:async';
import 'dart:io' show Platform;
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import '../api/api_client.dart';

class ScreenCaptureEvent {
  const ScreenCaptureEvent({
    required this.eventType,
    required this.isCaptured,
  });

  final String eventType;
  final bool isCaptured;
}

class DeviceSecurityService {
  DeviceSecurityService({
    MethodChannel? methodChannel,
    EventChannel? screenCaptureChannel,
  })  : _methodChannel = methodChannel ?? const MethodChannel('com.nikah.app/security'),
        _screenCaptureChannel =
            screenCaptureChannel ?? const EventChannel('com.nikah.app/screen_capture');

  final MethodChannel _methodChannel;
  final EventChannel _screenCaptureChannel;
  final ValueNotifier<bool> isScreenCaptured = ValueNotifier<bool>(false);

  StreamSubscription<dynamic>? _captureSub;

  Future<void> initialize({
    required NikahApiClient apiClient,
    required String currentScreenName,
  }) async {
    if (!kIsWeb && Platform.isAndroid) {
      await enableAndroidSecureFlag();
    } else if (!kIsWeb && Platform.isIOS) {
      final captured = await _methodChannel.invokeMethod<bool>('isScreenCaptured') ?? false;
      isScreenCaptured.value = captured;

      _captureSub?.cancel();
      _captureSub = _screenCaptureChannel.receiveBroadcastStream().listen((dynamic raw) {
        if (raw is Map) {
          final eventType = (raw['event_type'] ?? 'screenshot').toString();
          final capturedNow = raw['is_captured'] == true;
          isScreenCaptured.value = capturedNow;

          // Audit every iOS screenshot / screen-recording event on the server.
          apiClient.reportScreenCaptureEvent(
            platform: 'ios',
            eventType: eventType,
            screenName: currentScreenName,
          );
        }
      });
    }
  }

  Future<bool> enableAndroidSecureFlag() async {
    final result = await _methodChannel.invokeMethod<bool>('enableSecureFlag');
    return result ?? false;
  }

  /// Runs server-challenged Play Integrity (Android) or App Attest (iOS) verification.
  Future<bool> attestDevice({
    required NikahApiClient apiClient,
    required String deviceFingerprint,
  }) async {
    try {
      final challenge = await apiClient.requestAttestationChallenge();
      final nonce = challenge['nonce'] as String;

      if (!kIsWeb && Platform.isAndroid) {
        final token = await _methodChannel.invokeMethod<String>(
          'requestPlayIntegrityToken',
          {
            'nonce': nonce,
            'cloudProjectNumber': challenge['android_cloud_project_number']?.toString(),
          },
        );

        if (token == null || token.isEmpty) {
          return false;
        }

        return apiClient.verifyAttestation(
          platform: 'android',
          nonce: nonce,
          deviceFingerprint: deviceFingerprint,
          integrityToken: token,
        );
      }

      if (!kIsWeb && Platform.isIOS) {
        final attestation = await _methodChannel.invokeMapMethod<String, dynamic>(
          'attestAppAttest',
          {'nonce': nonce},
        );

        if (attestation == null) {
          return false;
        }

        return apiClient.verifyAttestation(
          platform: 'ios',
          nonce: nonce,
          deviceFingerprint: deviceFingerprint,
          keyId: attestation['key_id'] as String?,
          attestationObject: attestation['attestation_object'] as String?,
          clientDataHash: attestation['client_data_hash'] as String?,
        );
      }

      return false;
    } on PlatformException {
      return false;
    } on MissingPluginException {
      return false;
    } on ApiException {
      return false;
    }
  }

  void dispose() {
    _captureSub?.cancel();
    isScreenCaptured.dispose();
  }
}
