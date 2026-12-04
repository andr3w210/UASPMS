-- Nullable additions preserve compatibility with already-posted disposal rows.
ALTER TABLE `disposals`
    ADD COLUMN IF NOT EXISTS `inspection_committee` VARCHAR(200) NULL AFTER `reason`,
    ADD COLUMN IF NOT EXISTS `inspection_date` DATE NULL AFTER `inspection_committee`,
    ADD COLUMN IF NOT EXISTS `inspection_condition` VARCHAR(200) NULL AFTER `inspection_date`,
    ADD COLUMN IF NOT EXISTS `inspection_findings` TEXT NULL AFTER `inspection_condition`,
    ADD COLUMN IF NOT EXISTS `appraised_value` DECIMAL(12,2) NULL AFTER `inspection_findings`,
    ADD COLUMN IF NOT EXISTS `appraiser_name` VARCHAR(200) NULL AFTER `appraised_value`,
    ADD COLUMN IF NOT EXISTS `appraisal_date` DATE NULL AFTER `appraiser_name`,
    ADD COLUMN IF NOT EXISTS `official_receipt_no` VARCHAR(100) NULL AFTER `appraisal_date`,
    ADD COLUMN IF NOT EXISTS `proceeds_amount` DECIMAL(12,2) NULL AFTER `official_receipt_no`,
    ADD COLUMN IF NOT EXISTS `carrying_amount_at_disposal` DECIMAL(12,2) NULL AFTER `proceeds_amount`,
    ADD COLUMN IF NOT EXISTS `gain_loss_on_disposal` DECIMAL(12,2) NULL AFTER `carrying_amount_at_disposal`,
    ADD COLUMN IF NOT EXISTS `gain_loss_not_computed_reason` VARCHAR(255) NULL AFTER `gain_loss_on_disposal`,
    ADD COLUMN IF NOT EXISTS `wmr_quantity` DECIMAL(12,3) NULL AFTER `gain_loss_not_computed_reason`,
    ADD COLUMN IF NOT EXISTS `wmr_unit` VARCHAR(50) NULL AFTER `wmr_quantity`,
    ADD COLUMN IF NOT EXISTS `wmr_certified_by` VARCHAR(200) NULL AFTER `wmr_unit`,
    ADD COLUMN IF NOT EXISTS `wmr_approved_by` VARCHAR(200) NULL AFTER `wmr_certified_by`;

CREATE INDEX IF NOT EXISTS `idx_disposals_wmr` ON `disposals` (`status`, `wmr_quantity`, `disposal_date`);
