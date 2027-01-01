import 'package:flutter/material.dart';
import '../../core/api/api_client.dart';
import '../../core/models/models.dart';
import '../../core/theme/nikah_theme.dart';
import 'matching_setup_screen.dart';

/// Shows mutually compatible opposite-gender matches ranked by compatibility score.
/// Photos remain hidden by default until approved for a specific proposal.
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
  bool _setupComplete = true;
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
      final result = await widget.apiClient.browseCompatibleMatches();
      if (!mounted) return;
      setState(() {
        _profiles = result.matches;
        _setupComplete = result.setupComplete;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _openSetup() async {
    final saved = await Navigator.push<bool>(
      context,
      MaterialPageRoute<bool>(
        builder: (_) => MatchingSetupScreen(apiClient: widget.apiClient),
      ),
    );
    if (saved == true) {
      await _load();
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

    if (!_setupComplete) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Card(
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const Icon(Icons.tune_outlined, size: 40, color: NikahColors.primary),
                  const SizedBox(height: 12),
                  const Text(
                    'Set Up Compatibility Matching',
                    textAlign: TextAlign.center,
                    style: TextStyle(fontSize: 18, fontWeight: FontWeight.w600),
                  ),
                  const SizedBox(height: 8),
                  const Text(
                    'Tell us about yourself and what you are looking for in a spouse so we only show mutually compatible matches.',
                    textAlign: TextAlign.center,
                    style: TextStyle(fontSize: 14, color: NikahColors.textSecondary, height: 1.4),
                  ),
                  const SizedBox(height: 20),
                  FilledButton(
                    onPressed: _openSetup,
                    child: const Text('Set Up About Me & Preferences'),
                  ),
                ],
              ),
            ),
          ),
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  '${_profiles.length} compatible ${_profiles.length == 1 ? 'match' : 'matches'}',
                  style: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600, color: NikahColors.textSecondary),
                ),
              ),
              OutlinedButton.icon(
                onPressed: _openSetup,
                icon: const Icon(Icons.tune_outlined, size: 18),
                label: const Text('My Criteria'),
              ),
            ],
          ),
          const SizedBox(height: 12),
          if (_profiles.isEmpty)
            Card(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  children: [
                    const Text(
                      'No mutually compatible matches right now.',
                      textAlign: TextAlign.center,
                      style: TextStyle(fontWeight: FontWeight.w600),
                    ),
                    const SizedBox(height: 6),
                    const Text(
                      'Try broadening your age, city, or compatibility score criteria.',
                      textAlign: TextAlign.center,
                      style: TextStyle(fontSize: 13, color: NikahColors.textSecondary),
                    ),
                    const SizedBox(height: 16),
                    OutlinedButton(onPressed: _openSetup, child: const Text('Adjust Criteria')),
                  ],
                ),
              ),
            )
          else
            ..._profiles.map((p) => Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: _matchCard(p),
                )),
        ],
      ),
    );
  }

  Widget _matchCard(SeekerProfileSummary p) {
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
                if (p.compatibilityScore != null)
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                    decoration: BoxDecoration(
                      color: NikahColors.primarySoft,
                      borderRadius: BorderRadius.circular(20),
                    ),
                    child: Text(
                      '${p.compatibilityScore}% Match',
                      style: const TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w700,
                        color: NikahColors.primary,
                      ),
                    ),
                  ),
              ],
            ),
            if (p.compatibilityReasons.isNotEmpty) ...[
              const SizedBox(height: 12),
              Wrap(
                spacing: 6,
                runSpacing: 6,
                children: p.compatibilityReasons.take(4).map(_tag).toList(),
              ),
            ],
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
