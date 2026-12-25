<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventMessageCredit;
use App\Models\SmsMessage;
use App\Models\WebhookLog;
use App\Models\WhatsAppMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EventMessageReportController extends Controller
{
    public function show(Request $request, Event $event)
    {
        $this->authorizeEvent($event);

        $event->load(['guests']);

        $activeChannel = $request->input('channel', 'all');
        if (! in_array($activeChannel, ['all', 'whatsapp', 'sms'], true)) {
            $activeChannel = 'all';
        }

        $whatsappMessages = WhatsAppMessage::where('event_id', $event->id)
            ->with(['guest', 'invitation'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->each(function (WhatsAppMessage $message) {
                $message->setAttribute('channel_key', 'whatsapp');
                $message->setAttribute('channel_label', 'WhatsApp');
            });

        $smsMessages = SmsMessage::where('event_id', $event->id)
            ->with(['guest', 'invitation', 'template'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->each(function (SmsMessage $message) {
                $message->setAttribute('channel_key', 'sms');
                $message->setAttribute('channel_label', 'Normal SMS');
                if (! $message->template_name && $message->template) {
                    $message->setAttribute('template_name', $message->template->label);
                }
            });

        $waTotal = $whatsappMessages->count();
        $waDelivered = $whatsappMessages->filter(fn ($m) => in_array($m->status, ['delivered', 'read'], true))->count();
        $waRead = $whatsappMessages->where('status', 'read')->count();
        $waFailed = $whatsappMessages->where('status', 'failed')->count();
        $waPending = $whatsappMessages->filter(fn ($m) => in_array($m->status, ['queued', 'accepted', 'sent'], true))->count();
        $waDeliveryRate = $waTotal > 0 ? (int) round(($waDelivered / $waTotal) * 100) : 0;

        $smsTotal = $smsMessages->count();
        $smsSent = $smsMessages->where('status', 'sent')->count();
        $smsDelivered = $smsMessages->filter(fn ($m) => in_array($m->status, ['delivered', 'read'], true))->count();
        $smsFailed = $smsMessages->where('status', 'failed')->count();
        $smsPending = $smsMessages->filter(fn ($m) => in_array($m->status, ['queued', 'accepted', 'sent'], true))->count();
        $smsDeliveryRate = $smsTotal > 0 ? (int) round(($smsDelivered / $smsTotal) * 100) : 0;
        $smsSentRate = $smsTotal > 0 ? (int) round((($smsSent + $smsDelivered) / $smsTotal) * 100) : 0;

        $channels = [
            'whatsapp' => [
                'label' => 'WhatsApp',
                'total' => $waTotal,
                'sent' => $whatsappMessages->where('status', 'sent')->count(),
                'delivered' => $waDelivered,
                'read' => $waRead,
                'failed' => $waFailed,
                'pending' => $waPending,
                'delivery_rate' => $waDeliveryRate,
                'available' => true,
            ],
            'normal' => [
                'label' => 'Normal messages',
                'total' => $smsTotal,
                'sent' => $smsSent,
                'delivered' => $smsDelivered,
                'read' => 0,
                'failed' => $smsFailed,
                'pending' => $smsPending,
                'delivery_rate' => $smsDeliveryRate,
                'sent_rate' => $smsSentRate,
                'available' => true,
            ],
        ];

        $messages = match ($activeChannel) {
            'whatsapp' => $whatsappMessages,
            'sms' => $smsMessages,
            default => $whatsappMessages
                ->concat($smsMessages)
                ->sortByDesc(fn ($m) => [$m->created_at?->getTimestamp() ?? 0, $m->id])
                ->values(),
        };

        $totalMessages = $messages->count();
        $delivered = $messages->filter(fn ($message) => in_array($message->status, ['delivered', 'read'], true))->count();
        $read = $messages->where('status', 'read')->count();
        $failed = $messages->where('status', 'failed')->count();
        $pending = $messages->filter(fn ($message) => in_array($message->status, ['queued', 'accepted', 'sent'], true))->count();
        $guestsReached = $messages->pluck('guest_id')->filter()->unique()->count();

        $replies = WebhookLog::where('event_id', $event->id)
            ->whereIn('event_type', WebhookLog::REPLY_EVENT_TYPES)
            ->with('guest.invitation')
            ->latest()
            ->get();

        $replyCount = $replies->count();
        $uniqueRepliers = $replies->pluck('guest_id')->filter()->unique()->count();
        $replyRate = $totalMessages > 0 ? (int) min(100, round(($replyCount / $totalMessages) * 100)) : 0;
        $deliveryRate = $totalMessages > 0 ? (int) round(($delivered / $totalMessages) * 100) : 0;
        $readRate = $delivered > 0 ? (int) round(($read / $delivered) * 100) : 0;
        $failureRate = $totalMessages > 0 ? (int) round(($failed / $totalMessages) * 100) : 0;

        $stats = compact(
            'totalMessages',
            'delivered',
            'read',
            'failed',
            'pending',
            'guestsReached',
            'replyCount',
            'uniqueRepliers',
            'replyRate',
            'deliveryRate',
            'readRate',
            'failureRate',
        );

        $typeLabels = [
            'invitation' => 'Invitations',
            'reminder' => 'Reminders',
            'payment_thank_you' => 'Payment thank-you',
            'event_thank_you' => 'Post-event thank-you',
            'details_link' => 'View details replies',
            'custom' => 'Custom SMS',
        ];

        $typeStats = $messages
            ->groupBy('message_type')
            ->map(function ($group, $type) use ($typeLabels) {
                $delivered = $group->filter(fn ($message) => in_array($message->status, ['delivered', 'read'], true))->count();
                $sent = $group->where('status', 'sent')->count();

                return [
                    'type' => $type,
                    'label' => $typeLabels[$type] ?? Str::headline((string) ($type ?: 'Other')),
                    'count' => $group->count(),
                    'sent' => $sent,
                    'delivered' => $delivered,
                    'read' => $group->where('status', 'read')->count(),
                    'failed' => $group->where('status', 'failed')->count(),
                    'delivery_rate' => $group->count() > 0 ? (int) round(($delivered / $group->count()) * 100) : 0,
                ];
            })
            ->sortByDesc('count')
            ->values();

        $statusOrder = ['queued', 'accepted', 'sent', 'delivered', 'read', 'failed'];
        $statusLabels = [
            'queued' => 'Queued',
            'accepted' => 'Accepted',
            'sent' => 'Sent',
            'delivered' => 'Delivered',
            'read' => 'Read',
            'failed' => 'Failed',
        ];
        $statusTones = [
            'queued' => 'bg-surface-400',
            'accepted' => 'bg-blue-500',
            'sent' => 'bg-green-500',
            'delivered' => 'bg-emerald-500',
            'read' => 'bg-teal-500',
            'failed' => 'bg-red-500',
        ];
        $statusStats = collect($statusOrder)->map(fn ($status) => [
            'status' => $status,
            'label' => $statusLabels[$status],
            'count' => $messages->where('status', $status)->count(),
            'tone' => $statusTones[$status],
        ]);

        $dailyActivity = collect(range(6, 0))->map(function ($daysAgo) use ($messages) {
            $date = now()->subDays($daysAgo);
            $dayMessages = $messages->filter(fn ($message) => $message->created_at?->toDateString() === $date->toDateString());

            return [
                'label' => $date->format('D'),
                'date' => $date->format('d M'),
                'count' => $dayMessages->count(),
                'delivered' => $dayMessages->filter(fn ($message) => in_array($message->status, ['delivered', 'read'], true))->count(),
            ];
        });
        $dailyMax = max($dailyActivity->max('count'), 1);

        $recentMessages = $messages->take(25);
        $recentReplies = $replies->take(20);

        $creditTotals = $event->messageCredits()
            ->selectRaw('channel, type, SUM(amount) as total')
            ->groupBy('channel', 'type')
            ->get();

        $balances = collect(Event::MESSAGE_CHANNELS)->map(fn ($label, $channel) => [
            'channel' => $channel,
            'label' => $label,
            'balance' => $event->messageBalance($channel),
            'used' => (int) abs($creditTotals->where('channel', $channel)->where('type', EventMessageCredit::TYPE_USAGE)->sum('total')),
            'added' => (int) $creditTotals->where('channel', $channel)->where('type', '!=', EventMessageCredit::TYPE_USAGE)->sum('total'),
        ]);

        $balanceHistory = $event->messageCredits()
            ->where('type', '!=', EventMessageCredit::TYPE_USAGE)
            ->with('user')
            ->latest('id')
            ->take(10)
            ->get();

        return view('events.messages-report', compact(
            'activeChannel',
            'balances',
            'balanceHistory',
            'event',
            'messages',
            'stats',
            'channels',
            'typeStats',
            'statusStats',
            'dailyActivity',
            'dailyMax',
            'recentMessages',
            'replies',
            'recentReplies'
        ));
    }
}
