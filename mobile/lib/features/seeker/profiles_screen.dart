import 'package:flutter/material.dart';
import '../../core/api/api_client.dart';
import '../../core/models/models.dart';
import '../../core/theme/nikah_theme.dart';

/// Clean opposite-gender verified matchmaking list (no swiping, photos hidden by default).
class SeekerProfilesScreen extends StatefulWidget {
  const SeekerProfilesScreen({
    super.key,
    required this.apiClient,
    required this.capabilities,
  });

  final NikahApiClient apiClient;
  final UserCapabilities capabilities;

  @override
  State<SeekerProfilesScreen> createState() => _SeekerProfilesScreenState();
}

class _SeekerProfilesScreenState extends State<SeekerProfilesScreen> {
  List<SeekerProfileSummary> _profiles = const [];
  String? _error;
  bool _loading = true;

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
      final profiles = await widget.apiClient.browseOppositeGenderProfiles();
      if (!mounted) return;
      setState(() => _profiles = profiles);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _sendProposal(SeekerProfileSummary target) async {
    final intentCtrl = TextEditingController();
    final confirmed = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      backgroundColor: NikahColors.surface,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (ctx) => Padding(
        padding: EdgeInsets.fromLTRB(20, 20, 20, MediaQuery.of(ctx).viewInsets.bottom + 20),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              'Propose to ${target.name}',
              style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w600),
            ),
            const SizedBox(height: 4),
            const Text(
              'You may hold only one active proposal at a time.',
              style: TextStyle(fontSize: 13, color: NikahColors.textSecondary),
            ),
            const SizedBox(height: 16),
            TextField(
              controller: intentCtrl,
              maxLines: 3,
              decoration: const InputDecoration(
                labelText: 'Marriage Intent Statement',
                hintText: 'Share your serious nikah intention with family involvement.',
              ),
            ),
            const SizedBox(height: 16),
            FilledButton(
              onPressed: () => Navigator.pop(ctx, true),
              child: const Text('Send Proposal'),
            ),
          ],
        ),
      ),
    );

    if (confirmed != true) return;

    try {
      await widget.apiClient.createProposal(
        recipientId: target.id,
        intentStatement: intentCtrl.text.trim(),
      );
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Marriage proposal sent.'),
            backgroundColor: NikahColors.primary,
          ),
        );
      }
    } on ApiException catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(e.message), backgroundColor: NikahColors.danger),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_error != null) return Center(child: Text(_error!));

    if (_profiles.isEmpty) {
      return const Center(
        child: Text('No verified matches available yet.', style: TextStyle(color: NikahColors.textSecondary)),
      );
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView.separated(
        padding: const EdgeInsets.all(16),
        itemCount: _profiles.length,
        separatorBuilder: (_, __) => const SizedBox(height: 12),
        itemBuilder: (context, index) {
          final p = _profiles[index];
          return Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Container(
                        width: 44,
                        height: 44,
                        decoration: BoxDecoration(
                          color: NikahColors.surfaceMuted,
                          borderRadius: BorderRadius.circular(12),
                        ),
                        child: const Icon(Icons.lock_outline, size: 20, color: NikahColors.textSecondary),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(p.name, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600)),
                            const SizedBox(height: 2),
                            Text(
                              [
                                if (p.city != null) p.city!,
                                if (p.education != null) p.education!,
                              ].join(' • ').isEmpty
                                  ? 'Verified profile'
                                  : [
                                      if (p.city != null) p.city!,
                                      if (p.education != null) p.education!,
                                    ].join(' • '),
                              style: const TextStyle(fontSize: 13, color: NikahColors.textSecondary),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      _tag(p.maritalStatus?.replaceAll('_', ' ') ?? 'Verified'),
                      const SizedBox(width: 8),
                      _tag('Photos private'),
                      if (p.hasWali) ...[
                        const SizedBox(width: 8),
                        _tag('Wali linked'),
                      ],
                    ],
                  ),
                  if (widget.capabilities.permissions.canSendProposals) ...[
                    const SizedBox(height: 16),
                    SizedBox(
                      width: double.infinity,
                      child: FilledButton(
                        onPressed: () => _sendProposal(p),
                        child: const Text('Send Proposal'),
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

  Widget _tag(String text) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: NikahColors.surfaceMuted,
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(text, style: const TextStyle(fontSize: 12, color: NikahColors.textSecondary)),
    );
  }
}
