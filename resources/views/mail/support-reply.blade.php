{{-- A support reply: our message (Markdown rendered safely), the signature, and the message it answers quoted below. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:24px;background:#f8fafc;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
    <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:16px;padding:28px;line-height:1.7;font-size:15px;" dir="auto">
        {!! $reply->body_html !!}
        @if ($signature)
            <p style="margin-top:24px;white-space:pre-line;color:#475569;">{{ $signature }}</p>
        @endif
        <p style="margin-top:24px;font-size:12px;color:#64748b;">{{ __('admin.support.mail.reference', ['reference' => $conversation->reference()]) }}</p>
    </div>
    @if ($quoted)
        <div style="max-width:600px;margin:16px auto 0;padding:0 8px;font-size:13px;color:#6b7280;">
            <p style="margin:0 0 6px;">{{ __('admin.support.mail.wrote', ['name' => $quoted->from_name ?: $quoted->from_email, 'date' => $quoted->created_at->timezone(config('saas.business_timezone'))->translatedFormat('j F Y, H:i')]) }}</p>
            <blockquote style="margin:0;padding:0 12px;border-inline-start:3px solid #d1d5db;white-space:pre-line;" dir="auto">{{ \Illuminate\Support\Str::limit($quoted->body_text, 3000) }}</blockquote>
        </div>
    @endif
</body>
</html>
