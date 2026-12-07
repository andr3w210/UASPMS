-- Append-only receiving correction ledger support. Safe to run against the selected database.
ALTER TABLE stock_items
    ADD COLUMN IF NOT EXISTS is_voided TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS voided_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS voided_by BIGINT UNSIGNED NULL;

SET @users_id_type := (
    SELECT COLUMN_TYPE
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'id'
    LIMIT 1
);
SET @voided_by_type := (
    SELECT COLUMN_TYPE
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_items' AND COLUMN_NAME = 'voided_by'
    LIMIT 1
);
SET @voided_by_nullable := (
    SELECT IS_NULLABLE
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_items' AND COLUMN_NAME = 'voided_by'
    LIMIT 1
);
SET @ddl := IF(
    @users_id_type IS NULL OR (@voided_by_type = @users_id_type AND @voided_by_nullable = 'YES'),
    'SELECT 1',
    CONCAT('ALTER TABLE stock_items MODIFY COLUMN voided_by ', @users_id_type, ' NULL')
);
PREPARE receiving_reversal_stmt FROM @ddl;
EXECUTE receiving_reversal_stmt;
DEALLOCATE PREPARE receiving_reversal_stmt;

SET @db_name := DATABASE();
SET @fk_name := (
    SELECT k.CONSTRAINT_NAME
    FROM information_schema.KEY_COLUMN_USAGE k
    INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS r
        ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
       AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
    WHERE k.CONSTRAINT_SCHEMA = @db_name
      AND k.TABLE_NAME = 'stock_movements'
      AND k.COLUMN_NAME = 'stock_item_id'
      AND k.REFERENCED_TABLE_NAME = 'stock_items'
      AND r.DELETE_RULE <> 'RESTRICT'
    LIMIT 1
);
SET @ddl := IF(@fk_name IS NULL, 'SELECT 1', CONCAT('ALTER TABLE stock_movements DROP FOREIGN KEY `', REPLACE(@fk_name, '`', '``'), '`'));
PREPARE receiving_reversal_stmt FROM @ddl;
EXECUTE receiving_reversal_stmt;
DEALLOCATE PREPARE receiving_reversal_stmt;

SET @has_stock_fk := (
    SELECT COUNT(*)
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE CONSTRAINT_SCHEMA = @db_name
      AND TABLE_NAME = 'stock_movements'
      AND COLUMN_NAME = 'stock_item_id'
      AND REFERENCED_TABLE_NAME = 'stock_items'
);
SET @ddl := IF(@has_stock_fk > 0, 'SELECT 1', 'ALTER TABLE stock_movements ADD CONSTRAINT fk_stock_movements_stock_item_id FOREIGN KEY (stock_item_id) REFERENCES stock_items (id) ON UPDATE CASCADE ON DELETE RESTRICT');
PREPARE receiving_reversal_stmt FROM @ddl;
EXECUTE receiving_reversal_stmt;
DEALLOCATE PREPARE receiving_reversal_stmt;

ALTER TABLE stock_movements
    ADD COLUMN IF NOT EXISTS reversal_of_movement_id BIGINT UNSIGNED NULL;

SET @stock_movement_id_type := (
    SELECT COLUMN_TYPE
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND COLUMN_NAME = 'id'
    LIMIT 1
);
SET @reversal_id_type := (
    SELECT COLUMN_TYPE
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND COLUMN_NAME = 'reversal_of_movement_id'
    LIMIT 1
);
SET @reversal_id_nullable := (
    SELECT IS_NULLABLE
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_movements' AND COLUMN_NAME = 'reversal_of_movement_id'
    LIMIT 1
);
SET @ddl := IF(
    @stock_movement_id_type IS NULL OR (@reversal_id_type = @stock_movement_id_type AND @reversal_id_nullable = 'YES'),
    'SELECT 1',
    CONCAT('ALTER TABLE stock_movements MODIFY COLUMN reversal_of_movement_id ', @stock_movement_id_type, ' NULL')
);
PREPARE receiving_reversal_stmt FROM @ddl;
EXECUTE receiving_reversal_stmt;
DEALLOCATE PREPARE receiving_reversal_stmt;

SET @has_reversal_index := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'stock_movements' AND INDEX_NAME = 'uq_stock_movements_reversal_of'
);
SET @ddl := IF(@has_reversal_index > 0, 'SELECT 1', 'ALTER TABLE stock_movements ADD UNIQUE KEY uq_stock_movements_reversal_of (reversal_of_movement_id)');
PREPARE receiving_reversal_stmt FROM @ddl;
EXECUTE receiving_reversal_stmt;
DEALLOCATE PREPARE receiving_reversal_stmt;

SET @has_reversal_fk := (
    SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
    WHERE CONSTRAINT_SCHEMA = @db_name AND TABLE_NAME = 'stock_movements'
      AND COLUMN_NAME = 'reversal_of_movement_id' AND REFERENCED_TABLE_NAME = 'stock_movements'
);
SET @ddl := IF(@has_reversal_fk > 0, 'SELECT 1', 'ALTER TABLE stock_movements ADD CONSTRAINT fk_stock_movements_reversal_of FOREIGN KEY (reversal_of_movement_id) REFERENCES stock_movements (id) ON UPDATE CASCADE ON DELETE RESTRICT');
PREPARE receiving_reversal_stmt FROM @ddl;
EXECUTE receiving_reversal_stmt;
DEALLOCATE PREPARE receiving_reversal_stmt;

SET @has_voided_by_fk := (
    SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
    WHERE CONSTRAINT_SCHEMA = @db_name AND TABLE_NAME = 'stock_items'
      AND COLUMN_NAME = 'voided_by' AND REFERENCED_TABLE_NAME = 'users'
);
SET @ddl := IF(@has_voided_by_fk > 0, 'SELECT 1', 'ALTER TABLE stock_items ADD CONSTRAINT fk_stock_items_voided_by FOREIGN KEY (voided_by) REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL');
PREPARE receiving_reversal_stmt FROM @ddl;
EXECUTE receiving_reversal_stmt;
DEALLOCATE PREPARE receiving_reversal_stmt;
