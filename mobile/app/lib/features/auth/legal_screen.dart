import 'package:flutter/material.dart';

import '../../core/app_config.dart';
import '../../core/widgets.dart';
import '../../core/theme.dart';

enum LegalKind { terms, privacy }

/// Terms of Service and Privacy Policy. This is a DRAFT template: it must be reviewed by qualified counsel
/// for the operating region and service category before launch (same text as the web portal).
class LegalScreen extends StatelessWidget {
  const LegalScreen({super.key, required this.kind});

  final LegalKind kind;

  @override
  Widget build(BuildContext context) {
    final sections = kind == LegalKind.terms ? _terms : _privacy;
    return Scaffold(
      appBar: AppBar(
        leading: const AppBackButton(),
        title: Text(
          kind == LegalKind.terms ? 'Terms of Service' : 'Privacy Policy',
        ),
      ),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(20),
          children: [
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: const Color(0xFFFBF1DC),
                borderRadius: BorderRadius.circular(8),
              ),
              child: const Text(
                'Draft for legal review. This is a starting template, not final legal text.',
                style: TextStyle(color: AppTheme.warning, fontSize: 13),
              ),
            ),
            for (final (title, body) in sections) ...[
              const SizedBox(height: 22),
              Text(
                title,
                style: const TextStyle(
                  fontWeight: FontWeight.w600,
                  fontSize: 15,
                ),
              ),
              const SizedBox(height: 6),
              Text(
                body,
                style: const TextStyle(color: AppTheme.inkSoft, height: 1.5),
              ),
            ],
          ],
        ),
      ),
    );
  }

  static const _terms = [
    (
      'Not an emergency service',
      '${AppConfig.appName} does not provide emergency, crisis or urgent-care services. If you or someone else may be in danger, or you are experiencing a medical or mental-health emergency, contact your local emergency number immediately.',
    ),
    (
      'Accounts',
      'Patients create their own account and must provide accurate information. Doctor accounts are created by platform administrators. Keep your password confidential.',
    ),
    (
      'Booking, cancellation and rescheduling',
      'Appointments are confirmed when a time slot is successfully reserved. You may cancel or reschedule within the deadlines shown at booking and on your appointment page.',
    ),
    (
      'Consultations',
      'Consultations take place over a secure video connection within the join window shown on your appointment. Calls are not recorded. Doctors exercise their own professional judgement; the platform does not provide automated diagnosis or treatment recommendations.',
    ),
    (
      'Acceptable use',
      'Do not misuse the platform or attempt to access other users\' data. Accounts that breach these terms may be suspended.',
    ),
  ];

  static const _privacy = [
    (
      'Information we collect',
      'Account details (name, email, optional phone), appointment details (doctor, time, status and an optional note you add), the outcome a doctor records after a consultation, and technical data needed to keep the service secure.',
    ),
    (
      'How we use it',
      'To provide bookings and video consultations, send confirmations and reminders, keep the platform secure, and meet legal obligations. Push notifications and emails never include health details.',
    ),
    (
      'Who can see it',
      'Your doctor sees only what they need for your consultation. Doctors cannot see other patients\' information. Administrators can see account and appointment records to operate the service, and sensitive actions are logged.',
    ),
    (
      'Video calls',
      'Calls use a third-party real-time video provider and are not recorded. Access is granted through short-lived credentials issued only to the two participants during the scheduled window.',
    ),
    (
      'Retention and deletion',
      'We keep records as long as needed to provide the service and meet legal requirements. Contact support to request access to or deletion of your data.',
    ),
  ];
}
