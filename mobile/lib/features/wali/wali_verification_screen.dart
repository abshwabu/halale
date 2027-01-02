import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import '../../core/api/api_client.dart';
import '../../core/security/device_security_service.dart';
import '../../core/security/screen_privacy_guard.dart';
import '../../core/theme/nikah_theme.dart';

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
  final _fullNameCtrl = TextEditingController();
  final _dobCtrl = TextEditingController(text: '1975-03-10');

  int _step = 0;
  String _documentType = 'kebele_id';
  String? _idFrontPath;
  String? _statusMessage;
  bool _isError = false;
  String? _busyAction;
  bool _otpSent = false;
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
        SnackBar(content: Text(ok), backgroundColor: NikahColors.primary),
      );
      if (refreshCapabilities) {
        widget.onUpdated();
      }
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _statusMessage = e.message;
        _isError = true;
      });
    } finally {
      if (mounted) setState(() => _busyAction = null);
    }
  }

  Widget _btn(String key, String label, VoidCallback onPressed, {bool filled = true}) {
    final child = _busyAction == key
        ? const SizedBox(height: 18, width: 18, child: CircularProgressIndicator(strokeWidth: 2))
        : Text(label);
    return filled
        ? FilledButton(onPressed: _busyAction == null ? onPressed : null, child: child)
        : OutlinedButton(onPressed: _busyAction == null ? onPressed : null, child: child);
  }

  @override
  Widget build(BuildContext context) {
    const steps = ['Phone', 'Fayda ID', 'Device'];

    return ScreenPrivacyGuard(
      securityService: widget.securityService,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_statusMessage != null) ...[
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: _isError ? NikahColors.dangerSoft : NikahColors.primarySoft,
                borderRadius: BorderRadius.circular(12),
              ),
              child: Text(
                _statusMessage!,
                style: TextStyle(
                  fontSize: 13,
                  color: _isError ? NikahColors.danger : NikahColors.primary,
                ),
              ),
            ),
            const SizedBox(height: 16),
          ],
          Row(
            children: List.generate(steps.length, (i) {
              final active = i == _step;
              return Expanded(
                child: GestureDetector(
                  onTap: () => setState(() => _step = i),
                  child: Container(
                    margin: EdgeInsets.only(right: i < steps.length - 1 ? 8 : 0),
                    padding: const EdgeInsets.symmetric(vertical: 10),
                    decoration: BoxDecoration(
                      color: active ? NikahColors.primary : NikahColors.surface,
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: active ? NikahColors.primary : NikahColors.border),
                    ),
                    child: Text(
                      '${i + 1}. ${steps[i]}',
                      textAlign: TextAlign.center,
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: active ? NikahColors.onPrimary : NikahColors.textSecondary,
                      ),
                    ),
                  ),
                ),
              );
            }),
          ),
          const SizedBox(height: 16),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(20),
              child: _buildStep(),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildStep() {
    if (_step == 0) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              const Expanded(
                child: Text('Wali Phone OTP', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
              ),
              if (_phoneVerified)
                const Text('Verified ✓', style: TextStyle(color: NikahColors.primary, fontWeight: FontWeight.w600)),
            ],
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _phoneCtrl,
            keyboardType: TextInputType.phone,
            decoration: const InputDecoration(labelText: 'Wali Phone (+2519...)'),
          ),
          const SizedBox(height: 12),
          _btn(
            'request_otp',
            _otpSent ? 'Resend OTP' : 'Send OTP SMS',
            () => _run(
              'request_otp',
              () => widget.apiClient.requestPhoneOtp(_phoneCtrl.text.trim()),
              'OTP SMS sent.',
              onSuccess: () => _otpSent = true,
            ),
            filled: !_otpSent,
          ),
          if (_otpSent) ...[
            const SizedBox(height: 16),
            TextField(
              controller: _otpCtrl,
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(labelText: '6-digit code'),
            ),
            const SizedBox(height: 12),
            _btn(
              'verify_otp',
              'Verify Code',
              () => _run(
                'verify_otp',
                () => widget.apiClient.verifyPhoneOtp(_phoneCtrl.text.trim(), _otpCtrl.text.trim()),
                'Wali phone verified!',
                refreshCapabilities: true,
                onSuccess: () {
                  _phoneVerified = true;
                  _otpSent = false;
                  _otpCtrl.clear();
                  _step = 1;
                },
              ),
            ),
          ],
        ],
      );
    }

    if (_step == 1) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Text('Wali ID Document (Free KYC)', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(
            value: _documentType,
            decoration: const InputDecoration(labelText: 'ID Type'),
            items: const [
              DropdownMenuItem(value: 'kebele_id', child: Text('Kebele ID')),
              DropdownMenuItem(value: 'fayda_card', child: Text('Fayda Card Photo')),
              DropdownMenuItem(value: 'passport', child: Text('Passport')),
              DropdownMenuItem(value: 'drivers_license', child: Text("Driver's License")),
            ],
            onChanged: (v) => setState(() => _documentType = v ?? 'kebele_id'),
          ),
          const SizedBox(height: 12),
          TextField(controller: _fullNameCtrl, decoration: const InputDecoration(labelText: 'Full Name on ID')),
          const SizedBox(height: 12),
          TextField(controller: _idCtrl, decoration: const InputDecoration(labelText: 'ID Number')),
          const SizedBox(height: 12),
          TextField(controller: _dobCtrl, decoration: const InputDecoration(labelText: 'Date of Birth (YYYY-MM-DD)')),
          const SizedBox(height: 12),
          OutlinedButton.icon(
            onPressed: () async {
              final picked = await ImagePicker().pickImage(source: ImageSource.gallery, imageQuality: 85);
              if (picked != null && mounted) {
                setState(() => _idFrontPath = picked.path);
              }
            },
            icon: Icon(_idFrontPath != null ? Icons.check_circle_outline : Icons.badge_outlined, size: 18),
            label: Text(_idFrontPath != null ? 'ID Photo Selected ✓' : 'Select Wali ID Photo'),
          ),
          const SizedBox(height: 16),
          _btn(
            'national_id',
            'Upload Wali ID',
            () => _run(
              'national_id',
              () async {
                if (_idFrontPath == null) {
                  throw const ApiException(statusCode: 422, message: 'Please select a photo of your ID card first.');
                }
                await widget.apiClient.verifyManualIdDocument(
                  documentType: _documentType,
                  nationalIdNumber: _idCtrl.text.trim(),
                  fullName: _fullNameCtrl.text.trim(),
                  dateOfBirth: _dobCtrl.text.trim(),
                  frontImagePath: _idFrontPath!,
                  isWali: true,
                );
              },
              'Wali ID document uploaded.',
              refreshCapabilities: true,
              onSuccess: () => _step = 2,
            ),
          ),
        ],
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Text('Separate Device & Review', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
        const SizedBox(height: 4),
        const Text(
          'Register your separate device, then submit for the recorded moderator video call.',
          style: TextStyle(fontSize: 13, color: NikahColors.textSecondary),
        ),
        const SizedBox(height: 16),
        _btn(
          'device',
          'Register This Device',
          () => _run('device', () => widget.apiClient.registerWaliDevice(), 'Device registered.'),
          filled: false,
        ),
        const SizedBox(height: 12),
        _btn(
          'submit',
          'Submit for Moderator Review',
          () => _run(
            'submit',
            () => widget.apiClient.submitWaliForReview(),
            'Submitted for moderator video-call review.',
            refreshCapabilities: true,
          ),
        ),
      ],
    );
  }
}
