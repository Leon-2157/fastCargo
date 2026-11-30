<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Shared\Models\KnowledgeArticle;
use App\Modules\Shared\Models\PromoCode;
use App\Modules\Shared\Models\SystemAnnouncement;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\UserTimezoneService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomerGovernanceController
{
    public const CATALOGS = [
        'promos' => ['Promo Codes', PromoCode::class],
        'articles' => ['Knowledge Articles', KnowledgeArticle::class],
        'announcements' => ['Operational Broadcasts', SystemAnnouncement::class],
    ];

    public function index(string $catalog)
    {
        [$title, $model] = self::CATALOGS[$catalog];

        return view('admin.governance.index', [
            'role' => 'admin', 'catalog' => $catalog, 'title' => $title,
            'records' => $model::latest()->paginate(12), 'fields' => $this->fields($catalog),
        ]);
    }

    public function save(Request $request, string $catalog, ?string $record = null)
    {
        [, $model] = self::CATALOGS[$catalog];
        $request->merge(['_modal' => $record ? 'governanceEditModal' : 'governanceCreateModal', '_record' => $record]);
        if ($catalog === 'promos' && is_string($request->input('code'))) {
            $code = strtoupper(trim($request->input('code')));
            $request->merge(['code' => $code, '_promo_code' => mb_substr($code, 0, 32)]);
        }
        $fields = $this->fields($catalog);
        $rules = array_map(fn (array $field) => $field[2], $fields);
        if ($catalog === 'promos') {
            $rules['code'][] = Rule::unique('promo_codes', 'code')->ignore($record);
            if ($request->input('discount_type') === 'PERCENT') {
                $rules['discount_value'] = 'required|numeric|gt:0|max:100';
            }
        } elseif ($catalog === 'articles') {
            $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('title')))]);
            $rules['slug'][] = Rule::unique('knowledge_articles', 'slug')->ignore($record);
        }

        $until = $catalog === 'promos' ? 'expires_at' : 'ends_at';
        if (isset($rules[$until]) && $request->filled('starts_at')) {
            $rules[$until] .= '|after:starts_at';
        }
        $data = $request->validate($rules);
        foreach (array_intersect(['starts_at', 'ends_at', 'expires_at'], array_keys($data)) as $key) {
            $data[$key] = app(UserTimezoneService::class)->parseLocalInputToUtc($data[$key], $request->user('admin'));
        }
        DB::transaction(function () use ($request, $catalog, $model, $record, $data): void {
            $entry = $record ? $model::lockForUpdate()->findOrFail($record) : new $model;
            if ($catalog === 'promos' && $entry->used_count > 0 && $entry->code !== $data['code']) {
                throw ValidationException::withMessages(['code' => __('Keep the code on a promotion with recorded usage.')]);
            }
            if ($catalog === 'announcements' && ! $entry->exists) {
                $entry->created_by = $request->user('admin')->id;
            }
            $before = $entry->exists ? $entry->getAttributes() : null;
            $entry->fill($data)->save();
            AuditLogService::record($record ? 'GOVERNANCE_ENTRY_UPDATED' : 'GOVERNANCE_ENTRY_CREATED',
                $entry->getTable(), $entry->getKey(), $before, $entry->getAttributes(), $request);
        });

        return back()->with('success', __('Changes saved.'));
    }

    public function delete(Request $request, string $catalog, string $record)
    {
        [, $model] = self::CATALOGS[$catalog];
        $deactivated = DB::transaction(function () use ($request, $catalog, $model, $record): bool {
            $entry = $model::lockForUpdate()->findOrFail($record);
            $before = $entry->getAttributes();
            $deactivated = $catalog === 'promos' && $entry->used_count > 0;
            if ($deactivated) {
                $entry->update(['is_active' => false]);
            } else {
                $entry->delete();
            }
            AuditLogService::record($deactivated ? 'GOVERNANCE_ENTRY_DEACTIVATED' : 'GOVERNANCE_ENTRY_DELETED',
                $entry->getTable(), $entry->getKey(), $before, $deactivated ? $entry->getAttributes() : null, $request);

            return $deactivated;
        });

        return back()->with('success', $deactivated ? __('The used promo code was deactivated and its history was kept.') : __('Entry deleted.'));
    }

    private function fields(string $catalog): array
    {
        return match ($catalog) {
            'promos' => [
                'code' => ['Code', 'text', ['required', 'max:32', 'regex:/^[A-Z0-9_-]+$/']],
                'discount_type' => ['Discount type', ['PERCENT', 'FIXED_IDR'], 'required|in:PERCENT,FIXED_IDR'],
                'discount_value' => ['Discount value', 'number', 'required|numeric|gt:0|max:9999999999.99'],
                'max_discount_idr' => ['Maximum discount (IDR)', 'number', 'nullable|numeric|min:0|max:9999999999.99'],
                'min_order_idr' => ['Minimum order (IDR)', 'number', 'required|numeric|min:0|max:9999999999.99'],
                'service_tier' => ['Service tier', ['', 'REGULAR', 'EXPRESS'], 'nullable|in:REGULAR,EXPRESS'],
                'usage_limit' => ['Usage limit', 'number', 'nullable|integer|min:1|max:1000000000'],
                'starts_at' => ['Starts', 'datetime-local', 'nullable|date'],
                'expires_at' => ['Expires', 'datetime-local', 'nullable|date'],
                'is_active' => ['Active', 'checkbox', 'required|boolean'],
            ],
            'articles' => [
                'slug' => ['URL slug', 'text', ['required', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/']],
                'category' => ['Category', ['SHIPPING', 'CUSTOMS', 'PAYMENT', 'CLAIMS'], 'required|in:SHIPPING,CUSTOMS,PAYMENT,CLAIMS'],
                'title' => ['Title', 'text', 'required|string|max:255'],
                'body_markdown' => ['Article (Markdown)', 'textarea', 'required|string|max:40000'],
                'locale' => ['Language', ['en', 'id'], 'required|in:en,id'],
                'is_published' => ['Published', 'checkbox', 'required|boolean'],
            ],
            'announcements' => [
                'title' => ['Title', 'text', 'required|string|max:255'],
                'message' => ['Message', 'textarea', 'required|string|max:5000'],
                'severity' => ['Severity', ['INFO', 'WARNING', 'CRITICAL'], 'required|in:INFO,WARNING,CRITICAL'],
                'target_audience' => ['Audience', ['ALL', 'LANDING', 'CUSTOMER', 'OPERATOR'], 'required|in:ALL,LANDING,CUSTOMER,OPERATOR'],
                'starts_at' => ['Starts', 'datetime-local', 'nullable|date'],
                'ends_at' => ['Ends', 'datetime-local', 'nullable|date'],
                'is_active' => ['Active', 'checkbox', 'required|boolean'],
            ],
        };
    }
}
