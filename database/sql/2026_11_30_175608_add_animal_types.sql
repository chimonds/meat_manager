-- Production script for Laravel migration 2026_11_30_175608_add_animal_types
-- Animal types (goat, sheep, cow, ...). Each delivery is of one animal type; stock, prices and
-- costs are kept per animal type. Everything recorded before this is goat.
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_11_30_175608_add_animal_types';
--
-- Step 4 moves the price list prices and then removes their old columns. Running the script
-- again is harmless, but take a backup first:  mysqldump <database> price_lists settings > before_animal_types.sql

-- 1. The animal types table.
CREATE TABLE IF NOT EXISTS `animal_types` (
  `id` varchar(40) NOT NULL,
  `name` varchar(60) NOT NULL,
  `carcass_pct` decimal(5, 2) NOT NULL DEFAULT '60',
  `tripe_max_kg` decimal(8, 3) NULL,
  `yield_low` decimal(5, 2) NOT NULL DEFAULT '45',
  `yield_high` decimal(5, 2) NOT NULL DEFAULT '60',
  `alloc_carcass` decimal(5, 2) NOT NULL DEFAULT '100',
  `alloc_tripe` decimal(5, 2) NOT NULL DEFAULT '0',
  `alloc_head` decimal(5, 2) NOT NULL DEFAULT '0',
  `at` bigint unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) DEFAULT CHARACTER SET utf8mb4 COLLATE 'utf8mb4_unicode_ci';

-- 2. Goat, sheep and cow, each starting with the cost split used so far (Profit and loss page),
--    or 100 / 0 / 0 when none was saved.
SET @alloc := (SELECT `value` FROM `settings` WHERE `id` = 'costalloc');
SET @has_split := @alloc IS NOT NULL AND JSON_VALUE(@alloc, '$.c') IS NOT NULL;
SET @c := IF(@has_split, JSON_VALUE(@alloc, '$.c'), 100);
SET @t := IF(@has_split, COALESCE(JSON_VALUE(@alloc, '$.t'), 0), 0);
SET @h := IF(@has_split, COALESCE(JSON_VALUE(@alloc, '$.h'), 0), 0);
SET @now := FLOOR(UNIX_TIMESTAMP(NOW(3)) * 1000);
INSERT IGNORE INTO `animal_types`
  (`id`, `name`, `carcass_pct`, `tripe_max_kg`, `yield_low`, `yield_high`, `alloc_carcass`, `alloc_tripe`, `alloc_head`, `at`)
VALUES
  ('goat', 'Goat', 60, 6, 45, 60, @c, @t, @h, @now),
  ('sheep', 'Sheep', 60, 8, 40, 55, @c, @t, @h, @now + 1),
  ('cow', 'Cow', 65, 40, 48, 62, @c, @t, @h, @now + 2);

-- 3. The animal type of each delivery, slaughter, sale, stock adjustment and transfer (existing records: goat).
ALTER TABLE `lots` ADD COLUMN IF NOT EXISTS `animal` varchar(40) NOT NULL DEFAULT 'goat';
CREATE INDEX IF NOT EXISTS `lots_animal_index` ON `lots` (`animal`);
ALTER TABLE `slaughters` ADD COLUMN IF NOT EXISTS `animal` varchar(40) NOT NULL DEFAULT 'goat';
CREATE INDEX IF NOT EXISTS `slaughters_animal_index` ON `slaughters` (`animal`);
ALTER TABLE `sales` ADD COLUMN IF NOT EXISTS `animal` varchar(40) NOT NULL DEFAULT 'goat';
CREATE INDEX IF NOT EXISTS `sales_animal_index` ON `sales` (`animal`);
ALTER TABLE `stock_adjustments` ADD COLUMN IF NOT EXISTS `animal` varchar(40) NOT NULL DEFAULT 'goat';
CREATE INDEX IF NOT EXISTS `stock_adjustments_animal_index` ON `stock_adjustments` (`animal`);
ALTER TABLE `stock_transfers` ADD COLUMN IF NOT EXISTS `animal` varchar(40) NOT NULL DEFAULT 'goat';
CREATE INDEX IF NOT EXISTS `stock_transfers_animal_index` ON `stock_transfers` (`animal`);

-- 4. Price lists: one price per item becomes one price per animal type and item.
--    The prices saved so far were goat prices: {"goat": {"Carcass": 700, "Head": 400, ...}}.
--    Items with no price are left out, as the app writes them.
ALTER TABLE `price_lists` ADD COLUMN IF NOT EXISTS `prices` json NULL;
-- Only while the old price columns exist, so running this script again is harmless.
SET @old_prices := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'price_lists' AND COLUMN_NAME = 'carcass');
SET @move_prices := IF(@old_prices > 0, 'UPDATE `price_lists` SET `prices` = IF(
  COALESCE(`carcass`, `head`, `skin`, `tripe`, `other`) IS NULL,
  ''{}'',
  JSON_OBJECT(''goat'', JSON_MERGE_PATCH(
    IF(`carcass` IS NULL, ''{}'', JSON_OBJECT(''Carcass'', `carcass` + 0)),
    IF(`head` IS NULL, ''{}'', JSON_OBJECT(''Head'', `head` + 0)),
    IF(`skin` IS NULL, ''{}'', JSON_OBJECT(''Skin'', `skin` + 0)),
    IF(`tripe` IS NULL, ''{}'', JSON_OBJECT(''Tripe'', `tripe` + 0)),
    IF(`other` IS NULL, ''{}'', JSON_OBJECT(''Other'', `other` + 0))
  ))
)', 'DO 0');
EXECUTE IMMEDIATE @move_prices;
ALTER TABLE `price_lists`
  DROP COLUMN IF EXISTS `carcass`,
  DROP COLUMN IF EXISTS `head`,
  DROP COLUMN IF EXISTS `skin`,
  DROP COLUMN IF EXISTS `tripe`,
  DROP COLUMN IF EXISTS `other`;

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_11_30_175608_add_animal_types' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_30_175608_add_animal_types');
