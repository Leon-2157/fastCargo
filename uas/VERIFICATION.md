# Local verification

## Earlier checkpoint results

Run from the repository root with the Compose stack available. PHPUnit uses the isolated `FastCargo_test` MySQL database.

```sh
docker compose exec -T php php artisan route:list --path=api --except-vendor
docker compose exec -T php php artisan test tests/Feature/Api
docker compose exec -T php php artisan test --filter 'FastCargoApiTest|ArcgisGeocodingTest|OperatorSecurityAndBulkOpsTest|AuthDirectLoginAndPasswordRecoveryTest|CountryHierarchyAndIsolationTest|AdminGovernanceSettingsAndFinanceAuditTest|CustomerWalletPromoAndClaimsAuditTest|DomainProxyReadinessTest|MapsGeofenceGazetteerAndTariffTest|DispatchLifecycleAndOperatorAccountsTest|MultiLegHourglassEscrowTest|LocaleSwitchingCoverageTest|DirectQrisWebhookIntegrationTest|Phase2WaGatewayTest|Stage4GovernanceAiSecurityTest'
npm run build
```

| Check | Local result |
|---|---|
| Route inventory | 18 required public API route entries, one ETA correction route and three internal callback routes |
| PHPUnit | 98 tests passed with 11,800 assertions |
| Postman | Collection imported through the Postman SDK. Newman sent all 29 requests to local HTTP with synthetic users and passed all 29 response assertions. Settlement used the FastCargo payment matcher between folders |
| Map and portals | Headless Chrome rendered private tracking at desktop and mobile widths, opened the saved event's popup, found the attribution control and verified that public tracking hid the private event pin. Updating the manifest from the Operator portal preserved the original ETA returned by the API and increased the Admin delayed KPI by one |
| Geocoding | ArcGIS HTTP fixtures covered a normal candidate, empty candidates and HTTP 503. The integration test also covers address discovery for operator onboarding |
| Frontend assets | Vite production build completed. Vite reported chunks above its default size warning threshold |

The automated suite covers authentication and VPN checks, scoped reads and writes, booking ownership and audit, settlement and tracking, ETA threshold boundaries, incident handling, portal behavior, carrier filtering, and the existing PayG and WhatsApp callback tests. For manual reproduction, follow the [API and schedule demo](API.md). Use a private Postman environment and a disposable local database.

Live deployment, public repository publication, and acceptance of MapLibre in place of the explicitly requested Leaflet remain submission items. The planned departure appears in manifest schedules. The shipment model has no separate planned-departure field for bookings without a scheduled manifest.

## Departure, pickup instructions and weather verification, 28 November 2026

```sh
docker compose exec -T php php artisan test --filter 'FastCargoApiTest|ArcgisGeocodingTest|DepartureForecastTest|WizardGeocodingTrackingAiTest|DispatchLifecycleAndOperatorAccountsTest'
npm run build
```

18 tests passed with 416 assertions. The API and wizard saved separate pickup instructions. Dispatch regression covered first-mile pickup and the first inter-hub departure. The operator manifest response rendered the forecast fixture. Provider tests covered an unmatched schedule, missing credentials, HTTP 503 and reuse of cached data. A separate local backend smoke check with Jakarta hub coordinates returned a real OpenWeather forecast for 29 November 2026 at 09:00 UTC. The frontend built successfully with a bundle-size warning. The Postman JSON and embedded request bodies parsed successfully. This run used PHPUnit for request execution.


## Release candidate rehearsal, 30 November 2026

| Check | Result in isolation |
|---|---|
| Laravel, PHP 8.4.27 and MySQL 8.0.46 | **264 tests, 14,160 assertions passed**. Fresh test and UAS databases were migrated. The production reference seeder created zero users on a fresh schema. The documented UAS command settled its synthetic invoice. Storage was read and written by the PHP service account. |
| Production settings | Separate request test checks environment precedence, rejects legacy secret editing/reveal, and verifies that the Admin page exposes status in place of secret fields. |
| Vite and Compose | Node 22.23.1 built to a temporary directory. The validator saw 2 Vite entries and 32 files and rejected a deliberately missing asset. The existing large globe chunk warning remains. Compose parsed the dotenv template in quiet mode. |
| Go 1.26.10 | `go test -count=1 ./...` passed in both PayG and waG. waG stored and reloaded a synthetic device record without opening a WhatsApp session. |
| Newman | **70 requests, 101 assertions passed** across the full collection. State was set between the booking/settlement and schedule stages using temporary fixture data. No Postman token or account secret belongs in the repository. |
| Browser and ePOD | Chrome exercised public EN/ID, Admin health, actual Operator form/canvas submission and Customer mobile delivered tracking. The Customer retrieved the authorized PNG. PHP `www-data` read the stored private bytes and found one ePOD and one delivery event. |
| Scheduler, queues and WebSocket | A real scheduler tick and Redis default worker produced fresh heartbeats. The telemetry queue worker delivered a fixture event over a signed private Soketi channel. The Laravel suite separately asserted channel authorization by role. |
| Preflight, backup and restore | Minimal production and explicit UAS fixtures passed. Active integrations with missing credentials were rejected. The release order fixture verified backup before drain, second backup before migration, and tunnel after application checks. A MySQL backup of a populated legacy schema restored to a different sandbox server and upgraded without overwriting historical refund data. |
| Release style gates | Pint found 12 existing out-of-scope files in the CI-wide run and 11 in the deploy gate subset. The release gate remains blocked. Applying the CI script’s 300-line condition to the full worktree relative to HEAD flags 49 paths. The actual workflow will use its selected diff base. `git diff --check` passed. |

Local integration results cover merchant provenance and concurrent callbacks, waG acknowledgements and readiness, the real Resend SDK with a mocked HTTP transport and actual email retry, and both AI protocols with fixture data. Direct VPS acceptance remains open for GoPay settlement, WhatsApp receipt, Resend inbox delivery, separate provider calls, ingress and PHP storage permissions.

See [the release and recovery checklist](RELEASE.md) and [the requirements matrix and staged demo](DEMO.md).

### Source identification

The tested worktree was based on `ae0e1d804a4767ea46ebff5fe09dda612e4f5c12` on `feat/frontend-globe-overhaul`. It had 596 modified, deleted or untracked paths. The SHA-256 of the 826-file content manifest is `b1aff2cd4cce7f80f41a22a4dcd8d6f1b4a10032d26d8e041fda380f52d53d23`. The source inventory covers tracked and unignored untracked files, omitting the real dotenv and the two mutable evidence documents. Deleted paths remain in the status snapshot. The private local runner saved the manifest, status, diff summary and test logs under `/tmp/fastcargo-t1113`.

The UAS package, Postman collection and Indonesian JSON catalog need to be included in the release commit. The release workflow and VPS can verify a commit only after it exists on the chosen branch. The runtime rehearsal used the worktree above.
