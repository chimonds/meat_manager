-- Production script for Laravel migration 2026_11_30_172125_create_personal_access_tokens_table
-- Sign-in tokens for the Android app (Laravel Sanctum).
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_11_30_172125_create_personal_access_tokens_table';

CREATE TABLE IF NOT EXISTS `personal_access_tokens` (`id` bigint unsigned not null auto_increment primary key, `tokenable_type` varchar(255) not null, `tokenable_id` bigint unsigned not null, `name` text not null, `token` varchar(64) not null, `abilities` text null, `last_used_at` timestamp null, `expires_at` timestamp null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `personal_access_tokens_tokenable_type_tokenable_id_index` ON `personal_access_tokens` (`tokenable_type`, `tokenable_id`);
CREATE UNIQUE INDEX IF NOT EXISTS `personal_access_tokens_token_unique` ON `personal_access_tokens` (`token`);
CREATE INDEX IF NOT EXISTS `personal_access_tokens_expires_at_index` ON `personal_access_tokens` (`expires_at`);

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_11_30_172125_create_personal_access_tokens_table' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_30_172125_create_personal_access_tokens_table');
