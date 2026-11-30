-- Production script for Laravel migration 2026_11_30_000001_create_butchery_tables
-- The Butchery log tables: deliveries, slaughters, stock, sales, payments, customers, prices,
-- expenses, checklist, roles and settings, plus the admin/role/active columns on users.
-- Already applied?  SELECT * FROM migrations WHERE migration = '2026_11_30_000001_create_butchery_tables';

CREATE TABLE IF NOT EXISTS `cold_rooms` (`id` varchar(40) not null, `name` varchar(120) not null, `opening_carcass_kg` decimal(10, 3) null, `opening_tripe_kg` decimal(10, 3) null, `opening_heads` decimal(10, 0) null, `opening_carcass_cost` decimal(14, 2) null, `opening_tripe_cost` decimal(14, 2) null, `opening_heads_cost` decimal(14, 2) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE TABLE IF NOT EXISTS `suppliers` (`id` varchar(40) not null, `name` varchar(160) not null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE TABLE IF NOT EXISTS `lots` (`id` varchar(40) not null, `date` date not null, `code` varchar(40) null, `supplier` varchar(160) null, `goat_count` int unsigned not null default '0', `live_kg` decimal(10, 3) not null default '0', `cost` decimal(14, 2) not null default '0', `weights` json null, `tags` json null, `genders` json null, `conditions` json null, `entered_by` varchar(120) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `lots_date_index` ON `lots` (`date`);
CREATE INDEX IF NOT EXISTS `lots_supplier_index` ON `lots` (`supplier`);
CREATE INDEX IF NOT EXISTS `lots_at_index` ON `lots` (`at`);
CREATE TABLE IF NOT EXISTS `slaughters` (`id` varchar(40) not null, `date` date not null, `lot_id` varchar(40) null, `goat_index` int unsigned not null default '0', `tag` varchar(60) null, `live_kg` decimal(10, 3) not null default '0', `carcass_kg` decimal(10, 3) not null default '0', `tripe_kg` decimal(10, 3) not null default '0', `condemned` tinyint(1) not null default '0', `cold_room_id` varchar(40) null, `entered_by` varchar(120) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `slaughters_date_index` ON `slaughters` (`date`);
CREATE INDEX IF NOT EXISTS `slaughters_lot_id_index` ON `slaughters` (`lot_id`);
CREATE INDEX IF NOT EXISTS `slaughters_tag_index` ON `slaughters` (`tag`);
CREATE INDEX IF NOT EXISTS `slaughters_cold_room_id_index` ON `slaughters` (`cold_room_id`);
CREATE INDEX IF NOT EXISTS `slaughters_at_index` ON `slaughters` (`at`);
CREATE TABLE IF NOT EXISTS `goat_claims` (`id` varchar(40) not null, `claimed` tinyint(1) not null default '0', `lease_holder` varchar(120) null, `lease_expires` bigint unsigned not null default '0', `entered_by` varchar(120) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `goat_claims_at_index` ON `goat_claims` (`at`);
CREATE TABLE IF NOT EXISTS `price_lists` (`id` varchar(40) not null, `name` varchar(120) not null, `carcass` decimal(14, 2) null, `head` decimal(14, 2) null, `skin` decimal(14, 2) null, `tripe` decimal(14, 2) null, `other` decimal(14, 2) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE TABLE IF NOT EXISTS `sales_reps` (`id` varchar(40) not null, `name` varchar(120) not null, `cold_room_id` varchar(40) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `sales_reps_cold_room_id_index` ON `sales_reps` (`cold_room_id`);
CREATE TABLE IF NOT EXISTS `customers` (`id` varchar(40) not null, `name` varchar(160) not null, `phone` varchar(40) null, `opening_balance` decimal(14, 2) null, `credit_limit` decimal(14, 2) null, `sales_rep_id` varchar(40) null, `price_list_id` varchar(40) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `customers_name_index` ON `customers` (`name`);
CREATE INDEX IF NOT EXISTS `customers_sales_rep_id_index` ON `customers` (`sales_rep_id`);
CREATE INDEX IF NOT EXISTS `customers_price_list_id_index` ON `customers` (`price_list_id`);
CREATE TABLE IF NOT EXISTS `sales` (`id` varchar(40) not null, `date` date not null, `customer_id` varchar(40) null, `sales_rep_id` varchar(40) null, `cold_room_id` varchar(40) null, `item` varchar(20) not null, `qty` decimal(10, 3) not null default '0', `unit` varchar(10) null, `price` decimal(14, 2) not null default '0', `total` decimal(14, 2) not null default '0', `paid` decimal(14, 2) not null default '0', `entered_by` varchar(120) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `sales_date_index` ON `sales` (`date`);
CREATE INDEX IF NOT EXISTS `sales_customer_id_index` ON `sales` (`customer_id`);
CREATE INDEX IF NOT EXISTS `sales_sales_rep_id_index` ON `sales` (`sales_rep_id`);
CREATE INDEX IF NOT EXISTS `sales_cold_room_id_index` ON `sales` (`cold_room_id`);
CREATE INDEX IF NOT EXISTS `sales_at_index` ON `sales` (`at`);
CREATE TABLE IF NOT EXISTS `sale_adjustments` (`id` varchar(40) not null, `sale_id` varchar(40) null, `customer_id` varchar(40) null, `sales_rep_id` varchar(40) null, `date` date not null, `type` varchar(10) not null, `amount` decimal(14, 2) not null default '0', `reason` varchar(255) null, `entered_by` varchar(120) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `sale_adjustments_sale_id_index` ON `sale_adjustments` (`sale_id`);
CREATE INDEX IF NOT EXISTS `sale_adjustments_customer_id_index` ON `sale_adjustments` (`customer_id`);
CREATE INDEX IF NOT EXISTS `sale_adjustments_sales_rep_id_index` ON `sale_adjustments` (`sales_rep_id`);
CREATE INDEX IF NOT EXISTS `sale_adjustments_date_index` ON `sale_adjustments` (`date`);
CREATE INDEX IF NOT EXISTS `sale_adjustments_at_index` ON `sale_adjustments` (`at`);
CREATE TABLE IF NOT EXISTS `payments` (`id` varchar(40) not null, `date` date not null, `customer_id` varchar(40) null, `amount` decimal(14, 2) not null default '0', `method` varchar(30) null, `note` varchar(255) null, `entered_by` varchar(120) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `payments_date_index` ON `payments` (`date`);
CREATE INDEX IF NOT EXISTS `payments_customer_id_index` ON `payments` (`customer_id`);
CREATE INDEX IF NOT EXISTS `payments_at_index` ON `payments` (`at`);
CREATE TABLE IF NOT EXISTS `stock_adjustments` (`id` varchar(40) not null, `cold_room_id` varchar(40) null, `item` varchar(20) not null, `qty` decimal(10, 3) not null default '0', `cost` decimal(14, 2) not null default '0', `date` date not null, `reason` varchar(255) null, `entered_by` varchar(120) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `stock_adjustments_cold_room_id_index` ON `stock_adjustments` (`cold_room_id`);
CREATE INDEX IF NOT EXISTS `stock_adjustments_date_index` ON `stock_adjustments` (`date`);
CREATE INDEX IF NOT EXISTS `stock_adjustments_at_index` ON `stock_adjustments` (`at`);
CREATE TABLE IF NOT EXISTS `stock_transfers` (`id` varchar(40) not null, `from_cold_room_id` varchar(40) null, `to_cold_room_id` varchar(40) null, `item` varchar(20) not null, `qty` decimal(10, 3) not null default '0', `date` date not null, `reason` varchar(255) null, `entered_by` varchar(120) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `stock_transfers_from_cold_room_id_index` ON `stock_transfers` (`from_cold_room_id`);
CREATE INDEX IF NOT EXISTS `stock_transfers_to_cold_room_id_index` ON `stock_transfers` (`to_cold_room_id`);
CREATE INDEX IF NOT EXISTS `stock_transfers_date_index` ON `stock_transfers` (`date`);
CREATE INDEX IF NOT EXISTS `stock_transfers_at_index` ON `stock_transfers` (`at`);
CREATE TABLE IF NOT EXISTS `expense_categories` (`id` varchar(40) not null, `name` varchar(120) not null, `parent_id` varchar(40) null, `is_group` tinyint(1) not null default '0', `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `expense_categories_parent_id_index` ON `expense_categories` (`parent_id`);
CREATE TABLE IF NOT EXISTS `expenses` (`id` varchar(40) not null, `date` date not null, `category_id` varchar(40) null, `amount` decimal(14, 2) not null default '0', `note` varchar(255) null, `entered_by` varchar(120) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `expenses_date_index` ON `expenses` (`date`);
CREATE INDEX IF NOT EXISTS `expenses_category_id_index` ON `expenses` (`category_id`);
CREATE INDEX IF NOT EXISTS `expenses_at_index` ON `expenses` (`at`);
CREATE TABLE IF NOT EXISTS `checklist_items` (`id` varchar(40) not null, `name` varchar(255) not null, `when_slot` varchar(30) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE TABLE IF NOT EXISTS `checklist_done` (`id` varchar(40) not null, `date` date not null, `item_id` varchar(40) null, `entered_by` varchar(120) null, `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE INDEX IF NOT EXISTS `checklist_done_date_index` ON `checklist_done` (`date`);
CREATE INDEX IF NOT EXISTS `checklist_done_item_id_index` ON `checklist_done` (`item_id`);
CREATE INDEX IF NOT EXISTS `checklist_done_at_index` ON `checklist_done` (`at`);
CREATE TABLE IF NOT EXISTS `roles` (`id` varchar(40) not null, `name` varchar(120) not null, `perms` json null, `manage` tinyint(1) not null default '0', `at` bigint unsigned not null default '0', primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE TABLE IF NOT EXISTS `settings` (`id` varchar(40) not null, `value` json null, primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
CREATE TABLE IF NOT EXISTS `collection_versions` (`name` varchar(40) not null, `version` bigint unsigned not null default '0', primary key (`name`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `is_admin` tinyint(1) not null default '0' after `password`;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `role` varchar(40) null after `is_admin`;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `role_at` bigint unsigned null after `role`;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `last_seen_at` bigint unsigned null after `role_at`;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `active` tinyint(1) not null default '1' after `last_seen_at`;

-- Record it as applied, so `php artisan migrate` will not run it again.
INSERT INTO `migrations` (`migration`, `batch`)
SELECT `m`.`migration`, `m`.`batch` FROM (SELECT '2026_11_30_000001_create_butchery_tables' AS `migration`, COALESCE(MAX(`batch`), 0) + 1 AS `batch` FROM `migrations`) AS `m`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_30_000001_create_butchery_tables');
