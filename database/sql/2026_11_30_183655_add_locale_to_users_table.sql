-- Production script for Laravel migration 2026_11_30_183655_add_locale_to_users_table
-- Each person's language (English or Swahili) for the web page and the Android app.
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_11_30_183655_add_locale_to_users_table';

ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `locale` varchar(10) not null default 'en' after `active`;

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_11_30_183655_add_locale_to_users_table' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_30_183655_add_locale_to_users_table');
