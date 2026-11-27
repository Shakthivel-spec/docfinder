import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

class ForgotPasswordScreen extends ConsumerStatefulWidget {
  const ForgotPasswordScreen({super.key});

  @override
  ConsumerState<ForgotPasswordScreen> createState() =>
      _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends ConsumerState<ForgotPasswordScreen> {
  final _formKey = GlobalKey<FormState>();
  final _email = TextEditingController();
  bool _busy = false;
  String? _sentMessage;

  @override
  void dispose() {
    _email.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() => _busy = true);
    try {
      final message = await ref
          .read(authRepositoryProvider)
          .forgotPassword(_email.text);
      if (mounted) setState(() => _sentMessage = message);
    } catch (e) {
      if (mounted) showSnack(context, errorMessage(e), error: true);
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
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Forgot your password?',
                style: Theme.of(context).textTheme.headlineMedium
                    ?.copyWith(fontWeight: FontWeight.w600),
              ),
              const SizedBox(height: 6),
              const Text(
                'Enter your email and we\'ll send you a link to choose a new one. Open the link in your browser to finish, or paste it into the app.',
                style: TextStyle(color: AppTheme.inkSoft),
              ),
              const SizedBox(height: 24),
              if (_sentMessage != null) ...[
                SectionCard(
                  child: Row(
                    children: [
                      const Icon(
                        Icons.mark_email_read_rounded,
                        color: AppTheme.brand,
                      ),
                      const SizedBox(width: 12),
                      Expanded(child: Text(_sentMessage!)),
                    ],
                  ),
                ),
                const SizedBox(height: 16),
                BusyButton(
                  label: 'I have the link from the email',
                  onPressed: () => context.push(Routes.resetPassword),
                ),
              ] else
                Form(
                  key: _formKey,
                  child: Column(
                    children: [
                      TextFormField(
                        controller: _email,
                        keyboardType: TextInputType.emailAddress,
                        autofillHints: const [AutofillHints.email],
                        decoration: AppTheme.input('Email address'),
                        validator: Validators.email,
                      ),
                      const SizedBox(height: 20),
                      BusyButton(
                        label: 'Send reset link',
                        busy: _busy,
                        onPressed: _submit,
                      ),
                    ],
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
