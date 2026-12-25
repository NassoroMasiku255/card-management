@extends('layouts.app')
@section('title', 'WhatsApp Chats')

@php
    $guestName = fn ($log) => $log->guest?->full_name ?: '+'.$log->source_phone;
    $initials = function ($log) use ($guestName) {
        $words = preg_split('/\s+/', trim(ltrim($guestName($log), '+')));
        return mb_strtoupper(mb_substr($words[0] ?? '?', 0, 1).mb_substr($words[1] ?? '', 0, 1));
    };
    $preview = fn ($log) => match ($log->event_type) {
        'message_image' => ['fa-image', $log->chat_media['caption'] ?: 'Photo'],
        'message_document' => ['fa-file-lines', $log->chat_media['filename'] ?: 'Document'],
        default => [null, $log->reply_text],
    };
@endphp

@section('content')
<div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="font-display text-2xl font-bold text-surface-900">WhatsApp Chats</h1>
            <p class="mt-1 text-sm text-surface-500">Text, photo and document replies from guests</p>
        </div>
        @include('webhook-logs._tabs')
    </div>

    <div class="grid grid-cols-1 overflow-hidden rounded-2xl border border-surface-200 bg-white lg:grid-cols-[340px_minmax(0,1fr)]" style="height: calc(100vh - 210px); min-height: 520px;">

        {{-- Conversations --}}
        <aside class="{{ $active ? 'hidden lg:flex' : 'flex' }} min-h-0 min-w-0 flex-col border-surface-200 lg:border-r">
            <form method="GET" action="{{ route('webhook-logs.chats') }}" class="border-b border-surface-200 p-3">
                <div class="relative">
                    <i class="fas fa-search pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-xs text-surface-400"></i>
                    <input type="text" name="search" value="{{ $search }}" placeholder="Search name, phone or message" autocomplete="off"
                        class="w-full rounded-xl border border-surface-200 bg-surface-50 py-2 pl-8 pr-3 text-sm focus:border-transparent focus:outline-none focus:ring-2 focus:ring-primary-500">
                </div>
            </form>
            <div class="min-h-0 flex-1 divide-y divide-surface-100 overflow-y-auto">
                @forelse($conversations as $log)
                    @php [$icon, $text] = $preview($log); $isActive = $active && $active->source_phone === $log->source_phone; @endphp
                    <a href="{{ route('webhook-logs.chats', array_filter(['phone' => $log->source_phone, 'search' => $search])) }}"
                        class="flex items-center gap-3 px-4 py-3 transition {{ $isActive ? 'bg-primary-50' : 'hover:bg-surface-50' }}">
                        <span class="flex h-10 w-10 flex-none items-center justify-center rounded-full bg-emerald-100 text-sm font-bold text-emerald-700">{{ $initials($log) }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-baseline justify-between gap-2">
                                <span class="truncate text-sm font-semibold text-surface-900">{{ $guestName($log) }}</span>
                                <span class="flex-none text-[11px] text-surface-400">{{ $log->created_at->isToday() ? $log->created_at->format('H:i') : $log->created_at->format('d M') }}</span>
                            </span>
                            <span class="mt-0.5 flex items-center justify-between gap-2">
                                <span class="truncate text-xs text-surface-500">
                                    @if($icon)<i class="fas {{ $icon }} mr-1 text-surface-400"></i>@endif{{ $text }}
                                </span>
                                <span class="flex-none rounded-full bg-surface-100 px-1.5 text-[10px] font-semibold text-surface-500">{{ $counts[$log->source_phone] ?? 1 }}</span>
                            </span>
                            @if($log->event)
                            <span class="mt-0.5 block truncate text-[11px] text-surface-400">{{ $log->event->name }}</span>
                            @endif
                        </span>
                    </a>
                @empty
                    <div class="p-10 text-center">
                        <i class="fas fa-comments text-3xl text-surface-300"></i>
                        <p class="mt-3 text-sm font-semibold text-surface-600">{{ $search !== '' ? 'No chats match your search' : 'No replies yet' }}</p>
                        <p class="mt-1 text-xs text-surface-400">Text, photo and document replies will appear here.</p>
                    </div>
                @endforelse
            </div>
        </aside>

        {{-- Conversation --}}
        <section class="{{ $active ? 'flex' : 'hidden lg:flex' }} min-h-0 min-w-0 flex-col">
            @if($active)
            <header class="flex items-center gap-3 border-b border-surface-200 px-4 py-3">
                <a href="{{ route('webhook-logs.chats', array_filter(['search' => $search])) }}" class="flex h-8 w-8 items-center justify-center rounded-lg text-surface-500 hover:bg-surface-100 lg:hidden" aria-label="Back to chats">
                    <i class="fas fa-arrow-left"></i>
                </a>
                <span class="flex h-10 w-10 flex-none items-center justify-center rounded-full bg-emerald-100 text-sm font-bold text-emerald-700">{{ $initials($active) }}</span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold text-surface-900">{{ $guestName($active) }}</p>
                    <p class="truncate text-xs text-surface-500">
                        +{{ $active->source_phone }}@if($active->guest) · {{ $active->guest->unique_id }}@endif @if($active->event) · {{ $active->event->name }}@endif
                    </p>
                </div>
                <a href="https://wa.me/{{ $active->source_phone }}" target="_blank" rel="noopener"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-600">
                    <i class="fab fa-whatsapp"></i><span class="hidden sm:inline">Open in WhatsApp</span>
                </a>
            </header>

            <div id="chatThread" class="min-h-0 flex-1 space-y-2 overflow-y-auto px-4 py-5" style="background:#efeae2;">
                @php $lastDay = null; @endphp
                @foreach($thread as $item)
                    @php $day = $item['at']->format('Y-m-d'); @endphp
                    @if($day !== $lastDay)
                        @php $lastDay = $day; @endphp
                        <div class="flex justify-center py-1">
                            <span class="rounded-lg bg-white/90 px-3 py-1 text-[11px] font-medium text-surface-500 shadow-sm">
                                {{ $item['at']->isToday() ? 'Today' : ($item['at']->isYesterday() ? 'Yesterday' : $item['at']->format('d M Y')) }}
                            </span>
                        </div>
                    @endif

                    @if($item['incoming'])
                        @php $log = $item['log']; $media = $log->chat_media; @endphp
                        <div class="flex justify-start">
                            <div class="max-w-[85%] rounded-2xl rounded-tl-sm bg-white px-3 py-2 text-sm text-surface-800 shadow-sm sm:max-w-[65%]">
                                @if($media && $media['kind'] === 'image')
                                    <a href="{{ route('webhook-logs.media', $log) }}" target="_blank" rel="noopener" class="block">
                                        <img src="{{ route('webhook-logs.media', $log) }}" alt="Photo from {{ $guestName($log) }}" loading="lazy"
                                            class="max-h-72 w-full rounded-xl bg-surface-100 object-cover"
                                            onerror="this.replaceWith(Object.assign(document.createElement('div'), {className: 'rounded-xl bg-surface-100 px-4 py-6 text-center text-xs text-surface-500', textContent: 'Photo is no longer available on WhatsApp'}))">
                                    </a>
                                    @if($media['caption'])<p class="mt-1.5 whitespace-pre-line break-words">{{ $media['caption'] }}</p>@endif
                                @elseif($media && $media['kind'] === 'document')
                                    <div class="flex items-center gap-3 rounded-xl bg-surface-50 p-2.5">
                                        <span class="flex h-10 w-10 flex-none items-center justify-center rounded-lg bg-red-100 text-red-600"><i class="fas {{ str_contains((string) $media['mime'], 'pdf') ? 'fa-file-pdf' : 'fa-file-lines' }}"></i></span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate font-medium">{{ $media['filename'] ?: 'Document' }}</span>
                                            <span class="block truncate text-[11px] text-surface-400">{{ $media['mime'] ?: 'File' }}</span>
                                        </span>
                                    </div>
                                    <div class="mt-1.5 flex gap-3 text-xs font-semibold">
                                        <a href="{{ route('webhook-logs.media', $log) }}" target="_blank" rel="noopener" class="text-primary-600 hover:underline"><i class="fas fa-eye mr-1"></i>Open</a>
                                        <a href="{{ route('webhook-logs.media', [$log, 'download' => 1]) }}" class="text-primary-600 hover:underline"><i class="fas fa-download mr-1"></i>Download</a>
                                    </div>
                                    @if($media['caption'])<p class="mt-1.5 whitespace-pre-line break-words">{{ $media['caption'] }}</p>@endif
                                @else
                                    <p class="whitespace-pre-line break-words">{{ $log->reply_text }}</p>
                                @endif
                                <div class="mt-1 flex items-center justify-end gap-2 text-[10px] text-surface-400">
                                    @if($log->error)<span class="text-red-500" title="{{ $log->error }}"><i class="fas fa-circle-exclamation"></i></span>@endif
                                    <a href="{{ route('webhook-logs.show', $log) }}" class="hover:text-primary-600" title="Webhook details"><i class="fas fa-code"></i></a>
                                    <span title="{{ $log->created_at }}">{{ $log->created_at->format('H:i') }}</span>
                                </div>
                            </div>
                        </div>
                    @else
                        @php
                            $message = $item['message'];
                            $payload = $message->payload ?? [];
                            $body = ($payload['type'] ?? null) === 'text' ? ($payload['text']['body'] ?? '') : null;
                            $statusIcon = match ($message->status) {
                                'read' => 'fa-check-double text-sky-500',
                                'delivered' => 'fa-check-double',
                                'sent', 'accepted' => 'fa-check',
                                'failed' => 'fa-circle-exclamation text-red-500',
                                default => 'fa-clock',
                            };
                        @endphp
                        <div class="flex justify-end">
                            <div class="max-w-[85%] rounded-2xl rounded-tr-sm px-3 py-2 text-sm text-surface-800 shadow-sm sm:max-w-[65%]" style="background:#d9fdd3;">
                                @if($body !== null)
                                    <p class="whitespace-pre-line break-words">{{ $body }}</p>
                                @else
                                    <p class="flex items-center gap-2 font-medium">
                                        <i class="fas fa-envelope-open-text text-emerald-700"></i>
                                        {{ \Illuminate\Support\Str::headline($message->message_type ?? 'message') }} sent
                                    </p>
                                    @if($message->template_name)
                                    <p class="mt-0.5 text-xs text-surface-500">Template: {{ $message->template_name }}</p>
                                    @endif
                                @endif
                                @if($message->status === 'failed' && $message->error_message)
                                    <p class="mt-1 text-xs text-red-600">{{ $message->error_message }}</p>
                                @endif
                                <div class="mt-1 flex items-center justify-end gap-1.5 text-[10px] text-surface-500">
                                    <span title="{{ $message->created_at }}">{{ $message->created_at->format('H:i') }}</span>
                                    <i class="fas {{ $statusIcon }}" title="{{ ucfirst((string) $message->status) }}"></i>
                                </div>
                            </div>
                        </div>
                    @endif
                @endforeach
            </div>
            @else
            <div class="flex flex-1 flex-col items-center justify-center p-10 text-center" style="background:#f7f5f2;">
                <span class="flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100 text-2xl text-emerald-600"><i class="fab fa-whatsapp"></i></span>
                <p class="mt-4 text-sm font-semibold text-surface-700">Select a chat</p>
                <p class="mt-1 text-xs text-surface-400">Pick a guest on the left to see their replies.</p>
            </div>
            @endif
        </section>
    </div>
</div>

@if($active)
<script>
    (() => {
        const thread = document.getElementById('chatThread');
        if (thread) thread.scrollTop = thread.scrollHeight;
    })();
</script>
@endif
@endsection
