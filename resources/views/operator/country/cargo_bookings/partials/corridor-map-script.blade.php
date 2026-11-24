@include('components.maps.corridor-map-init', [
    'mapElementId' => 'countryBookingMap',
    'pollUrl' => route('operator.country.bookings.live', $booking->id, false),
])
