import 'package:flutter/material.dart';
import '../../core/api/api_client.dart';
import '../../core/models/models.dart';
import '../../core/security/device_security_service.dart';
import '../../core/security/screen_privacy_guard.dart';
import '../../core/theme/nikah_theme.dart';
import '../chat/supervised_chat_screen.dart';
import '../reporting/report_user_screen.dart';

/// Clean proposals view with a visual progress bar, 1 primary action,
/// and a bottom sheet for secondary actions — all driven strictly by server `allowedActions`.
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
      if (!mounted) return;
      setState(() => _proposals = list);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _runAction(Future<void> Function() fn, String message) async {
    try {
      await fn();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(message), backgroundColor: NikahColors.primary),
        );
      }
      await _load();
    } on ApiException catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(e.message), backgroundColor: NikahColors.danger),
        );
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
            title: const Text('Watermarked Photos'),
            content: SizedBox(
              width: 300,
              height: 320,
              child: urls.isEmpty
                  ? const Center(child: Text('No photos uploaded yet.'))
                  : ListView(
                      children: urls
                          .map(
                            (url) => Padding(
                              padding: const EdgeInsets.only(bottom: 12),
                              child: ClipRRect(
                                borderRadius: BorderRadius.circular(12),
                                child: Image.network(url, headers: widget.apiClient.authHeaders),
                              ),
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
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(e.message), backgroundColor: NikahColors.danger),
        );
      }
    }
  }

  void _openMoreSheet(ProposalModel p) {
    final otherUserId = p.requesterId == widget.capabilities.userId ? p.recipientId : p.requesterId;

    showModalBottomSheet<void>(
      context: context,
      backgroundColor: NikahColors.surface,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (ctx) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 12),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (p.allows('approve_photos_seeker'))
                ListTile(
                  leading: const Icon(Icons.photo_outlined),
                  title: const Text('Approve My Photo Release'),
                  onTap: () {
                    Navigator.pop(ctx);
                    _runAction(() => widget.apiClient.approvePhotoReleaseBySeeker(p.id), 'Photo release approved.');
                  },
                ),
              if (p.allows('approve_photos_wali'))
                ListTile(
                  leading: const Icon(Icons.verified_outlined),
                  title: const Text('Wali: Approve Ward Photos'),
                  onTap: () {
                    Navigator.pop(ctx);
                    _runAction(() => widget.apiClient.approvePhotoReleaseByWali(p.id), 'Wali photo release approved.');
                  },
                ),
              if (p.state != 'closed')
                ListTile(
                  leading: const Icon(Icons.visibility_outlined),
                  title: const Text('View Released Photos'),
                  onTap: () {
                    Navigator.pop(ctx);
                    _viewPartnerPhotos(p);
                  },
                ),
              if (p.allows('close'))
                ListTile(
                  leading: const Icon(Icons.close, color: NikahColors.danger),
                  title: const Text('Close Proposal', style: TextStyle(color: NikahColors.danger)),
                  onTap: () {
                    Navigator.pop(ctx);
                    _runAction(
                      () => widget.apiClient.performProposalAction(
                        p.id,
                        'close',
                        body: {'reason': 'Closed by participant.'},
                      ),
                      'Proposal closed.',
                    );
                  },
                ),
              if (widget.capabilities.permissions.canFileReports)
                ListTile(
                  leading: const Icon(Icons.flag_outlined, color: NikahColors.danger),
                  title: const Text('Report User', style: TextStyle(color: NikahColors.danger)),
                  onTap: () {
                    Navigator.pop(ctx);
                    Navigator.push(
                      context,
                      MaterialPageRoute<void>(
                        builder: (_) => ReportUserScreen(
                          apiClient: widget.apiClient,
                          reportedUserId: otherUserId,
                          proposalId: p.id,
                        ),
                      ),
                    );
                  },
                ),
            ],
          ),
        ),
      ),
    );
  }

  ({String label, VoidCallback onPressed})? _primaryActionFor(ProposalModel p) {
    if (p.allows('submit_to_wali')) {
      return (
        label: 'Send to Wali for Review',
        onPressed: () => _runAction(
          () => widget.apiClient.performProposalAction(p.id, 'submit-to-wali'),
          'Submitted to wali.',
        ),
      );
    }
    if (p.allows('wali_approve')) {
      return (
        label: 'Approve & Open Supervised Chat',
        onPressed: () => _runAction(
          () => widget.apiClient.performProposalAction(p.id, 'wali-approve'),
          'Approved for supervised chat.',
        ),
      );
    }
    if (p.allows('open_chat')) {
      return (
        label: 'Open Supervised Chat',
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
      );
    }
    if (p.allows('family_meeting')) {
      return (
        label: 'Advance to Family Meeting',
        onPressed: () => _runAction(
          () => widget.apiClient.performProposalAction(p.id, 'family-meeting'),
          'Advanced to family meeting.',
        ),
      );
    }
    if (p.allows('engage')) {
      return (
        label: 'Confirm Engagement',
        onPressed: () => _runAction(
          () => widget.apiClient.performProposalAction(p.id, 'engage'),
          'Engagement confirmed.',
        ),
      );
    }
    return null;
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_error != null) return Center(child: Text(_error!));

    if (_proposals.isEmpty) {
      return const Center(
        child: Padding(
          padding: EdgeInsets.all(24),
          child: Text(
            'No proposals yet. Browse verified matches to send a serious proposal.',
            textAlign: TextAlign.center,
            style: TextStyle(color: NikahColors.textSecondary),
          ),
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView.separated(
        padding: const EdgeInsets.all(16),
        itemCount: _proposals.length,
        separatorBuilder: (_, __) => const SizedBox(height: 12),
        itemBuilder: (context, index) {
          final p = _proposals[index];
          final primary = _primaryActionFor(p);

          return Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          'Proposal #${p.id}',
                          style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600),
                        ),
                      ),
                      _stateBadge(p.state),
                      IconButton(
                        tooltip: 'More options',
                        onPressed: () => _openMoreSheet(p),
                        icon: const Icon(Icons.more_horiz, size: 20),
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  _stageProgress(p.state),
                  const SizedBox(height: 12),
                  Text(
                    p.intentStatement,
                    style: const TextStyle(fontSize: 14, color: NikahColors.textSecondary, height: 1.4),
                  ),
                  if (primary != null) ...[
                    const SizedBox(height: 16),
                    SizedBox(
                      width: double.infinity,
                      child: FilledButton(
                        onPressed: primary.onPressed,
                        child: Text(primary.label),
                      ),
                    ),
                  ],
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  Widget _stateBadge(String state) {
    final isClosed = state == 'closed';
    final label = state.replaceAll('_', ' ');
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: isClosed ? NikahColors.dangerSoft : NikahColors.primarySoft,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        label,
        style: TextStyle(
          fontSize: 12,
          fontWeight: FontWeight.w600,
          color: isClosed ? NikahColors.danger : NikahColors.primary,
        ),
      ),
    );
  }

  Widget _stageProgress(String state) {
    const stages = ['requested', 'wali_review', 'supervised_chat', 'family_meeting', 'engaged'];
    final current = stages.indexOf(state);
    return Row(
      children: List.generate(stages.length, (i) {
        final reached = current >= i && state != 'closed';
        return Expanded(
          child: Container(
            height: 4,
            margin: EdgeInsets.only(right: i < stages.length - 1 ? 4 : 0),
            decoration: BoxDecoration(
              color: reached ? NikahColors.primary : NikahColors.surfaceMuted,
              borderRadius: BorderRadius.circular(2),
            ),
          ),
        );
      }),
    );
  }
}
