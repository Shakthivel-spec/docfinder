import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// Patient registration. There is no role selector: the server always creates a patient.
class SignUpScreen extends ConsumerStatefulWidget {
  const SignUpScreen({super.key});

  @override
  ConsumerState<SignUpScreen> createState() => _SignUpScreenState();
}

class _SignUpScreenState extends ConsumerState<SignUpScreen> {
  final _formKey = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _phone = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  bool _accepted = false;
  bool _showTermsError = false;
  bool _busy = false;
  bool _hidden = true;
  Map<String, List<String>> _serverErrors = {};
  String? _formError;

  @override
  void dispose() {
    for (final c in [_name, _email, _phone, _password, _confirm]) {
      c.dispose();
    }
    super.dispose();
  }

  String? _server(String field) => _serverErrors[field]?.first;

  Future<void> _submit() async {
    setState(() {
      _serverErrors = {};
      _formError = null;
      _showTermsError = !_accepted;
    });
    if (!_formKey.currentState!.validate() || !_accepted) return;

    setState(() => _busy = true);
    try {
      await ref.read(sessionProvider).register(
            name: _name.text,
            email: _email.text,
            phone: _phone.text,
            password: _password.text,
            passwordConfirmation: _confirm.text,
            acceptTerms: true,
            // Dart exposes only abbreviations (e.g. "IST"), not IANA names, so the timezone is set in Profile.
          );
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _serverErrors = e.fieldErrors;
        _formError = e.fieldErrors.isEmpty ? e.message : null;
      });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        leading: BackButton(onPressed: () => context.go(Routes.signIn)),
      ),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(24, 8, 24, 24),
          child: Form(
            key: _formKey,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Create your account',
                  style: Theme.of(context)
                      .textTheme
                      .headlineMedium
                      ?.copyWith(fontWeight: FontWeight.w600),
                ),
                const SizedBox(height: 6),
                const Text(
                  'Book video consultations with verified doctors.',
                  style: TextStyle(color: AppTheme.inkSoft),
                ),
                const SizedBox(height: 24),
                if (_formError != null) ...[
                  Text(
                    _formError!,
                    style: const TextStyle(color: AppTheme.danger),
                  ),
                  const SizedBox(height: 12),
                ],
                TextFormField(
                  controller: _name,
                  textCapitalization: TextCapitalization.words,
                  textInputAction: TextInputAction.next,
                  autofillHints: const [AutofillHints.name],
                  decoration: AppTheme.input(
                    'Full name',
                    error: _server('name'),
                    prefix: const Icon(
                      Icons.person_outline_rounded,
                      size: 20,
                      color: AppTheme.inkMuted,
                    ),
                  ),
                  validator: (v) => Validators.required(v, 'Name'),
                ),
                const SizedBox(height: 14),
                TextFormField(
                  controller: _email,
                  keyboardType: TextInputType.emailAddress,
                  textInputAction: TextInputAction.next,
                  autofillHints: const [AutofillHints.email],
                  decoration: AppTheme.input(
                    'Email address',
                    error: _server('email'),
                    prefix: const Icon(
                      Icons.mail_outline_rounded,
                      size: 20,
                      color: AppTheme.inkMuted,
                    ),
                  ),
                  validator: Validators.email,
                ),
                const SizedBox(height: 14),
                TextFormField(
                  controller: _phone,
                  keyboardType: TextInputType.phone,
                  textInputAction: TextInputAction.next,
                  autofillHints: const [AutofillHints.telephoneNumber],
                  decoration: AppTheme.input(
                    'Phone (optional)',
                    hint: '+91 98765 43210',
                    error: _server('phone'),
                    prefix: const Icon(
                      Icons.phone_outlined,
                      size: 20,
                      color: AppTheme.inkMuted,
                    ),
                  ),
                  validator: Validators.phoneOptional,
                ),
                const SizedBox(height: 14),
                TextFormField(
                  controller: _password,
                  obscureText: _hidden,
                  textInputAction: TextInputAction.next,
                  autofillHints: const [AutofillHints.newPassword],
                  decoration: AppTheme.input(
                    'Password',
                    error: _server('password'),
                    prefix: const Icon(
                      Icons.lock_outline_rounded,
                      size: 20,
                      color: AppTheme.inkMuted,
                    ),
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
                const Padding(
                  padding: EdgeInsets.fromLTRB(4, 6, 0, 0),
                  child: Text(
                    'At least 8 characters, with letters and numbers.',
                    style: TextStyle(fontSize: 12, color: AppTheme.inkMuted),
                  ),
                ),
                const SizedBox(height: 14),
                TextFormField(
                  controller: _confirm,
                  obscureText: _hidden,
                  textInputAction: TextInputAction.done,
                  autofillHints: const [AutofillHints.newPassword],
                  decoration: AppTheme.input(
                    'Confirm password',
                    prefix: const Icon(
                      Icons.lock_reset_rounded,
                      size: 20,
                      color: AppTheme.inkMuted,
                    ),
                  ),
                  validator: (v) => Validators.confirmation(v, _password.text),
                ),
                const SizedBox(height: 14),
                CheckboxListTile(
                  contentPadding: EdgeInsets.zero,
                  controlAffinity: ListTileControlAffinity.leading,
                  value: _accepted,
                  onChanged: (v) => setState(() {
                    _accepted = v ?? false;
                    _showTermsError = false;
                  }),
                  title: Wrap(
                    children: [
                      const Text('I agree to the '),
                      GestureDetector(
                        onTap: () => context.push(Routes.terms),
                        child: const Text(
                          'Terms of Service',
                          style: TextStyle(
                            color: AppTheme.brand,
                            decoration: TextDecoration.underline,
                          ),
                        ),
                      ),
                      const Text(' and '),
                      GestureDetector(
                        onTap: () => context.push(Routes.privacy),
                        child: const Text(
                          'Privacy Policy',
                          style: TextStyle(
                            color: AppTheme.brand,
                            decoration: TextDecoration.underline,
                          ),
                        ),
                      ),
                      const Text('.'),
                    ],
                  ),
                ),
                if (_showTermsError || _server('accept_terms') != null)
                  Text(
                    _server('accept_terms') ??
                        'Please accept the terms to continue',
                    style: const TextStyle(
                      color: AppTheme.danger,
                      fontSize: 12,
                    ),
                  ),
                const SizedBox(height: 20),
                BusyButton(
                  label: 'Create account',
                  busy: _busy,
                  onPressed: _submit,
                ),
                const SizedBox(height: 12),
                Center(
                  child: TextButton(
                    onPressed: () =>
                        context.go(Routes.signInFor(UserRole.patient)),
                    child: const Text('Already registered? Sign in'),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
