import 'package:flutter/material.dart';
import '../../core/api/api_client.dart';
import '../../core/models/models.dart';
import '../../core/security/device_security_service.dart';
import '../../core/security/screen_privacy_guard.dart';
import '../chat/supervised_chat_screen.dart';
import '../reporting/report_user_screen.dart';

/// Shared proposal management for both Seekers and Walis.
/// Every button is rendered strictly from server-computed `proposal.allowedActions`.
class ProposalsScreen extends StatefulWidget {
  const ProposalsScreen({
    super.key,
    required this.apiClient,
    required this.securityService,
    required this.capabilities,
  });

  final NikahApiClient apiClient;
  final DeviceSecurityService securityService;
  final UserCapabilities capabilities;

  @override
  State<ProposalsScreen> createState() => _ProposalsScreenState();
}

class _ProposalsScreenState extends State<ProposalsScreen> {
  List<ProposalModel> _proposals = const [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final list = await widget.apiClient.listProposals();
      setState(() => _proposals = list);
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      setState(() => _loading = false);
    }
  }

  Future<void> _runAction(Future<void> Function() fn, String message) async {
    try {
      await fn();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
      }
      await _load();
    } on ApiException catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
      }
    }
  }

  Future<void> _viewPartnerPhotos(ProposalModel proposal) async {
    final ownerId = proposal.requesterId == widget.capabilities.userId
        ? proposal.recipientId
        : proposal.requesterId;

    try {
      final urls = await widget.apiClient.fetchSignedPhotoUrls(proposal.id, ownerId);
      if (!mounted) return;
      await showDialog<void>(
        context: context,
        builder: (ctx) => ScreenPrivacyGuard(
          securityService: widget.securityService,
          child: AlertDialog(
            title: const Text('Watermarked Photos (Short-Lived)'),
            content: SizedBox(
              width: 300,
              height: 320,
              child: ListView(
                children: urls
                    .map(
                      (url) => Padding(
                        padding: const EdgeInsets.only(bottom: 12),
                        child: Image.network(url, headers: widget.apiClient.authHeaders),
                      ),
                    )
                    .toList(),
              ),
            ),
            actions: [
              TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Close')),
            ],
          ),
        ),
      );
    } on ApiException catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.message)));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_error != null) return Center(child: Text(_error!));

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView.builder(
        itemCount: _proposals.length,
        itemBuilder: (context, index) {
          final p = _proposals[index];
          final otherUserId = p.requesterId == widget.capabilities.userId ? p.recipientId : p.requesterId;

          return Card(
            margin: const EdgeInsets.all(12),
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Proposal #${p.id} • State: ${p.state}', style: const TextStyle(fontWeight: FontWeight.bold)),
                  const SizedBox(height: 6),
                  Text(p.intentStatement),
                  const SizedBox(height: 10),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      if (p.allows('submit_to_wali'))
                        FilledButton(
                          onPressed: () => _runAction(
                            () => widget.apiClient.performProposalAction(p.id, 'submit-to-wali'),
                            'Submitted to wali.',
                          ),
                          child: const Text('Submit to Wali'),
                        ),
                      if (p.allows('wali_approve'))
                        FilledButton(
                          onPressed: () => _runAction(
                            () => widget.apiClient.performProposalAction(p.id, 'wali-approve'),
                            'Approved for supervised chat.',
                          ),
                          child: const Text('Approve (Wali)'),
                        ),
                      if (p.allows('family_meeting'))
                        FilledButton(
                          onPressed: () => _runAction(
                            () => widget.apiClient.performProposalAction(p.id, 'family-meeting'),
                            'Advanced to family meeting.',
                          ),
                          child: const Text('Family Meeting'),
                        ),
                      if (p.allows('engage'))
                        FilledButton(
                          onPressed: () => _runAction(
                            () => widget.apiClient.performProposalAction(p.id, 'engage'),
                            'Engagement confirmed.',
                          ),
                          child: const Text('Confirm Engagement'),
                        ),
                      if (p.allows('approve_photos_seeker'))
                        OutlinedButton(
                          onPressed: () => _runAction(
                            () => widget.apiClient.approvePhotoReleaseBySeeker(p.id),
                            'Your photo release approved for this proposal.',
                          ),
                          child: const Text('Approve Photo Release'),
                        ),
                      if (p.allows('approve_photos_wali'))
                        OutlinedButton(
                          onPressed: () => _runAction(
                            () => widget.apiClient.approvePhotoReleaseByWali(p.id),
                            'Wali photo release approved.',
                          ),
                          child: const Text('Wali Approve Photos'),
                        ),
                      if (p.state != 'closed')
                        OutlinedButton(
                          onPressed: () => _viewPartnerPhotos(p),
                          child: const Text('View Photos'),
                        ),
                      if (p.allows('open_chat'))
                        FilledButton.tonal(
                          onPressed: () => Navigator.push(
                            context,
                            MaterialPageRoute<void>(
                              builder: (_) => SupervisedChatScreen(
                                proposal: p,
                                apiClient: widget.apiClient,
                                securityService: widget.securityService,
                              ),
                            ),
                          ),
                          child: const Text('Supervised Chat'),
                        ),
                      if (p.allows('close'))
                        TextButton(
                          onPressed: () => _runAction(
                            () => widget.apiClient.performProposalAction(
                              p.id,
                              'close',
                              body: {'reason': 'Closed by participant.'},
                            ),
                            'Proposal closed.',
                          ),
                          child: const Text('Close Proposal'),
                        ),
                      if (widget.capabilities.permissions.canFileReports)
                        TextButton(
                          onPressed: () => Navigator.push(
                            context,
                            MaterialPageRoute<void>(
                              builder: (_) => ReportUserScreen(
                                apiClient: widget.apiClient,
                                reportedUserId: otherUserId,
                                proposalId: p.id,
                              ),
                            ),
                          ),
                          child: const Text('Report'),
                        ),
                    ],
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}
