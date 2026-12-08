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

## Remaining write routes (not yet enforced)

The keys below were extracted from the code. Where a route also reads fields through a helper such as `old($_POST, ...)`, the
extraction can miss some, so confirm against the handler before turning on enforcement. These routes still rely on CSRF, role
checks and per-route validation. This inventory is not a strict schema and does not satisfy all-route coverage yet.

| Route | Fields read |
|---|---|
| `account_codes`, `classifications`, `departments`, `funds`, `mode_of_procurements`, `responsibility_codes`, `suppliers`, `unit_of_measures`, `offices` | action, id, is_active, plus master-data columns (offices also target_office_id) |
| `brands` | action, id, brand_id, model_name, description, is_active |
| `models` | action, id, brand_name, description, is_active |
| `locations` | action, id, location_name, description, is_active |
| `employees` | action, id, assignments, assignment_primary_index, existing_photo_path, is_active, is_driver, is_unit_head, remove_photo, source_employee_id, target_employee_id (+ profile columns) |
| `issuances` | po_id, items |
| `maintenance` | action, id, inventory_status_target |
| `purchase_orders/create`, `edit`, `index`, `extensions` | Strict schemas cover PO header/line rows, cancellation, extensions, and the supported save actions. Item-editor-only account/classification selectors are not submitted; line values travel in the bounded `items` rows. |
| `purchase_orders/catalog_quick_add`, `classification_quick_add`, `po_masterdata_quickadd`, `demand_letter` | quick-add fields, action, sent_date |
| `receivings/index` | action, purchase_order_id, receiving_id, items, cancel_reason, confirm_physical_receipt(+_checked) |
| `receivings/correct_receiving` | action, receiving_id, receiving_item_id |
| `reports/rpcppe_batches` | action, as_of_date, batch_id, batch_name, batch_year, excel_path, include_value, is_included, item_id, notes, reconciliation_status, source_batch_id |
| `returns/index` | action, disposition_status, distribution_item_detail_id(s), legacy_asset_id(s), reason, remarks, return_date, return_id, source_type |
| `transfers/index`, `transfers/view` | action, asset_keys, mode |

Highest-value next candidates: `property/view` (it takes `property_number`, a never-set field), `purchase_orders/*`,
`receivings/index`, `returns/index`, `employees/index` and `transfers/*`.
