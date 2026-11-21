-- Required for atomic assignment: stock-out must roll back with asset/stock updates.
ALTER TABLE stock_out ENGINE=InnoDB;
