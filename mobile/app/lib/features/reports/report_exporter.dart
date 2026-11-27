import 'dart:io';

import 'package:doctor_core/doctor_core.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:path_provider/path_provider.dart';
import 'package:share_plus/share_plus.dart';

import '../../core/providers.dart';

/// Turns a saved consultation note into a PDF file the user can keep: the server renders the complete report from
/// the stored note (so the file can never be shorter than what was saved), the app saves it under the server's
/// file name (`Consultation_Report_<Patient>_<date>.pdf`) and opens the system share sheet, which offers
/// "Save to Files / Drive", "Print", "Open in" and every messaging or email app.
abstract interface class ReportExporter {
  Future<void> exportPdf(ConsultationNote note);
}

class SharePdfExporter implements ReportExporter {
  SharePdfExporter(this._notes);

  final ConsultationNoteRepository _notes;

  @override
  Future<void> exportPdf(ConsultationNote note) async {
    final file = await _notes.pdf(note.id);
    final name = _safeName(file.filename) ?? 'Consultation_Report_${note.id}.pdf';

    // A private cache folder that only ever holds the latest report: medical files are not left lying around.
    final dir = Directory('${(await getTemporaryDirectory()).path}/reports');
    if (await dir.exists()) await dir.delete(recursive: true);
    await dir.create(recursive: true);
    final path = '${dir.path}/$name';
    await File(path).writeAsBytes(file.bytes, flush: true);

    await SharePlus.instance.share(ShareParams(
      files: [XFile(path, mimeType: 'application/pdf', name: name)],
      subject: name,
      title: name,
    ));
  }

  /// The server's name is trusted for its content, not for being a safe path.
  static String? _safeName(String? name) {
    if (name == null) return null;
    final clean = name.replaceAll(RegExp(r'[^A-Za-z0-9._-]'), '_');
    return clean.toLowerCase().endsWith('.pdf') && clean.length > 4 ? clean : null;
  }
}

final reportExporterProvider = Provider<ReportExporter>(
  (ref) => SharePdfExporter(ref.watch(consultationNotesProvider)),
);
