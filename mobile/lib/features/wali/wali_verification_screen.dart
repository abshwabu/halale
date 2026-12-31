import 'package:flutter/material.dart';
import '../../core/api/api_client.dart';
import '../../core/security/device_security_service.dart';
import '../../core/security/screen_privacy_guard.dart';

class WaliVerificationScreen extends StatefulWidget {
  const WaliVerificationScreen({
    super.key,
    required this.apiClient,
    required this.securityService,
    required this.onUpdated,
  });

  final NikahApiClient apiClient;
  final DeviceSecurityService securityService;
  final VoidCallback onUpdated;

  @override
  State<WaliVerificationScreen> createState() => _WaliVerificationScreenState();
}

class _WaliVerificationScreenState extends State<WaliVerificationScreen> {
  final _phoneCtrl = TextEditingController();
  final _otpCtrl = TextEditingController();
  final _idCtrl = TextEditingController();
  String? _statusMessage;

  Future<void> _run(Future<void> Function() fn, String ok) async {
    try {
      await fn();
      setState(() => _statusMessage = ok);
      widget.onUpdated();
    } on ApiException catch (e) {
      setState(() => _statusMessage = 'Error (${e.statusCode}): ${e.message}');
    }
  }

  @override
  Widget build(BuildContext context) {
    return ScreenPrivacyGuard(
      securityService: widget.securityService,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_statusMessage != null)
            Card(
              color: Colors.teal.shade50,
              child: Padding(padding: const EdgeInsets.all(12), child: Text(_statusMessage!)),
            ),
          const Text('Wali Independent Verification', style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
          const SizedBox(height: 8),
          const Text('Phone, National ID, and device must be distinct from the seeker. A recorded moderator video call with consent completes approval.'),
          const SizedBox(height: 16),
          TextField(controller: _phoneCtrl, decoration: const InputDecoration(labelText: 'Wali Phone (E.164)')),
          ElevatedButton(
            onPressed: () => _run(() => widget.apiClient.requestPhoneOtp(_phoneCtrl.text), 'OTP sent.'),
            child: const Text('Request Wali OTP'),
          ),
          TextField(controller: _otpCtrl, decoration: const InputDecoration(labelText: '6-digit OTP')),
          ElevatedButton(
            onPressed: () => _run(() => widget.apiClient.verifyPhoneOtp(_phoneCtrl.text, _otpCtrl.text), 'Wali phone verified.'),
            child: const Text('Verify Wali OTP'),
          ),
          const Divider(height: 32),
          TextField(controller: _idCtrl, decoration: const InputDecoration(labelText: 'Wali Fayda National ID')),
          ElevatedButton(
            onPressed: () => _run(() => widget.apiClient.verifyWaliNationalId(_idCtrl.text), 'Wali National ID verified.'),
            child: const Text('Verify Wali National ID'),
          ),
          const SizedBox(height: 12),
          ElevatedButton(
            onPressed: () => _run(() => widget.apiClient.registerWaliDevice(), 'Wali device registered.'),
            child: const Text('Register Separate Wali Device'),
          ),
          const SizedBox(height: 12),
          FilledButton(
            onPressed: () => _run(() => widget.apiClient.submitWaliForReview(), 'Submitted for moderator video-call verification.'),
            child: const Text('Submit for Moderator Review'),
          ),
        ],
      ),
    );
  }
}
