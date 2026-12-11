-- Production script for Laravel migration 2026_12_11_155748_add_price_lists_to_roles_and_sales
-- Price lists a role may sell with, and the price list each sale was priced from.
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_12_11_155748_add_price_lists_to_roles_and_sales';

ALTER TABLE `roles` ADD COLUMN IF NOT EXISTS `price_lists` json null;
ALTER TABLE `sales` ADD COLUMN IF NOT EXISTS `price_list_id` varchar(40) null;

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_12_11_155748_add_price_lists_to_roles_and_sales' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_11_155748_add_price_lists_to_roles_and_sales');
