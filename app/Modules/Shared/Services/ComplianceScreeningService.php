<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\ComplianceRule;
use App\Modules\Shared\Models\OpsCargoBooking;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ComplianceScreeningService
{
    public function screen(string $hsCode, array $itemNames, array $modes, ?string $destinationCountry): array
    {
        $hsCode = preg_replace('/\D/', '', $hsCode);
        $modes = array_map(fn ($mode) => $mode === 'LAND' ? 'TRUCK' : $mode, $modes);
        $names = array_map(fn ($name) => Str::lower((string) $name), $itemNames);

        return ComplianceRule::query()->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('country_code')->orWhere('country_code', $destinationCountry))
            ->where(fn ($query) => $query->whereNull('transport_mode')->orWhereIn('transport_mode', [...$modes, 'ALL']))
            ->get()->filter(function (ComplianceRule $rule) use ($hsCode, $names): bool {
                $prefix = preg_replace('/\D/', '', (string) $rule->hs_code_prefix);
                $keyword = Str::lower(trim((string) $rule->keyword));
                if ($prefix === '' && $keyword === '') {
                    return false;
                }

                return ($prefix === '' || Str::startsWith($hsCode, $prefix))
                    && ($keyword === '' || collect($names)->contains(fn ($name) => Str::contains($name, $keyword)));
            })->values()->all();
    }

    public function assertAllowed(array $findings, string $field = 'hsCode'): void
    {
        $blocked = collect($findings)->where('action', 'BLOCK')->pluck('reason')->unique()->values()->all();
        if ($blocked !== []) {
            throw ValidationException::withMessages([$field => $blocked]);
        }
    }

    public function requiredDocuments(OpsCargoBooking $booking): array
    {
        $booking->loadMissing(['items', 'shipmentLegs', 'destinationHub', 'route.destinationPort']);
        $special = match ($booking->cargo_type) {
            'HAZMAT', 'DANGEROUS_GOODS' => ['MSDS'],
            'REEFER_PERISHABLE' => ['QUARANTINE'],
            default => [],
        };

        $findings = $this->screen(
            (string) $booking->hs_code,
            $booking->items->pluck('item_name')->all(),
            $booking->shipmentLegs->pluck('transport_mode')->push($booking->route?->transport_mode)->filter()->all(),
            $booking->destinationHub?->country_code ?? $booking->route?->destinationPort?->country_code,
        );

        $this->assertAllowed($findings, 'manifest');

        return array_unique([...$special, ...collect($findings)->where('action', 'WARN_REQUIRE_DOC')->pluck('required_doc_type')->filter()->all()]);
    }
}
