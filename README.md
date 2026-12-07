# FastCargo

FastCargo gives shippers and logistics operators a shared record of freight moving across ASEAN hubs by road, sea and air. A booking ties together its route, planned and actual departure, tracking history, changes to the arrival estimate, and signed proof of delivery. Customers can see progress while operators investigate delays and incidents on the affected leg.

[Open FastCargo](https://leonproject.my.id) · [Request portal access through the maintainer](https://github.com/Leon-2157) · [Development history](https://github.com/Leon-2157/fastCargo/commits)

| Portal | What you can do |
|---|---|
| [Public](docs/portals/PUBLIC.md) | Track a waybill, estimate a rate and apply to operate in the network. |
| [Customer](docs/portals/CUSTOMER.md) | Book freight, prepare cargo for pickup and follow a shipment through delivery. |
| [Operator](docs/portals/OPERATOR.md) | Assign legs to manifests, record handovers and review exceptions within an assigned country or hub. |
| [Admin](docs/portals/ADMIN.md) | Govern the network, review incidents and financial records, and monitor operational metrics. |

## Interface preview

![FastCargo public 3D globe landing portal](docs/dokumentasi/public/01-landing-globe.png)

| Customer booking & live corridor | Operator cross-border telemetry & ePOD | Admin escrow & audit cockpit |
| :---: | :---: | :---: |
| ![Customer booking wizard](docs/dokumentasi/customer/03-wizard-rute-id-sg.png) | ![Operator ePOD terminal](docs/dokumentasi/operator-sg/03-terminal-epod-sg.png) | ![Admin escrow ledger](docs/dokumentasi/admin/05-keuangan-escrow-dan-faktur.png) |

Browse all 32 desktop and mobile screenshots across the end-to-end Jakarta (`IDJKT`) → Singapore (`SGSIN`) flow in the [visual documentation gallery](docs/dokumentasi/README.md).

## Run locally

Use Git, Docker Compose and Node.js 24 with npm. Add `fastcargo.local`, `customer.fastcargo.local`, `operator.fastcargo.local` and `admin.fastcargo.local` to your local hosts file at `127.0.0.1`. From a fresh checkout, initialize a dedicated development environment.

```sh
cp .env.example .env
docker compose up -d mysql redis
docker compose run --rm --build php composer install
docker compose run --rm php php artisan key:generate
docker compose run --rm php php artisan migrate --seed
npm ci
npm run build
docker compose up -d --build php soketi nginx worker worker_telemetry scheduler
```

Open [the local landing page](http://fastcargo.local:8080). The local seed creates synthetic records. For production releases the reference-data seeder provisions the network separately from user accounts. Environment settings, optional services and test database setup are in [Configuration](docs/operations/CONFIGURATION.md).

After provisioning the isolated test database and test profile, run `docker compose exec php php artisan test --compact`. See [verification results and CI](docs/VERIFICATION.md) and the [release and recovery procedure](docs/operations/RELEASE.md).

## Technical documentation

- [Shipment lifecycle](docs/SHIPMENT-LIFECYCLE.md) covers pickup, dispatch, arrival estimates and delivery.
- [Architecture and permissions](docs/ARCHITECTURE.md) describes the Laravel portals, MySQL storage, background workers and service boundaries.
- [Physical data model](docs/DATA-MODEL.md) includes the editable ERD, full schema and field dictionary.
- [REST API](docs/API.md) includes authenticated examples and the [Postman collection](postman/FastCargo.postman_collection.json).
- [Technology inventory](docs/TECHNOLOGY.md) records the stack, dependencies and AI tooling. [Attributions](docs/ATTRIBUTIONS.md) credits external material.

## Scope and development priorities

Route plans and last-known observations can be available at different times. The portals expose missing schedules and show location data according to the viewer’s permissions. Priorities for further verification include provider delivery receipts, device-level telemetry and recovery exercises against a specific release. See [verification scope](docs/VERIFICATION.md).

## License

Proprietary. Copyright FastCargo Enterprise. All rights reserved.
