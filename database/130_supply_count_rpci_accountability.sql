ALTER TABLE supply_count_sessions
    ADD COLUMN IF NOT EXISTS accountable_officer_name VARCHAR(180) NULL AFTER count_date,
    ADD COLUMN IF NOT EXISTS accountable_officer_designation VARCHAR(180) NULL AFTER accountable_officer_name,
    ADD COLUMN IF NOT EXISTS accountability_assumed_date DATE NULL AFTER accountable_officer_designation;
