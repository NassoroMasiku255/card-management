<?php

namespace App\Http\Controllers;

use App\Models\SmsTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminSmsTemplateController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAdmin();

        $query = SmsTemplate::query();

        if ($request->filled('search')) {
            $search = '%'.$request->search.'%';
            $query->where(function ($q) use ($search) {
                $q->where('label', 'like', $search)
                    ->orWhere('name', 'like', $search)
                    ->orWhere('body', 'like', $search)
                    ->orWhere('message_type', 'like', $search);
            });
        }

        if ($request->filled('message_type')) {
            $query->where('message_type', $request->message_type);
        }

        $templates = $query
            ->orderByDesc('is_default')
            ->orderBy('message_type')
            ->orderBy('label')
            ->paginate(25)
            ->appends($request->query());

        $totalCount = SmsTemplate::count();
        $activeCount = SmsTemplate::where('is_active', true)->count();
        $defaultCount = SmsTemplate::where('is_default', true)->count();
        $customCount = SmsTemplate::where('message_type', SmsTemplate::TYPE_CUSTOM)->count();
        $placeholders = SmsTemplate::placeholders();
        $types = SmsTemplate::TYPES;

        return view('admin.sms-templates.index', compact(
            'templates',
            'totalCount',
            'activeCount',
            'defaultCount',
            'customCount',
            'placeholders',
            'types'
        ));
    }

    public function store(Request $request)
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'label' => 'required|string|max:120',
            'name' => 'nullable|string|max:100|alpha_dash|unique:sms_templates,name',
            'message_type' => ['required', 'string', Rule::in(array_keys(SmsTemplate::TYPES))],
            'body' => 'required|string|max:2000',
            'is_default' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $slug = $validated['name'] ?? null;
        if (! $slug) {
            $base = Str::slug($validated['label'], '_');
            $base = $base !== '' ? $base : 'sms_template';
            $slug = $base;
            $suffix = 2;
            while (SmsTemplate::where('name', $slug)->exists()) {
                $slug = $base.'_'.$suffix++;
            }
        }

        $isDefault = $request->boolean('is_default');
        $isActive = $request->has('is_active') ? $request->boolean('is_active') : true;

        if ($isDefault) {
            SmsTemplate::where('message_type', $validated['message_type'])
                ->update(['is_default' => false]);
        }

        SmsTemplate::create([
            'name' => $slug,
            'label' => $validated['label'],
            'message_type' => $validated['message_type'],
            'body' => $validated['body'],
            'is_default' => $isDefault,
            'is_active' => $isActive,
            'created_by' => Auth::id(),
        ]);

        return redirect()
            ->route('admin.sms-templates.index')
            ->with('success', "SMS template \"{$validated['label']}\" created.");
    }

    public function update(Request $request, SmsTemplate $smsTemplate)
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'label' => 'required|string|max:120',
            'name' => ['nullable', 'string', 'max:100', 'alpha_dash', Rule::unique('sms_templates', 'name')->ignore($smsTemplate->id)],
            'message_type' => ['required', 'string', Rule::in(array_keys(SmsTemplate::TYPES))],
            'body' => 'required|string|max:2000',
            'is_default' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $isDefault = $request->boolean('is_default');
        $isActive = $request->has('is_active') ? $request->boolean('is_active') : $smsTemplate->is_active;

        if ($isDefault) {
            SmsTemplate::where('message_type', $validated['message_type'])
                ->where('id', '!=', $smsTemplate->id)
                ->update(['is_default' => false]);
        }

        $smsTemplate->update([
            'name' => ! empty($validated['name']) ? $validated['name'] : $smsTemplate->name,
            'label' => $validated['label'],
            'message_type' => $validated['message_type'],
            'body' => $validated['body'],
            'is_default' => $isDefault,
            'is_active' => $isActive,
        ]);

        return redirect()
            ->route('admin.sms-templates.index')
            ->with('success', "SMS template \"{$smsTemplate->label}\" updated.");
    }

    public function destroy(SmsTemplate $smsTemplate)
    {
        $this->authorizeAdmin();

        $label = $smsTemplate->label;
        $smsTemplate->delete();

        return redirect()
            ->route('admin.sms-templates.index')
            ->with('success', "SMS template \"{$label}\" deleted.");
    }

    private function authorizeAdmin(): void
    {
        abort_unless(Auth::user()?->isAdmin(), 403, 'Administrator access required.');
    }
}
