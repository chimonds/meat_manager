-- Production script for Laravel migration 2026_12_05_054333_add_live_animals_to_sales_table
-- Animals sold alive: the delivery they came from and their positions in it.
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_12_05_054333_add_live_animals_to_sales_table';

ALTER TABLE `sales` ADD COLUMN IF NOT EXISTS `lot_id` varchar(40) null;
ALTER TABLE `sales` ADD COLUMN IF NOT EXISTS `animals` json null;
CREATE INDEX IF NOT EXISTS `sales_lot_id_index` ON `sales` (`lot_id`);

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_12_05_054333_add_live_animals_to_sales_table' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_05_054333_add_live_animals_to_sales_table');
