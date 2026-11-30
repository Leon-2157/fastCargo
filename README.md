# FastCargo

FastCargo is an ASEAN cross-border multi-modal freight and logistics platform designed to coordinate ocean, air, and overland cargo operations across a regional Hub-and-Spoke network.

## Core Capabilities

- **EXPRESS & REGULAR Multi-Leg Booking**: Address-pin pickup and delivery quoting with automated regional Hub-and-Spoke routing across ocean, air, and overland corridors.
- **Automated Customs Pre-Clearance**: HS code classification and Green, Yellow, and Red channel assessment for cross-border consignments.
- **Milestone-Protected Escrow Settlement**: Three-stage freight escrow releasing funds progressively across terminal arrival (30%), transit departure (40%), and verified electronic Proof of Delivery (30%).
- **Real-Time Corridor Tracking & Telemetry**: Live shipment milestone progression, interactive multi-leg route mapping, and automated customer notifications.
- **Hierarchical Network Operations**: Coordinated execution between National Operators, Hub Officers, cargo manifests, ISO container sealing, incident escalation, and digital delivery confirmation (ePOD).

## Portals

- **Public Portal**: Instant waybill tracking, service overview, and regional operator applications.
- **Customer Portal**: Address-pin booking wizard, invoice checkout, and door-to-door shipment tracking.
- **Operator Portal**: National network oversight for Country Operators and terminal manifest, dispatch, handover, and ePOD capture for Hub Officers.
- **Administration Portal**: Network governance, hub and operator approvals, escrow ledger oversight, and platform configuration.

## Local operator profile recovery

If the seeded `operator@fastcargo.com` account reaches recovery codes but receives HTTP 403 on the dashboard, check its `ops_operator_profiles` row. To restore a missing Jakarta profile for the existing account, run:

```sh
podman exec fastcargo_php_1 php artisan db:seed --class=HeadOperatorProfileSeeder
```

Verify the account has one profile with scope `HUB_OPERATOR` and hub `IDJKT`, then sign in with its registered authenticator.

## License

Proprietary. Copyright FastCargo Enterprise. All rights reserved.

## CargoTrace REST API and local demo

Use the Compose MySQL and PHP services. Install the locked Composer dependencies and run the migrations on the local development database. Seed only a disposable local database when demo accounts and reference data are needed.

```sh
docker compose exec -T php composer install
docker compose exec -T php php artisan migrate
docker compose exec -T php php artisan db:seed
npm run build
docker compose exec -T php php artisan route:list --path=api --except-vendor
docker compose exec -T php php artisan test tests/Feature/Api
```

The suite uses the isolated `FastCargo_test` database configured in `phpunit.xml`. The existing Nginx listener normally exposes the API at `http://127.0.0.1:8080/api`.

- [Postman collection](postman/FastCargo.postman_collection.json)
- [API contract and demo](uas/API.md)
- [Architecture, data dictionary, and constraints](uas/ARCHITECTURE.md)

For an approved deployment, use the existing `deploy.sh` workflow and apply the database migrations with production configuration. The demo accounts and the local payment simulator are for isolated development. Supply deployment credentials through the environment. See [verification evidence](uas/VERIFICATION.md) for the local checks and remaining submission items.

ArcGIS address search helps customers place pickup and delivery pins. FastCargo uses those coordinates to identify serving hubs and check service coverage. Gate numbers and collection instructions travel separately with the private booking.

Set the backend variable `OPENWEATHER_API_KEY` to enable departure forecasts on the Operator manifest detail screen. The forecast uses the origin hub coordinates and the nearest three-hour forecast within 90 minutes of scheduled departure, for upcoming departures within five days. Operators use conditions, wind and precipitation probability to decide whether to verify a disruption and adjust the schedule. Forecasts are cached per location for ten minutes. ETA recalculation follows a confirmed schedule change. [OpenWeather forecast data](https://openweathermap.org/api/forecast5)

## Release and pilot verification

The CargoTrace demo uses an isolated environment and synthetic records. See the [requirements matrix and demo sequence](uas/DEMO.md) and the [local verification evidence](uas/VERIFICATION.md).

Prepare the private server environment before running the release preflight. For the optional pilot, define approved accounts, inboxes and international phone numbers. Set the PayG shared secret and merchant QR, the waG credentials and HTTPS callback, the Resend API key and sending identity, and each enabled AI provider's endpoint and key in the server environment. The Admin portal displays configuration and probe status. See the [configuration inventory and cutover order](uas/CONFIGURATION.md).

Select a verified commit through the release workflow. Follow the [release, smoke, and database recovery procedure](uas/RELEASE.md) and capture direct acceptance evidence with team accounts. Run the synthetic UAS demo on a separate database and service volumes.
