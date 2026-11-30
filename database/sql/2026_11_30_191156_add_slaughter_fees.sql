-- Production script for Laravel migration 2026_11_30_191156_add_slaughter_fees
-- Slaughter fees: fee rates per animal type, service providers, the providers on each
-- slaughter, the fees owed and the payments made to providers.
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_11_30_191156_add_slaughter_fees';

ALTER TABLE `animal_types` ADD COLUMN IF NOT EXISTS `fee_owner` decimal(14, 2) not null default '0';
ALTER TABLE `animal_types` ADD COLUMN IF NOT EXISTS `fee_slaughter` decimal(14, 2) not null default '0';
ALTER TABLE `animal_types` ADD COLUMN IF NOT EXISTS `fee_vet` decimal(14, 2) not null default '0';
CREATE TABLE IF NOT EXISTS `service_providers` (`id` varchar(40) not null, `name` varchar(120) not null, `role` varchar(20) not null, `phone` varchar(40) null, `active` tinyint(1) not null default '1', `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `service_providers_role_index` ON `service_providers` (`role`);
ALTER TABLE `slaughters` ADD COLUMN IF NOT EXISTS `owner_id` varchar(40) null;
ALTER TABLE `slaughters` ADD COLUMN IF NOT EXISTS `slaughterer_id` varchar(40) null;
ALTER TABLE `slaughters` ADD COLUMN IF NOT EXISTS `vet_id` varchar(40) null;
CREATE TABLE IF NOT EXISTS `fee_payments` (`id` varchar(40) not null, `provider_id` varchar(40) null, `date` date not null, `amount` decimal(14, 2) not null default '0', `method` varchar(30) null, `note` varchar(255) null, `entered_by` varchar(120) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `fee_payments_provider_id_index` ON `fee_payments` (`provider_id`);
CREATE INDEX IF NOT EXISTS `fee_payments_date_index` ON `fee_payments` (`date`);
CREATE TABLE IF NOT EXISTS `slaughter_fees` (`id` varchar(40) not null, `slaughter_id` varchar(40) not null, `date` date not null, `animal` varchar(40) not null default 'goat', `kind` varchar(20) not null, `provider_id` varchar(40) null, `amount` decimal(14, 2) not null default '0', `payment_id` varchar(40) null, `entered_by` varchar(120) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE UNIQUE INDEX IF NOT EXISTS `slaughter_fees_slaughter_id_kind_unique` ON `slaughter_fees` (`slaughter_id`, `kind`);
CREATE INDEX IF NOT EXISTS `slaughter_fees_slaughter_id_index` ON `slaughter_fees` (`slaughter_id`);
CREATE INDEX IF NOT EXISTS `slaughter_fees_date_index` ON `slaughter_fees` (`date`);
CREATE INDEX IF NOT EXISTS `slaughter_fees_provider_id_index` ON `slaughter_fees` (`provider_id`);
CREATE INDEX IF NOT EXISTS `slaughter_fees_payment_id_index` ON `slaughter_fees` (`payment_id`);

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_11_30_191156_add_slaughter_fees' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_30_191156_add_slaughter_fees');
