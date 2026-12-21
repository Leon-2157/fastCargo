# System architecture

FastCargo routes requests by portal hostname. Blade and Livewire serve the portals, while the JSON API accepts Sanctum bearer tokens. Both reach the booking, pickup, manifest, ETA and incident services. MySQL records business state. The [data model](DATA-MODEL.md) describes the physical schema.

```mermaid
flowchart LR
    Browser --> Nginx --> Portals[Public / Customer / Operator / Admin]
    Client[API client] --> Nginx --> API[Sanctum REST API]
    Portals --> Domain[Laravel domain services]
    API --> Domain
    Domain --> DB[(MySQL)]
    Domain --> Queue[(Redis)]
    Queue --> Worker[Application and telemetry workers]
    Scheduler --> Domain
    Worker --> Soketi --> Browser
    Domain --> PayG
    Domain --> waG
    PayG --> Callbacks[Internal callbacks]
    waG --> Callbacks --> Domain
```

Portal-specific controllers and routes live in [app/Modules](../app/Modules). Shared services own booking rules, route selection, settlement, tracking and document handling. The [Compose definition](../compose.yaml) also provides an optional Cloudflare Tunnel for ingress.

## Security and privacy

| Actor | Data boundary and permitted actions |
|---|---|
| Public visitor | Waybill lookup returns a redacted view. Public tracking omits private pickup directions and private event pins. Signed delivery-preference links are scoped to the booking. |
| Customer | Verified account required on protected customer routes. Ownership limits invoice, tracking, documents, claims and proof-of-delivery access. |
| Country Operator | Country profile and operator access controls scope booking, manifest, pickup and incident handling. The [country-operator migration](../database/migrations/2026_11_26_000001_unify_country_operators_and_preserve_history_on_delete.php) moved legacy Hub Operator references to Country Operators; onboarding no longer provisions an independent Hub Officer account. |
| Admin | Admin guard and permissions control governance, finance, reports and settings. The production integration editor requires an eligible active Super Admin and explicit configuration. |
| Internal service | PayG and waG callbacks have service-specific middleware. Browser sessions and API bearer tokens use separate entry points. |

State-changing web forms use session and CSRF middleware. Server-side authorization and validation apply to submitted records. API clients must handle both forbidden actions and hidden out-of-scope resources. See [portal route registration](../routes/web.php), [API routes](../routes/api.php) and [internal service routes](../routes/internal.php).

### Request and storage controls

Login checks the stored password hash. The shipment list scopes records to the caller before applying validated filters and pagination. Sort choices map to predefined query expressions. Booking updates accept validated fields, and the booking model declares its mass-assignable attributes. Standard Blade interpolation escapes output; browser responses also carry a content security policy and framing restrictions. These controls supplement record-level checks such as refusing access to another customer’s shipment. [Authentication](../app/Modules/Api/Controllers/AuthController.php) · [Shipment filters](../app/Modules/Shared/Services/ShipmentFilters.php) · [Response headers](../app/Modules/Shared/Middleware/ApplySecurityHeaders.php)

## Integrations

| Component | Exchange and failure boundary |
|---|---|
| MapLibre GL JS and map sources | Render permitted hub and event coordinates. Public and private clients receive different location detail. Attribution follows the selected map source. |
| ArcGIS and optional Nominatim | Resolve address searches. A missing candidate requires the user to refine the address or select the location. |
| OpenWeather | Provides forecast context for the departure hub. A schedule revision changes ETA after operator confirmation. |
| PayG | A Go service matches QRIS notifications and calls Laravel for reconciliation. Laravel records the invoice, transaction and escrow movements. |
| waG and mail | Dispatch messages via configured transports. Gateway acceptance and delivery to a recipient are separate events. |
| Gemini and compatible AI endpoints | Laravel selects configured providers for supported assistance features. Enablement and per-release evidence are documented separately. |

See [configuration](operations/CONFIGURATION.md), [technology](TECHNOLOGY.md) and [verification](VERIFICATION.md) for setup, provider identities and the extent of testing.
