<div class="rounded-xl border border-surface-200 bg-surface-50 p-4">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
        <h3 class="font-display text-sm font-bold text-surface-800">Invitation Card Template</h3>
        <span class="badge bg-amber-100 text-amber-800">Max {{ \App\Support\Uploads::MAX_CARD_TEMPLATE_KB }} KB</span>
    </div>
    <p class="text-xs text-surface-400 mb-3">
        Upload one card design for this event (JPG, PNG, WEBP, up to {{ \App\Support\Uploads::MAX_CARD_TEMPLATE_KB }} KB). It automatically propagates to all eligible guests with each guest's QR code, card type (SINGLE / DOUBLE), and guest ID stamped on the card.
    </p>
    <div>
        <label class="label-field">Event Card Template (JPG, PNG, WEBP — Max {{ \App\Support\Uploads::MAX_CARD_TEMPLATE_KB }} KB)</label>
        @if($event?->card_template_url)
        <div class="mb-2 flex items-center gap-3 rounded-lg border border-surface-200 bg-white p-2">
            <a href="{{ $event->card_template_url }}" target="_blank" class="shrink-0">
                <img src="{{ $event->card_template_url }}" alt="Event card template" class="h-14 w-10 rounded border border-surface-200 object-cover">
            </a>
            <div class="min-w-0 text-xs">
                <p class="font-medium text-surface-700">Card template uploaded</p>
                <p class="text-surface-400">Choose a new file (max {{ \App\Support\Uploads::MAX_CARD_TEMPLATE_KB }} KB) to replace it and re-stamp eligible guest cards.</p>
            </div>
        </div>
        @endif
        <input type="file" name="card_template_image" accept="image/jpeg,image/png,image/webp"
            data-max-kb="{{ \App\Support\Uploads::MAX_CARD_TEMPLATE_KB }}"
            onchange="if (this.files[0] && this.files[0].size > {{ \App\Support\Uploads::MAX_CARD_TEMPLATE_KB }} * 1024) { window.appAlert({ title: 'File Too Large', message: 'Card template must not exceed {{ \App\Support\Uploads::MAX_CARD_TEMPLATE_KB }} KB. Selected file is ' + Math.ceil(this.files[0].size / 1024) + ' KB.', variant: 'warning' }); this.value = ''; }"
            class="w-full text-sm text-surface-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100 border border-surface-200 bg-white rounded-xl px-1 py-1">
    </div>

    <div class="mt-4 pt-3 border-t border-surface-200">
        <input type="hidden" name="stamp_guest_name_present" value="1">
        <label class="flex cursor-pointer items-start gap-2.5">
            <input type="checkbox" name="stamp_guest_name" value="1"
                {{ old('stamp_guest_name', $event?->stamp_guest_name) ? 'checked' : '' }}
                class="mt-0.5 h-4 w-4 rounded border-surface-300 text-primary-600 focus:ring-primary-500">
            <span>
                <span class="block text-sm font-medium text-surface-800">Stamp guest name on invitation cards</span>
                <span class="block text-xs text-surface-400">When checked, each guest's full name is stamped along with their QR code, card type, and guest ID.</span>
            </span>
        </label>
    </div>
</div>
