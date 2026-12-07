# Shipment lifecycle

A booking records the customer, cargo, route and intended service. Its operational legs may use different modes and hubs. Operators schedule individual legs, while the customer follows one shipment. Workflow milestones below describe actions; the API exposes booking, pickup, manifest, incident and payment states separately.

```mermaid
flowchart LR
    Booking --> Preparation[Customer marks cargo ready]
    Preparation --> Inspection
    Inspection -->|Rework| Preparation
    Inspection -->|Accepted after settlement| Pickup
    Pickup --> Dispatch
    Dispatch --> Handover[Hub / manifest handover]
    Handover -->|Next leg| Dispatch
    Handover --> Delivery[Delivery and signed proof]
```

| Event | What changes |
|---|---|
| Booking and payment | Routing selects serviceable hubs and legs. Settlement makes the booking eligible for paid operations. |
| Preparation | The customer opens a pickup cycle. The assigned operator inspects the cargo. A rejection records the reason and the customer can prepare it again. |
| Pickup | Acceptance records actual pickup. Repeating the same accepted action preserves the original event. Dispatch records a separate time. |
| Manifest allocation | An open manifest supplies the first confirmed inter-hub departure and current schedule. The original departure survives later revisions. A local-only movement can have no inter-hub departure. |
| Dispatch and tracking | Sealing, departure and arrival are distinct operations. Tracking observations append to history. An observation alone cannot advance booking status. |
| Incident | The scoped operator opens an incident, investigates and resolves it. Admin adjudication is a separate decision. A hold may suspend execution or leave ETA unavailable. |
| Delivery | Authorized staff capture electronic proof of delivery. The customer can retrieve authorized evidence. Terminal records reject further operational transitions. |

## Arrival estimate and delay

Compare the current whole-shipment ETA with the original ETA. The delay is the positive difference in seconds. When either estimate is missing, delay is unknown. With the default settings a positive delay up to six hours is LOW, more than six through 24 hours is MEDIUM, and more than 24 hours is HIGH. For example, revising Tuesday 09:00 UTC to Tuesday 17:00 UTC gives an eight-hour delay and MEDIUM severity. A leg-level SLA breach is a separate measure. [Rule implementation](../app/Modules/Shared/Services/ShipmentEta.php) · [Thresholds](../config/shipment.php)

Operator corrections require a reason and a future timestamp or an explicit unknown estimate. Manifest schedule changes can also recalculate ETA. A weather forecast informs the operator’s review. See the [API contract](API.md) for request formats.

## Operational reporting

The Admin report counts bookings by status and carrier. Delay rate uses delayed shipments divided by total shipments. Exception rate uses distinct shipments with unresolved incidents divided by total shipments. Open-exception counts measure incident records. A shipment with two open incidents contributes once to the exception-rate numerator.

## End-to-end visual walkthrough (`IDJKT` → `SGSIN`)

The screenshots below trace waybill `RPN-20261207-MFWI` across Customer, Indonesia Operator (`on_id`), Singapore Operator (`on_sg`), and Admin portals. See the [full visual gallery](dokumentasi/README.md) for all 32 screens.

| Stage | Screen |
| :--- | :--- |
| 1. Route & quote (`IDJKT` → `SGSIN`) | ![Route preview wizard](dokumentasi/customer/03-wizard-rute-id-sg.png) |
| 2. Invoice & QRIS escrow settlement | ![QRIS invoice checkout](dokumentasi/customer/05-faktur-pembayaran-qris.png) |
| 3. Origin pickup & fleet dispatch (Operator ID) | ![Operator ID pickup inspection](dokumentasi/operator-id/03-inspeksi-penjemputan-id.png) |
| 4. Destination handover & ePOD (Operator SG) | ![Operator SG ePOD signature](dokumentasi/operator-sg/03-terminal-epod-sg.png) |
| 5. Delivered multi-leg tracking & escrow release | ![Customer live tracking and ePOD](dokumentasi/customer/07-pelacakan-live-dan-epod.png) |
