@extends('pages.legal')
@section('title', 'Terms of Service')

@section('body')
    <h1>Terms of Service</h1>
    <p>These terms govern your use of {{ config('app.name') }}, a platform for booking and attending online consultations with independent doctors and therapists.</p>

    <h2>1. Not an emergency service</h2>
    <p>{{ config('app.name') }} does not provide emergency, crisis or urgent-care services. If you or someone else may be in danger, or you are experiencing a medical or mental-health emergency, contact your local emergency number immediately.</p>

    <h2>2. Accounts</h2>
    <ul>
        <li>Patients create their own account and must provide accurate information.</li>
        <li>Doctor accounts are created by platform administrators; doctors cannot self-register.</li>
        <li>You are responsible for keeping your password confidential.</li>
    </ul>

    <h2>3. Booking, cancellation and rescheduling</h2>
    <p>Appointments are confirmed when a time slot is successfully reserved. You may cancel or reschedule within the deadlines shown at booking and on your appointment page. Late changes may not be possible. Where fees apply, refunds follow the policy displayed at the time of booking.</p>

    <h2>4. Consultations</h2>
    <p>Consultations take place over a secure video connection within the join window shown on your appointment. Calls are not recorded. Doctors exercise their own professional judgement; the platform does not provide automated diagnosis or treatment recommendations.</p>

    <h2>5. Acceptable use</h2>
    <p>You agree not to misuse the platform, attempt to access other users' data, or interfere with its operation. We may suspend accounts that breach these terms.</p>

    <h2>6. Changes</h2>
    <p>We may update these terms. Continued use after an update means you accept the revised terms.</p>
@endsection
