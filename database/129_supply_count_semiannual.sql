-- Add the COA semiannual RPCI count period without changing existing sessions.
-- Rollback only after no supply_count_sessions rows use 'semiannual':
-- ALTER TABLE supply_count_sessions MODIFY count_type ENUM('annual','surprise') NOT NULL DEFAULT 'annual';
ALTER TABLE supply_count_sessions
    MODIFY COLUMN count_type ENUM('annual', 'semiannual', 'surprise') NOT NULL DEFAULT 'annual';
