# Verification evidence

**Reference revision** [7fd7b701db9439b3599aa9c9cdb6e841e0c3f928](https://github.com/Leon-2157/fastCargo/commit/7fd7b701db9439b3599aa9c9cdb6e841e0c3f928). The [FastCargo Quality Gate](https://github.com/Leon-2157/fastCargo/actions/runs/46482272318) completed successfully for this revision. [Workflow history](https://github.com/Leon-2157/fastCargo/actions/workflows/ci.yml)

| Check | Command or evidence | Scope |
|---|---|---|
| Asset build and JavaScript | `npm ci`, `npm run build`, build-file verification and syntax checks | The CI job compiled the frontend and checked the expected entry files. |
| Laravel | `php artisan test --compact` | The job ran style checks and the suite against MySQL 8. A separate local reproduction on 1 December 2026 passed 265 tests with 14,183 assertions using an isolated MySQL 8 database, the reference source archive and a test-specific environment. Coverage includes invalid login, ownership isolation, booking validation, tracking, invalid operations, ETA boundaries and incident handling. |
| PayG and waG | `go test ./...` from each service | Both service test steps passed. Live settlement and receipt on a recipient’s device require separate release evidence. |
| API collection | [Postman collection](../postman/FastCargo.postman_collection.json) | Executable scenarios include authentication, booking, pickup, tracking, exceptions and unauthorized access. Postman execution is separate from the reference CI job. |
| Physical schema | A fresh MySQL 8 migration in a local disposable instance | Schema metadata provided the tables, columns, indexes and foreign keys in the [physical dictionary](DATA-MODEL.md). |

To repeat the application tests, follow [test database setup](operations/CONFIGURATION.md#local-tests). A focused run is `docker compose exec php php artisan test tests/Feature/Api`. For release smoke checks, confirm customer ownership, operator scope, delivery evidence retrieval and queue activity using authorized test accounts.

## Local working-tree verification

On 1 December 2026 the simulation-profile and gateway cleanup passed 263 existing Laravel tests with 14,181 assertions on an isolated MySQL 8.0.46 instance. The new Soketi release-preflight regression test passed separately with six assertions. Both Go service suites and nine JavaScript map tests passed. The rebuilt Vite manifest validated two entry points and 32 output files. These results cover local execution. The reference CI run above identifies the earlier published revision.

## Deployment observation

On 1 December 2026 the public landing URL returned HTTP 200. The deployment checkout identified itself as `e0c1315` at inspection. The CI result above belongs to the documented source revision. Health at the public landing page alone establishes neither authenticated portal behavior nor live delivery through optional providers. [Release checks](operations/RELEASE.md)
