import '../util/format.dart';
import 'json.dart';

/// One prescribed medicine line.
class Medicine {
  const Medicine({
    required this.name,
    this.dosage = '',
    this.frequency = '',
    this.duration = '',
    this.instructions = '',
  });

  factory Medicine.fromJson(Json json) => Medicine(
        name: json.str('name'),
        dosage: json.str('dosage'),
        frequency: json.str('frequency'),
        duration: json.str('duration'),
        instructions: json.str('instructions'),
      );

  final String name;
  final String dosage;
  final String frequency;
  final String duration;
  final String instructions;

  Json toJson() => {
        'name': name.trim(),
        if (dosage.trim().isNotEmpty) 'dosage': dosage.trim(),
        if (frequency.trim().isNotEmpty) 'frequency': frequency.trim(),
        if (duration.trim().isNotEmpty) 'duration': duration.trim(),
        if (instructions.trim().isNotEmpty) 'instructions': instructions.trim(),
      };

  /// "500 mg · Thrice daily · 3 days"
  String get summary => [dosage, frequency, duration]
      .where((s) => s.trim().isNotEmpty)
      .join(' · ');
}

class NoteParty {
  const NoteParty({
    required this.id,
    required this.name,
    this.specialty,
    this.qualifications,
    this.licenseNumber,
    this.age,
    this.gender,
    this.photoUrl,
  });

  factory NoteParty.fromJson(Json json) => NoteParty(
        id: json.integer('id'),
        name: json.str('name'),
        specialty: json.strOrNull('specialty'),
        qualifications: json.strOrNull('qualifications'),
        licenseNumber: json.strOrNull('license_number'),
        age: json.integerOrNull('age'),
        gender: json.strOrNull('gender'),
        photoUrl: json.strOrNull('photo_url'),
      );

  final int id;
  final String name;
  final String? photoUrl;
  final String? specialty;
  final String? qualifications;
  final String? licenseNumber;
  final int? age;
  final String? gender;

  /// "34 years · Female", or null when neither is known.
  String? get demographics {
    final parts = [
      if (age != null) '$age years',
      if (gender != null && gender!.isNotEmpty)
        gender![0].toUpperCase() + gender!.substring(1),
    ];
    return parts.isEmpty ? null : parts.join(' · ');
  }
}

/// A saved consultation note exactly as the server returns it: always the complete note.
class ConsultationNote {
  const ConsultationNote({
    required this.id,
    required this.consultationId,
    required this.appointmentId,
    required this.status,
    required this.revision,
    required this.consultationDate,
    required this.doctor,
    required this.patient,
    this.durationMinutes,
    this.chiefComplaints,
    this.symptoms,
    this.diagnosis,
    this.clinicalObservations,
    this.treatmentPlan,
    this.medicines = const [],
    this.followUpInstructions,
    this.followUpDate,
    this.additionalNotes,
    this.canEdit = false,
    this.updatedAt,
  });

  factory ConsultationNote.fromJson(Json json) => ConsultationNote(
        id: json.integer('id'),
        consultationId: json.str('consultation_id'),
        appointmentId: json.integer('appointment_id'),
        status: json.str('status', 'draft'),
        revision: json.integer('revision', 1),
        // Local wall-clock of the platform timezone is what people expect to read ("10:00 AM").
        consultationDate: _localWallClock(json.str('consultation_date_local')) ??
            json.dateTime('consultation_date')?.toIst() ??
            DateTime.fromMillisecondsSinceEpoch(0),
        durationMinutes: json.integerOrNull('duration_minutes'),
        doctor: NoteParty.fromJson(json.obj('doctor') ?? const {}),
        patient: NoteParty.fromJson(json.obj('patient') ?? const {}),
        chiefComplaints: json.strOrNull('chief_complaints'),
        symptoms: json.strOrNull('symptoms'),
        diagnosis: json.strOrNull('diagnosis'),
        clinicalObservations: json.strOrNull('clinical_observations'),
        treatmentPlan: json.strOrNull('treatment_plan'),
        medicines:
            json.objects('prescribed_medicines').map(Medicine.fromJson).toList(),
        followUpInstructions: json.strOrNull('follow_up_instructions'),
        followUpDate: DateTime.tryParse(json.str('follow_up_date')),
        additionalNotes: json.strOrNull('additional_notes'),
        canEdit: json.boolean('can_edit'),
        updatedAt: json.dateTime('updated_at'),
      );

  /// "2026-11-05 10:00" (already in the platform timezone) -> a DateTime holding those wall-clock numbers.
  static DateTime? _localWallClock(String v) =>
      v.isEmpty ? null : DateTime.tryParse(v.replaceFirst(' ', 'T'));

  final int id;

  /// The appointment reference people quote ("APT-..."): a consultation is an appointment.
  final String consultationId;
  final int appointmentId;
  final String status;
  final int revision;
  final DateTime consultationDate;
  final int? durationMinutes;
  final NoteParty doctor;
  final NoteParty patient;
  final String? chiefComplaints;
  final String? symptoms;
  final String? diagnosis;
  final String? clinicalObservations;
  final String? treatmentPlan;
  final List<Medicine> medicines;
  final String? followUpInstructions;
  final DateTime? followUpDate;
  final String? additionalNotes;
  final bool canEdit;
  final DateTime? updatedAt;

  bool get isFinal => status == 'final';
  bool get isDraft => !isFinal;

  /// A one-line diagnosis for list cards, falling back to the complaints, then a neutral line for drafts.
  String get diagnosisSummary => _firstLine(diagnosis) ??
      _firstLine(chiefComplaints) ??
      'No diagnosis recorded';

  /// Treatment for list cards: the plan, otherwise the medicines' names.
  String? get treatmentSummary =>
      _firstLine(treatmentPlan) ??
      (medicines.isEmpty ? null : medicines.map((m) => m.name).join(', '));

  static String? _firstLine(String? v) {
    final t = v?.trim();
    return (t == null || t.isEmpty) ? null : t.split('\n').first;
  }
}

/// The notes form's contents. Used for the request body, for validation before sending, and (as JSON) for the
/// locally preserved copy that survives a lost connection or an app restart.
class NoteDraft {
  const NoteDraft({
    this.chiefComplaints = '',
    this.symptoms = '',
    this.diagnosis = '',
    this.clinicalObservations = '',
    this.treatmentPlan = '',
    this.medicines = const [],
    this.followUpInstructions = '',
    this.followUpDate,
    this.additionalNotes = '',
  });

  factory NoteDraft.fromNote(ConsultationNote n) => NoteDraft(
        chiefComplaints: n.chiefComplaints ?? '',
        symptoms: n.symptoms ?? '',
        diagnosis: n.diagnosis ?? '',
        clinicalObservations: n.clinicalObservations ?? '',
        treatmentPlan: n.treatmentPlan ?? '',
        medicines: n.medicines,
        followUpInstructions: n.followUpInstructions ?? '',
        followUpDate: n.followUpDate,
        additionalNotes: n.additionalNotes ?? '',
      );

  factory NoteDraft.fromStored(Json json) => NoteDraft(
        chiefComplaints: json.str('chief_complaints'),
        symptoms: json.str('symptoms'),
        diagnosis: json.str('diagnosis'),
        clinicalObservations: json.str('clinical_observations'),
        treatmentPlan: json.str('treatment_plan'),
        medicines:
            json.objects('prescribed_medicines').map(Medicine.fromJson).toList(),
        followUpInstructions: json.str('follow_up_instructions'),
        followUpDate: DateTime.tryParse(json.str('follow_up_date')),
        additionalNotes: json.str('additional_notes'),
      );

  final String chiefComplaints;
  final String symptoms;
  final String diagnosis;
  final String clinicalObservations;
  final String treatmentPlan;
  final List<Medicine> medicines;
  final String followUpInstructions;
  final DateTime? followUpDate;
  final String additionalNotes;

  bool get isEmpty =>
      chiefComplaints.trim().isEmpty &&
      symptoms.trim().isEmpty &&
      diagnosis.trim().isEmpty &&
      clinicalObservations.trim().isEmpty &&
      treatmentPlan.trim().isEmpty &&
      medicines.isEmpty &&
      followUpInstructions.trim().isEmpty &&
      followUpDate == null &&
      additionalNotes.trim().isEmpty;

  /// Field -> message for what is missing to SAVE NOTES (final). The server validates again.
  Map<String, String> finalErrors() => {
        if (chiefComplaints.trim().isEmpty)
          'chief_complaints': 'Chief complaints are required.',
        if (diagnosis.trim().isEmpty) 'diagnosis': 'A diagnosis is required.',
        if (medicines.any((m) => m.name.trim().isEmpty))
          'prescribed_medicines': 'Every medicine needs a name.',
      };

  /// Medicines with a blank name are dropped from a draft rather than rejected.
  Json toJson() => {
        'chief_complaints': chiefComplaints.trim(),
        'symptoms': symptoms.trim(),
        'diagnosis': diagnosis.trim(),
        'clinical_observations': clinicalObservations.trim(),
        'treatment_plan': treatmentPlan.trim(),
        'prescribed_medicines': medicines.map((m) => m.toJson()).toList(),
        'follow_up_instructions': followUpInstructions.trim(),
        'follow_up_date': followUpDate == null ? null : _iso(followUpDate!),
        'additional_notes': additionalNotes.trim(),
      };

  static String _iso(DateTime d) =>
      '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';
}

/// What the editor needs to know before it opens: the existing note (if any) and whether notes may be written now.
class NoteLookup {
  const NoteLookup({this.note, this.canWrite = true, this.blockedReason});

  final ConsultationNote? note;
  final bool canWrite;
  final String? blockedReason;
}

enum NotePeriod {
  all('All', null),
  today('Today', 'today'),
  week('This week', 'week'),
  month('This month', 'month'),
  custom('Custom', null);

  const NotePeriod(this.label, this.apiValue);
  final String label;
  final String? apiValue;
}

/// The Reports filters. Value-equal, so it can key a provider.
class NoteFilter {
  const NoteFilter({
    this.period = NotePeriod.all,
    this.from,
    this.to,
    this.query = '',
    this.oldestFirst = false,
  });

  final NotePeriod period;
  final DateTime? from;
  final DateTime? to;
  final String query;
  final bool oldestFirst;

  bool get isActive =>
      period != NotePeriod.all || query.trim().isNotEmpty;

  NoteFilter copyWith({
    NotePeriod? period,
    DateTime? from,
    DateTime? to,
    String? query,
    bool? oldestFirst,
    bool clearRange = false,
  }) =>
      NoteFilter(
        period: period ?? this.period,
        from: clearRange ? null : (from ?? this.from),
        to: clearRange ? null : (to ?? this.to),
        query: query ?? this.query,
        oldestFirst: oldestFirst ?? this.oldestFirst,
      );

  Map<String, dynamic> toQuery({int page = 1}) => {
        'page': page,
        'per_page': 20,
        'sort': oldestFirst ? 'oldest' : 'newest',
        if (period.apiValue != null) 'period': period.apiValue,
        if (period == NotePeriod.custom && from != null) 'from': _iso(from!),
        if (period == NotePeriod.custom && to != null) 'to': _iso(to!),
        if (query.trim().isNotEmpty) 'q': query.trim(),
      };

  static String _iso(DateTime d) =>
      '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  @override
  bool operator ==(Object other) =>
      other is NoteFilter &&
      other.period == period &&
      other.from == from &&
      other.to == to &&
      other.query == query &&
      other.oldestFirst == oldestFirst;

  @override
  int get hashCode => Object.hash(period, from, to, query, oldestFirst);
}
