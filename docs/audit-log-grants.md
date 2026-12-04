# Audit log database grants

`audit_logs` is append-only for the application account. These statements use
`spamsdb` and `app-host` as placeholders; replace them with the deployed schema
and exact MySQL account host from `SHOW GRANTS`. Remove broader inherited/global
grants or database roles too, because MySQL has no table-level `DENY` privilege.

```sql
SHOW GRANTS FOR 'uaspms_app'@'app-host';

REVOKE UPDATE, DELETE ON *.* FROM 'uaspms_app'@'app-host';
REVOKE UPDATE, DELETE ON `spamsdb`.* FROM 'uaspms_app'@'app-host';
REVOKE UPDATE, DELETE ON `spamsdb`.`audit_logs` FROM 'uaspms_app'@'app-host';
GRANT SELECT, INSERT ON `spamsdb`.`audit_logs` TO 'uaspms_app'@'app-host';
SHOW GRANTS FOR 'uaspms_app'@'app-host';
```

Apply only the `REVOKE` statements matching existing grants. If the application
currently receives `UPDATE`/`DELETE` through a global or schema-wide grant,
replace that grant with the application's required table-level grants before
removing it; otherwise unrelated application writes will stop working. Remove
any granted role that supplies `UPDATE` or `DELETE` on `audit_logs`.

## Activity-log maintenance account

The documented prune command remains available for `access` and `request` rows
only. Run it with a separate `uaspms_audit_maintenance` account and set
`AUDIT_MAINT_DB_USER` / `AUDIT_MAINT_DB_PASS` in the trusted CLI environment (or
the ignored environment file). Never use these credentials in the web app. The
trigger rejects deletes by every other MySQL account and rejects maintenance
deletes of insert/update/delete/login/logout/login_failed rows.

```sql
CREATE USER 'uaspms_audit_maintenance'@'app-host' IDENTIFIED BY '<strong-secret>';
GRANT SELECT, DELETE ON `spamsdb`.`audit_logs` TO 'uaspms_audit_maintenance'@'app-host';
SHOW GRANTS FOR 'uaspms_audit_maintenance'@'app-host';
```

Use the DBA's normal secure secret-delivery process for `<strong-secret>`; do
not put it in this repository. `tools/audits/prune_audit_activity_logs.php
--apply` connects with this account. Its dry-run mode continues to use the
application account and requires no maintenance credentials.
