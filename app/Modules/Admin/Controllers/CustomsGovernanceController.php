<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Shared\Models\BookingCustomsDocument;
use App\Modules\Shared\Models\ComplianceRule;
use App\Modules\Shared\Models\CountryTaxProfile;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomsGovernanceController
{
    public function index()
    {
        return view('admin.customs.index', [
            'role' => 'admin',
            'rules' => ComplianceRule::orderBy('keyword')->paginate(15),
            'profiles' => CountryTaxProfile::orderBy('country_code')->get(),
            'availableCountries' => array_diff(CountryTaxProfile::COUNTRIES, CountryTaxProfile::pluck('country_code')->all()),
        ]);
    }

    public function saveRule(Request $request, ?string $rule = null)
    {
        $data = $request->validate([
            'hs_code_prefix' => ['nullable', 'required_without:keyword', 'regex:/^\d+(\.\d+)*$/', 'max:16'],
            'keyword' => 'nullable|required_without:hs_code_prefix|string|max:100',
            'transport_mode' => 'nullable|in:ALL,AIR,SEA,TRUCK',
            'country_code' => ['nullable', Rule::in(CountryTaxProfile::COUNTRIES)],
            'action' => 'required|in:BLOCK,WARN_REQUIRE_DOC',
            'required_doc_type' => ['nullable', 'required_if:action,WARN_REQUIRE_DOC', Rule::in(BookingCustomsDocument::TYPES)],
            'reason' => 'required|string|max:2000',
            'is_active' => 'required|boolean',
        ]);

        ($rule ? ComplianceRule::findOrFail($rule) : new ComplianceRule)->fill($data)->save();

        return back()->with('success', 'Screening rule saved.');
    }

    public function deleteRule(string $rule)
    {
        ComplianceRule::findOrFail($rule)->delete();

        return back()->with('success', 'Screening rule deleted.');
    }

    public function saveProfile(Request $request, ?string $country = null)
    {
        $data = $request->validate([
            'country_code' => [$country ? 'exclude' : 'required', Rule::in(CountryTaxProfile::COUNTRIES), 'unique:country_tax_profiles,country_code'],
            'vat_gst_rate_pct' => 'required|numeric|min:0|max:100',
            'default_duty_rate_pct' => 'required|numeric|min:0|max:100',
            'de_minimis_usd' => 'required|numeric|min:0|max:99999999.99',
            'atiga_preferential_duty_pct' => 'required|numeric|min:0|max:100',
            'notes' => 'nullable|string|max:2000',
        ]);

        ($country ? CountryTaxProfile::findOrFail($country) : new CountryTaxProfile)->fill($data)->save();

        return back()->with('success', 'Tax profile saved.');
    }

    public function deleteProfile(string $country)
    {
        CountryTaxProfile::findOrFail($country)->delete();

        return back()->with('success', 'Tax profile deleted.');
    }
}
