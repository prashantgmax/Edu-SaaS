{{-- OTP email. Plain, self-contained HTML (no remote images). Never logged in production. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('otp.mail.subject', ['organization' => $organization]) }}</title>
</head>
<body style="margin:0;padding:24px;background:#f8f9fa;font-family:'Noto Sans','Noto Sans Devanagari','Nirmala UI',Arial,sans-serif;color:#212529;line-height:1.6;">
    <div style="max-width:480px;margin:0 auto;background:#ffffff;border:1px solid #dee2e6;border-radius:8px;padding:24px;">
        <p style="margin:0 0 12px;">{{ __('otp.mail.greeting') }}</p>
        <p style="margin:0 0 16px;">{{ __('otp.mail.intro', ['purpose' => $purposeText]) }}</p>
        <p style="margin:0 0 16px;font-size:28px;font-weight:700;letter-spacing:6px;text-align:center;">{{ $code }}</p>
        <p style="margin:0 0 12px;">{{ __('otp.mail.expiry', ['minutes' => $minutes]) }}</p>
        <p style="margin:0 0 12px;color:#842029;">{{ __('otp.mail.warning') }}</p>
        <p style="margin:16px 0 0;color:#6c757d;font-size:13px;">{{ $organization }}</p>
    </div>
</body>
</html>
