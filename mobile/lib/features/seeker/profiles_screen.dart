import 'package:flutter/material.dart';
import '../../core/api/api_client.dart';
import '../../core/models/models.dart';

/// Structured opposite-gender matchmaking directory (no swiping, photos hidden by default).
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
      setState(() => _profiles = profiles);
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      setState(() => _loading = false);
    }
  }

  Future<void> _sendProposal(SeekerProfileSummary target) async {
    final intentCtrl = TextEditingController();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Send Marriage Proposal to ${target.name}'),
        content: TextField(
          controller: intentCtrl,
          maxLines: 3,
          decoration: const InputDecoration(
            labelText: 'Serious Marriage Intent Statement',
            hintText: 'State your serious nikah intention with family involvement.',
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Send Proposal')),
        ],
      ),
    );

    if (confirmed != true) return;

    try {
      await widget.apiClient.createProposal(
        recipientId: target.id,
        intentStatement: intentCtrl.text,
      );
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Marriage proposal sent.')),
        );
      }
    } on ApiException catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(e.message)),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!widget.capabilities.permissions.canBrowseSeekers) {
      return const Center(
        child: Padding(
          padding: EdgeInsets.all(24),
          child: Text(
            'Complete identity verification and moderator approval to browse opposite-gender profiles.',
            textAlign: TextAlign.center,
          ),
        ),
      );
    }

    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_error != null) return Center(child: Text(_error!));

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView.builder(
        itemCount: _profiles.length,
        itemBuilder: (context, index) {
          final p = _profiles[index];
          return Card(
            margin: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
            child: ListTile(
              leading: const CircleAvatar(child: Icon(Icons.lock_outline)),
              title: Text(p.name),
              subtitle: Text(
                '${p.city ?? 'Location private'} • ${p.maritalStatus ?? 'Verified'} • Photos hidden (${p.photoCount})',
              ),
              trailing: widget.capabilities.permissions.canSendProposals
                  ? FilledButton(
                      onPressed: () => _sendProposal(p),
                      child: const Text('Propose'),
                    )
                  : null,
            ),
          );
        },
      ),
    );
  }
}
