<?php

namespace App\Modules\Customer\Services;

use App\Modules\Shared\Models\User;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BulkBookingImportService
{
    public const HEADERS = [
        'origin_hub', 'destination_hub', 'service_tier', 'hs_code', 'commodity', 'cargo_type',
        'weight_kg', 'volume_cbm', 'declared_value_idr', 'recipient_email', 'recipient_phone',
    ];

    public function __construct(
        private HubBookingQuote $quotes,
        private BookingOrderService $orders,
    ) {}

    public function preview(array $rows): array
    {
        return array_map(function (array $row): array {
            try {
                [, , $plan, , , $warnings] = $this->quotes->prepare($row);

                return ['row' => $row, 'total_idr' => $plan['total_fee_idr'], 'warnings' => $warnings, 'errors' => []];
            } catch (ValidationException $error) {
                return ['row' => $row, 'total_idr' => 0, 'warnings' => [], 'errors' => $error->validator->errors()->all()];
            }
        }, $rows);
    }

    public function commit(User $user, array $preview): int
    {
        $created = DB::transaction(function () use ($user, $preview): array {
            $created = [];
            foreach ($preview as $index => $entry) {
                try {
                    [$from, $to, $plan, $cargo, $item, $warnings] = $this->quotes->prepare($entry['row']);
                    if ((float) $plan['total_fee_idr'] !== (float) $entry['total_idr'] || $warnings !== $entry['warnings']) {
                        throw ValidationException::withMessages(['file' => __('The quote or screening requirements changed. Upload the CSV again.')]);
                    }
                    $created[] = $this->orders->create($user, $from, $to, $plan, $cargo, [$item]);
                } catch (ValidationException $error) {
                    throw ValidationException::withMessages([
                        'file' => __('Row :row. :message', [
                            'row' => $index + 2,
                            'message' => $error->validator->errors()->first(),
                        ]),
                    ]);
                }
            }

            return $created;
        }, 3);

        foreach ($created as [$booking, $invoice]) {
            WaNotificationService::notifyBookingCreated($booking, $invoice);
        }

        return count($created);
    }
}
