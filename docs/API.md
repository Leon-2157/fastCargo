# REST API

Base path: `/api` on the application host. Send `Accept: application/json`. For protected requests send `Authorization: Bearer <token>`. Keep tokens and accounts in a private client environment. [Import the Postman collection](../postman/FastCargo.postman_collection.json).

## Representative requests

1. Authenticate with `POST /api/login` and a JSON object such as `{"portal":"customer","login":"shipper@example.test","password":"<account-password>"}`. A successful response includes `data.token`. Revoke the current token with `POST /api/logout`.
2. Read a filtered page using `GET /api/shipments?status=IN_TRANSIT&page=1&per_page=20`. Retrieve a specific shipment with `GET /api/shipments/{id}`. A representative detail fragment is `{"data":{"carrier_name":null,"original_eta_at":null,"current_eta_at":null}}`. Missing estimates remain unknown.
3. Request another customer's shipment using a customer token. Expect HTTP 404. A request to the protected list without a bearer token returns HTTP 401. Use the collection's ownership and permission cases to exercise denial paths.

## Exercising the collection

Use an isolated development database and verified synthetic accounts. Define `base_url` without a trailing slash. Set private customer, second-customer, scoped operator and admin login variables in Postman. Choose unique carrier and location codes. Run Authentication, Master data and Book before settlement first. Supply an eligible paid fixture before running operations that require settlement. Provide the fixture IDs requested by each folder and finish with Logout.

## Endpoints

| Endpoint | Behavior |
|---|---|
| POST /api/register | Customer registration and email verification |
| POST /api/login | Set `portal` to `customer`, `operator`, or `admin` and send `login` and `password` |
| POST /api/logout, GET /api/user | Revoke the active bearer or retrieve its profile |
| GET, POST /api/shipments | Scope-filtered list or Operator booking for a verified Customer |
| GET, PUT, PATCH, DELETE /api/shipments/{id} | Scoped detail, Operator edits to recipient or carrier before processing, or Customer cancellation before payment and processing |
| GET, POST /api/shipments/{id}/tracking | Scoped timeline or paid operational milestone. The current shipment status must be preserved |
| POST /api/shipments/{id}/ready-for-pickup | Owner confirms readiness for a new pickup cycle |
| POST /api/shipments/{id}/pickup | Assigned first-mile Operator or origin Country Operator records packing inspection |
| PATCH /api/shipments/{id}/eta | Scoped Operator correction. Send `eta` as ISO 8601 with seconds and an offset or `null`, plus a reason |
| GET, POST /api/carriers | Authenticated read and Admin creation |
| GET, POST /api/locations | Serviceable hubs for Customer and Operator, plus Admin governance records and creation |
| GET, POST /api/shipments/{id}/exceptions | Scoped listing or paid shipment incident filing by Operator |
| PATCH /api/exceptions/{id} | Admin adjudication or scoped Operator handling |

Bearer credentials expire after 24 hours. Operator requests follow the existing VPN/IP and country profile rules. Errors carry `message` and validation errors carry `errors`. HTTP 401 indicates absent or invalid credentials, 403 denies an operation, 404 hides out-of-scope records, and 422 reports input or lifecycle violations.

Operator handling accepts `handling_status` and advances OPEN to INVESTIGATING to RESOLVED. Admin adjudication accepts `approval_status` with APPROVED_BY_ADMIN or REJECTED. Incident creation accepts `severity` with LOW, MEDIUM, or HIGH. Existing Weather Hold and Damage Claim cases can freeze operational execution. Weather Delay and Damaged record the incident while an actual schedule or route change determines the ETA impact.

Shipment list parameters include `tracking_number`, `status`, `carrier_id`, `origin`, `destination`, `date_from`, `date_to`, `sla_breached`, `delayed`, `needs_eta_check`, `sort`, `page`, and `per_page`. Dates use YYYY-MM-DD and match the booking creation date. Boolean query values use 0 or 1. Sorting supports `newest`, `oldest`, `tracking_number`, and `eta`. Pages default to 20 with a maximum of 100. Delay requires both an original and current ETA. Both `delayed=1` and `delayed=0` exclude shipments without both estimates. SLA breach continues to match stored leg-level breaches.

## Shipment schedule and actual times

Shipment creation accepts optional `pickup_instructions` (500 characters). The private shipment detail returns them alongside the pickup address. The fields below are returned in `data` for shipment detail, creation and edit. Private tracking groups pickup, departure and arrival fields under `pickup`, `departure` and `arrival` respectively. Carrier fields remain at the tracking response root, and `data` still contains the tracking events. Timestamps are nullable ISO 8601 strings with a zone. The portal displays times in the viewer's timezone.

| Field | Meaning |
|---|---|
| `local_only` | The origin and destination share a hub and the shipment has no inter-hub leg. Departure schedule and actual inter-hub departure are then null. |
| `original_expected_departure_at` | First plan captured for the first inter-hub leg. It survives edits and removal from the manifest. Existing shipments without a captured first plan return null. |
| `expected_departure_at` | Current confirmed plan for the first inter-hub leg. Allocation to an open manifest confirms it. The Operator can revise it while the manifest is open. Removing the leg clears its current plan. |
| `departure_schedule_source` | `manifest` for a saved leg schedule, `legacy_manifest` for the schedule read from a linked legacy manifest, or null when the departure schedule is unavailable. For legacy reads, `scheduled_etd` takes precedence over `departure_eta`. |
| `scheduled_linehaul_arrival_at` | Scheduled arrival of that same inter-hub leg, from the saved plan or linked legacy manifest. |
| `actual_departure_at` | Recorded dispatch of the first inter-hub leg. It stays null until dispatch. |
| `pickup_cycle`, `pickup_status` | Monotonic readiness cycle starting at zero. Status is `IN_PREPARATION`, `READY_FOR_PICKUP`, `PICKED_UP`, or null when this workflow does not apply, such as an already-dispatched legacy booking. |
| `ready_for_pickup_at`, `actual_pickup_at` | Readiness in the current cycle and verified handover. Rejection clears readiness. A recorded handover keeps both times, including after downstream dispatch. Old shipments without a recorded handover return null for the actual pickup. |
| `pickup_dispatched_at` | Recorded first-mile dispatch, when available. The timeline may already show this operational event. |
| `original_eta_at`, `current_eta_at` | Initial and current whole-shipment arrival estimates. `original_eta_at` is the delay baseline and survives manifest revisions. |
| `actual_arrival_at` | Delivery time confirmed by electronic proof of delivery. |
| `carrier_id`, `carrier_name` | Carrier assigned to the shipment, or null when unassigned. |

For a shipment awaiting its first schedule, the portal displays “Schedule not available.” Allocation, schedule edits and removal are recorded with before and after times and the source manifest in the immutable audit trail. Sealing an older manifest also captures the available plan on its linked leg if it has yet to depart.

### Schedule example

Use a paid synthetic inter-hub booking and run the **Shipment schedule** requests individually in Postman. Open the Customer tracking page after each Operator action to compare it with the API. Keep the manifest open through the revision, then confirm pickup, finish the required handovers and seal it before recording departure.

| Operator action before reading | Example original plan | Example current plan | Example actual departure |
|---|---|---|---|
| None | null | null | null |
| Allocate to a manifest | `2026-12-02T03:00:00Z` | `2026-12-02T03:00:00Z` | null |
| Revise the manifest schedule | `2026-12-02T03:00:00Z` | `2026-12-03T03:00:00Z` | null |
| Record manifest departure | `2026-12-02T03:00:00Z` | `2026-12-03T03:00:00Z` | `2026-12-03T03:25:00Z` |

To exercise the delay filter, choose a revised plan that moves estimated delivery past the original date. Inspect the last-mile ETA and a saved historical pin in Customer tracking. Compare `GET /api/shipments?delayed=1` and the Admin shipment KPIs before and after. File a port congestion incident for the booking and advance it through investigation and resolution. See [shipment rules](SHIPMENT-LIFECYCLE.md#arrival-estimate-and-delay) for severity boundaries.

## Arrival estimate and ETA review

`original_eta_at` is the whole-shipment estimate calculated at booking. Schedule revisions, confirmed incidents, reroutes and manual corrections may change `current_eta_at`. The newest revision has `eta_source` (`booking`, `manifest`, `incident`, `reroute`, or `operator`), `eta_reason` and `eta_revised_at`. The revision timestamp remains null on legacy rows without recorded evidence of a revision. Audit entries preserve previous and new values.

The default positive delay bands are LOW through 21,600 seconds, MEDIUM from 21,601 through 86,400 seconds, and HIGH from 86,401 seconds. Arrival estimates equal to or earlier than the baseline produce zero delay and null severity. If either ETA is missing, `delay_seconds`, `delayed` and `delay_severity` are null. The Admin delay count and rate use comparable ETAs. The SLA filter and the notification threshold use separate rules.

`needs_eta_check=1` returns scoped active shipments whose current ETA is null and whose first inter-hub scheduled arrival is strictly earlier than the server clock. `needs_eta_check=0` returns the complement within the caller's scope. The scheduled time is the T01 leg snapshot or, for a linked legacy manifest without a captured departure plan, the manifest's `scheduled_eta` and then its `arrival_eta`. Later legs cannot create a second entry or substitute for a missing first schedule. Shipments without an inter-hub schedule and shipments in DRAFT, DELIVERED, CANCELLED, or FAILED do not enter the queue. Detail returns `data.needs_eta_check` and tracking returns `arrival.needs_eta_check`. The Operator's **ETA Check Needed** queue applies the same condition.

A scoped Operator may send `PATCH /api/shipments/{id}/eta` with an ISO 8601 timestamp in the future with seconds and an explicit offset, for example `{"eta":"2026-12-02T10:00:01+07:00","reason":"Hub confirmed the transfer window"}`. Use `eta: null` with a reason if no reliable estimate is available. Repeating the same ETA and reason from the same correction source retains the original revision time. An accepted estimate removes the shipment from the queue immediately. Only an actual comparison can make it count as delayed.

Run **ETA review** in Postman after **Authentication**. Set `eta_review_shipment_id` and `eta_review_tracking_number` to a synthetic scoped shipment whose first inter-hub schedule has passed, original ETA is present and current ETA is null. Set `corrected_eta` to a future timestamp later than the original ETA.

## Packing and pickup

The shipment owner sends `POST /api/shipments/{id}/ready-for-pickup` with `{"pickup_cycle": 0}` to open the first readiness cycle. Use the latest `pickup_cycle` in the response or detail when opening another cycle after rejection. Readiness can be declared while awaiting payment. The cargo remains at the declared origin.

The assigned first-mile Operator or origin Country Operator sends `POST /api/shipments/{id}/pickup` once payment is settled and the shipment can be processed. Send the active cycle and an outcome. For acceptance send `{"pickup_cycle": 2, "outcome": "accepted"}`. For rejection send `{"pickup_cycle": 1, "outcome": "rejected", "reason": "Secure the outer crate."}`. The reason must contain text and can be up to 500 characters.

Both actions return HTTP 200 with the current pickup snapshot in `data`. Example outcomes are shown below with the shipment ID omitted for brevity.

```json
{"data":{"cargo_status":"BOOKED","pickup_status":"IN_PREPARATION","pickup_cycle":1,"packing_rejection_reason":"Secure the outer crate.","ready_for_pickup_at":null,"actual_pickup_at":null,"pickup_dispatched_at":null}}
```

```json
{"data":{"cargo_status":"PICKED_UP","pickup_status":"PICKED_UP","pickup_cycle":2,"packing_rejection_reason":null,"ready_for_pickup_at":"2026-11-30T05:10:00.000000Z","actual_pickup_at":"2026-11-30T05:30:00.000000Z","pickup_dispatched_at":null}}
```

An identical readiness replay returns the existing cycle while that cycle remains ready or its handover is confirmed. An identical inspection replay returns the saved outcome for the current cycle. Repeating readiness after rejection with the original request, submitting a different outcome for a decided cycle, or sending an inspection for an earlier cycle returns 422. Each transition writes one tracking event and one audit entry. First-mile dispatch remains a separate Operator operation after acceptance. `GET /api/shipments?status=PICKED_UP` filters the current internal cargo status.

The owner, Admin and Operator authorized to inspect can read the latest rejection reason in private shipment detail. Customer and public timelines display a generic packing rejection event. Admin can read and audit these actions. Customer B and Operators outside the shipment scope receive 404. An Operator who can read the shipment but lacks pickup authority receives 403, as does an authenticated account with the wrong role for the action.

To run the Postman workflow, provide a paid synthetic booking in its first preparation state as `pickup_shipment_id`. Add `foreign_operator_login` and `destination_operator_login` with their matching `*_password` values. Run **Authentication** and **Packing and pickup** together. For subsequent runs, use a fresh test booking. The folder tests both outcomes, replay, stale cycles, role boundaries and the private timeline.

## Tracking events and privacy

`GET /api/shipments/{id}/tracking` returns newest occurrences first. Equal times sort by descending event ID. If the occurrence is missing, ordering uses `recorded_at` and the portal labels that time as the recording time. The legacy `event_timestamp` stays null. Web and live feeds apply the same order to their visible subset.

| Event field | Meaning |
|---|---|
| `event_type`, `source` | Event key and how it entered the timeline, such as an Operator entry, administrative action or simulation. Legacy events can have neither field. |
| `event_timestamp`, `recorded_at` | When the event happened and when it was saved. Both use ISO 8601 UTC at second precision. |
| `location_source`, `location_hub_id`, `location_name` | Provenance and location details when available. Hub events save the name and ID at the time of the event. |
| `latitude`, `longitude` | Decimal coordinate strings when visible. Staff can also see Operator-reported coordinates (`operator_report`) and the declared pickup point recorded at dispatch (`declared_origin`). Unclassified legacy coordinates are retained in storage and do not appear as positions. |
| `actor_role` | Recorded role. A legacy Operator relation can still establish the role. |
| `actor_user_id`, `actor_name` | Included only in authenticated Admin and in-scope Operator responses. Values may be null. |

Customer and public views display a safe description for free-text notes and historical events. Staff retain their original descriptions. Public tracking omits actor identities, event coordinates and the private event payload. Customer B and out-of-scope Operators receive 404 on the protected shipment timeline.

`POST /api/shipments/{id}/tracking` accepts an Operator's `event_name`, optional `event_timestamp` (ISO 8601 with seconds and an offset, defaults to server time), optional `location_name` and an optional coordinate pair. Supplying just one coordinate returns 422. The server supplies type, source, recording time and actor. Pickup outcome, cycle and timestamp fields are rejected on this endpoint. An optional `current_status` must match the shipment status. A legacy event without either time sorts last. This endpoint appends an observation and does not change status or move the pin.

Hub checkpoints and ePOD handovers can provide historical positions. GPS samples use the existing telemetry stream with `position_source: device_gps`; simulated frames carry `position_source: simulation`. The milestone feed keeps simulation arrivals identifiable. Administrative actions, free-form reports and unclassified historical coordinates cannot supply the location pin. Resolving a hold on an active leg retains the last frame and resumes its telemetry queue.

When Finance records an external refund transfer in the Admin portal, shipment tracking may contain one `refund_transfer_recorded` event with `source: administrative` and `actor_role: finance`. The event time is the recorded transfer time. It carries no coordinates, hub, bank reference or transfer amount. Approval is separately listed as `refund_approved` or `demurrage_approved`. Finance disbursement remains an authenticated portal action.

### Timeline example

Run **Tracking timeline** after authentication and settlement on a synthetic booking. It records the newer occurrence first and an earlier location-free occurrence second. The folder compares Customer, scoped Operator and Admin responses, checks Customer B receives 404, and reads a separate legacy shipment. Set `legacy_shipment_id` to a historical fixture visible to the test customer. The legacy request includes a saved example where the occurrence is missing and the recording time is available. Use a unique synthetic shipment for each run.

## Internal PayG callback verification

The merchant device calls `POST /api/internal/payg/webhook` on the landing domain with its private `X-PayG-Secret`. Use a private fixture environment for the Postman **QRIS callback guard** folder. Its ambiguous notification must return HTTP 422 before a lookup or settlement. The callback reconciles only a single exact eligible IDR amount with a stored checkout derived from the currently configured merchant. Conflicting pending invoices or an expired checkout requiring reconciliation return HTTP 409. A single unmatched amount or a checkout with unverified merchant provenance returns HTTP 404. Timestamp and nonce replay handling returns the recorded duplicate status for a completed callback, and the invoice transaction prevents a second settlement when API processes overlap.
