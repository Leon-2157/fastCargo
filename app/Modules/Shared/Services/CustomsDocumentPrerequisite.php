<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\OpsCargoBooking;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class CustomsDocumentPrerequisite
{
    public function __construct(private ComplianceScreeningService $screening) {}

    /** @return array{ready: bool, required: array<string, string>, blocked: list<string>} */
    public function status(OpsCargoBooking $booking): array
    {
        $current = $this->currentDocuments($booking);
        $findings = $this->screening->forBooking($booking);
        $blocked = collect($findings)->where('action', 'BLOCK')->pluck('reason')->unique()->values()->all();
        $required = [];
        foreach ($this->screening->requiredDocuments($booking, $findings) as $type) {
            $required[$type] = $current->get($type)?->verification_status ?? 'MISSING';
        }

        return [
            'ready' => $blocked === [] && array_diff($required, ['VERIFIED']) === [],
            'required' => $required,
            'blocked' => $blocked,
        ];
    }

    public function currentDocuments(OpsCargoBooking $booking): Collection
    {
        return $booking->customsDocuments
            ->sortByDesc(fn ($doc) => [$doc->created_at?->getTimestamp(), $doc->id])
            ->unique('document_type')->keyBy('document_type');
    }

    public function assertReady(?OpsCargoBooking $booking, string $field = 'customs_documents'): void
    {
        if (! $booking) {
            return;
        }

        $status = $this->status($booking);
        if ($status['ready']) {
            return;
        }

        $missing = array_keys(array_diff($status['required'], ['VERIFIED']));
        $messages = $status['blocked'];
        if ($missing !== []) {
            $messages[] = __(':tracking requires verified :docs.', [
                'tracking' => $booking->tracking_number,
                'docs' => implode(', ', array_map(fn ($type) => __(str_replace('_', ' ', $type)), $missing)),
            ]);
        }

        throw ValidationException::withMessages([$field => $messages]);
    }
}
