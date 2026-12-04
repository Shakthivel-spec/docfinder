@extends('pages.legal')
@section('title', 'Terms and Conditions')

@php
    $app = config('app.name');
    $legal = config('doctorapp.legal');
    $contact = config('doctorapp.contact');
    $operator = $legal['company'] ?: $app;
@endphp

@section('body')
    <h1>Terms and Conditions</h1>
    <p>These terms govern your use of the {{ $app }} website and Android app, operated by {{ $operator }} ("we", "us"). {{ $app }} is a platform for finding doctors and booking, paying for and attending online consultations with independent doctors. By creating an account, booking an appointment or using the service you agree to these terms and to our <a href="{{ route('privacy') }}">Privacy Policy</a>.</p>

    <h2>1. We are a platform, not a medical provider</h2>
    <p>Doctors on {{ $app }} are independent practitioners who are responsible for their own medical advice, diagnosis and treatment. We provide the technology that connects you, handle bookings and payments, and do not practise medicine. We do not guarantee any medical outcome.</p>

    <h2>2. Not an emergency service</h2>
    <p>{{ $app }} is not an emergency service. If you or someone else may be in danger, or you have a medical or mental-health emergency, call your local emergency number or go to the nearest hospital immediately. Do not wait for an online appointment.</p>

    <h2>3. Eligibility and accounts</h2>
    <ul>
        <li>You must be 18 or older to create an account. A parent or guardian may book for a child using their own account.</li>
        <li>Give accurate information and keep it up to date. One person, one account.</li>
        <li>Keep your password confidential and tell us at once if you think someone else has used your account. You are responsible for activity on your account.</li>
        <li>Doctor and staff accounts are created by the platform or the hospital; doctors cannot self-register.</li>
    </ul>

    <h2>4. Booking, payment and fees</h2>
    <ul>
        <li>The consultation fee is shown before you pay. Fees are set by the doctor or hospital.</li>
        <li>When you choose a time we hold it for a short period while you pay. An appointment is confirmed only after your payment is confirmed by our payment provider, PhonePe. If you do not pay in time, the time is released.</li>
        <li>If a payment succeeds after the hold has expired and the time can no longer be given to you, the money is refunded.</li>
        <li>We never see or store your card, UPI PIN or bank credentials.</li>
    </ul>

    <h2>5. Cancelling, rescheduling and refunds</h2>
    <ul>
        <li>You can cancel or reschedule within the deadlines shown when you book and on your appointment page. After a deadline, a change may not be possible.</li>
        <li>You are refunded in full to your original payment method if you cancel within the allowed time, if the doctor cancels or cannot attend, or if a fault on our side stops the consultation from taking place. Refunds usually reach you within the payment provider's normal timelines.</li>
        <li>If you do not join your appointment, it may be marked as missed and the fee may not be refunded, unless the doctor was absent or a technical fault on our side prevented the call.</li>
        <li>If you are unhappy with a refund decision, use <strong>Menu &rarr; Support</strong> in the app and we will review it.</li>
    </ul>

    <h2>6. Consultations</h2>
    <ul>
        <li>Consultations take place over a secure video connection. The room opens a few minutes before the start time and closes shortly after the booked end, as shown on your appointment. Calls are not recorded by us, and you must not record a consultation without everyone's consent.</li>
        <li>Give your doctor accurate and complete information about your health. Advice and prescriptions are given by the doctor under the rules that apply to online consultations; follow their instructions and seek in-person care when they advise it.</li>
        <li>Online consultation has limits. A doctor may decide that you need to be examined in person.</li>
    </ul>

    <h2>7. Acceptable use</h2>
    <p>You agree not to misuse the service. In particular, do not: use someone else's account or identity; harass, threaten or abuse doctors, staff or other users; share unlawful, offensive or false content; try to access other people's data; interfere with or reverse-engineer the service; or use it for anything illegal. We may suspend or close accounts that break these terms.</p>

    <h2>8. Your information and our content</h2>
    <p>You keep ownership of the information you give us and allow us to use it to provide the service as described in the Privacy Policy. The {{ $app }} name, logo, app and website are owned by us or our licensors and may not be copied or used without permission.</p>

    <h2>9. Third-party services and availability</h2>
    <p>The service relies on third parties (for example payments, video, notifications and hosting). We work to keep {{ $app }} available, but we cannot promise it will always be uninterrupted or error-free, and we may change or pause features for maintenance or safety.</p>

    <h2>10. Disclaimers and limits on liability</h2>
    <p>To the extent the law allows, the service is provided "as is", we are not liable for the medical advice or treatment given by doctors, and we are not liable for indirect or consequential losses. Our total liability to you for a claim connected with the service is limited to the fees you paid for the appointment concerned. Nothing in these terms limits any right or liability that cannot be limited under applicable law, including your rights as a consumer.</p>

    <h2>11. Suspension, closing your account and deleting your data</h2>
    <p>You may stop using the service at any time and may ask us to delete your account (see <a href="{{ route('delete-account') }}">account deletion</a>). We may suspend or close an account that breaks these terms or puts others at risk. Records that we must keep by law are retained as described in the Privacy Policy.</p>

    <h2>12. Changes to these terms</h2>
    <p>We may update these terms. When we make an important change we will tell you in the app or by email. If you keep using {{ $app }} after a change takes effect, you accept the updated terms.</p>

    <h2>13. Governing law and disputes</h2>
    <p>These terms are governed by the laws of India. Courts at {{ $legal['jurisdiction'] }} have jurisdiction over disputes, without affecting any right you have to approach a consumer forum or other authority where the law gives you that right. Please contact us first so we can try to resolve the matter.</p>

    <h2>14. Contact</h2>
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
