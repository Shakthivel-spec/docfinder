import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// Finishes a password reset inside the app: paste the link from the "reset your password" email
/// (the link itself opens in a browser; this is the in-app alternative, no deep-link setup needed).
class ResetPasswordScreen extends ConsumerStatefulWidget {
  const ResetPasswordScreen({super.key});

  @override
  ConsumerState<ResetPasswordScreen> createState() =>
      _ResetPasswordScreenState();
}

class _ResetPasswordScreenState extends ConsumerState<ResetPasswordScreen> {
  final _formKey = GlobalKey<FormState>();
  final _link = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  bool _busy = false;
  bool _hidden = true;
  String? _error;

  @override
  void dispose() {
    _link.dispose();
    _password.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _paste() async {
    final data = await Clipboard.getData(Clipboard.kTextPlain);
    if (data?.text != null) setState(() => _link.text = data!.text!.trim());
  }

  Future<void> _submit() async {
    setState(() => _error = null);
    if (!_formKey.currentState!.validate()) return;
    final link = ResetLink.parse(_link.text)!; // validated above

    setState(() => _busy = true);
    try {
      await ref
          .read(authRepositoryProvider)
          .resetPassword(
            token: link.token,
            email: link.email,
            password: _password.text,
            confirmation: _confirm.text,
          );
      if (!mounted) return;
      showSnack(context, 'Password changed. Please sign in.');
      context.go(Routes.signIn);
    } on ApiException catch (e) {
      if (mounted) {
        setState(
          () => _error = e.fieldError('email') ?? e.fieldError('password') ?? e.message,
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(fallback: Routes.signIn)),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(24, 8, 24, 24),
          child: Form(
            key: _formKey,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Choose a new password',
                  style: Theme.of(context).textTheme.headlineMedium?.copyWith(
                    fontWeight: FontWeight.w600,
                  ),
                ),
                const SizedBox(height: 6),
                const Text(
                  'Paste the link from the reset email, then pick a new password.',
                  style: TextStyle(color: AppTheme.inkSoft),
                ),
                const SizedBox(height: 24),
                if (_error != null) ...[
                  NoticeBanner(
                    message: _error!,
                    icon: Icons.error_outline_rounded,
                    error: true,
                  ),
                  const SizedBox(height: 16),
                ],
                TextFormField(
                  controller: _link,
                  keyboardType: TextInputType.url,
                  autocorrect: false,
                  maxLines: 2,
                  decoration: AppTheme.input(
                    'Link from the email',
                    suffix: IconButton(
                      tooltip: 'Paste',
                      icon: const Icon(Icons.content_paste_rounded),
                      onPressed: _paste,
                    ),
                  ),
                  validator: (v) => ResetLink.parse(v ?? '') == null
                      ? 'Paste the full link from the email'
                      : null,
                ),
                const SizedBox(height: 16),
                TextFormField(
                  controller: _password,
                  obscureText: _hidden,
                  autofillHints: const [AutofillHints.newPassword],
                  decoration: AppTheme.input(
                    'New password',
                    suffix: IconButton(
                      tooltip: _hidden ? 'Show password' : 'Hide password',
                      icon: Icon(
                        _hidden
                            ? Icons.visibility_rounded
                            : Icons.visibility_off_rounded,
                      ),
                      onPressed: () => setState(() => _hidden = !_hidden),
                    ),
                  ),
                  validator: Validators.newPassword,
                ),
                const SizedBox(height: 16),
                TextFormField(
                  controller: _confirm,
                  obscureText: _hidden,
                  decoration: AppTheme.input('Confirm new password'),
                  onFieldSubmitted: (_) => _submit(),
                  validator: (v) => Validators.confirmation(v, _password.text),
                ),
                const SizedBox(height: 24),
                BusyButton(
                  label: 'Change password',
                  busy: _busy,
                  onPressed: _submit,
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
