<?php

namespace App\Http\Controllers;

use App\Models\WebhookLog;
use App\Models\WhatsAppMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

class WebhookLogController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAdmin();

        $query = $this->withoutChats(WebhookLog::query())->latest();

        if ($type = $request->input('type')) {
            $query->where('event_type', $type);
        }

        if ($request->input('processed') !== null && $request->input('processed') !== '') {
            $query->where('processed', $request->boolean('processed'));
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('source_phone', 'like', "%{$search}%")
                    ->orWhere('whatsapp_message_id', 'like', "%{$search}%")
                    ->orWhere('summary', 'like', "%{$search}%");
            });
        }

        $eventTypes = WebhookLog::select('event_type')
            ->distinct()
            ->whereNotNull('event_type')
            ->whereNotIn('event_type', WebhookLog::CHAT_EVENT_TYPES)
            ->pluck('event_type');

        $stats = [
            'total' => $this->withoutChats(WebhookLog::query())->count(),
            'today' => $this->withoutChats(WebhookLog::query())->whereDate('created_at', today())->count(),
            'processed' => $this->withoutChats(WebhookLog::query())->where('processed', true)->count(),
            'errors' => $this->withoutChats(WebhookLog::query())->whereNotNull('error')->count(),
        ];

        $chatCount = WebhookLog::whereIn('event_type', WebhookLog::CHAT_EVENT_TYPES)->count();

        $logs = $query->paginate(25)->withQueryString();

        return view('webhook-logs.index', compact('logs', 'eventTypes', 'stats', 'chatCount'));
    }

    public function chats(Request $request)
    {
        $this->authorizeAdmin();

        $search = trim((string) $request->input('search'));

        $latestIds = WebhookLog::query()
            ->whereIn('event_type', WebhookLog::CHAT_EVENT_TYPES)
            ->whereNotNull('source_phone')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('source_phone', 'like', "%{$search}%")
                        ->orWhere('summary', 'like', "%{$search}%")
                        ->orWhereHas('guest', fn ($g) => $g->where('full_name', 'like', "%{$search}%"));
                });
            })
            ->selectRaw('MAX(id) as id')
            ->groupBy('source_phone')
            ->pluck('id');

        $conversations = WebhookLog::with(['guest', 'event'])
            ->whereIn('id', $latestIds)
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $counts = WebhookLog::whereIn('event_type', WebhookLog::CHAT_EVENT_TYPES)
            ->whereIn('source_phone', $conversations->pluck('source_phone'))
            ->selectRaw('source_phone, COUNT(*) as total')
            ->groupBy('source_phone')
            ->pluck('total', 'source_phone');

        $phone = (string) $request->input('phone', '');
        $active = $phone !== '' ? $conversations->firstWhere('source_phone', $phone)
            ?? WebhookLog::with(['guest', 'event'])->whereIn('event_type', WebhookLog::CHAT_EVENT_TYPES)
                ->where('source_phone', $phone)->latest('id')->first()
            : null;

        $thread = collect();

        if ($active) {
            $incoming = WebhookLog::whereIn('event_type', WebhookLog::CHAT_EVENT_TYPES)
                ->where('source_phone', $active->source_phone)
                ->latest('id')->limit(200)->get()
                ->map(fn (WebhookLog $log) => ['at' => $log->created_at, 'incoming' => true, 'log' => $log]);

            $outgoing = WhatsAppMessage::where('to_phone', $active->source_phone)
                ->latest('id')->limit(200)->get()
                ->map(fn (WhatsAppMessage $message) => ['at' => $message->created_at, 'incoming' => false, 'message' => $message]);

            $thread = $incoming->concat($outgoing)->sortBy('at')->values();
        }

        return view('webhook-logs.chats', compact('conversations', 'counts', 'active', 'thread', 'search'));
    }

    /** Shows an image or document a guest sent, fetched from WhatsApp. */
    public function media(WebhookLog $webhookLog)
    {
        $this->authorizeAdmin();

        $media = $webhookLog->chat_media;
        abort_unless($media && $media['id'], 404);

        $apiUrl = rtrim((string) (config('services.whatsapp.api_url') ?? 'https://graph.facebook.com/v25.0'), '/');
        $token = (string) config('services.whatsapp.access_token');

        try {
            $info = Http::withToken($token)->timeout(15)->get("{$apiUrl}/{$media['id']}");
            $url = $info->successful() ? $info->json('url') : null;
            $file = $url ? Http::withToken($token)->timeout(30)->get($url) : null;
        } catch (\Throwable) {
            $file = null;
        }

        abort_unless($file?->successful(), 404, 'This file is no longer available on WhatsApp.');

        $mime = $info->json('mime_type') ?: $media['mime'] ?: 'application/octet-stream';
        $name = $media['filename'] ?: $media['kind'].'-'.$webhookLog->id;

        return response($file->body(), 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => (request()->boolean('download') ? 'attachment' : 'inline').'; filename="'.addcslashes($name, '"\\').'"',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function show(WebhookLog $webhookLog)
    {
        $this->authorizeAdmin();

        return view('webhook-logs.show', compact('webhookLog'));
    }

    private function withoutChats($query)
    {
        return $query->where(fn ($q) => $q->whereNull('event_type')
            ->orWhereNotIn('event_type', WebhookLog::CHAT_EVENT_TYPES));
    }

    private function authorizeAdmin(): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403, 'Administrator access required.');
    }
}
