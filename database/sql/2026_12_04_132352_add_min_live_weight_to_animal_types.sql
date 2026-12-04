-- Production script for Laravel migration 2026_12_04_132352_add_min_live_weight_to_animal_types
-- The lightest live weight at which an animal of a type may be slaughtered (empty = no minimum).
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_12_04_132352_add_min_live_weight_to_animal_types';

ALTER TABLE `animal_types` ADD COLUMN IF NOT EXISTS `min_live_kg` decimal(8, 3) null;

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_12_04_132352_add_min_live_weight_to_animal_types' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_04_132352_add_min_live_weight_to_animal_types');
