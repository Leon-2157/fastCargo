<?php

namespace App\Modules\Customer\Services;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\ExchangeRateService;
use App\Modules\Shared\Services\UserTimezoneService;
use Illuminate\Database\Eloquent\Builder;

class CustomerDashboardActivity
{
    public function __construct(
        private ExchangeRateService $fx,
        private ?UserTimezoneService $timezoneService = null,
    ) {}

    public function actions(Builder $bookings, Builder $invoices, string $currency = 'IDR'): array
    {
        $actions = [];
        $locale = app()->getLocale() ?: 'en';
        foreach ((clone $invoices)->whereIn('payment_status', ['UNPAID', 'OVERDUE'])->orderBy('due_date')->orderBy('id')->limit(2)->get() as $invoice) {
            $amount = $this->fx->convertFromIdr((float) $invoice->total_invoice_amount, $currency)['formatted'];
            $due = $invoice->due_date
                ? __('dashboard.due_prefix', ['date' => $invoice->due_date->copy()->locale($locale)->translatedFormat('j M Y')])
                : __('dashboard.unpaid');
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
        $tzService = $this->timezoneService ?? app(UserTimezoneService::class);
        $userTz = $tzService->resolve($user);
        $locale = app()->getLocale() ?: 'en';

        $notes = $user->notifications()->latest()->limit(15)->get()->map(function ($note) {
            $data = $note->data;
            $url = (string) ($data['url'] ?? '');
            $parsed = parse_url($url);
            $path = $parsed['path'] ?? '';
            $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?'.$parsed['query'] : '';
            $fragment = isset($parsed['fragment']) && preg_match('/^[a-zA-Z0-9_-]+$/', $parsed['fragment'])
                ? '#'.$parsed['fragment']
                : '';
            $href = preg_match('~^/(?:invoices|bookings|tracking)(?:/[a-zA-Z0-9_-]+)?/?$~D', $path)
                ? $path.$query.$fragment
                : route('customer.bookings.index', ['search' => $data['tracking_number'] ?? '']);

            return ['id' => $note->id, 'source' => 'notification', 'title' => $this->localizeNotificationText((string) ($data['title'] ?? __('dashboard.activity'))),
                'subtitle' => $this->localizeNotificationText((string) ($data['message'] ?? '')), 'time' => $note->created_at ?? now(), 'unread' => $note->unread(), 'tone' => 'cyan', 'href' => $href];
        });
        $events = OpsTrackingEvent::whereHas('cargoBooking', fn ($q) => $q->where('shipper_id', $user->id))
            ->with('cargoBooking:id,tracking_number')->latestTimeline()->limit(15)->get()->map(fn ($event) => [
                'id' => $event->id, 'source' => 'milestone', 'title' => $this->localizeNotificationText($event->description()), 'subtitle' => $event->cargoBooking->tracking_number,
                'time' => $event->event_timestamp ?? $event->created_at ?? now(), 'unread' => false, 'tone' => 'indigo', 'href' => route('customer.bookings.show', $event->cargo_booking_id),
            ]);

        return $notes->concat($events)->sortByDesc('time')->take(15)->values()->map(function ($row) use ($tzService, $user, $userTz, $locale) {
            $time = $row['time'] ?? now();
            unset($row['time']);
            $localized = $time->copy()->setTimezone($userTz)->locale($locale);

            return $row + [
                'occurred_at_iso' => $time->toIso8601String(),
                'occurred_at_human' => $localized->diffForHumans(),
                'occurred_at_formatted' => $tzService->format($time, $user, 'd M Y, H:i T'),
            ];
        })->all();
    }

    public function localizeNotificationText(string $text, ?string $locale = null): string
    {
        $targetLocale = $locale ?? app()->getLocale();
        if ($text === '' || $targetLocale !== 'id') {
            return $text;
        }

        $exactMap = [
            'Consignment Delivered & ePOD Signed' => 'Pengiriman Terkirim & ePOD Ditandatangani',
            'Courier Arrived at Destination' => 'Kurir Tiba di Lokasi Tujuan',
            'Payment Settled' => 'Pembayaran Lunas',
            'Payment Confirmed & Escrow Active' => 'Pembayaran Dikonfirmasi & Escrow Aktif',
            'Shipment Dispatched' => 'Pengiriman Diberangkatkan',
            'Shipment Leg Dispatched' => 'Leg Pengiriman Diberangkatkan',
            'Hub Handover Confirmed' => 'Serah Terima Hub Dikonfirmasi',
            'Incident Escalation Resolved' => 'Eskalasi Insiden Diselesaikan',
            'Escrow Refund Approved' => 'Pengembalian Dana Escrow Disetujui',
            'Consignment Cancelled by Shipper' => 'Kiriman Dibatalkan oleh Pengirim',
            'Booking auto-cancelled after 24-hour unpaid payment window expired' => 'Pemesanan dibatalkan otomatis setelah batas waktu pembayaran 24 jam berakhir',
            'Final Mile Arrived: Sign ePOD Required' => 'Pengantaran Akhir Tiba: Tanda Tangan e-POD Diperlukan',
            'New Paid Order Ready for Dispatch' => 'Pesanan Lunas Baru Siap Diberangkatkan',
            'Manifest Departed' => 'Manifes Diberangkatkan',
            'Consignment Rejected & Refunded' => 'Kiriman Ditolak & Dana Dikembalikan',
            'Customer Claim Submitted' => 'Klaim Pelanggan Dikirim',
            'Customs Document Verified' => 'Dokumen Bea Cukai Terverifikasi',
            'Customs Hold Released' => 'Penahanan Bea Cukai Dilepas',
            'Security Seal Tamper Alert' => 'Peringatan Pelanggaran Segel Keamanan',
            'Arrival seal discrepancy' => 'Ketidaksesuaian segel kedatangan',
            'Shipment placed on hold' => 'Pengiriman ditahan sementara',
            'Shipment Route Updated' => 'Rute Pengiriman Diperbarui',
            'Rerouted Shipment Assigned to Corridor' => 'Kiriman Rute Alternatif Ditugaskan ke Koridor',
            'Leg Payout Disbursed' => 'Pembayaran Leg Dicairkan',
            'Operator shift handover' => 'Serah terima shift operator',
            'New field incident' => 'Insiden lapangan baru',
            'Shipment milestone recorded' => 'Milestone pengiriman dicatat',
            'Claim decision recorded' => 'Keputusan klaim dicatat',
            'Alternate route applied' => 'Rute alternatif diterapkan',
            'Alternate route applied and shipment hold resumed' => 'Rute alternatif diterapkan dan penahanan pengiriman dilanjutkan',
        ];
        if (isset($exactMap[$text])) {
            return $exactMap[$text];
        }

        $patterns = [
            '/^Consignment Booked \(([A-Z_]+), (\d+) legs? planned\)$/' => fn (array $m): string => 'Kiriman Dipesan ('.$this->localizeToken($m[1], $targetLocale).', '.$m[2].' leg direncanakan)',
            '/^Booking Approved by Country Desk \(Customs Channel: ([A-Z_]+)\)$/' => fn (array $m): string => 'Pemesanan Disetujui Meja Negara (Jalur Bea Cukai: '.$this->localizeToken($m[1], $targetLocale).')',
            '/^Consignment Rejected by Country Compliance: (.+)$/' => fn (array $m): string => 'Kiriman Ditolak Kepatuhan Negara: '.$m[1],
            '/^Consignment Manifested & Sealed into Container (\S+) \(Seal: (\S+)\)$/' => fn (array $m): string => 'Kiriman Dimanifestasikan & Disegel ke Kontainer '.$m[1].' (Segel: '.$m[2].')',
            '/^Customs Hold on Leg #(\d+) \(([A-Z_]+)\)(.*)$/' => fn (array $m): string => 'Penahanan Bea Cukai pada Leg #'.$m[1].' ('.$this->localizeToken($m[2], $targetLocale).')'.$m[3],
            '/^Customs Hold Released on Leg #(\d+) \(([A-Z_]+)\)(.*)$/' => fn (array $m): string => 'Penahanan Bea Cukai Dilepas pada Leg #'.$m[1].' ('.$this->localizeToken($m[2], $targetLocale).')'.$m[3],
            '/^Customs Cleared on Leg #(\d+) \(([A-Z_]+)\)(.*)$/' => fn (array $m): string => 'Bea Cukai Selesai pada Leg #'.$m[1].' ('.$this->localizeToken($m[2], $targetLocale).')'.$m[3],
            '/^Cargo Arrived at (.+)$/' => fn (array $m): string => 'Kargo Tiba di '.$this->localizeEndpointLabel($m[1]),
            '/^Arrived at (.+)$/' => fn (array $m): string => 'Tiba di '.$this->localizeEndpointLabel($m[1]),
            '/^Dispatched from (.+)$/' => fn (array $m): string => 'Diberangkatkan dari '.$this->localizeEndpointLabel($m[1]),
            '/^In Transit to (.+)$/' => fn (array $m): string => 'Dalam Perjalanan ke '.$this->localizeEndpointLabel($m[1]),
            '/^Consignment ([A-Z0-9-]+) has been delivered and signed by (.+?)(?:\.{3}|\.)?$/' => fn (array $m): string => 'Pengiriman '.$m[1].' telah diterima dan ditandatangani oleh '.trim($m[2]).'.',
            '/^Shipment ([A-Z0-9-]+) has been delivered and signed by (.+?)(?:\.{3}|\.)?$/' => fn (array $m): string => 'Pengiriman '.$m[1].' telah diterima dan ditandatangani oleh '.trim($m[2]).'.',
            '/^Shipment ([A-Z0-9-]+) arrived at the delivery address and is awaiting ePOD confirmation(?:\.{3}|\.)?$/' => fn (array $m): string => 'Pengiriman '.$m[1].' telah tiba di alamat tujuan dan menunggu konfirmasi e-POD.',
            '/^Leg #(\d+) \(LAST_MILE\) for ([A-Z0-9-]+) arrived\. Open ePOD Terminal to complete delivery\.?$/' => fn (array $m): string => 'Leg #'.$m[1].' ('.$this->localizeToken('LAST_MILE', $targetLocale).') untuk '.$m[2].' telah tiba di tujuan.',
            '/^Leg #(\d+) \(([A-Z_]+)\) for ([A-Z0-9-]+) arrived at (.+?)\. Ready to confirm & dispatch next leg\.$/' => fn (array $m): string => 'Leg #'.$m[1].' ('.$this->localizeToken($m[2], $targetLocale).') untuk '.$m[3].' telah tiba di '.$this->localizeEndpointLabel($m[4]).'. Siap dikonfirmasi & diberangkatkan ke leg berikutnya.',
            '/^Leg #(\d+) Ready for Dispatch$/' => fn (array $m): string => 'Leg #'.$m[1].' Siap Diberangkatkan',
            '/^Order ([A-Z0-9-]+) settled\. Click Dispatch to start Leg #(\d+) \(([A-Z_]+) \/ ([A-Z_]+)\)\.$/' => fn (array $m): string => 'Pesanan '.$m[1].' lunas. Klik Berangkatkan untuk memulai Leg #'.$m[2].' ('.$this->localizeToken($m[3], $targetLocale).' / '.$this->localizeToken($m[4], $targetLocale).').',
            '/^Handover complete for ([A-Z0-9-]+)\. Click Dispatch to start Leg #(\d+) \(([A-Z_]+)(?: \/ ([A-Z_]+))?\)\.$/' => fn (array $m): string => 'Serah terima selesai untuk '.$m[1].'. Klik Berangkatkan untuk memulai Leg #'.$m[2].' ('.$this->localizeToken($m[3], $targetLocale).(isset($m[4]) && $m[4] !== '' ? ' / '.$this->localizeToken($m[4], $targetLocale) : '').').',
            '/^Leg #(\d+) \(([A-Z_]+)\) arrived at Destination Address: Awaiting ePOD signature to complete delivery(?:\.{3}|\.)?$/' => fn (array $m): string => 'Leg #'.$m[1].' ('.$this->localizeToken($m[2], $targetLocale).') telah tiba di Alamat Tujuan: Menunggu tanda tangan e-POD untuk menyelesaikan pengantaran.',
            '/^Leg #(\d+) \(([A-Z_]+)\) arrived at (.+?): Awaiting hub handover and next dispatch(?:\.{3}|\.)?$/' => fn (array $m): string => 'Leg #'.$m[1].' ('.$this->localizeToken($m[2], $targetLocale).') telah tiba di '.$this->localizeEndpointLabel($m[3]).': Menunggu serah terima hub dan pengiriman berikutnya.',
            '/^Leg #(\d+) \(([A-Z_]+)\) arrived at Destination Address(?:\.{3}|\.)?$/' => fn (array $m): string => 'Leg #'.$m[1].' ('.$this->localizeToken($m[2], $targetLocale).') telah tiba di Alamat Tujuan.',
            '/^Leg #(\d+) \(([A-Z_]+)\) arrived at (.+?)(?:\.{3}|\.)?$/' => fn (array $m): string => 'Leg #'.$m[1].' ('.$this->localizeToken($m[2], $targetLocale).') telah tiba di '.$this->localizeEndpointLabel($m[3]).'.',
            '/^Leg #(\d+) \(([A-Z_]+)\) departed (.+?)(?:\.{3}|\.)?$/' => fn (array $m): string => 'Leg #'.$m[1].' ('.$this->localizeToken($m[2], $targetLocale).') berangkat dari '.$this->localizeEndpointLabel($m[3]).'.',
            '/^Leg #(\d+) \(([A-Z_]+)\) Handed Over at (.+?)(?:\.{3}|\.)?$/' => fn (array $m): string => 'Leg #'.$m[1].' ('.$this->localizeToken($m[2], $targetLocale).') diserahterimakan di '.$this->localizeEndpointLabel($m[3]).'.',
            '/^Leg #(\d+) handed over at (.+?)(?:\.{3}|\.)?$/' => fn (array $m): string => 'Leg #'.$m[1].' diserahterimakan di '.$this->localizeEndpointLabel($m[2]).'.',
            '/^Import Customs Cleared & Handed Over at (.+?)(?:\.{3}|\.)?$/' => fn (array $m): string => 'Bea Cukai Impor Selesai & Diserahterimakan di '.$this->localizeEndpointLabel($m[1]).'.',
            '/^Hold Released by Admin (?:\x{2014}|-) Transit Resumed for Leg #(\d+) \(([A-Z_]+)\)(?:\.{3}|\.)?$/u' => fn (array $m): string => 'Penahanan Dilepas Admin - Transit Dilanjutkan untuk Leg #'.$m[1].' ('.$this->localizeToken($m[2], $targetLocale).').',
            '/^Leg #(\d+) \(([A-Z_]+) \/ ([A-Z_]+)\) (?:auto-|batch-)?dispatched from (.+?)(?:\.{3}|\.)?$/' => fn (array $m): string => 'Leg #'.$m[1].' ('.$this->localizeToken($m[2], $targetLocale).' / '.$this->localizeToken($m[3], $targetLocale).') diberangkatkan dari '.$this->localizeEndpointLabel($m[4]).'.',
            '/^Leg #(\d+) \(([A-Z_]+) \/ ([A-Z_]+)\) transit-resumed from (.+?)(?:\.{3}|\.)?$/' => fn (array $m): string => 'Leg #'.$m[1].' ('.$this->localizeToken($m[2], $targetLocale).' / '.$this->localizeToken($m[3], $targetLocale).') dilanjutkan dari '.$this->localizeEndpointLabel($m[4]).'.',
            '/^Consignment Successfully Delivered & ePOD Signed by (.+?)(?:\.{3}|\.)?$/' => fn (array $m): string => 'Kiriman Berhasil Terkirim & ePOD Ditandatangani oleh '.trim($m[1]).'.',
            '/^Signed by (.+?)\. Final delivery confirmed\.?$/' => fn (array $m): string => 'Ditandatangani oleh '.trim($m[1]).'. Pengantaran akhir dikonfirmasi.',
            '/^Leg #(\d+) for ([A-Z0-9-]+) arrived at (.+?)(?:\.{3}|\.)?$/' => fn (array $m): string => 'Leg #'.$m[1].' untuk '.$m[2].' telah tiba di '.$this->localizeEndpointLabel($m[3]).'.',
            '/^Leg #(\d+) for ([A-Z0-9-]+) departed from (.+?)(?:\.{3}|\.)?$/' => fn (array $m): string => 'Leg #'.$m[1].' untuk '.$m[2].' diberangkatkan dari '.$this->localizeEndpointLabel($m[3]).'.',
            '/^Invoice ([A-Z0-9-]+) (?:has been )?settled\.$/' => fn (array $m): string => 'Tagihan '.$m[1].' telah dilunasi.',
            '/^Manifest ([A-Z0-9-]+) departed with Leg #(\d+) \(([A-Z_]+)\)\.$/' => fn (array $m): string => 'Manifes '.$m[1].' berangkat dengan Leg #'.$m[2].' ('.$this->localizeToken($m[3], $targetLocale).').',
        ];

        foreach ($patterns as $pattern => $formatter) {
            if (preg_match($pattern, $text, $matches) === 1) {
                return $formatter($matches);
            }
        }

        return __($text, [], $targetLocale);
    }

    private function localizeToken(string $token, string $locale): string
    {
        return __(str_replace('_', ' ', $token), [], $locale);
    }

    private function localizeEndpointLabel(string $label): string
    {
        $trimmed = trim($label);

        if ($trimmed === 'Origin Pickup') {
            return 'Lokasi Penjemputan';
        }
        if (str_starts_with($trimmed, 'Origin Pickup (')) {
            return 'Lokasi Penjemputan ('.substr($trimmed, strlen('Origin Pickup ('));
        }
        if ($trimmed === 'Origin') {
            return 'Lokasi Asal';
        }
        if ($trimmed === 'Destination Address') {
            return 'Alamat Tujuan';
        }
        if ($trimmed === 'Destination') {
            return 'Tujuan';
        }

        return $trimmed;
    }
}
