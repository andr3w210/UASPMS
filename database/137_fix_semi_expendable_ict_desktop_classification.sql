USE `spamsdb`;

-- Keep the existing classification identity; its family and account must agree.
-- Snapshot the previous account link so this correction can be reversed if needed.
CREATE TABLE IF NOT EXISTS `classification_account_code_backup_137` AS
SELECT c.`id` AS `classification_id`,
       c.`account_code_id` AS `previous_account_code_id`,
       old_ac.`account_code` AS `previous_account_code`,
       old_ac.`account_name` AS `previous_account_name`
FROM `classifications` c
LEFT JOIN `account_codes` old_ac ON old_ac.`id` = c.`account_code_id`
INNER JOIN `account_codes` target_ac
        ON target_ac.`account_code` = '5.02.03.210.03'
       AND target_ac.`account_group` = 'semi_expendable'
WHERE c.`classification_group` = 'semi_expendable'
  AND c.`classification_family` = 'Semi-expendable ICT Equipment'
  AND c.`classification_name` = 'Desktop Computer'
  AND c.`account_code_id` <> target_ac.`id`;

UPDATE `classifications` c
INNER JOIN `account_codes` target_ac
        ON target_ac.`account_code` = '5.02.03.210.03'
       AND target_ac.`account_group` = 'semi_expendable'
SET c.`account_code_id` = target_ac.`id`,
    c.`updated_at` = NOW()
WHERE c.`classification_group` = 'semi_expendable'
  AND c.`classification_family` = 'Semi-expendable ICT Equipment'
  AND c.`classification_name` = 'Desktop Computer'
  AND c.`account_code_id` <> target_ac.`id`;

-- Rollback: restore `account_code_id` from `classification_account_code_backup_137` by `classification_id`.
