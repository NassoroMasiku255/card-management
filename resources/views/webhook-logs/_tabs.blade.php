<div class="inline-flex rounded-xl border border-surface-200 bg-white p-1 text-sm font-medium">
    <a href="{{ route('webhook-logs.chats') }}"
        class="inline-flex items-center gap-2 rounded-lg px-3 py-1.5 transition {{ request()->routeIs('webhook-logs.chats') ? 'bg-primary-500 text-white' : 'text-surface-600 hover:bg-surface-50' }}">
        <i class="fas fa-comments"></i> Chats
    </a>
    <a href="{{ route('webhook-logs.index') }}"
        class="inline-flex items-center gap-2 rounded-lg px-3 py-1.5 transition {{ request()->routeIs('webhook-logs.index') ? 'bg-primary-500 text-white' : 'text-surface-600 hover:bg-surface-50' }}">
        <i class="fas fa-list"></i> Other events
    </a>
</div>
