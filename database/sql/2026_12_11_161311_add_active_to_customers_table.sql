-- Production script for Laravel migration 2026_12_11_161311_add_active_to_customers_table
-- Customers can be switched off: no new sales to them. Every existing customer stays active.
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_12_11_161311_add_active_to_customers_table';

ALTER TABLE `customers` ADD COLUMN IF NOT EXISTS `active` tinyint(1) not null default '1';

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_12_11_161311_add_active_to_customers_table' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_11_161311_add_active_to_customers_table');
