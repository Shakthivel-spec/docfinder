import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/profile_photo_editor.dart';
import '../../core/providers.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../auth/change_password_screen.dart';

/// Profile, settings and help for patients.
class PatientProfileScreen extends ConsumerStatefulWidget {
  const PatientProfileScreen({super.key});

  @override
  ConsumerState<PatientProfileScreen> createState() =>
      _PatientProfileScreenState();
}

class _PatientProfileScreenState extends ConsumerState<PatientProfileScreen> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _name;
  late final TextEditingController _phone;
  late final TextEditingController _dob;
  late final TextEditingController _timezone;
  String? _gender;
  bool _busy = false;
  Map<String, List<String>> _errors = {};

  @override
  void initState() {
    super.initState();
    final u = ref.read(sessionProvider).state.user;
    _name = TextEditingController(text: u?.name);
    _phone = TextEditingController(text: u?.phone);
    _dob = TextEditingController(text: u?.dateOfBirth);
    _timezone = TextEditingController(text: u?.timezone);
    _gender = u?.gender;
  }

  @override
  void dispose() {
    for (final c in [_name, _phone, _dob, _timezone]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _pickDob() async {
    final now = DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: DateTime.tryParse(_dob.text) ?? DateTime(now.year - 30),
      firstDate: DateTime(1900),
      lastDate: now,
    );
    if (picked != null) setState(() => _dob.text = Fmt.isoDate(picked));
  }

  Future<void> _save() async {
    setState(() => _errors = {});
    if (!_formKey.currentState!.validate()) return;
    setState(() => _busy = true);
    try {
      await ref
          .read(authRepositoryProvider)
          .updateProfile(
            name: _name.text,
            phone: _phone.text.trim().isEmpty ? null : _phone.text,
            dateOfBirth: _dob.text.isEmpty ? null : _dob.text,
            gender: _gender,
            timezone: _timezone.text.trim().isEmpty
                ? null
                : _timezone.text.trim(),
          );
      await ref.read(sessionProvider).reloadUser();
      if (mounted) showSnack(context, 'Your profile has been updated.');
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() => _errors = e.fieldErrors);
      if (e.fieldErrors.isEmpty) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final user = ref.watch(currentUserProvider).valueOrNull;

    return Scaffold(
      appBar: AppBar(leading: const AppBackButton(), title: const Text('Profile')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Row(
            children: [
              ProfilePhotoEditor(name: user?.name ?? '', url: user?.photoUrl, radius: 30),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      user?.name ?? '',
                      style: const TextStyle(
                        fontWeight: FontWeight.w600,
                        fontSize: 15,
                      ),
                    ),
                    Text(
                      user?.email ?? '',
                      style: const TextStyle(color: AppTheme.inkSoft),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 16),
          SectionCard(
            child: Form(
              key: _formKey,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text(
                    'Personal details',
                    style: TextStyle(fontWeight: FontWeight.w600),
                  ),
                  const SizedBox(height: 14),
                  TextFormField(
                    controller: _name,
                    decoration: AppTheme.input(
                      'Full name',
                      error: _errors['name']?.first,
                    ),
                    validator: (v) => Validators.required(v, 'Name'),
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _phone,
                    keyboardType: TextInputType.phone,
                    decoration: AppTheme.input(
                      'Phone',
                      error: _errors['phone']?.first,
                    ),
                    validator: Validators.phoneOptional,
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _dob,
                    readOnly: true,
                    onTap: _pickDob,
                    decoration: AppTheme.input(
                      'Date of birth',
                      error: _errors['date_of_birth']?.first,
                      suffix: const Icon(
                        Icons.calendar_today_rounded,
                        size: 18,
                      ),
                    ),
                  ),
                  const SizedBox(height: 12),
                  const Text(
                    'Gender',
                    style: TextStyle(fontWeight: FontWeight.w600),
                  ),
                  const SizedBox(height: 6),
                  Wrap(
                    spacing: 8,
                    children: [
                      for (final g in const {
                        'female': 'Female',
                        'male': 'Male',
                        'other': 'Other',
                        'prefer_not_to_say': 'Prefer not to say',
                      }.entries)
                        ChoiceChip(
                          label: Text(g.value),
                          selected: _gender == g.key,
                          onSelected: (s) =>
                              setState(() => _gender = s ? g.key : null),
                        ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _timezone,
                    decoration: AppTheme.input(
                      'Timezone',
                      hint: 'e.g. Asia/Kolkata',
                      error: _errors['timezone']?.first,
                    ),
                  ),
                  const SizedBox(height: 16),
                  BusyButton(
                    label: 'Save changes',
                    busy: _busy,
                    onPressed: _save,
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 12),
          MenuGroup(
            items: [
              MenuItem(
                icon: Icons.lock_outline_rounded,
                label: 'Change password',
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute<void>(
                    builder: (_) => const ChangePasswordScreen(),
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}
