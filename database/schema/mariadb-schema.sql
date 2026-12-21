/*M!999999\- enable the sandbox mode */ 
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `accessories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `accessories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `accessories_organization_id_name_unique` (`organization_id`,`name`),
  UNIQUE KEY `accessories_public_id_unique` (`public_id`),
  KEY `accessories_tenant_id_foreign` (`tenant_id`),
  CONSTRAINT `accessories_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `accessories_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `activity_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `activity_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `organization_id` bigint(20) unsigned DEFAULT NULL,
  `log_name` varchar(255) DEFAULT NULL,
  `event` varchar(255) DEFAULT NULL,
  `description` text NOT NULL,
  `subject_type` varchar(255) DEFAULT NULL,
  `subject_id` bigint(20) unsigned DEFAULT NULL,
  `actor_type` varchar(20) NOT NULL,
  `actor_via` varchar(120) DEFAULT NULL,
  `causer_type` varchar(255) DEFAULT NULL,
  `causer_id` bigint(20) unsigned DEFAULT NULL,
  `impersonator_id` bigint(20) unsigned DEFAULT NULL,
  `properties` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`properties`)),
  `batch_uuid` uuid DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(512) DEFAULT NULL,
  `request_id` uuid DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `activity_log_public_id_unique` (`public_id`),
  KEY `subject` (`subject_type`,`subject_id`),
  KEY `causer` (`causer_type`,`causer_id`),
  KEY `activity_log_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  KEY `activity_log_tenant_id_index` (`tenant_id`),
  KEY `activity_log_organization_id_index` (`organization_id`),
  KEY `activity_log_log_name_index` (`log_name`),
  KEY `activity_log_batch_uuid_index` (`batch_uuid`),
  KEY `activity_log_request_id_index` (`request_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `api_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `api_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `name` varchar(80) NOT NULL,
  `token_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `previous_token_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `previous_expires_at` timestamp NULL DEFAULT NULL,
  `rotated_at` timestamp NULL DEFAULT NULL,
  `permissions` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`permissions`)),
  `organization_id` bigint(20) unsigned DEFAULT NULL,
  `created_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `revoked_at` timestamp NULL DEFAULT NULL,
  `revoked_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `last_used_ip` varchar(45) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `api_tokens_tenant_id_name_unique` (`tenant_id`,`name`),
  UNIQUE KEY `api_tokens_public_id_unique` (`public_id`),
  UNIQUE KEY `api_tokens_token_hash_unique` (`token_hash`),
  KEY `api_tokens_organization_id_foreign` (`organization_id`),
  KEY `api_tokens_created_by_user_id_foreign` (`created_by_user_id`),
  KEY `api_tokens_revoked_by_user_id_foreign` (`revoked_by_user_id`),
  KEY `api_tokens_previous_token_hash_index` (`previous_token_hash`),
  CONSTRAINT `api_tokens_created_by_user_id_foreign` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `api_tokens_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `api_tokens_revoked_by_user_id_foreign` FOREIGN KEY (`revoked_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `api_tokens_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_custody`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_custody` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `asset_id` bigint(20) unsigned NOT NULL,
  `employee_id` bigint(20) unsigned DEFAULT NULL,
  `status_id` bigint(20) unsigned DEFAULT NULL,
  `status` varchar(20) NOT NULL,
  `employee_snapshot` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`employee_snapshot`)),
  `location_snapshot` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`location_snapshot`)),
  `asset_snapshot_start` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`asset_snapshot_start`)),
  `asset_snapshot_end` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`asset_snapshot_end`)),
  `accessories` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`accessories`)),
  `accessories_missing` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`accessories_missing`)),
  `due_back_on` date DEFAULT NULL,
  `loan_reminded_on` date DEFAULT NULL,
  `started_at` timestamp NOT NULL,
  `ended_at` timestamp NULL DEFAULT NULL,
  `started_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `ended_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `start_note` text DEFAULT NULL,
  `end_note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `asset_custody_tenant_id_foreign` (`tenant_id`),
  KEY `asset_custody_organization_id_foreign` (`organization_id`),
  KEY `asset_custody_status_id_foreign` (`status_id`),
  KEY `asset_custody_started_by_user_id_foreign` (`started_by_user_id`),
  KEY `asset_custody_ended_by_user_id_foreign` (`ended_by_user_id`),
  KEY `asset_custody_asset_id_ended_at_index` (`asset_id`,`ended_at`),
  KEY `asset_custody_employee_id_ended_at_index` (`employee_id`,`ended_at`),
  CONSTRAINT `asset_custody_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`),
  CONSTRAINT `asset_custody_employee_id_foreign` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`),
  CONSTRAINT `asset_custody_ended_by_user_id_foreign` FOREIGN KEY (`ended_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `asset_custody_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `asset_custody_started_by_user_id_foreign` FOREIGN KEY (`started_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `asset_custody_status_id_foreign` FOREIGN KEY (`status_id`) REFERENCES `asset_statuses` (`id`) ON DELETE SET NULL,
  CONSTRAINT `asset_custody_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_fields`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_fields` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `applies_to` varchar(20) NOT NULL DEFAULT 'equipment',
  `asset_type_id` bigint(20) unsigned DEFAULT NULL,
  `key` varchar(60) NOT NULL,
  `label` varchar(100) NOT NULL,
  `help` varchar(255) DEFAULT NULL,
  `kind` varchar(20) NOT NULL,
  `options` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`options`)),
  `required` tinyint(1) NOT NULL DEFAULT 0,
  `sort` smallint(5) unsigned NOT NULL DEFAULT 1000,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `asset_fields_tenant_id_key_unique` (`tenant_id`,`key`),
  UNIQUE KEY `asset_fields_public_id_unique` (`public_id`),
  KEY `asset_fields_asset_type_id_foreign` (`asset_type_id`),
  CONSTRAINT `asset_fields_asset_type_id_foreign` FOREIGN KEY (`asset_type_id`) REFERENCES `asset_types` (`id`),
  CONSTRAINT `asset_fields_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_share_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_share_codes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(16) NOT NULL,
  `asset_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `asset_share_codes_code_unique` (`code`),
  UNIQUE KEY `asset_share_codes_asset_id_unique` (`asset_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_statuses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_statuses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `name` varchar(60) NOT NULL,
  `color` varchar(7) NOT NULL DEFAULT '#6b7280',
  `role` varchar(20) DEFAULT NULL,
  `sort` smallint(5) unsigned NOT NULL DEFAULT 0,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `asset_statuses_tenant_id_name_unique` (`tenant_id`,`name`),
  UNIQUE KEY `asset_statuses_public_id_unique` (`public_id`),
  UNIQUE KEY `asset_statuses_tenant_id_role_unique` (`tenant_id`,`role`),
  CONSTRAINT `asset_statuses_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_tag_ranges`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_tag_ranges` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `asset_tag_series_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `first_number` bigint(20) unsigned NOT NULL,
  `last_number` bigint(20) unsigned NOT NULL,
  `note` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `asset_tag_ranges_tenant_id_foreign` (`tenant_id`),
  KEY `asset_tag_ranges_organization_id_foreign` (`organization_id`),
  KEY `asset_tag_ranges_asset_tag_series_id_foreign` (`asset_tag_series_id`),
  KEY `asset_tag_ranges_user_id_index` (`user_id`),
  CONSTRAINT `asset_tag_ranges_asset_tag_series_id_foreign` FOREIGN KEY (`asset_tag_series_id`) REFERENCES `asset_tag_series` (`id`) ON DELETE CASCADE,
  CONSTRAINT `asset_tag_ranges_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `asset_tag_ranges_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `asset_tag_ranges_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_tag_series`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_tag_series` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `name` varchar(100) NOT NULL,
  `kind` varchar(20) NOT NULL DEFAULT 'numbered',
  `prefix` varchar(30) NOT NULL DEFAULT '',
  `suffix` varchar(30) NOT NULL DEFAULT '',
  `padding` tinyint(3) unsigned NOT NULL DEFAULT 5,
  `start_number` bigint(20) unsigned NOT NULL DEFAULT 1,
  `end_number` bigint(20) unsigned DEFAULT NULL,
  `next_number` bigint(20) unsigned NOT NULL DEFAULT 1,
  `default_for_user_id` bigint(20) unsigned DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `asset_tag_series_organization_id_name_unique` (`organization_id`,`name`),
  UNIQUE KEY `asset_tag_series_public_id_unique` (`public_id`),
  KEY `asset_tag_series_tenant_id_foreign` (`tenant_id`),
  KEY `asset_tag_series_default_for_user_id_foreign` (`default_for_user_id`),
  CONSTRAINT `asset_tag_series_default_for_user_id_foreign` FOREIGN KEY (`default_for_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `asset_tag_series_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `asset_tag_series_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asset_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_types` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `key` varchar(40) DEFAULT NULL,
  `name` varchar(80) NOT NULL,
  `sort` smallint(5) unsigned NOT NULL DEFAULT 1000,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `asset_types_public_id_unique` (`public_id`),
  UNIQUE KEY `asset_types_tenant_id_name_unique` (`tenant_id`,`name`),
  CONSTRAINT `asset_types_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `assets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `assets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `asset_type_id` bigint(20) unsigned NOT NULL,
  `manufacturer_id` bigint(20) unsigned DEFAULT NULL,
  `model` varchar(255) DEFAULT NULL,
  `device_model_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) DEFAULT NULL,
  `serial_number` varchar(255) DEFAULT NULL,
  `asset_tag` varchar(100) DEFAULT NULL,
  `asset_tag_series_id` bigint(20) unsigned DEFAULT NULL,
  `status_id` bigint(20) unsigned NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'in_stock',
  `condition` varchar(20) DEFAULT NULL,
  `location_id` bigint(20) unsigned DEFAULT NULL,
  `room_id` bigint(20) unsigned DEFAULT NULL,
  `cluster_id` bigint(20) unsigned DEFAULT NULL,
  `department_id` bigint(20) unsigned DEFAULT NULL,
  `is_loaner` tinyint(1) NOT NULL DEFAULT 0,
  `purchased_at` date DEFAULT NULL,
  `end_of_life_on` date DEFAULT NULL,
  `purchase_price` decimal(12,2) DEFAULT NULL,
  `vendor_id` bigint(20) unsigned DEFAULT NULL,
  `warranty_contract_id` bigint(20) unsigned DEFAULT NULL,
  `order_number` varchar(255) DEFAULT NULL,
  `warranty_expires_at` date DEFAULT NULL,
  `specs` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`specs`)),
  `identifiers` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`identifiers`)),
  `custom` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`custom`)),
  `notes` text DEFAULT NULL,
  `disposed_at` timestamp NULL DEFAULT NULL,
  `disposal_method` varchar(20) DEFAULT NULL,
  `disposal_reference` varchar(255) DEFAULT NULL,
  `disposal_vendor_id` bigint(20) unsigned DEFAULT NULL,
  `data_sanitized_at` timestamp NULL DEFAULT NULL,
  `data_sanitization_method` varchar(255) DEFAULT NULL,
  `data_sanitized_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `label_printed_at` timestamp NULL DEFAULT NULL,
  `port_count` smallint(5) unsigned DEFAULT NULL,
  `rack_id` bigint(20) unsigned DEFAULT NULL,
  `rack_u` tinyint(3) unsigned DEFAULT NULL,
  `rack_units` tinyint(3) unsigned DEFAULT NULL,
  `rack_depth` varchar(4) DEFAULT NULL,
  `rack_face` varchar(5) DEFAULT NULL,
  `rack_side` varchar(5) DEFAULT NULL,
  `rack_role` varchar(20) DEFAULT NULL,
  `shelf_id` bigint(20) unsigned DEFAULT NULL,
  `power_watts` int(10) unsigned DEFAULT NULL,
  `power_capacity_w` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `assets_public_id_unique` (`public_id`),
  UNIQUE KEY `assets_organization_id_asset_tag_unique` (`organization_id`,`asset_tag`),
  KEY `assets_asset_type_id_foreign` (`asset_type_id`),
  KEY `assets_manufacturer_id_foreign` (`manufacturer_id`),
  KEY `assets_status_id_foreign` (`status_id`),
  KEY `assets_location_id_foreign` (`location_id`),
  KEY `assets_vendor_id_foreign` (`vendor_id`),
  KEY `assets_warranty_contract_id_foreign` (`warranty_contract_id`),
  KEY `assets_tenant_id_serial_number_index` (`tenant_id`,`serial_number`),
  KEY `assets_tenant_id_asset_tag_index` (`tenant_id`,`asset_tag`),
  KEY `assets_organization_id_status_index` (`organization_id`,`status`),
  KEY `assets_asset_tag_series_id_foreign` (`asset_tag_series_id`),
  KEY `assets_department_id_foreign` (`department_id`),
  KEY `assets_disposal_vendor_id_foreign` (`disposal_vendor_id`),
  KEY `assets_rack_id_foreign` (`rack_id`),
  KEY `assets_room_id_foreign` (`room_id`),
  KEY `assets_shelf_id_foreign` (`shelf_id`),
  KEY `assets_device_model_id_foreign` (`device_model_id`),
  KEY `assets_data_sanitized_by_user_id_foreign` (`data_sanitized_by_user_id`),
  KEY `assets_cluster_id_foreign` (`cluster_id`),
  CONSTRAINT `assets_asset_tag_series_id_foreign` FOREIGN KEY (`asset_tag_series_id`) REFERENCES `asset_tag_series` (`id`) ON DELETE SET NULL,
  CONSTRAINT `assets_asset_type_id_foreign` FOREIGN KEY (`asset_type_id`) REFERENCES `asset_types` (`id`),
  CONSTRAINT `assets_cluster_id_foreign` FOREIGN KEY (`cluster_id`) REFERENCES `clusters` (`id`) ON DELETE SET NULL,
  CONSTRAINT `assets_data_sanitized_by_user_id_foreign` FOREIGN KEY (`data_sanitized_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `assets_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `assets_device_model_id_foreign` FOREIGN KEY (`device_model_id`) REFERENCES `device_models` (`id`) ON DELETE SET NULL,
  CONSTRAINT `assets_disposal_vendor_id_foreign` FOREIGN KEY (`disposal_vendor_id`) REFERENCES `vendors` (`id`) ON DELETE SET NULL,
  CONSTRAINT `assets_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`),
  CONSTRAINT `assets_manufacturer_id_foreign` FOREIGN KEY (`manufacturer_id`) REFERENCES `manufacturers` (`id`),
  CONSTRAINT `assets_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `assets_rack_id_foreign` FOREIGN KEY (`rack_id`) REFERENCES `racks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `assets_room_id_foreign` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE SET NULL,
  CONSTRAINT `assets_shelf_id_foreign` FOREIGN KEY (`shelf_id`) REFERENCES `rack_items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `assets_status_id_foreign` FOREIGN KEY (`status_id`) REFERENCES `asset_statuses` (`id`),
  CONSTRAINT `assets_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `assets_vendor_id_foreign` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`),
  CONSTRAINT `assets_warranty_contract_id_foreign` FOREIGN KEY (`warranty_contract_id`) REFERENCES `warranty_contracts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `change_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `change_files` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `change_id` bigint(20) unsigned NOT NULL,
  `file_id` bigint(20) unsigned NOT NULL,
  `role` varchar(10) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `change_files_change_id_file_id_unique` (`change_id`,`file_id`),
  KEY `change_files_tenant_id_foreign` (`tenant_id`),
  KEY `change_files_file_id_foreign` (`file_id`),
  CONSTRAINT `change_files_change_id_foreign` FOREIGN KEY (`change_id`) REFERENCES `changes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `change_files_file_id_foreign` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`),
  CONSTRAINT `change_files_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `change_targets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `change_targets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `change_id` bigint(20) unsigned NOT NULL,
  `kind` varchar(20) NOT NULL,
  `subject_type` varchar(255) DEFAULT NULL,
  `subject_id` bigint(20) unsigned DEFAULT NULL,
  `label` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `change_targets_public_id_unique` (`public_id`),
  KEY `change_targets_tenant_id_foreign` (`tenant_id`),
  KEY `change_targets_change_id_foreign` (`change_id`),
  KEY `change_targets_subject_type_subject_id_index` (`subject_type`,`subject_id`),
  CONSTRAINT `change_targets_change_id_foreign` FOREIGN KEY (`change_id`) REFERENCES `changes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `change_targets_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `changes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `changes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `reason` text NOT NULL,
  `ticket_url` varchar(2048) DEFAULT NULL,
  `description` longtext DEFAULT NULL,
  `rollback` text DEFAULT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'planned',
  `planned_for` timestamp NULL DEFAULT NULL,
  `done_at` timestamp NULL DEFAULT NULL,
  `requested_by_employee_id` bigint(20) unsigned DEFAULT NULL,
  `requested_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `requested_by_text` varchar(255) DEFAULT NULL,
  `done_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `approved_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `created_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `changes_public_id_unique` (`public_id`),
  KEY `changes_tenant_id_foreign` (`tenant_id`),
  KEY `changes_requested_by_employee_id_foreign` (`requested_by_employee_id`),
  KEY `changes_requested_by_user_id_foreign` (`requested_by_user_id`),
  KEY `changes_done_by_user_id_foreign` (`done_by_user_id`),
  KEY `changes_approved_by_user_id_foreign` (`approved_by_user_id`),
  KEY `changes_created_by_user_id_foreign` (`created_by_user_id`),
  KEY `changes_organization_id_status_done_at_index` (`organization_id`,`status`,`done_at`),
  CONSTRAINT `changes_approved_by_user_id_foreign` FOREIGN KEY (`approved_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `changes_created_by_user_id_foreign` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `changes_done_by_user_id_foreign` FOREIGN KEY (`done_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `changes_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `changes_requested_by_employee_id_foreign` FOREIGN KEY (`requested_by_employee_id`) REFERENCES `employees` (`id`) ON DELETE SET NULL,
  CONSTRAINT `changes_requested_by_user_id_foreign` FOREIGN KEY (`requested_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `changes_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `checklist_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `checklist_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `checklist_id` bigint(20) unsigned NOT NULL,
  `position` int(10) unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `details` text DEFAULT NULL,
  `asset_id` bigint(20) unsigned DEFAULT NULL,
  `does` varchar(20) DEFAULT NULL,
  `done_at` timestamp NULL DEFAULT NULL,
  `done_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `checklist_items_public_id_unique` (`public_id`),
  KEY `checklist_items_checklist_id_foreign` (`checklist_id`),
  KEY `checklist_items_asset_id_foreign` (`asset_id`),
  KEY `checklist_items_done_by_user_id_foreign` (`done_by_user_id`),
  CONSTRAINT `checklist_items_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `checklist_items_checklist_id_foreign` FOREIGN KEY (`checklist_id`) REFERENCES `checklists` (`id`) ON DELETE CASCADE,
  CONSTRAINT `checklist_items_done_by_user_id_foreign` FOREIGN KEY (`done_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `checklist_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `checklist_templates` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `applies_to` varchar(10) NOT NULL,
  `collect_equipment` tinyint(1) NOT NULL DEFAULT 0,
  `steps` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`steps`)),
  `sort` int(10) unsigned NOT NULL DEFAULT 0,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `checklist_templates_public_id_unique` (`public_id`),
  KEY `checklist_templates_tenant_id_foreign` (`tenant_id`),
  KEY `checklist_templates_organization_id_foreign` (`organization_id`),
  CONSTRAINT `checklist_templates_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `checklist_templates_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `checklists`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `checklists` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `template_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `subject_type` varchar(255) DEFAULT NULL,
  `subject_id` bigint(20) unsigned DEFAULT NULL,
  `assigned_to_user_id` bigint(20) unsigned DEFAULT NULL,
  `due_on` date DEFAULT NULL,
  `started_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `started_by_api_token_id` bigint(20) unsigned DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `checklists_public_id_unique` (`public_id`),
  KEY `checklists_tenant_id_foreign` (`tenant_id`),
  KEY `checklists_template_id_foreign` (`template_id`),
  KEY `checklists_subject_type_subject_id_index` (`subject_type`,`subject_id`),
  KEY `checklists_assigned_to_user_id_foreign` (`assigned_to_user_id`),
  KEY `checklists_started_by_user_id_foreign` (`started_by_user_id`),
  KEY `checklists_organization_id_completed_at_cancelled_at_index` (`organization_id`,`completed_at`,`cancelled_at`),
  KEY `checklists_started_by_api_token_id_foreign` (`started_by_api_token_id`),
  CONSTRAINT `checklists_assigned_to_user_id_foreign` FOREIGN KEY (`assigned_to_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `checklists_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `checklists_started_by_api_token_id_foreign` FOREIGN KEY (`started_by_api_token_id`) REFERENCES `api_tokens` (`id`) ON DELETE SET NULL,
  CONSTRAINT `checklists_started_by_user_id_foreign` FOREIGN KEY (`started_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `checklists_template_id_foreign` FOREIGN KEY (`template_id`) REFERENCES `checklist_templates` (`id`) ON DELETE SET NULL,
  CONSTRAINT `checklists_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `circuit_maps`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `circuit_maps` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `positions` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`positions`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `circuit_maps_tenant_id_organization_id_unique` (`tenant_id`,`organization_id`),
  KEY `circuit_maps_organization_id_foreign` (`organization_id`),
  CONSTRAINT `circuit_maps_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `circuit_maps_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `circuits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `circuits` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `vendor_id` bigint(20) unsigned DEFAULT NULL,
  `circuit_id` varchar(255) DEFAULT NULL,
  `secondary_circuit_id` varchar(255) DEFAULT NULL,
  `kind` varchar(12) NOT NULL,
  `speed` varchar(60) DEFAULT NULL,
  `line_number` varchar(50) DEFAULT NULL,
  `imei` varchar(32) DEFAULT NULL,
  `sim_iccid` varchar(32) DEFAULT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'active',
  `a_location_id` bigint(20) unsigned DEFAULT NULL,
  `a_asset_id` bigint(20) unsigned DEFAULT NULL,
  `z_location_id` bigint(20) unsigned DEFAULT NULL,
  `z_asset_id` bigint(20) unsigned DEFAULT NULL,
  `subnet_id` bigint(20) unsigned DEFAULT NULL,
  `upstream_circuit_id` bigint(20) unsigned DEFAULT NULL,
  `support_phone` varchar(50) DEFAULT NULL,
  `account_number` varchar(100) DEFAULT NULL,
  `billing_account_number` varchar(100) DEFAULT NULL,
  `internal_account_number` varchar(100) DEFAULT NULL,
  `monthly_cost` decimal(10,2) DEFAULT NULL,
  `installed_on` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `circuits_public_id_unique` (`public_id`),
  KEY `circuits_tenant_id_foreign` (`tenant_id`),
  KEY `circuits_vendor_id_foreign` (`vendor_id`),
  KEY `circuits_a_location_id_foreign` (`a_location_id`),
  KEY `circuits_a_asset_id_foreign` (`a_asset_id`),
  KEY `circuits_z_location_id_foreign` (`z_location_id`),
  KEY `circuits_z_asset_id_foreign` (`z_asset_id`),
  KEY `circuits_organization_id_status_index` (`organization_id`,`status`),
  KEY `circuits_subnet_id_foreign` (`subnet_id`),
  KEY `circuits_upstream_circuit_id_foreign` (`upstream_circuit_id`),
  CONSTRAINT `circuits_a_asset_id_foreign` FOREIGN KEY (`a_asset_id`) REFERENCES `assets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `circuits_a_location_id_foreign` FOREIGN KEY (`a_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `circuits_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `circuits_subnet_id_foreign` FOREIGN KEY (`subnet_id`) REFERENCES `subnets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `circuits_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `circuits_upstream_circuit_id_foreign` FOREIGN KEY (`upstream_circuit_id`) REFERENCES `circuits` (`id`) ON DELETE SET NULL,
  CONSTRAINT `circuits_vendor_id_foreign` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE SET NULL,
  CONSTRAINT `circuits_z_asset_id_foreign` FOREIGN KEY (`z_asset_id`) REFERENCES `assets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `circuits_z_location_id_foreign` FOREIGN KEY (`z_location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `clusters`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `clusters` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `platform` varchar(12) NOT NULL,
  `location_id` bigint(20) unsigned DEFAULT NULL,
  `management_url` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `clusters_public_id_unique` (`public_id`),
  KEY `clusters_tenant_id_foreign` (`tenant_id`),
  KEY `clusters_location_id_foreign` (`location_id`),
  KEY `clusters_organization_id_name_index` (`organization_id`,`name`),
  CONSTRAINT `clusters_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `clusters_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `clusters_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `connections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `connections` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `a_asset_id` bigint(20) unsigned DEFAULT NULL,
  `a_port` varchar(60) DEFAULT NULL,
  `a_port_number` smallint(5) unsigned DEFAULT NULL,
  `a_side` varchar(5) DEFAULT NULL,
  `a_circuit_id` bigint(20) unsigned DEFAULT NULL,
  `z_asset_id` bigint(20) unsigned DEFAULT NULL,
  `z_port` varchar(60) DEFAULT NULL,
  `z_port_number` smallint(5) unsigned DEFAULT NULL,
  `z_side` varchar(5) DEFAULT NULL,
  `z_circuit_id` bigint(20) unsigned DEFAULT NULL,
  `cable_label` varchar(60) DEFAULT NULL,
  `cable_type` varchar(12) DEFAULT NULL,
  `cable_color` varchar(20) DEFAULT NULL,
  `cable_length` decimal(7,2) DEFAULT NULL,
  `cable_length_unit` varchar(2) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `connections_public_id_unique` (`public_id`),
  KEY `connections_tenant_id_foreign` (`tenant_id`),
  KEY `connections_organization_id_foreign` (`organization_id`),
  KEY `connections_a_asset_id_foreign` (`a_asset_id`),
  KEY `connections_a_circuit_id_foreign` (`a_circuit_id`),
  KEY `connections_z_asset_id_foreign` (`z_asset_id`),
  KEY `connections_z_circuit_id_foreign` (`z_circuit_id`),
  CONSTRAINT `connections_a_asset_id_foreign` FOREIGN KEY (`a_asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `connections_a_circuit_id_foreign` FOREIGN KEY (`a_circuit_id`) REFERENCES `circuits` (`id`) ON DELETE CASCADE,
  CONSTRAINT `connections_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `connections_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `connections_z_asset_id_foreign` FOREIGN KEY (`z_asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `connections_z_circuit_id_foreign` FOREIGN KEY (`z_circuit_id`) REFERENCES `circuits` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contacts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contacts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `vendor_id` bigint(20) unsigned DEFAULT NULL,
  `organization_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `role` varchar(120) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `mobile` varchar(50) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `contacts_public_id_unique` (`public_id`),
  KEY `contacts_vendor_id_foreign` (`vendor_id`),
  KEY `contacts_organization_id_foreign` (`organization_id`),
  KEY `contacts_tenant_id_vendor_id_index` (`tenant_id`,`vendor_id`),
  KEY `contacts_tenant_id_organization_id_index` (`tenant_id`,`organization_id`),
  CONSTRAINT `contacts_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `contacts_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `contacts_vendor_id_foreign` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `data_exports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `data_exports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `requested_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'pending',
  `include_files` tinyint(1) NOT NULL DEFAULT 0,
  `path` varchar(255) DEFAULT NULL,
  `size` bigint(20) unsigned DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `data_exports_public_id_unique` (`public_id`),
  KEY `data_exports_requested_by_user_id_foreign` (`requested_by_user_id`),
  KEY `data_exports_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  CONSTRAINT `data_exports_requested_by_user_id_foreign` FOREIGN KEY (`requested_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `data_exports_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `departments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `departments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `departments_organization_id_name_unique` (`organization_id`,`name`),
  UNIQUE KEY `departments_public_id_unique` (`public_id`),
  KEY `departments_tenant_id_foreign` (`tenant_id`),
  CONSTRAINT `departments_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `departments_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `device_configs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `device_configs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `public_id` varchar(20) NOT NULL,
  `asset_id` bigint(20) unsigned NOT NULL,
  `change_id` bigint(20) unsigned DEFAULT NULL,
  `change_role` varchar(6) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `bytes` int(10) unsigned NOT NULL DEFAULT 0,
  `ciphertext` longtext NOT NULL,
  `created_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `device_configs_public_id_unique` (`public_id`),
  KEY `device_configs_tenant_id_foreign` (`tenant_id`),
  KEY `device_configs_organization_id_foreign` (`organization_id`),
  KEY `device_configs_change_id_foreign` (`change_id`),
  KEY `device_configs_created_by_user_id_foreign` (`created_by_user_id`),
  KEY `device_configs_asset_id_id_index` (`asset_id`,`id`),
  CONSTRAINT `device_configs_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `device_configs_change_id_foreign` FOREIGN KEY (`change_id`) REFERENCES `changes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `device_configs_created_by_user_id_foreign` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `device_configs_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `device_configs_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `device_model_images`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `device_model_images` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(20) NOT NULL,
  `device_model_id` bigint(20) unsigned NOT NULL,
  `face` varchar(5) NOT NULL,
  `path` varchar(300) NOT NULL,
  `width` smallint(5) unsigned NOT NULL,
  `height` smallint(5) unsigned NOT NULL,
  `source` varchar(20) NOT NULL,
  `source_sha` varchar(64) DEFAULT NULL,
  `added_by_company_id` bigint(20) unsigned DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `removed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `device_model_images_public_id_unique` (`public_id`),
  KEY `device_model_images_added_by_company_id_foreign` (`added_by_company_id`),
  KEY `device_model_images_device_model_id_face_index` (`device_model_id`,`face`),
  CONSTRAINT `device_model_images_added_by_company_id_foreign` FOREIGN KEY (`added_by_company_id`) REFERENCES `tenants` (`id`) ON DELETE SET NULL,
  CONSTRAINT `device_model_images_device_model_id_foreign` FOREIGN KEY (`device_model_id`) REFERENCES `device_models` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `device_model_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `device_model_versions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `device_model_id` bigint(20) unsigned NOT NULL,
  `version` int(10) unsigned NOT NULL,
  `data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`data`)),
  `reason` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `device_model_versions_device_model_id_version_unique` (`device_model_id`,`version`),
  CONSTRAINT `device_model_versions_device_model_id_foreign` FOREIGN KEY (`device_model_id`) REFERENCES `device_models` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `device_models`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `device_models` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(20) NOT NULL,
  `make` varchar(120) NOT NULL,
  `model` varchar(160) NOT NULL,
  `slug` varchar(200) NOT NULL,
  `match_key` varchar(160) NOT NULL,
  `aliases` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`aliases`)),
  `part_number` varchar(120) DEFAULT NULL,
  `type_key` varchar(40) DEFAULT NULL,
  `u_height` decimal(4,1) DEFAULT NULL,
  `full_depth` tinyint(1) DEFAULT NULL,
  `airflow` varchar(40) DEFAULT NULL,
  `weight_kg` decimal(8,2) DEFAULT NULL,
  `port_runs` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`port_runs`)),
  `poe_budget_w` int(10) unsigned DEFAULT NULL,
  `max_draw_w` int(10) unsigned DEFAULT NULL,
  `typical_draw_w` int(10) unsigned DEFAULT NULL,
  `specs` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`specs`)),
  `datasheet_url` varchar(500) DEFAULT NULL,
  `source` varchar(20) NOT NULL,
  `source_path` varchar(300) DEFAULT NULL,
  `source_sha` varchar(64) DEFAULT NULL,
  `added_by_company_id` bigint(20) unsigned DEFAULT NULL,
  `possible_duplicate_of_id` bigint(20) unsigned DEFAULT NULL,
  `library_status` varchar(12) NOT NULL DEFAULT 'listed',
  `submitted_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `submitted_at` timestamp NULL DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `review_note` varchar(500) DEFAULT NULL,
  `review_abuse` tinyint(1) NOT NULL DEFAULT 0,
  `listed_at` timestamp NULL DEFAULT NULL,
  `declined_by` varchar(10) DEFAULT NULL,
  `version` int(10) unsigned NOT NULL DEFAULT 1,
  `verified_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `device_models_public_id_unique` (`public_id`),
  UNIQUE KEY `device_models_slug_unique` (`slug`),
  KEY `device_models_match_key_index` (`match_key`),
  KEY `device_models_added_by_company_id_foreign` (`added_by_company_id`),
  KEY `device_models_possible_duplicate_of_id_foreign` (`possible_duplicate_of_id`),
  KEY `device_models_submitted_by_user_id_foreign` (`submitted_by_user_id`),
  KEY `device_models_library_status_index` (`library_status`),
  KEY `device_models_listed_at_index` (`listed_at`),
  CONSTRAINT `device_models_added_by_company_id_foreign` FOREIGN KEY (`added_by_company_id`) REFERENCES `tenants` (`id`) ON DELETE SET NULL,
  CONSTRAINT `device_models_possible_duplicate_of_id_foreign` FOREIGN KEY (`possible_duplicate_of_id`) REFERENCES `device_models` (`id`) ON DELETE SET NULL,
  CONSTRAINT `device_models_submitted_by_user_id_foreign` FOREIGN KEY (`submitted_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `doc_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `doc_attachments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `path` varchar(255) NOT NULL,
  `original_name` varchar(255) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `size` bigint(20) unsigned NOT NULL,
  `uploaded_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `uploaded_by_api_token_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `doc_attachments_public_id_unique` (`public_id`),
  KEY `doc_attachments_tenant_id_foreign` (`tenant_id`),
  KEY `doc_attachments_organization_id_foreign` (`organization_id`),
  KEY `doc_attachments_uploaded_by_user_id_foreign` (`uploaded_by_user_id`),
  KEY `doc_attachments_uploaded_by_api_token_id_foreign` (`uploaded_by_api_token_id`),
  CONSTRAINT `doc_attachments_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `doc_attachments_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `doc_attachments_uploaded_by_api_token_id_foreign` FOREIGN KEY (`uploaded_by_api_token_id`) REFERENCES `api_tokens` (`id`) ON DELETE SET NULL,
  CONSTRAINT `doc_attachments_uploaded_by_user_id_foreign` FOREIGN KEY (`uploaded_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `doc_folders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `doc_folders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `parent_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `doc_folders_public_id_unique` (`public_id`),
  KEY `doc_folders_tenant_id_foreign` (`tenant_id`),
  KEY `doc_folders_parent_id_foreign` (`parent_id`),
  KEY `doc_folders_organization_id_parent_id_index` (`organization_id`,`parent_id`),
  CONSTRAINT `doc_folders_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `doc_folders_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `doc_folders` (`id`),
  CONSTRAINT `doc_folders_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `doc_page_revisions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `doc_page_revisions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `doc_page_id` bigint(20) unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `body` longtext DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `doc_page_revisions_public_id_unique` (`public_id`),
  KEY `doc_page_revisions_tenant_id_foreign` (`tenant_id`),
  KEY `doc_page_revisions_user_id_foreign` (`user_id`),
  KEY `doc_page_revisions_doc_page_id_id_index` (`doc_page_id`,`id`),
  CONSTRAINT `doc_page_revisions_doc_page_id_foreign` FOREIGN KEY (`doc_page_id`) REFERENCES `doc_pages` (`id`),
  CONSTRAINT `doc_page_revisions_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `doc_page_revisions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `doc_pages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `doc_pages` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `parent_id` bigint(20) unsigned DEFAULT NULL,
  `folder_id` bigint(20) unsigned DEFAULT NULL,
  `pinned` tinyint(1) NOT NULL DEFAULT 0,
  `title` varchar(255) NOT NULL,
  `body` longtext DEFAULT NULL,
  `sort` int(10) unsigned NOT NULL DEFAULT 0,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `updated_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `doc_pages_public_id_unique` (`public_id`),
  KEY `doc_pages_tenant_id_foreign` (`tenant_id`),
  KEY `doc_pages_parent_id_foreign` (`parent_id`),
  KEY `doc_pages_created_by_user_id_foreign` (`created_by_user_id`),
  KEY `doc_pages_updated_by_user_id_foreign` (`updated_by_user_id`),
  KEY `doc_pages_organization_id_parent_id_sort_index` (`organization_id`,`parent_id`,`sort`),
  KEY `doc_pages_folder_id_foreign` (`folder_id`),
  CONSTRAINT `doc_pages_created_by_user_id_foreign` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `doc_pages_folder_id_foreign` FOREIGN KEY (`folder_id`) REFERENCES `doc_folders` (`id`),
  CONSTRAINT `doc_pages_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `doc_pages_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `doc_pages` (`id`),
  CONSTRAINT `doc_pages_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `doc_pages_updated_by_user_id_foreign` FOREIGN KEY (`updated_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `doc_upload_request_pages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `doc_upload_request_pages` (
  `doc_upload_request_id` bigint(20) unsigned NOT NULL,
  `doc_page_id` bigint(20) unsigned NOT NULL,
  `position` smallint(5) unsigned NOT NULL,
  PRIMARY KEY (`doc_upload_request_id`,`doc_page_id`),
  KEY `doc_upload_request_pages_doc_page_id_foreign` (`doc_page_id`),
  CONSTRAINT `doc_upload_request_pages_doc_page_id_foreign` FOREIGN KEY (`doc_page_id`) REFERENCES `doc_pages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `doc_upload_request_pages_doc_upload_request_id_foreign` FOREIGN KEY (`doc_upload_request_id`) REFERENCES `doc_upload_requests` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `doc_upload_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `doc_upload_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `secret_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expires_at` timestamp NOT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `result` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`result`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `doc_upload_requests_public_id_unique` (`public_id`),
  UNIQUE KEY `doc_upload_requests_secret_hash_unique` (`secret_hash`),
  KEY `doc_upload_requests_tenant_id_foreign` (`tenant_id`),
  KEY `doc_upload_requests_organization_id_foreign` (`organization_id`),
  KEY `doc_upload_requests_user_id_completed_at_expires_at_index` (`user_id`,`completed_at`,`expires_at`),
  CONSTRAINT `doc_upload_requests_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `doc_upload_requests_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `doc_upload_requests_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `email_suppressions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `email_suppressions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `email` varchar(255) NOT NULL,
  `reason` varchar(32) NOT NULL,
  `sub_reason` varchar(128) DEFAULT NULL,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`payload`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email_suppressions_email_unique` (`email`),
  UNIQUE KEY `email_suppressions_public_id_unique` (`public_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `employees`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `employees` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `external_id` varchar(36) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `former_email` varchar(255) DEFAULT NULL,
  `department_id` bigint(20) unsigned DEFAULT NULL,
  `location_id` bigint(20) unsigned DEFAULT NULL,
  `job_title` varchar(255) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `mobile` varchar(40) DEFAULT NULL,
  `extension` varchar(20) DEFAULT NULL,
  `is_contractor` tinyint(1) NOT NULL DEFAULT 0,
  `account_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `source` varchar(10) NOT NULL DEFAULT 'manual',
  `synced_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `employees_public_id_unique` (`public_id`),
  UNIQUE KEY `employees_organization_id_email_unique` (`organization_id`,`email`),
  UNIQUE KEY `employees_organization_id_external_id_unique` (`organization_id`,`external_id`),
  KEY `employees_tenant_id_foreign` (`tenant_id`),
  KEY `employees_department_id_foreign` (`department_id`),
  KEY `employees_organization_id_name_index` (`organization_id`,`name`),
  KEY `employees_location_id_foreign` (`location_id`),
  CONSTRAINT `employees_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`),
  CONSTRAINT `employees_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `employees_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `employees_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `file_share_opens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `file_share_opens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `file_share_id` bigint(20) unsigned NOT NULL,
  `how` varchar(12) NOT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `file_share_opens_public_id_unique` (`public_id`),
  KEY `file_share_opens_tenant_id_foreign` (`tenant_id`),
  KEY `file_share_opens_file_share_id_id_index` (`file_share_id`,`id`),
  CONSTRAINT `file_share_opens_file_share_id_foreign` FOREIGN KEY (`file_share_id`) REFERENCES `file_shares` (`id`),
  CONSTRAINT `file_share_opens_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `file_shares`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `file_shares` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `file_id` bigint(20) unsigned NOT NULL,
  `token_hash` char(64) NOT NULL,
  `token` text DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `revoked_at` timestamp NULL DEFAULT NULL,
  `downloads` int(10) unsigned NOT NULL DEFAULT 0,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `created_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `file_shares_public_id_unique` (`public_id`),
  UNIQUE KEY `file_shares_token_hash_unique` (`token_hash`),
  KEY `file_shares_tenant_id_foreign` (`tenant_id`),
  KEY `file_shares_file_id_foreign` (`file_id`),
  KEY `file_shares_created_by_user_id_foreign` (`created_by_user_id`),
  CONSTRAINT `file_shares_created_by_user_id_foreign` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `file_shares_file_id_foreign` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`),
  CONSTRAINT `file_shares_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `file_subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `file_subjects` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `file_id` bigint(20) unsigned NOT NULL,
  `subject_type` varchar(40) NOT NULL,
  `subject_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `file_subjects_file_id_subject_type_subject_id_unique` (`file_id`,`subject_type`,`subject_id`),
  KEY `file_subjects_tenant_id_foreign` (`tenant_id`),
  KEY `file_subjects_organization_id_foreign` (`organization_id`),
  KEY `file_subjects_subject_type_subject_id_index` (`subject_type`,`subject_id`),
  CONSTRAINT `file_subjects_file_id_foreign` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`) ON DELETE CASCADE,
  CONSTRAINT `file_subjects_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `file_subjects_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `file_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `file_versions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `file_id` bigint(20) unsigned NOT NULL,
  `storage` varchar(10) NOT NULL DEFAULT 'platform',
  `path` varchar(255) DEFAULT NULL,
  `parts` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`parts`)),
  `original_name` varchar(255) DEFAULT NULL,
  `mime_type` varchar(150) DEFAULT NULL,
  `size` bigint(20) unsigned NOT NULL DEFAULT 0,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `file_versions_public_id_unique` (`public_id`),
  KEY `file_versions_user_id_foreign` (`user_id`),
  KEY `file_versions_file_id_id_index` (`file_id`,`id`),
  KEY `file_versions_tenant_id_storage_index` (`tenant_id`,`storage`),
  CONSTRAINT `file_versions_file_id_foreign` FOREIGN KEY (`file_id`) REFERENCES `files` (`id`),
  CONSTRAINT `file_versions_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `file_versions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `files` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `kind` varchar(10) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `size` bigint(20) unsigned NOT NULL DEFAULT 0,
  `mime_type` varchar(150) DEFAULT NULL,
  `current_version_id` bigint(20) unsigned DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `content_deleted_at` timestamp NULL DEFAULT NULL,
  `content_deleted_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `updated_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `files_public_id_unique` (`public_id`),
  KEY `files_tenant_id_foreign` (`tenant_id`),
  KEY `files_created_by_user_id_foreign` (`created_by_user_id`),
  KEY `files_updated_by_user_id_foreign` (`updated_by_user_id`),
  KEY `files_organization_id_archived_at_name_index` (`organization_id`,`archived_at`,`name`),
  KEY `files_content_deleted_by_user_id_foreign` (`content_deleted_by_user_id`),
  CONSTRAINT `files_content_deleted_by_user_id_foreign` FOREIGN KEY (`content_deleted_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `files_created_by_user_id_foreign` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `files_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `files_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `files_updated_by_user_id_foreign` FOREIGN KEY (`updated_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inbox_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `inbox_messages` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `kind` varchar(80) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `body` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`body`)),
  `actions` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`actions`)),
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inbox_messages_public_id_unique` (`public_id`),
  KEY `inbox_messages_user_id_read_at_created_at_index` (`user_id`,`read_at`,`created_at`),
  KEY `inbox_messages_tenant_id_index` (`tenant_id`),
  CONSTRAINT `inbox_messages_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `inbox_messages_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `install_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `install_state` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `sealed_at` timestamp NULL DEFAULT NULL,
  `version` varchar(20) DEFAULT NULL,
  `nightly_backup` tinyint(1) NOT NULL DEFAULT 1,
  `release_check` tinyint(1) NOT NULL DEFAULT 0,
  `latest_version` varchar(20) DEFAULT NULL,
  `dismissed_version` varchar(20) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ip_addresses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ip_addresses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `subnet_id` bigint(20) unsigned NOT NULL,
  `address` varchar(45) NOT NULL,
  `packed` varbinary(16) NOT NULL,
  `kind` varchar(12) NOT NULL DEFAULT 'static',
  `asset_id` bigint(20) unsigned DEFAULT NULL,
  `virtual_machine_id` bigint(20) unsigned DEFAULT NULL,
  `holder` varchar(255) DEFAULT NULL,
  `hostname` varchar(255) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ip_addresses_subnet_id_packed_unique` (`subnet_id`,`packed`),
  UNIQUE KEY `ip_addresses_public_id_unique` (`public_id`),
  KEY `ip_addresses_tenant_id_foreign` (`tenant_id`),
  KEY `ip_addresses_organization_id_foreign` (`organization_id`),
  KEY `ip_addresses_asset_id_foreign` (`asset_id`),
  KEY `ip_addresses_virtual_machine_id_foreign` (`virtual_machine_id`),
  CONSTRAINT `ip_addresses_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ip_addresses_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `ip_addresses_subnet_id_foreign` FOREIGN KEY (`subnet_id`) REFERENCES `subnets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ip_addresses_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `ip_addresses_virtual_machine_id_foreign` FOREIGN KEY (`virtual_machine_id`) REFERENCES `virtual_machines` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ip_ranges`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ip_ranges` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `subnet_id` bigint(20) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `start_address` varchar(45) NOT NULL,
  `end_address` varchar(45) NOT NULL,
  `start_packed` varbinary(16) NOT NULL,
  `end_packed` varbinary(16) NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ip_ranges_public_id_unique` (`public_id`),
  KEY `ip_ranges_tenant_id_foreign` (`tenant_id`),
  KEY `ip_ranges_organization_id_foreign` (`organization_id`),
  KEY `ip_ranges_subnet_id_start_packed_index` (`subnet_id`,`start_packed`),
  CONSTRAINT `ip_ranges_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `ip_ranges_subnet_id_foreign` FOREIGN KEY (`subnet_id`) REFERENCES `subnets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ip_ranges_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `job_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `job_batches` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `total_jobs` int(11) NOT NULL,
  `pending_jobs` int(11) NOT NULL,
  `failed_jobs` int(11) NOT NULL,
  `failed_job_ids` longtext NOT NULL,
  `options` mediumtext DEFAULT NULL,
  `cancelled_at` int(11) DEFAULT NULL,
  `created_at` int(11) NOT NULL,
  `finished_at` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL,
  `reserved_at` int(10) unsigned DEFAULT NULL,
  `available_at` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `known_devices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `known_devices` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `token_hash` char(64) NOT NULL,
  `label` varchar(255) DEFAULT NULL,
  `first_ip` varchar(45) DEFAULT NULL,
  `last_ip` varchar(45) DEFAULT NULL,
  `first_seen_at` timestamp NULL DEFAULT NULL,
  `last_seen_at` timestamp NULL DEFAULT NULL,
  `revoked_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `known_devices_public_id_unique` (`public_id`),
  UNIQUE KEY `known_devices_token_hash_unique` (`token_hash`),
  KEY `known_devices_user_id_revoked_at_index` (`user_id`,`revoked_at`),
  CONSTRAINT `known_devices_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `label_templates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `label_templates` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `width_in` decimal(4,2) NOT NULL,
  `height_in` decimal(4,2) NOT NULL,
  `dpi` smallint(5) unsigned NOT NULL DEFAULT 300,
  `code` varchar(10) NOT NULL DEFAULT 'code128',
  `lines` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`lines`)),
  `free_text` varchar(120) DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `label_templates_public_id_unique` (`public_id`),
  KEY `label_templates_tenant_id_foreign` (`tenant_id`),
  CONSTRAINT `label_templates_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `lags` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `asset_id` bigint(20) unsigned NOT NULL,
  `name` varchar(40) NOT NULL,
  `protocol` varchar(12) NOT NULL DEFAULT 'lacp',
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `lags_public_id_unique` (`public_id`),
  KEY `lags_asset_id_foreign` (`asset_id`),
  CONSTRAINT `lags_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `license_seats`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `license_seats` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `license_id` bigint(20) unsigned NOT NULL,
  `employee_id` bigint(20) unsigned DEFAULT NULL,
  `asset_id` bigint(20) unsigned DEFAULT NULL,
  `virtual_machine_id` bigint(20) unsigned DEFAULT NULL,
  `assigned_on` date NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `license_seats_public_id_unique` (`public_id`),
  UNIQUE KEY `license_seats_license_id_employee_id_unique` (`license_id`,`employee_id`),
  UNIQUE KEY `license_seats_license_id_asset_id_unique` (`license_id`,`asset_id`),
  UNIQUE KEY `license_seats_license_id_virtual_machine_id_unique` (`license_id`,`virtual_machine_id`),
  KEY `license_seats_employee_id_foreign` (`employee_id`),
  KEY `license_seats_asset_id_foreign` (`asset_id`),
  KEY `license_seats_virtual_machine_id_foreign` (`virtual_machine_id`),
  CONSTRAINT `license_seats_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `license_seats_employee_id_foreign` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE,
  CONSTRAINT `license_seats_license_id_foreign` FOREIGN KEY (`license_id`) REFERENCES `licenses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `license_seats_virtual_machine_id_foreign` FOREIGN KEY (`virtual_machine_id`) REFERENCES `virtual_machines` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `license_subscribers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `license_subscribers` (
  `license_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`license_id`,`user_id`),
  KEY `license_subscribers_user_id_foreign` (`user_id`),
  CONSTRAINT `license_subscribers_license_id_foreign` FOREIGN KEY (`license_id`) REFERENCES `licenses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `license_subscribers_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `licenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `licenses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `software_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `kind` varchar(10) NOT NULL DEFAULT 'user',
  `seats` int(10) unsigned DEFAULT NULL,
  `license_key` text DEFAULT NULL,
  `vendor_id` bigint(20) unsigned DEFAULT NULL,
  `order_number` varchar(100) DEFAULT NULL,
  `purchased_on` date DEFAULT NULL,
  `term` varchar(12) DEFAULT NULL,
  `expires_on` date DEFAULT NULL,
  `auto_renew` tinyint(1) NOT NULL DEFAULT 0,
  `cost` decimal(10,2) DEFAULT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'active',
  `notes` text DEFAULT NULL,
  `reminded_on` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `licenses_public_id_unique` (`public_id`),
  KEY `licenses_tenant_id_foreign` (`tenant_id`),
  KEY `licenses_software_id_foreign` (`software_id`),
  KEY `licenses_vendor_id_foreign` (`vendor_id`),
  KEY `licenses_organization_id_status_expires_on_index` (`organization_id`,`status`,`expires_on`),
  CONSTRAINT `licenses_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `licenses_software_id_foreign` FOREIGN KEY (`software_id`) REFERENCES `software` (`id`) ON DELETE CASCADE,
  CONSTRAINT `licenses_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `licenses_vendor_id_foreign` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `link_stars`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `link_stars` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `link_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `link_stars_link_id_user_id_unique` (`link_id`,`user_id`),
  KEY `link_stars_tenant_id_foreign` (`tenant_id`),
  KEY `link_stars_user_id_foreign` (`user_id`),
  CONSTRAINT `link_stars_link_id_foreign` FOREIGN KEY (`link_id`) REFERENCES `links` (`id`) ON DELETE CASCADE,
  CONSTRAINT `link_stars_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `link_stars_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `link_subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `link_subjects` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `link_id` bigint(20) unsigned NOT NULL,
  `subject_type` varchar(255) NOT NULL,
  `subject_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `link_subjects_link_id_subject_type_subject_id_unique` (`link_id`,`subject_type`,`subject_id`),
  KEY `link_subjects_subject_type_subject_id_index` (`subject_type`,`subject_id`),
  CONSTRAINT `link_subjects_link_id_foreign` FOREIGN KEY (`link_id`) REFERENCES `links` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `links` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(120) NOT NULL,
  `url` varchar(2048) NOT NULL,
  `category` varchar(60) DEFAULT NULL,
  `sign_in` varchar(12) DEFAULT NULL,
  `sign_in_note` varchar(255) DEFAULT NULL,
  `username` varchar(255) DEFAULT NULL,
  `secret_id` bigint(20) unsigned DEFAULT NULL,
  `password_reference` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `links_public_id_unique` (`public_id`),
  KEY `links_organization_id_foreign` (`organization_id`),
  KEY `links_secret_id_foreign` (`secret_id`),
  KEY `links_tenant_id_organization_id_index` (`tenant_id`,`organization_id`),
  CONSTRAINT `links_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `links_secret_id_foreign` FOREIGN KEY (`secret_id`) REFERENCES `secrets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `links_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `locations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `address_line1` varchar(255) DEFAULT NULL,
  `address_line2` varchar(255) DEFAULT NULL,
  `city` varchar(120) DEFAULT NULL,
  `region` varchar(120) DEFAULT NULL,
  `postal_code` varchar(20) DEFAULT NULL,
  `country` varchar(120) DEFAULT NULL,
  `phones` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`phones`)),
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `geocoded_at` timestamp NULL DEFAULT NULL,
  `manager_employee_id` bigint(20) unsigned DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `image_file_id` bigint(20) unsigned DEFAULT NULL,
  `custom` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`custom`)),
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `locations_organization_id_name_unique` (`organization_id`,`name`),
  UNIQUE KEY `locations_public_id_unique` (`public_id`),
  KEY `locations_tenant_id_foreign` (`tenant_id`),
  KEY `locations_manager_employee_id_foreign` (`manager_employee_id`),
  KEY `locations_image_file_id_foreign` (`image_file_id`),
  CONSTRAINT `locations_image_file_id_foreign` FOREIGN KEY (`image_file_id`) REFERENCES `files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `locations_manager_employee_id_foreign` FOREIGN KEY (`manager_employee_id`) REFERENCES `employees` (`id`) ON DELETE SET NULL,
  CONSTRAINT `locations_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `locations_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `manufacturers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `manufacturers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `key` varchar(40) DEFAULT NULL,
  `name` varchar(80) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `manufacturers_public_id_unique` (`public_id`),
  UNIQUE KEY `manufacturers_tenant_id_name_unique` (`tenant_id`,`name`),
  CONSTRAINT `manufacturers_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `model_has_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `model_has_permissions` (
  `permission_id` bigint(20) unsigned NOT NULL,
  `model_type` varchar(255) NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`tenant_id`,`permission_id`,`model_id`,`model_type`),
  KEY `model_has_permissions_model_id_model_type_index` (`model_id`,`model_type`),
  KEY `model_has_permissions_permission_id_foreign` (`permission_id`),
  KEY `model_has_permissions_team_foreign_key_index` (`tenant_id`),
  CONSTRAINT `model_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `model_has_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `model_has_roles` (
  `role_id` bigint(20) unsigned NOT NULL,
  `model_type` varchar(255) NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`tenant_id`,`role_id`,`model_id`,`model_type`),
  KEY `model_has_roles_model_id_model_type_index` (`model_id`,`model_type`),
  KEY `model_has_roles_role_id_foreign` (`role_id`),
  KEY `model_has_roles_team_foreign_key_index` (`tenant_id`),
  CONSTRAINT `model_has_roles_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `oidc_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `oidc_settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `display_name` varchar(60) DEFAULT NULL,
  `issuer_url` varchar(255) NOT NULL,
  `client_id` varchar(255) NOT NULL,
  `client_secret` text NOT NULL,
  `allowed_domains` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`allowed_domains`)),
  `default_role_id` bigint(20) unsigned DEFAULT NULL,
  `tested_at` timestamp NULL DEFAULT NULL,
  `only_way_in` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `oidc_settings_tenant_id_unique` (`tenant_id`),
  KEY `oidc_settings_default_role_id_foreign` (`default_role_id`),
  CONSTRAINT `oidc_settings_default_role_id_foreign` FOREIGN KEY (`default_role_id`) REFERENCES `roles` (`id`) ON DELETE SET NULL,
  CONSTRAINT `oidc_settings_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `organizations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `organizations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `slug` varchar(60) NOT NULL,
  `qr_settings` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`qr_settings`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `organizations_tenant_id_slug_unique` (`tenant_id`,`slug`),
  UNIQUE KEY `organizations_public_id_unique` (`public_id`),
  CONSTRAINT `organizations_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `package_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `package_settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `package` varchar(60) NOT NULL,
  `key` varchar(60) NOT NULL,
  `value` text DEFAULT NULL,
  `encrypted` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `package_settings_package_key_unique` (`package`,`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `packages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `packages` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(60) NOT NULL,
  `enabled` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `packages_key_unique` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `passkeys`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `passkeys` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `credential_id` varchar(255) NOT NULL,
  `credential` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`credential`)),
  `rp_id` varchar(255) DEFAULT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `passkeys_public_id_unique` (`public_id`),
  UNIQUE KEY `passkeys_credential_id_unique` (`credential_id`),
  KEY `passkeys_user_id_index` (`user_id`),
  KEY `passkeys_rp_id_index` (`rp_id`),
  CONSTRAINT `passkeys_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `permissions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `guard_name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_name_guard_name_unique` (`name`,`guard_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `phone_hand_offs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `phone_hand_offs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `kind` varchar(12) NOT NULL,
  `field` varchar(40) DEFAULT NULL,
  `subject_type` varchar(255) DEFAULT NULL,
  `subject_id` bigint(20) unsigned DEFAULT NULL,
  `token_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expires_at` timestamp NOT NULL,
  `claimed_at` timestamp NULL DEFAULT NULL,
  `claim_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `claim_agent` varchar(255) DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `results` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`results`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `phone_hand_offs_public_id_unique` (`public_id`),
  UNIQUE KEY `phone_hand_offs_token_hash_unique` (`token_hash`),
  KEY `phone_hand_offs_tenant_id_foreign` (`tenant_id`),
  KEY `phone_hand_offs_organization_id_foreign` (`organization_id`),
  KEY `phone_hand_offs_user_id_foreign` (`user_id`),
  KEY `phone_hand_offs_subject_type_subject_id_index` (`subject_type`,`subject_id`),
  KEY `phone_hand_offs_expires_at_index` (`expires_at`),
  CONSTRAINT `phone_hand_offs_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `phone_hand_offs_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `phone_hand_offs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `port_vlan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `port_vlan` (
  `port_id` bigint(20) unsigned NOT NULL,
  `vlan_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`port_id`,`vlan_id`),
  KEY `port_vlan_vlan_id_foreign` (`vlan_id`),
  CONSTRAINT `port_vlan_port_id_foreign` FOREIGN KEY (`port_id`) REFERENCES `ports` (`id`) ON DELETE CASCADE,
  CONSTRAINT `port_vlan_vlan_id_foreign` FOREIGN KEY (`vlan_id`) REFERENCES `vlans` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `asset_id` bigint(20) unsigned NOT NULL,
  `number` smallint(5) unsigned NOT NULL,
  `name` varchar(60) DEFAULT NULL,
  `kind` varchar(12) DEFAULT NULL,
  `speed` varchar(20) DEFAULT NULL,
  `poe` varchar(12) DEFAULT NULL,
  `technology` varchar(16) DEFAULT NULL,
  `is_uplink` tinyint(1) NOT NULL DEFAULT 0,
  `mode` varchar(8) DEFAULT NULL,
  `native_vlan_id` bigint(20) unsigned DEFAULT NULL,
  `tagged_all` tinyint(1) NOT NULL DEFAULT 0,
  `lag_id` bigint(20) unsigned DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ports_asset_id_number_unique` (`asset_id`,`number`),
  UNIQUE KEY `ports_public_id_unique` (`public_id`),
  KEY `ports_native_vlan_id_foreign` (`native_vlan_id`),
  KEY `ports_lag_id_foreign` (`lag_id`),
  CONSTRAINT `ports_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ports_lag_id_foreign` FOREIGN KEY (`lag_id`) REFERENCES `lags` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ports_native_vlan_id_foreign` FOREIGN KEY (`native_vlan_id`) REFERENCES `vlans` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `power_circuits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `power_circuits` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `room_id` bigint(20) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `panel` varchar(60) DEFAULT NULL,
  `breaker` varchar(20) DEFAULT NULL,
  `voltage` smallint(5) unsigned DEFAULT NULL,
  `amps` smallint(5) unsigned DEFAULT NULL,
  `receptacle` varchar(20) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `power_circuits_public_id_unique` (`public_id`),
  KEY `power_circuits_tenant_id_foreign` (`tenant_id`),
  KEY `power_circuits_organization_id_foreign` (`organization_id`),
  KEY `power_circuits_room_id_foreign` (`room_id`),
  CONSTRAINT `power_circuits_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `power_circuits_room_id_foreign` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE CASCADE,
  CONSTRAINT `power_circuits_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `power_feeds`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `power_feeds` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `asset_id` bigint(20) unsigned NOT NULL,
  `power_circuit_id` bigint(20) unsigned DEFAULT NULL,
  `source_asset_id` bigint(20) unsigned DEFAULT NULL,
  `outlet` varchar(20) DEFAULT NULL,
  `side` char(1) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `power_feeds_public_id_unique` (`public_id`),
  KEY `power_feeds_asset_id_foreign` (`asset_id`),
  KEY `power_feeds_power_circuit_id_foreign` (`power_circuit_id`),
  KEY `power_feeds_source_asset_id_foreign` (`source_asset_id`),
  CONSTRAINT `power_feeds_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `power_feeds_power_circuit_id_foreign` FOREIGN KEY (`power_circuit_id`) REFERENCES `power_circuits` (`id`) ON DELETE CASCADE,
  CONSTRAINT `power_feeds_source_asset_id_foreign` FOREIGN KEY (`source_asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `published_services`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `published_services` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `circuit_id` bigint(20) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `kind` varchar(12) NOT NULL,
  `external_address` varchar(45) DEFAULT NULL,
  `internal_address` varchar(255) DEFAULT NULL,
  `ports` varchar(255) DEFAULT NULL,
  `asset_id` bigint(20) unsigned DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `published_services_public_id_unique` (`public_id`),
  KEY `published_services_tenant_id_foreign` (`tenant_id`),
  KEY `published_services_circuit_id_foreign` (`circuit_id`),
  KEY `published_services_asset_id_foreign` (`asset_id`),
  KEY `published_services_organization_id_external_address_index` (`organization_id`,`external_address`),
  KEY `published_services_organization_id_internal_address_index` (`organization_id`,`internal_address`),
  CONSTRAINT `published_services_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `published_services_circuit_id_foreign` FOREIGN KEY (`circuit_id`) REFERENCES `circuits` (`id`) ON DELETE CASCADE,
  CONSTRAINT `published_services_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `published_services_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rack_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rack_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `rack_id` bigint(20) unsigned NOT NULL,
  `kind` varchar(20) NOT NULL,
  `label` varchar(120) DEFAULT NULL,
  `rack_u` tinyint(3) unsigned NOT NULL,
  `rack_units` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `rack_depth` varchar(4) DEFAULT NULL,
  `rack_face` varchar(5) NOT NULL DEFAULT 'front',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `rack_items_public_id_unique` (`public_id`),
  KEY `rack_items_tenant_id_foreign` (`tenant_id`),
  KEY `rack_items_organization_id_foreign` (`organization_id`),
  KEY `rack_items_rack_id_foreign` (`rack_id`),
  CONSTRAINT `rack_items_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `rack_items_rack_id_foreign` FOREIGN KEY (`rack_id`) REFERENCES `racks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `rack_items_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `racks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `racks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `location_id` bigint(20) unsigned DEFAULT NULL,
  `room_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(120) NOT NULL,
  `type` varchar(12) NOT NULL DEFAULT 'four_post',
  `height_u` tinyint(3) unsigned NOT NULL DEFAULT 42,
  `usable_u` tinyint(3) unsigned DEFAULT NULL,
  `numbering` varchar(6) NOT NULL DEFAULT 'bottom',
  `depth_in` smallint(5) unsigned DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `racks_public_id_unique` (`public_id`),
  KEY `racks_tenant_id_foreign` (`tenant_id`),
  KEY `racks_organization_id_foreign` (`organization_id`),
  KEY `racks_location_id_foreign` (`location_id`),
  KEY `racks_room_id_foreign` (`room_id`),
  CONSTRAINT `racks_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `racks_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `racks_room_id_foreign` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE SET NULL,
  CONSTRAINT `racks_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `role_has_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_has_permissions` (
  `permission_id` bigint(20) unsigned NOT NULL,
  `role_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`role_id`),
  KEY `role_has_permissions_role_id_foreign` (`role_id`),
  CONSTRAINT `role_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `role_has_permissions_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `guard_name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_public_id_unique` (`public_id`),
  UNIQUE KEY `roles_tenant_id_name_guard_name_unique` (`tenant_id`,`name`,`guard_name`),
  KEY `roles_team_foreign_key_index` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rooms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `rooms` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `location_id` bigint(20) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `floor` varchar(40) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `rooms_public_id_unique` (`public_id`),
  KEY `rooms_tenant_id_foreign` (`tenant_id`),
  KEY `rooms_organization_id_foreign` (`organization_id`),
  KEY `rooms_location_id_foreign` (`location_id`),
  CONSTRAINT `rooms_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`),
  CONSTRAINT `rooms_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `rooms_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `secret_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `secret_links` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `secret_id` bigint(20) unsigned NOT NULL,
  `linkable_type` varchar(255) NOT NULL,
  `linkable_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `secret_links_secret_id_linkable_type_linkable_id_unique` (`secret_id`,`linkable_type`,`linkable_id`),
  KEY `secret_links_tenant_id_foreign` (`tenant_id`),
  KEY `secret_links_linkable_type_linkable_id_index` (`linkable_type`,`linkable_id`),
  CONSTRAINT `secret_links_secret_id_foreign` FOREIGN KEY (`secret_id`) REFERENCES `secrets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `secret_links_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `secret_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `secret_versions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `secret_id` bigint(20) unsigned NOT NULL,
  `public_id` varchar(20) NOT NULL,
  `ciphertext` longtext NOT NULL,
  `created_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `secret_versions_public_id_unique` (`public_id`),
  KEY `secret_versions_tenant_id_foreign` (`tenant_id`),
  KEY `secret_versions_secret_id_foreign` (`secret_id`),
  KEY `secret_versions_created_by_user_id_foreign` (`created_by_user_id`),
  CONSTRAINT `secret_versions_created_by_user_id_foreign` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `secret_versions_secret_id_foreign` FOREIGN KEY (`secret_id`) REFERENCES `secrets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `secret_versions_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `secrets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `secrets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `public_id` varchar(20) NOT NULL,
  `kind` varchar(12) NOT NULL,
  `label` varchar(255) NOT NULL,
  `username` varchar(255) DEFAULT NULL,
  `public_part` text DEFAULT NULL,
  `note` text DEFAULT NULL,
  `expires_on` date DEFAULT NULL,
  `ciphertext` longtext NOT NULL,
  `rotated_at` timestamp NULL DEFAULT NULL,
  `created_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `updated_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `secrets_public_id_unique` (`public_id`),
  KEY `secrets_organization_id_foreign` (`organization_id`),
  KEY `secrets_created_by_user_id_foreign` (`created_by_user_id`),
  KEY `secrets_updated_by_user_id_foreign` (`updated_by_user_id`),
  KEY `secrets_tenant_id_organization_id_index` (`tenant_id`,`organization_id`),
  CONSTRAINT `secrets_created_by_user_id_foreign` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `secrets_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `secrets_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `secrets_updated_by_user_id_foreign` FOREIGN KEY (`updated_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sent_emails`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sent_emails` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `email` varchar(255) NOT NULL,
  `subject` varchar(255) DEFAULT NULL,
  `ses_message_id` varchar(255) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'sent',
  `sent_at` timestamp NOT NULL,
  `status_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sent_emails_tenant_id_index` (`tenant_id`),
  KEY `sent_emails_email_index` (`email`),
  KEY `sent_emails_ses_message_id_index` (`ses_message_id`),
  KEY `sent_emails_sent_at_index` (`sent_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `service_subscribers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `service_subscribers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `service_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `service_subscribers_service_id_user_id_unique` (`service_id`,`user_id`),
  KEY `service_subscribers_user_id_foreign` (`user_id`),
  CONSTRAINT `service_subscribers_service_id_foreign` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE CASCADE,
  CONSTRAINT `service_subscribers_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `services`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `services` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `kind` varchar(16) NOT NULL,
  `vendor_id` bigint(20) unsigned DEFAULT NULL,
  `account_number` varchar(100) DEFAULT NULL,
  `provider_id` varchar(255) DEFAULT NULL,
  `reference` varchar(100) DEFAULT NULL,
  `portal_url` varchar(255) DEFAULT NULL,
  `cost` decimal(10,2) DEFAULT NULL,
  `term` varchar(12) DEFAULT NULL,
  `quantity` int(10) unsigned DEFAULT NULL,
  `purchased_on` date DEFAULT NULL,
  `expires_on` date DEFAULT NULL,
  `auto_renew` tinyint(1) NOT NULL DEFAULT 0,
  `status` varchar(12) NOT NULL DEFAULT 'active',
  `dns_host` varchar(255) DEFAULT NULL,
  `hostnames` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `checked_at` timestamp NULL DEFAULT NULL,
  `found_expires_on` date DEFAULT NULL,
  `found_detail` varchar(255) DEFAULT NULL,
  `check_problem` varchar(255) DEFAULT NULL,
  `reminded_on` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `services_public_id_unique` (`public_id`),
  KEY `services_tenant_id_foreign` (`tenant_id`),
  KEY `services_vendor_id_foreign` (`vendor_id`),
  KEY `services_organization_id_status_expires_on_index` (`organization_id`,`status`,`expires_on`),
  CONSTRAINT `services_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `services_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `services_vendor_id_foreign` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `payload` longtext NOT NULL,
  `last_activity` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sign_in_alerts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sign_in_alerts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `known_device_id` bigint(20) unsigned DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `token_hash` char(64) NOT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `browser` varchar(255) DEFAULT NULL,
  `signed_in_at` timestamp NOT NULL,
  `expires_at` timestamp NOT NULL,
  `used_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sign_in_alerts_token_hash_unique` (`token_hash`),
  KEY `sign_in_alerts_user_id_foreign` (`user_id`),
  KEY `sign_in_alerts_known_device_id_foreign` (`known_device_id`),
  CONSTRAINT `sign_in_alerts_known_device_id_foreign` FOREIGN KEY (`known_device_id`) REFERENCES `known_devices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `sign_in_alerts_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sign_in_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sign_in_codes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `owner_type` varchar(255) NOT NULL,
  `owner_id` bigint(20) unsigned NOT NULL,
  `code_hash` varchar(64) NOT NULL,
  `sent_to` varchar(255) NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `expires_at` timestamp NOT NULL,
  `consumed_at` timestamp NULL DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sign_in_codes_owner_type_owner_id_index` (`owner_type`,`owner_id`),
  KEY `sign_in_codes_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `software`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `software` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `publisher` varchar(120) DEFAULT NULL,
  `category` varchar(20) NOT NULL DEFAULT 'other',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `software_public_id_unique` (`public_id`),
  KEY `software_tenant_id_foreign` (`tenant_id`),
  KEY `software_organization_id_foreign` (`organization_id`),
  CONSTRAINT `software_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `software_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `storage_connections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `storage_connections` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `provider` varchar(20) NOT NULL DEFAULT 'custom',
  `endpoint` varchar(255) NOT NULL,
  `region` varchar(50) NOT NULL DEFAULT 'auto',
  `bucket` varchar(255) NOT NULL,
  `prefix` varchar(255) DEFAULT NULL,
  `path_style` tinyint(1) NOT NULL DEFAULT 0,
  `access_key` text NOT NULL,
  `secret_key` text NOT NULL,
  `is_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `verified_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `storage_connections_public_id_unique` (`public_id`),
  UNIQUE KEY `storage_connections_tenant_id_unique` (`tenant_id`),
  CONSTRAINT `storage_connections_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `subnets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `subnets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `network` varchar(50) NOT NULL,
  `version` tinyint(3) unsigned NOT NULL,
  `prefix` tinyint(3) unsigned NOT NULL,
  `range_start` varbinary(16) NOT NULL,
  `range_end` varbinary(16) NOT NULL,
  `name` varchar(255) NOT NULL,
  `vlan_id` bigint(20) unsigned DEFAULT NULL,
  `location_id` bigint(20) unsigned DEFAULT NULL,
  `gateway` varchar(45) DEFAULT NULL,
  `dns_servers` varchar(255) DEFAULT NULL,
  `dhcp_start` varchar(45) DEFAULT NULL,
  `dhcp_end` varchar(45) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `subnets_public_id_unique` (`public_id`),
  KEY `subnets_tenant_id_foreign` (`tenant_id`),
  KEY `subnets_vlan_id_foreign` (`vlan_id`),
  KEY `subnets_location_id_foreign` (`location_id`),
  KEY `subnets_organization_id_version_range_start_index` (`organization_id`,`version`,`range_start`),
  CONSTRAINT `subnets_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `subnets_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `subnets_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `subnets_vlan_id_foreign` FOREIGN KEY (`vlan_id`) REFERENCES `vlans` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tasks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `notes` text DEFAULT NULL,
  `due_on` date DEFAULT NULL,
  `assigned_to_user_id` bigint(20) unsigned DEFAULT NULL,
  `subject_type` varchar(255) DEFAULT NULL,
  `subject_id` bigint(20) unsigned DEFAULT NULL,
  `created_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `completed_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tasks_public_id_unique` (`public_id`),
  KEY `tasks_tenant_id_foreign` (`tenant_id`),
  KEY `tasks_assigned_to_user_id_foreign` (`assigned_to_user_id`),
  KEY `tasks_subject_type_subject_id_index` (`subject_type`,`subject_id`),
  KEY `tasks_created_by_user_id_foreign` (`created_by_user_id`),
  KEY `tasks_completed_by_user_id_foreign` (`completed_by_user_id`),
  KEY `tasks_organization_id_completed_at_due_on_index` (`organization_id`,`completed_at`,`due_on`),
  CONSTRAINT `tasks_assigned_to_user_id_foreign` FOREIGN KEY (`assigned_to_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_completed_by_user_id_foreign` FOREIGN KEY (`completed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_created_by_user_id_foreign` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `tasks_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tenant_warnings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tenant_warnings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `kind` varchar(30) NOT NULL DEFAULT 'library_abuse',
  `about` varchar(255) NOT NULL,
  `reason` varchar(500) NOT NULL,
  `by` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `tenant_warnings_tenant_id_foreign` (`tenant_id`),
  CONSTRAINT `tenant_warnings_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `tenants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tenants` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `slug` varchar(40) NOT NULL,
  `name` varchar(255) NOT NULL,
  `short_name` varchar(20) DEFAULT NULL,
  `manages_clients` tinyint(1) NOT NULL DEFAULT 0,
  `clients_delete_on` date DEFAULT NULL,
  `settings` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`settings`)),
  `feature_overrides` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`feature_overrides`)),
  `timezone` varchar(64) NOT NULL DEFAULT 'UTC',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `library_submissions_off_at` timestamp NULL DEFAULT NULL,
  `vault_mode` varchar(10) DEFAULT NULL,
  `vault_key` text DEFAULT NULL,
  `vault_enabled_at` timestamp NULL DEFAULT NULL,
  `vault_enabled_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `staged_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tenants_slug_unique` (`slug`),
  UNIQUE KEY `tenants_public_id_unique` (`public_id`),
  KEY `tenants_vault_enabled_by_user_id_foreign` (`vault_enabled_by_user_id`),
  CONSTRAINT `tenants_vault_enabled_by_user_id_foreign` FOREIGN KEY (`vault_enabled_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_notifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `kind` varchar(40) NOT NULL,
  `data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`data`)),
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_notifications_public_id_unique` (`public_id`),
  KEY `user_notifications_user_id_read_at_created_at_index` (`user_id`,`read_at`,`created_at`),
  KEY `user_notifications_tenant_id_index` (`tenant_id`),
  CONSTRAINT `user_notifications_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `user_notifications_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `former_email` varchar(255) DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `identity_provider` varchar(20) DEFAULT NULL,
  `two_factor_secret` text DEFAULT NULL,
  `two_factor_recovery_codes` text DEFAULT NULL,
  `two_factor_confirmed_at` timestamp NULL DEFAULT NULL,
  `external_id` varchar(255) DEFAULT NULL,
  `identity_issuer` varchar(255) DEFAULT NULL,
  `identity_email` varchar(255) DEFAULT NULL,
  `identity_username` varchar(255) DEFAULT NULL,
  `identity_source` varchar(8) DEFAULT NULL,
  `provisioning_id` varchar(255) DEFAULT NULL,
  `invited_by_user_id` bigint(20) unsigned DEFAULT NULL,
  `invitation_link_hash` varchar(64) DEFAULT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `session_generation` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `last_login_at` timestamp NULL DEFAULT NULL,
  `deactivated_at` timestamp NULL DEFAULT NULL,
  `recent_organization_ids` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`recent_organization_ids`)),
  `calendar_token_hash` char(64) DEFAULT NULL,
  `password_sign_in_suspended_at` timestamp NULL DEFAULT NULL,
  `password_sign_in_suspension_reason` varchar(10) DEFAULT NULL,
  `pending_email` varchar(255) DEFAULT NULL,
  `pending_email_code` varchar(255) DEFAULT NULL,
  `pending_email_expires_at` timestamp NULL DEFAULT NULL,
  `pending_email_attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `pending_email_by` varchar(20) DEFAULT NULL,
  `equipment_reminders` tinyint(1) NOT NULL DEFAULT 0,
  `equipment_reminded_on` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_tenant_id_email_unique` (`tenant_id`,`email`),
  UNIQUE KEY `users_public_id_unique` (`public_id`),
  UNIQUE KEY `users_calendar_token_hash_unique` (`calendar_token_hash`),
  UNIQUE KEY `users_tenant_id_identity_provider_external_id_unique` (`tenant_id`,`identity_provider`,`external_id`),
  KEY `users_tenant_id_provisioning_id_index` (`tenant_id`,`provisioning_id`),
  KEY `users_identity_username_index` (`identity_username`),
  CONSTRAINT `users_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vendor_contacts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vendor_contacts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `vendor_id` bigint(20) unsigned NOT NULL,
  `type` varchar(12) NOT NULL,
  `label` varchar(60) DEFAULT NULL,
  `name` varchar(255) DEFAULT NULL,
  `phones` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`phones`)),
  `emails` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`emails`)),
  `notes` text DEFAULT NULL,
  `sort` smallint(5) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `vendor_contacts_public_id_unique` (`public_id`),
  KEY `vendor_contacts_vendor_id_foreign` (`vendor_id`),
  KEY `vendor_contacts_tenant_id_vendor_id_index` (`tenant_id`,`vendor_id`),
  CONSTRAINT `vendor_contacts_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `vendor_contacts_vendor_id_foreign` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vendors`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vendors` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `provides` varchar(255) DEFAULT NULL,
  `account_number` varchar(100) DEFAULT NULL,
  `website` varchar(255) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `custom` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`custom`)),
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `vendors_tenant_id_name_unique` (`tenant_id`,`name`),
  UNIQUE KEY `vendors_public_id_unique` (`public_id`),
  CONSTRAINT `vendors_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `virtual_machines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `virtual_machines` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `kind` varchar(12) NOT NULL DEFAULT 'vm',
  `name` varchar(120) NOT NULL,
  `hostname` varchar(255) DEFAULT NULL,
  `cluster_id` bigint(20) unsigned DEFAULT NULL,
  `host_asset_id` bigint(20) unsigned DEFAULT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'active',
  `os` varchar(120) DEFAULT NULL,
  `os_version` varchar(60) DEFAULT NULL,
  `vendor_id` bigint(20) unsigned DEFAULT NULL,
  `vcpus` smallint(5) unsigned DEFAULT NULL,
  `memory_gb` decimal(8,2) DEFAULT NULL,
  `disks` varchar(255) DEFAULT NULL,
  `custom` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`custom`)),
  `notes` text DEFAULT NULL,
  `decommissioned_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `virtual_machines_public_id_unique` (`public_id`),
  KEY `virtual_machines_tenant_id_foreign` (`tenant_id`),
  KEY `virtual_machines_cluster_id_foreign` (`cluster_id`),
  KEY `virtual_machines_host_asset_id_foreign` (`host_asset_id`),
  KEY `virtual_machines_vendor_id_foreign` (`vendor_id`),
  KEY `virtual_machines_organization_id_name_index` (`organization_id`,`name`),
  KEY `virtual_machines_organization_id_status_index` (`organization_id`,`status`),
  CONSTRAINT `virtual_machines_cluster_id_foreign` FOREIGN KEY (`cluster_id`) REFERENCES `clusters` (`id`) ON DELETE SET NULL,
  CONSTRAINT `virtual_machines_host_asset_id_foreign` FOREIGN KEY (`host_asset_id`) REFERENCES `assets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `virtual_machines_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `virtual_machines_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `virtual_machines_vendor_id_foreign` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vlans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vlans` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `number` smallint(5) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `location_id` bigint(20) unsigned DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `vlans_public_id_unique` (`public_id`),
  KEY `vlans_tenant_id_foreign` (`tenant_id`),
  KEY `vlans_location_id_foreign` (`location_id`),
  KEY `vlans_organization_id_number_index` (`organization_id`,`number`),
  CONSTRAINT `vlans_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `vlans_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `vlans_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `warranty_contracts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `warranty_contracts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(14) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `tenant_id` bigint(20) unsigned NOT NULL,
  `organization_id` bigint(20) unsigned NOT NULL,
  `vendor_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `order_number` varchar(100) DEFAULT NULL,
  `contract_number` varchar(100) DEFAULT NULL,
  `coverage` varchar(255) DEFAULT NULL,
  `purchased_at` date DEFAULT NULL,
  `starts_at` date DEFAULT NULL,
  `ends_at` date DEFAULT NULL,
  `cost` decimal(12,2) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `warranty_contracts_public_id_unique` (`public_id`),
  KEY `warranty_contracts_tenant_id_foreign` (`tenant_id`),
  KEY `warranty_contracts_vendor_id_foreign` (`vendor_id`),
  KEY `warranty_contracts_organization_id_ends_at_index` (`organization_id`,`ends_at`),
  CONSTRAINT `warranty_contracts_organization_id_foreign` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`),
  CONSTRAINT `warranty_contracts_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`),
  CONSTRAINT `warranty_contracts_vendor_id_foreign` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

/*M!999999\- enable the sandbox mode */ 
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (1,'0001_01_01_000000_create_users_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (2,'0001_01_01_000001_create_cache_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (3,'0001_01_01_000002_create_jobs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (4,'2026_10_08_000001_create_tenants_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (5,'2026_10_08_000002_create_activity_log_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (6,'2026_10_09_000001_make_users_tenant_owned',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (7,'2026_10_09_000002_create_permission_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (8,'2026_10_09_000003_install_permissions',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (9,'2026_10_09_000003a_create_locations_and_departments_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (10,'2026_10_09_000003b_create_asset_statuses_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (11,'2026_10_09_000003c_create_vendors_and_warranty_contracts_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (12,'2026_10_09_000004_create_assets_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (13,'2026_10_09_000005_let_technicians_manage_the_catalog',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (14,'2026_10_09_000006_create_employees_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (15,'2026_10_09_000007_create_asset_custody_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (16,'2026_10_09_000008_create_asset_tag_series_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (17,'2026_10_09_000009_create_asset_fields_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (18,'2026_10_09_000010_add_manages_clients_to_tenants',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (19,'2026_10_09_000011_add_settings_to_tenants',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (20,'2026_10_09_000015_add_department_and_loans',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (21,'2026_10_09_000016_add_preprinted_tag_batches',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (22,'2026_10_09_000017_create_email_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (23,'2026_10_09_000018_create_admins_and_sign_in_codes',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (24,'2026_10_09_000019_add_feature_overrides_to_tenants',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (25,'2026_10_09_000023_give_platform_settings_an_id',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (26,'2026_10_09_000030_add_sign_in_columns_to_users_and_admins',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (27,'2026_10_09_000031_add_location_to_employees',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (28,'2026_10_09_000031_add_public_ids',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (29,'2026_10_09_000032_add_phones_and_contractor_to_employees',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (30,'2026_10_09_000033_add_recent_organizations_to_users',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (31,'2026_10_09_000034_create_tasks_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (32,'2026_10_09_000035_create_documentation_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (33,'2026_10_10_000001_create_doc_attachments_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (34,'2026_10_10_000003_create_files_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (35,'2026_10_10_000004_create_storage_connections_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (36,'2026_10_10_000005_keep_share_link_tokens_encrypted',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (37,'2026_10_10_000006_create_file_share_opens_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (38,'2026_10_10_000007_make_the_activity_log_admin_only',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (39,'2026_10_10_000008_add_content_deleted_to_files',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (40,'2026_10_10_000009_add_public_ids_to_roles',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (41,'2026_10_10_000010_create_passkeys_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (42,'2026_10_10_000011_create_change_log_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (43,'2026_10_10_000012_add_ticket_url_to_changes',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (44,'2026_10_10_000013_create_change_files_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (45,'2026_10_10_000014_create_network_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (46,'2026_10_10_000015_create_circuits_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (47,'2026_10_10_000016_add_network_roles_and_connections',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (48,'2026_10_10_000017_create_services_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (49,'2026_10_10_000018_add_checks_to_services',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (50,'2026_10_10_000019_create_service_subscribers_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (51,'2026_10_10_000020_add_provider_id_to_services',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (52,'2026_10_10_000021_add_address_and_disposal_vendor',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (53,'2026_10_10_000022_add_palo_alto_make',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (54,'2026_10_10_000023_create_checklists_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (55,'2026_10_10_000024_let_technicians_manage_employees',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (56,'2026_10_10_000025_add_loan_reminded_on_to_asset_custody',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (57,'2026_10_10_000026_add_end_of_life_override_and_suggested_lifetimes',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (58,'2026_10_10_000027_add_room_and_custom_field_help',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (59,'2026_10_10_000028_add_archived_at_to_types_and_makes',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (60,'2026_10_10_000029_create_software_and_licenses',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (61,'2026_10_10_000030_add_calendar_token_to_users',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (62,'2026_10_10_000031_create_contacts_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (63,'2026_10_10_000032_create_label_templates',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (64,'2026_10_10_000033_create_racks_and_ports',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (65,'2026_10_10_000035_create_known_devices',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (66,'2026_10_10_000037_add_rooms_and_rack_details',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (67,'2026_10_10_000038_create_ports',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (68,'2026_10_10_000039_create_power',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (69,'2026_10_10_000041_add_poe_to_ports',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (70,'2026_10_11_000042_add_trunking_to_ports',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (71,'2026_10_11_000043_add_entra_email_to_users',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (72,'2026_10_11_000044_scim_provisions_employees',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (73,'2026_10_11_000045_replace_owner_with_billing_email',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (74,'2026_10_11_000046_scim_provisions_users_again',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (75,'2026_10_11_000050_create_data_exports',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (76,'2026_10_11_000056_add_provider_to_storage_connections',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (77,'2026_10_12_000060_rooms_on_equipment_are_records',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (78,'2026_10_12_000061_add_rack_items_and_shelves',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (79,'2026_10_12_000062_add_clients_delete_on_to_tenants',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (80,'2026_10_12_000063_create_asset_share_codes',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (81,'2026_10_12_000064_create_device_catalog',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (82,'2026_10_12_000065_add_contributions_to_device_models',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (83,'2026_10_12_000067_add_camera_type',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (84,'2026_10_12_000068_create_device_model_images',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (85,'2026_10_12_000069_network_roles_become_types',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (86,'2026_10_12_000070_add_qr_settings_to_organizations',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (87,'2026_10_12_000071_create_file_subjects',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (88,'2026_10_12_000072_add_rack_side_and_role_to_assets',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (89,'2026_10_12_000073_add_cables_to_connections',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (90,'2026_10_12_000074_create_ip_ranges',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (91,'2026_10_13_000075_add_typical_draw_to_device_models',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (92,'2026_10_13_000077_add_equipment_retirement',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (93,'2026_10_14_000078_add_library_review_to_device_models',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (94,'2026_10_14_000079_add_library_submissions_off_to_tenants',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (95,'2026_10_14_000080_add_removed_at_to_device_model_images',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (96,'2026_10_14_000081_add_entra_upn_to_users',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (97,'2026_10_14_000082_add_pending_email_to_users',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (98,'2026_10_14_000083_add_pending_email_by_to_users',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (99,'2026_10_15_000084_add_equipment_reminders_to_users',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (100,'2026_10_15_000085_create_the_vault',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (101,'2026_10_15_000086_create_device_configs',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (102,'2026_10_15_000089_drop_url_from_secrets',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (103,'2026_10_16_000094_create_api_tokens',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (104,'2026_10_16_000095_add_api_token_to_checklists_and_doc_attachments',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (105,'2026_10_16_000096_add_rotation_to_api_tokens',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (106,'2026_10_16_000103_add_actor_via_to_activity_log',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (107,'2026_10_16_000140_add_details_to_locations',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (108,'2026_10_16_000141_add_account_and_block_to_circuits',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (109,'2026_10_16_000142_add_applies_to_to_asset_fields',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (110,'2026_10_16_000143_create_vendor_contacts',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (111,'2026_10_16_000150_create_clusters_and_virtual_machines',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (112,'2026_10_16_000151_widen_custom_field_applies_to',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (113,'2026_10_16_000152_add_short_name_to_tenants',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (114,'2026_10_16_000153_virtual_machine_status',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (115,'2026_10_16_000160_create_links',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (116,'2026_10_16_000161_add_links_manage_permission',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (117,'2026_10_16_000170_create_circuit_map',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (118,'2026_10_16_000190_create_phone_hand_offs',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (119,'2026_10_17_000200_add_image_to_locations',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (120,'2026_10_19_000210_create_published_services',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (121,'2026_10_19_000230_create_doc_upload_requests',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (122,'2026_10_19_000240_add_result_to_doc_upload_requests',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (123,'2026_10_19_000270_add_phones_to_locations',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (124,'2026_10_20_000340_create_user_notifications_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (125,'2026_10_22_000100_add_former_email_to_users',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (126,'2026_10_23_000200_add_former_email_to_employees',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (127,'2026_10_27_000100_seeded_copy_says_assign_or_lend',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (128,'2026_10_31_000100_create_doc_folders_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (129,'2026_10_31_000100_own_organization_takes_the_company_name',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (130,'2026_10_31_000110_add_folder_id_to_doc_pages',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (131,'2026_11_01_000100_add_pinned_to_doc_pages',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (132,'2026_11_11_000100_add_equipment_reminded_on_to_users',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (133,'2026_11_12_000100_create_packages_tables',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (134,'2026_11_12_000200_generic_identity_columns',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (135,'2026_11_16_000100_add_invitation_link_hash_to_users',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (136,'2026_11_16_000100_create_inbox_messages_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (137,'2026_11_18_000100_create_install_state_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (138,'2026_11_18_000200_add_nightly_backup_to_install_state',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (139,'2026_11_25_000100_add_include_files_to_data_exports',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (140,'2026_11_25_000100_add_release_check_to_install_state',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (141,'2026_11_25_000100_create_oidc_settings_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (142,'2026_11_25_000100_users_identity_unique_by_provider',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (143,'2026_11_25_000200_add_staged_at_to_tenants',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (144,'2026_11_25_000200_widen_user_identity_columns',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (145,'2026_11_25_000300_add_display_name_to_oidc_settings',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (146,'2026_11_25_000400_add_new_people_to_oidc_settings',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (147,'2026_11_25_000500_add_dismissed_version_to_install_state',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (148,'2026_11_25_000500_add_only_way_in_to_oidc_settings',1);
SET time_zone = '+00:00';
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('1','typ_zUMAWt86QC',NULL,'laptop','Laptop','10','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('2','typ_bVKKKN28sC',NULL,'desktop','Desktop','10','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('3','typ_eqfxcbVVJz',NULL,'workstation','Workstation','10','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('4','typ_X3CCjMVtxp',NULL,'server','Server','10','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('5','typ_fkgTNtRpw7',NULL,'phone','Phone','10','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('6','typ_Y9MBqGz5Du',NULL,'tablet','Tablet','10','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('7','typ_hubbc243Cd',NULL,'monitor','Monitor','10','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('8','typ_cTQyvuxjhx',NULL,'dock','Dock','10','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('9','typ_7U4JL9Uqcu',NULL,'printer','Printer','10','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('10','typ_g3DVasmXma',NULL,'network','Network device','10','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('11','typ_YuBEKBsbJW',NULL,'other','Other','10','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('12','typ_qAfRTPa7xZ',NULL,'camera','Camera','10','2026-12-01 04:29:52','2026-12-01 04:29:52',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('13','typ_BbuZuGcdaz',NULL,'switch','Switch','10','2026-12-01 04:29:52','2026-12-01 04:29:52',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('14','typ_PunHVVJ6Be',NULL,'router','Router','10','2026-12-01 04:29:52','2026-12-01 04:29:52',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('15','typ_jLCvgkeBPf',NULL,'firewall','Firewall','10','2026-12-01 04:29:52','2026-12-01 04:29:52',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('16','typ_ffzg2EaZhD',NULL,'access_point','Wireless access point','10','2026-12-01 04:29:52','2026-12-01 04:29:52',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('17','typ_D554QazHj8',NULL,'storage','Storage','10','2026-12-01 04:29:52','2026-12-01 04:29:52',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('18','typ_vWurNgjpBH',NULL,'ups','UPS','10','2026-12-01 04:29:52','2026-12-01 04:29:52',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('19','typ_pwPNYbCEna',NULL,'pdu','PDU','10','2026-12-01 04:29:52','2026-12-01 04:29:52',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('20','typ_hHNPm7phqr',NULL,'patch_panel','Patch panel','10','2026-12-01 04:29:52','2026-12-01 04:29:52',NULL);
INSERT INTO `asset_types` (`id`,`public_id`,`tenant_id`,`key`,`name`,`sort`,`created_at`,`updated_at`,`archived_at`) VALUES ('21','typ_EzCPWy4TAc',NULL,'console_server','Console server','10','2026-12-01 04:29:52','2026-12-01 04:29:52',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('1','mfr_ybejNtDs34',NULL,'apple','Apple','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('2','mfr_Wzp7tyW2wu',NULL,'dell','Dell','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('3','mfr_6vdKYBSHJB',NULL,'hp','HP','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('4','mfr_xb2RyxtxyM',NULL,'lenovo','Lenovo','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('5','mfr_fVNDMJ8ZRe',NULL,'microsoft','Microsoft','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('6','mfr_VMXsdF7cdn',NULL,'samsung','Samsung','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('7','mfr_MRWQVNSUfG',NULL,'asus','Asus','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('8','mfr_gNT7cjm6b8',NULL,'acer','Acer','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('9','mfr_J5JShmXSSE',NULL,'cisco','Cisco','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('10','mfr_NQ4ch8rGDy',NULL,'ubiquiti','Ubiquiti','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('11','mfr_DpYuwwH7Gw',NULL,'brother','Brother','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('12','mfr_T3ChwGsBDV',NULL,'canon','Canon','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('13','mfr_PhKkbQCjks',NULL,'epson','Epson','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('14','mfr_2Sb3RjkBuP',NULL,'logitech','Logitech','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('15','mfr_vDC84uqgA4',NULL,'other','Other','2026-12-01 04:29:47','2026-12-01 04:29:47',NULL);
INSERT INTO `manufacturers` (`id`,`public_id`,`tenant_id`,`key`,`name`,`created_at`,`updated_at`,`archived_at`) VALUES ('16','mfr_3sN2R8nVg9',NULL,'paloalto','Palo Alto Networks','2026-12-01 04:29:50','2026-12-01 04:29:50',NULL);
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('1','assets.view','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('2','assets.create','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('3','assets.assign','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('4','assets.update','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('5','assets.dispose','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('6','assets.delete','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('7','reports.view','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('8','employees.view','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('9','employees.manage','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('10','catalog.manage','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('11','tags.manage','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('12','audit.view','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('13','users.manage','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('14','settings.manage','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('15','tasks.manage','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('16','docs.view','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('17','docs.manage','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('18','files.view','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('19','files.manage','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('20','changes.view','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('21','changes.manage','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('22','changes.approve','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('23','network.view','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('24','network.manage','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('25','services.view','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('26','services.manage','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('27','checklists.view','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('28','checklists.manage','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('29','checklists.templates','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('30','licenses.view','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('31','licenses.manage','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('32','secrets.view','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('33','secrets.manage','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('34','links.manage','web','2026-12-01 04:29:47','2026-12-01 04:29:47');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('35','library.submit','web','2026-12-01 04:29:53','2026-12-01 04:29:53');
INSERT INTO `permissions` (`id`,`name`,`guard_name`,`created_at`,`updated_at`) VALUES ('36','library.approve','web','2026-12-01 04:29:53','2026-12-01 04:29:53');
