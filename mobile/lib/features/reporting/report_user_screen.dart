import 'package:flutter/material.dart';
import '../../core/api/api_client.dart';
import '../../core/theme/nikah_theme.dart';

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
  String? _error;
  bool _submitting = false;

  Future<void> _submit() async {
    setState(() {
      _submitting = true;
      _error = null;
    });
    try {
      await widget.apiClient.fileReport(
        reportedUserId: widget.reportedUserId,
        category: _category,
        description: _descCtrl.text.trim(),
        proposalId: widget.proposalId,
      );
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Safety report submitted.'),
            backgroundColor: NikahColors.primary,
          ),
        );
        Navigator.pop(context);
      }
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _submitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Report Concern')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(20),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  DropdownButtonFormField<String>(
                    value: _category,
                    decoration: const InputDecoration(labelText: 'Category'),
                    items: const [
                      DropdownMenuItem(value: 'harassment', child: Text('Harassment')),
                      DropdownMenuItem(value: 'indecent_behavior', child: Text('Indecent Behavior')),
                      DropdownMenuItem(value: 'fake_identity', child: Text('Fake Identity')),
                      DropdownMenuItem(value: 'wali_fraud', child: Text('Wali Fraud')),
                      DropdownMenuItem(value: 'off_platform_solicitation', child: Text('Off-Platform Solicitation')),
                      DropdownMenuItem(value: 'other', child: Text('Other')),
                    ],
                    onChanged: (v) => setState(() => _category = v ?? 'harassment'),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _descCtrl,
                    maxLines: 4,
                    decoration: const InputDecoration(labelText: 'Details'),
                  ),
                  if (_error != null) ...[
                    const SizedBox(height: 12),
                    Text(_error!, style: const TextStyle(color: NikahColors.danger, fontSize: 13)),
                  ],
                  const SizedBox(height: 16),
                  FilledButton(
                    onPressed: _submitting ? null : _submit,
                    child: const Text('Submit Report'),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
