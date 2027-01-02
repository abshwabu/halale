import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import '../../core/api/api_client.dart';
import '../../core/models/models.dart';
import '../../core/security/device_security_service.dart';
import '../../core/security/screen_privacy_guard.dart';
import '../../core/theme/nikah_theme.dart';

class SeekerVerificationScreen extends StatefulWidget {
  const SeekerVerificationScreen({
    super.key,
    required this.apiClient,
    required this.securityService,
    required this.capabilities,
    required this.onUpdated,
  });

  final NikahApiClient apiClient;
  final DeviceSecurityService securityService;
  final UserCapabilities capabilities;
  final VoidCallback onUpdated;

  @override
  State<SeekerVerificationScreen> createState() => _SeekerVerificationScreenState();
}

class _SeekerVerificationScreenState extends State<SeekerVerificationScreen> {
  final _phoneCtrl = TextEditingController();
  final _otpCtrl = TextEditingController();
  final _faydaIdCtrl = TextEditingController();
  final _fullNameCtrl = TextEditingController();
  final _dobCtrl = TextEditingController(text: '1998-05-15');
  final _waliIdCtrl = TextEditingController();
  final _familyCodeCtrl = TextEditingController();
  final _imamReasonCtrl = TextEditingController();

  int _step = 0;
  String _documentType = 'kebele_id';
  String? _idFrontPath;
  String? _selfiePath;
  String _maritalStatus = 'never_married';
  int _existingMarriagesCount = 0;
  String _waliRelationship = 'father';
  String? _statusMessage;
  bool _isError = false;
  String? _busyAction;
  late bool _phoneVerified;
  bool _otpSent = false;
  bool _showPhoneUpdate = false;

  @override
  void initState() {
    super.initState();
    _phoneVerified = widget.capabilities.phoneVerified;
  }

  Future<void> _run(
    String actionKey,
    Future<void> Function() action,
    String successMessage, {
    bool refreshCapabilities = false,
    VoidCallback? onSuccess,
  }) async {
    if (_busyAction != null) return;
    setState(() {
      _busyAction = actionKey;
      _isError = false;
    });

    try {
      await action();
      if (!mounted) return;
      setState(() {
        _statusMessage = successMessage;
        _isError = false;
        onSuccess?.call();
      });
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(successMessage), backgroundColor: NikahColors.primary),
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
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _statusMessage = 'Connection error. Please try again.';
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
    final caps = widget.capabilities;

    return ScreenPrivacyGuard(
      securityService: widget.securityService,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_statusMessage != null) ...[
            _statusBanner(_statusMessage!, isError: _isError),
            const SizedBox(height: 16),
          ],
          if (caps.identityVerified) ...[
            _verifiedSummaryCard(caps),
            const SizedBox(height: 16),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    InkWell(
                      onTap: () => setState(() => _showPhoneUpdate = !_showPhoneUpdate),
                      child: Row(
                        children: [
                          const Icon(Icons.sms_outlined, size: 20, color: NikahColors.primary),
                          const SizedBox(width: 12),
                          const Expanded(
                            child: Text(
                              'Update / Test Phone OTP',
                              style: TextStyle(fontWeight: FontWeight.w600, fontSize: 15),
                            ),
                          ),
                          Icon(
                            _showPhoneUpdate ? Icons.expand_less : Icons.expand_more,
                            color: NikahColors.textSecondary,
                          ),
                        ],
                      ),
                    ),
                    if (_showPhoneUpdate) ...[
                      const SizedBox(height: 16),
                      _phoneOtpSection(),
                    ],
                  ],
                ),
              ),
            ),
          ] else ...[
            _stepHeader(),
            const SizedBox(height: 16),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(20),
                child: _buildCurrentStep(caps),
              ),
            ),
          ],
          if (caps.permissions.canLinkWali || caps.permissions.canRequestImam) ...[
            const SizedBox(height: 16),
            _waliLinkCard(caps),
          ],
        ],
      ),
    );
  }

  Widget _verifiedSummaryCard(UserCapabilities caps) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Container(
                  width: 44,
                  height: 44,
                  decoration: BoxDecoration(
                    color: NikahColors.primarySoft,
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: const Icon(Icons.verified_outlined, color: NikahColors.primary, size: 24),
                ),
                const SizedBox(width: 12),
                const Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Account Verified', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w600)),
                      Text(
                        'You can browse verified matches and send proposals.',
                        style: TextStyle(fontSize: 13, color: NikahColors.textSecondary),
                      ),
                    ],
                  ),
                ),
              ],
            ),
            const Divider(),
            _checkRow('Phone OTP', _phoneVerified),
            const SizedBox(height: 8),
            _checkRow('Fayda National ID (18+)', caps.identityVerified),
            const SizedBox(height: 8),
            _checkRow('Moderator Approval', caps.identityVerified),
            if (caps.gender == 'female') ...[
              const SizedBox(height: 8),
              _checkRow('Verified Wali / Approved Imam', caps.hasVerifiedWali),
            ],
          ],
        ),
      ),
    );
  }

  Widget _checkRow(String label, bool done) {
    return Row(
      children: [
        Icon(
          done ? Icons.check_circle_outline : Icons.radio_button_unchecked,
          size: 20,
          color: done ? NikahColors.primary : NikahColors.textSecondary,
        ),
        const SizedBox(width: 12),
        Expanded(child: Text(label, style: const TextStyle(fontSize: 14))),
        Text(
          done ? 'Verified' : 'Pending',
          style: TextStyle(
            fontSize: 12,
            fontWeight: FontWeight.w600,
            color: done ? NikahColors.primary : NikahColors.textSecondary,
          ),
        ),
      ],
    );
  }

  Widget _stepHeader() {
    const labels = ['Phone', 'Fayda ID', 'Status', 'Submit'];
    return Row(
      children: List.generate(labels.length, (i) {
        final active = i == _step;
        return Expanded(
          child: GestureDetector(
            onTap: () => setState(() => _step = i),
            child: Container(
              margin: EdgeInsets.only(right: i < labels.length - 1 ? 8 : 0),
              padding: const EdgeInsets.symmetric(vertical: 10),
              decoration: BoxDecoration(
                color: active ? NikahColors.primary : NikahColors.surface,
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: active ? NikahColors.primary : NikahColors.border),
              ),
              child: Text(
                '${i + 1}. ${labels[i]}',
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
    );
  }

  Widget _buildCurrentStep(UserCapabilities caps) {
    switch (_step) {
      case 0:
        return _phoneOtpSection();
      case 1:
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Text('ID Document & Selfie (Free KYC)', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
            const SizedBox(height: 4),
            const Text(
              'Stored privately and encrypted. Reviewed by a human moderator to confirm 18+ and one account per person.',
              style: TextStyle(fontSize: 13, color: NikahColors.textSecondary),
            ),
            const SizedBox(height: 16),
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
            TextField(controller: _faydaIdCtrl, decoration: const InputDecoration(labelText: 'ID Number')),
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
              label: Text(_idFrontPath != null ? 'ID Photo Selected ✓' : 'Select ID Card Photo'),
            ),
            const SizedBox(height: 8),
            OutlinedButton.icon(
              onPressed: () async {
                final picked = await ImagePicker().pickImage(source: ImageSource.camera, imageQuality: 85);
                if (picked != null && mounted) {
                  setState(() => _selfiePath = picked.path);
                }
              },
              icon: Icon(_selfiePath != null ? Icons.check_circle_outline : Icons.camera_alt_outlined, size: 18),
              label: Text(_selfiePath != null ? 'Selfie Captured ✓' : 'Take Liveness Selfie'),
            ),
            const SizedBox(height: 16),
            _btn(
              'national_id',
              'Upload ID & Continue',
              () => _run(
                'national_id',
                () async {
                  if (_idFrontPath == null) {
                    throw const ApiException(statusCode: 422, message: 'Please select a photo of your ID card first.');
                  }
                  await widget.apiClient.verifyManualIdDocument(
                    documentType: _documentType,
                    nationalIdNumber: _faydaIdCtrl.text.trim(),
                    fullName: _fullNameCtrl.text.trim(),
                    dateOfBirth: _dobCtrl.text.trim(),
                    frontImagePath: _idFrontPath!,
                  );
                  if (_selfiePath != null) {
                    await widget.apiClient.submitLivenessSelfie(
                      selfiePath: _selfiePath!,
                      challengeToken: 'selfie-${DateTime.now().millisecondsSinceEpoch}',
                    );
                  }
                },
                'ID document uploaded for moderator review.',
                refreshCapabilities: true,
                onSuccess: () => _step = 2,
              ),
            ),
          ],
        );
      case 2:
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Text('Marital Status', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              value: _maritalStatus,
              decoration: const InputDecoration(labelText: 'Current status'),
              items: const [
                DropdownMenuItem(value: 'never_married', child: Text('Never Married')),
                DropdownMenuItem(value: 'divorced', child: Text('Divorced')),
                DropdownMenuItem(value: 'widowed', child: Text('Widowed')),
                DropdownMenuItem(value: 'married', child: Text('Married (declare existing)')),
              ],
              onChanged: (v) => setState(() {
                _maritalStatus = v ?? 'never_married';
                _existingMarriagesCount = _maritalStatus == 'married' ? 1 : 0;
              }),
            ),
            const SizedBox(height: 16),
            _btn(
              'marital_status',
              'Save & Continue',
              () => _run(
                'marital_status',
                () => widget.apiClient.updateMaritalStatus(
                  maritalStatus: _maritalStatus,
                  existingMarriagesCount: _existingMarriagesCount,
                  existingMarriagesDetails: _maritalStatus == 'married'
                      ? [
                          {'married_since_year': 2021, 'spouse_aware': true, 'dependents_count': 0},
                        ]
                      : null,
                ),
                'Marital status saved.',
                onSuccess: () => _step = 3,
              ),
            ),
          ],
        );
      default:
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Text('Submit for Moderator Review', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
            const SizedBox(height: 4),
            const Text(
              'A human moderator will review your verification before unlocking browsing and proposals.',
              style: TextStyle(fontSize: 13, color: NikahColors.textSecondary),
            ),
            const SizedBox(height: 16),
            _btn(
              'submit_review',
              'Submit Application',
              () => _run(
                'submit_review',
                () => widget.apiClient.submitIdentityForReview(),
                'Submitted for manual moderator review.',
                refreshCapabilities: true,
              ),
            ),
          ],
        );
    }
  }

  Widget _phoneOtpSection() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            const Expanded(
              child: Text('Phone Verification', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
            ),
            if (_phoneVerified)
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                decoration: BoxDecoration(
                  color: NikahColors.primarySoft,
                  borderRadius: BorderRadius.circular(20),
                ),
                child: const Text(
                  'Verified ✓',
                  style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: NikahColors.primary),
                ),
              ),
          ],
        ),
        const SizedBox(height: 12),
        TextField(
          controller: _phoneCtrl,
          keyboardType: TextInputType.phone,
          decoration: const InputDecoration(labelText: 'Phone number (+2519...)'),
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
              'Phone verified!',
              refreshCapabilities: true,
              onSuccess: () {
                _phoneVerified = true;
                _otpCtrl.clear();
                _otpSent = false;
                if (!widget.capabilities.identityVerified) {
                  _step = 1;
                }
              },
            ),
          ),
        ],
      ],
    );
  }

  Widget _waliLinkCard(UserCapabilities caps) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Text('Wali Guardian', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
            const SizedBox(height: 4),
            const Text(
              'Female seekers must link a verified wali (or request a moderator-approved imam) before receiving proposals.',
              style: TextStyle(fontSize: 13, color: NikahColors.textSecondary),
            ),
            const SizedBox(height: 16),
            TextField(
              controller: _waliIdCtrl,
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(labelText: 'Wali User ID'),
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              value: _waliRelationship,
              decoration: const InputDecoration(labelText: 'Relationship'),
              items: const [
                DropdownMenuItem(value: 'father', child: Text('Father')),
                DropdownMenuItem(value: 'brother', child: Text('Brother')),
                DropdownMenuItem(value: 'paternal_uncle', child: Text('Paternal Uncle')),
                DropdownMenuItem(value: 'paternal_grandfather', child: Text('Paternal Grandfather')),
                DropdownMenuItem(value: 'son', child: Text('Son')),
              ],
              onChanged: (v) => setState(() => _waliRelationship = v ?? 'father'),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _familyCodeCtrl,
              decoration: const InputDecoration(labelText: 'Family Group Code (optional)'),
            ),
            const SizedBox(height: 12),
            _btn(
              'link_wali',
              'Link Wali',
              () => _run(
                'link_wali',
                () => widget.apiClient.linkWali(
                  waliId: int.parse(_waliIdCtrl.text.trim()),
                  relationship: _waliRelationship,
                  familyGroupCode: _familyCodeCtrl.text.trim(),
                ),
                'Wali link requested.',
                refreshCapabilities: true,
              ),
            ),
            if (caps.permissions.canRequestImam) ...[
              const Divider(),
              TextField(
                controller: _imamReasonCtrl,
                maxLines: 2,
                decoration: const InputDecoration(labelText: 'No eligible wali? Reason for Approved Imam'),
              ),
              const SizedBox(height: 12),
              _btn(
                'request_imam',
                'Request Approved Imam',
                () => _run(
                  'request_imam',
                  () => widget.apiClient.requestApprovedImam(_imamReasonCtrl.text.trim()),
                  'Imam request submitted.',
                  refreshCapabilities: true,
                ),
                filled: false,
              ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _statusBanner(String message, {required bool isError}) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: isError ? NikahColors.dangerSoft : NikahColors.primarySoft,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(
        children: [
          Icon(
            isError ? Icons.error_outline : Icons.check_circle_outline,
            size: 20,
            color: isError ? NikahColors.danger : NikahColors.primary,
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              message,
              style: TextStyle(
                fontSize: 13,
                color: isError ? NikahColors.danger : NikahColors.primary,
                fontWeight: FontWeight.w500,
              ),
            ),
          ),
        ],
      ),
    );
  }
}
