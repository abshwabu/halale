import 'package:flutter/material.dart';
import '../../core/api/api_client.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({
    super.key,
    required this.apiBaseUrl,
    required this.deviceFingerprint,
    required this.onLoggedIn,
  });

  final String apiBaseUrl;
  final String deviceFingerprint;
  final void Function(String token) onLoggedIn;

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _emailCtrl = TextEditingController(text: 'bilal@nikah.test');
  final _passwordCtrl = TextEditingController(text: 'password');
  bool _loading = false;
  String? _error;

  Future<void> _submit() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      final token = await NikahApiClient.login(
        baseUrl: widget.apiBaseUrl,
        email: _emailCtrl.text.trim(),
        password: _passwordCtrl.text,
        deviceFingerprint: widget.deviceFingerprint,
      );
      widget.onLoggedIn(token);
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } catch (e) {
      setState(() => _error = 'Connection error: $e');
    } finally {
      if (mounted) {
        setState(() => _loading = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Nikah • Sign In')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          const Icon(Icons.verified_user, size: 56, color: Colors.teal),
          const SizedBox(height: 12),
          const Text(
            'Sharia-Compliant Marriage Matchmaking',
            textAlign: TextAlign.center,
            style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
          ),
          const SizedBox(height: 24),
          TextField(
            controller: _emailCtrl,
            keyboardType: TextInputType.emailAddress,
            decoration: const InputDecoration(
              labelText: 'Email',
              border: OutlineInputBorder(),
            ),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _passwordCtrl,
            obscureText: true,
            decoration: const InputDecoration(
              labelText: 'Password',
              border: OutlineInputBorder(),
            ),
          ),
          if (_error != null) ...[
            const SizedBox(height: 12),
            Text(_error!, style: const TextStyle(color: Colors.red)),
          ],
          const SizedBox(height: 16),
          FilledButton(
            onPressed: _loading ? null : _submit,
            child: _loading
                ? const SizedBox(height: 18, width: 18, child: CircularProgressIndicator(strokeWidth: 2))
                : const Text('Sign In'),
          ),
          const SizedBox(height: 24),
          const Text('Quick-Fill Seeded Accounts (password: password)', style: TextStyle(fontWeight: FontWeight.bold)),
          const SizedBox(height: 8),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              OutlinedButton(
                onPressed: () => setState(() => _emailCtrl.text = 'bilal@nikah.test'),
                child: const Text('Male Seeker'),
              ),
              OutlinedButton(
                onPressed: () => setState(() => _emailCtrl.text = 'amina@nikah.test'),
                child: const Text('Female Seeker'),
              ),
              OutlinedButton(
                onPressed: () => setState(() => _emailCtrl.text = 'ibrahim.wali@nikah.test'),
                child: const Text('Wali (Father)'),
              ),
              OutlinedButton(
                onPressed: () => setState(() => _emailCtrl.text = 'newseeker@nikah.test'),
                child: const Text('Female (Imam Wali)'),
              ),
              OutlinedButton(
                onPressed: () => setState(() => _emailCtrl.text = 'imam.yusuf@nikah.test'),
                child: const Text('Approved Imam'),
              ),
            ],
          ),
        ],
      ),
    );
  }
}
