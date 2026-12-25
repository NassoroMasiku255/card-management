@extends('layouts.app')

@section('title', 'Normal SMS Templates - Admin')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.users.index') }}" class="text-surface-500 hover:text-surface-700 text-sm">
                    <i class="fas fa-shield-halved mr-1"></i> Admin
                </a>
                <span class="text-surface-300">/</span>
                <span class="text-sm font-medium text-surface-700">Normal SMS Templates</span>
            </div>
            <h1 class="font-display font-bold text-2xl text-surface-900 mt-1">Normal Message (SMS) Templates</h1>
            <p class="text-sm text-surface-500">
                Create and edit database templates for invitations, payment reminders, thank-you notes, and custom SMS messages.
            </p>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <button type="button" onclick="openCreateSmsTemplateModal()" class="btn btn-primary inline-flex items-center gap-2 shadow-sm">
                <i class="fas fa-plus"></i>
                <span>New SMS Template</span>
            </button>
        </div>
    </div>

    <!-- Channel Tabs -->
    <div class="flex items-center gap-2 border-b border-surface-200">
        <a href="{{ route('admin.whatsapp-templates.index') }}"
            class="inline-flex items-center gap-2 border-b-2 border-transparent px-4 py-2.5 text-sm font-medium text-surface-500 transition hover:text-surface-800">
            <i class="fab fa-whatsapp text-green-600"></i>
            <span>WhatsApp Templates</span>
        </a>
        <a href="{{ route('admin.sms-templates.index') }}"
            class="inline-flex items-center gap-2 border-b-2 border-primary-600 px-4 py-2.5 text-sm font-semibold text-primary-700">
            <i class="fas fa-comment-sms text-blue-600"></i>
            <span>Normal SMS Templates</span>
        </a>
    </div>

    <!-- Stats Overview -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-surface-200 p-4 shadow-soft">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wider text-surface-400">Total Templates</span>
                <span class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center text-sm">
                    <i class="fas fa-comment-sms"></i>
                </span>
            </div>
            <div class="text-2xl font-bold text-surface-900 mt-2">{{ number_format($totalCount) }}</div>
            <div class="text-xs text-surface-500 mt-1">Saved in database</div>
        </div>

        <div class="bg-white rounded-xl border border-surface-200 p-4 shadow-soft">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wider text-surface-400">Active</span>
                <span class="w-8 h-8 rounded-lg bg-green-50 text-green-600 flex items-center justify-center text-sm">
                    <i class="fas fa-circle-check"></i>
                </span>
            </div>
            <div class="text-2xl font-bold text-green-600 mt-2">{{ number_format($activeCount) }}</div>
            <div class="text-xs text-surface-500 mt-1">Available when sending</div>
        </div>

        <div class="bg-white rounded-xl border border-surface-200 p-4 shadow-soft">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wider text-surface-400">Defaults</span>
                <span class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center text-sm">
                    <i class="fas fa-star"></i>
                </span>
            </div>
            <div class="text-2xl font-bold text-amber-600 mt-2">{{ number_format($defaultCount) }}</div>
            <div class="text-xs text-surface-500 mt-1">Auto-selected per type</div>
        </div>

        <div class="bg-white rounded-xl border border-surface-200 p-4 shadow-soft">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wider text-surface-400">Custom</span>
                <span class="w-8 h-8 rounded-lg bg-primary-50 text-primary-600 flex items-center justify-center text-sm">
                    <i class="fas fa-wand-magic-sparkles"></i>
                </span>
            </div>
            <div class="text-2xl font-bold text-primary-600 mt-2">{{ number_format($customCount) }}</div>
            <div class="text-xs text-surface-500 mt-1">Custom general templates</div>
        </div>
    </div>

    <!-- Filters & Search -->
    <div class="bg-white rounded-xl border border-surface-200 p-4 shadow-soft">
        <form method="GET" action="{{ route('admin.sms-templates.index') }}" class="flex flex-col sm:flex-row gap-3">
            <div class="flex-1 relative">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-surface-400 text-sm"></i>
                <input type="text" name="search" value="{{ request('search') }}"
                    placeholder="Search template name, label, type, or message body..."
                    class="input-field !pl-9">
            </div>
            <div class="w-full sm:w-52">
                <select name="message_type" class="input-field" onchange="this.form.submit()">
                    <option value="">All Types</option>
                    @foreach($types as $typeKey => $typeLabel)
                    <option value="{{ $typeKey }}" @selected(request('message_type') === $typeKey)>{{ $typeLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-center gap-2">
                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                @if(request()->hasAny(['search', 'message_type']))
                <a href="{{ route('admin.sms-templates.index') }}" class="btn btn-outline btn-sm">Clear</a>
                @endif
            </div>
        </form>
    </div>

    <!-- Templates Table -->
    <div class="bg-white rounded-xl border border-surface-200 shadow-soft overflow-hidden">
        @if($templates->isEmpty())
        <div class="text-center py-12 px-4">
            <div class="w-16 h-16 rounded-full bg-blue-50 text-blue-500 flex items-center justify-center mx-auto mb-4 text-2xl">
                <i class="fas fa-comment-sms"></i>
            </div>
            <h3 class="font-display font-semibold text-lg text-surface-800">No SMS Templates Found</h3>
            <p class="text-sm text-surface-500 max-w-md mx-auto mt-1">
                @if(request()->hasAny(['search', 'message_type']))
                No templates matched your search filters. Try clearing the filter.
                @else
                Create your first Normal SMS template to use for reminders, invitations, or custom announcements.
                @endif
            </p>
            <button type="button" onclick="openCreateSmsTemplateModal()" class="btn btn-primary mt-4 inline-flex items-center gap-2">
                <i class="fas fa-plus"></i>
                <span>Create SMS Template</span>
            </button>
        </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-surface-100 bg-surface-50 text-xs font-semibold uppercase tracking-wider text-surface-500">
                        <th class="px-6 py-3.5">Template</th>
                        <th class="px-6 py-3.5">Type</th>
                        <th class="px-6 py-3.5">Status</th>
                        <th class="px-6 py-3.5">Message Body</th>
                        <th class="px-6 py-3.5">Updated</th>
                        <th class="px-6 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-surface-100 text-surface-700">
                    @foreach($templates as $template)
                    <tr class="hover:bg-surface-50/75 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-surface-900">{{ $template->label }}</span>
                                @if($template->is_default)
                                <span class="badge bg-amber-100 text-amber-700 text-[10px]">Default</span>
                                @endif
                            </div>
                            <div class="mt-0.5 font-mono text-xs text-surface-400">{{ $template->name }}</div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="badge bg-blue-50 text-blue-700">{{ $template->type_label }}</span>
                        </td>
                        <td class="px-6 py-4">
                            @if($template->is_active)
                            <span class="badge bg-green-100 text-green-700">Active</span>
                            @else
                            <span class="badge bg-surface-100 text-surface-500">Inactive</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 max-w-md">
                            <p class="line-clamp-2 whitespace-pre-line text-xs text-surface-600" title="{{ $template->body }}">{{ $template->body }}</p>
                        </td>
                        <td class="px-6 py-4 text-xs text-surface-500 whitespace-nowrap">
                            {{ $template->updated_at?->format('M d, Y H:i') ?? '—' }}
                        </td>
                        <td class="px-6 py-4 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5">
                                <button type="button"
                                    onclick='openEditSmsTemplateModal(@json($template))'
                                    class="btn btn-outline btn-sm !py-1 !px-2.5 text-xs">
                                    <i class="fas fa-pen"></i> Edit
                                </button>
                                <form method="POST" action="{{ route('admin.sms-templates.destroy', $template) }}" class="inline"
                                    data-confirm="Delete the SMS template &quot;{{ $template->label }}&quot;? Existing sent messages will stay in history, but this template will no longer be selectable."
                                    data-confirm-title="Delete SMS Template"
                                    data-confirm-button="Delete"
                                    data-confirm-variant="danger">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline btn-sm !py-1 !px-2.5 text-xs text-red-600 hover:bg-red-50 hover:border-red-200">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if($templates->hasPages())
        <div class="px-6 py-4 border-t border-surface-100">
            {{ $templates->links() }}
        </div>
        @endif
        @endif
    </div>
</div>

<!-- Create / Edit SMS Template Modal -->
<div id="smsTemplateModal" class="fixed inset-0 z-50 hidden items-end sm:items-center justify-center bg-surface-900/50 p-0 sm:p-4 backdrop-blur-[2px]">
    <div class="flex max-h-[92dvh] w-full max-w-2xl flex-col overflow-hidden rounded-t-2xl sm:rounded-2xl bg-white shadow-2xl">
        <div class="flex items-center justify-between border-b border-surface-100 px-6 py-4 shrink-0">
            <div>
                <h3 id="smsTemplateModalTitle" class="font-display text-lg font-bold text-surface-900">New SMS Template</h3>
                <p class="text-xs text-surface-500">Use placeholders below to personalize each guest's SMS automatically.</p>
            </div>
            <button type="button" onclick="closeSmsTemplateModal()" class="text-surface-400 hover:text-surface-600" title="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form id="smsTemplateForm" method="POST" action="{{ route('admin.sms-templates.store') }}" class="flex min-h-0 flex-col">
            @csrf
            <input type="hidden" name="_method" id="smsTemplateMethod" value="POST">

            <div class="space-y-4 overflow-y-auto p-6">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="tplLabel" class="label-field">Template Title *</label>
                        <input type="text" id="tplLabel" name="label" required maxlength="120" class="input-field" placeholder="e.g. VIP Payment Reminder">
                    </div>
                    <div>
                        <label for="tplType" class="label-field">Message Type *</label>
                        <select id="tplType" name="message_type" required class="input-field">
                            @foreach($types as $typeKey => $typeLabel)
                            <option value="{{ $typeKey }}">{{ $typeLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label for="tplName" class="label-field">Template Key (optional)</label>
                    <input type="text" id="tplName" name="name" maxlength="100" class="input-field font-mono text-xs" placeholder="Auto-generated from title if left blank (e.g. vip_reminder)">
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label for="tplBody" class="label-field !mb-0">Message Body *</label>
                        <span id="tplCharCounter" class="text-xs text-surface-400">0 chars · 1 SMS part</span>
                    </div>
                    <textarea id="tplBody" name="body" rows="6" required maxlength="2000" class="input-field text-sm leading-relaxed"
                        placeholder="Write your SMS message here... Click any variable below to insert it."></textarea>
                    <p class="mt-1 text-[11px] text-surface-400">Tip: Avoid emojis so SwalaSMS keeps standard GSM-7 encoding (153 chars per part, up to 5 parts).</p>
                </div>

                <div class="rounded-xl border border-surface-200 bg-surface-50 p-3.5">
                    <p class="text-xs font-semibold text-surface-700 mb-2">Click to insert placeholder:</p>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach($placeholders as $token => $desc)
                        <button type="button" onclick="insertPlaceholder('{{ $token }}')" title="{{ $desc }}"
                            class="inline-flex items-center gap-1 rounded-lg border border-surface-200 bg-white px-2 py-1 font-mono text-[11px] text-surface-700 transition hover:border-primary-300 hover:bg-primary-50 hover:text-primary-700">
                            <span>{{ $token }}</span>
                        </button>
                        @endforeach
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-6 pt-1">
                    <label class="inline-flex items-center gap-2 text-sm text-surface-700 cursor-pointer">
                        <input type="hidden" name="is_default" value="0">
                        <input type="checkbox" id="tplIsDefault" name="is_default" value="1" class="h-4 w-4 rounded border-surface-300 text-primary-600 focus:ring-primary-500">
                        <span>Set as default for this type</span>
                    </label>
                    <label class="inline-flex items-center gap-2 text-sm text-surface-700 cursor-pointer">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" id="tplIsActive" name="is_active" value="1" checked class="h-4 w-4 rounded border-surface-300 text-primary-600 focus:ring-primary-500">
                        <span>Active (selectable when sending)</span>
                    </label>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 border-t border-surface-100 bg-surface-50 px-6 py-4 shrink-0">
                <button type="button" onclick="closeSmsTemplateModal()" class="btn btn-outline">Cancel</button>
                <button type="submit" id="smsTemplateSubmitBtn" class="btn btn-primary">
                    <i class="fas fa-floppy-disk"></i> Save Template
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    const smsTemplateStoreUrl = @json(route('admin.sms-templates.store'));
    const smsTemplateBaseUrl = @json(url('/admin/sms-templates'));

    function updateCharCounter() {
        const body = document.getElementById('tplBody').value || '';
        const len = body.length;
        const parts = len <= 160 ? 1 : Math.ceil(len / 153);
        const el = document.getElementById('tplCharCounter');
        el.textContent = len + ' chars · ' + parts + ' SMS ' + (parts === 1 ? 'part' : 'parts');
        el.className = parts > 5 ? 'text-xs font-semibold text-red-600' : 'text-xs text-surface-400';
    }

    function insertPlaceholder(token) {
        const textarea = document.getElementById('tplBody');
        const start = textarea.selectionStart ?? textarea.value.length;
        const end = textarea.selectionEnd ?? textarea.value.length;
        textarea.value = textarea.value.slice(0, start) + token + textarea.value.slice(end);
        textarea.focus();
        textarea.setSelectionRange(start + token.length, start + token.length);
        updateCharCounter();
    }

    function openCreateSmsTemplateModal() {
        const form = document.getElementById('smsTemplateForm');
        form.action = smsTemplateStoreUrl;
        form.removeAttribute('data-confirm');
        document.getElementById('smsTemplateMethod').value = 'POST';
        document.getElementById('smsTemplateModalTitle').textContent = 'New SMS Template';
        document.getElementById('smsTemplateSubmitBtn').innerHTML = '<i class="fas fa-plus"></i> Create Template';
        document.getElementById('tplLabel').value = '';
        document.getElementById('tplName').value = '';
        document.getElementById('tplType').value = 'custom';
        document.getElementById('tplBody').value = '';
        document.getElementById('tplIsDefault').checked = false;
        document.getElementById('tplIsActive').checked = true;
        updateCharCounter();

        const modal = document.getElementById('smsTemplateModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.style.overflow = 'hidden';
    }

    function openEditSmsTemplateModal(template) {
        const form = document.getElementById('smsTemplateForm');
        form.action = smsTemplateBaseUrl + '/' + template.id;
        form.setAttribute('data-confirm', 'Save changes to SMS template "' + template.label + '"?');
        form.setAttribute('data-confirm-title', 'Update SMS Template');
        form.setAttribute('data-confirm-button', 'Save Changes');
        form.setAttribute('data-confirm-variant', 'primary');
        document.getElementById('smsTemplateMethod').value = 'PUT';
        document.getElementById('smsTemplateModalTitle').textContent = 'Edit SMS Template';
        document.getElementById('smsTemplateSubmitBtn').innerHTML = '<i class="fas fa-floppy-disk"></i> Save Changes';
        document.getElementById('tplLabel').value = template.label || '';
        document.getElementById('tplName').value = template.name || '';
        document.getElementById('tplType').value = template.message_type || 'custom';
        document.getElementById('tplBody').value = template.body || '';
        document.getElementById('tplIsDefault').checked = Boolean(template.is_default);
        document.getElementById('tplIsActive').checked = Boolean(template.is_active);
        updateCharCounter();

        const modal = document.getElementById('smsTemplateModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.style.overflow = 'hidden';
    }

    function closeSmsTemplateModal() {
        const modal = document.getElementById('smsTemplateModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.style.overflow = 'auto';
    }

    document.getElementById('tplBody')?.addEventListener('input', updateCharCounter);
    document.getElementById('smsTemplateModal')?.addEventListener('click', function (e) {
        if (e.target === this) closeSmsTemplateModal();
    });
</script>
@endsection
