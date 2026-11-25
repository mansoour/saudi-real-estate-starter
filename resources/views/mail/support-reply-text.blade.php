{!! $reply->body_text !!}
@if ($signature)

{!! $signature !!}
@endif

{!! __('admin.support.mail.reference', ['reference' => $conversation->reference()]) !!}
@if ($quoted)

{!! __('admin.support.mail.wrote', ['name' => $quoted->from_name ?: $quoted->from_email, 'date' => $quoted->created_at->timezone(config('saas.business_timezone'))->translatedFormat('j F Y, H:i')]) !!}
{!! collect(preg_split('/\R/u', \Illuminate\Support\Str::limit($quoted->body_text, 3000)))->map(fn ($line) => '> '.$line)->implode("\n") !!}
@endif
