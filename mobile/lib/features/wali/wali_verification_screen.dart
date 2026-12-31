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
  bool _isError = false;
  String? _busyAction;
  bool _phoneVerified = false;

  Future<void> _run(
    String actionKey,
    Future<void> Function() fn,
    String ok, {
    bool refreshCapabilities = false,
    VoidCallback? onSuccess,
  }) async {
    if (_busyAction != null) return;
    setState(() {
      _busyAction = actionKey;
      _isError = false;
    });
    try {
      await fn();
      if (!mounted) return;
      setState(() {
        _statusMessage = ok;
        _isError = false;
        onSuccess?.call();
      });
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(ok), backgroundColor: Colors.teal),
      );
      if (refreshCapabilities) {
        widget.onUpdated();
      }
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _statusMessage = 'Error (${e.statusCode}): ${e.message}';
        _isError = true;
      });
    } finally {
      if (mounted) {
        setState(() => _busyAction = null);
      }
    }
  }

  Widget _btn(String key, String label, VoidCallback onPressed, {bool filled = false}) {
    final child = _busyAction == key
        ? const SizedBox(height: 18, width: 18, child: CircularProgressIndicator(strokeWidth: 2))
        : Text(label);
    if (filled) {
      return FilledButton(onPressed: _busyAction == null ? onPressed : null, child: child);
    }
    return ElevatedButton(onPressed: _busyAction == null ? onPressed : null, child: child);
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
              color: _isError ? Colors.red.shade50 : Colors.teal.shade50,
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: Row(
                  children: [
                    Icon(
                      _isError ? Icons.error_outline : Icons.check_circle_outline,
                      color: _isError ? Colors.red : Colors.teal,
                    ),
                    const SizedBox(width: 8),
                    Expanded(child: Text(_statusMessage!)),
                  ],
                ),
              ),
            ),
          Row(
            children: [
              const Expanded(
                child: Text('Wali Independent Verification', style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
              ),
              if (_phoneVerified)
                Chip(
                  avatar: const Icon(Icons.verified, color: Colors.teal, size: 18),
                  label: const Text('Verified'),
                  backgroundColor: Colors.teal.shade50,
                ),
            ],
          ),
          const SizedBox(height: 8),
          const Text('Phone, National ID, and device must be distinct from the seeker. A recorded moderator video call with consent completes approval.'),
          const SizedBox(height: 16),
          TextField(
            controller: _phoneCtrl,
            keyboardType: TextInputType.phone,
            decoration: const InputDecoration(labelText: 'Wali Phone (E.164)'),
          ),
          const SizedBox(height: 8),
          _btn(
            'request_otp',
            'Request Wali OTP',
            () => _run(
              'request_otp',
              () => widget.apiClient.requestPhoneOtp(_phoneCtrl.text.trim()),
              'OTP SMS sent.',
            ),
          ),
          TextField(
            controller: _otpCtrl,
            keyboardType: TextInputType.number,
            decoration: const InputDecoration(labelText: '6-digit OTP'),
          ),
          const SizedBox(height: 8),
          _btn(
            'verify_otp',
            'Verify Wali OTP',
            () => _run(
              'verify_otp',
              () => widget.apiClient.verifyPhoneOtp(_phoneCtrl.text.trim(), _otpCtrl.text.trim()),
              'Wali phone verified!',
              refreshCapabilities: true,
              onSuccess: () {
                _phoneVerified = true;
                _otpCtrl.clear();
              },
            ),
            filled: true,
          ),
          const Divider(height: 32),
          TextField(controller: _idCtrl, decoration: const InputDecoration(labelText: 'Wali Fayda National ID')),
          const SizedBox(height: 8),
          _btn(
            'national_id',
            'Verify Wali National ID',
            () => _run(
              'national_id',
              () => widget.apiClient.verifyWaliNationalId(_idCtrl.text.trim()),
              'Wali National ID verified.',
              refreshCapabilities: true,
            ),
          ),
          const SizedBox(height: 12),
          _btn(
            'device',
            'Register Separate Wali Device',
            () => _run(
              'device',
              () => widget.apiClient.registerWaliDevice(),
              'Wali device registered.',
            ),
          ),
          const SizedBox(height: 12),
          _btn(
            'submit',
            'Submit for Moderator Review',
            () => _run(
              'submit',
              () => widget.apiClient.submitWaliForReview(),
              'Submitted for moderator video-call verification.',
              refreshCapabilities: true,
            ),
            filled: true,
          ),
        ],
      ),
    );
  }
}
