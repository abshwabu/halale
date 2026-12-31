import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:nikah_mobile/core/models/models.dart';
import 'package:nikah_mobile/core/security/device_security_service.dart';
import 'package:nikah_mobile/core/security/screen_privacy_guard.dart';

void main() {
  test('ProposalModel derives allowed actions strictly from server JSON', () {
    final proposal = ProposalModel.fromJson({
      'id': 42,
      'requester_id': 1,
      'recipient_id': 2,
      'wali_id': 3,
      'state': 'wali_review',
      'intent_statement': 'Serious marriage intent.',
      'allowed_actions': ['wali_approve', 'close'],
    });

    expect(proposal.allows('wali_approve'), isTrue);
    expect(proposal.allows('close'), isTrue);
    expect(proposal.allows('engage'), isFalse);
    expect(proposal.allows('submit_to_wali'), isFalse);
  });

  testWidgets('ScreenPrivacyGuard hides sensitive child when iOS screen capture is active', (tester) async {
    final security = DeviceSecurityService();

    await tester.pumpWidget(
      MaterialApp(
        home: ScreenPrivacyGuard(
          securityService: security,
          child: const Text('Sensitive Watermarked Photo'),
        ),
      ),
    );

    expect(find.text('Sensitive Watermarked Photo'), findsOneWidget);
    expect(find.text('Screen capture detected'), findsNothing);

    security.isScreenCaptured.value = true;
    await tester.pump();

    expect(find.text('Screen capture detected'), findsOneWidget);
  });
}
