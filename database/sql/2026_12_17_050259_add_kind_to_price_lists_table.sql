-- Production script for Laravel migration 2026_12_17_050259_add_kind_to_price_lists_table
-- Whether a price list is for retail or wholesale. Lists saved before there was a choice are retail.
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_12_17_050259_add_kind_to_price_lists_table';

ALTER TABLE `price_lists` ADD COLUMN IF NOT EXISTS `kind` varchar(10) not null default 'retail';

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_12_17_050259_add_kind_to_price_lists_table' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_17_050259_add_kind_to_price_lists_table');
