<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Shared\Models\BookingCustomsDocument;
use App\Modules\Shared\Models\ComplianceRule;
use App\Modules\Shared\Models\CountryTaxProfile;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\CountryDirectoryService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CustomsGovernanceController
{
    public function index(CountryDirectoryService $countries)
    {
        $allCountryCodes = array_keys($countries->allCountriesList());

        return view('admin.customs.index', [
            'role' => 'admin',
            'rules' => ComplianceRule::orderBy('keyword')->paginate(15),
            'profiles' => CountryTaxProfile::orderBy('country_code')->get(),
            'availableCountries' => array_values(array_diff($allCountryCodes, CountryTaxProfile::pluck('country_code')->all())),
        ]);
    }

    public function saveRule(Request $request, ?string $rule = null)
    {
        $request->merge(['_modal' => $rule ? 'customsRuleEditModal' : 'customsRuleCreateModal', '_record' => $rule]);
        $allCountryCodes = array_keys(app(CountryDirectoryService::class)->allCountriesList());

        $data = $request->validate([
            'hs_code_prefix' => ['nullable', 'required_without:keyword', 'regex:/^\d+(\.\d+)*$/', 'max:16'],
            'keyword' => 'nullable|required_without:hs_code_prefix|string|max:100',
            'transport_mode' => 'nullable|in:ALL,AIR,SEA,TRUCK',
            'country_code' => ['nullable', Rule::in($allCountryCodes)],
            'action' => 'required|in:BLOCK,WARN_REQUIRE_DOC',
            'required_doc_type' => ['exclude_if:action,BLOCK', 'required_if:action,WARN_REQUIRE_DOC', Rule::in(BookingCustomsDocument::TYPES)],
            'reason' => 'required|string|max:2000',
            'is_active' => 'required|boolean',
        ]);

        $data['required_doc_type'] ??= null;
        $this->persist($request, ComplianceRule::class, $rule, $data);

        return back()->with('success', __('Screening rule saved.'));
    }

    public function deleteRule(Request $request, string $rule)
    {
        $this->persist($request, ComplianceRule::class, $rule, null);

        return back()->with('success', __('Screening rule deleted.'));
    }

    public function saveProfile(Request $request, ?string $country = null)
    {
        $request->merge(['_modal' => $country ? 'customsProfileEditModal' : 'customsProfileCreateModal', '_record' => $country]);
        $allCountryCodes = array_keys(app(CountryDirectoryService::class)->allCountriesList());

        $data = $request->validate([
            'country_code' => [$country ? 'exclude' : 'required', Rule::in($allCountryCodes), 'unique:country_tax_profiles,country_code'],
            'vat_gst_rate_pct' => 'required|numeric|min:0|max:100',
            'default_duty_rate_pct' => 'required|numeric|min:0|max:100',
            'de_minimis_usd' => 'required|numeric|min:0|max:99999999.99',
            'atiga_preferential_duty_pct' => 'required|numeric|min:0|max:100',
            'notes' => 'nullable|string|max:2000',
        ]);

        $this->persist($request, CountryTaxProfile::class, $country, $data);

        return back()->with('success', __('Tax profile saved.'));
    }

    public function deleteProfile(Request $request, string $country)
    {
        $this->persist($request, CountryTaxProfile::class, $country, null);

        return back()->with('success', __('Tax profile deleted.'));
    }

    /** @param class-string<Model> $model */
    private function persist(Request $request, string $model, ?string $id, ?array $data): void
    {
        DB::transaction(function () use ($request, $model, $id, $data): void {
            $record = $id !== null ? $model::lockForUpdate()->findOrFail($id) : new $model;
            $before = $record->exists ? $record->getAttributes() : null;
            if ($data === null) {
                $record->delete();
            } else {
                $record->fill($data)->save();
            }

            $action = $data === null ? 'CUSTOMS_ENTRY_DELETED' : ($id === null ? 'CUSTOMS_ENTRY_CREATED' : 'CUSTOMS_ENTRY_UPDATED');
            AuditLogService::record($action, $record->getTable(), $record->getKey(), $before,
                $data === null ? null : $record->getAttributes(), $request);
        }, 3);
    }
}
