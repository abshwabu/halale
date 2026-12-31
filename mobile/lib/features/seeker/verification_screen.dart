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

  Future<void> _run(Future<void> Function() action, String successMessage) async {
    try {
      await action();
      setState(() => _statusMessage = successMessage);
      widget.onUpdated();
    } on ApiException catch (e) {
      setState(() => _statusMessage = 'Error (${e.statusCode}): ${e.message}');
    }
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
              color: Colors.teal.shade50,
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: Text(_statusMessage!),
              ),
            ),
          const Text('1. Phone OTP Verification', style: TextStyle(fontWeight: FontWeight.bold)),
          TextField(controller: _phoneCtrl, decoration: const InputDecoration(labelText: 'Phone (E.164 e.g. +251911223344)')),
          ElevatedButton(
            onPressed: () => _run(() => widget.apiClient.requestPhoneOtp(_phoneCtrl.text), 'OTP sent.'),
            child: const Text('Request OTP'),
          ),
          TextField(controller: _otpCtrl, decoration: const InputDecoration(labelText: '6-digit OTP Code')),
          ElevatedButton(
            onPressed: () => _run(() => widget.apiClient.verifyPhoneOtp(_phoneCtrl.text, _otpCtrl.text), 'Phone verified.'),
            child: const Text('Verify OTP'),
          ),
          const Divider(height: 32),
          const Text('2. Fayda National ID (18+ Enforced Server-Side)', style: TextStyle(fontWeight: FontWeight.bold)),
          TextField(controller: _faydaIdCtrl, decoration: const InputDecoration(labelText: 'Fayda FIN/FAN')),
          ElevatedButton(
            onPressed: () => _run(() => widget.apiClient.verifySeekerNationalId(_faydaIdCtrl.text), 'National ID verified.'),
            child: const Text('Verify National ID'),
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
          ElevatedButton(
            onPressed: () => _run(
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
            child: const Text('Save Marital Status'),
          ),
          const SizedBox(height: 12),
          FilledButton(
            onPressed: () => _run(() => widget.apiClient.submitIdentityForReview(), 'Submitted for manual moderator review.'),
            child: const Text('Submit for Moderator Approval'),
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
            ElevatedButton(
              onPressed: () => _run(
                () => widget.apiClient.linkWali(
                  waliId: int.parse(_waliIdCtrl.text),
                  relationship: _waliRelationship,
                  familyGroupCode: _familyCodeCtrl.text,
                ),
                'Wali link requested.',
              ),
              child: const Text('Link Wali'),
            ),
          ],
          if (perms.canRequestImam) ...[
            const Divider(height: 32),
            const Text('No Eligible Family Wali? Request Approved Imam', style: TextStyle(fontWeight: FontWeight.bold)),
            TextField(controller: _imamReasonCtrl, decoration: const InputDecoration(labelText: 'Reason for Imam Request')),
            ElevatedButton(
              onPressed: () => _run(
                () => widget.apiClient.requestApprovedImam(_imamReasonCtrl.text),
                'Imam request submitted for moderator review.',
              ),
              child: const Text('Request Approved Imam'),
            ),
          ],
        ],
      ),
    );
  }
}
