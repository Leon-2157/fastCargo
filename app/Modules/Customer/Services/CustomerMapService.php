<?php

namespace App\Modules\Customer\Services;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\Maps\RouteGeometryService;

class CustomerMapService
{
    public function __construct(private readonly BaseMapBuilder $builder, private ConsignmentPosition $position) {}

    /**
     * Build map layers for the authenticated Customer Cargo Cockpit.
     *
     * @return array<string, mixed>
     */
    public function buildCustomerPayload(User $user, ?string $focusBookingId = null): array
    {
        $query = OpsCargoBooking::where('shipper_id', $user->id)
            ->paidSettled()
            ->with([
                'shipper:id,name',
                'originHub',
                'destinationHub',
                'route.originPort',
                'route.destinationPort',
                'shipmentLegs.fromHub',
                'shipmentLegs.toHub',
                'trackingEvents' => fn ($q) => $q->reorder('event_timestamp', 'desc')->limit(1),
            ]);
        $allBookings = (clone $query)
            ->latest()
            ->limit(50)
            ->get();

        $focused = $focusBookingId ? $allBookings->firstWhere('id', $focusBookingId) : null;
        if ($focusBookingId && ! $focused && ($focused = $query->find($focusBookingId))) {
            $allBookings->push($focused);
        }

        [$allItems, $allUnmapped] = $this->builder->mapBookingsToMarkers(
            $allBookings,
            fn (OpsCargoBooking $b): string => route('customer.tracking.show', ['booking' => $b->id], false),
            'Open Telemetry',
            position: $this->position->describe(...),
        );
        $activeBookings = $allBookings->whereNotIn('cargo_status', BaseMapBuilder::TERMINAL_BOOKING_STATUSES);
        $detailed = $activeBookings->merge($allBookings->take(15));
        $allItems = $this->builder->attachGeometryToItems($allItems, $detailed, 'detailed');
        $activeItems = array_values(array_filter($allItems, fn ($item) => ! in_array($item['status'], BaseMapBuilder::TERMINAL_BOOKING_STATUSES)));
        $activeUnmapped = $activeBookings->count() - count($activeItems);

        $focusedPayload = $focused ? [
            'id' => $focused->id,
            'tracking_number' => $focused->tracking_number,
            'detail_level' => 'detailed',
            'geometry' => app(RouteGeometryService::class)->buildBookingGeometryPayload($focused, 'detailed'),
        ] : null;

        return [
            'role' => 'customer',
            'mode' => 'customer_tracking',
            'detail_level' => 'detailed',
            'default_layer' => 'active',
            'focused_booking' => $focusedPayload,
            'generated_at' => now()->format('H:i:s'),
            'hub_anchor' => null,
            'layers' => [
                'active' => [
                    'key' => 'active',
                    'label' => 'Active',
                    'description' => 'Active shipments currently in customs, terminal, or transit',
                    'unmapped_count' => $activeUnmapped,
                    'items' => $activeItems,
                ],
                'all' => [
                    'key' => 'all',
                    'label' => 'All',
                    'description' => 'All recent customer consignments including delivered orders',
                    'unmapped_count' => $allUnmapped,
                    'items' => $allItems,
                ],
            ],
        ];
    }

    /**
     * Build masked hub-level coordinates for unauthenticated public tracking (/track/{resi}).
     *
     * @return array<string, mixed>
     */
    public function buildPublicTrackingPayload(OpsCargoBooking $booking): array
    {
        $booking->loadMissing(['shipper:id,name', 'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'shipmentLegs', 'trackingEvents']);

        [$items] = $this->builder->mapBookingsToMarkers(
            collect([$booking]),
            fn (OpsCargoBooking $b): string => route('tracking.public', ['trackingNumber' => $b->tracking_number], false),
            'Public Waybill',
            true
        );

        return [
            'role' => 'public',
            'mode' => 'public_masked',
            'default_layer' => 'active',
            'generated_at' => now()->format('H:i:s'),
            'hub_anchor' => null,
            'layers' => [
                'active' => [
                    'key' => 'active',
                    'label' => 'Transit Corridor',
                    'description' => 'Hub-to-hub progress (residential pickup/delivery coordinates masked)',
                    'unmapped_count' => 0,
                    'items' => $items,
                ],
            ],
        ];
    }
}
