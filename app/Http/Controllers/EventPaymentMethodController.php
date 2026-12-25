<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventPaymentMethod;
use Illuminate\Http\Request;

class EventPaymentMethodController extends Controller
{
    public function store(Request $request, Event $event)
    {
        $this->authorizeEvent($event);

        if ($event->paymentMethods()->count() >= EventPaymentMethod::MAX_PER_EVENT) {
            return redirect()
                ->route('events.show', $event)
                ->withErrors(['payment_name' => 'You can add at most '.EventPaymentMethod::MAX_PER_EVENT.' payment accounts per event.'])
                ->with('error', 'You can add at most '.EventPaymentMethod::MAX_PER_EVENT.' payment accounts per event.');
        }

        $validated = $request->validate([
            'payment_name' => 'required|string|max:255',
            'payment_number' => 'required|string|max:100',
            'account_holder' => 'nullable|string|max:255',
        ]);

        $event->paymentMethods()->create($validated);

        return redirect()->route('events.show', $event)->with('success', 'Payment account added.');
    }

    public function destroy(Event $event, EventPaymentMethod $paymentMethod)
    {
        $this->authorizeEvent($event);
        abort_unless($paymentMethod->event_id === $event->id, 404);

        $paymentMethod->delete();

        return redirect()->route('events.show', $event)->with('success', 'Payment account removed.');
    }
}