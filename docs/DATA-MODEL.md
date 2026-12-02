# FastCargo Database Schema (Physical ERD)

The primary Laravel database at revision `7fd7b70` contains 54 base tables, 627 columns and 71 declared foreign keys after a fresh MySQL 8 migration. Each arrow follows a foreign key from a referencing table to its parent. Primary and foreign keys are marked PK and FK. The full view includes framework tables. Service-local stores are described in [Architecture](ARCHITECTURE.md).

![Shipment relationships](diagrams/erd-shipment.svg)

[Full physical ERD](diagrams/erd-full.svg) · [Finance and settlement](diagrams/erd-finance.svg) · [Identity and access](diagrams/erd-access.svg) · [Editable four-page draw.io source](diagrams/fastcargo-erd.drawio)

## Reading the relationships

One booking can contain many items, legs and tracking events. Each leg belongs to a booking. A manifest can schedule multiple legs, and a leg can await assignment. The optional booking carrier allows historical bookings to retain unknown carrier identity. An invoice connects the booking to payment records. A nullable key permits an absent parent; a unique constraint on a single foreign key limits the referencing side to one row per parent. Polymorphic model references such as permission subjects are resolved by application code.

## Field guide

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

## Physical dictionary

The catalog below records columns, nullability, foreign-key targets and indexes extracted from MySQL metadata. A composite index lists its fields in key order. Consult the [migrations](../database/migrations) for defaults, transformations and schema history.


### addresses

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `bigint unsigned` | no | PK |
| `user_id` | `char(36)` | no | Indexed → `users.id` |
| `type` | `varchar(50)` | no | — |
| `country` | `varchar(255)` | no | — |
| `country_code` | `varchar(10)` | yes | — |
| `region` | `varchar(255)` | yes | — |
| `city` | `varchar(255)` | yes | — |
| `street` | `text` | no | — |
| `postal_code` | `varchar(20)` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `idx_addresses_user_id` | `user_id` | no |
| `PRIMARY` | `id` | yes |

</details>

### adm_escrow_ledgers

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `cargo_booking_id` | `char(36)` | no | Unique → `ops_cargo_bookings.id` |
| `total_paid_amount` | `decimal(16,2)` | no | — |
| `milestone_1_pickup_amount` | `decimal(16,2)` | no | — |
| `milestone_1_released_at` | `timestamp` | yes | — |
| `milestone_2_sailing_amount` | `decimal(16,2)` | no | — |
| `milestone_2_released_at` | `timestamp` | yes | — |
| `milestone_3_delivered_amount` | `decimal(16,2)` | no | — |
| `milestone_3_released_at` | `timestamp` | yes | — |
| `escrow_status` | `varchar(50)` | no | — |
| `refunded_amount` | `decimal(16,2)` | yes | — |
| `demurrage_amount` | `decimal(16,2)` | yes | — |
| `refunded_at` | `timestamp` | yes | — |
| `refund_transaction_ref` | `varchar(100)` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |
| `refund_method` | `varchar(16)` | yes | Indexed |
| `approved_refund_amount` | `decimal(16,2)` | yes | — |
| `refund_approved_at` | `timestamp` | yes | — |
| `refund_transfer_reference` | `varchar(120)` | yes | Unique |
| `refund_transfer_recorded_by` | `char(36)` | yes | Indexed → `users.id` |

| Index | Columns | Unique |
|---|---|---|
| `adm_escrow_ledgers_cargo_booking_id_unique` | `cargo_booking_id` | yes |
| `adm_escrow_ledgers_refund_method_refunded_at_index` | `refund_method, refunded_at` | no |
| `adm_escrow_ledgers_refund_transfer_recorded_by_foreign` | `refund_transfer_recorded_by` | no |
| `adm_escrow_ledgers_refund_transfer_reference_unique` | `refund_transfer_reference` | yes |
| `PRIMARY` | `id` | yes |

</details>

### adm_gateway_sessions

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `operator_user_id` | `char(36)` | no | Indexed → `users.id` |
| `session_token` | `varchar(64)` | no | Unique |
| `ip_address` | `varchar(45)` | no | — |
| `vpn_region` | `varchar(100)` | yes | — |
| `device_fingerprint` | `varchar(255)` | yes | — |
| `is_active` | `tinyint(1)` | no | — |
| `last_activity_at` | `timestamp` | no | — |
| `expires_at` | `timestamp` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `adm_gateway_sessions_operator_user_id_foreign` | `operator_user_id` | no |
| `adm_gateway_sessions_session_token_unique` | `session_token` | yes |
| `PRIMARY` | `id` | yes |

</details>

### adm_immutable_audit_trails

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `bigint unsigned` | no | PK |
| `actor_id` | `char(36)` | yes | — |
| `actor_type` | `varchar(50)` | yes | — |
| `action` | `varchar(100)` | no | — |
| `target_type` | `varchar(100)` | yes | — |
| `target_id` | `varchar(36)` | yes | — |
| `before` | `json` | yes | — |
| `after` | `json` | yes | — |
| `ip_address` | `varchar(45)` | yes | — |
| `created_at` | `timestamp` | no | — |

| Index | Columns | Unique |
|---|---|---|
| `PRIMARY` | `id` | yes |

</details>

### adm_invoices

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `invoice_number` | `varchar(50)` | no | Unique |
| `user_id` | `char(36)` | no | Indexed → `users.id` |
| `cargo_booking_id` | `char(36)` | yes | Indexed → `ops_cargo_bookings.id` |
| `total_invoice_amount` | `decimal(16,2)` | no | — |
| `display_amount` | `decimal(14,2)` | yes | — |
| `currency` | `varchar(10)` | no | — |
| `currency_code` | `varchar(3)` | no | — |
| `exchange_rate_locked` | `decimal(14,4)` | no | — |
| `exchange_rate_snapshot` | `decimal(16,6)` | no | — |
| `due_date` | `date` | no | Indexed |
| `payment_status` | `varchar(50)` | no | Indexed |
| `paid_at` | `timestamp` | yes | — |
| `refunded_amount` | `decimal(16,2)` | yes | — |
| `refunded_at` | `timestamp` | yes | — |
| `refund_transaction_ref` | `varchar(100)` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |
| `promo_code` | `varchar(32)` | yes | — |
| `promo_discount_idr` | `decimal(14,2)` | no | — |
| `credit_used_idr` | `decimal(14,2)` | no | — |

| Index | Columns | Unique |
|---|---|---|
| `adm_invoices_cargo_booking_id_foreign` | `cargo_booking_id` | no |
| `adm_invoices_invoice_number_unique` | `invoice_number` | yes |
| `adm_invoices_status_created_idx` | `payment_status, created_at` | no |
| `idx_adm_invoices_due` | `due_date, payment_status` | no |
| `idx_adm_invoices_user` | `user_id` | no |
| `PRIMARY` | `id` | yes |

</details>

### adm_leg_payouts

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `cargo_booking_id` | `char(36)` | no | Indexed → `ops_cargo_bookings.id` |
| `shipment_leg_id` | `char(36)` | yes | Unique → `ops_shipment_legs.id` |
| `operator_profile_id` | `char(36)` | yes | Indexed → `ops_operator_profiles.id` |
| `payout_amount_idr` | `decimal(14,2)` | no | — |
| `weight_ratio` | `decimal(8,6)` | no | — |
| `settled_at` | `timestamp` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |
| `disbursement_reference` | `varchar(120)` | yes | — |
| `disbursed_at` | `timestamp` | yes | — |
| `disbursement_notes` | `text` | yes | — |
| `disbursed_by` | `char(36)` | yes | Indexed → `users.id` |
| `incident_id` | `char(36)` | yes | Unique → `ops_incident_escalations.id` |

| Index | Columns | Unique |
|---|---|---|
| `adm_leg_payouts_disbursed_by_foreign` | `disbursed_by` | no |
| `adm_leg_payouts_incident_id_unique` | `incident_id` | yes |
| `adm_leg_payouts_shipment_leg_id_unique` | `shipment_leg_id` | yes |
| `idx_adm_leg_payouts_booking` | `cargo_booking_id` | no |
| `idx_adm_leg_payouts_operator` | `operator_profile_id` | no |
| `PRIMARY` | `id` | yes |

</details>

### adm_operator_invitations

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `invitation_token` | `varchar(64)` | yes | Unique |
| `email` | `varchar(255)` | no | — |
| `phone` | `varchar(50)` | no | — |
| `name` | `varchar(255)` | no | — |
| `hub_name` | `varchar(255)` | yes | — |
| `city` | `varchar(255)` | yes | — |
| `status` | `varchar(50)` | no | — |
| `assigned_scope_level` | `varchar(30)` | no | — |
| `assigned_country_code` | `varchar(5)` | yes | — |
| `assigned_hub_id` | `varchar(10)` | yes | Indexed → `ports.id` |
| `assigned_role_tier` | `varchar(50)` | no | — |
| `invited_by_admin_id` | `char(36)` | yes | Indexed → `users.id` |
| `proposed_by_user_id` | `char(36)` | yes | Indexed → `users.id` |
| `rejection_reason` | `text` | yes | — |
| `expires_at` | `timestamp` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `adm_operator_invitations_assigned_hub_id_foreign` | `assigned_hub_id` | no |
| `adm_operator_invitations_invitation_token_unique` | `invitation_token` | yes |
| `adm_operator_invitations_invited_by_admin_id_foreign` | `invited_by_admin_id` | no |
| `adm_operator_invitations_proposed_by_user_id_foreign` | `proposed_by_user_id` | no |
| `PRIMARY` | `id` | yes |

</details>

### adm_revenue_splits

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `cargo_booking_id` | `char(36)` | no | Unique → `ops_cargo_bookings.id` |
| `platform_fee_amount` | `decimal(14,2)` | no | — |
| `operator_share_amount` | `decimal(14,2)` | no | — |
| `tax_and_port_dues` | `decimal(14,2)` | no | — |
| `net_platform_profit` | `decimal(14,2)` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `adm_revenue_splits_cargo_booking_id_unique` | `cargo_booking_id` | yes |
| `PRIMARY` | `id` | yes |

</details>

### adm_system_settings

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `bigint unsigned` | no | PK |
| `key` | `varchar(100)` | no | Unique |
| `value` | `text` | yes | — |
| `type` | `varchar(20)` | no | — |
| `description` | `varchar(255)` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `adm_system_settings_key_unique` | `key` | yes |
| `PRIMARY` | `id` | yes |

</details>

### ai_chat_messages

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `user_id` | `char(36)` | no | Indexed → `users.id` |
| `role_scope` | `varchar(16)` | no | — |
| `sender` | `enum('user','assistant')` | no | — |
| `content` | `text` | no | — |
| `latency_ms` | `int unsigned` | yes | — |
| `created_at` | `timestamp(6)` | no | — |

| Index | Columns | Unique |
|---|---|---|
| `ai_chat_messages_user_id_role_scope_created_at_index` | `user_id, role_scope, created_at` | no |
| `PRIMARY` | `id` | yes |

</details>

### booking_customs_documents

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `cargo_booking_id` | `char(36)` | no | Indexed → `ops_cargo_bookings.id` |
| `uploaded_by` | `char(36)` | yes | Indexed → `users.id` |
| `document_type` | `enum('PACKING_LIST','COO_ATIGA','MSDS','QUARANTINE','OTHER')` | no | — |
| `storage_path` | `varchar(255)` | no | — |
| `original_name` | `varchar(255)` | no | — |
| `mime_type` | `varchar(255)` | no | — |
| `size_bytes` | `int unsigned` | no | — |
| `verification_status` | `enum('PENDING','VERIFIED','REVISION_REQUIRED')` | no | — |
| `reviewer_notes` | `text` | yes | — |
| `verified_by` | `char(36)` | yes | Indexed → `users.id` |
| `verified_at` | `timestamp` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `booking_customs_documents_cargo_booking_id_foreign` | `cargo_booking_id` | no |
| `booking_customs_documents_uploaded_by_foreign` | `uploaded_by` | no |
| `booking_customs_documents_verified_by_foreign` | `verified_by` | no |
| `PRIMARY` | `id` | yes |

</details>

### cache

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `key` | `varchar(255)` | no | PK |
| `value` | `mediumtext` | no | — |
| `expiration` | `int` | no | — |

| Index | Columns | Unique |
|---|---|---|
| `PRIMARY` | `key` | yes |

</details>

### cache_locks

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `key` | `varchar(255)` | no | PK |
| `owner` | `varchar(255)` | no | — |
| `expiration` | `int` | no | — |

| Index | Columns | Unique |
|---|---|---|
| `PRIMARY` | `key` | yes |

</details>

### cargo_inspection_photos

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `cargo_booking_id` | `char(36)` | no | Indexed → `ops_cargo_bookings.id` |
| `shipment_leg_id` | `char(36)` | yes | Indexed → `ops_shipment_legs.id` |
| `uploaded_by` | `char(36)` | yes | Indexed → `users.id` |
| `stage` | `enum('RECEIVE_HUB','INCIDENT','EPOD')` | no | — |
| `storage_path` | `varchar(255)` | no | — |
| `mime_type` | `varchar(64)` | no | — |
| `size_bytes` | `int unsigned` | no | — |
| `caption` | `varchar(255)` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |
| `incident_escalation_id` | `char(36)` | yes | Indexed → `ops_incident_escalations.id` |

| Index | Columns | Unique |
|---|---|---|
| `cargo_inspection_photos_incident_escalation_id_foreign` | `incident_escalation_id` | no |
| `cargo_inspection_photos_shipment_leg_id_foreign` | `shipment_leg_id` | no |
| `cargo_inspection_photos_uploaded_by_foreign` | `uploaded_by` | no |
| `idx_cargo_photos_booking_stage` | `cargo_booking_id, stage` | no |
| `PRIMARY` | `id` | yes |

</details>

### carriers

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `code` | `varchar(20)` | no | Unique |
| `name` | `varchar(150)` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `carriers_code_unique` | `code` | yes |
| `PRIMARY` | `id` | yes |

</details>

### compliance_rules

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `hs_code_prefix` | `varchar(16)` | yes | — |
| `keyword` | `varchar(100)` | yes | — |
| `transport_mode` | `varchar(16)` | yes | — |
| `country_code` | `varchar(4)` | yes | — |
| `action` | `enum('BLOCK','WARN_REQUIRE_DOC')` | no | — |
| `required_doc_type` | `varchar(32)` | yes | — |
| `reason` | `text` | no | — |
| `is_active` | `tinyint(1)` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `PRIMARY` | `id` | yes |

</details>

### country_tax_profiles

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `country_code` | `char(2)` | no | PK |
| `vat_gst_rate_pct` | `decimal(5,2)` | no | — |
| `default_duty_rate_pct` | `decimal(5,2)` | no | — |
| `de_minimis_usd` | `decimal(10,2)` | no | — |
| `atiga_preferential_duty_pct` | `decimal(5,2)` | no | — |
| `notes` | `text` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `PRIMARY` | `country_code` | yes |

</details>

### customer_credit_ledgers

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `user_id` | `char(36)` | no | Indexed → `users.id` |
| `cargo_booking_id` | `char(36)` | yes | Indexed |
| `entry_type` | `enum('REFUND_CREDIT','CHECKOUT_DEBIT','ADMIN_ADJUSTMENT')` | no | — |
| `amount_idr` | `decimal(14,2)` | no | — |
| `balance_after_idr` | `decimal(14,2)` | no | — |
| `description` | `varchar(255)` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `customer_credit_ledgers_cargo_booking_id_index` | `cargo_booking_id` | no |
| `customer_credit_ledgers_user_id_foreign` | `user_id` | no |
| `PRIMARY` | `id` | yes |

</details>

### exchange_rates

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `bigint unsigned` | no | PK |
| `currency_code` | `varchar(3)` | yes | Unique |
| `currency_pair` | `varchar(20)` | no | Indexed |
| `rate` | `decimal(14,4)` | no | — |
| `rate_to_idr` | `decimal(16,6)` | yes | — |
| `source` | `varchar(64)` | no | — |
| `is_manual_override` | `tinyint(1)` | no | — |
| `synced_at` | `timestamp` | yes | — |
| `locked_at` | `timestamp` | no | — |
| `expires_at` | `timestamp` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `exchange_rates_currency_code_unique` | `currency_code` | yes |
| `idx_exchange_rates_pair` | `currency_pair, expires_at` | no |
| `PRIMARY` | `id` | yes |

</details>

### failed_jobs

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `bigint unsigned` | no | PK |
| `uuid` | `varchar(255)` | no | Unique |
| `connection` | `text` | no | — |
| `queue` | `text` | no | — |
| `payload` | `longtext` | no | — |
| `exception` | `longtext` | no | — |
| `failed_at` | `timestamp` | no | — |

| Index | Columns | Unique |
|---|---|---|
| `failed_jobs_uuid_unique` | `uuid` | yes |
| `PRIMARY` | `id` | yes |

</details>

### geonames_places

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `geoname_id` | `int unsigned` | no | PK |
| `name` | `varchar(200)` | no | Indexed |
| `ascii_name` | `varchar(200)` | no | — |
| `latitude` | `decimal(10,7)` | no | Indexed |
| `longitude` | `decimal(10,7)` | no | — |
| `feature_class` | `char(1)` | no | — |
| `feature_code` | `varchar(10)` | no | — |
| `country_code` | `char(2)` | no | Indexed |
| `admin1_code` | `varchar(20)` | yes | — |
| `admin2_code` | `varchar(80)` | yes | — |
| `population` | `int unsigned` | no | — |
| `timezone` | `varchar(40)` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `ft_name` | `name, ascii_name` | no |
| `idx_coords` | `latitude, longitude` | no |
| `idx_country_feature` | `country_code, feature_code` | no |
| `PRIMARY` | `geoname_id` | yes |

</details>

### hs_codes

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `code` | `varchar(15)` | no | PK |
| `description` | `varchar(255)` | no | — |
| `category` | `varchar(100)` | yes | — |
| `is_dangerous` | `tinyint(1)` | no | — |
| `requires_special_handling` | `tinyint(1)` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `PRIMARY` | `code` | yes |

</details>

### hub_shift_handovers

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `hub_id` | `varchar(10)` | no | Indexed → `ports.id` |
| `user_id` | `char(36)` | yes | Indexed → `users.id` |
| `shift_ended_at` | `timestamp` | no | — |
| `pending_legs_count` | `int unsigned` | no | — |
| `open_manifests_count` | `int unsigned` | no | — |
| `customs_hold_count` | `int unsigned` | no | — |
| `handover_notes` | `text` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `hub_shift_handovers_hub_id_shift_ended_at_index` | `hub_id, shift_ended_at` | no |
| `hub_shift_handovers_user_id_foreign` | `user_id` | no |
| `PRIMARY` | `id` | yes |

</details>

### job_batches

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `varchar(255)` | no | PK |
| `name` | `varchar(255)` | no | — |
| `total_jobs` | `int` | no | — |
| `pending_jobs` | `int` | no | — |
| `failed_jobs` | `int` | no | — |
| `failed_job_ids` | `longtext` | no | — |
| `options` | `mediumtext` | yes | — |
| `cancelled_at` | `int` | yes | — |
| `created_at` | `int` | no | — |
| `finished_at` | `int` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `PRIMARY` | `id` | yes |

</details>

### jobs

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `bigint unsigned` | no | PK |
| `queue` | `varchar(255)` | no | Indexed |
| `payload` | `longtext` | no | — |
| `attempts` | `tinyint unsigned` | no | — |
| `reserved_at` | `int unsigned` | yes | — |
| `available_at` | `int unsigned` | no | — |
| `created_at` | `int unsigned` | no | — |

| Index | Columns | Unique |
|---|---|---|
| `jobs_queue_index` | `queue` | no |
| `PRIMARY` | `id` | yes |

</details>

### knowledge_articles

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `slug` | `varchar(255)` | no | Unique |
| `category` | `varchar(32)` | no | — |
| `title` | `varchar(255)` | no | — |
| `body_markdown` | `longtext` | no | — |
| `locale` | `varchar(4)` | no | — |
| `is_published` | `tinyint(1)` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `knowledge_articles_slug_unique` | `slug` | yes |
| `PRIMARY` | `id` | yes |

</details>

### migrations

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `int unsigned` | no | PK |
| `migration` | `varchar(255)` | no | — |
| `batch` | `int` | no | — |

| Index | Columns | Unique |
|---|---|---|
| `PRIMARY` | `id` | yes |

</details>

### model_has_permissions

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `permission_id` | `bigint unsigned` | no | PK → `permissions.id` |
| `model_type` | `varchar(255)` | no | PK |
| `model_id` | `char(36)` | no | PK |

| Index | Columns | Unique |
|---|---|---|
| `model_has_permissions_model_id_model_type_index` | `model_id, model_type` | no |
| `PRIMARY` | `permission_id, model_id, model_type` | yes |

</details>

### model_has_roles

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `role_id` | `bigint unsigned` | no | PK → `roles.id` |
| `model_type` | `varchar(255)` | no | PK |
| `model_id` | `char(36)` | no | PK |

| Index | Columns | Unique |
|---|---|---|
| `model_has_roles_model_id_model_type_index` | `model_id, model_type` | no |
| `PRIMARY` | `role_id, model_id, model_type` | yes |

</details>

### notifications

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `type` | `varchar(255)` | no | — |
| `notifiable_type` | `varchar(255)` | no | Indexed |
| `notifiable_id` | `char(36)` | no | — |
| `data` | `text` | no | — |
| `read_at` | `timestamp` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `notifications_notifiable_type_notifiable_id_index` | `notifiable_type, notifiable_id` | no |
| `PRIMARY` | `id` | yes |

</details>

### ops_cargo_bookings

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `tracking_number` | `varchar(50)` | no | Unique |
| `shipper_id` | `char(36)` | no | Indexed → `users.id` |
| `route_id` | `char(36)` | yes | Indexed → `routes.id` |
| `hs_code` | `varchar(15)` | yes | Indexed → `hs_codes.code` |
| `booking_type` | `varchar(50)` | no | — |
| `service_tier` | `varchar(20)` | no | Indexed |
| `origin_address` | `text` | yes | — |
| `origin_lat` | `decimal(10,7)` | yes | — |
| `origin_lng` | `decimal(10,7)` | yes | — |
| `origin_hub_id` | `varchar(10)` | yes | Indexed → `ports.id` |
| `destination_address` | `text` | yes | — |
| `destination_lat` | `decimal(10,7)` | yes | — |
| `destination_hub_id` | `varchar(10)` | yes | Indexed → `ports.id` |
| `destination_lng` | `decimal(10,7)` | yes | — |
| `cargo_type` | `varchar(50)` | no | — |
| `total_weight_kg` | `decimal(10,2)` | no | — |
| `total_volume_cbm` | `decimal(10,2)` | no | — |
| `total_distance_km` | `decimal(10,2)` | yes | — |
| `declared_goods_value` | `decimal(16,2)` | no | — |
| `currency` | `varchar(10)` | no | — |
| `cargo_status` | `varchar(50)` | no | Indexed |
| `customs_channel` | `varchar(20)` | yes | — |
| `assigned_operator_id` | `char(36)` | yes | Indexed → `ops_operator_profiles.id` |
| `pre_alert_sent_at` | `timestamp` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |
| `delivery_slot_preference` | `varchar(24)` | yes | — |
| `delivery_slot_confirmed_at` | `timestamp` | yes | — |
| `delivery_slot_notes` | `varchar(255)` | yes | — |
| `recipient_email` | `varchar(255)` | yes | — |
| `recipient_phone` | `varchar(50)` | yes | — |
| `delivery_preference_sent_at` | `timestamp` | yes | — |
| `carrier_id` | `char(36)` | yes | Indexed → `carriers.id` |
| `original_eta_at` | `datetime` | yes | — |
| `current_eta_at` | `datetime` | yes | — |
| `eta_reason` | `text` | yes | — |
| `last_known_eta_at` | `datetime` | yes | — |
| `delay_notification_sent` | `tinyint(1)` | no | — |
| `pickup_instructions` | `varchar(500)` | yes | — |
| `pickup_cycle` | `int unsigned` | no | — |
| `ready_for_pickup_at` | `timestamp` | yes | — |
| `actual_pickup_at` | `timestamp` | yes | — |
| `packing_rejection_reason` | `varchar(500)` | yes | — |
| `eta_source` | `varchar(24)` | yes | — |
| `eta_revised_at` | `datetime` | yes | — |
| `last_gps_measured_at_ms` | `bigint unsigned` | yes | — |
| `last_gps_latitude` | `decimal(10,7)` | yes | — |
| `last_gps_longitude` | `decimal(10,7)` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `idx_ops_cargo_dest_hub` | `destination_hub_id` | no |
| `idx_ops_cargo_origin_hub` | `origin_hub_id` | no |
| `idx_ops_cargo_service_tier` | `service_tier` | no |
| `idx_ops_cargo_shipper` | `shipper_id` | no |
| `idx_ops_cargo_status` | `cargo_status` | no |
| `ops_bookings_status_created_idx` | `cargo_status, created_at` | no |
| `ops_cargo_bookings_assigned_operator_id_foreign` | `assigned_operator_id` | no |
| `ops_cargo_bookings_carrier_id_foreign` | `carrier_id` | no |
| `ops_cargo_bookings_hs_code_foreign` | `hs_code` | no |
| `ops_cargo_bookings_route_id_foreign` | `route_id` | no |
| `ops_cargo_bookings_tracking_number_unique` | `tracking_number` | yes |
| `PRIMARY` | `id` | yes |

</details>

### ops_cargo_items

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `bigint unsigned` | no | PK |
| `cargo_booking_id` | `char(36)` | no | Indexed → `ops_cargo_bookings.id` |
| `item_name` | `varchar(255)` | no | — |
| `hs_code` | `varchar(15)` | yes | Indexed → `hs_codes.code` |
| `package_type` | `varchar(50)` | no | — |
| `quantity` | `int` | no | — |
| `weight_kg` | `decimal(10,2)` | no | — |
| `length_cm` | `decimal(8,2)` | no | — |
| `width_cm` | `decimal(8,2)` | no | — |
| `height_cm` | `decimal(8,2)` | no | — |
| `volume_cbm` | `decimal(10,4)` | no | — |
| `is_dangerous_good` | `tinyint(1)` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `ops_cargo_items_cargo_booking_id_foreign` | `cargo_booking_id` | no |
| `ops_cargo_items_hs_code_foreign` | `hs_code` | no |
| `PRIMARY` | `id` | yes |

</details>

### ops_epods

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `bigint unsigned` | no | PK |
| `cargo_booking_id` | `char(36)` | no | Unique → `ops_cargo_bookings.id` |
| `recipient_name` | `varchar(255)` | no | — |
| `recipient_phone` | `varchar(50)` | no | — |
| `signature_image_path` | `varchar(255)` | yes | — |
| `photo_proof_path` | `varchar(255)` | yes | — |
| `latitude` | `decimal(10,7)` | no | — |
| `longitude` | `decimal(10,7)` | no | — |
| `confirmed_at` | `timestamp` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |
| `recipient_relation` | `varchar(24)` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `ops_epods_cargo_booking_id_unique` | `cargo_booking_id` | yes |
| `PRIMARY` | `id` | yes |

</details>

### ops_fleet_telemetry

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `bigint unsigned` | no | PK |
| `manifest_id` | `char(36)` | yes | Indexed → `ops_manifests.id` |
| `device_id` | `varchar(100)` | no | — |
| `latitude` | `decimal(10,7)` | no | — |
| `longitude` | `decimal(10,7)` | no | — |
| `speed_knots` | `decimal(6,2)` | no | — |
| `heading_degrees` | `decimal(5,2)` | no | — |
| `recorded_at` | `timestamp` | no | Indexed |
| `created_at` | `timestamp` | no | — |
| `measured_at_ms` | `bigint unsigned` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `idx_ops_telemetry_manifest` | `manifest_id` | no |
| `idx_ops_telemetry_time` | `recorded_at` | no |
| `ops_telemetry_manifest_time_idx` | `manifest_id, recorded_at` | no |
| `PRIMARY` | `id` | yes |

</details>

### ops_incident_escalations

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `incident_ticket_no` | `varchar(50)` | no | Unique |
| `cargo_booking_id` | `char(36)` | no | Indexed → `ops_cargo_bookings.id` |
| `reporter_operator_id` | `char(36)` | yes | Indexed → `ops_operator_profiles.id` |
| `incident_type` | `varchar(50)` | no | — |
| `requested_amount` | `decimal(14,2)` | yes | — |
| `bap_document_path` | `varchar(255)` | yes | — |
| `approval_status` | `varchar(50)` | no | — |
| `admin_notes` | `text` | yes | — |
| `sla_response_minutes` | `int` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |
| `reported_by_role` | `varchar(12)` | no | — |
| `claim_category` | `varchar(20)` | yes | — |
| `claim_description` | `text` | yes | — |
| `severity` | `varchar(10)` | yes | — |
| `handling_status` | `varchar(16)` | no | Indexed |
| `detected_at` | `datetime` | yes | — |
| `resolved_at` | `datetime` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `ops_incident_escalations_cargo_booking_id_foreign` | `cargo_booking_id` | no |
| `ops_incident_escalations_handling_status_index` | `handling_status` | no |
| `ops_incident_escalations_incident_ticket_no_unique` | `incident_ticket_no` | yes |
| `ops_incident_escalations_reporter_operator_id_foreign` | `reporter_operator_id` | no |
| `PRIMARY` | `id` | yes |

</details>

### ops_manifest_items

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `bigint unsigned` | no | PK |
| `manifest_id` | `char(36)` | no | Indexed → `ops_manifests.id` |
| `cargo_booking_id` | `char(36)` | no | Indexed → `ops_cargo_bookings.id` |
| `shipment_leg_id` | `char(36)` | yes | Indexed → `ops_shipment_legs.id` |
| `container_serial_number` | `varchar(20)` | no | Indexed |
| `container_type` | `varchar(50)` | no | — |
| `seal_number` | `varchar(50)` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `idx_ops_manifest_items_container` | `container_serial_number` | no |
| `idx_ops_manifest_items_leg` | `shipment_leg_id` | no |
| `ops_manifest_items_cargo_booking_id_foreign` | `cargo_booking_id` | no |
| `ops_manifest_items_manifest_id_foreign` | `manifest_id` | no |
| `PRIMARY` | `id` | yes |

</details>

### ops_manifests

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `manifest_number` | `varchar(50)` | no | Unique |
| `origin_port_id` | `varchar(10)` | no | Indexed → `ports.id` |
| `destination_port_id` | `varchar(10)` | no | Indexed → `ports.id` |
| `vessel_or_vehicle_name` | `varchar(255)` | no | — |
| `voyage_number` | `varchar(50)` | no | — |
| `departure_eta` | `timestamp` | no | — |
| `arrival_eta` | `timestamp` | no | — |
| `status` | `varchar(50)` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |
| `max_weight_kg` | `decimal(10,2)` | no | — |
| `max_volume_cbm` | `decimal(10,2)` | no | — |
| `segregation_type` | `varchar(24)` | no | — |
| `transport_mode` | `varchar(16)` | yes | — |
| `cut_off_at` | `timestamp` | yes | — |
| `scheduled_etd` | `timestamp` | yes | — |
| `scheduled_eta` | `timestamp` | yes | — |
| `iso_container_number` | `varchar(24)` | yes | — |
| `origin_seal_number` | `varchar(48)` | yes | — |
| `arrival_seal_number` | `varchar(48)` | yes | — |
| `seal_status` | `varchar(24)` | no | — |

| Index | Columns | Unique |
|---|---|---|
| `ops_manifests_destination_port_id_foreign` | `destination_port_id` | no |
| `ops_manifests_manifest_number_unique` | `manifest_number` | yes |
| `ops_manifests_origin_port_id_foreign` | `origin_port_id` | no |
| `PRIMARY` | `id` | yes |

</details>

### ops_operator_profiles

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `user_id` | `char(36)` | no | Indexed → `users.id` |
| `employee_id` | `varchar(50)` | no | Unique |
| `scope_level` | `varchar(30)` | no | Indexed |
| `country_code` | `varchar(5)` | yes | Unique |
| `assigned_hub_id` | `varchar(10)` | yes | Indexed → `ports.id` |
| `role_tier` | `varchar(50)` | no | — |
| `wireguard_pubkey` | `varchar(255)` | yes | — |
| `device_fingerprint` | `varchar(255)` | yes | — |
| `kpi_rating` | `decimal(3,2)` | no | — |
| `is_on_duty` | `tinyint(1)` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |
| `payout_account` | `text` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `idx_ops_operator_country` | `country_code` | no |
| `idx_ops_operator_hub` | `assigned_hub_id` | no |
| `idx_ops_operator_scope_country` | `scope_level, country_code` | no |
| `idx_ops_operator_user` | `user_id` | no |
| `ops_operator_profiles_employee_id_unique` | `employee_id` | yes |
| `PRIMARY` | `id` | yes |
| `uq_ops_operator_profiles_country_code` | `country_code` | yes |

</details>

### ops_shipment_legs

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `cargo_booking_id` | `char(36)` | no | Indexed → `ops_cargo_bookings.id` |
| `sequence_order` | `tinyint unsigned` | no | — |
| `leg_type` | `varchar(35)` | no | — |
| `from_hub_id` | `varchar(10)` | yes | Indexed → `ports.id` |
| `to_hub_id` | `varchar(10)` | yes | Indexed → `ports.id` |
| `transport_mode` | `varchar(20)` | no | — |
| `distance_km` | `decimal(10,2)` | yes | — |
| `manifest_id` | `char(36)` | yes | Indexed → `ops_manifests.id` |
| `assigned_operator_id` | `char(36)` | yes | Indexed → `ops_operator_profiles.id` |
| `leg_fee_idr` | `decimal(14,2)` | no | — |
| `customs_type` | `varchar(25)` | yes | — |
| `customs_cleared_at` | `timestamp` | yes | — |
| `status` | `varchar(30)` | no | — |
| `departed_at` | `timestamp` | yes | — |
| `telemetry_started_at` | `timestamp` | yes | — |
| `telemetry_duration_ms` | `int unsigned` | yes | — |
| `arrived_at` | `timestamp` | yes | — |
| `handed_over_at` | `timestamp` | yes | — |
| `sla_due_at` | `timestamp` | yes | — |
| `sla_status` | `varchar(16)` | no | — |
| `sla_escalated_at` | `timestamp` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |
| `assigned_hub_id` | `varchar(10)` | yes | Indexed |
| `customs_status` | `varchar(24)` | no | — |
| `customs_reference` | `varchar(100)` | yes | — |
| `customs_notes` | `text` | yes | — |
| `sla_paused_at` | `timestamp` | yes | — |
| `arrived_at_hub_at` | `timestamp` | yes | — |
| `estimated_duration_seconds` | `int unsigned` | yes | — |
| `original_expected_departure_at` | `datetime` | yes | — |
| `expected_departure_at` | `datetime` | yes | — |
| `scheduled_arrival_at` | `datetime` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `idx_ops_legs_booking_seq` | `cargo_booking_id, sequence_order` | no |
| `idx_ops_legs_corridor_status` | `from_hub_id, to_hub_id, status` | no |
| `idx_ops_legs_operator_status` | `assigned_operator_id, status` | no |
| `ops_legs_hub_status_idx` | `assigned_hub_id, status` | no |
| `ops_shipment_legs_manifest_id_foreign` | `manifest_id` | no |
| `ops_shipment_legs_to_hub_id_foreign` | `to_hub_id` | no |
| `PRIMARY` | `id` | yes |

</details>

### ops_tracking_events

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `bigint unsigned` | no | PK |
| `cargo_booking_id` | `char(36)` | no | Indexed → `ops_cargo_bookings.id` |
| `event_name` | `varchar(255)` | no | — |
| `current_status` | `varchar(50)` | no | — |
| `latitude` | `decimal(10,7)` | yes | — |
| `longitude` | `decimal(10,7)` | yes | — |
| `operator_id` | `char(36)` | yes | Indexed → `ops_operator_profiles.id` |
| `event_timestamp` | `timestamp` | yes | Indexed |
| `created_at` | `timestamp` | no | — |
| `event_type` | `varchar(50)` | yes | — |
| `source` | `varchar(30)` | yes | — |
| `location_source` | `varchar(30)` | yes | — |
| `location_hub_id` | `varchar(10)` | yes | — |
| `location_name` | `varchar(255)` | yes | — |
| `actor_user_id` | `char(36)` | yes | Indexed → `users.id` |
| `actor_role` | `varchar(20)` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `idx_ops_tracking_cargo` | `cargo_booking_id` | no |
| `idx_ops_tracking_time` | `event_timestamp` | no |
| `ops_tracking_events_actor_user_id_foreign` | `actor_user_id` | no |
| `ops_tracking_events_operator_id_foreign` | `operator_id` | no |
| `PRIMARY` | `id` | yes |

</details>

### password_reset_tokens

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `email` | `varchar(255)` | no | PK |
| `token` | `varchar(255)` | no | — |
| `created_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `PRIMARY` | `email` | yes |

</details>

### payment_transactions

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `invoice_id` | `char(36)` | no | Indexed → `adm_invoices.id` |
| `payer_user_id` | `char(36)` | no | Indexed → `users.id` |
| `payment_gateway` | `varchar(50)` | no | — |
| `payment_channel` | `varchar(50)` | no | — |
| `transaction_ref` | `varchar(100)` | no | Unique |
| `amount` | `decimal(16,2)` | no | — |
| `currency_code` | `varchar(3)` | no | — |
| `exchange_rate_snapshot` | `decimal(16,6)` | no | — |
| `display_amount` | `decimal(14,2)` | yes | — |
| `payable_override_amount` | `decimal(14,2)` | yes | — |
| `payment_status` | `varchar(50)` | no | Indexed |
| `raw_gateway_payload` | `json` | yes | — |
| `override_meta` | `json` | yes | — |
| `paid_at` | `timestamp` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `idx_payment_tx_status` | `payment_status` | no |
| `payment_transactions_invoice_id_foreign` | `invoice_id` | no |
| `payment_transactions_payer_user_id_foreign` | `payer_user_id` | no |
| `payment_transactions_transaction_ref_unique` | `transaction_ref` | yes |
| `PRIMARY` | `id` | yes |

</details>

### permissions

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `bigint unsigned` | no | PK |
| `name` | `varchar(255)` | no | Indexed |
| `guard_name` | `varchar(255)` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `permissions_name_guard_name_unique` | `name, guard_name` | yes |
| `PRIMARY` | `id` | yes |

</details>

### personal_access_tokens

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `bigint unsigned` | no | PK |
| `tokenable_type` | `varchar(255)` | no | Indexed |
| `tokenable_id` | `char(36)` | no | — |
| `name` | `text` | no | — |
| `token` | `varchar(64)` | no | Unique |
| `abilities` | `text` | yes | — |
| `last_used_at` | `timestamp` | yes | — |
| `expires_at` | `timestamp` | yes | Indexed |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `personal_access_tokens_expires_at_index` | `expires_at` | no |
| `personal_access_tokens_token_unique` | `token` | yes |
| `personal_access_tokens_tokenable_type_tokenable_id_index` | `tokenable_type, tokenable_id` | no |
| `PRIMARY` | `id` | yes |

</details>

### ports

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `varchar(10)` | no | PK |
| `name` | `varchar(255)` | no | — |
| `city` | `varchar(100)` | no | — |
| `country_code` | `varchar(5)` | no | Indexed |
| `port_type` | `varchar(50)` | no | — |
| `hub_tier` | `varchar(30)` | no | — |
| `parent_hub_id` | `varchar(10)` | yes | Indexed → `ports.id` |
| `parent_sea_gateway_id` | `varchar(10)` | yes | Indexed → `ports.id` |
| `parent_air_gateway_id` | `varchar(10)` | yes | Indexed → `ports.id` |
| `parent_land_gateway_id` | `varchar(10)` | yes | Indexed → `ports.id` |
| `latitude` | `decimal(10,7)` | no | — |
| `longitude` | `decimal(10,7)` | no | — |
| `service_radius_km` | `decimal(6,2)` | no | — |
| `approval_status` | `varchar(20)` | no | Indexed |
| `is_active` | `tinyint(1)` | no | — |
| `proposed_by_user_id` | `char(36)` | yes | Indexed → `users.id` |
| `approved_by_user_id` | `char(36)` | yes | Indexed → `users.id` |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `idx_ports_approval_status` | `approval_status` | no |
| `idx_ports_country_tier_active` | `country_code, hub_tier, is_active` | no |
| `ports_approved_by_user_id_foreign` | `approved_by_user_id` | no |
| `ports_parent_air_gateway_id_foreign` | `parent_air_gateway_id` | no |
| `ports_parent_hub_id_foreign` | `parent_hub_id` | no |
| `ports_parent_land_gateway_id_foreign` | `parent_land_gateway_id` | no |
| `ports_parent_sea_gateway_id_foreign` | `parent_sea_gateway_id` | no |
| `ports_proposed_by_user_id_foreign` | `proposed_by_user_id` | no |
| `PRIMARY` | `id` | yes |

</details>

### promo_codes

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `code` | `varchar(32)` | no | Unique |
| `discount_type` | `enum('PERCENT','FIXED_IDR')` | no | — |
| `discount_value` | `decimal(12,2)` | no | — |
| `max_discount_idr` | `decimal(12,2)` | yes | — |
| `min_order_idr` | `decimal(12,2)` | no | — |
| `service_tier` | `varchar(16)` | yes | — |
| `usage_limit` | `int unsigned` | yes | — |
| `used_count` | `int unsigned` | no | — |
| `starts_at` | `timestamp` | yes | — |
| `expires_at` | `timestamp` | yes | — |
| `is_active` | `tinyint(1)` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `PRIMARY` | `id` | yes |
| `promo_codes_code_unique` | `code` | yes |

</details>

### role_has_permissions

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `permission_id` | `bigint unsigned` | no | PK → `permissions.id` |
| `role_id` | `bigint unsigned` | no | PK → `roles.id` |

| Index | Columns | Unique |
|---|---|---|
| `PRIMARY` | `permission_id, role_id` | yes |
| `role_has_permissions_role_id_foreign` | `role_id` | no |

</details>

### roles

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `bigint unsigned` | no | PK |
| `name` | `varchar(255)` | no | Indexed |
| `guard_name` | `varchar(255)` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `PRIMARY` | `id` | yes |
| `roles_name_guard_name_unique` | `name, guard_name` | yes |

</details>

### route_geometry_caches

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `cache_key` | `varchar(128)` | no | Unique |
| `transport_mode` | `varchar(16)` | no | Indexed |
| `provider` | `varchar(24)` | no | — |
| `coordinates_json` | `longtext` | no | — |
| `distance_km` | `decimal(10,2)` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `idx_route_geom_mode` | `transport_mode` | no |
| `PRIMARY` | `id` | yes |
| `route_geometry_caches_cache_key_unique` | `cache_key` | yes |

</details>

### routes

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `origin_port_id` | `varchar(10)` | no | Indexed → `ports.id` |
| `destination_port_id` | `varchar(10)` | no | Indexed → `ports.id` |
| `transport_mode` | `varchar(20)` | no | — |
| `transit_days` | `int` | no | — |
| `base_rate_idr` | `decimal(14,2)` | no | — |
| `is_active` | `tinyint(1)` | no | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |
| `base_rate_per_kg` | `decimal(12,2)` | yes | — |
| `estimated_transit_hours` | `int unsigned` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `idx_routes_od` | `origin_port_id, destination_port_id` | no |
| `PRIMARY` | `id` | yes |
| `routes_destination_port_id_foreign` | `destination_port_id` | no |

</details>

### sessions

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `varchar(255)` | no | PK |
| `user_id` | `char(36)` | yes | Indexed |
| `ip_address` | `varchar(45)` | yes | — |
| `user_agent` | `text` | yes | — |
| `payload` | `longtext` | no | — |
| `last_activity` | `int` | no | Indexed |

| Index | Columns | Unique |
|---|---|---|
| `PRIMARY` | `id` | yes |
| `sessions_last_activity_index` | `last_activity` | no |
| `sessions_user_id_index` | `user_id` | no |

</details>

### shipment_ratings

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `cargo_booking_id` | `char(36)` | no | Unique → `ops_cargo_bookings.id` |
| `user_id` | `char(36)` | no | Indexed → `users.id` |
| `origin_hub_id` | `varchar(12)` | no | Indexed |
| `destination_hub_id` | `varchar(12)` | no | Indexed |
| `rating` | `tinyint unsigned` | no | — |
| `comment` | `text` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `PRIMARY` | `id` | yes |
| `shipment_ratings_cargo_booking_id_unique` | `cargo_booking_id` | yes |
| `shipment_ratings_destination_hub_id_index` | `destination_hub_id` | no |
| `shipment_ratings_origin_hub_id_index` | `origin_hub_id` | no |
| `shipment_ratings_user_id_foreign` | `user_id` | no |

</details>

### system_announcements

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `title` | `varchar(255)` | no | — |
| `message` | `text` | no | — |
| `severity` | `enum('INFO','WARNING','CRITICAL')` | no | — |
| `target_audience` | `enum('ALL','LANDING','CUSTOMER','OPERATOR')` | no | — |
| `starts_at` | `timestamp` | yes | — |
| `ends_at` | `timestamp` | yes | — |
| `is_active` | `tinyint(1)` | no | — |
| `created_by` | `char(36)` | yes | Indexed → `users.id` |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `PRIMARY` | `id` | yes |
| `system_announcements_created_by_foreign` | `created_by` | no |

</details>

### users

<details>
<summary>Columns and indexes</summary>

| Column | SQL type | Nullable | Key / reference |
|---|---|---|---|
| `id` | `char(36)` | no | PK |
| `name` | `varchar(255)` | no | — |
| `username` | `varchar(255)` | yes | Unique |
| `email` | `varchar(255)` | no | Unique |
| `recovery_email` | `varchar(255)` | yes | — |
| `phone` | `varchar(50)` | yes | — |
| `password` | `varchar(255)` | no | — |
| `user_type` | `varchar(50)` | no | Indexed |
| `admin_role` | `varchar(50)` | yes | — |
| `status` | `varchar(50)` | no | — |
| `nik` | `varchar(30)` | yes | — |
| `ktp_verified_at` | `timestamp` | yes | — |
| `ktp_file_url` | `varchar(255)` | yes | — |
| `timezone` | `varchar(50)` | yes | — |
| `locale` | `varchar(5)` | no | — |
| `notification_preferences` | `json` | yes | — |
| `email_verified_at` | `timestamp` | yes | — |
| `remember_token` | `varchar(100)` | yes | — |
| `created_at` | `timestamp` | yes | — |
| `updated_at` | `timestamp` | yes | — |
| `credit_balance_idr` | `decimal(14,2)` | no | — |
| `consent_accepted_at` | `timestamp` | yes | — |
| `anonymized_at` | `timestamp` | yes | — |
| `onboarding_completed_at` | `timestamp` | yes | — |

| Index | Columns | Unique |
|---|---|---|
| `idx_users_type_status` | `user_type, status` | no |
| `PRIMARY` | `id` | yes |
| `users_email_unique` | `email` | yes |
| `users_username_unique` | `username` | yes |

</details>
