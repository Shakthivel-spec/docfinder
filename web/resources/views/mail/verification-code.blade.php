<!doctype html>
<html lang="en">
<body style="margin:0;padding:24px;background:#f5fbfa;font-family:Arial,Helvetica,sans-serif;color:#10263f">
    <div style="max-width:480px;margin:0 auto;background:#fff;border:1px solid #dce9e8;border-radius:12px;padding:28px">
        <p style="margin:0 0 12px;font-size:15px">Hello{{ $recipientName ? ' '.$recipientName : '' }},</p>
        <p style="margin:0 0 18px;font-size:15px">Use this code to {{ $what }} on {{ config('app.name') }}:</p>
        <p style="margin:0 0 18px;font-size:32px;font-weight:700;letter-spacing:8px;color:#0b7f76">{{ $code }}</p>
        <p style="margin:0 0 8px;font-size:13px;color:#41566b">It expires in {{ $minutes }} minutes. If you did not ask for it, you can ignore this email: nothing happens without the code.</p>
        <p style="margin:0;font-size:13px;color:#41566b">Never share this code with anyone.</p>
    </div>
</body>
</html>
