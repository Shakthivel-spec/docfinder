import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/providers.dart';
import '../../core/role_theme.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../shared/slot_picker.dart';
import 'booking_review_screen.dart';

class DoctorProfileScreen extends ConsumerStatefulWidget {
  const DoctorProfileScreen({super.key, required this.doctorId});

  final int doctorId;

  @override
  ConsumerState<DoctorProfileScreen> createState() =>
      _DoctorProfileScreenState();
}

class _DoctorProfileScreenState extends ConsumerState<DoctorProfileScreen> {
  Slot? _slot;
  ConsultationModeOption? _mode;
  final _note = TextEditingController();
  int _refresh = 0;

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _continue(Doctor doctor, ConsultationModeOption mode) async {
    final result = await context.push<String>(
      '/patient/booking/review',
      extra: BookingDraft(
        doctor: doctor,
        slot: _slot!,
        mode: mode,
        note: _note.text.trim().isEmpty ? null : _note.text.trim(),
      ),
    );
    // The server said the slot was taken: reload fresh availability instead of showing stale slots.
    if (result == 'conflict' && mounted) setState(() => _refresh++);
  }

  @override
  Widget build(BuildContext context) {
    final doctorAsync = ref.watch(doctorProvider(widget.doctorId));
    final config = ref.watch(platformConfigProvider).valueOrNull;

    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Doctor')),
      body: AsyncView<Doctor>(
        value: doctorAsync,
        onRetry: () => ref.invalidate(doctorProvider(widget.doctorId)),
        loading: const DetailSkeleton(),
        builder: (doctor) {
          final enabled = config?.enabledModes;
          final modes = doctor.modes
              .where((m) => enabled == null || enabled.contains(m.value))
              .toList();
          final mode =
              _mode != null && modes.any((m) => m.value == _mode!.value)
              ? _mode
              : (modes.isEmpty ? null : modes.first);

          return ListView(
            padding: const EdgeInsets.all(16),
            children: [
              SectionCard(
                child: Column(
                  children: [
                    Row(
                      children: [
                        PersonAvatar(
                          name: doctor.displayName,
                          url: doctor.photoUrl,
                          radius: 36,
                        ),
                        const SizedBox(width: 16),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                doctor.displayName,
                                style: Theme.of(context).textTheme.titleLarge
                                    ?.copyWith(fontWeight: FontWeight.w600),
                              ),
                              Text(
                                doctor.specialtyName ?? '',
                                style: TextStyle(
                                  color: context.palette.brand,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                              Text(
                                doctor.qualifications,
                                style: const TextStyle(
                                  color: AppTheme.inkSoft,
                                  fontSize: 13,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                    const Divider(height: 28),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceAround,
                      children: [
                        _Stat('Experience', '${doctor.experienceYears} yrs'),
                        _Stat('Session', '${doctor.durationMinutes} min'),
                        _Stat(
                          'Fee',
                          Fmt.money(doctor.consultationFee, doctor.currency),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
              if (doctor.bio != null && doctor.bio!.isNotEmpty) ...[
                const SizedBox(height: 12),
                SectionCard(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'About',
                        style: TextStyle(fontWeight: FontWeight.w600),
                      ),
                      const SizedBox(height: 6),
                      Text(
                        doctor.bio!,
                        style: const TextStyle(
                          color: AppTheme.inkSoft,
                          height: 1.45,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
              const SizedBox(height: 12),
              SectionCard(
                child: modes.isEmpty
                    ? const Text(
                        'This doctor has no consultation type available right now.',
                      )
                    : Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text(
                            'Book a consultation',
                            style: TextStyle(
                              fontWeight: FontWeight.w600,
                              fontSize: 15,
                            ),
                          ),
                          const SizedBox(height: 14),
                          if (modes.length > 1) ...[
                            const Text(
                              'Consultation type',
                              style: TextStyle(fontWeight: FontWeight.w600),
                            ),
                            const SizedBox(height: 8),
                            Wrap(
                              spacing: 8,
                              children: [
                                for (final m in modes)
                                  ChoiceChip(
                                    label: Text(m.label),
                                    selected: mode?.value == m.value,
                                    onSelected: (_) =>
                                        setState(() => _mode = m),
                                  ),
                              ],
                            ),
                            const SizedBox(height: 18),
                          ] else
                            Padding(
                              padding: const EdgeInsets.only(bottom: 14),
                              child: Text(
                                modes.first.label,
                                style: const TextStyle(color: AppTheme.inkSoft),
                              ),
                            ),
                          SlotPicker(
                            refreshToken: _refresh,
                            loadDates: () => ref
                                .read(catalogRepositoryProvider)
                                .dates(doctor.id),
                            loadSlots: (date) => ref
                                .read(catalogRepositoryProvider)
                                .slots(doctor.id, date),
                            onChanged: (s) => setState(() => _slot = s),
                          ),
                          const SizedBox(height: 18),
                          TextField(
                            controller: _note,
                            maxLines: 3,
                            maxLength: 1000,
                            decoration: AppTheme.input(
                              'Anything the doctor should know? (optional)',
                              hint: 'Shared only with your doctor',
                            ),
                          ),
                          const SizedBox(height: 8),
                          BusyButton(
                            label: _slot == null
                                ? 'Select a time to continue'
                                : 'Review booking',
                            onPressed: (_slot == null || mode == null)
                                ? null
                                : () => _continue(doctor, mode),
                          ),
                        ],
                      ),
              ),
              const SizedBox(height: 12),
              Text(
                config?.emergencyNotice ?? 'Not for emergencies. If you need urgent help, contact your local emergency number.',
                textAlign: TextAlign.center,
                style: const TextStyle(color: AppTheme.inkMuted, fontSize: 12),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat(this.label, this.value);

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Column(
    children: [
      Text(
        label,
        style: const TextStyle(
          fontSize: 10,
          color: AppTheme.inkMuted,
          fontWeight: FontWeight.w600,
        ),
      ),
      const SizedBox(height: 2),
      Text(value, style: const TextStyle(fontWeight: FontWeight.w600)),
    ],
  );
}
