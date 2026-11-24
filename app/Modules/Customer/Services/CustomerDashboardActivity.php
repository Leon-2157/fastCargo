<?php

namespace App\Modules\Customer\Services;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\ExchangeRateService;
use Illuminate\Database\Eloquent\Builder;

class CustomerDashboardActivity
{
    public function __construct(private ExchangeRateService $fx) {}

    public function actions(Builder $bookings, Builder $invoices, string $currency = 'IDR'): array
    {
        $actions = [];
        foreach ((clone $invoices)->whereIn('payment_status', ['UNPAID', 'OVERDUE'])->orderBy('due_date')->orderBy('id')->limit(2)->get() as $invoice) {
            $amount = $this->fx->convertFromIdr((float) $invoice->total_invoice_amount, $currency)['formatted'];
            $due = $invoice->due_date ? __('dashboard.due_prefix', ['date' => $invoice->due_date->translatedFormat('j M Y')]) : __('dashboard.unpaid');
            $actions[] = ['kind' => 'invoice', 'badge' => __('dashboard.kind_invoice'), 'title' => $invoice->invoice_number,
                'subtitle' => $amount.' · '.$due, 'amount_formatted' => $amount,
                'cta_label' => __('dashboard.pay'), 'cta_url' => route('customer.invoices.show', $invoice), 'tone' => 'crimson'];
        }
        if (count($actions) < 2) {
            $customs = (clone $bookings)->whereNotIn('cargo_status', OpsCargoBooking::INACTIVE)
                ->where(fn ($q) => $q->where('cargo_status', 'CUSTOMS_HOLD')->orWhereIn('customs_channel', ['RED', 'RED_CHANNEL']))
                ->doesntHave('customsDocuments')->oldest()->limit(2 - count($actions))->get();
            foreach ($customs as $booking) {
                $actions[] = ['kind' => 'customs', 'badge' => __('dashboard.kind_customs'), 'title' => $booking->tracking_number, 'subtitle' => __('dashboard.documents'),
                    'cta_label' => __('dashboard.complete'), 'cta_url' => route('customer.bookings.show', $booking).'#customs', 'tone' => 'amber'];
            }
        }
        if (count($actions) < 2) {
            foreach ((clone $bookings)->where('cargo_status', 'DELIVERED')->doesntHave('rating')->latest()->limit(2 - count($actions))->get() as $booking) {
                $actions[] = ['kind' => 'rating', 'badge' => __('dashboard.kind_rating'), 'title' => $booking->tracking_number, 'subtitle' => __('dashboard.delivered'),
                    'cta_label' => __('dashboard.rate'), 'cta_url' => route('customer.bookings.show', $booking).'#rating', 'tone' => 'cyan'];
            }
        }

        return $actions;
    }

    public function feed(User $user): array
    {
        $notes = $user->notifications()->latest()->limit(15)->get()->map(function ($note) {
            $data = $note->data;
            $url = $data['url'] ?? '';
            $path = parse_url($url, PHP_URL_PATH) ?: '';
            $href = preg_match('~^/(?:invoices|bookings|tracking)(?:/[a-zA-Z0-9_-]+)?/?$~D', $path)
                ? $path : route('customer.bookings.index', ['search' => $data['tracking_number'] ?? '']);

            return ['id' => $note->id, 'source' => 'notification', 'title' => $data['title'] ?? __('dashboard.activity'),
                'subtitle' => $data['message'] ?? '', 'time' => $note->created_at ?? now(), 'unread' => $note->unread(), 'tone' => 'cyan', 'href' => $href];
        });
        $events = OpsTrackingEvent::whereHas('cargoBooking', fn ($q) => $q->where('shipper_id', $user->id))
            ->with('cargoBooking:id,tracking_number')->latest('event_timestamp')->orderByDesc('id')->limit(15)->get()->map(fn ($event) => [
                'id' => $event->id, 'source' => 'milestone', 'title' => $event->event_name, 'subtitle' => $event->cargoBooking->tracking_number,
                'time' => $event->event_timestamp ?? $event->created_at ?? now(), 'unread' => false, 'tone' => 'indigo', 'href' => route('customer.bookings.show', $event->cargo_booking_id),
            ]);

        return $notes->concat($events)->sortByDesc('time')->take(15)->values()->map(function ($row) {
            $time = $row['time'] ?? now();
            unset($row['time']);

            return $row + ['occurred_at_iso' => $time->toIso8601String(), 'occurred_at_human' => $time->diffForHumans()];
        })->all();
    }
}
