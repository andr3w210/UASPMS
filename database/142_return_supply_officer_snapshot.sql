USE `spamsdb`;

ALTER TABLE `returns`
    ADD COLUMN IF NOT EXISTS `supply_officer_name` VARCHAR(180) NULL AFTER `employee_id`;

UPDATE `returns` rt
INNER JOIN `offices` supply_office
    ON LOWER(TRIM(supply_office.`office_name`)) = 'supply and property management unit'
INNER JOIN `audit_logs` office_head_audit
    ON office_head_audit.`id` = (
        SELECT history.`id`
        FROM `audit_logs` history
        WHERE history.`table_name` = 'offices'
          AND history.`record_id` = supply_office.`id`
          AND history.`created_at` < DATE_ADD(rt.`return_date`, INTERVAL 1 DAY)
          AND JSON_VALID(history.`new_values`)
          AND JSON_EXTRACT(history.`new_values`, '$.office_head_employee_id') IS NOT NULL
        ORDER BY history.`created_at` DESC, history.`id` DESC
        LIMIT 1
    )
INNER JOIN `employees` supply_officer
    ON supply_officer.`id` = CAST(JSON_UNQUOTE(JSON_EXTRACT(office_head_audit.`new_values`, '$.office_head_employee_id')) AS UNSIGNED)
SET rt.`supply_officer_name` = CONCAT(
    CONCAT_WS(
        ', ',
        NULLIF(TRIM(supply_officer.`last_name`), ''),
        NULLIF(TRIM(supply_officer.`first_name`), '')
    ),
    IF(TRIM(COALESCE(supply_officer.`middle_name`, '')) = '', '', CONCAT(' ', UPPER(LEFT(TRIM(supply_officer.`middle_name`), 1)), '.')),
    IF(TRIM(COALESCE(supply_officer.`suffix_name`, '')) = '', '', CONCAT(' ', TRIM(supply_officer.`suffix_name`)))
)
WHERE rt.`supply_officer_name` IS NULL OR TRIM(rt.`supply_officer_name`) = '';
