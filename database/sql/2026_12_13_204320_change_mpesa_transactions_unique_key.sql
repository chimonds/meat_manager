-- Production script for Laravel migration 2026_12_13_204320_change_mpesa_transactions_unique_key
-- A payment and the M-Pesa charge on it share a receipt number, so a row is now the receipt number with its amounts.
-- Run after 2026_12_13_202233_create_mpesa_transactions_table.sql.
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_12_13_204320_change_mpesa_transactions_unique_key';

CREATE UNIQUE INDEX IF NOT EXISTS `mpesa_transactions_receipt_amounts_unique` ON `mpesa_transactions` (`receipt_no`, `paid_in`, `withdrawn`);
DROP INDEX IF EXISTS `mpesa_transactions_receipt_no_unique` ON `mpesa_transactions`;
CREATE INDEX IF NOT EXISTS `mpesa_transactions_receipt_no_index` ON `mpesa_transactions` (`receipt_no`);

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_12_13_204320_change_mpesa_transactions_unique_key' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_13_204320_change_mpesa_transactions_unique_key');
