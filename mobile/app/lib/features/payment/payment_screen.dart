import 'dart:async';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import 'payment_flow.dart';

/// Pay for a held appointment. The slot is reserved for a short time; it is confirmed only after the SERVER has verified
/// the payment with PhonePe. Success, failure, cancel, pending and retry each have their own clear screen state, and
/// nothing here shows technical text.
class PaymentScreen extends ConsumerStatefulWidget {
  const PaymentScreen({super.key, required this.appointmentId});

  final int appointmentId;

  @override
  ConsumerState<PaymentScreen> createState() => _PaymentScreenState();
}

class _PaymentScreenState extends ConsumerState<PaymentScreen> {
  PayOutcome? _outcome;
  bool _busy = false;
  int? _paymentId;
  Timer? _poll;
  int _polls = 0;
  Timer? _clock;

  @override
  void initState() {
    super.initState();
    _clock = Timer.periodic(const Duration(seconds: 1), (_) {
      if (mounted) setState(() {});
    });
  }

  @override
  void dispose() {
    _poll?.cancel();
    _clock?.cancel();
    super.dispose();
  }

  Future<void> _pay() async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _outcome = null;
    });
    final outcome = await ref.read(paymentFlowProvider).run(widget.appointmentId);
    if (!mounted) return;
    _apply(outcome);
  }

  void _apply(PayOutcome outcome) {
    setState(() {
      _busy = false;
      _outcome = outcome;
    });
    ref.invalidate(patientAppointmentProvider(widget.appointmentId));
    if (outcome.result == PayResult.confirmed || outcome.result == PayResult.alreadyPaid) {
      _poll?.cancel();
      context.go('/patient/booking/success/${widget.appointmentId}');
    } else if (outcome.result == PayResult.pending || outcome.result == PayResult.cancelled) {
      _startPolling();
    } else {
      _poll?.cancel();
    }
  }

  /// A payment PhonePe has not finished is re-checked (the server also reconciles on its own): every 8 s for ~2 minutes.
  void _startPolling() {
    _poll?.cancel();
    _polls = 0;
    _poll = Timer.periodic(const Duration(seconds: 8), (t) async {
      if (!mounted || _busy || ++_polls > 15) {
        t.cancel();
        return;
      }
      await _check(quiet: true);
    });
  }

  Future<void> _check({bool quiet = false}) async {
    final id = _paymentId ?? await _latestPaymentId();
    if (id == null) return;
    if (!quiet) setState(() => _busy = true);
    final outcome = await ref.read(paymentFlowProvider).verify(id);
    if (!mounted) return;
    if (outcome.result == PayResult.pending && quiet) return;
    _apply(outcome);
  }

  Future<int?> _latestPaymentId() async {
    try {
      final page = await ref.read(paymentRepositoryProvider).history();
      final ref0 = ref.read(patientAppointmentProvider(widget.appointmentId)).valueOrNull?.reference;
      final match = page.items.where((p) => p.appointmentReference == ref0 && p.isPending);
      return _paymentId = match.isEmpty ? null : match.first.id;
    } catch (_) {
      return null;
    }
  }

  @override
  Widget build(BuildContext context) {
    final value = ref.watch(patientAppointmentProvider(widget.appointmentId));
    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Complete payment')),
      body: SafeArea(
        child: AsyncView<Appointment>(
          value: value,
          onRetry: () => ref.invalidate(patientAppointmentProvider(widget.appointmentId)),
          loading: const DetailSkeleton(),
          builder: _body,
        ),
      ),
    );
  }

  Widget _body(Appointment a) {
    final start = a.startsAt.toIst();
    final left = a.expiresAt?.difference(DateTime.now());
    final held = a.awaitingPayment && (left == null || !left.isNegative);
    final outcome = _outcome;

    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        SectionCard(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              PersonAvatar(name: a.doctor?.name ?? 'Doctor', url: a.doctor?.photoUrl, radius: 22),
              const SizedBox(width: 12),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(a.doctor?.name ?? 'Your doctor', style: const TextStyle(fontWeight: FontWeight.w600)),
                  if (a.hospitalName != null)
                    Text(a.hospitalName!, style: const TextStyle(color: AppTheme.inkSoft, fontSize: 12.5)),
                ]),
              ),
            ]),
            const Divider(height: 24),
            _row('Date', Fmt.date(start)),
            _row('Time', '${Fmt.time(start)} ${Ist.label}'),
            _row('Reference', a.reference),
            const Divider(height: 24),
            _row('Consultation fee', Fmt.money(a.feeAmount, a.currency), bold: true),
          ]),
        ),
        const SizedBox(height: 14),
        if (held && left != null)
          _notice(Icons.timer_outlined, 'Your slot is held for ${Fmt.duration(left)}. Pay before then to confirm it.', AppTheme.warning),
        if (!a.awaitingPayment && a.status != AppointmentStatus.pendingPayment && outcome == null)
          _notice(Icons.check_circle_outline_rounded, 'This appointment does not need a payment.', AppTheme.success),
        if (outcome != null) _outcomeCard(outcome),
        const SizedBox(height: 18),
        if (a.awaitingPayment) ...[
          BusyButton(
            label: _label(a, outcome),
            icon: Icons.lock_outline_rounded,
            busy: _busy,
            onPressed: _busy || !held ? null : _pay,
          ),
          if (outcome?.result == PayResult.pending || outcome?.result == PayResult.cancelled) ...[
            const SizedBox(height: 10),
            BusyButton(label: 'Check payment status', icon: Icons.refresh_rounded, secondary: true, onPressed: _busy ? null : _check),
          ],
        ],
        if (!held && a.awaitingPayment)
          const Padding(
            padding: EdgeInsets.only(top: 12),
            child: Text('This slot is no longer held. Please choose a time again.', textAlign: TextAlign.center, style: TextStyle(color: AppTheme.inkSoft)),
          ),
        const SizedBox(height: 8),
        const Text(
          'Payments are processed securely by PhonePe. You are never charged for a booking we could not confirm.',
          textAlign: TextAlign.center,
          style: TextStyle(color: AppTheme.inkMuted, fontSize: 12),
        ),
        const SizedBox(height: 6),
        TextButton(
          onPressed: () => context.go('/patient/appointment/${widget.appointmentId}'),
          child: const Text('View appointment'),
        ),
      ],
    );
  }

  String _label(Appointment a, PayOutcome? o) {
    final amount = Fmt.money(a.feeAmount, a.currency);
    return switch (o?.result) {
      PayResult.failed || PayResult.cancelled => 'Try again · $amount',
      _ => 'Pay $amount',
    };
  }

  Widget _row(String k, String v, {bool bold = false}) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 3),
        child: Row(children: [
          Text(k, style: const TextStyle(color: AppTheme.inkSoft)),
          const Spacer(),
          Flexible(child: Text(v, textAlign: TextAlign.end, style: TextStyle(fontWeight: bold ? FontWeight.w700 : FontWeight.w500))),
        ]),
      );

  Widget _notice(IconData icon, String text, Color color) => Container(
        margin: const EdgeInsets.only(bottom: 10),
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(color: color.withValues(alpha: 0.1), borderRadius: BorderRadius.circular(10)),
        child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Icon(icon, size: 18, color: color),
          const SizedBox(width: 10),
          Expanded(child: Text(text, style: TextStyle(color: color, fontWeight: FontWeight.w600, fontSize: 13))),
        ]),
      );

  /// One calm message per outcome. Technical detail never reaches this screen.
  Widget _outcomeCard(PayOutcome o) {
    final (icon, color, text) = switch (o.result) {
      PayResult.pending => (
          Icons.hourglass_top_rounded, AppTheme.warning,
          "We're confirming your payment with PhonePe. This can take a minute. Your slot stays held and you will not be charged twice."
        ),
      PayResult.cancelled => (
          Icons.info_outline_rounded, AppTheme.warning,
          "You closed the payment page. If any amount was taken we'll confirm it here. Otherwise you can try again while your slot is held."
        ),
      PayResult.failed => (
          Icons.error_outline_rounded, AppTheme.danger,
          o.message ?? "We couldn't confirm your payment. Please check your payment status before trying again."
        ),
      PayResult.expired => (
          Icons.timer_off_outlined, AppTheme.danger,
          o.message ?? 'The time to pay for this slot has passed. Please choose a time again.'
        ),
      PayResult.unavailable => (
          Icons.cloud_off_rounded, AppTheme.danger,
          o.message ?? 'Online payments are not available right now. Please try again later.'
        ),
      PayResult.offline => (
          Icons.wifi_off_rounded, AppTheme.danger,
          "We can't connect right now. Please check your internet connection. If you already paid, tap Check payment status."
        ),
      _ => (Icons.check_circle_outline_rounded, AppTheme.success, o.message ?? ''),
    };
    return Semantics(liveRegion: true, child: _notice(icon, text, color));
  }
}
