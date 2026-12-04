@extends('pages.legal')
@section('title', 'Delete your account')

@php
    $app = config('app.name');
    $contact = config('doctorapp.contact');
@endphp

@section('body')
    <h1>Delete your {{ $app }} account</h1>
    <p>You can ask us to delete your {{ $app }} account and the personal data linked to it at any time. This page explains how, and what happens next.</p>

    <h2>How to request deletion</h2>
    <ul>
        <li><strong>In the app:</strong> open <strong>Menu</strong> and tap <strong>Delete my account</strong>, then send the request. It reaches our support team directly.</li>
        <li>
            <strong>By email:</strong>
            @if ($contact['email'])
                write to <a href="mailto:{{ $contact['email'] }}?subject=Delete%20my%20{{ rawurlencode($app) }}%20account">{{ $contact['email'] }}</a> from the email address of your account, with the subject "Delete my account".
            @else
                use the Support option in the app, or the contact details in our <a href="{{ route('privacy') }}">Privacy Policy</a>, from the email address of your account.
            @endif
        </li>
    </ul>
    <p>To protect you, we may ask you to confirm that the request is really yours before we act on it.</p>

    <h2>What we delete</h2>
    <ul>
        <li>Your profile details: name, contact details, date of birth, gender and profile photo.</li>
        <li>Your sign-in details, including any linked Google or Microsoft sign-in, and the notification tokens of your devices.</li>
        <li>Your chat messages and support conversations, where the law does not require us to keep them.</li>
    </ul>

    <h2>What we may keep, and why</h2>
    <ul>
        <li>Consultation and clinical records, and appointment history, that medical regulations require the doctor or hospital to keep (commonly at least three years). Where possible they are de-identified.</li>
        <li>Payment, refund and invoice records that tax and accounting laws require us to keep.</li>
        <li>Security and audit logs needed to protect the service and to handle disputes.</li>
    </ul>

    <h2>How long it takes</h2>
    <p>We aim to complete deletion within 30 days of confirming your request. Deletion cannot be undone: you will need to create a new account to use {{ $app }} again, and upcoming appointments will be cancelled.</p>
@endsection
