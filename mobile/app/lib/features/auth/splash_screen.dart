import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/app_config.dart';
import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// App bootstrap. It validates any stored token with the server and then simply stops: the Session emits
/// and the router redirects to the right place (intro, login, patient or doctor home). Nothing here
/// navigates by hand, so there is no duplicate navigation and no way to flash the wrong dashboard.
/// Only a failure leaves the user here, with a way forward.
class SplashScreen extends ConsumerStatefulWidget {
  const SplashScreen({super.key});

  @override
  ConsumerState<SplashScreen> createState() => _SplashScreenState();
}

class _SplashScreenState extends ConsumerState<SplashScreen>
    with TickerProviderStateMixin {
  static const _restoreTimeout = Duration(seconds: 12);

  late final AnimationController _intro = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 550),
  )..forward();

  late final AnimationController _pulse = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1400),
  )..repeat(reverse: true);

  Object? _error;
  bool _restoring = false;

  @override
  void initState() {
    super.initState();
    unawaited(_restore());
  }

  @override
  void dispose() {
    _intro.dispose();
    _pulse.dispose();
    super.dispose();
  }

  Future<void> _restore() async {
    if (_restoring) return;
    final problem = AppConfig.configurationProblem;
    if (problem != null) {
      _pulse.stop(); // no endless decorative animation behind an error screen
      setState(() => _error = _ConfigProblem(problem));
      return;
    }
    _restoring = true;
    _pulse.repeat(reverse: true);
    setState(() => _error = null);
    try {
      // A hung server must not leave the user on a spinner forever.
      await ref.read(sessionProvider).restore().timeout(
            _restoreTimeout,
            onTimeout: () => throw const ApiException.timeout(),
          );
    } catch (e) {
      if (mounted) {
        _pulse.stop();
        setState(() => _error = e);
      }
    } finally {
      _restoring = false;
    }
  }

  @override
  Widget build(BuildContext context) {
    final error = _error;
    if (error != null) {
      return Scaffold(
        body: SafeArea(
          child: error is _ConfigProblem
              ? EmptyState(
                  icon: Icons.settings_suggest_rounded,
                  title: 'App not configured',
                  message: error.message,
                )
              : Column(
                  children: [
                    Expanded(
                      child: ErrorState(error: error, onRetry: _restore),
                    ),
                    Padding(
                      padding: const EdgeInsets.only(bottom: 16),
                      child: TextButton(
                        // Escape hatch if the stored session is the problem: forget it and go to Login.
                        onPressed: () =>
                            unawaited(ref.read(sessionProvider).expire()),
                        child: const Text('Sign in with a different account'),
                      ),
                    ),
                  ],
                ),
        ),
      );
    }

    return Scaffold(
      body: Container(
        width: double.infinity,
        height: double.infinity,
        decoration: const BoxDecoration(
          gradient: LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: [AppTheme.brand, AppTheme.brandDark],
          ),
        ),
        child: Center(
          child: FadeTransition(
            opacity: CurvedAnimation(parent: _intro, curve: Curves.easeOut),
            child: ScaleTransition(
              scale: Tween(begin: 0.88, end: 1.0).animate(
                CurvedAnimation(parent: _intro, curve: Curves.easeOutBack),
              ),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Stack(
                    alignment: Alignment.center,
                    children: [
                      // Subtle rotating/pulsing concentric rings
                      AnimatedBuilder(
                        animation: _pulse,
                        builder: (context, child) {
                          final scale = 1.0 + (_pulse.value * 0.08);
                          return Transform.scale(
                            scale: scale,
                            child: Container(
                              width: 140,
                              height: 140,
                              decoration: BoxDecoration(
                                shape: BoxShape.circle,
                                border: Border.all(
                                  color: Colors.white.withValues(
                                      alpha: 0.12 - (_pulse.value * 0.04)),
                                  width: 2,
                                ),
                              ),
                            ),
                          );
                        },
                      ),
                      AnimatedBuilder(
                        animation: _pulse,
                        builder: (context, child) {
                          return Container(
                            width: 112,
                            height: 112,
                            decoration: BoxDecoration(
                              shape: BoxShape.circle,
                              border: Border.all(
                                color: Colors.white.withValues(alpha: 0.2),
                                width: 1.5,
                              ),
                            ),
                          );
                        },
                      ),
                      // Animated heartbeat pulse for the logo
                      AnimatedBuilder(
                        animation: _pulse,
                        builder: (context, child) {
                          final beat = 1.0 + (_pulse.value * 0.04);
                          return Transform.scale(
                            scale: beat,
                            child: const AppLogo(size: 78, light: true),
                          );
                        },
                      ),
                    ],
                  ),
                  const SizedBox(height: 28),
                  Text(
                    AppConfig.appName,
                    style: Theme.of(context).textTheme.headlineMedium?.copyWith(
                          fontWeight: FontWeight.w600,
                          color: Colors.white,
                          letterSpacing: -0.5,
                        ),
                  ),
                  const SizedBox(height: 8),
                  const Text(
                    'Care that fits your day',
                    style: TextStyle(
                      color: Color(0xE6FFFFFF),
                      fontSize: 14,
                      fontWeight: FontWeight.w500,
                    ),
                  ),
                  const SizedBox(height: 36),
                  const SizedBox(
                    height: 24,
                    width: 24,
                    child: CircularProgressIndicator(
                      strokeWidth: 2.5,
                      valueColor: AlwaysStoppedAnimation<Color>(Colors.white),
                    ),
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

class _ConfigProblem {
  const _ConfigProblem(this.message);

  final String message;
}
