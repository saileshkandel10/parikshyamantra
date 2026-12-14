<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $heading }}</title></head>
<body style="margin:0;background:#f4f3fb;font-family:Inter,Arial,sans-serif;color:#1f2937">
<div style="max-width:600px;margin:0 auto;padding:24px 16px">
  <div style="background:#5A4BDA;border-radius:16px 16px 0 0;padding:24px;color:#fff">
    <div style="font-size:20px;font-weight:700">ParikshyaMantra <span style="color:#FFD9C2">परीक्षा मन्त्र</span></div>
  </div>
  <div style="background:#fff;border-radius:0 0 16px 16px;padding:28px 24px">
    @if(!empty($recipientName))<p style="margin:0 0 12px">Namaste {{ $recipientName }},</p>@endif
    <h1 style="font-size:22px;margin:0 0 12px;color:#111827">{{ $heading }}</h1>
    <p style="line-height:1.6;margin:0 0 20px">{{ $bodyText }}</p>
    @if(!empty($actionUrl))
    <a href="{{ $actionUrl }}" style="display:inline-block;background:#FF6D0A;color:#fff;text-decoration:none;font-weight:600;padding:12px 22px;border-radius:12px">{{ $actionLabel ?? 'Open ParikshyaMantra' }}</a>
    @endif
    <p style="margin:24px 0 0;font-size:13px;color:#6b7280">You received this email from ParikshyaMantra. Manage notification preferences from your profile.</p>
  </div>
</div></body></html>
