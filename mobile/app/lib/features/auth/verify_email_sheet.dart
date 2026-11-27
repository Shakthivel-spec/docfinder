import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// Asks for the six-digit code emailed at sign-up. Returns true once the address is verified. Booking needs a verified
/// address (anyone can type any address when signing up), so this is shown after sign-up and whenever a booking is
/// refused with `email_unverified`.
Future<bool> showVerifyEmailSheet(BuildContext context) async {
  final ok = await showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    useSafeArea: true,
    showDragHandle: true,
    backgroundColor: context.palette.pageMid,
    builder: (_) => const VerifyEmailSheet(),
  );
  return ok ?? false;
}

class VerifyEmailSheet extends ConsumerStatefulWidget {
  const VerifyEmailSheet({super.key});

  @override
  ConsumerState<VerifyEmailSheet> createState() => _VerifyEmailSheetState();
}

class _VerifyEmailSheetState extends ConsumerState<VerifyEmailSheet> {
  final _code = TextEditingController();
  bool _busy = false;
  String? _error;
  String? _info;
  int _cooldown = 0;
  Timer? _timer;

  @override
  void dispose() {
    _timer?.cancel();
    _code.dispose();
    super.dispose();
  }

  Future<void> _verify() async {
    final code = _code.text.trim();
    if (code.length != 6) {
      setState(() => _error = 'Enter the 6-digit code from the email.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref.read(authRepositoryProvider).verifyEmail(code);
      await ref.read(sessionProvider).reloadUser();
      if (mounted) Navigator.pop(context, true);
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _busy = false;
          _error = e.fieldError('code') ?? e.message;
        });
      }
    }
  }

  Future<void> _resend() async {
    if (_cooldown > 0) return;
    try {
      final msg = await ref.read(authRepositoryProvider).resendVerification();
      if (!mounted) return;
      setState(() {
        _info = msg;
        _error = null;
        _cooldown = 30;
      });
      _timer?.cancel();
      _timer = Timer.periodic(const Duration(seconds: 1), (t) {
        if (!mounted || _cooldown <= 1) {
          t.cancel();
          if (mounted) setState(() => _cooldown = 0);
        } else {
          setState(() => _cooldown--);
        }
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    final email = ref.watch(currentUserProvider).valueOrNull?.email ?? 'your email';
    return Padding(
      padding: EdgeInsets.fromLTRB(20, 0, 20, 20 + MediaQuery.viewInsetsOf(context).bottom),
      child: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text('Verify your email', style: AppTheme.heading(18)),
            const SizedBox(height: 8),
            Text('We sent a 6-digit code to $email. Enter it to confirm the address, then you can book appointments.',
                style: const TextStyle(color: AppTheme.inkSoft, fontSize: 13, height: 1.45)),
            const SizedBox(height: 16),
            TextField(
              controller: _code,
              autofocus: true,
              keyboardType: TextInputType.number,
              textAlign: TextAlign.center,
              maxLength: 6,
              inputFormatters: [FilteringTextInputFormatter.digitsOnly],
              style: const TextStyle(fontSize: 22, letterSpacing: 8, fontWeight: FontWeight.w600),
              decoration: const InputDecoration(counterText: '', hintText: '------'),
              onSubmitted: (_) => _verify(),
            ),
            if (_error != null)
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: Semantics(liveRegion: true, child: Text(_error!, style: const TextStyle(color: AppTheme.danger, fontSize: 12.5))),
              ),
            if (_info != null && _error == null)
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: Text(_info!, style: const TextStyle(color: AppTheme.success, fontSize: 12.5)),
              ),
            const SizedBox(height: 16),
            BusyButton(label: 'Verify', busy: _busy, onPressed: _busy ? null : _verify),
            TextButton(
              onPressed: _cooldown > 0 ? null : _resend,
              child: Text(_cooldown > 0 ? 'Send a new code in ${_cooldown}s' : 'Send a new code'),
            ),
          ],
        ),
      ),
    );
  }
}

/// A slim notice on the patient's home screen while the address is unverified.
class VerifyEmailBanner extends ConsumerWidget {
  const VerifyEmailBanner({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(currentUserProvider).valueOrNull;
    if (user == null || user.emailVerified || !user.isPatient) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 10, 20, 0),
      child: Material(
        color: AppTheme.warning.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(12),
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: () => showVerifyEmailSheet(context),
          child: const Padding(
            padding: EdgeInsets.all(12),
            child: Row(children: [
              Icon(Icons.mark_email_unread_outlined, size: 18, color: AppTheme.warning),
              SizedBox(width: 10),
              Expanded(
                child: Text('Verify your email to book appointments. Tap to enter the code.',
                    style: TextStyle(color: AppTheme.warning, fontWeight: FontWeight.w600, fontSize: 12.5)),
              ),
              Icon(Icons.chevron_right_rounded, color: AppTheme.warning),
            ]),
          ),
        ),
      ),
    );
  }
}
