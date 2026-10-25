-- Migration: Convert stock_in to InnoDB and add Foreign Key constraint with CASCADE delete
-- Date: 2026-09-22

-- 1. Convert stock_in to InnoDB engine
ALTER TABLE `stock_in` ENGINE = InnoDB;

-- 2. Remove orphaned documents whose stock_in_id does not exist in stock_in
DELETE FROM `stock_in_documents` 
WHERE `stock_in_id` NOT IN (SELECT `id` FROM `stock_in`);

-- 3. Add Foreign Key Constraint with ON DELETE CASCADE
ALTER TABLE `stock_in_documents` 
ADD CONSTRAINT `fk_stock_in_documents_stock_in` 
FOREIGN KEY (`stock_in_id`) REFERENCES `stock_in` (`id`) 
ON DELETE CASCADE;
