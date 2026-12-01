-- Production script for Laravel migration 2026_12_01_085252_create_adjustment_reasons_table
-- The reasons offered when stock in a cold room is removed or added, changed by an administrator on
-- the Settings page. Starts with the reasons the form offered until now.
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_12_01_085252_create_adjustment_reasons_table';

CREATE TABLE IF NOT EXISTS `adjustment_reasons` (`id` varchar(40) not null, `name` varchar(80) not null, `direction` varchar(10) not null default 'both', `needs_detail` tinyint(1) not null default '0', `position` int not null default '0', `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

-- Starting reasons; ones already there (from an earlier run, or changed since) are left alone.
SET @now := FLOOR(UNIX_TIMESTAMP(NOW(3)) * 1000);
INSERT IGNORE INTO `adjustment_reasons` (`id`, `name`, `direction`, `needs_detail`, `position`, `at`)
VALUES
  ('waste', 'Waste', 'out', 0, 1, @now),
  ('takehome', 'Take home', 'out', 0, 2, @now + 1),
  ('correction', 'Count correction', 'both', 0, 3, @now + 2),
  ('found', 'Found stock', 'in', 0, 4, @now + 3),
  ('other', 'Other', 'both', 1, 5, @now + 4);

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_12_01_085252_create_adjustment_reasons_table' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_01_085252_create_adjustment_reasons_table');
