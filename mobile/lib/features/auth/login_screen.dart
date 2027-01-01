import 'package:flutter/material.dart';
import '../../core/api/api_client.dart';
import '../../core/theme/nikah_theme.dart';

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
  bool _obscure = true;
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
    } catch (_) {
      setState(() => _error = 'Could not reach the server. Check your connection.');
    } finally {
      if (mounted) {
        setState(() => _loading = false);
      }
    }
  }

  void _fillAccount(String email) {
    setState(() {
      _emailCtrl.text = email;
      _passwordCtrl.text = 'password';
      _error = null;
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 400),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Center(
                    child: Container(
                      width: 64,
                      height: 64,
                      decoration: BoxDecoration(
                        color: NikahColors.primarySoft,
                        borderRadius: BorderRadius.circular(20),
                      ),
                      child: const Icon(Icons.verified_user_outlined, size: 32, color: NikahColors.primary),
                    ),
                  ),
                  const SizedBox(height: 16),
                  const Text(
                    'Nikah',
                    textAlign: TextAlign.center,
                    style: TextStyle(
                      fontSize: 28,
                      fontWeight: FontWeight.w700,
                      color: NikahColors.textPrimary,
                      letterSpacing: -0.5,
                    ),
                  ),
                  const SizedBox(height: 4),
                  const Text(
                    'Supervised, Sharia-compliant marriage matchmaking',
                    textAlign: TextAlign.center,
                    style: TextStyle(fontSize: 14, color: NikahColors.textSecondary),
                  ),
                  const SizedBox(height: 32),
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(20),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          TextField(
                            controller: _emailCtrl,
                            keyboardType: TextInputType.emailAddress,
                            decoration: const InputDecoration(
                              labelText: 'Email',
                              prefixIcon: Icon(Icons.mail_outline, size: 20),
                            ),
                          ),
                          const SizedBox(height: 12),
                          TextField(
                            controller: _passwordCtrl,
                            obscureText: _obscure,
                            decoration: InputDecoration(
                              labelText: 'Password',
                              prefixIcon: const Icon(Icons.lock_outline, size: 20),
                              suffixIcon: IconButton(
                                onPressed: () => setState(() => _obscure = !_obscure),
                                icon: Icon(
                                  _obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined,
                                  size: 20,
                                ),
                              ),
                            ),
                          ),
                          if (_error != null) ...[
                            const SizedBox(height: 12),
                            Container(
                              padding: const EdgeInsets.all(12),
                              decoration: BoxDecoration(
                                color: NikahColors.dangerSoft,
                                borderRadius: BorderRadius.circular(8),
                              ),
                              child: Text(_error!, style: const TextStyle(color: NikahColors.danger, fontSize: 13)),
                            ),
                          ],
                          const SizedBox(height: 16),
                          FilledButton(
                            onPressed: _loading ? null : _submit,
                            child: _loading
                                ? const SizedBox(
                                    height: 20,
                                    width: 20,
                                    child: CircularProgressIndicator(strokeWidth: 2, color: NikahColors.onPrimary),
                                  )
                                : const Text('Sign In'),
                          ),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 24),
                  const Text(
                    'Demo Accounts',
                    textAlign: TextAlign.center,
                    style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: NikahColors.textSecondary),
                  ),
                  const SizedBox(height: 8),
                  Wrap(
                    alignment: WrapAlignment.center,
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      _demoChip('Bilal (Male)', 'bilal@nikah.test'),
                      _demoChip('Amina (Female)', 'amina@nikah.test'),
                      _demoChip('Ibrahim (Wali)', 'ibrahim.wali@nikah.test'),
                      _demoChip('Maryam (Imam)', 'newseeker@nikah.test'),
                      _demoChip('Imam Yusuf', 'imam.yusuf@nikah.test'),
                    ],
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _demoChip(String label, String email) {
    final selected = _emailCtrl.text.trim() == email;
    return ChoiceChip(
      label: Text(label, style: const TextStyle(fontSize: 12)),
      selected: selected,
      selectedColor: NikahColors.primarySoft,
      backgroundColor: NikahColors.surface,
      side: BorderSide(color: selected ? NikahColors.primary : NikahColors.border),
      onSelected: (_) => _fillAccount(email),
    );
  }
}
