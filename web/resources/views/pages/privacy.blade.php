@extends('pages.legal')
@section('title', 'Privacy Policy')

@section('body')
    <h1>Privacy Policy</h1>
    <p>This policy explains what personal information {{ config('app.name') }} collects, why, and the choices you have.</p>

    <h2>Information we collect</h2>
    <ul>
        <li><strong>Account details:</strong> name, email address, optional phone number, password (stored only as a secure hash).</li>
        <li><strong>Appointment data:</strong> the doctor, time, mode, status and an optional note you add when booking.</li>
        <li><strong>Session outcome:</strong> the status a doctor records after a consultation (and any brief note they add).</li>
        <li><strong>Technical data:</strong> device and log information needed to keep the service secure.</li>
    </ul>

    <h2>How we use it</h2>
    <p>To provide bookings and video consultations, send confirmations and reminders, keep the platform secure, and meet legal obligations. Push notifications and emails never include health details beyond the fact and time of an appointment.</p>

    <h2>Who can see it</h2>
    <p>Your doctor sees only what they need to hold your consultation: your name, your booking note and appointment details. Doctors cannot see other patients' information. Administrators can see account and appointment records for operating the service, and sensitive actions are logged.</p>

    <h2>Video calls</h2>
    <p>Calls use a third-party real-time video provider. Calls are <strong>not recorded</strong>. Access is granted through short-lived credentials issued only to the two participants during the scheduled window.</p>

    <h2>Retention and deletion</h2>
    <p>We keep records for as long as needed to provide the service and meet legal requirements, then delete or anonymise them. Contact support to request access to or deletion of your data.</p>

    <h2>Contact</h2>
    <p>For privacy questions, contact the platform administrator through the Help section of your account.</p>
@endsection
