-- Production script for Laravel migration 2026_12_13_202233_create_mpesa_transactions_table
-- M-Pesa transactions uploaded from the "Merchant Account" sheet of an M-Pesa statement.
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_12_13_202233_create_mpesa_transactions_table';

CREATE TABLE IF NOT EXISTS `mpesa_transactions` (
  `id` varchar(40) not null,
  `receipt_no` varchar(40) not null,
  `completion_time` datetime null,
  `details` varchar(255) null,
  `transaction_status` varchar(60) null,
  `paid_in` decimal(14, 2) not null default '0',
  `withdrawn` decimal(14, 2) not null default '0',
  `transaction_type` varchar(120) null,
  `entered_by` varchar(120) null,
  `at` bigint unsigned not null default '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `mpesa_transactions_receipt_no_unique` (`receipt_no`),
  KEY `mpesa_transactions_completion_time_index` (`completion_time`),
  KEY `mpesa_transactions_at_index` (`at`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE 'utf8mb4_unicode_ci';

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_12_13_202233_create_mpesa_transactions_table' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_13_202233_create_mpesa_transactions_table');
