import 'dart:math' as math;

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/app_config.dart';
import '../../core/center_emblem.dart';
import '../../core/providers.dart';
import '../../core/role_backdrop.dart';
import '../../core/role_theme.dart';
import '../../core/social_sign_in.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// The credentials form for one role, reached from the "Choose Your Login" picker.
class SignInScreen extends ConsumerStatefulWidget {
  const SignInScreen({super.key, required this.role});

  final UserRole role;

  @override
  ConsumerState<SignInScreen> createState() => _SignInScreenState();
}

class _SignInScreenState extends ConsumerState<SignInScreen> {
  final _formKey = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  bool _hidden = true;
  String? _emailServerError;
  String? _formError;
  // Two-step verification: the field appears only after the server says this account needs a code.
  final _otp = TextEditingController();
  bool _needsOtp = false;
  String? _otpServerError;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    _otp.dispose();
    super.dispose();
  }

  /// "Continue with Google / Microsoft": the browser part, then the server swaps the one-time code for our token. Cancel and
  /// errors are shown in plain words; the router sends each role to its own home once the session is set.
  Future<void> _social(String provider) async {
    if (widget.role == UserRole.admin) return;
    setState(() {
      _busy = true;
      _formError = null;
    });
    try {
      final auth = await SocialSignIn.run(provider: provider, role: widget.role);
      if (!mounted || auth.cancelled) return;
      if (!auth.ok) {
        setState(() => _formError = auth.error);
        return;
      }
      await ref.read(sessionProvider).signInWithSocial(code: auth.code!, verifier: auth.verifier!, otp: _needsOtp ? _otp.text : null);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        if (e.code == 'mfa_required') {
          _needsOtp = true;
          _formError = 'Enter your authenticator code, then choose $provider again.';
          return;
        }
        _formError = e.fieldError('otp') ?? e.message;
      });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _submit() async {
    setState(() {
      _emailServerError = null;
      _otpServerError = null;
      _formError = null;
    });
    if (!_formKey.currentState!.validate()) return;

    setState(() => _busy = true);
    try {
      // On success the Session emits and the router sends each role to its own home.
      await ref.read(sessionProvider).signIn(
          email: _email.text,
          password: _password.text,
          role: widget.role,
          otp: _needsOtp ? _otp.text : null);
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        if (e.code == 'mfa_required') {
          _needsOtp = true;
          _formError = null;
          return;
        }
        _otpServerError = e.fieldError('otp');
        _emailServerError = e.fieldError('email');
        _formError =
            _emailServerError == null && _otpServerError == null ? e.message : null;
      });
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final expired = ref.read(sessionProvider).state.expired;
    final role = widget.role;
    final roleName = role.name[0].toUpperCase() + role.name.substring(1);
    // The credentials form already speaks the role's visual language: its palette, animated background and badge.
    final kind = switch (role) {
      UserRole.doctor => RoleKind.doctor,
      UserRole.patient => RoleKind.patient,
      UserRole.admin => RoleKind.neutral,
    };
    return Theme(
      data: AppTheme.light(role: kind),
      child: _scaffold(context, expired, role, roleName, kind),
    );
  }


  Widget _scaffold(BuildContext context, bool expired, UserRole role,
      String roleName, RoleKind kind) {
    return Scaffold(
      appBar: AppBar(
        backgroundColor: Colors.transparent,
        leading: BackButton(
          onPressed: () =>
              context.canPop() ? context.pop() : context.go(Routes.signIn),
        ),
      ),
      extendBodyBehindAppBar: true,
      body: RoleBackdrop(
        kind: kind,
        child: Stack(
          children: [
            // The animated emblem sits in the centre of the screen, behind the form.
            CenterEmblem(kind: kind),
            SafeArea(
              child: LayoutBuilder(
                builder: (context, box) => _form(context, box, expired, role, roleName, kind),
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// The form fits the screen without scrolling: the space it is given decides how much extra (logo chip, badge,
  /// info card, spacing) is shown. It scrolls only as a fallback, e.g. when the keyboard or an error banner takes the room.
  Widget _form(BuildContext context, BoxConstraints box, bool expired,
      UserRole role, String roleName, RoleKind kind) {
    final h = box.maxHeight;
    // The Scaffold already keeps the body clear of the transparent back button, so no extra top room is needed.
    final tight = h < 730; // no logo chip, short info text
    final tiny = h < 560; // small phones, or a keyboard on screen: dense fields, no extras
    final roomy = h >= 780; // shows the badge next to the title
    final gap = tiny ? 4.0 : (tight ? 10.0 : (roomy ? 16.0 : 12.0));
    const topPad = 8.0;
    const bottomPad = 8.0;
    final denseText = TextButton.styleFrom(
      visualDensity: VisualDensity.compact,
      minimumSize: const Size(48, 32),
      tapTargetSize: MaterialTapTargetSize.shrinkWrap,
    );
    final titleStyle = (tight
            ? Theme.of(context).textTheme.headlineSmall
            : Theme.of(context).textTheme.headlineMedium)
        ?.copyWith(fontWeight: FontWeight.w700);

    return SingleChildScrollView(
      // Clamping: nothing to scroll (and no bounce) while the content fits.
      physics: const ClampingScrollPhysics(),
      padding: const EdgeInsets.fromLTRB(24, topPad, 24, bottomPad),
      child: ConstrainedBox(
        constraints: BoxConstraints(minHeight: math.max(0, h - topPad - bottomPad)),
        child: Form(
          key: _formKey,
          child: Theme(
            // Small phones: dense fields and shorter secondary buttons.
            data: !tight
                ? Theme.of(context)
                : Theme.of(context).copyWith(
                    inputDecorationTheme: Theme.of(context).inputDecorationTheme.copyWith(isDense: tiny),
                    outlinedButtonTheme: OutlinedButtonThemeData(
                      style: OutlinedButton.styleFrom(minimumSize: const Size(64, 42)),
                    ),
                  ),
            child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (!tight) ...[
                const GlassPanel(
                  borderRadius: BorderRadius.all(Radius.circular(99)),
                  padding: EdgeInsets.fromLTRB(8, 6, 16, 6),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      AppLogo(size: 34),
                      SizedBox(width: 8),
                      Text(
                        AppConfig.appName,
                        style: TextStyle(
                            fontSize: 14,
                            fontWeight: FontWeight.w600,
                            color: AppTheme.ink),
                      ),
                    ],
                  ),
                ),
                SizedBox(height: gap + 4),
              ],
              Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('$roleName Login', style: titleStyle),
                        if (!tiny) ...[
                          const SizedBox(height: 4),
                          Text(
                            switch (role) {
                              UserRole.admin => 'Manage platform and operations.',
                              UserRole.patient => 'Book appointments and consult.',
                              UserRole.doctor => 'Manage appointments and patients.',
                            },
                            style: const TextStyle(color: AppTheme.inkSoft),
                          ),
                        ],
                      ],
                    ),
                  ),
                  if (kind != RoleKind.neutral && !tiny) ...[
                    const SizedBox(width: 12),
                    RoleIllustration(kind: kind, size: roomy ? 88 : 56),
                  ],
                ],
              ),
              SizedBox(height: gap + 6),
              if (expired && _formError == null) ...[
                const NoticeBanner(
                  icon: Icons.lock_clock_rounded,
                  message: 'Your session has expired. Sign in again.',
                ),
                SizedBox(height: gap),
              ],
              if (_formError != null) ...[
                NoticeBanner(
                    message: _formError!,
                    error: true,
                    icon: Icons.error_outline_rounded),
                SizedBox(height: gap),
              ],
              TextFormField(
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                textInputAction: TextInputAction.next,
                autofillHints: const [
                  AutofillHints.username,
                  AutofillHints.email,
                ],
                decoration: AppTheme.input(
                  'Email address',
                  error: _emailServerError,
                  prefix: const Icon(
                    Icons.mail_outline_rounded,
                    size: 20,
                    color: AppTheme.inkMuted,
                  ),
                ),
                validator: Validators.email,
              ),
              SizedBox(height: gap),
              TextFormField(
                controller: _password,
                obscureText: _hidden,
                textInputAction: TextInputAction.done,
                autofillHints: const [AutofillHints.password],
                onFieldSubmitted: (_) => _submit(),
                decoration: AppTheme.input(
                  'Password',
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
                validator: Validators.passwordRequired,
              ),
              if (_needsOtp) ...[
                SizedBox(height: gap),
                TextFormField(
                  key: const Key('otp-field'),
                  controller: _otp,
                  autofocus: true,
                  textInputAction: TextInputAction.done,
                  autofillHints: const [AutofillHints.oneTimeCode],
                  onFieldSubmitted: (_) => _submit(),
                  decoration: AppTheme.input(
                    'Authentication code',
                    hint: '6-digit code or a recovery code',
                    error: _otpServerError,
                    prefix: const Icon(
                      Icons.shield_outlined,
                      size: 20,
                      color: AppTheme.inkMuted,
                    ),
                  ),
                  validator: (v) => (v ?? '').trim().isEmpty
                      ? 'Enter the code from your authenticator app'
                      : null,
                ),
              ],
              Align(
                alignment: Alignment.centerRight,
                child: TextButton(
                  style: denseText,
                  onPressed: () => context.push(Routes.forgotPassword),
                  child: const Text('Forgot password?'),
                ),
              ),
              SizedBox(height: tight ? 2 : 6),
              BusyButton(label: 'Sign in', busy: _busy, onPressed: _submit),
              if (role != UserRole.admin) ...[
                SizedBox(height: gap),
                const Row(children: [
                  Expanded(child: Divider()),
                  Padding(
                    padding: EdgeInsets.symmetric(horizontal: 12),
                    child: Text('or continue with', style: TextStyle(color: AppTheme.inkMuted, fontSize: 12)),
                  ),
                  Expanded(child: Divider()),
                ]),
                SizedBox(height: gap - 2),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton.icon(
                        key: const Key('social-google'),
                        onPressed: _busy ? null : () => _social('google'),
                        icon: const Text('G', style: TextStyle(fontWeight: FontWeight.w800, color: Color(0xFFEA4335), fontSize: 18)),
                        label: const Text('Google'),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: OutlinedButton.icon(
                        key: const Key('social-microsoft'),
                        onPressed: _busy ? null : () => _social('microsoft'),
                        icon: const Icon(Icons.window_rounded, size: 18, color: Color(0xFF00A4EF)),
                        label: const Text('Microsoft'),
                      ),
                    ),
                  ],
                ),
              ],
              SizedBox(height: tight ? 4 : gap),
              if (role == UserRole.patient)
                Center(
                  child: TextButton(
                    style: tight ? denseText : null,
                    onPressed: () => context.go(Routes.signUp),
                    child: const Text('New patient? Create an account'),
                  ),
                )
              else
                // Doctors and admins never self-register: an administrator creates the account.
                _staffNote(role, tight, tiny),
              SizedBox(height: tight ? 0 : 8),
              _footer(context, tight, denseText),
            ],
          ),
          ),
        ),
      ),
    );
  }

  Widget _staffNote(UserRole role, bool tight, bool tiny) {
    final text = role == UserRole.doctor
        ? (tiny
            ? 'Doctor accounts are created by the clinic admin.'
            : 'Doctor accounts are created by the clinic admin. Set your password from the invitation email.')
        : 'Created by a super admin. Use the web console for full administration.';
    if (tight) {
      return Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(Icons.info_outline_rounded, size: 16, color: AppTheme.inkSoft),
          const SizedBox(width: 8),
          Expanded(
            child: Text(text, style: const TextStyle(color: AppTheme.inkSoft, fontSize: 12)),
          ),
        ],
      );
    }
    return SectionCard(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(Icons.info_outline_rounded, color: AppTheme.inkSoft),
          const SizedBox(width: 12),
          Expanded(
            child: Text(text, style: const TextStyle(color: AppTheme.inkSoft, fontSize: 13)),
          ),
        ],
      ),
    );
  }

  Widget _footer(BuildContext context, bool tight, ButtonStyle denseText) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Wrap(
          alignment: WrapAlignment.center,
          children: [
            TextButton(
              style: tight ? denseText : null,
              onPressed: () => context.push(Routes.terms),
              child: const Text('Terms'),
            ),
            TextButton(
              style: tight ? denseText : null,
              onPressed: () => context.push(Routes.privacy),
              child: const Text('Privacy'),
            ),
          ],
        ),
        Text(
          tight
              ? 'Not an emergency service. In an emergency, call your local emergency number.'
              : 'Not an emergency service.\nIn an emergency, call your local emergency number.',
          textAlign: TextAlign.center,
          style: const TextStyle(color: AppTheme.inkMuted, fontSize: 12),
        ),
      ],
    );
  }
}
