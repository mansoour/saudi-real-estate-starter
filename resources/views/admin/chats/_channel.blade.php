{{-- A chat's channel as a small badge: Telegram or WhatsApp. --}}
<span @class(['inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium',
    'bg-accent/10 text-brand-700' => $channel === 'telegram',
    'bg-green-50 text-green-700' => $channel === 'whatsapp'])>@svg($channel === 'whatsapp' ? 'lucide-message-circle' : 'lucide-send', 'h-3 w-3', ['aria-hidden' => 'true']){{ __('chats.admin.channels.names.'.$channel) }}</span>
