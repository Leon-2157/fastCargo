# FastCargo architecture and data

```mermaid
flowchart LR
  Postman --> API[Laravel REST API and Sanctum]
  Browser --> Web[Laravel portal routes and session guards]
  API --> Domain[Shared booking, routing, tracking, ETA and incident services]
  Web --> Domain
  Domain --> DB[(MySQL)]
  PayG --> Internal[Signed internal callbacks]
  WhatsApp --> Internal
  Internal --> Domain
  Browser --> Maps[MapLibre basemap and tracking layers]
  Web --> Geo[ArcGIS geocoding]
  Web --> Weather[OpenWeather departure forecast]
```

```mermaid
erDiagram
  USERS ||--o{ OPS_CARGO_BOOKINGS : owns
  USERS ||--o{ PERSONAL_ACCESS_TOKENS : authenticates
  USERS ||--o{ NOTIFICATIONS : receives
  USERS o|--o{ ADM_IMMUTABLE_AUDIT_TRAILS : acts
  CARRIERS o|--o{ OPS_CARGO_BOOKINGS : carries
  PORTS o|--o{ OPS_CARGO_BOOKINGS : endpoints
  OPS_CARGO_BOOKINGS ||--o{ OPS_CARGO_ITEMS : itemizes
  OPS_CARGO_BOOKINGS ||--o{ OPS_SHIPMENT_LEGS : contains
  OPS_MANIFESTS o|--o{ OPS_SHIPMENT_LEGS : schedules
  OPS_CARGO_BOOKINGS ||--o{ OPS_TRACKING_EVENTS : records
  OPS_CARGO_BOOKINGS ||--o{ OPS_INCIDENT_ESCALATIONS : reports
  OPS_CARGO_BOOKINGS ||--o{ ADM_INVOICES : bills
  ADM_INVOICES ||--o{ PAYMENT_TRANSACTIONS : records
  OPS_CARGO_BOOKINGS ||--o| ADM_ESCROW_LEDGERS : funds
  OPS_SHIPMENT_LEGS ||--o| OPS_EPODS : confirms
```

| Record / field | Type and meaning |
|---|---|
| `users.id`, `ops_cargo_bookings.shipper_id` | UUIDs. The booking owner receives the invoice. The audit trail identifies the booking actor |
| `personal_access_tokens.token` | Unique 64-character SHA-256 hash. Token subjects use UUIDs |
| `carriers.id/code/name` | UUID, unique code, display name. A shipment has one optional primary carrier |
| `ports.id` | Hub code. Approval, activity and operator coverage determine serviceability |
| `ops_cargo_bookings.original_eta_at` | Nullable UTC datetime, captured when booking confirms with a route estimate |
| `current_eta_at`, `eta_reason` | Nullable UTC estimate and latest reason. A missing estimate means awaiting confirmation |
| `last_known_eta_at`, `delay_notification_sent` | Preserve the latest reliable arrival date and record whether the threshold notification was already emitted |
| `ops_shipment_legs.estimated_duration_seconds` | Nullable planned duration, including distance and handling for first and last mile |
| `ops_cargo_bookings.pickup_instructions` | Optional private collection directions, up to 500 characters |
| `ops_manifests.scheduled_etd/scheduled_eta` | Planned UTC departure and arrival |
| `ops_shipment_legs.expected_departure_at/scheduled_arrival_at` | Persisted leg schedule used by shipment readers |
| `ops_cargo_bookings.pickup_cycle/actual_pickup_at` | Current packing readiness cycle and accepted pickup event time |
| `ops_cargo_items` | Item description, HS code, quantities, weights and volumes |
| `notifications` | Customer inbox entries, including ETA changes. `read_at` records acknowledgement |
| `ops_tracking_events` | Append-only type, status, occurrence time, source, optional hub snapshot and actor. Public serializers apply location and identity redaction |
| `ops_incident_escalations` | Incident type, severity, detection and resolution timestamps, handling status and independent Admin decision |
| `adm_immutable_audit_trails` | Actor, action, and before/after values, including prior ETA corrections |

ETA delay is the positive difference between current and original arrival. An early or equal ETA has zero delay. Missing comparison data yields unknown delay. Shipment-level delay and leg-level SLA breach are separate metrics. Set `SHIPMENT_DELAY_LOW_HOURS`, `SHIPMENT_DELAY_MEDIUM_HOURS`, and `SHIPMENT_DELAY_NOTIFICATION_HOURS` when group rules differ from the default. ETA notifications use the Customer portal inbox and the Customer's local date.

Legacy bookings retain null original ETA, carrier and per-leg duration until reliable data is available. A manual estimate can supply a current ETA while delay stays unknown. Legacy incidents start the handling workflow at OPEN. Detection falls back to record creation in the API and portal where available. No resolution timestamp is inferred from an Admin decision.

The existing map uses MapLibre GL JS, with attribution on the active Google, OpenStreetMap, or Esri source. Address search uses Esri ArcGIS World Geocoding and can fall back to a configured Nominatim service. The brief explicitly names Leaflet + OpenStreetMap. The demo retains the current map library and basemap under the project decision. Literal Leaflet acceptance depends on the instructor.

## Scope and limitations

- A carrier is optional on a booking. The report groups legacy shipments without a recorded carrier under Unassigned. A vessel or vehicle name is execution metadata.
- The Admin report covers all booking records. Delay rate divides delayed shipments by total shipments. Exception rate divides distinct shipments with unresolved exceptions by total shipments. Open exceptions counts unresolved incident records.
- The API reads persisted scheduled leg departure and the assigned-manifest fallback for historical legs. Trips without a recorded schedule expose an unknown departure. On local-only bookings the customer timeline labels the absence of an inter-hub departure.
- Private maps render the 100 newest valid historical event points. The timeline preserves the available history. Public tracking omits private pin coordinates and uses the existing public map rules.
- Dependencies used by the demo include Laravel and Laravel Sanctum, Postman Collection SDK and Newman, MapLibre GL JS, and Laravel's HTTP client for Esri ArcGIS. The app reuses the existing FastCargo portal components.
- The brief also calls for a public GitHub repository and an accessible deployed instance with demo accounts. Publishing and deploying belong to the submission step after review.
