-- Audit rows are immutable for the application account. The dedicated
-- maintenance account may prune only low-value access/request activity rows.
DROP TRIGGER IF EXISTS `trg_audit_logs_append_only_update`;
DROP TRIGGER IF EXISTS `trg_audit_logs_append_only_delete`;

CREATE TRIGGER `trg_audit_logs_append_only_update`
BEFORE UPDATE ON `audit_logs`
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is append-only';
END;

CREATE TRIGGER `trg_audit_logs_append_only_delete`
BEFORE DELETE ON `audit_logs`
FOR EACH ROW
BEGIN
    IF SUBSTRING_INDEX(USER(), '@', 1) <> 'uaspms_audit_maintenance'
       OR OLD.`action` NOT IN ('access', 'request') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs deletion is restricted to activity-log maintenance';
    END IF;
END;
