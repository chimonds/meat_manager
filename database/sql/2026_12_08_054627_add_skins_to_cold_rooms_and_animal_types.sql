-- Production script for Laravel migration 2026_12_08_054627_add_skins_to_cold_rooms_and_animal_types
-- Skins are kept in cold rooms like heads: opening skins and their cost on cold rooms,
-- and the share of an animal's purchase cost charged to its skin (0 for existing types).
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_12_08_054627_add_skins_to_cold_rooms_and_animal_types';

ALTER TABLE `cold_rooms` ADD COLUMN IF NOT EXISTS `opening_skins` decimal(10, 0) null;
ALTER TABLE `cold_rooms` ADD COLUMN IF NOT EXISTS `opening_skins_cost` decimal(14, 2) null;
ALTER TABLE `animal_types` ADD COLUMN IF NOT EXISTS `alloc_skin` decimal(5, 2) not null default '0';

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_12_08_054627_add_skins_to_cold_rooms_and_animal_types' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_08_054627_add_skins_to_cold_rooms_and_animal_types');
