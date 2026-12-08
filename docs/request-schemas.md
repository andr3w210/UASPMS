# Request body schemas

Strict validation lives in `spams/app/helpers/request_schema.php`
(`request_schema_enforce()`), called as the first statement of a route's POST block, before `csrf_verify()`.

Rules applied to every enforced route:

- Any field not declared in the route's schema is rejected (HTTP 422, field names logged, values never logged).
- `_csrf` is the only meta key allowed implicitly.
- Fields in the global forbidden list are rejected even if a route schema accidentally declares them.
- Types are checked: `string` (max/min/pattern), `int`, `float`, `bool`, `date` (`Y-m-d`), `enum`, `list`, `rows`.
- Arrays are rejected where a scalar is expected.
- Enforcement only validates. Handlers still read `$_POST`, so values are not altered.

## Fields a user must never set

The server derives these. They are rejected on every enforced route and must never be accepted from a request.

| Field(s) | Source of truth |
|---|---|
| `user_id`, `created_by`, `updated_by`, `deleted_by`, `sender_user_id`, `actor_id` | `current_user_id()` |
| `role`, `role_name`, `is_admin`, `permissions` | Set only by an admin through `role_id` on the users form |
| `password_hash`, `force_password_change`, `failed_attempts`, `locked_until`, `last_login_at` | Auth code |
| `created_at`, `updated_at`, `deleted_at` | Database |
| `status`, `is_distributed` | Workflow code (posting, receiving, cancelling) |
| `total_amount`, `grand_total` | Computed from line items |
| `qr_token` | Generated server-side |
| `property_number` | `generate_property_number()` (the PAR/ICS correction form edits an existing one, which is a separate audited path) |
| Classification (Equipment / Semi-expendable HV / LV) and depreciation outputs | `property_thresholds` and `calculate_accumulated_depreciation()` |

## Routes with strict schemas in code

| Route | Fields allowed (per action) |
|---|---|
| `auth/login.php` | username, password |
| `auth/change_password.php` | current_password, new_password, confirm_password |
| `auth/forgot_password.php` | identifier |
| `auth/reset_password.php` | token, new_password, confirm_password |
| `settings/change_password.php` | current_password, new_password, confirm_password |
| `settings/profile.php` | full_name, email, remove_photo |
| `settings/system_access.php` | local_access_url, tailscale_serve_url, session_timeout_minutes |
| `settings/thresholds.php` | equipment_min, semi_hv_min, effective_date, basis |
| `settings/thresholds_edit.php` | id, equipment_min, semi_hv_min, effective_date |
| `settings/thresholds_delete.php` | id |
| `settings/ris_approver.php` | ris_approved_by |
| `settings/university_president.php` | name, title, appointment date |
| `settings/upload_storage.php` | form_action, upload root and photo root paths, copy/move flags |
| `settings/purchase_order_notifications.php` | `save_settings`, `send_overdue_sms`, `send_email_test` (each with its own fields) |
| `settings/database_tools.php` | `create_backup`, `upload_restore`, `save_auto_backup_settings`, `run_auto_backup_test`, `validate_auto_backup_path` |
| `stock_catalog/index.php` | `create`, `update` (bounded item fields and IDs); `toggle` (ID) |
| `users/index.php` | `save`, `ensure_employee_role`, `delete`, `reactivate`, `hard_delete`, `reset_password` (the admin may set `role_id`; never role name or flags) |
| `messages/send.php` (JSON) | recipient_user_id, channel_key, subject, message_body, related_table, related_id |
| `messages/delete.php` (JSON) | message_id, channel_message_id |
| `trip_tickets/create.php` | `save` (ticket fields, passengers as rows), `delete` (id) |
| `trip_tickets/complete.php` | id plus completion fields |
| `trip_tickets/vehicles.php` | `save` |
| `trip_tickets/fuel_ris.php`, `fuel_ris_create.php` | `add_station` (station_name_new); `save` (id, ris_date, ris_no, gas_station_id, station_name, vehicle_id, driver_name, fuel_type, unit, quantity, amount, odometer_reading, purpose, remarks); `delete` (id); `import` (import_quantity_mode, plus the `import_file` upload) |
| `disposals/index.php` | source_type (system/legacy), return_id, return_ids[], legacy_asset_id, disposal_date, reason, approved_by, remarks |
| `distributions/index.php` | `post_distribution` (document_type, semi_type, receiving_id, office_id, employee_id, distribution_date, purpose, remarks, units[id], unit_remarks[id]); `update_distribution` (edit_id, office_id, employee_id, distribution_date, purpose, remarks, quantity_distributed[id], line_remarks[id], detail_property_number[id], detail_brand[id], detail_model[id], detail_serial_no[id], detail_remarks[id]) |
| `distributions/view.php` | `cancel_distribution` (cancel_reason); `correct_distribution_unit` (detail_id, next_status, reason, remarks) |
| `property/legacy_assets.php` | `update_rpcppe_tracking` (asset_id, candidate flag, RPCPPE status) |
| `property/rpcppe_selection.php` | `bulk_update` (capped asset key list, RPCPPE status) |
| `property/unserviceable_review.php` | `endorse_item` (item ID, allowed resolution action, bounded notes) |
| `property/legacy_assets_quickadd.php` (JSON) | `add_classification`, `add_account_code`, `add_brand`, `add_model`, `add_supplier`, `add_office`, `add_employee` (per-action bounded fields) |
| `property/legacy_import.php` | `preview`, `clear_preview`, `import` (no undeclared POST fields; upload validated separately) |
| `property/scan.php` | `quick_add_location`, `update_asset_profile` (bounded location/accountability fields), `mark_found` (upload validated separately) |
| `property/view.php` | `save_asset_details` (bounded asset fields); accountability/photo actions with IDs/caption |
| `property/par_ics_reconciliation.php` | `create`, three quick-add actions, and `resolve_item` (per-action IDs, bounded fields, resolution enum; uploads validated separately) |
| `property/encode_legacy_asset.php` | `single` (asset fields except server-generated property number); `bulk_import` (bounded shared fields and capped row arrays; raw item text capped at 65,535 characters and parsed rows capped at 500) |
| `property/inventory_counts.php` | AJAX `scan_asset`/`undo_scan_asset`; regular `quick_add_location`, `create_session`, `update_item_status`, `bulk_mark_found`, `scan_asset`, `close_session`, and `delete_session` actions |
| `property/inventory_reconciliation.php` | `mark_for_reconciliation` and `resolve_item` (per-action item/session IDs, status/action enums, bounded notes) |
| `property/stock_adjustments.php` | `post_adjustment` (session/date/remarks and up to 500 selected item IDs, each checkbox value must be `1`); `approve_adjustment` (ID); `cancel_adjustment` (ID and required reason) |
| `property/supply_counts.php` | `create_session`, `update_item`, `scan_item`, and `close_session` (typed IDs, quantities, scan fields, dates, and bounded notes) |
| `receivings/index.php` | `save` (header, confirmation flags, up to 500 PO line rows with typed delivery quantities and nested bounded identity details); `cancel_receiving` (Administrator-only ID and reason) |
| `receivings/correct_receiving.php` | `zero_line` (receiving and line IDs) |
| `issuances/index.php` | Header fields and up to 500 typed stock issue rows; stock lot IDs are resolved against server-loaded available stock before posting |
| `purchase_orders/scan_proxy.php` | `_csrf` plus `po_image` (upload provenance, 5 MB limit, image MIME allowlist); OCR runs locally through Tesseract |
| `maintenance/index.php` | `save`, `cancel`, and `complete` (per-action IDs, date, bounded work/remarks, cost, and allowed linked-count status) |
| `disposals/index.php` | Typed source/return/asset IDs, capped returned-asset list, disposal dates/reason, inspection/appraisal/proceeds/WMR bounds; COA calculations remain centralized |
| `returns/index.php` | Return creation, cancellation, and Supply Pool disposition actions (typed/capped asset IDs and allowed status values) |
| `transfers/index.php`, `transfers/view.php` | Direct/bulk/search transfer schemas and Administrator-only batch cancellation; posting/cancellation outcomes and audit writes are checked transactionally |

## Remaining write routes

All routes in the previously extracted candidate inventory now have strict request schemas in code. This is not a claim that
every write-capable endpoint in the entire application has been discovered; continue the route census and add newly found
endpoints here until coverage is established across all modules.
