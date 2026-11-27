/// The platform timezone, Asia/Kolkata. India has no daylight saving, so it is a fixed UTC+05:30 offset and needs no
/// timezone database. EVERY appointment date and time in the app is shown through this, whatever the phone's own
/// timezone is, so the patient, the doctor, the e-mails and the push notifications always agree.
abstract final class Ist {
  static const offset = Duration(hours: 5, minutes: 30);
  static const label = 'IST';

  /// The current IST wall clock (for "today" / greetings / day grouping; never compare it with real instants).
  static DateTime now() => DateTime.now().toIst();
}

extension IstDateTime on DateTime {
  /// This instant as an IST wall-clock value (fields = what a clock in Kolkata shows). Use it only for DISPLAY and
  /// calendar-day maths; keep the original instant for comparisons and countdowns.
  DateTime toIst() => toUtc().add(Ist.offset);
}

/// Display formatting without an `intl` dependency, so the core stays pure Dart.
abstract final class Fmt {
  static const _weekdays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
  static const _weekdaysLong = [
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday',
    'Sunday'
  ];
  static const _months = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec'
  ];

  /// Backend weekday numbering: 0 = Sunday ... 6 = Saturday.
  static const backendWeekdays = [
    'Sunday',
    'Monday',
    'Tuesday',
    'Wednesday',
    'Thursday',
    'Friday',
    'Saturday'
  ];

  static String weekdayShort(DateTime d) => _weekdays[d.weekday - 1];
  static String weekdayLong(DateTime d) => _weekdaysLong[d.weekday - 1];
  static String monthShort(DateTime d) => _months[d.month - 1];

  /// "Thu, 5 Nov 2026"
  static String date(DateTime d) =>
      '${weekdayShort(d)}, ${d.day} ${monthShort(d)} ${d.year}';

  /// "5 Nov"
  static String dayMonth(DateTime d) => '${d.day} ${monthShort(d)}';

  /// "10:30 AM"
  static String time(DateTime d) {
    final hour12 = d.hour % 12 == 0 ? 12 : d.hour % 12;
    final minute = d.minute.toString().padLeft(2, '0');
    return '$hour12:$minute ${d.hour < 12 ? 'AM' : 'PM'}';
  }

  /// "10:00 PM – 10:30 PM IST" for IST wall-clock values from [IstDateTime.toIst].
  static String timeRange(DateTime start, DateTime end) =>
      '${time(start)} – ${time(end)} ${Ist.label}';

  /// "Thu, 5 Nov 2026 · 10:30 AM"
  static String dateTime(DateTime d) => '${date(d)} · ${time(d)}';

  /// "INR 1,200" or "Free".
  static String money(int amount, String currency) =>
      amount <= 0 ? 'Free' : '$currency ${_grouped(amount)}';

  static String _grouped(int n) {
    final s = n.abs().toString();
    final buf = StringBuffer();
    for (var i = 0; i < s.length; i++) {
      if (i > 0 && (s.length - i) % 3 == 0) buf.write(',');
      buf.write(s[i]);
    }
    return n < 0 ? '-$buf' : buf.toString();
  }

  /// "09:00" -> "9:00 AM" (for the availability editor).
  static String hmTo12h(String hm) {
    final parts = hm.split(':');
    if (parts.length < 2) return hm;
    final h = int.tryParse(parts[0]);
    if (h == null) return hm;
    return '${h % 12 == 0 ? 12 : h % 12}:${parts[1]} ${h < 12 ? 'AM' : 'PM'}';
  }

  /// "yyyy-MM-dd" for a calendar date (no timezone semantics).
  static String isoDate(DateTime d) =>
      '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  /// "in 2 hours", "tomorrow", used for countdown-style hints.
  static String until(DateTime target, {DateTime? now}) {
    final diff = target.difference(now ?? DateTime.now());
    if (diff.isNegative) return 'now';
    if (diff.inMinutes < 1) return 'less than a minute';
    if (diff.inMinutes < 60) return '${diff.inMinutes} min';
    if (diff.inHours < 48) {
      return '${diff.inHours} h ${diff.inMinutes % 60} min';
    }
    return '${diff.inDays} days';
  }

  /// "05:30" call duration.
  static String duration(Duration d) {
    final m = (d.inMinutes % 60).toString().padLeft(2, '0');
    final s = (d.inSeconds % 60).toString().padLeft(2, '0');
    return d.inHours > 0 ? '${d.inHours}:$m:$s' : '$m:$s';
  }
}
