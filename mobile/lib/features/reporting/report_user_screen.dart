import 'package:flutter/material.dart';
import '../../core/api/api_client.dart';

class ReportUserScreen extends StatefulWidget {
  const ReportUserScreen({
    super.key,
    required this.apiClient,
    required this.reportedUserId,
    this.proposalId,
  });

  final NikahApiClient apiClient;
  final int reportedUserId;
  final int? proposalId;

  @override
  State<ReportUserScreen> createState() => _ReportUserScreenState();
}

class _ReportUserScreenState extends State<ReportUserScreen> {
  final _descCtrl = TextEditingController();
  String _category = 'harassment';
  String? _status;

  Future<void> _submit() async {
    try {
      await widget.apiClient.fileReport(
        reportedUserId: widget.reportedUserId,
        category: _category,
        description: _descCtrl.text,
        proposalId: widget.proposalId,
      );
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Safety report submitted to moderation team.')),
        );
        Navigator.pop(context);
      }
    } on ApiException catch (e) {
      setState(() => _status = e.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Report User')),
      body: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            DropdownButton<String>(
              value: _category,
              items: const [
                DropdownMenuItem(value: 'harassment', child: Text('Harassment')),
                DropdownMenuItem(value: 'indecent_behavior', child: Text('Indecent Behavior')),
                DropdownMenuItem(value: 'fake_identity', child: Text('Fake Identity')),
                DropdownMenuItem(value: 'wali_fraud', child: Text('Wali Fraud')),
                DropdownMenuItem(value: 'off_platform_solicitation', child: Text('Off-Platform Contact Solicitation')),
                DropdownMenuItem(value: 'other', child: Text('Other')),
              ],
              onChanged: (v) => setState(() => _category = v ?? 'harassment'),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _descCtrl,
              maxLines: 4,
              decoration: const InputDecoration(
                labelText: 'Describe the concern',
                border: OutlineInputBorder(),
              ),
            ),
            if (_status != null) ...[
              const SizedBox(height: 8),
              Text(_status!, style: const TextStyle(color: Colors.red)),
            ],
            const SizedBox(height: 16),
            FilledButton(onPressed: _submit, child: const Text('Submit Report')),
          ],
        ),
      ),
    );
  }
}
