import 'package:flutter/material.dart';
import '../../core/api/api_client.dart';
import '../../core/models/models.dart';
import '../../core/security/device_security_service.dart';
import '../../core/security/screen_privacy_guard.dart';

/// Text-only supervised group chat (both seekers + wali).
/// No media attachments, no message deletion, no disappearing messages.
class SupervisedChatScreen extends StatefulWidget {
  const SupervisedChatScreen({
    super.key,
    required this.proposal,
    required this.apiClient,
    required this.securityService,
  });

  final ProposalModel proposal;
  final NikahApiClient apiClient;
  final DeviceSecurityService securityService;

  @override
  State<SupervisedChatScreen> createState() => _SupervisedChatScreenState();
}

class _SupervisedChatScreenState extends State<SupervisedChatScreen> {
  final _msgCtrl = TextEditingController();
  List<ChatMessageModel> _messages = const [];
  bool _waliJoined = false;
  String? _expiresAt;
  String? _notice;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final meta = await widget.apiClient.fetchChatMetadata(widget.proposal.id);
      final msgs = await widget.apiClient.fetchChatMessages(widget.proposal.id);
      setState(() {
        _waliJoined = meta['wali_joined'] == true;
        _expiresAt = meta['expires_at']?.toString();
        _messages = msgs;
      });
    } on ApiException catch (e) {
      setState(() => _notice = e.message);
    }
  }

  Future<void> _joinAsWali() async {
    try {
      await widget.apiClient.joinChatAsWali(widget.proposal.id);
      setState(() => _notice = 'You have joined the supervised chat.');
      await _load();
    } on ApiException catch (e) {
      setState(() => _notice = e.message);
    }
  }

  Future<void> _send() async {
    final text = _msgCtrl.text.trim();
    if (text.isEmpty) return;

    try {
      final msg = await widget.apiClient.sendChatMessage(widget.proposal.id, text);
      _msgCtrl.clear();
      if (msg.status == 'held_for_moderation') {
        setState(() => _notice = 'Message held for moderator review (${msg.holdReasons.join(', ')}).');
      } else {
        setState(() => _notice = null);
      }
      await _load();
    } on ApiException catch (e) {
      setState(() => _notice = e.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    return ScreenPrivacyGuard(
      securityService: widget.securityService,
      child: Scaffold(
        appBar: AppBar(
          title: Text('Supervised Chat • Proposal #${widget.proposal.id}'),
          actions: [
            if (widget.proposal.allows('join_chat') && !_waliJoined)
              TextButton(
                onPressed: _joinAsWali,
                child: const Text('Join as Wali'),
              ),
          ],
        ),
        body: Column(
          children: [
            Container(
              width: double.infinity,
              color: _waliJoined ? Colors.teal.shade50 : Colors.amber.shade100,
              padding: const EdgeInsets.all(10),
              child: Text(
                _waliJoined
                    ? 'Wali present • Text-only • Permanent record • Expires: ${_expiresAt ?? ''}'
                    : 'Sending is blocked until the assigned wali joins this supervised chat.',
              ),
            ),
            if (_notice != null)
              Padding(
                padding: const EdgeInsets.all(8),
                child: Text(_notice!, style: const TextStyle(color: Colors.redAccent)),
              ),
            Expanded(
              child: ListView.builder(
                padding: const EdgeInsets.all(12),
                itemCount: _messages.length,
                itemBuilder: (context, index) {
                  final m = _messages[index];
                  return Card(
                    child: ListTile(
                      title: Text(m.body),
                      subtitle: Text('Sender #${m.senderId} • ${m.createdAt}'),
                    ),
                  );
                },
              ),
            ),
            SafeArea(
              child: Padding(
                padding: const EdgeInsets.all(8),
                child: Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: _msgCtrl,
                        decoration: const InputDecoration(
                          hintText: 'Type a respectful text-only message...',
                          border: OutlineInputBorder(),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    FilledButton(
                      onPressed: _send,
                      child: const Text('Send'),
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
