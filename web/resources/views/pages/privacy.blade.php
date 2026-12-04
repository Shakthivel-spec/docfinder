@extends('pages.legal')
@section('title', 'Privacy Policy')

@php
    $app = config('app.name');
    $legal = config('doctorapp.legal');
    $contact = config('doctorapp.contact');
    $operator = $legal['company'] ?: $app;
@endphp

@section('body')
    <h1>Privacy Policy</h1>
    <p>This policy explains what personal information {{ $operator }} ("we", "us") collects through the {{ $app }} website and the {{ $app }} Android app, why we collect it, who we share it with, and the choices you have. By creating an account or booking an appointment you agree to this policy.</p>

    <h2>1. Information we collect</h2>
    <ul>
        <li><strong>Account details:</strong> your name, email address, optional phone number, optional date of birth and gender, optional profile photo, and your password (stored only as a secure hash, never in readable form). If you sign in with Google or Microsoft we receive your name, email address and that provider's account identifier. We never see your Google or Microsoft password.</li>
        <li><strong>Appointments:</strong> the doctor and hospital, date and time, consultation mode, status, booking reference, any note you add when booking, and when you checked in or joined the video room.</li>
        <li><strong>Health information:</strong> what you or your doctor record in the service: your booking note, messages in the doctor chat, and consultation notes written by your doctor (for example complaints, symptoms, diagnosis, treatment plan, prescribed medicines and follow-up advice). This is sensitive information. We use it only to provide your care and records.</li>
        <li><strong>Payments:</strong> the amount, status, and the order and transaction identifiers from our payment provider. We never receive or store your card number, UPI PIN or bank login. Payments are handled by PhonePe.</li>
        <li><strong>Support requests:</strong> the messages you send to our support team.</li>
        <li><strong>Device and security data:</strong> device type and operating system, app version, a push-notification token, IP address, browser or app user agent, and security, audit and error logs.</li>
        <li><strong>Camera, microphone and photos:</strong> the app asks for camera and microphone access only so you can take part in a video consultation, and for notifications so we can remind you of appointments. It reads a photo only when you choose one as your profile picture.</li>
    </ul>

    <h2>2. How we use it</h2>
    <ul>
        <li>To create your account, let you find doctors, book, pay for and attend consultations, and keep your records.</li>
        <li>To send verification codes, confirmations, reminders and notices about your appointments by email and push notification.</li>
        <li>To provide customer support, prevent fraud and abuse, keep the service secure, and meet legal obligations.</li>
        <li>To improve reliability, for example by fixing errors. We do not use your health information for advertising and we do not sell your data.</li>
    </ul>

    <h2>3. Who can see it</h2>
    <p>Your doctor and the hospital or clinic you booked with see what they need to hold your consultation: your name, contact details, booking note, appointment details, chat and the notes the doctor records. Doctors cannot see other patients' information. Our administrators can see account and appointment records to operate the service and provide support; their sensitive actions are logged. Administrators do not read your chat messages.</p>

    <h2>4. Service providers we share data with</h2>
    <ul>
        <li><strong>PhonePe</strong> processes payments and refunds.</li>
        <li><strong>Agora</strong> carries the live video and audio of consultations.</li>
        <li><strong>Google Firebase Cloud Messaging</strong> delivers push notifications to your phone.</li>
        <li><strong>Google and Microsoft</strong>, only if you choose to sign in with them.</li>
        <li><strong>Our email provider</strong> sends verification codes, confirmations and reminders.</li>
        <li><strong>Our hosting provider</strong> stores the service's data on its servers.</li>
    </ul>
    <p>These providers may process data outside India under their own safeguards. We may also disclose information when the law requires it or to protect people's safety and our rights.</p>

    <h2>5. Video consultations</h2>
    <p>Calls are <strong>not recorded</strong> by us. Access to a call is granted through short-lived credentials issued only to the two participants during the scheduled window. Please do not record a consultation without the other person's consent.</p>

    <h2>6. Security</h2>
    <p>Data travels over encrypted HTTPS connections. Chat messages are encrypted when stored, passwords are hashed, staff accounts can use two-step verification, and access to records is limited by role and logged. No system is completely secure, so please keep your password private and sign out on shared devices.</p>

    <h2>7. How long we keep it</h2>
    <p>We keep your account information while your account is active. Clinical and consultation records, and payment records, are kept for as long as medical, tax and other laws require (medical regulations in India commonly require clinical records to be kept for at least three years). Notification delivery logs are kept for a limited period, and security and audit logs are kept as needed to protect the service. After that we delete or anonymise the data.</p>

    <h2>8. Your rights and choices</h2>
    <p>You can ask us to give you a copy of your personal information, correct it, update your consent, or delete it, and you can complain about how we handle it. You can edit most account details in the app or on the website, and turn notifications off in your phone settings (appointment emails and reminders are part of the service). To make a request, use <strong>Menu &rarr; Support</strong> in the app or the contact details below. We aim to reply within 30 days.</p>

    <h2>9. Deleting your account</h2>
    <p>You can ask us to delete your account and personal data at any time, in the app (<strong>Menu &rarr; Delete my account</strong>) or from the <a href="{{ route('delete-account') }}">account deletion page</a>. Records we must keep by law are retained and, where possible, de-identified.</p>

    <h2>10. Children</h2>
    <p>{{ $app }} is intended for adults aged 18 and over. A parent or guardian may book an appointment for a child using their own account and is responsible for the child's information. If you believe a child has created an account without a parent's knowledge, contact us and we will remove it.</p>

    <h2>11. Changes to this policy</h2>
    <p>We may update this policy. When we make an important change we will notify you in the app or by email. The date at the bottom of this page shows when it was last updated.</p>

    <h2>12. Contact and grievances</h2>
    <p>{{ $operator }}@if ($contact['address']), {{ $contact['address'] }}@endif.</p>
    <ul>
        @if ($contact['email'])<li>Email: <a href="mailto:{{ $contact['email'] }}">{{ $contact['email'] }}</a></li>@endif
        @if ($contact['phone'])<li>Phone: {{ $contact['phone'] }}</li>@endif
        @if ($legal['grievance_name'] || $legal['grievance_email'])
            <li>Grievance Officer: {{ $legal['grievance_name'] }}@if ($legal['grievance_email']) (<a href="mailto:{{ $legal['grievance_email'] }}">{{ $legal['grievance_email'] }}</a>)@endif</li>
        @endif
        <li>In the app: <strong>Menu &rarr; Support</strong></li>
    </ul>
@endsection
