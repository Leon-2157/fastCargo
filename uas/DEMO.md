# CargoTrace UAS demo and requirements

Based on the 25-slide **CargoTrace Final Project Brief** for Web Programming 2. The assignment-specific route, threshold, primary exception and KPI still require instructor confirmation. The fixture below uses an illustrative Jakarta–Singapore SEA shipment, illustrative 6/24-hour severity boundaries, and a weather exception. The brief names Leaflet and OpenStreetMap. The project uses MapLibre and can display an attributed OpenStreetMap basemap. Confirm this choice with the instructor before submission.

| Brief slides | Evidence in the application | API and automated evidence |
|---|---|---|
| 5, 13, 16 · Role boundaries | Admin users, carrier/location management and audit, scoped Operator operations, and Customer's booking, tracking and inbox | Sanctum `/api/login`, `/api/user`, `/api/logout`. `FastCargoApiTest`, `OperatorSecurityAndBulkOpsTest`, `CountryHierarchyAndIsolationTest` |
| 6 · Shipment lifecycle and data | Booking wizard, Operator booking and manifest schedule, pickup inspection, dispatch and ePOD | `POST /api/shipments`, details, readiness, pickup and tracking. `ShipmentPickupTest`, `FastCargoApiTest`, `DispatchLifecycleAndOperatorAccountsTest`, `PayGEscrowAndEpodTest` |
| 7 · Historical event provenance | Customer tracking timeline and markers, Operator booking, public tracking with redacted pins | `GET/POST /api/shipments/{id}/tracking`. `TrackingProvenanceTest`, `WizardGeocodingTrackingAiTest` |
| 8 · ETA/delay and exception lifecycle | Operator ETA check and review, manifest, Admin exception review and Customer timeline | Shipment ETA correction and exception API. `ShipmentEtaCheckTest`, `FastCargoApiTest`. Demonstrate baseline ETA, corrected ETA, reason and status on the same shipment |
| 9 · Map and external API | Customer tracking map with attribution and historical event popup, ArcGIS address picker, OpenWeather near departure | `ArcgisGeocodingTest`, `DepartureForecastTest`, `CockpitMapsTest`. Provider absence, error and empty data have fixture coverage |
| 10 · Dashboard, filter and audit | Admin executive reports, shipment filters and audit trail, plus Customer in-app notifications and shipment history | `GET /api/shipments` filters, sort and page size. `FastCargoApiTest`, `ShipmentEtaCheckTest`, `AdminGovernanceSettingsAndFinanceAuditTest` |
| 11, 14–16 · Data and architecture | Migrations, Eloquent relationships, service layer and web/API route sources | [Architecture and ERD](ARCHITECTURE.md), [API contract](API.md) and automated Feature suite |
| 18, 22–24 · Artifacts and acceptance | English README, template, seeders, demos and runbook | [Postman collection](../postman/FastCargo.postman_collection.json), [verification log](VERIFICATION.md), [release and recovery](RELEASE.md). Live instance and public repo are owner deliverables |

## Isolated demonstration

1. Use a disposable Compose project and separate data volumes. Set `APP_ENV=uas`, `DB_DATABASE=FastCargo_uas`, `QUEUE_CONNECTION=sync` or `database`, `MAIL_MAILER=log`, and explicitly disable PayG, waG, AI and CLI payment helpers. Use fixture accounts. For the sync queue profile, start only the core Nginx, PHP, MySQL, Redis and Soketi services. Run `php artisan migrate` and `php artisan db:seed` in the isolated PHP container to prepare fixture accounts. Prepare the synthetic settlement below after creating the demo shipment. Run `php scripts/release-preflight.php uas <private-fixture-file>`. Use a separate project with non-conflicting port bindings when another stack is running.
2. Sign in as the demo Operator. Create a shipment for Customer A and select a carrier, two hubs, pack details and cargo weight. Show `CREATED`/draft and `BOOKED` as represented by FastCargo. Plan the inter-hub leg with a manifest and show expected departure/arrival in detail and API. For the operational segment, use a fixture that was settled inside the sandbox.
3. Customer A confirms packing readiness. The authorized origin Operator records physical pickup acceptance. Compare the actor and timestamps with the API. Start first-mile dispatch, then record the operator-authorized hub arrival and seal/handover as applicable. Telemetry frames and refresh alone cannot complete an arrival in production.
4. Use the planned manifest to show the linehaul moving into transit. Apply an illustrative ETA correction with a reason and create a WEATHER_DELAY exception. Move it through OPEN, INVESTIGATING and RESOLVED with the authorized account. Compare delay band, filtered shipment list, audit trail, dashboard counts and the in-app notice. Show the weather panel with a fixed fixture and its unavailable state.
5. At destination, record arrival with the assigned Operator and submit ePOD with fixture GPS, recipient and drawn signature. Open the delivered shipment in Customer A's portal, compare the final timeline and last hub marker, and show that Customer B cannot open the private record. Recompute KPI denominators from the fixture dataset.
6. Show the corresponding request and response in Postman. Use the local collection and private environment from [API contract and rehearsal](API.md). Be ready to explain lifecycle validation, which user can change ETA, how the original ETA is preserved and why the public timeline omits residential pins.

The instructor still needs to confirm the assigned group parameters, MapLibre acceptance, and any required demo format. Keep demo credentials and evidence containing customer data private until the owner reviews submission material.


### Prepare the synthetic settlement

After creating the booking, copy its UUID from the authenticated API response. In the disposable UAS Compose project, run the command below with that fixture UUID. It uses the application settlement service and requires the UAS environment, database and disabled PayG. The checkout integration stays disabled throughout the demo.

```sh
docker compose exec -T -e UAS_FIXTURE_SHIPMENT_ID='<fixture-uuid>' php php artisan tinker --execute='
    abort_unless(app()->environment("uas") && config("database.default") === "mysql"
        && config("database.connections.mysql.database") === "FastCargo_uas" && !config("payg.enabled"), 403);
    $invoice = App\Modules\Shared\Models\AdmInvoice::whereCargoBookingId(getenv("UAS_FIXTURE_SHIPMENT_ID"))->sole();
    $tx = App\Modules\Shared\Models\PaymentTransaction::firstOrCreate(
        ["transaction_ref" => "UAS-FIXTURE-".$invoice->id],
        ["invoice_id" => $invoice->id, "payer_user_id" => $invoice->user_id, "payment_gateway" => "FIXTURE",
         "payment_channel" => "UAS", "amount" => $invoice->total_invoice_amount, "payment_status" => "PENDING"]
    );
    $settlement = app(App\Modules\Shared\Services\PayGPaymentGatewayService::class)->processSettlement($tx->transaction_ref);
    abort_unless($settlement["success"], 422);
    echo $invoice->fresh()->payment_status.PHP_EOL;
'
```

The expected result is `PAID_SETTLED`. Use the QRIS callback Postman folder only in a separate test profile with a private fixture secret.
