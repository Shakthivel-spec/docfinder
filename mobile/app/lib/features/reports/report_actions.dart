import 'package:doctor_core/doctor_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/widgets.dart';
import '../notes/note_editor_sheet.dart';
import 'report_exporter.dart';

/// Downloads the complete consultation report as a PDF and opens the share sheet (save, print, send).
/// Returns true when the file was produced; failures are reported to the user and never thrown.
Future<bool> exportNotePdf(
    BuildContext context, WidgetRef ref, ConsultationNote note) async {
  final messenger = ScaffoldMessenger.of(context);
  void say(String message, {bool error = false}) => messenger
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(
      content: Text(message),
      behavior: SnackBarBehavior.floating,
      backgroundColor: error ? const Color(0xFFB42318) : const Color(0xFF10263F),
    ));
  try {
    await ref.read(reportExporterProvider).exportPdf(note);
    return true;
  } on ApiException catch (e) {
    say(e.isNetwork
        ? 'You are offline. Connect to the internet to download the report.'
        : e.message, error: true);
  } catch (_) {
    say('Could not prepare the PDF. Please try again.', error: true);
  }
  return false;
}

/// Opens the editor for a saved note (authoring doctor only; the server checks again). True when it was saved.
Future<bool> editNote(BuildContext context, ConsultationNote note) async {
  final saved = await showNoteEditor(context, appointmentId: note.appointmentId);
  if (saved != null && context.mounted) {
    showSnack(context, 'Consultation notes updated.');
  }
  return saved != null;
}
