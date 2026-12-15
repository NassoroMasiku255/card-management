<div class="rounded-xl border border-surface-200 bg-surface-50 p-4">
    <h3 class="font-display text-sm font-bold text-surface-800 mb-1">Contact Persons</h3>
    <p class="text-xs text-surface-400 mb-3">Shown on each guest's invitation page so guests can call or WhatsApp them.</p>
    <div class="space-y-3">
        @foreach([1, 2] as $n)
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="label-field">Contact {{ $n }} name</label>
                <input type="text" name="contact_{{ $n }}_name" value="{{ old("contact_{$n}_name", $event?->{"contact_{$n}_name"}) }}"
                    maxlength="255" class="input-field" placeholder="e.g., {{ $n === 1 ? 'Asha (Bride\'s sister)' : 'John (Best man)' }}">
            </div>
            <div>
                <label class="label-field">Contact {{ $n }} phone</label>
                <input type="tel" name="contact_{{ $n }}_phone" value="{{ old("contact_{$n}_phone", $event?->{"contact_{$n}_phone"}) }}"
                    maxlength="30" class="input-field" placeholder="e.g., 0712 345 678">
            </div>
        </div>
        @endforeach
    </div>
</div>
