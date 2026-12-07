# Environment and service configuration

Start with the [tracked environment template](../../.env.example) and [local setup](../../README.md#run-locally). Use separate databases, Compose projects, service volumes and identities for development and production. Keep actual keys, device sessions, backup locations and approved recipients in the private operations environment.

## Core services

Set the four portal URLs and matching Nginx hostnames. Configure trusted proxies for the actual ingress. Production expects HTTPS, secure cookies and a host-only session domain. Keep the operator access policy aligned with network ingress. The PHP service uses MySQL through the Compose service name. Redis backs production queues. Run both application and telemetry workers, the scheduler and the Soketi broadcaster. Match Pusher-protocol credentials between backend and broadcaster. Provision a private signing secret for Soketi before deploying. The release check rejects the development template value.

## Local tests

Use an isolated local MySQL instance. The [PHPUnit profile](../../phpunit.xml) expects the database `FastCargo_test` and its fixture user. On a disposable development Compose stack initialized with the template's user, connect interactively with `docker compose exec mysql mysql -u root -p` and provision access once:

```sql
CREATE DATABASE IF NOT EXISTS FastCargo_test;
GRANT ALL ON FastCargo_test.* TO 'fastcargo'@'%';
```

For a fresh development checkout, create a dedicated `.env.testing` with `APP_ENV=testing` and `OPERATOR_IP_WHITELIST_ENABLED=false` for the isolated suite. Supply synthetic account settings through PHPUnit and retain test-profile defaults for the payment and AI fixtures. Run the suite from the PHP container after building frontend assets. The CI job provisions its own disposable MySQL service.

## Isolated simulation

Use `APP_ENV=simulation` with a dedicated `FastCargo_simulation` database and Compose project. Use a sync queue or the isolated database queue and log or array mail. Disable WhatsApp, payments, AI and CLI payment helpers. Validate the profile with `php scripts/release/release-preflight.php simulation PATH_TO_PRIVATE_ENV`. Set `TELEMETRY_SIMULATION_ARRIVALS=true` only when intentionally simulating arrivals. Provision a separate database when switching from an older profile.

## Optional integrations

| Service | Configuration and operating check |
|---|---|
| PayG | Configure the approved merchant QR, callback URL and shared signing secret. Start the PayG service, compare the displayed merchant with the authorized merchant, and reconcile a controlled payment against its invoice before expanding access. |
| WhatsApp | The bundled Go service supports Cloud API and a paired device transport. The integrated FastCargo release preflight currently requires `WAG_WHATSAPP_MODE=whatsmeow` when enabled. Preserve the session volume and match the callback configuration at both ends. Check process health, device readiness and recipient delivery independently. [Gateway configuration](../../services/waG/internal/config/config.go) · [Release preflight](../../scripts/release/release-preflight.php) |
| Email | Choose log for local work, or configure SMTP or a verified Resend sending identity. Use an authorized inbox to check signed links and attachments. |
| AI | Configure the primary provider and optional fallback independently. Verify each using its configured model before allowing traffic. The gateway’s own AI settings are separate from Laravel’s settings. |
| Geocoding and weather | Set the ArcGIS token when stored geocoding requires it. Configure the optional Nominatim fallback. OpenWeather departure forecasts require a backend key. The operator reviews weather context before revising a schedule. |
| Object storage | Use private local storage or configure the S3 disk, bucket, region and runtime credentials. Test file permissions and authorized reads of uploaded proof. |
| Tunnel | Configure the tunnel identity privately and enable the tunnel profile only on a deployment using that ingress. |

## Applying a change

PayG uses its own persisted payment state, and waG keeps its own SQLite session and delivery state. Their service volumes are separate from the primary MySQL backup.

Use environment values to initialize the application and Go services. In the eligible Super Admin editor, saved AI, QRIS and mail values can override Laravel settings when `ADMIN_SETTINGS_EDITABLE` is enabled. PayG daemon callback signing continues to use its environment secret. In production, configure pilot allowlists for integrations that require them.

Validate the environment with `php scripts/release/release-preflight.php production .env`. Add `--tunnel` when using that profile. Recreate services that read process environment at startup, rebuild the Laravel configuration cache and restart long-lived workers. Record the release revision and redacted readiness results. [Release and recovery](RELEASE.md)
