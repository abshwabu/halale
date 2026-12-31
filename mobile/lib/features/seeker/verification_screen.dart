import 'package:flutter/material.dart';
import '../../core/api/api_client.dart';
import '../../core/models/models.dart';
import '../../core/security/device_security_service.dart';
import '../../core/security/screen_privacy_guard.dart';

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
  final _waliIdCtrl = TextEditingController();
  final _familyCodeCtrl = TextEditingController();
  final _imamReasonCtrl = TextEditingController();

  String _maritalStatus = 'never_married';
  int _existingMarriagesCount = 0;
  String _waliRelationship = 'father';
  String? _statusMessage;
  bool _isError = false;
  String? _busyAction;
  late bool _phoneVerified;
  bool _otpSent = false;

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
        SnackBar(
          content: Text(successMessage),
          backgroundColor: Colors.teal,
        ),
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
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _statusMessage = 'Request failed: $e';
        _isError = true;
      });
    } finally {
      if (mounted) {
        setState(() => _busyAction = null);
      }
    }
  }

  Widget _actionButton({
    required String actionKey,
    required String label,
    required VoidCallback onPressed,
    bool filled = false,
  }) {
    final isBusy = _busyAction == actionKey;
    final child = isBusy
        ? const SizedBox(height: 18, width: 18, child: CircularProgressIndicator(strokeWidth: 2))
        : Text(label);

    if (filled) {
      return FilledButton(onPressed: _busyAction == null ? onPressed : null, child: child);
    }
    return ElevatedButton(onPressed: _busyAction == null ? onPressed : null, child: child);
  }

  @override
  Widget build(BuildContext context) {
    final perms = widget.capabilities.permissions;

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
                child: Text('1. Phone OTP Verification', style: TextStyle(fontWeight: FontWeight.bold)),
              ),
              if (_phoneVerified)
                Chip(
                  avatar: const Icon(Icons.verified, color: Colors.teal, size: 18),
                  label: const Text('Verified'),
                  backgroundColor: Colors.teal.shade50,
                ),
            ],
          ),
          TextField(
            controller: _phoneCtrl,
            keyboardType: TextInputType.phone,
            decoration: const InputDecoration(labelText: 'Phone (E.164 e.g. +251911223344)'),
          ),
          const SizedBox(height: 8),
          _actionButton(
            actionKey: 'request_otp',
            label: _otpSent ? 'Resend OTP' : 'Request OTP',
            onPressed: () => _run(
              'request_otp',
              () => widget.apiClient.requestPhoneOtp(_phoneCtrl.text.trim()),
              'OTP SMS sent. Enter the 6-digit code below.',
              onSuccess: () => _otpSent = true,
            ),
          ),
          TextField(
            controller: _otpCtrl,
            keyboardType: TextInputType.number,
            decoration: const InputDecoration(labelText: '6-digit OTP Code'),
          ),
          const SizedBox(height: 8),
          _actionButton(
            actionKey: 'verify_otp',
            label: 'Verify OTP',
            filled: true,
            onPressed: () => _run(
              'verify_otp',
              () => widget.apiClient.verifyPhoneOtp(_phoneCtrl.text.trim(), _otpCtrl.text.trim()),
              'Phone number verified!',
              refreshCapabilities: true,
              onSuccess: () {
                _phoneVerified = true;
                _otpCtrl.clear();
              },
            ),
          ),
          const Divider(height: 32),
          const Text('2. Fayda National ID (18+ Enforced Server-Side)', style: TextStyle(fontWeight: FontWeight.bold)),
          TextField(controller: _faydaIdCtrl, decoration: const InputDecoration(labelText: 'Fayda FIN/FAN')),
          const SizedBox(height: 8),
          _actionButton(
            actionKey: 'national_id',
            label: 'Verify National ID',
            onPressed: () => _run(
              'national_id',
              () => widget.apiClient.verifySeekerNationalId(_faydaIdCtrl.text.trim()),
              'National ID verified.',
              refreshCapabilities: true,
            ),
          ),
          const Divider(height: 32),
          const Text('3. Marital Status (Including Existing Marriages)', style: TextStyle(fontWeight: FontWeight.bold)),
          DropdownButton<String>(
            value: _maritalStatus,
            items: const [
              DropdownMenuItem(value: 'never_married', child: Text('Never Married')),
              DropdownMenuItem(value: 'divorced', child: Text('Divorced')),
              DropdownMenuItem(value: 'widowed', child: Text('Widowed')),
              DropdownMenuItem(value: 'married', child: Text('Married (declare existing marriages)')),
            ],
            onChanged: (v) => setState(() {
              _maritalStatus = v ?? 'never_married';
              _existingMarriagesCount = _maritalStatus == 'married' ? 1 : 0;
            }),
          ),
          _actionButton(
            actionKey: 'marital_status',
            label: 'Save Marital Status',
            onPressed: () => _run(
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
            ),
          ),
          const SizedBox(height: 12),
          _actionButton(
            actionKey: 'submit_review',
            label: 'Submit for Moderator Approval',
            filled: true,
            onPressed: () => _run(
              'submit_review',
              () => widget.apiClient.submitIdentityForReview(),
              'Submitted for manual moderator review.',
              refreshCapabilities: true,
            ),
          ),
          if (perms.canLinkWali) ...[
            const Divider(height: 32),
            const Text('4. Link Your Wali (Required for Female Seekers)', style: TextStyle(fontWeight: FontWeight.bold)),
            TextField(controller: _waliIdCtrl, decoration: const InputDecoration(labelText: 'Wali User ID')),
            TextField(controller: _familyCodeCtrl, decoration: const InputDecoration(labelText: 'Family Group Code (optional)')),
            DropdownButton<String>(
              value: _waliRelationship,
              items: const [
                DropdownMenuItem(value: 'father', child: Text('Father')),
                DropdownMenuItem(value: 'brother', child: Text('Brother')),
                DropdownMenuItem(value: 'paternal_uncle', child: Text('Paternal Uncle')),
                DropdownMenuItem(value: 'paternal_grandfather', child: Text('Paternal Grandfather')),
                DropdownMenuItem(value: 'son', child: Text('Son')),
              ],
              onChanged: (v) => setState(() => _waliRelationship = v ?? 'father'),
            ),
            _actionButton(
              actionKey: 'link_wali',
              label: 'Link Wali',
              onPressed: () => _run(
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
          ],
          if (perms.canRequestImam) ...[
            const Divider(height: 32),
            const Text('No Eligible Family Wali? Request Approved Imam', style: TextStyle(fontWeight: FontWeight.bold)),
            TextField(controller: _imamReasonCtrl, decoration: const InputDecoration(labelText: 'Reason for Imam Request')),
            _actionButton(
              actionKey: 'request_imam',
              label: 'Request Approved Imam',
              onPressed: () => _run(
                'request_imam',
                () => widget.apiClient.requestApprovedImam(_imamReasonCtrl.text.trim()),
                'Imam request submitted for moderator review.',
                refreshCapabilities: true,
              ),
            ),
          ],
        ],
      ),
    );
  }
}
