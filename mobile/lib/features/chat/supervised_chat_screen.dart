import 'package:flutter/material.dart';
import '../../core/api/api_client.dart';
import '../../core/models/models.dart';
import '../../core/security/device_security_service.dart';
import '../../core/security/screen_privacy_guard.dart';
import '../../core/theme/nikah_theme.dart';

/// Clean text-only supervised group chat (both seekers + wali).
/// No media, no message deletion, no disappearing messages.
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
  bool _sending = false;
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
      if (!mounted) return;
      setState(() {
        _waliJoined = meta['wali_joined'] == true;
        _messages = msgs;
      });
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _notice = e.message);
    }
  }

  Future<void> _joinAsWali() async {
    try {
      await widget.apiClient.joinChatAsWali(widget.proposal.id);
      if (!mounted) return;
      setState(() => _notice = 'You have joined as wali.');
      await _load();
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _notice = e.message);
    }
  }

  Future<void> _send() async {
    final text = _msgCtrl.text.trim();
    if (text.isEmpty || _sending) return;

    setState(() => _sending = true);
    try {
      final msg = await widget.apiClient.sendChatMessage(widget.proposal.id, text);
      _msgCtrl.clear();
      if (!mounted) return;
      if (msg.status == 'held_for_moderation') {
        setState(() => _notice = 'Message held for moderator review.');
      } else {
        setState(() => _notice = null);
      }
      await _load();
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _notice = e.message);
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return ScreenPrivacyGuard(
      securityService: widget.securityService,
      child: Scaffold(
        appBar: AppBar(
          title: Text('Proposal #${widget.proposal.id} Chat'),
          actions: [
            if (widget.proposal.allows('join_chat') && !_waliJoined)
              Padding(
                padding: const EdgeInsets.only(right: 12),
                child: FilledButton(
                  onPressed: _joinAsWali,
                  child: const Text('Join as Wali'),
                ),
              ),
          ],
        ),
        body: Column(
          children: [
            Container(
              width: double.infinity,
              color: _waliJoined ? NikahColors.primarySoft : NikahColors.warningSoft,
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
              child: Text(
                _waliJoined
                    ? 'Wali present • Text-only • Permanent record'
                    : 'Waiting for assigned wali to join before sending messages.',
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w500,
                  color: _waliJoined ? NikahColors.primary : NikahColors.warningText,
                ),
              ),
            ),
            if (_notice != null)
              Container(
                width: double.infinity,
                color: NikahColors.dangerSoft,
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                child: Text(_notice!, style: const TextStyle(fontSize: 12, color: NikahColors.danger)),
              ),
            Expanded(
              child: _messages.isEmpty
                  ? const Center(
                      child: Text(
                        'No messages yet.',
                        style: TextStyle(color: NikahColors.textSecondary),
                      ),
                    )
                  : ListView.separated(
                      padding: const EdgeInsets.all(16),
                      itemCount: _messages.length,
                      separatorBuilder: (_, __) => const SizedBox(height: 8),
                      itemBuilder: (context, index) {
                        final m = _messages[index];
                        final isWaliMsg = m.senderId == widget.proposal.waliId;
                        return Container(
                          padding: const EdgeInsets.all(12),
                          decoration: BoxDecoration(
                            color: isWaliMsg ? NikahColors.primarySoft : NikahColors.surface,
                            borderRadius: BorderRadius.circular(12),
                            border: Border.all(color: NikahColors.border),
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                isWaliMsg ? 'Wali' : 'Member #${m.senderId}',
                                style: const TextStyle(
                                  fontSize: 11,
                                  fontWeight: FontWeight.w600,
                                  color: NikahColors.textSecondary,
                                ),
                              ),
                              const SizedBox(height: 4),
                              Text(m.body, style: const TextStyle(fontSize: 14, height: 1.4)),
                            ],
                          ),
                        );
                      },
                    ),
            ),
            Container(
              decoration: const BoxDecoration(
                color: NikahColors.surface,
                border: Border(top: BorderSide(color: NikahColors.border)),
              ),
              child: SafeArea(
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: _msgCtrl,
                          enabled: _waliJoined,
                          decoration: InputDecoration(
                            hintText: _waliJoined ? 'Write a respectful message...' : 'Waiting for wali...',
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      IconButton.filled(
                        onPressed: (_waliJoined && !_sending) ? _send : null,
                        style: IconButton.styleFrom(
                          backgroundColor: NikahColors.primary,
                          foregroundColor: NikahColors.onPrimary,
                        ),
                        icon: const Icon(Icons.send_outlined, size: 20),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
