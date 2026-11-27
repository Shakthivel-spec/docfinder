import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// Used when the server demands a password change (`must_change_password`) and from Settings.
class ChangePasswordScreen extends ConsumerStatefulWidget {
  const ChangePasswordScreen({super.key, this.forced = false});

  final bool forced;

  @override
  ConsumerState<ChangePasswordScreen> createState() =>
      _ChangePasswordScreenState();
}

class _ChangePasswordScreenState extends ConsumerState<ChangePasswordScreen> {
  final _formKey = GlobalKey<FormState>();
  final _current = TextEditingController();
  final _new = TextEditingController();
  final _confirm = TextEditingController();
  bool _busy = false;
  Map<String, List<String>> _errors = {};

  @override
  void dispose() {
    for (final c in [_current, _new, _confirm]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() => _errors = {});
    if (!_formKey.currentState!.validate()) return;
    setState(() => _busy = true);
    try {
      await ref
          .read(authRepositoryProvider)
          .changePassword(
            currentPassword: _current.text,
            newPassword: _new.text,
            confirmation: _confirm.text,
          );
      // Reload so must_change_password clears and the router lets the user through.
      await ref.read(sessionProvider).reloadUser();
      if (!mounted) return;
      showSnack(
        context,
        'Password updated. Your other devices were signed out.',
      );
      if (!widget.forced) Navigator.of(context).maybePop();
    } on ApiException catch (e) {
      if (!mounted) return;
      if (e.fieldErrors.isEmpty) showSnack(context, e.message, error: true);
      setState(() => _errors = e.fieldErrors);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: !widget.forced,
      child: Scaffold(
        appBar: AppBar(
          automaticallyImplyLeading: !widget.forced,
          title: Text(
            widget.forced ? 'Choose a new password' : 'Change password',
          ),
          actions: [
            if (widget.forced)
              TextButton(
                onPressed: () => ref.read(sessionProvider).signOut(),
                child: const Text('Sign out'),
              ),
          ],
        ),
        body: SafeArea(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: Form(
              key: _formKey,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (widget.forced)
                    const Padding(
                      padding: EdgeInsets.only(bottom: 20),
                      child: Text(
                        'For your security you need to choose a new password before continuing.',
                        style: TextStyle(color: AppTheme.inkSoft),
                      ),
                    ),
                  TextFormField(
                    controller: _current,
                    obscureText: true,
                    decoration: AppTheme.input(
                      'Current password',
                      error: _errors['current_password']?.first,
                    ),
                    validator: Validators.passwordRequired,
                  ),
                  const SizedBox(height: 14),
                  TextFormField(
                    controller: _new,
                    obscureText: true,
                    decoration: AppTheme.input(
                      'New password',
                      error: _errors['password']?.first,
                    ),
                    validator: Validators.newPassword,
                  ),
                  const SizedBox(height: 14),
                  TextFormField(
                    controller: _confirm,
                    obscureText: true,
                    decoration: AppTheme.input('Confirm new password'),
                    validator: (v) => Validators.confirmation(v, _new.text),
                  ),
                  const SizedBox(height: 24),
                  BusyButton(
                    label: 'Update password',
                    busy: _busy,
                    onPressed: _submit,
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
