-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: dar_elkhebra_local
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `account_balances`
--

DROP TABLE IF EXISTS `account_balances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `account_balances` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `fiscal_period_id` bigint(20) unsigned NOT NULL,
  `debit_balance` decimal(15,2) NOT NULL DEFAULT 0.00,
  `credit_balance` decimal(15,2) NOT NULL DEFAULT 0.00,
  `net_balance` decimal(15,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `account_balances_account_id_fiscal_period_id_unique` (`account_id`,`fiscal_period_id`),
  KEY `account_balances_fiscal_period_id_account_id_index` (`fiscal_period_id`,`account_id`),
  KEY `account_balances_tenant_id_index` (`tenant_id`),
  CONSTRAINT `account_balances_account_id_foreign` FOREIGN KEY (`account_id`) REFERENCES `chart_of_accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `account_balances_fiscal_period_id_foreign` FOREIGN KEY (`fiscal_period_id`) REFERENCES `fiscal_periods` (`id`) ON DELETE CASCADE,
  CONSTRAINT `account_balances_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `account_balances`
--

LOCK TABLES `account_balances` WRITE;
/*!40000 ALTER TABLE `account_balances` DISABLE KEYS */;
/*!40000 ALTER TABLE `account_balances` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ai_brain_alerts`
--

DROP TABLE IF EXISTS `ai_brain_alerts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ai_brain_alerts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `category` varchar(64) NOT NULL,
  `severity` varchar(32) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text DEFAULT NULL,
  `meta` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`meta`)),
  `source` varchar(128) DEFAULT NULL,
  `resolved_at` timestamp NULL DEFAULT NULL,
  `resolved_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ai_brain_alerts_category_index` (`category`),
  KEY `ai_brain_alerts_severity_index` (`severity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ai_brain_alerts`
--

LOCK TABLES `ai_brain_alerts` WRITE;
/*!40000 ALTER TABLE `ai_brain_alerts` DISABLE KEYS */;
/*!40000 ALTER TABLE `ai_brain_alerts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `appreciations`
--

DROP TABLE IF EXISTS `appreciations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `appreciations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `award_type_id` bigint(20) unsigned NOT NULL,
  `award_name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `value` decimal(10,2) NOT NULL DEFAULT 0.00,
  `award_date` date NOT NULL,
  `awarded_by` bigint(20) unsigned NOT NULL,
  `achievement` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `certificate_path` varchar(255) DEFAULT NULL,
  `is_public` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `appreciations_award_type_id_foreign` (`award_type_id`),
  KEY `appreciations_awarded_by_foreign` (`awarded_by`),
  KEY `appreciations_user_id_award_date_index` (`user_id`,`award_date`),
  KEY `appreciations_tenant_id_index` (`tenant_id`),
  CONSTRAINT `appreciations_award_type_id_foreign` FOREIGN KEY (`award_type_id`) REFERENCES `award_types` (`id`) ON DELETE CASCADE,
  CONSTRAINT `appreciations_awarded_by_foreign` FOREIGN KEY (`awarded_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `appreciations_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `appreciations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `appreciations`
--

LOCK TABLES `appreciations` WRITE;
/*!40000 ALTER TABLE `appreciations` DISABLE KEYS */;
/*!40000 ALTER TABLE `appreciations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `assets`
--

DROP TABLE IF EXISTS `assets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `assets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `inventory_item_id` bigint(20) unsigned NOT NULL,
  `asset_tag` varchar(255) DEFAULT NULL,
  `serial_number` varchar(255) DEFAULT NULL,
  `condition` enum('new','good','fair','damaged','retired') NOT NULL DEFAULT 'new',
  `status` enum('available','assigned','maintenance','out_of_order','broken','retired') DEFAULT 'available',
  `assigned_to` bigint(20) unsigned DEFAULT NULL,
  `assigned_at` timestamp NULL DEFAULT NULL,
  `location` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `assets_asset_tag_unique` (`asset_tag`),
  KEY `assets_inventory_item_id_status_index` (`inventory_item_id`,`status`),
  KEY `assets_assigned_to_index` (`assigned_to`),
  KEY `assets_status_index` (`status`),
  KEY `assets_tenant_id_index` (`tenant_id`),
  CONSTRAINT `assets_assigned_to_foreign` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `assets_inventory_item_id_foreign` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `assets_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assets`
--

LOCK TABLES `assets` WRITE;
/*!40000 ALTER TABLE `assets` DISABLE KEYS */;
INSERT INTO `assets` VALUES (1,NULL,15,'TOY-CAM-001','SN-TOY-CAM-001-2026','new','available',NULL,NULL,'الموقف الرئيسي','أصل من سيارة تويوتا كامري','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(2,NULL,15,'TOY-CAM-002','SN-TOY-CAM-002-2026','fair','available',NULL,NULL,'الموقف الرئيسي','أصل من سيارة تويوتا كامري','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(3,NULL,16,'HON-ACC-001','SN-HON-ACC-001-2026','fair','assigned',NULL,NULL,'الموقف الرئيسي','أصل من سيارة هوندا أكورد','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(4,NULL,17,'NIS-ALT-001','SN-NIS-ALT-001-2026','fair','available',NULL,NULL,'الموقف الرئيسي','أصل من سيارة نيسان ألتيما','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(5,NULL,18,'TOY-HIL-001','SN-TOY-HIL-001-2026','good','assigned',NULL,NULL,'الموقف الرئيسي','أصل من شاحنة تويوتا هايلوكس','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL);
/*!40000 ALTER TABLE `assets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `attendance_logs`
--

DROP TABLE IF EXISTS `attendance_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `date` date NOT NULL,
  `check_in_at` datetime NOT NULL,
  `check_out_at` datetime DEFAULT NULL,
  `check_in_lat` decimal(10,8) DEFAULT NULL,
  `check_in_lng` decimal(11,8) DEFAULT NULL,
  `check_out_lat` decimal(10,8) DEFAULT NULL,
  `check_out_lng` decimal(11,8) DEFAULT NULL,
  `work_from` varchar(50) DEFAULT 'office',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `attendance_logs_user_id_date_index` (`user_id`,`date`),
  KEY `attendance_logs_date_index` (`date`),
  KEY `attendance_logs_tenant_id_index` (`tenant_id`),
  CONSTRAINT `attendance_logs_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `attendance_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `attendance_logs`
--

LOCK TABLES `attendance_logs` WRITE;
/*!40000 ALTER TABLE `attendance_logs` DISABLE KEYS */;
INSERT INTO `attendance_logs` VALUES (1,NULL,1,'2026-03-26','2026-03-26 08:00:00','2026-03-26 12:00:00',30.04440000,31.23570000,30.04440000,31.23570000,'office','جلسة صباحية (بيانات افتراضية)','2026-03-26 07:49:55','2026-03-26 07:49:55'),(2,NULL,1,'2026-03-26','2026-03-26 13:00:00','2026-03-26 17:00:00',30.04540000,31.23670000,30.04440000,31.23570000,'office','جلسة مسائية (بيانات افتراضية)','2026-03-26 07:49:55','2026-03-26 07:49:55'),(3,NULL,2,'2026-03-26','2026-03-26 08:00:00','2026-03-26 12:00:00',30.06260000,31.24970000,30.06260000,31.24970000,'office','جلسة صباحية (بيانات افتراضية)','2026-03-26 07:49:55','2026-03-26 07:49:55'),(4,NULL,2,'2026-03-26','2026-03-26 13:00:00','2026-03-26 17:00:00',30.06360000,31.25070000,30.06260000,31.24970000,'office','جلسة مسائية (بيانات افتراضية)','2026-03-26 07:49:55','2026-03-26 07:49:55'),(5,NULL,3,'2026-03-26','2026-03-26 08:00:00','2026-03-26 12:00:00',30.08750000,31.27190000,30.08750000,31.27190000,'office','جلسة صباحية (بيانات افتراضية)','2026-03-26 07:49:55','2026-03-26 07:49:55'),(6,NULL,3,'2026-03-26','2026-03-26 13:00:00','2026-03-26 17:00:00',30.08850000,31.27290000,30.08750000,31.27190000,'office','جلسة مسائية (بيانات افتراضية)','2026-03-26 07:49:55','2026-03-26 07:49:55'),(7,NULL,4,'2026-03-26','2026-03-26 08:00:00','2026-03-26 12:00:00',30.10000000,31.20000000,30.10000000,31.20000000,'office','جلسة صباحية (بيانات افتراضية)','2026-03-26 07:49:55','2026-03-26 07:49:55'),(8,NULL,4,'2026-03-26','2026-03-26 13:00:00','2026-03-26 17:00:00',30.10100000,31.20100000,30.10000000,31.20000000,'office','جلسة مسائية (بيانات افتراضية)','2026-03-26 07:49:55','2026-03-26 07:49:55'),(9,NULL,5,'2026-03-26','2026-03-26 08:00:00','2026-03-26 12:00:00',30.05000000,31.25000000,30.05000000,31.25000000,'office','جلسة صباحية (بيانات افتراضية)','2026-03-26 07:49:55','2026-03-26 07:49:55'),(10,NULL,5,'2026-03-26','2026-03-26 13:00:00','2026-03-26 17:00:00',30.05100000,31.25100000,30.05000000,31.25000000,'office','جلسة مسائية (بيانات افتراضية)','2026-03-26 07:49:55','2026-03-26 07:49:55'),(11,NULL,1,'2026-03-26','2026-03-26 09:49:55',NULL,30.04440000,31.23570000,NULL,NULL,'office','جلسة مفتوحة (يظهر على الخريطة)','2026-03-26 07:49:55','2026-03-26 07:49:55');
/*!40000 ALTER TABLE `attendance_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `attendance_requests`
--

DROP TABLE IF EXISTS `attendance_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `attendance_id` bigint(20) unsigned DEFAULT NULL,
  `date` date NOT NULL,
  `requested_check_in` time DEFAULT NULL,
  `requested_check_out` time DEFAULT NULL,
  `reason` text NOT NULL,
  `request_type` varchar(255) NOT NULL DEFAULT 'correction',
  `status` varchar(255) NOT NULL DEFAULT 'pending',
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `attendance_requests_attendance_id_foreign` (`attendance_id`),
  KEY `attendance_requests_approved_by_foreign` (`approved_by`),
  KEY `attendance_requests_user_id_status_index` (`user_id`,`status`),
  KEY `attendance_requests_date_index` (`date`),
  KEY `attendance_requests_tenant_id_index` (`tenant_id`),
  CONSTRAINT `attendance_requests_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `attendance_requests_attendance_id_foreign` FOREIGN KEY (`attendance_id`) REFERENCES `attendances` (`id`) ON DELETE CASCADE,
  CONSTRAINT `attendance_requests_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `attendance_requests_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `attendance_requests`
--

LOCK TABLES `attendance_requests` WRITE;
/*!40000 ALTER TABLE `attendance_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `attendance_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `attendances`
--

DROP TABLE IF EXISTS `attendances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendances` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `date` date NOT NULL,
  `check_in` time DEFAULT NULL,
  `check_out` time DEFAULT NULL,
  `total_hours` int(11) NOT NULL DEFAULT 0,
  `overtime_minutes` int(11) NOT NULL DEFAULT 0,
  `status` varchar(255) NOT NULL DEFAULT 'present',
  `is_late` tinyint(1) NOT NULL DEFAULT 0,
  `late_minutes` int(11) NOT NULL DEFAULT 0,
  `is_early_leave` tinyint(1) NOT NULL DEFAULT 0,
  `early_leave_minutes` int(11) NOT NULL DEFAULT 0,
  `work_from` varchar(255) NOT NULL DEFAULT 'office',
  `notes` text DEFAULT NULL,
  `check_in_ip` varchar(255) DEFAULT NULL,
  `check_out_ip` varchar(255) DEFAULT NULL,
  `check_in_location` varchar(255) DEFAULT NULL,
  `check_in_lat` decimal(10,8) DEFAULT NULL,
  `check_in_lng` decimal(11,8) DEFAULT NULL,
  `check_out_location` varchar(255) DEFAULT NULL,
  `check_out_lat` decimal(10,8) DEFAULT NULL,
  `check_out_lng` decimal(11,8) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `attendances_user_id_date_unique` (`user_id`,`date`),
  KEY `attendances_date_status_index` (`date`,`status`),
  KEY `attendances_user_id_index` (`user_id`),
  KEY `attendances_date_index` (`date`),
  KEY `attendances_user_id_date_index` (`user_id`,`date`),
  KEY `attendances_tenant_id_index` (`tenant_id`),
  CONSTRAINT `attendances_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `attendances_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `attendances`
--

LOCK TABLES `attendances` WRITE;
/*!40000 ALTER TABLE `attendances` DISABLE KEYS */;
INSERT INTO `attendances` VALUES (1,NULL,1,'2026-03-26','08:00:00','17:00:00',480,0,'present',0,0,1,780,'office',NULL,NULL,NULL,'30.04440000, 31.23570000',30.04440000,31.23570000,'30.04440000, 31.23570000',30.04440000,31.23570000,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(2,NULL,2,'2026-03-26','08:00:00','17:00:00',480,0,'present',0,0,0,0,'office',NULL,NULL,NULL,'30.06260000, 31.24970000',30.06260000,31.24970000,'30.06260000, 31.24970000',30.06260000,31.24970000,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(3,NULL,3,'2026-03-26','08:00:00','17:00:00',480,0,'present',0,0,0,0,'office',NULL,NULL,NULL,'30.08750000, 31.27190000',30.08750000,31.27190000,'30.08750000, 31.27190000',30.08750000,31.27190000,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(4,NULL,4,'2026-03-26','08:00:00','17:00:00',480,0,'present',0,0,0,0,'office',NULL,NULL,NULL,'30.10000000, 31.20000000',30.10000000,31.20000000,'30.10000000, 31.20000000',30.10000000,31.20000000,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(5,NULL,5,'2026-03-26','08:00:00','17:00:00',480,0,'present',0,0,1,60,'office',NULL,NULL,NULL,'30.05000000, 31.25000000',30.05000000,31.25000000,'30.05000000, 31.25000000',30.05000000,31.25000000,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL);
/*!40000 ALTER TABLE `attendances` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `model_type` varchar(255) NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  `action` varchar(255) NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `old_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`old_values`)),
  `new_values` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`new_values`)),
  `description` text DEFAULT NULL,
  `ip_address` varchar(255) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `audit_logs_model_type_model_id_index` (`model_type`,`model_id`),
  KEY `audit_logs_user_id_created_at_index` (`user_id`,`created_at`),
  KEY `audit_logs_action_index` (`action`),
  KEY `audit_logs_tenant_id_index` (`tenant_id`),
  KEY `audit_logs_created_at_index` (`created_at`),
  CONSTRAINT `audit_logs_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `audit_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_logs`
--

LOCK TABLES `audit_logs` WRITE;
/*!40000 ALTER TABLE `audit_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `autonomous_system_alerts`
--

DROP TABLE IF EXISTS `autonomous_system_alerts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `autonomous_system_alerts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `severity` varchar(32) NOT NULL,
  `category` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `context` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`context`)),
  `status` varchar(32) NOT NULL DEFAULT 'open',
  `resolved_at` timestamp NULL DEFAULT NULL,
  `resolved_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `autonomous_system_alerts_resolved_by_foreign` (`resolved_by`),
  KEY `autonomous_system_alerts_severity_index` (`severity`),
  KEY `autonomous_system_alerts_category_index` (`category`),
  KEY `autonomous_system_alerts_status_index` (`status`),
  CONSTRAINT `autonomous_system_alerts_resolved_by_foreign` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `autonomous_system_alerts`
--

LOCK TABLES `autonomous_system_alerts` WRITE;
/*!40000 ALTER TABLE `autonomous_system_alerts` DISABLE KEYS */;
/*!40000 ALTER TABLE `autonomous_system_alerts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `autonomous_system_config`
--

DROP TABLE IF EXISTS `autonomous_system_config`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `autonomous_system_config` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(128) NOT NULL,
  `value` text DEFAULT NULL,
  `meta` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`meta`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `autonomous_system_config_key_unique` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `autonomous_system_config`
--

LOCK TABLES `autonomous_system_config` WRITE;
/*!40000 ALTER TABLE `autonomous_system_config` DISABLE KEYS */;
/*!40000 ALTER TABLE `autonomous_system_config` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `autonomous_system_insights`
--

DROP TABLE IF EXISTS `autonomous_system_insights`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `autonomous_system_insights` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(64) NOT NULL,
  `module` varchar(64) DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `summary` text DEFAULT NULL,
  `data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`data`)),
  `priority` varchar(32) NOT NULL DEFAULT 'normal',
  `generated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `autonomous_system_insights_type_index` (`type`),
  KEY `autonomous_system_insights_module_index` (`module`),
  KEY `autonomous_system_insights_generated_at_index` (`generated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `autonomous_system_insights`
--

LOCK TABLES `autonomous_system_insights` WRITE;
/*!40000 ALTER TABLE `autonomous_system_insights` DISABLE KEYS */;
/*!40000 ALTER TABLE `autonomous_system_insights` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `autonomous_system_metrics`
--

DROP TABLE IF EXISTS `autonomous_system_metrics`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `autonomous_system_metrics` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `category` varchar(64) NOT NULL,
  `name` varchar(128) NOT NULL,
  `value` decimal(18,4) DEFAULT NULL,
  `meta` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`meta`)),
  `measured_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `autonomous_system_metrics_category_index` (`category`),
  KEY `autonomous_system_metrics_name_index` (`name`),
  KEY `autonomous_system_metrics_measured_at_index` (`measured_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `autonomous_system_metrics`
--

LOCK TABLES `autonomous_system_metrics` WRITE;
/*!40000 ALTER TABLE `autonomous_system_metrics` DISABLE KEYS */;
/*!40000 ALTER TABLE `autonomous_system_metrics` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `autonomous_system_repair_logs`
--

DROP TABLE IF EXISTS `autonomous_system_repair_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `autonomous_system_repair_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `action` varchar(64) NOT NULL,
  `target_type` varchar(128) DEFAULT NULL,
  `target_id` varchar(128) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `before` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`before`)),
  `after` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`after`)),
  `success` tinyint(1) NOT NULL DEFAULT 1,
  `triggered_by_alert_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `autonomous_system_repair_logs_triggered_by_alert_id_foreign` (`triggered_by_alert_id`),
  KEY `autonomous_system_repair_logs_action_index` (`action`),
  CONSTRAINT `autonomous_system_repair_logs_triggered_by_alert_id_foreign` FOREIGN KEY (`triggered_by_alert_id`) REFERENCES `autonomous_system_alerts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `autonomous_system_repair_logs`
--

LOCK TABLES `autonomous_system_repair_logs` WRITE;
/*!40000 ALTER TABLE `autonomous_system_repair_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `autonomous_system_repair_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `award_types`
--

DROP TABLE IF EXISTS `award_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `award_types` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `name_ar` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `type` varchar(255) NOT NULL DEFAULT 'recognition',
  `default_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `icon` varchar(255) DEFAULT NULL,
  `color` varchar(255) NOT NULL DEFAULT '#F59E0B',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `award_types_tenant_id_index` (`tenant_id`),
  CONSTRAINT `award_types_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `award_types`
--

LOCK TABLES `award_types` WRITE;
/*!40000 ALTER TABLE `award_types` DISABLE KEYS */;
INSERT INTO `award_types` VALUES (1,1,'Employee of the Month','موظف الشهر','تقدير شهري للتميز في الأداء','recognition',0.00,'tabler-star','#F59E0B',1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(2,1,'Excellence Award','جائزة التميز','إنجاز استثنائي أو مشروع مميز','achievement',500.00,'tabler-award','#7367F0',1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(3,1,'Performance Bonus','مكافأة أداء','حافز مالي مرتبط بالأهداف','bonus',1000.00,'tabler-currency-pound','#28C76F',1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(4,1,'Thank You Recognition','شكر وتقدير','تقدير غير مالي','recognition',0.00,'tabler-heart','#EA5455',1,'2026-03-26 07:49:54','2026-03-26 07:49:54');
/*!40000 ALTER TABLE `award_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bank_accounts`
--

DROP TABLE IF EXISTS `bank_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `bank_accounts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `account_name` varchar(255) NOT NULL,
  `bank_name` varchar(255) NOT NULL,
  `account_number` varchar(255) NOT NULL,
  `iban` varchar(255) DEFAULT NULL,
  `swift_code` varchar(255) DEFAULT NULL,
  `currency` varchar(3) NOT NULL DEFAULT 'EGP',
  `balance` decimal(15,2) NOT NULL DEFAULT 0.00,
  `opening_balance` decimal(15,2) NOT NULL DEFAULT 0.00,
  `status` enum('active','inactive','closed') NOT NULL DEFAULT 'active',
  `opening_date` date NOT NULL,
  `closing_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `account_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `bank_accounts_created_by_foreign` (`created_by`),
  KEY `bank_accounts_status_currency_index` (`status`,`currency`),
  KEY `bank_accounts_account_number_index` (`account_number`),
  KEY `bank_accounts_account_id_index` (`account_id`),
  KEY `bank_accounts_tenant_id_index` (`tenant_id`),
  CONSTRAINT `bank_accounts_account_id_foreign` FOREIGN KEY (`account_id`) REFERENCES `chart_of_accounts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bank_accounts_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bank_accounts_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bank_accounts`
--

LOCK TABLES `bank_accounts` WRITE;
/*!40000 ALTER TABLE `bank_accounts` DISABLE KEYS */;
INSERT INTO `bank_accounts` VALUES (1,NULL,'Main Business Account','National Bank','123456789',NULL,NULL,'USD',50000.00,50000.00,'active','2025-03-26',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(2,NULL,'Savings Account','Commercial Bank','987654321',NULL,NULL,'USD',25000.00,25000.00,'active','2025-03-26',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL);
/*!40000 ALTER TABLE `bank_accounts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `branches`
--

DROP TABLE IF EXISTS `branches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `branches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `code` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `manager_name` varchar(255) DEFAULT NULL,
  `manager_id` bigint(20) unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `branches_code_unique` (`code`),
  KEY `branches_manager_id_foreign` (`manager_id`),
  KEY `branches_tenant_id_index` (`tenant_id`),
  KEY `branches_is_active_created_at_index` (`is_active`,`created_at`),
  KEY `branches_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  CONSTRAINT `branches_manager_id_foreign` FOREIGN KEY (`manager_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `branches_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `branches`
--

LOCK TABLES `branches` WRITE;
/*!40000 ALTER TABLE `branches` DISABLE KEYS */;
INSERT INTO `branches` VALUES (1,NULL,'الفرع الرئيسي - القاهرة','BR-001','الفرع الرئيسي لمكتب المحاسبة - القاهرة','القاهرة، مصر - الدقي - شارع التحرير','0223456789','cairo@mohaseba-office.com','مدير النظام',1,1,'الفرع الرئيسي - إدارة ومُراجعة','2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(2,NULL,'فرع الإسكندرية','BR-002','فرع مكتب المحاسبة - الإسكندرية','الإسكندرية، مصر - سموحة - شارع 14','0345678901','alex@mohaseba-office.com','محمد علي',NULL,1,'فرع الإسكندرية','2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(3,NULL,'فرع الجيزة','BR-003','فرع مكتب المحاسبة - الجيزة','الجيزة، مصر - الدقي - برج المحاسبة','0234567890','giza@mohaseba-office.com','خالد أحمد',NULL,1,'فرع الجيزة','2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(4,NULL,'فرع مدينة نصر','BR-004','فرع مكتب المحاسبة - مدينة نصر','القاهرة، مصر - مدينة نصر - المنطقة الأولى','0245678901','nasr@mohaseba-office.com','سعد عبدالله',NULL,1,'فرع مدينة نصر','2026-03-26 07:49:58','2026-03-26 07:49:58',NULL);
/*!40000 ALTER TABLE `branches` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cache`
--

DROP TABLE IF EXISTS `cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cache`
--

LOCK TABLES `cache` WRITE;
/*!40000 ALTER TABLE `cache` DISABLE KEYS */;
/*!40000 ALTER TABLE `cache` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cache_locks`
--

DROP TABLE IF EXISTS `cache_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cache_locks`
--

LOCK TABLES `cache_locks` WRITE;
/*!40000 ALTER TABLE `cache_locks` DISABLE KEYS */;
/*!40000 ALTER TABLE `cache_locks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `calendar_events`
--

DROP TABLE IF EXISTS `calendar_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `calendar_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `type` enum('meeting','project','task','reminder','holiday','other') NOT NULL DEFAULT 'meeting',
  `start_date` datetime NOT NULL,
  `end_date` datetime NOT NULL,
  `color` varchar(255) NOT NULL DEFAULT '#997B1B',
  `all_day` tinyint(1) NOT NULL DEFAULT 0,
  `location` varchar(255) DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `client_document_id` bigint(20) unsigned DEFAULT NULL,
  `attendees` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`attendees`)),
  `notes` text DEFAULT NULL,
  `is_recurring` tinyint(1) NOT NULL DEFAULT 0,
  `recurrence_pattern` varchar(255) DEFAULT NULL,
  `recurrence_end_date` date DEFAULT NULL,
  `is_public` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `calendar_events_start_date_end_date_index` (`start_date`,`end_date`),
  KEY `calendar_events_user_id_start_date_index` (`user_id`,`start_date`),
  KEY `calendar_events_type_index` (`type`),
  KEY `calendar_events_tenant_id_index` (`tenant_id`),
  KEY `calendar_events_client_document_id_index` (`client_document_id`),
  CONSTRAINT `calendar_events_client_document_id_foreign` FOREIGN KEY (`client_document_id`) REFERENCES `client_documents` (`id`) ON DELETE SET NULL,
  CONSTRAINT `calendar_events_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `calendar_events_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `calendar_events`
--

LOCK TABLES `calendar_events` WRITE;
/*!40000 ALTER TABLE `calendar_events` DISABLE KEYS */;
INSERT INTO `calendar_events` VALUES (1,NULL,'اجتماع مراجعة الملف','مناقشة تقدم ملف المراجعة والتخطيط للمرحلة القادمة','meeting','2026-03-29 09:00:00','2026-03-29 10:00:00','#997B1B',0,NULL,2,NULL,NULL,NULL,0,NULL,NULL,1,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(2,NULL,'موعد تسليم العميل','تسليم النسخة النهائية من الملف للعميل','project','2026-03-31 14:00:00','2026-03-31 15:00:00','#3B82F6',0,NULL,2,NULL,NULL,NULL,0,NULL,NULL,1,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(3,NULL,'مراجعة فريق المراجعة','مراجعة ملفات الربع القادم ومواعيد التسليم','task','2026-04-02 12:00:00','2026-04-02 13:00:00','#10B981',0,NULL,2,NULL,NULL,NULL,0,NULL,NULL,1,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(4,NULL,'تذكير دفع الفاتورة','تذكير بدفع فاتورة الخدمات الشهرية','reminder','2026-04-05 10:00:00','2026-04-05 10:30:00','#F59E0B',0,NULL,2,NULL,NULL,NULL,0,NULL,NULL,0,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(5,NULL,'عطلة رسمية','يوم العيد الوطني','holiday','2026-04-10 00:00:00','2026-04-10 23:59:00','#8B5CF6',1,NULL,2,NULL,NULL,NULL,0,NULL,NULL,1,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(6,NULL,'اجتماع إدارة','اجتماع دوري مع فريق الإدارة','meeting','2026-03-27 11:00:00','2026-03-27 12:00:00','#997B1B',0,NULL,4,NULL,'[2,4]',NULL,0,NULL,NULL,1,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL);
/*!40000 ALTER TABLE `calendar_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `chart_of_accounts`
--

DROP TABLE IF EXISTS `chart_of_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `chart_of_accounts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `account_code` varchar(20) NOT NULL,
  `account_name` varchar(255) NOT NULL,
  `account_type` enum('assets','liabilities','equity','revenue','expenses') NOT NULL,
  `category` varchar(255) DEFAULT NULL,
  `normal_balance` enum('Debit','Credit') DEFAULT NULL,
  `parent_account_id` bigint(20) unsigned DEFAULT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `level` int(11) NOT NULL DEFAULT 1,
  `full_path` varchar(255) DEFAULT NULL,
  `opening_balance` decimal(15,2) NOT NULL DEFAULT 0.00,
  `current_balance` decimal(15,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `chart_of_accounts_account_code_unique` (`account_code`),
  KEY `chart_of_accounts_account_type_is_active_index` (`account_type`,`is_active`),
  KEY `chart_of_accounts_parent_account_id_index` (`parent_account_id`),
  KEY `chart_of_accounts_normal_balance_index` (`normal_balance`),
  KEY `chart_of_accounts_tenant_id_index` (`tenant_id`),
  CONSTRAINT `chart_of_accounts_parent_account_id_foreign` FOREIGN KEY (`parent_account_id`) REFERENCES `chart_of_accounts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chart_of_accounts_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `chart_of_accounts`
--

LOCK TABLES `chart_of_accounts` WRITE;
/*!40000 ALTER TABLE `chart_of_accounts` DISABLE KEYS */;
INSERT INTO `chart_of_accounts` VALUES (1,1,'1100','النقدية','assets',NULL,'Debit',NULL,NULL,1,1,NULL,0.00,-10000.00,'2026-03-26 07:49:56','2026-03-26 07:49:57'),(2,1,'1200','العملاء / الذمم المدينة','assets',NULL,'Debit',NULL,NULL,1,1,NULL,0.00,0.00,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(3,1,'1300','عهدة موظفين / سلف','assets',NULL,'Debit',NULL,NULL,1,1,NULL,0.00,0.00,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(4,1,'2100','الموردين / الذمم الدائنة','liabilities',NULL,'Credit',NULL,NULL,1,1,NULL,0.00,3000.00,'2026-03-26 07:49:56','2026-03-26 07:49:57'),(5,1,'3100','حقوق الملكية','equity',NULL,'Credit',NULL,NULL,1,1,NULL,0.00,0.00,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(6,1,'4100','إيرادات المبيعات','revenue',NULL,'Credit',NULL,NULL,1,1,NULL,0.00,5000.00,'2026-03-26 07:49:56','2026-03-26 07:49:57'),(7,1,'5100','مصروف الرواتب','expenses',NULL,'Debit',NULL,NULL,1,1,NULL,0.00,18000.00,'2026-03-26 07:49:56','2026-03-26 07:49:57'),(8,1,'5200','مصروفات عامة','expenses',NULL,'Debit',NULL,NULL,1,1,NULL,0.00,0.00,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(9,1,'5300','مصروف النقل والمواصلات','expenses',NULL,'Debit',NULL,NULL,1,1,NULL,0.00,0.00,'2026-03-26 07:49:56','2026-03-26 07:49:56');
/*!40000 ALTER TABLE `chart_of_accounts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `client_activities`
--

DROP TABLE IF EXISTS `client_activities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `client_activities` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `client_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `subject_type` varchar(100) DEFAULT NULL,
  `subject_id` bigint(20) unsigned DEFAULT NULL,
  `description` text NOT NULL,
  `old_value` text DEFAULT NULL,
  `new_value` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `client_activities_client_id_index` (`client_id`),
  KEY `client_activities_user_id_index` (`user_id`),
  KEY `client_activities_action_index` (`action`),
  KEY `client_activities_created_at_index` (`created_at`),
  KEY `client_activities_subject_type_subject_id_index` (`subject_type`,`subject_id`),
  KEY `client_activities_tenant_id_index` (`tenant_id`),
  CONSTRAINT `client_activities_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE CASCADE,
  CONSTRAINT `client_activities_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `client_activities_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `client_activities`
--

LOCK TABLES `client_activities` WRITE;
/*!40000 ALTER TABLE `client_activities` DISABLE KEYS */;
/*!40000 ALTER TABLE `client_activities` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `client_documents`
--

DROP TABLE IF EXISTS `client_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `client_documents` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `client_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `filename` varchar(255) NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_size` bigint(20) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `file_type` varchar(50) DEFAULT NULL,
  `uploaded_by` bigint(20) unsigned NOT NULL,
  `notes` text DEFAULT NULL,
  `renew_at` date DEFAULT NULL,
  `renewal_title` varchar(255) DEFAULT NULL,
  `renewal_description` text DEFAULT NULL,
  `renewal_week_before_notified_at` timestamp NULL DEFAULT NULL,
  `renewal_due_notified_at` timestamp NULL DEFAULT NULL,
  `calendar_event_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `client_documents_client_id_index` (`client_id`),
  KEY `client_documents_uploaded_by_index` (`uploaded_by`),
  KEY `client_documents_file_type_index` (`file_type`),
  KEY `client_documents_tenant_id_index` (`tenant_id`),
  KEY `client_documents_calendar_event_id_foreign` (`calendar_event_id`),
  CONSTRAINT `client_documents_calendar_event_id_foreign` FOREIGN KEY (`calendar_event_id`) REFERENCES `calendar_events` (`id`) ON DELETE SET NULL,
  CONSTRAINT `client_documents_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE CASCADE,
  CONSTRAINT `client_documents_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `client_documents_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `client_documents`
--

LOCK TABLES `client_documents` WRITE;
/*!40000 ALTER TABLE `client_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `client_documents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `client_files`
--

DROP TABLE IF EXISTS `client_files`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `client_files` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `file_number` varchar(255) NOT NULL COMMENT 'رقم الملف',
  `client_id` bigint(20) unsigned DEFAULT NULL,
  `legal_entity` varchar(32) DEFAULT NULL COMMENT 'الكيان القانونى: جمعيه، شركه، فردي',
  `ats` varchar(100) DEFAULT NULL COMMENT 'ا.ت.ص',
  `period` varchar(64) DEFAULT NULL COMMENT 'ق 6-2025 / الفترة',
  `work_code` varchar(64) DEFAULT NULL COMMENT 'ك.عمل',
  `qm` varchar(64) DEFAULT NULL COMMENT 'ق.م',
  `activity` varchar(255) DEFAULT NULL COMMENT 'النشاط',
  `client_phone` varchar(255) DEFAULT NULL COMMENT 'تليفون العميل',
  `phone_number` varchar(255) DEFAULT NULL COMMENT 'رقم تليفون',
  `funder_name` varchar(255) DEFAULT NULL COMMENT 'اسم الممول',
  `funder_address` text DEFAULT NULL COMMENT 'عنوان الممول',
  `mailing_address` text DEFAULT NULL COMMENT 'عنوان المراسلات',
  `declaration_signature` varchar(255) DEFAULT NULL COMMENT 'توقيع الاقرار',
  `card_number` varchar(255) DEFAULT NULL COMMENT 'رقم البطاقة',
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `client_files_file_number_unique` (`file_number`),
  KEY `client_files_created_by_foreign` (`created_by`),
  KEY `client_files_client_id_index` (`client_id`),
  KEY `client_files_file_number_index` (`file_number`),
  KEY `client_files_legal_entity_index` (`legal_entity`),
  KEY `client_files_tenant_id_index` (`tenant_id`),
  CONSTRAINT `client_files_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE SET NULL,
  CONSTRAINT `client_files_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `client_files_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `client_files`
--

LOCK TABLES `client_files` WRITE;
/*!40000 ALTER TABLE `client_files` DISABLE KEYS */;
/*!40000 ALTER TABLE `client_files` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `clients`
--

DROP TABLE IF EXISTS `clients`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `clients` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `sort_order` int(10) unsigned NOT NULL DEFAULT 0,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `company` varchar(255) DEFAULT NULL,
  `activity_type` varchar(255) DEFAULT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `website` varchar(255) DEFAULT NULL,
  `tax_number` varchar(255) DEFAULT NULL,
  `settlement_file_number` varchar(64) DEFAULT NULL,
  `settlement_legal_entity` varchar(32) DEFAULT NULL,
  `settlement_ats` varchar(100) DEFAULT NULL,
  `settlement_period` varchar(64) DEFAULT NULL,
  `settlement_work_code` varchar(64) DEFAULT NULL,
  `settlement_qm` varchar(64) DEFAULT NULL,
  `settlement_activity` varchar(255) DEFAULT NULL,
  `settlement_client_phone` varchar(64) DEFAULT NULL,
  `settlement_phone_number` varchar(64) DEFAULT NULL,
  `settlement_funder_name` varchar(255) DEFAULT NULL,
  `settlement_funder_address` text DEFAULT NULL,
  `settlement_mailing_address` text DEFAULT NULL,
  `settlement_declaration_signature` varchar(255) DEFAULT NULL,
  `settlement_card_number` varchar(64) DEFAULT NULL,
  `status` enum('active','inactive','pending','prospect') NOT NULL DEFAULT 'active',
  `notes` text DEFAULT NULL,
  `follow_up_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `clients_email_unique` (`email`),
  KEY `clients_created_at_index` (`created_at`),
  KEY `clients_status_index` (`status`),
  KEY `clients_tenant_id_index` (`tenant_id`),
  KEY `clients_follow_up_at_index` (`follow_up_at`),
  KEY `clients_sort_order_id_index` (`sort_order`,`id`),
  KEY `clients_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  KEY `clients_status_created_at_index` (`status`,`created_at`),
  CONSTRAINT `clients_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `clients`
--

LOCK TABLES `clients` WRITE;
/*!40000 ALTER TABLE `clients` DISABLE KEYS */;
INSERT INTO `clients` VALUES (1,0,NULL,'أحمد محمد علي','شركة الصناعات الغذائية المتحدة','صناعة غذائية','ahmed@united-food.com','+20 100 123 4567','القاهرة، مصر - مدينة العبور - المنطقة الصناعية','https://united-food.com','123456789',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'active','مراجعة سنوية + إعداد إقرار ضريبي - تعامل منذ 4 سنوات',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(2,0,NULL,'سارة أحمد إبراهيم','مؤسسة البناء والتشييد الحديث','بناء وتشييد','sara@modern-construction.com','+20 101 234 5678','الإسكندرية، مصر - كورنيش البحر 45','https://modern-construction.com','234567890',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'active','إعداد قوائم مالية ومراجعة عقود - ملف كبير',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(3,0,NULL,'محمد خالد حسن',NULL,'مكلف فردي - استشاري','mohamed.khaled@email.com','+20 102 345 6789','الجيزة، مصر - شارع الهرم',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'prospect','عميل محتمل - إقرار ضريبي مفرد - يحتاج متابعة',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(4,0,NULL,'فاطمة محمود سعيد','شركة التجارة الدولية للاستيراد والتصدير','تجارة واستيراد','fatima@international-trade.com','+20 103 456 7890','القاهرة، مصر - مدينة نصر','https://international-trade.com','345678901',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'pending','قيد المراجعة - عرض مراجعة سنوية',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(5,0,NULL,'يوسف علي محمود','مؤسسة الخدمات الطبية المتخصصة','خدمات طبية','youssef@medical-services.com','+20 104 567 8901','المنصورة، مصر - شارع الجلاء','https://medical-services.com','456789012',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'inactive','تم نقل الملف لمكتب آخر - إيقاف مؤقت',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(6,0,NULL,'نادية رشيد كمال','شركة النظم المحاسبية المتكاملة','برمجيات محاسبية','nadia@integrated-systems.eg','+20 105 678 9012','القاهرة، مصر - المعادي','https://integrated-systems.eg','567890123',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'active','مراجعة سنوية + استشارة ضريبية - عقود سنوية',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(7,0,NULL,'عماد الدين سليمان','مجموعة الاستثمار العقاري','استثمار عقاري','emad@realestate-group.com','+20 106 789 0123','القاهرة، مصر - الشيخ زايد','https://realestate-group.com','678901234',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'active','تدقيق ضريبي + إعداد قوائم مالية مجمعة',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(8,0,NULL,'هالة إبراهيم فؤاد',NULL,'مكلفة فردية - محامية','hala.ibrahim@consultant.eg','+20 107 890 1234','الإسكندرية، مصر - سموحة',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'prospect','محتمل - إقرار ضريبي مفرد - جلسة استماع',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(9,0,NULL,'كريم وائل عبدالله','شركة الخليج للاتصالات','اتصالات','karim@gulf-telecom.eg','+20 108 901 2345','القاهرة، مصر - مدينة 6 أكتوبر','https://gulf-telecom.eg','789012345',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'active','مراجعة قانونية مالية + التزامات ضريبية',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(10,0,NULL,'دينا محسن حامد','مؤسسة التعليم الإلكتروني','تعليم','dina@elearning-edu.eg','+20 109 012 3456','الجيزة، مصر - الدقي','https://elearning-edu.eg','890123456',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'pending','عرض مراجعة سنوية - قيد المراجعة',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(11,0,NULL,'طارق جمال الدين','شركة اللوجستيات السريعة','نقل ولوجستيات','tarek@fast-logistics.eg','+20 110 123 4568','القاهرة، مصر - العاشر من رمضان','https://fast-logistics.eg','901234567',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'active','إعداد إقرار ضريبي + كشوف رواتب',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(12,0,NULL,'منى حسين علي','وكالة التسويق الرقمي','تسويق وإعلان','mona@digital-marketing.eg','+20 111 234 5679','القاهرة، مصر - مصر الجديدة','https://digital-marketing.eg','012345678',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'active','إقرار ضريبي + مراجعة ربع سنوية',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(13,0,NULL,'وليد ناصر محمد',NULL,'مكلف فردي','waleed.nasser@gmail.com','+20 112 345 6780','المنصورة، مصر',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'prospect','استفسار عن إعداد إقرار ضريبي مفرد',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(14,0,NULL,'رانيا فتحي صبري','مكتب رانيا للمحاسبة والمراجعة','محاسبة ومراجعة','rania@audit-accounting.eg','+20 113 456 7891','القاهرة، مصر - الزمالك','https://audit-accounting.eg','112345678',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'active','تعاون مهني - مراجعة مشتركة لملف عميل',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(15,0,NULL,'شريف عبدالرحمن','مصنع الأجهزة الإلكترونية','صناعة','sherif@electronics-factory.eg','+20 114 567 8902','العاشر من رمضان، مصر','https://electronics-factory.eg','212345678',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'active','مراجعة سنوية + تدقيق ضريبي صناعي',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(16,0,NULL,'لينا عماد كريم','مركز الأبحاث التطبيقية','بحث علمي','lina@research-center.eg','+20 115 678 9013','الجيزة، مصر - حدائق الأهرام','https://research-center.eg','312345678',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'pending','عرض مراجعة ومنح - قيد التفاوض',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(17,0,NULL,'ياسر محمود إسماعيل','شركة النقل الجماعي','نقل','yasser@transport-co.eg','+20 116 789 0124','الإسكندرية، مصر - برج العرب','https://transport-co.eg','412345678',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'inactive','تعليق مؤقت - إعادة هيكلة الشركة',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL);
/*!40000 ALTER TABLE `clients` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `contract_attachments`
--

DROP TABLE IF EXISTS `contract_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `contract_attachments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `contract_id` bigint(20) unsigned NOT NULL,
  `filename` varchar(255) NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_size` bigint(20) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `uploaded_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `contract_attachments_uploaded_by_foreign` (`uploaded_by`),
  KEY `contract_attachments_contract_id_index` (`contract_id`),
  KEY `contract_attachments_tenant_id_index` (`tenant_id`),
  CONSTRAINT `contract_attachments_contract_id_foreign` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `contract_attachments_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `contract_attachments_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `contract_attachments`
--

LOCK TABLES `contract_attachments` WRITE;
/*!40000 ALTER TABLE `contract_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `contract_attachments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `contracts`
--

DROP TABLE IF EXISTS `contracts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `contracts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `contract_number` varchar(255) DEFAULT NULL,
  `subject` varchar(255) NOT NULL,
  `title` varchar(500) DEFAULT NULL,
  `client_id` bigint(20) unsigned DEFAULT NULL,
  `party_type` varchar(20) DEFAULT NULL,
  `party_id` bigint(20) unsigned DEFAULT NULL,
  `party_name` varchar(500) DEFAULT NULL,
  `type` enum('service','maintenance','consulting','support','other') NOT NULL DEFAULT 'service',
  `value` decimal(12,2) DEFAULT NULL,
  `currency` varchar(3) NOT NULL DEFAULT 'EGP',
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `status` enum('draft','active','completed','cancelled','expired') NOT NULL DEFAULT 'draft',
  `description` text DEFAULT NULL,
  `terms` text DEFAULT NULL,
  `location_link` varchar(1000) DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `contracts_contract_number_unique` (`contract_number`),
  KEY `contracts_created_by_foreign` (`created_by`),
  KEY `contracts_status_index` (`status`),
  KEY `contracts_client_id_index` (`client_id`),
  KEY `contracts_start_date_end_date_index` (`start_date`,`end_date`),
  KEY `contracts_tenant_id_index` (`tenant_id`),
  KEY `contracts_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  KEY `contracts_status_created_at_index` (`status`,`created_at`),
  CONSTRAINT `contracts_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE CASCADE,
  CONSTRAINT `contracts_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `contracts_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `contracts`
--

LOCK TABLES `contracts` WRITE;
/*!40000 ALTER TABLE `contracts` DISABLE KEYS */;
/*!40000 ALTER TABLE `contracts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `credit_notes`
--

DROP TABLE IF EXISTS `credit_notes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `credit_notes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `credit_note_number` varchar(255) DEFAULT NULL,
  `invoice_id` bigint(20) unsigned DEFAULT NULL,
  `client_id` bigint(20) unsigned DEFAULT NULL,
  `client_name` varchar(255) NOT NULL,
  `invoice_number` varchar(255) DEFAULT NULL,
  `amount` decimal(15,2) NOT NULL,
  `currency` varchar(3) NOT NULL DEFAULT 'EGP',
  `status` enum('draft','pending','approved','rejected','applied') NOT NULL DEFAULT 'draft',
  `issue_date` date NOT NULL,
  `reason` text DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `credit_notes_credit_note_number_unique` (`credit_note_number`),
  KEY `credit_notes_created_by_foreign` (`created_by`),
  KEY `credit_notes_approved_by_foreign` (`approved_by`),
  KEY `credit_notes_client_id_status_index` (`client_id`,`status`),
  KEY `credit_notes_invoice_id_index` (`invoice_id`),
  KEY `credit_notes_issue_date_index` (`issue_date`),
  KEY `credit_notes_tenant_id_index` (`tenant_id`),
  KEY `credit_notes_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  CONSTRAINT `credit_notes_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `credit_notes_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE SET NULL,
  CONSTRAINT `credit_notes_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `credit_notes_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `credit_notes_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `credit_notes`
--

LOCK TABLES `credit_notes` WRITE;
/*!40000 ALTER TABLE `credit_notes` DISABLE KEYS */;
INSERT INTO `credit_notes` VALUES (1,NULL,'CN-2026-0400',2,2,'سارة أحمد إبراهيم','INV-2026-0101',6900.00,'EGP','approved','2026-03-24','تصحيح خطأ في الفاتورة','إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(2,NULL,'CN-2026-0401',13,13,'وليد ناصر محمد','INV-2026-0112',5175.00,'EGP','rejected','2026-02-12','خصم اتفاقي','إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(3,NULL,'CN-2026-0402',9,9,'كريم وائل عبدالله','INV-2026-0108',6900.00,'EGP','pending','2026-03-03','إلغاء بند من الفاتورة','إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(4,NULL,'CN-2026-0403',8,8,'هالة إبراهيم فؤاد','INV-2026-0107',20493.00,'EGP','draft','2026-02-19','إلغاء بند من الفاتورة','إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(5,NULL,'CN-2026-0404',16,16,'لينا عماد كريم','INV-2026-0115',15939.00,'EGP','draft','2026-02-19','إلغاء بند من الفاتورة','إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(6,NULL,'CN-2026-0405',15,15,'شريف عبدالرحمن','INV-2026-0114',8740.00,'EGP','rejected','2026-03-24',NULL,'إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(7,NULL,'CN-2026-0406',7,7,'عماد الدين سليمان','INV-2026-0106',8740.00,'EGP','approved','2026-03-03',NULL,'إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(8,NULL,'CN-2026-0407',9,9,'كريم وائل عبدالله','INV-2026-0108',9200.00,'EGP','approved','2026-02-23',NULL,'إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(9,NULL,'CN-2026-0408',15,15,'شريف عبدالرحمن','INV-2026-0114',12420.00,'EGP','applied','2026-02-06',NULL,'إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(10,NULL,'CN-2026-0409',8,8,'هالة إبراهيم فؤاد','INV-2026-0107',15939.00,'EGP','rejected','2026-03-08','تصحيح خطأ في الفاتورة','إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(11,NULL,'CN-2026-0410',17,17,'ياسر محمود إسماعيل','INV-2026-0116',15525.00,'EGP','pending','2026-02-08','خصم اتفاقي','إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(12,NULL,'CN-2026-0411',1,1,'أحمد محمد علي','INV-2026-0100',5750.00,'EGP','applied','2026-02-06','تصحيح خطأ في الفاتورة','إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(13,NULL,'CN-2026-0412',12,12,'منى حسين علي','INV-2026-0111',10626.00,'EGP','rejected','2026-03-19','خصم اتفاقي','إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(14,NULL,'CN-2026-0413',7,7,'عماد الدين سليمان','INV-2026-0106',2760.00,'EGP','rejected','2026-03-01','تصحيح خطأ في الفاتورة','إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(15,NULL,'CN-2026-0414',17,17,'ياسر محمود إسماعيل','INV-2026-0116',15525.00,'EGP','pending','2026-02-27','تصحيح خطأ في الفاتورة','إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(16,NULL,'CN-2026-0415',5,5,'يوسف علي محمود','INV-2026-0104',6325.00,'EGP','draft','2026-02-17','خصم اتفاقي','إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(17,NULL,'CN-2026-0416',7,7,'عماد الدين سليمان','INV-2026-0106',8280.00,'EGP','draft','2026-03-08',NULL,'إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(18,NULL,'CN-2026-0417',12,12,'منى حسين علي','INV-2026-0111',20493.00,'EGP','draft','2026-02-19',NULL,'إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(19,NULL,'CN-2026-0418',4,4,'فاطمة محمود سعيد','INV-2026-0103',6831.00,'EGP','draft','2026-03-10','إرجاع جزء من الخدمة','إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(20,NULL,'CN-2026-0419',14,14,'رانيا فتحي صبري','INV-2026-0113',2300.00,'EGP','applied','2026-03-07','إلغاء بند من الفاتورة','إشعار ائتمان مرتبط بفاتورة أو عميل',2,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL);
/*!40000 ALTER TABLE `credit_notes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `currencies`
--

DROP TABLE IF EXISTS `currencies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `currencies` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `currency_name` varchar(255) NOT NULL,
  `currency_code` varchar(3) NOT NULL,
  `currency_symbol` varchar(10) DEFAULT NULL,
  `currency_logo` varchar(255) DEFAULT NULL,
  `exchange_rate` decimal(15,6) NOT NULL DEFAULT 1.000000,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `currencies_currency_code_unique` (`currency_code`),
  KEY `currencies_is_active_sort_order_index` (`is_active`,`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `currencies`
--

LOCK TABLES `currencies` WRITE;
/*!40000 ALTER TABLE `currencies` DISABLE KEYS */;
/*!40000 ALTER TABLE `currencies` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `custodies`
--

DROP TABLE IF EXISTS `custodies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `custodies` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `code` varchar(255) NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `employee_id` bigint(20) unsigned NOT NULL,
  `branch_id` bigint(20) unsigned DEFAULT NULL,
  `purpose` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `status` enum('pending_accountant_approval','pending_admin_approval','approved','closed','settled','rejected') NOT NULL DEFAULT 'pending_accountant_approval',
  `accountant_approved_by` bigint(20) unsigned DEFAULT NULL,
  `accountant_approved_at` timestamp NULL DEFAULT NULL,
  `accountant_rejection_reason` text DEFAULT NULL,
  `admin_approved_by` bigint(20) unsigned DEFAULT NULL,
  `admin_approved_at` timestamp NULL DEFAULT NULL,
  `admin_rejection_reason` text DEFAULT NULL,
  `settled_by_accountant` bigint(20) unsigned DEFAULT NULL,
  `settled_by_manager` bigint(20) unsigned DEFAULT NULL,
  `settled_at` timestamp NULL DEFAULT NULL,
  `total_expenses` decimal(15,2) NOT NULL DEFAULT 0.00,
  `remaining_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `settlement_notes` text DEFAULT NULL,
  `deduct_from_project` tinyint(1) NOT NULL DEFAULT 0,
  `company_percentage` decimal(5,2) NOT NULL DEFAULT 0.00,
  `total_projects_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `total_deducted_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `client_debt_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `client_debt_due_date` date DEFAULT NULL,
  `client_notified` tinyint(1) NOT NULL DEFAULT 0,
  `client_notified_at` timestamp NULL DEFAULT NULL,
  `invoice_id` bigint(20) unsigned DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `assigned_approver_id` bigint(20) unsigned DEFAULT NULL,
  `given_at` timestamp NULL DEFAULT NULL COMMENT 'تاريخ ووقت إعطاء العهدة للموظف',
  `renewed_at` timestamp NULL DEFAULT NULL COMMENT 'تاريخ ووقت آخر تجديد للعهدة',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `custodies_code_unique` (`code`),
  KEY `custodies_accountant_approved_by_foreign` (`accountant_approved_by`),
  KEY `custodies_admin_approved_by_foreign` (`admin_approved_by`),
  KEY `custodies_settled_by_accountant_foreign` (`settled_by_accountant`),
  KEY `custodies_settled_by_manager_foreign` (`settled_by_manager`),
  KEY `custodies_created_by_foreign` (`created_by`),
  KEY `custodies_status_index` (`status`),
  KEY `custodies_employee_id_index` (`employee_id`),
  KEY `custodies_branch_id_index` (`branch_id`),
  KEY `custodies_invoice_id_foreign` (`invoice_id`),
  KEY `custodies_assigned_approver_id_foreign` (`assigned_approver_id`),
  KEY `custodies_tenant_id_index` (`tenant_id`),
  KEY `custodies_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  CONSTRAINT `custodies_accountant_approved_by_foreign` FOREIGN KEY (`accountant_approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `custodies_admin_approved_by_foreign` FOREIGN KEY (`admin_approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `custodies_assigned_approver_id_foreign` FOREIGN KEY (`assigned_approver_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `custodies_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  CONSTRAINT `custodies_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `custodies_employee_id_foreign` FOREIGN KEY (`employee_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `custodies_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `custodies_settled_by_accountant_foreign` FOREIGN KEY (`settled_by_accountant`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `custodies_settled_by_manager_foreign` FOREIGN KEY (`settled_by_manager`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `custodies_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `custodies`
--

LOCK TABLES `custodies` WRITE;
/*!40000 ALTER TABLE `custodies` DISABLE KEYS */;
INSERT INTO `custodies` VALUES (1,NULL,'CUST-2026-0001',40000.00,5,3,'عهدة مصروفات ملف مراجعة سنوية',NULL,'approved',5,'2026-03-14 07:49:58',NULL,2,'2026-03-23 07:49:58',NULL,NULL,NULL,NULL,28000.00,12000.00,NULL,0,0.00,0.00,0.00,0.00,NULL,0,NULL,NULL,4,NULL,NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(2,NULL,'CUST-2026-0002',25000.00,1,4,'عهدة مصروفات عميل - إعداد قوائم مالية',NULL,'pending_admin_approval',1,'2026-03-12 07:49:58',NULL,NULL,NULL,NULL,NULL,NULL,NULL,0.00,25000.00,NULL,0,0.00,0.00,0.00,0.00,NULL,0,NULL,NULL,5,NULL,NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(3,NULL,'CUST-2026-0003',30000.00,6,3,'عهدة ملف إقرار ضريبي',NULL,'pending_accountant_approval',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,0.00,30000.00,NULL,0,0.00,0.00,0.00,0.00,NULL,0,NULL,NULL,5,NULL,NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(4,NULL,'CUST-2026-0004',20000.00,2,3,'مصروفات عميل - استشارة ضريبية',NULL,'approved',1,'2026-03-16 07:49:58',NULL,2,'2026-03-20 07:49:58',NULL,NULL,NULL,NULL,12000.00,8000.00,NULL,0,0.00,0.00,0.00,0.00,NULL,0,NULL,NULL,1,NULL,NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(5,NULL,'CUST-2026-0005',35000.00,1,1,'عهدة ملف تدقيق داخلي',NULL,'closed',2,'2026-03-19 07:49:58',NULL,2,'2026-03-18 07:49:58',NULL,NULL,NULL,NULL,35000.00,0.00,NULL,0,0.00,0.00,0.00,0.00,NULL,0,NULL,NULL,2,NULL,NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(6,NULL,'CUST-2026-0006',15000.00,6,1,'مصروفات عميل - إقرار ضريبي مفرد',NULL,'settled',6,'2026-03-11 07:49:58',NULL,2,'2026-03-20 07:49:58',NULL,1,2,'2026-03-21 07:49:58',15000.00,0.00,'تم التسوية بنجاح',0,0.00,0.00,0.00,0.00,NULL,0,NULL,NULL,6,NULL,NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL);
/*!40000 ALTER TABLE `custodies` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `custody_documents`
--

DROP TABLE IF EXISTS `custody_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `custody_documents` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `custody_id` bigint(20) unsigned DEFAULT NULL,
  `custody_expense_id` bigint(20) unsigned DEFAULT NULL,
  `type` varchar(255) NOT NULL DEFAULT 'invoice',
  `file_path` varchar(255) NOT NULL,
  `file_name` varchar(255) DEFAULT NULL,
  `mime_type` varchar(255) DEFAULT NULL,
  `file_size` bigint(20) unsigned DEFAULT NULL,
  `description` text DEFAULT NULL,
  `uploaded_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `custody_documents_uploaded_by_foreign` (`uploaded_by`),
  KEY `custody_documents_custody_id_index` (`custody_id`),
  KEY `custody_documents_custody_expense_id_index` (`custody_expense_id`),
  KEY `custody_documents_tenant_id_index` (`tenant_id`),
  KEY `custody_documents_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  CONSTRAINT `custody_documents_custody_expense_id_foreign` FOREIGN KEY (`custody_expense_id`) REFERENCES `custody_expenses` (`id`) ON DELETE CASCADE,
  CONSTRAINT `custody_documents_custody_id_foreign` FOREIGN KEY (`custody_id`) REFERENCES `custodies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `custody_documents_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `custody_documents_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `custody_documents`
--

LOCK TABLES `custody_documents` WRITE;
/*!40000 ALTER TABLE `custody_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `custody_documents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `custody_expenses`
--

DROP TABLE IF EXISTS `custody_expenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `custody_expenses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `custody_id` bigint(20) unsigned NOT NULL,
  `type` varchar(20) NOT NULL DEFAULT 'expenses' COMMENT 'fees=رسوم, expenses=أتعاب/مصروفات',
  `expense_category` varchar(30) NOT NULL DEFAULT 'other' COMMENT 'fees=رسوم, transportation=مواصلات, other=أخرى',
  `amount` decimal(15,2) NOT NULL,
  `description` varchar(255) NOT NULL,
  `expense_date` date NOT NULL,
  `notes` text DEFAULT NULL,
  `billed_to_client` tinyint(1) NOT NULL DEFAULT 0,
  `invoice_item_index` int(11) DEFAULT NULL,
  `documents` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`documents`)),
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `custody_expenses_created_by_foreign` (`created_by`),
  KEY `custody_expenses_custody_id_index` (`custody_id`),
  KEY `custody_expenses_expense_date_index` (`expense_date`),
  KEY `custody_expenses_tenant_id_index` (`tenant_id`),
  KEY `custody_expenses_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  CONSTRAINT `custody_expenses_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `custody_expenses_custody_id_foreign` FOREIGN KEY (`custody_id`) REFERENCES `custodies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `custody_expenses_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `custody_expenses`
--

LOCK TABLES `custody_expenses` WRITE;
/*!40000 ALTER TABLE `custody_expenses` DISABLE KEYS */;
INSERT INTO `custody_expenses` VALUES (1,NULL,1,'expenses','other',15000.00,'أتعاب مراجع خارجي','2026-03-16',NULL,0,NULL,NULL,5,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(2,NULL,1,'expenses','other',8000.00,'برامج محاسبية وتراخيص','2026-03-18',NULL,0,NULL,NULL,5,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(3,NULL,1,'expenses','other',5000.00,'نقل ومواصلات ميدان','2026-03-21',NULL,0,NULL,NULL,5,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(4,NULL,4,'expenses','other',12000.00,'أتعاب استشارة ضريبية','2026-03-23',NULL,0,NULL,NULL,2,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(5,NULL,5,'expenses','other',20000.00,'قرطاسية ومستلزمات مكتب','2026-03-11',NULL,0,NULL,NULL,1,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(6,NULL,5,'expenses','other',10000.00,'مصروفات نقل وزيارات ميدانية','2026-03-14',NULL,0,NULL,NULL,1,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(7,NULL,5,'expenses','other',5000.00,'مصروفات إضافية','2026-03-18',NULL,0,NULL,NULL,1,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(8,NULL,6,'expenses','other',15000.00,'أتعاب إعداد إقرار ضريبي','2026-03-06',NULL,0,NULL,NULL,6,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL);
/*!40000 ALTER TABLE `custody_expenses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `custody_renewals`
--

DROP TABLE IF EXISTS `custody_renewals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `custody_renewals` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `custody_id` bigint(20) unsigned NOT NULL,
  `renewed_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `amount_added` decimal(15,2) NOT NULL DEFAULT 0.00 COMMENT 'المبلغ المضاف عند التجديد إن وُجد',
  `renewed_by` bigint(20) unsigned DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `custody_renewals_renewed_by_foreign` (`renewed_by`),
  KEY `custody_renewals_custody_id_index` (`custody_id`),
  KEY `custody_renewals_renewed_at_index` (`renewed_at`),
  KEY `custody_renewals_tenant_id_index` (`tenant_id`),
  CONSTRAINT `custody_renewals_custody_id_foreign` FOREIGN KEY (`custody_id`) REFERENCES `custodies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `custody_renewals_renewed_by_foreign` FOREIGN KEY (`renewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `custody_renewals_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `custody_renewals`
--

LOCK TABLES `custody_renewals` WRITE;
/*!40000 ALTER TABLE `custody_renewals` DISABLE KEYS */;
/*!40000 ALTER TABLE `custody_renewals` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `damage_records`
--

DROP TABLE IF EXISTS `damage_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `damage_records` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `item_id` bigint(20) unsigned NOT NULL,
  `warehouse_id` bigint(20) unsigned DEFAULT NULL,
  `quantity` int(11) NOT NULL,
  `reason` varchar(255) NOT NULL,
  `notes` text DEFAULT NULL,
  `requires_approval` tinyint(1) NOT NULL DEFAULT 0,
  `approved_at` timestamp NULL DEFAULT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `damage_records_tenant_id_index` (`tenant_id`),
  KEY `damage_records_warehouse_id_foreign` (`warehouse_id`),
  KEY `damage_records_approved_by_foreign` (`approved_by`),
  KEY `damage_records_user_id_foreign` (`user_id`),
  KEY `damage_records_item_id_created_at_index` (`item_id`,`created_at`),
  KEY `damage_records_approved_at_index` (`approved_at`),
  CONSTRAINT `damage_records_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `damage_records_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `inventory_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `damage_records_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `damage_records_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `damage_records_warehouse_id_foreign` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `damage_records`
--

LOCK TABLES `damage_records` WRITE;
/*!40000 ALTER TABLE `damage_records` DISABLE KEYS */;
/*!40000 ALTER TABLE `damage_records` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `departments`
--

DROP TABLE IF EXISTS `departments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `departments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `code` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `color` varchar(7) NOT NULL DEFAULT '#3B82F6',
  `icon` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `departments_code_unique` (`code`),
  KEY `departments_tenant_id_index` (`tenant_id`),
  CONSTRAINT `departments_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `departments`
--

LOCK TABLES `departments` WRITE;
/*!40000 ALTER TABLE `departments` DISABLE KEYS */;
INSERT INTO `departments` VALUES (1,NULL,'قسم المحاسبة','ACC','قسم المحاسبة والقيود','#7367F0',NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(2,NULL,'قسم المراجعة','AUD','قسم المراجعة والتدقيق','#28C76F',NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(3,NULL,'قسم الضرائب','TAX','قسم الإقرارات والاستشارة الضريبية','#FF9F43',NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(4,NULL,'قسم الموارد البشرية','HR','قسم الموارد البشرية','#EA5455',NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(5,NULL,'قسم الإدارة','ADM','قسم الإدارة والسكرتارية','#00CFE8',NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL);
/*!40000 ALTER TABLE `departments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `designations`
--

DROP TABLE IF EXISTS `designations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `designations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `name_ar` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `level` varchar(255) NOT NULL DEFAULT 'junior',
  `parent_id` bigint(20) unsigned DEFAULT NULL,
  `employee_count` int(11) NOT NULL DEFAULT 0,
  `responsibilities` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`responsibilities`)),
  `requirements` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`requirements`)),
  `min_salary` decimal(10,2) DEFAULT NULL,
  `max_salary` decimal(10,2) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `designations_parent_id_foreign` (`parent_id`),
  KEY `designations_tenant_id_index` (`tenant_id`),
  CONSTRAINT `designations_parent_id_foreign` FOREIGN KEY (`parent_id`) REFERENCES `designations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `designations_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `designations`
--

LOCK TABLES `designations` WRITE;
/*!40000 ALTER TABLE `designations` DISABLE KEYS */;
INSERT INTO `designations` VALUES (1,NULL,'مدير المكتب','مدير المكتب','مدير مكتب المحاسبة','manager',NULL,0,NULL,NULL,NULL,NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(2,NULL,'مراجع قانوني','مراجع قانوني','مراجع حسابات قانوني','senior',NULL,0,NULL,NULL,NULL,NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(3,NULL,'محاسب أول','محاسب أول','محاسب أول','senior',NULL,0,NULL,NULL,NULL,NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(4,NULL,'محاسب','محاسب','محاسب','mid',NULL,0,NULL,NULL,NULL,NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(5,NULL,'أخصائي ضرائب','أخصائي ضرائب','أخصائي ضرائب','mid',NULL,0,NULL,NULL,NULL,NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(6,NULL,'سكرتير','سكرتير','سكرتير مكتب','mid',NULL,0,NULL,NULL,NULL,NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(7,NULL,'مدير موارد بشرية','مدير موارد بشرية','مدير موارد بشرية','manager',NULL,0,NULL,NULL,NULL,NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(8,NULL,'محاسب تحت التمرين','محاسب تحت التمرين','محاسب تحت التمرين','junior',NULL,0,NULL,NULL,NULL,NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL);
/*!40000 ALTER TABLE `designations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `employee_performance`
--

DROP TABLE IF EXISTS `employee_performance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `employee_performance` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `year` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `performance_score` decimal(5,2) NOT NULL DEFAULT 0.00,
  `total_appreciations` int(11) NOT NULL DEFAULT 0,
  `attendance_percentage` int(11) NOT NULL DEFAULT 0,
  `late_count` int(11) NOT NULL DEFAULT 0,
  `leave_days` int(11) NOT NULL DEFAULT 0,
  `manager_feedback` text DEFAULT NULL,
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `employee_performance_user_id_year_month_unique` (`user_id`,`year`,`month`),
  KEY `employee_performance_reviewed_by_foreign` (`reviewed_by`),
  KEY `employee_performance_user_id_year_month_index` (`user_id`,`year`,`month`),
  KEY `employee_performance_tenant_id_index` (`tenant_id`),
  CONSTRAINT `employee_performance_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `employee_performance_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `employee_performance_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `employee_performance`
--

LOCK TABLES `employee_performance` WRITE;
/*!40000 ALTER TABLE `employee_performance` DISABLE KEYS */;
/*!40000 ALTER TABLE `employee_performance` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `employee_shifts`
--

DROP TABLE IF EXISTS `employee_shifts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `employee_shifts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `shift_id` bigint(20) unsigned NOT NULL,
  `effective_from` date NOT NULL,
  `effective_to` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `employee_shifts_user_id_shift_id_effective_from_unique` (`user_id`,`shift_id`,`effective_from`),
  KEY `employee_shifts_shift_id_foreign` (`shift_id`),
  KEY `employee_shifts_user_id_is_active_index` (`user_id`,`is_active`),
  KEY `employee_shifts_tenant_id_index` (`tenant_id`),
  CONSTRAINT `employee_shifts_shift_id_foreign` FOREIGN KEY (`shift_id`) REFERENCES `shifts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `employee_shifts_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `employee_shifts_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `employee_shifts`
--

LOCK TABLES `employee_shifts` WRITE;
/*!40000 ALTER TABLE `employee_shifts` DISABLE KEYS */;
INSERT INTO `employee_shifts` VALUES (1,NULL,1,2,'2025-10-26',NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(2,NULL,5,3,'2026-02-26',NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54');
/*!40000 ALTER TABLE `employee_shifts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `erp_brain_alerts`
--

DROP TABLE IF EXISTS `erp_brain_alerts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `erp_brain_alerts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `severity` varchar(20) NOT NULL,
  `category` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text DEFAULT NULL,
  `source` varchar(64) DEFAULT NULL,
  `context` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`context`)),
  `action_url` varchar(512) DEFAULT NULL,
  `resolved` tinyint(1) NOT NULL DEFAULT 0,
  `resolved_at` timestamp NULL DEFAULT NULL,
  `resolved_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `erp_brain_alerts_resolved_created_at_index` (`resolved`,`created_at`),
  KEY `erp_brain_alerts_category_index` (`category`),
  KEY `erp_brain_alerts_severity_index` (`severity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `erp_brain_alerts`
--

LOCK TABLES `erp_brain_alerts` WRITE;
/*!40000 ALTER TABLE `erp_brain_alerts` DISABLE KEYS */;
/*!40000 ALTER TABLE `erp_brain_alerts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `erp_brain_audit_runs`
--

DROP TABLE IF EXISTS `erp_brain_audit_runs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `erp_brain_audit_runs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(64) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'running',
  `checks_passed` int(10) unsigned NOT NULL DEFAULT 0,
  `checks_failed` int(10) unsigned NOT NULL DEFAULT 0,
  `issues_fixed` int(10) unsigned NOT NULL DEFAULT 0,
  `results` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`results`)),
  `errors` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`errors`)),
  `started_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `completed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `erp_brain_audit_runs_type_started_at_index` (`type`,`started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `erp_brain_audit_runs`
--

LOCK TABLES `erp_brain_audit_runs` WRITE;
/*!40000 ALTER TABLE `erp_brain_audit_runs` DISABLE KEYS */;
/*!40000 ALTER TABLE `erp_brain_audit_runs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `erp_brain_health_snapshots`
--

DROP TABLE IF EXISTS `erp_brain_health_snapshots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `erp_brain_health_snapshots` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `status` varchar(20) NOT NULL DEFAULT 'healthy',
  `api_requests_1h` int(10) unsigned NOT NULL DEFAULT 0,
  `api_errors_1h` int(10) unsigned NOT NULL DEFAULT 0,
  `slow_queries_1h` int(10) unsigned NOT NULL DEFAULT 0,
  `avg_response_ms` decimal(10,2) DEFAULT NULL,
  `db_connection_time_ms` decimal(10,2) DEFAULT NULL,
  `checks` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`checks`)),
  `meta` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`meta`)),
  `measured_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `erp_brain_health_snapshots_measured_at_index` (`measured_at`),
  KEY `erp_brain_health_snapshots_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `erp_brain_health_snapshots`
--

LOCK TABLES `erp_brain_health_snapshots` WRITE;
/*!40000 ALTER TABLE `erp_brain_health_snapshots` DISABLE KEYS */;
/*!40000 ALTER TABLE `erp_brain_health_snapshots` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `estimates`
--

DROP TABLE IF EXISTS `estimates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `estimates` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `estimate_number` varchar(255) DEFAULT NULL,
  `client_id` bigint(20) unsigned DEFAULT NULL,
  `client_name` varchar(255) NOT NULL,
  `client_email` varchar(255) DEFAULT NULL,
  `client_phone` varchar(255) DEFAULT NULL,
  `client_address` text DEFAULT NULL,
  `items` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`items`)),
  `subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `total` decimal(15,2) NOT NULL DEFAULT 0.00,
  `currency` varchar(10) NOT NULL DEFAULT 'EGP',
  `status` varchar(20) NOT NULL DEFAULT 'draft',
  `estimate_date` date NOT NULL,
  `expiry_date` date DEFAULT NULL,
  `description` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `estimates_estimate_number_unique` (`estimate_number`),
  KEY `estimates_client_id_status_index` (`client_id`,`status`),
  KEY `estimates_status_estimate_date_index` (`status`,`estimate_date`),
  KEY `estimates_created_by_index` (`created_by`),
  KEY `estimates_tenant_id_index` (`tenant_id`),
  KEY `estimates_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  CONSTRAINT `estimates_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE SET NULL,
  CONSTRAINT `estimates_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `estimates_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=26 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `estimates`
--

LOCK TABLES `estimates` WRITE;
/*!40000 ALTER TABLE `estimates` DISABLE KEYS */;
INSERT INTO `estimates` VALUES (1,NULL,'EST-2026-0500',14,'رانيا فتحي صبري','rania@audit-accounting.eg','+20 113 456 7891','القاهرة، مصر - الزمالك','[{\"description\":\"\\u062a\\u062d\\u0644\\u064a\\u0644 \\u0645\\u0627\\u0644\\u064a \\u0645\\u0628\\u062f\\u0626\\u064a\",\"quantity\":1,\"rate\":8000,\"amount\":8000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',18000.00,14.00,2520.00,20520.00,'EGP','sent','2025-12-06','2026-01-21','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(2,NULL,'EST-2026-0501',7,'عماد الدين سليمان','emad@realestate-group.com','+20 106 789 0123','القاهرة، مصر - الشيخ زايد','[{\"description\":\"\\u062a\\u062d\\u0644\\u064a\\u0644 \\u0645\\u0627\\u0644\\u064a \\u0645\\u0628\\u062f\\u0626\\u064a\",\"quantity\":1,\"rate\":8000,\"amount\":8000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',18000.00,14.00,2520.00,20520.00,'EGP','expired','2026-03-05','2026-03-22','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(3,NULL,'EST-2026-0502',3,'محمد خالد حسن','mohamed.khaled@email.com','+20 102 345 6789','الجيزة، مصر - شارع الهرم','[{\"description\":\"\\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":15000,\"amount\":15000},{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":45000,\"amount\":45000}]',60000.00,14.00,8400.00,68400.00,'EGP','draft','2026-01-03','2026-02-21','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(4,NULL,'EST-2026-0503',7,'عماد الدين سليمان','emad@realestate-group.com','+20 106 789 0123','القاهرة، مصر - الشيخ زايد','[{\"description\":\"\\u062a\\u062d\\u0644\\u064a\\u0644 \\u0645\\u0627\\u0644\\u064a \\u0645\\u0628\\u062f\\u0626\\u064a\",\"quantity\":1,\"rate\":8000,\"amount\":8000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',18000.00,14.00,2520.00,20520.00,'EGP','sent','2026-02-03','2026-03-19','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(5,NULL,'EST-2026-0504',5,'يوسف علي محمود','youssef@medical-services.com','+20 104 567 8901','المنصورة، مصر - شارع الجلاء','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0642\\u0648\\u0627\\u0626\\u0645 \\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":12000,\"amount\":12000},{\"description\":\"\\u062a\\u062f\\u0642\\u064a\\u0642 \\u062f\\u0627\\u062e\\u0644\\u064a\",\"quantity\":1,\"rate\":18000,\"amount\":18000}]',30000.00,14.00,4200.00,34200.00,'EGP','expired','2026-02-02','2026-03-03','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(6,NULL,'EST-2026-0505',16,'لينا عماد كريم','lina@research-center.eg','+20 115 678 9013','الجيزة، مصر - حدائق الأهرام','[{\"description\":\"\\u062a\\u062d\\u0644\\u064a\\u0644 \\u0645\\u0627\\u0644\\u064a \\u0645\\u0628\\u062f\\u0626\\u064a\",\"quantity\":1,\"rate\":8000,\"amount\":8000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',18000.00,14.00,2520.00,20520.00,'EGP','expired','2026-02-05','2026-03-02','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(7,NULL,'EST-2026-0506',13,'وليد ناصر محمد','waleed.nasser@gmail.com','+20 112 345 6780','المنصورة، مصر','[{\"description\":\"\\u062a\\u062d\\u0644\\u064a\\u0644 \\u0645\\u0627\\u0644\\u064a \\u0645\\u0628\\u062f\\u0626\\u064a\",\"quantity\":1,\"rate\":8000,\"amount\":8000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',18000.00,14.00,2520.00,20520.00,'EGP','draft','2026-01-21','2026-03-17','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(8,NULL,'EST-2026-0507',10,'دينا محسن حامد','dina@elearning-edu.eg','+20 109 012 3456','الجيزة، مصر - الدقي','[{\"description\":\"\\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":15000,\"amount\":15000},{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":45000,\"amount\":45000}]',60000.00,14.00,8400.00,68400.00,'EGP','accepted','2026-02-10','2026-04-05','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(9,NULL,'EST-2026-0508',4,'فاطمة محمود سعيد','fatima@international-trade.com','+20 103 456 7890','القاهرة، مصر - مدينة نصر','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0642\\u0648\\u0627\\u0626\\u0645 \\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":12000,\"amount\":12000},{\"description\":\"\\u062a\\u062f\\u0642\\u064a\\u0642 \\u062f\\u0627\\u062e\\u0644\\u064a\",\"quantity\":1,\"rate\":18000,\"amount\":18000}]',30000.00,14.00,4200.00,34200.00,'EGP','accepted','2025-12-19','2026-02-17','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(10,NULL,'EST-2026-0509',6,'نادية رشيد كمال','nadia@integrated-systems.eg','+20 105 678 9012','القاهرة، مصر - المعادي','[{\"description\":\"\\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":15000,\"amount\":15000},{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":45000,\"amount\":45000}]',60000.00,14.00,8400.00,68400.00,'EGP','sent','2026-02-11','2026-04-10','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(11,NULL,'EST-2026-0510',17,'ياسر محمود إسماعيل','yasser@transport-co.eg','+20 116 789 0124','الإسكندرية، مصر - برج العرب','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0642\\u0648\\u0627\\u0626\\u0645 \\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":12000,\"amount\":12000},{\"description\":\"\\u062a\\u062f\\u0642\\u064a\\u0642 \\u062f\\u0627\\u062e\\u0644\\u064a\",\"quantity\":1,\"rate\":18000,\"amount\":18000}]',30000.00,14.00,4200.00,34200.00,'EGP','sent','2026-02-15','2026-03-31','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(12,NULL,'EST-2026-0511',14,'رانيا فتحي صبري','rania@audit-accounting.eg','+20 113 456 7891','القاهرة، مصر - الزمالك','[{\"description\":\"\\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":15000,\"amount\":15000},{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":45000,\"amount\":45000}]',60000.00,14.00,8400.00,68400.00,'EGP','accepted','2026-01-29','2026-03-13','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(13,NULL,'EST-2026-0512',8,'هالة إبراهيم فؤاد','hala.ibrahim@consultant.eg','+20 107 890 1234','الإسكندرية، مصر - سموحة','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0642\\u0648\\u0627\\u0626\\u0645 \\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":12000,\"amount\":12000},{\"description\":\"\\u062a\\u062f\\u0642\\u064a\\u0642 \\u062f\\u0627\\u062e\\u0644\\u064a\",\"quantity\":1,\"rate\":18000,\"amount\":18000}]',30000.00,14.00,4200.00,34200.00,'EGP','expired','2026-03-22','2026-04-27','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(14,NULL,'EST-2026-0513',4,'فاطمة محمود سعيد','fatima@international-trade.com','+20 103 456 7890','القاهرة، مصر - مدينة نصر','[{\"description\":\"\\u062a\\u062d\\u0644\\u064a\\u0644 \\u0645\\u0627\\u0644\\u064a \\u0645\\u0628\\u062f\\u0626\\u064a\",\"quantity\":1,\"rate\":8000,\"amount\":8000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',18000.00,14.00,2520.00,20520.00,'EGP','rejected','2026-02-23','2026-03-16','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(15,NULL,'EST-2026-0514',15,'شريف عبدالرحمن','sherif@electronics-factory.eg','+20 114 567 8902','العاشر من رمضان، مصر','[{\"description\":\"\\u062a\\u062d\\u0644\\u064a\\u0644 \\u0645\\u0627\\u0644\\u064a \\u0645\\u0628\\u062f\\u0626\\u064a\",\"quantity\":1,\"rate\":8000,\"amount\":8000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',18000.00,14.00,2520.00,20520.00,'EGP','rejected','2026-01-06','2026-02-14','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(16,NULL,'EST-2026-0515',12,'منى حسين علي','mona@digital-marketing.eg','+20 111 234 5679','القاهرة، مصر - مصر الجديدة','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0642\\u0648\\u0627\\u0626\\u0645 \\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":12000,\"amount\":12000},{\"description\":\"\\u062a\\u062f\\u0642\\u064a\\u0642 \\u062f\\u0627\\u062e\\u0644\\u064a\",\"quantity\":1,\"rate\":18000,\"amount\":18000}]',30000.00,14.00,4200.00,34200.00,'EGP','draft','2026-03-05','2026-03-30','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(17,NULL,'EST-2026-0516',3,'محمد خالد حسن','mohamed.khaled@email.com','+20 102 345 6789','الجيزة، مصر - شارع الهرم','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0642\\u0648\\u0627\\u0626\\u0645 \\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":12000,\"amount\":12000},{\"description\":\"\\u062a\\u062f\\u0642\\u064a\\u0642 \\u062f\\u0627\\u062e\\u0644\\u064a\",\"quantity\":1,\"rate\":18000,\"amount\":18000}]',30000.00,14.00,4200.00,34200.00,'EGP','rejected','2026-01-14','2026-02-06','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(18,NULL,'EST-2026-0517',8,'هالة إبراهيم فؤاد','hala.ibrahim@consultant.eg','+20 107 890 1234','الإسكندرية، مصر - سموحة','[{\"description\":\"\\u062a\\u062d\\u0644\\u064a\\u0644 \\u0645\\u0627\\u0644\\u064a \\u0645\\u0628\\u062f\\u0626\\u064a\",\"quantity\":1,\"rate\":8000,\"amount\":8000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',18000.00,14.00,2520.00,20520.00,'EGP','accepted','2026-03-21','2026-05-07','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(19,NULL,'EST-2026-0518',16,'لينا عماد كريم','lina@research-center.eg','+20 115 678 9013','الجيزة، مصر - حدائق الأهرام','[{\"description\":\"\\u062a\\u062d\\u0644\\u064a\\u0644 \\u0645\\u0627\\u0644\\u064a \\u0645\\u0628\\u062f\\u0626\\u064a\",\"quantity\":1,\"rate\":8000,\"amount\":8000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',18000.00,14.00,2520.00,20520.00,'EGP','sent','2026-01-28','2026-03-05','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(20,NULL,'EST-2026-0519',17,'ياسر محمود إسماعيل','yasser@transport-co.eg','+20 116 789 0124','الإسكندرية، مصر - برج العرب','[{\"description\":\"\\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":15000,\"amount\":15000},{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":45000,\"amount\":45000}]',60000.00,14.00,8400.00,68400.00,'EGP','sent','2026-02-13','2026-02-28','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(21,NULL,'EST-2026-0520',15,'شريف عبدالرحمن','sherif@electronics-factory.eg','+20 114 567 8902','العاشر من رمضان، مصر','[{\"description\":\"\\u062a\\u062d\\u0644\\u064a\\u0644 \\u0645\\u0627\\u0644\\u064a \\u0645\\u0628\\u062f\\u0626\\u064a\",\"quantity\":1,\"rate\":8000,\"amount\":8000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',18000.00,14.00,2520.00,20520.00,'EGP','sent','2025-11-30','2026-01-05','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(22,NULL,'EST-2026-0521',5,'يوسف علي محمود','youssef@medical-services.com','+20 104 567 8901','المنصورة، مصر - شارع الجلاء','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0642\\u0648\\u0627\\u0626\\u0645 \\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":12000,\"amount\":12000},{\"description\":\"\\u062a\\u062f\\u0642\\u064a\\u0642 \\u062f\\u0627\\u062e\\u0644\\u064a\",\"quantity\":1,\"rate\":18000,\"amount\":18000}]',30000.00,14.00,4200.00,34200.00,'EGP','sent','2026-01-13','2026-03-02','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(23,NULL,'EST-2026-0522',2,'سارة أحمد إبراهيم','sara@modern-construction.com','+20 101 234 5678','الإسكندرية، مصر - كورنيش البحر 45','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0642\\u0648\\u0627\\u0626\\u0645 \\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":12000,\"amount\":12000},{\"description\":\"\\u062a\\u062f\\u0642\\u064a\\u0642 \\u062f\\u0627\\u062e\\u0644\\u064a\",\"quantity\":1,\"rate\":18000,\"amount\":18000}]',30000.00,14.00,4200.00,34200.00,'EGP','draft','2026-02-04','2026-03-25','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(24,NULL,'EST-2026-0523',7,'عماد الدين سليمان','emad@realestate-group.com','+20 106 789 0123','القاهرة، مصر - الشيخ زايد','[{\"description\":\"\\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":15000,\"amount\":15000},{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":45000,\"amount\":45000}]',60000.00,14.00,8400.00,68400.00,'EGP','expired','2025-12-20','2026-01-17','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(25,NULL,'EST-2026-0524',5,'يوسف علي محمود','youssef@medical-services.com','+20 104 567 8901','المنصورة، مصر - شارع الجلاء','[{\"description\":\"\\u062a\\u062d\\u0644\\u064a\\u0644 \\u0645\\u0627\\u0644\\u064a \\u0645\\u0628\\u062f\\u0626\\u064a\",\"quantity\":1,\"rate\":8000,\"amount\":8000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',18000.00,14.00,2520.00,20520.00,'EGP','rejected','2026-02-08','2026-03-31','تقدير أتعاب خدمات محاسبية ومراجعة','صالح حتى تاريخ الانتهاء.',2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL);
/*!40000 ALTER TABLE `estimates` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `expenses`
--

DROP TABLE IF EXISTS `expenses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `expenses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `expense_number` varchar(255) DEFAULT NULL,
  `category` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `currency` varchar(3) NOT NULL DEFAULT 'EGP',
  `status` enum('draft','pending','approved','rejected','paid') NOT NULL DEFAULT 'draft',
  `expense_date` date NOT NULL,
  `fiscal_period_id` bigint(20) unsigned DEFAULT NULL,
  `project_id` bigint(20) unsigned DEFAULT NULL,
  `account_id` bigint(20) unsigned DEFAULT NULL,
  `bank_account_id` bigint(20) unsigned DEFAULT NULL,
  `payment_method` enum('cash','bank_transfer','credit_card','cheque','online','other') NOT NULL DEFAULT 'cash',
  `department_id` bigint(20) unsigned DEFAULT NULL,
  `receipt_number` varchar(255) DEFAULT NULL,
  `receipt_file` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `rejected_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `paid_by` bigint(20) unsigned DEFAULT NULL,
  `paid_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `expenses_expense_number_unique` (`expense_number`),
  KEY `expenses_approved_by_foreign` (`approved_by`),
  KEY `expenses_paid_by_foreign` (`paid_by`),
  KEY `expenses_category_status_index` (`category`,`status`),
  KEY `expenses_status_expense_date_index` (`status`,`expense_date`),
  KEY `expenses_created_by_index` (`created_by`),
  KEY `expenses_fiscal_period_id_status_index` (`fiscal_period_id`,`status`),
  KEY `expenses_department_id_foreign` (`department_id`),
  KEY `expenses_project_id_expense_date_index` (`project_id`,`expense_date`),
  KEY `expenses_account_id_status_index` (`account_id`,`status`),
  KEY `expenses_bank_account_id_status_index` (`bank_account_id`,`status`),
  KEY `expenses_payment_method_status_index` (`payment_method`,`status`),
  KEY `expenses_expense_date_index` (`expense_date`),
  KEY `expenses_fiscal_period_id_index` (`fiscal_period_id`),
  KEY `expenses_tenant_id_index` (`tenant_id`),
  KEY `expenses_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  CONSTRAINT `expenses_account_id_foreign` FOREIGN KEY (`account_id`) REFERENCES `chart_of_accounts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `expenses_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `expenses_bank_account_id_foreign` FOREIGN KEY (`bank_account_id`) REFERENCES `bank_accounts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `expenses_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `expenses_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `expenses_fiscal_period_id_foreign` FOREIGN KEY (`fiscal_period_id`) REFERENCES `fiscal_periods` (`id`),
  CONSTRAINT `expenses_paid_by_foreign` FOREIGN KEY (`paid_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `expenses_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL,
  CONSTRAINT `expenses_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=51 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `expenses`
--

LOCK TABLES `expenses` WRITE;
/*!40000 ALTER TABLE `expenses` DISABLE KEYS */;
INSERT INTO `expenses` VALUES (1,NULL,NULL,'إيجار','شراء مستلزمات مكتبية وقرطاسية',38359.00,'EGP','approved','2026-02-20',3,1,NULL,NULL,'cash',2,'EXP-2026-0001',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-02-21 07:49:56',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(2,NULL,NULL,'مراجعة','تكلفة الكهرباء والمياه',13641.00,'EGP','draft','2026-01-22',3,4,NULL,NULL,'cash',3,'EXP-2026-0002',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(3,NULL,NULL,'مراجعة','تكلفة الإنترنت والاتصالات',13106.00,'EGP','pending','2026-01-06',3,5,NULL,NULL,'cash',5,'EXP-2026-0003',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(4,NULL,NULL,'معدات','صيانة أجهزة المكتب',30663.00,'EGP','pending','2026-02-16',3,2,NULL,NULL,'cash',2,'EXP-2026-0004',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(5,NULL,NULL,'صيانة','أتعاب مراجع خارجي',21653.00,'EGP','approved','2026-02-20',3,1,NULL,NULL,'cash',5,'EXP-2026-0005',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-02-23 07:49:56',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(6,NULL,NULL,'مكتبية','تكلفة الإنترنت والاتصالات',20022.00,'EGP','approved','2026-03-02',3,3,NULL,NULL,'cash',1,'EXP-2026-0006',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-03-04 07:49:56',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(7,NULL,NULL,'مراجعة','تكلفة الإنترنت والاتصالات',997.00,'EGP','draft','2026-03-10',3,4,NULL,NULL,'cash',3,'EXP-2026-0007',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(8,NULL,NULL,'أخرى','رواتب الموظفين',44961.00,'EGP','draft','2026-01-13',3,5,NULL,NULL,'cash',1,'EXP-2026-0008',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(9,NULL,NULL,'إيجار','تكلفة الإنترنت والاتصالات',44998.00,'EGP','approved','2026-01-21',3,3,NULL,NULL,'cash',2,'EXP-2026-0009',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-01-23 07:49:56',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(10,NULL,NULL,'سفر','تكلفة الكهرباء والمياه',1027.00,'EGP','pending','2026-03-24',3,2,NULL,NULL,'cash',5,'EXP-2026-0010',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(11,NULL,NULL,'مكتبية','صيانة أجهزة المكتب',39077.00,'EGP','approved','2026-01-16',3,1,NULL,NULL,'cash',5,'EXP-2026-0011',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-01-18 07:49:56',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(12,NULL,NULL,'مراجعة','تكلفة السفر والتنقل لزيارات العملاء',49203.00,'EGP','approved','2026-01-18',3,2,NULL,NULL,'cash',2,'EXP-2026-0012',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-01-21 07:49:56',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(13,NULL,NULL,'سفر','إيجار المكتب',38307.00,'EGP','draft','2026-03-10',3,3,NULL,NULL,'cash',3,'EXP-2026-0013',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(14,NULL,NULL,'أخرى','صيانة أجهزة المكتب',28069.00,'EGP','approved','2026-01-02',3,4,NULL,NULL,'cash',5,'EXP-2026-0014',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-01-06 07:49:56',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(15,NULL,NULL,'مكتبية','تكلفة السفر والتنقل لزيارات العملاء',2822.00,'EGP','paid','2026-02-22',3,5,NULL,NULL,'cash',4,'EXP-2026-0015',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-02-27 07:49:56',NULL,NULL,1,'2026-03-01 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(16,NULL,NULL,'مراجعة','إيجار المكتب',18111.00,'EGP','pending','2025-12-27',3,4,NULL,NULL,'cash',5,'EXP-2026-0016',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(17,NULL,NULL,'مراجعة','صيانة أجهزة المكتب',15626.00,'EGP','approved','2026-03-18',3,2,NULL,NULL,'cash',2,'EXP-2026-0017',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-03-23 07:49:56',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(18,NULL,NULL,'أخرى','مصروفات ميدان لملف عميل',7682.00,'EGP','approved','2026-02-18',3,3,NULL,NULL,'cash',5,'EXP-2026-0018',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-02-22 07:49:56',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(19,NULL,NULL,'سفر','تكلفة الكهرباء والمياه',47158.00,'EGP','paid','2026-01-29',3,3,NULL,NULL,'cash',5,'EXP-2026-0019',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-01-30 07:49:56',NULL,NULL,1,'2026-02-03 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(20,NULL,NULL,'مكتبية','إيجار المكتب',1430.00,'EGP','paid','2026-03-01',3,4,NULL,NULL,'cash',1,'EXP-2026-0020',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-03-04 07:49:56',NULL,NULL,1,'2026-03-07 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(21,NULL,NULL,'أخرى','مصروفات ميدان لملف عميل',6268.00,'EGP','approved','2026-03-09',3,1,NULL,NULL,'cash',5,'EXP-2026-0021',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-03-12 07:49:56',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(22,NULL,NULL,'معدات','رواتب الموظفين',31544.00,'EGP','draft','2026-02-05',3,5,NULL,NULL,'cash',2,'EXP-2026-0022',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(23,NULL,NULL,'صيانة','أتعاب مراجع خارجي',15932.00,'EGP','draft','2026-02-09',3,5,NULL,NULL,'cash',2,'EXP-2026-0023',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(24,NULL,NULL,'سفر','إيجار المكتب',26227.00,'EGP','approved','2026-02-12',3,3,NULL,NULL,'cash',2,'EXP-2026-0024',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-02-13 07:49:56',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(25,NULL,NULL,'معدات','تراخيص برامج محاسبية',46959.00,'EGP','paid','2026-03-09',3,1,NULL,NULL,'cash',3,'EXP-2026-0025',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-03-12 07:49:56',NULL,NULL,1,'2026-03-13 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(26,NULL,NULL,'مراجعة','تكلفة السفر والتنقل لزيارات العملاء',31508.00,'EGP','approved','2026-01-18',3,3,NULL,NULL,'cash',1,'EXP-2026-0026',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-01-20 07:49:56',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(27,NULL,NULL,'إيجار','تكلفة الإنترنت والاتصالات',49895.00,'EGP','draft','2026-01-30',3,5,NULL,NULL,'cash',4,'EXP-2026-0027',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(28,NULL,NULL,'إيجار','تراخيص برامج محاسبية',20163.00,'EGP','approved','2026-01-03',3,1,NULL,NULL,'cash',4,'EXP-2026-0028',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-01-07 07:49:56',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(29,NULL,NULL,'رواتب','شراء مستلزمات مكتبية وقرطاسية',4658.00,'EGP','approved','2025-12-31',3,2,NULL,NULL,'cash',1,'EXP-2026-0029',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-01-05 07:49:56',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(30,NULL,NULL,'رواتب','تكلفة السفر والتنقل لزيارات العملاء',610.00,'EGP','paid','2026-02-23',3,5,NULL,NULL,'cash',3,'EXP-2026-0030',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-02-26 07:49:56',NULL,NULL,1,'2026-03-03 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(31,NULL,NULL,'مراجعة','تكلفة الكهرباء والمياه',40580.00,'EGP','draft','2026-01-26',3,4,NULL,NULL,'cash',2,'EXP-2026-0031',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(32,NULL,NULL,'معدات','صيانة أجهزة المكتب',44693.00,'EGP','paid','2026-02-08',3,1,NULL,NULL,'cash',1,'EXP-2026-0032',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-02-12 07:49:56',NULL,NULL,1,'2026-02-18 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(33,NULL,NULL,'أخرى','رواتب الموظفين',18475.00,'EGP','approved','2026-03-18',3,2,NULL,NULL,'cash',2,'EXP-2026-0033',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-03-21 07:49:56',NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(34,NULL,NULL,'رواتب','تكلفة الكهرباء والمياه',41163.00,'EGP','draft','2026-01-03',3,2,NULL,NULL,'cash',5,'EXP-2026-0034',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(35,NULL,NULL,'سفر','تكلفة الكهرباء والمياه',14544.00,'EGP','paid','2026-02-20',3,1,NULL,NULL,'cash',5,'EXP-2026-0035',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-02-25 07:49:56',NULL,NULL,1,'2026-03-07 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(36,NULL,NULL,'أخرى','رواتب الموظفين',39970.00,'EGP','draft','2026-02-09',3,5,NULL,NULL,'cash',4,'EXP-2026-0036',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(37,NULL,NULL,'سفر','تكلفة الإنترنت والاتصالات',30100.00,'EGP','draft','2026-03-02',3,3,NULL,NULL,'cash',2,'EXP-2026-0037',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(38,NULL,NULL,'مراجعة','تكلفة الإنترنت والاتصالات',2951.00,'EGP','paid','2025-12-31',3,1,NULL,NULL,'cash',4,'EXP-2026-0038',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-01-04 07:49:56',NULL,NULL,1,'2026-01-12 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(39,NULL,NULL,'سفر','شراء مستلزمات مكتبية وقرطاسية',37698.00,'EGP','paid','2026-02-08',3,4,NULL,NULL,'cash',5,'EXP-2026-0039',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-02-09 07:49:56',NULL,NULL,1,'2026-02-14 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(40,NULL,NULL,'مكتبية','أتعاب مراجع خارجي',23678.00,'EGP','draft','2026-03-12',3,5,NULL,NULL,'cash',3,'EXP-2026-0040',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(41,NULL,NULL,'سفر','أتعاب مراجع خارجي',44764.00,'EGP','pending','2025-12-29',3,4,NULL,NULL,'cash',2,'EXP-2026-0041',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(42,NULL,NULL,'مكتبية','شراء مستلزمات مكتبية وقرطاسية',6496.00,'EGP','draft','2026-02-23',3,2,NULL,NULL,'cash',3,'EXP-2026-0042',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(43,NULL,NULL,'مكتبية','إيجار المكتب',43907.00,'EGP','paid','2026-03-10',3,5,NULL,NULL,'cash',4,'EXP-2026-0043',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-03-13 07:49:57',NULL,NULL,1,'2026-03-17 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(44,NULL,NULL,'معدات','أتعاب مراجع خارجي',28206.00,'EGP','paid','2026-01-15',3,2,NULL,NULL,'cash',2,'EXP-2026-0044',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-01-20 07:49:57',NULL,NULL,1,'2026-01-30 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(45,NULL,NULL,'مكتبية','تكلفة الإنترنت والاتصالات',32404.00,'EGP','approved','2026-02-25',3,2,NULL,NULL,'cash',5,'EXP-2026-0045',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-02-28 07:49:57',NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(46,NULL,NULL,'رواتب','أتعاب مراجع خارجي',20955.00,'EGP','approved','2026-01-12',3,1,NULL,NULL,'cash',5,'EXP-2026-0046',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-01-17 07:49:57',NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(47,NULL,NULL,'إيجار','مصروفات ميدان لملف عميل',36820.00,'EGP','pending','2026-03-13',3,1,NULL,NULL,'cash',3,'EXP-2026-0047',NULL,'ملاحظات إضافية حول المصروف.',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(48,NULL,NULL,'صيانة','تكلفة السفر والتنقل لزيارات العملاء',35855.00,'EGP','approved','2026-01-19',3,2,NULL,NULL,'cash',5,'EXP-2026-0048',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-01-22 07:49:57',NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(49,NULL,NULL,'معدات','إيجار المكتب',29739.00,'EGP','approved','2026-03-19',3,5,NULL,NULL,'cash',3,'EXP-2026-0049',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-03-20 07:49:57',NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(50,NULL,NULL,'إيجار','صيانة أجهزة المكتب',22039.00,'EGP','approved','2026-03-17',3,2,NULL,NULL,'cash',1,'EXP-2026-0050',NULL,'ملاحظات إضافية حول المصروف.',1,1,'2026-03-18 07:49:57',NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL);
/*!40000 ALTER TABLE `expenses` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `failed_jobs`
--

DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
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

--
-- Dumping data for table `failed_jobs`
--

LOCK TABLES `failed_jobs` WRITE;
/*!40000 ALTER TABLE `failed_jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `failed_jobs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `fiscal_periods`
--

DROP TABLE IF EXISTS `fiscal_periods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fiscal_periods` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `period_name` varchar(255) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `fiscal_year` int(11) NOT NULL,
  `period_number` int(11) NOT NULL,
  `status` enum('Open','Closed') NOT NULL DEFAULT 'Open',
  `closed_by` bigint(20) unsigned DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `fiscal_periods_fiscal_year_period_number_unique` (`fiscal_year`,`period_number`),
  KEY `fiscal_periods_closed_by_foreign` (`closed_by`),
  KEY `fiscal_periods_status_fiscal_year_index` (`status`,`fiscal_year`),
  KEY `fiscal_periods_tenant_id_index` (`tenant_id`),
  CONSTRAINT `fiscal_periods_closed_by_foreign` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fiscal_periods_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `fiscal_periods`
--

LOCK TABLES `fiscal_periods` WRITE;
/*!40000 ALTER TABLE `fiscal_periods` DISABLE KEYS */;
INSERT INTO `fiscal_periods` VALUES (1,NULL,'فترة 1 - 2026','2026-01-01','2026-01-31',2026,1,'Closed',1,'2026-02-01 23:59:59',NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(2,NULL,'فترة 2 - 2026','2026-02-01','2026-02-28',2026,2,'Closed',1,'2026-03-01 23:59:59',NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(3,NULL,'فترة 3 - 2026','2026-03-01','2026-03-31',2026,3,'Open',NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(4,NULL,'فترة 4 - 2026','2026-04-01','2026-04-30',2026,4,'Open',NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(5,NULL,'فترة 5 - 2026','2026-05-01','2026-05-31',2026,5,'Open',NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(6,NULL,'فترة 6 - 2026','2026-06-01','2026-06-30',2026,6,'Open',NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(7,NULL,'فترة 7 - 2026','2026-07-01','2026-07-31',2026,7,'Open',NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(8,NULL,'فترة 8 - 2026','2026-08-01','2026-08-31',2026,8,'Open',NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(9,NULL,'فترة 9 - 2026','2026-09-01','2026-09-30',2026,9,'Open',NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(10,NULL,'فترة 10 - 2026','2026-10-01','2026-10-31',2026,10,'Open',NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(11,NULL,'فترة 11 - 2026','2026-11-01','2026-11-30',2026,11,'Open',NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(12,NULL,'فترة 12 - 2026','2026-12-01','2026-12-31',2026,12,'Open',NULL,NULL,NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(13,NULL,'فترة 1 - 2025','2025-01-01','2025-01-31',2025,1,'Closed',1,'2025-02-01 23:59:59',NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(14,NULL,'فترة 2 - 2025','2025-02-01','2025-02-28',2025,2,'Closed',1,'2025-03-01 23:59:59',NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(15,NULL,'فترة 3 - 2025','2025-03-01','2025-03-31',2025,3,'Closed',1,'2025-04-01 23:59:59',NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(16,NULL,'فترة 4 - 2025','2025-04-01','2025-04-30',2025,4,'Closed',1,'2025-05-01 23:59:59',NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(17,NULL,'فترة 5 - 2025','2025-05-01','2025-05-31',2025,5,'Closed',1,'2025-06-01 23:59:59',NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(18,NULL,'فترة 6 - 2025','2025-06-01','2025-06-30',2025,6,'Closed',1,'2025-07-01 23:59:59',NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(19,NULL,'فترة 7 - 2025','2025-07-01','2025-07-31',2025,7,'Closed',1,'2025-08-01 23:59:59',NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(20,NULL,'فترة 8 - 2025','2025-08-01','2025-08-31',2025,8,'Closed',1,'2025-09-01 23:59:59',NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(21,NULL,'فترة 9 - 2025','2025-09-01','2025-09-30',2025,9,'Closed',1,'2025-10-01 23:59:59',NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(22,NULL,'فترة 10 - 2025','2025-10-01','2025-10-31',2025,10,'Closed',1,'2025-11-01 23:59:59',NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(23,NULL,'فترة 11 - 2025','2025-11-01','2025-11-30',2025,11,'Closed',1,'2025-12-01 23:59:59',NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(24,NULL,'فترة 12 - 2025','2025-12-01','2025-12-31',2025,12,'Closed',1,'2026-01-01 23:59:59',NULL,'2026-03-26 07:49:56','2026-03-26 07:49:56');
/*!40000 ALTER TABLE `fiscal_periods` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `forgot_password_requests`
--

DROP TABLE IF EXISTS `forgot_password_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `forgot_password_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(190) NOT NULL,
  `full_name` varchar(190) DEFAULT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `preferred_contact_method` varchar(20) NOT NULL DEFAULT 'either',
  `notes` text DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `ip_address` varchar(64) DEFAULT NULL,
  `user_agent` varchar(1024) DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fpr_email_status_created_idx` (`email`,`status`,`created_at`),
  KEY `forgot_password_requests_email_index` (`email`),
  KEY `forgot_password_requests_status_index` (`status`),
  KEY `forgot_password_requests_reviewed_at_index` (`reviewed_at`),
  KEY `forgot_password_requests_reviewed_by_index` (`reviewed_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `forgot_password_requests`
--

LOCK TABLES `forgot_password_requests` WRITE;
/*!40000 ALTER TABLE `forgot_password_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `forgot_password_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `government_invoices`
--

DROP TABLE IF EXISTS `government_invoices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `government_invoices` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `invoice_number` varchar(255) DEFAULT NULL,
  `government_entity` varchar(255) NOT NULL,
  `items` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`items`)),
  `subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `total` decimal(15,2) NOT NULL DEFAULT 0.00,
  `currency` varchar(10) NOT NULL DEFAULT 'EGP',
  `status` varchar(20) NOT NULL DEFAULT 'draft',
  `invoice_date` date NOT NULL,
  `due_date` date DEFAULT NULL,
  `description` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `government_invoices_status_invoice_date_index` (`status`,`invoice_date`),
  KEY `government_invoices_government_entity_index` (`government_entity`),
  KEY `government_invoices_created_by_index` (`created_by`),
  KEY `government_invoices_tenant_id_index` (`tenant_id`),
  CONSTRAINT `government_invoices_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `government_invoices_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `government_invoices`
--

LOCK TABLES `government_invoices` WRITE;
/*!40000 ALTER TABLE `government_invoices` DISABLE KEYS */;
INSERT INTO `government_invoices` VALUES (1,NULL,'GOV-2026-0200','الهيئة العامة للاستثمار','[{\"description\":\"\\u062e\\u062f\\u0645\\u0627\\u062a \\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u064a\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":50000,\"amount\":50000},{\"description\":\"\\u062a\\u0642\\u0627\\u0631\\u064a\\u0631 \\u0645\\u0631\\u0627\\u062c\\u0639\\u0629\",\"quantity\":1,\"rate\":15000,\"amount\":15000}]',65000.00,14.00,9100.00,74100.00,'EGP','submitted','2026-02-19','2026-04-05','فاتورة خدمات حكومية',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(2,NULL,'GOV-2026-0201','هيئة تنمية صناعة تكنولوجيا المعلومات','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0642\\u0627\\u0646\\u0648\\u0646\\u064a\\u0629 \\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":120000,\"amount\":120000}]',120000.00,14.00,16800.00,136800.00,'EGP','draft','2026-03-06','2026-04-20','فاتورة خدمات حكومية',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(3,NULL,'GOV-2026-0202','جهاز تنمية المشروعات','[{\"description\":\"\\u062e\\u062f\\u0645\\u0627\\u062a \\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u064a\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":50000,\"amount\":50000},{\"description\":\"\\u062a\\u0642\\u0627\\u0631\\u064a\\u0631 \\u0645\\u0631\\u0627\\u062c\\u0639\\u0629\",\"quantity\":1,\"rate\":15000,\"amount\":15000}]',65000.00,14.00,9100.00,74100.00,'EGP','paid','2026-03-11','2026-04-25','فاتورة خدمات حكومية',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(4,NULL,'GOV-2026-0203','الجهاز المركزي للتعبئة العامة والإحصاء','[{\"description\":\"\\u062e\\u062f\\u0645\\u0627\\u062a \\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u064a\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":50000,\"amount\":50000},{\"description\":\"\\u062a\\u0642\\u0627\\u0631\\u064a\\u0631 \\u0645\\u0631\\u0627\\u062c\\u0639\\u0629\",\"quantity\":1,\"rate\":15000,\"amount\":15000}]',65000.00,14.00,9100.00,74100.00,'EGP','paid','2026-02-16','2026-04-02','فاتورة خدمات حكومية',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(5,NULL,'GOV-2026-0204','هيئة تنمية صناعة تكنولوجيا المعلومات','[{\"description\":\"\\u062e\\u062f\\u0645\\u0627\\u062a \\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u064a\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":50000,\"amount\":50000},{\"description\":\"\\u062a\\u0642\\u0627\\u0631\\u064a\\u0631 \\u0645\\u0631\\u0627\\u062c\\u0639\\u0629\",\"quantity\":1,\"rate\":15000,\"amount\":15000}]',65000.00,14.00,9100.00,74100.00,'EGP','submitted','2025-12-26','2026-02-09','فاتورة خدمات حكومية',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(6,NULL,'GOV-2026-0205','هيئة تنمية صناعة تكنولوجيا المعلومات','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0642\\u0627\\u0646\\u0648\\u0646\\u064a\\u0629 \\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":120000,\"amount\":120000}]',120000.00,14.00,16800.00,136800.00,'EGP','paid','2025-12-29','2026-02-12','فاتورة خدمات حكومية',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(7,NULL,'GOV-2026-0206','جهاز تنمية المشروعات','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0642\\u0627\\u0646\\u0648\\u0646\\u064a\\u0629 \\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":120000,\"amount\":120000}]',120000.00,14.00,16800.00,136800.00,'EGP','draft','2026-02-12','2026-03-29','فاتورة خدمات حكومية',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(8,NULL,'GOV-2026-0207','وزارة الاتصالات وتكنولوجيا المعلومات','[{\"description\":\"\\u062e\\u062f\\u0645\\u0627\\u062a \\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u064a\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":50000,\"amount\":50000},{\"description\":\"\\u062a\\u0642\\u0627\\u0631\\u064a\\u0631 \\u0645\\u0631\\u0627\\u062c\\u0639\\u0629\",\"quantity\":1,\"rate\":15000,\"amount\":15000}]',65000.00,14.00,9100.00,74100.00,'EGP','approved','2026-03-06','2026-04-20','فاتورة خدمات حكومية',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(9,NULL,'GOV-2026-0208','وزارة الاتصالات وتكنولوجيا المعلومات','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0642\\u0627\\u0646\\u0648\\u0646\\u064a\\u0629 \\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":120000,\"amount\":120000}]',120000.00,14.00,16800.00,136800.00,'EGP','submitted','2026-03-25','2026-05-09','فاتورة خدمات حكومية',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(10,NULL,'GOV-2026-0209','الجهاز المركزي للتعبئة العامة والإحصاء','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0642\\u0627\\u0646\\u0648\\u0646\\u064a\\u0629 \\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":120000,\"amount\":120000}]',120000.00,14.00,16800.00,136800.00,'EGP','approved','2026-01-28','2026-03-14','فاتورة خدمات حكومية',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(11,NULL,'GOV-2026-0210','هيئة تنمية صناعة تكنولوجيا المعلومات','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0642\\u0627\\u0646\\u0648\\u0646\\u064a\\u0629 \\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":120000,\"amount\":120000}]',120000.00,14.00,16800.00,136800.00,'EGP','paid','2026-02-08','2026-03-25','فاتورة خدمات حكومية',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(12,NULL,'GOV-2026-0211','وزارة الاتصالات وتكنولوجيا المعلومات','[{\"description\":\"\\u062e\\u062f\\u0645\\u0627\\u062a \\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u064a\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":50000,\"amount\":50000},{\"description\":\"\\u062a\\u0642\\u0627\\u0631\\u064a\\u0631 \\u0645\\u0631\\u0627\\u062c\\u0639\\u0629\",\"quantity\":1,\"rate\":15000,\"amount\":15000}]',65000.00,14.00,9100.00,74100.00,'EGP','approved','2026-01-30','2026-03-16','فاتورة خدمات حكومية',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(13,NULL,'GOV-2026-0212','جهاز تنمية المشروعات','[{\"description\":\"\\u062e\\u062f\\u0645\\u0627\\u062a \\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u064a\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":50000,\"amount\":50000},{\"description\":\"\\u062a\\u0642\\u0627\\u0631\\u064a\\u0631 \\u0645\\u0631\\u0627\\u062c\\u0639\\u0629\",\"quantity\":1,\"rate\":15000,\"amount\":15000}]',65000.00,14.00,9100.00,74100.00,'EGP','submitted','2026-02-02','2026-03-19','فاتورة خدمات حكومية',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(14,NULL,'GOV-2026-0213','هيئة تنمية صناعة تكنولوجيا المعلومات','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0642\\u0627\\u0646\\u0648\\u0646\\u064a\\u0629 \\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":120000,\"amount\":120000}]',120000.00,14.00,16800.00,136800.00,'EGP','rejected','2025-12-26','2026-02-09','فاتورة خدمات حكومية',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(15,NULL,'GOV-2026-0214','الهيئة العامة للاستثمار','[{\"description\":\"\\u062e\\u062f\\u0645\\u0627\\u062a \\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u064a\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":50000,\"amount\":50000},{\"description\":\"\\u062a\\u0642\\u0627\\u0631\\u064a\\u0631 \\u0645\\u0631\\u0627\\u062c\\u0639\\u0629\",\"quantity\":1,\"rate\":15000,\"amount\":15000}]',65000.00,14.00,9100.00,74100.00,'EGP','submitted','2026-02-26','2026-04-12','فاتورة خدمات حكومية',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL);
/*!40000 ALTER TABLE `government_invoices` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_items`
--

DROP TABLE IF EXISTS `inventory_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inventory_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `warehouse_id` bigint(20) unsigned DEFAULT NULL,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `asset_tag` varchar(255) DEFAULT NULL,
  `serial_number` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `category` varchar(255) DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 0,
  `brand` varchar(255) DEFAULT NULL,
  `model` varchar(255) DEFAULT NULL,
  `purchase_date` date DEFAULT NULL,
  `purchase_price` decimal(10,2) DEFAULT NULL,
  `depreciation_rate` decimal(5,2) DEFAULT NULL COMMENT 'نسبة الإهلاك السنوية (نسبة مئوية)',
  `warranty_until` varchar(255) DEFAULT NULL,
  `condition` enum('new','good','fair','damaged','retired') NOT NULL DEFAULT 'new',
  `status` enum('available','assigned','maintenance','retired') NOT NULL DEFAULT 'available',
  `assigned_to` bigint(20) unsigned DEFAULT NULL,
  `assigned_at` timestamp NULL DEFAULT NULL,
  `location` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `image` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inventory_items_asset_tag_unique` (`asset_tag`),
  KEY `inventory_items_category_status_index` (`category`,`status`),
  KEY `inventory_items_assigned_to_index` (`assigned_to`),
  KEY `inventory_items_status_index` (`status`),
  KEY `inventory_items_tenant_id_index` (`tenant_id`),
  KEY `inventory_items_warehouse_id_index` (`warehouse_id`),
  CONSTRAINT `inventory_items_assigned_to_foreign` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_items_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inventory_items_warehouse_id_foreign` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_items`
--

LOCK TABLES `inventory_items` WRITE;
/*!40000 ALTER TABLE `inventory_items` DISABLE KEYS */;
INSERT INTO `inventory_items` VALUES (1,NULL,NULL,'Dell XPS 13','LAP-001','DXP13-2024-001','لابتوب Dell XPS 13 للموظفين التنفيذيين','Laptop',0,'Dell','XPS 13 9310','2024-01-15',4500.00,20.00,'2026-01-15','good','assigned',6,'2026-02-24 07:49:57','المكتب الرئيسي - الطابق الثاني','لابتوب عالي الأداء للمهام التنفيذية',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(2,NULL,NULL,'MacBook Pro 14\"','LAP-002','MBP14-2024-002','MacBook Pro لقسم المراجعة','Laptop',0,'Apple','MacBook Pro 14\" M2','2024-02-20',8500.00,25.00,'2026-02-20','new','assigned',2,'2026-03-11 07:49:57','قسم المراجعة','للمراجعين - مع برامج محاسبية',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(3,NULL,NULL,'HP EliteBook 840','LAP-003','HPE840-2024-003','لابتوب HP للموظفين','Laptop',0,'HP','EliteBook 840 G8','2024-03-10',3200.00,15.00,'2027-03-10','good','available',NULL,NULL,'المستودع الرئيسي','لابتوب احتياطي',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(4,NULL,NULL,'Dell UltraSharp 27\"','MON-001','DU27-2024-001','شاشة Dell 27 بوصة 4K','Monitor',0,'Dell','UltraSharp U2720Q','2024-01-20',1800.00,10.00,'2027-01-20','good','assigned',3,'2026-02-09 07:49:57','المكتب الرئيسي - الطابق الثالث','شاشة عالية الدقة للتصميم',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(5,NULL,NULL,'LG 24\" Monitor','MON-002','LG24-2024-002','شاشة LG 24 بوصة','Monitor',0,'LG','24MP88HV-S','2024-02-15',650.00,NULL,'2026-02-15','good','available',NULL,NULL,'المستودع الرئيسي','شاشة احتياطية',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(6,NULL,NULL,'iPhone 14 Pro','PHN-001','IP14P-2024-001','iPhone 14 Pro للمديرين','Phone',0,'Apple','iPhone 14 Pro','2024-03-01',4200.00,NULL,'2025-03-01','new','assigned',5,'2026-03-06 07:49:57','المكتب التنفيذي','هاتف العمل للإدارة',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(7,NULL,NULL,'Samsung Galaxy S23','PHN-002','SGS23-2024-002','هاتف Samsung للموظفين','Phone',0,'Samsung','Galaxy S23','2024-03-15',2800.00,NULL,'2025-03-15','good','available',NULL,NULL,'المستودع الرئيسي','هاتف احتياطي',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(8,NULL,NULL,'Logitech MX Keys','KEY-001','LMXK-2024-001','لوحة مفاتيح لاسلكية','Keyboard',0,'Logitech','MX Keys','2024-01-10',450.00,NULL,'2025-01-10','good','assigned',4,'2026-01-25 07:49:57','قسم المحاسبة','لوحة مفاتيح ميكانيكية',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(9,NULL,NULL,'Logitech MX Master 3','MOU-001','LMXM3-2024-001','ماوس لاسلكي احترافي','Mouse',0,'Logitech','MX Master 3','2024-01-10',350.00,NULL,'2025-01-10','good','assigned',6,'2026-01-25 07:49:57','قسم المحاسبة','ماوس عالي الأداء',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(10,NULL,NULL,'HP LaserJet Pro','PRT-001','HPLJ-2024-001','طابعة ليزر للمكتب','Printer',0,'HP','LaserJet Pro M404dn','2024-02-01',1200.00,NULL,'2027-02-01','good','available',NULL,NULL,'المكتب الرئيسي - الطابق الأول','طابعة مشتركة للقسم',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(11,NULL,NULL,'Sony WH-1000XM5','HDS-001','SWH1000-2024-001','سماعة احترافية بإلغاء الضوضاء','Headset',0,'Sony','WH-1000XM5','2024-02-25',1400.00,NULL,'2025-02-25','new','assigned',2,'2026-03-16 07:49:57','قسم خدمة العملاء','سماعة للموظفين في خدمة العملاء',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(12,NULL,NULL,'iPad Pro 12.9\"','TAB-001','IPP129-2024-001','تابلت iPad Pro للعروض التقديمية','Tablet',0,'Apple','iPad Pro 12.9\" M2','2024-03-20',4800.00,NULL,'2025-03-20','new','available',NULL,NULL,'قاعة الاجتماعات','للعروض التقديمية والاجتماعات',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(13,NULL,NULL,'Dell Latitude 5420','LAP-004','DL5420-2023-004','لابتوب قديم تحت الصيانة','Laptop',0,'Dell','Latitude 5420','2023-06-15',2800.00,NULL,'2024-06-15','damaged','maintenance',NULL,NULL,'مركز الصيانة','يحتاج استبدال البطارية والشاشة',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(14,NULL,NULL,'Old Desktop PC','DSK-001','DESK-2020-001','حاسوب مكتبي قديم متقاعد','Desktop',0,'HP','ProDesk 600 G5','2020-01-10',2200.00,NULL,'2023-01-10','retired','retired',NULL,NULL,'المستودع - قيد التخلص','جهاز قديم تم استبداله',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(15,NULL,NULL,'سيارة تويوتا كامري',NULL,NULL,'سيارة سيدان فاخرة من تويوتا','سيارة',2,'تويوتا','كامري','2025-09-26',120000.00,NULL,NULL,'new','available',NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(16,NULL,NULL,'سيارة هوندا أكورد',NULL,NULL,'سيارة سيدان متوسطة الحجم','سيارة',1,'هوندا','أكورد','2025-11-26',110000.00,NULL,NULL,'new','available',NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(17,NULL,NULL,'سيارة نيسان ألتيما',NULL,NULL,'سيارة سيدان اقتصادية','سيارة',1,'نيسان','ألتيما','2025-12-26',95000.00,NULL,NULL,'new','available',NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(18,NULL,NULL,'شاحنة تويوتا هايلوكس',NULL,NULL,'شاحنة بيك أب متعددة الاستخدامات','سيارة',1,'تويوتا','هايلوكس','2025-07-26',150000.00,NULL,NULL,'new','available',NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL);
/*!40000 ALTER TABLE `inventory_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_transactions`
--

DROP TABLE IF EXISTS `inventory_transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inventory_transactions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `item_id` bigint(20) unsigned NOT NULL,
  `transaction_type` varchar(255) NOT NULL,
  `quantity` int(11) DEFAULT NULL,
  `previous_stock` int(11) DEFAULT NULL,
  `new_stock` int(11) DEFAULT NULL,
  `reference_type` varchar(255) DEFAULT NULL,
  `reference_id` bigint(20) unsigned DEFAULT NULL,
  `assigned_to` bigint(20) unsigned DEFAULT NULL,
  `assigned_from` bigint(20) unsigned DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `transaction_date` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `inventory_transactions_user_id_foreign` (`user_id`),
  KEY `inventory_transactions_assigned_from_foreign` (`assigned_from`),
  KEY `inventory_transactions_item_id_transaction_date_index` (`item_id`,`transaction_date`),
  KEY `inventory_transactions_transaction_type_transaction_date_index` (`transaction_type`,`transaction_date`),
  KEY `inventory_transactions_assigned_to_index` (`assigned_to`),
  KEY `inventory_transactions_tenant_id_index` (`tenant_id`),
  CONSTRAINT `inventory_transactions_assigned_from_foreign` FOREIGN KEY (`assigned_from`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_transactions_assigned_to_foreign` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inventory_transactions_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `inventory_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inventory_transactions_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `inventory_transactions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_transactions`
--

LOCK TABLES `inventory_transactions` WRITE;
/*!40000 ALTER TABLE `inventory_transactions` DISABLE KEYS */;
INSERT INTO `inventory_transactions` VALUES (1,NULL,1,'purchase',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'تم شراء الأصل وإضافته للنظام',1,'2024-01-14 22:00:00','2026-03-26 07:49:57','2026-03-26 07:49:57'),(2,NULL,1,'assignment',NULL,NULL,NULL,NULL,NULL,6,NULL,'تم تعيين الأصل للموظف',1,'2026-02-24 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57'),(3,NULL,2,'purchase',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'تم شراء الأصل وإضافته للنظام',1,'2024-02-19 22:00:00','2026-03-26 07:49:57','2026-03-26 07:49:57'),(4,NULL,2,'assignment',NULL,NULL,NULL,NULL,NULL,2,NULL,'تم تعيين الأصل للموظف',1,'2026-03-11 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57'),(5,NULL,3,'purchase',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'تم شراء الأصل وإضافته للنظام',1,'2024-03-09 22:00:00','2026-03-26 07:49:57','2026-03-26 07:49:57'),(6,NULL,4,'purchase',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'تم شراء الأصل وإضافته للنظام',1,'2024-01-19 22:00:00','2026-03-26 07:49:57','2026-03-26 07:49:57'),(7,NULL,4,'assignment',NULL,NULL,NULL,NULL,NULL,3,NULL,'تم تعيين الأصل للموظف',1,'2026-02-09 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57'),(8,NULL,5,'purchase',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'تم شراء الأصل وإضافته للنظام',1,'2024-02-14 22:00:00','2026-03-26 07:49:57','2026-03-26 07:49:57'),(9,NULL,6,'purchase',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'تم شراء الأصل وإضافته للنظام',1,'2024-02-29 22:00:00','2026-03-26 07:49:57','2026-03-26 07:49:57'),(10,NULL,6,'assignment',NULL,NULL,NULL,NULL,NULL,5,NULL,'تم تعيين الأصل للموظف',1,'2026-03-06 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57'),(11,NULL,7,'purchase',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'تم شراء الأصل وإضافته للنظام',1,'2024-03-14 22:00:00','2026-03-26 07:49:57','2026-03-26 07:49:57'),(12,NULL,8,'purchase',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'تم شراء الأصل وإضافته للنظام',1,'2024-01-09 22:00:00','2026-03-26 07:49:57','2026-03-26 07:49:57'),(13,NULL,8,'assignment',NULL,NULL,NULL,NULL,NULL,4,NULL,'تم تعيين الأصل للموظف',1,'2026-01-25 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57'),(14,NULL,9,'purchase',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'تم شراء الأصل وإضافته للنظام',1,'2024-01-09 22:00:00','2026-03-26 07:49:57','2026-03-26 07:49:57'),(15,NULL,9,'assignment',NULL,NULL,NULL,NULL,NULL,6,NULL,'تم تعيين الأصل للموظف',1,'2026-01-25 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57'),(16,NULL,10,'purchase',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'تم شراء الأصل وإضافته للنظام',1,'2024-01-31 22:00:00','2026-03-26 07:49:57','2026-03-26 07:49:57'),(17,NULL,11,'purchase',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'تم شراء الأصل وإضافته للنظام',1,'2024-02-24 22:00:00','2026-03-26 07:49:57','2026-03-26 07:49:57'),(18,NULL,11,'assignment',NULL,NULL,NULL,NULL,NULL,2,NULL,'تم تعيين الأصل للموظف',1,'2026-03-16 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57'),(19,NULL,12,'purchase',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'تم شراء الأصل وإضافته للنظام',1,'2024-03-19 22:00:00','2026-03-26 07:49:57','2026-03-26 07:49:57'),(20,NULL,13,'purchase',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'تم شراء الأصل وإضافته للنظام',1,'2023-06-14 21:00:00','2026-03-26 07:49:57','2026-03-26 07:49:57'),(21,NULL,14,'purchase',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'تم شراء الأصل وإضافته للنظام',1,'2020-01-09 22:00:00','2026-03-26 07:49:57','2026-03-26 07:49:57');
/*!40000 ALTER TABLE `inventory_transactions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `invoice_attachments`
--

DROP TABLE IF EXISTS `invoice_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `invoice_attachments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `invoice_id` bigint(20) unsigned NOT NULL,
  `filename` varchar(255) NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_size` bigint(20) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `uploaded_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `invoice_attachments_uploaded_by_foreign` (`uploaded_by`),
  KEY `invoice_attachments_invoice_id_index` (`invoice_id`),
  KEY `invoice_attachments_tenant_id_index` (`tenant_id`),
  CONSTRAINT `invoice_attachments_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `invoice_attachments_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `invoice_attachments_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `invoice_attachments`
--

LOCK TABLES `invoice_attachments` WRITE;
/*!40000 ALTER TABLE `invoice_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `invoice_attachments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `invoices`
--

DROP TABLE IF EXISTS `invoices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `invoices` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `invoice_number` varchar(255) DEFAULT NULL,
  `client_id` bigint(20) unsigned DEFAULT NULL,
  `contract_id` bigint(20) unsigned DEFAULT NULL,
  `project_id` bigint(20) unsigned DEFAULT NULL,
  `client_name` varchar(255) NOT NULL,
  `client_email` varchar(255) DEFAULT NULL,
  `client_phone` varchar(255) DEFAULT NULL,
  `client_address` text DEFAULT NULL,
  `items` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`items`)),
  `subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `total` decimal(15,2) NOT NULL,
  `currency` varchar(3) NOT NULL DEFAULT 'EGP',
  `status` enum('draft','sent','paid','overdue','cancelled','partially_paid') NOT NULL DEFAULT 'draft',
  `invoice_date` date NOT NULL,
  `fiscal_period_id` bigint(20) unsigned DEFAULT NULL,
  `due_date` date DEFAULT NULL,
  `paid_date` date DEFAULT NULL,
  `description` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `invoices_invoice_number_unique` (`invoice_number`),
  KEY `invoices_client_id_status_index` (`client_id`,`status`),
  KEY `invoices_status_due_date_index` (`status`,`due_date`),
  KEY `invoices_created_by_index` (`created_by`),
  KEY `invoices_fiscal_period_id_status_index` (`fiscal_period_id`,`status`),
  KEY `invoices_contract_id_status_index` (`contract_id`,`status`),
  KEY `invoices_project_id_status_index` (`project_id`,`status`),
  KEY `invoices_created_at_index` (`created_at`),
  KEY `invoices_invoice_date_index` (`invoice_date`),
  KEY `invoices_tenant_id_index` (`tenant_id`),
  KEY `invoices_client_id_created_at_index` (`client_id`,`created_at`),
  KEY `invoices_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  CONSTRAINT `invoices_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE SET NULL,
  CONSTRAINT `invoices_contract_id_foreign` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `invoices_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `invoices_fiscal_period_id_foreign` FOREIGN KEY (`fiscal_period_id`) REFERENCES `fiscal_periods` (`id`),
  CONSTRAINT `invoices_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL,
  CONSTRAINT `invoices_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `invoices`
--

LOCK TABLES `invoices` WRITE;
/*!40000 ALTER TABLE `invoices` DISABLE KEYS */;
INSERT INTO `invoices` VALUES (1,NULL,'INV-2026-0100',1,NULL,NULL,'أحمد محمد علي','ahmed@united-food.com','+20 100 123 4567','القاهرة، مصر - مدينة العبور - المنطقة الصناعية','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 \\u0644\\u0644\\u0642\\u0648\\u0627\\u0626\\u0645 \\u0627\\u0644\\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":25000,\"amount\":25000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u062a\\u0642\\u0631\\u064a\\u0631 \\u0627\\u0644\\u0645\\u0631\\u0627\\u062c\\u0639\",\"quantity\":1,\"rate\":15000,\"amount\":15000},{\"description\":\"\\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u0629 \\u0645\\u062d\\u0627\\u0633\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',50000.00,15.00,7500.00,57500.00,'EGP','draft','2026-03-02',3,'2026-04-04',NULL,'فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(2,NULL,'INV-2026-0101',2,NULL,NULL,'سارة أحمد إبراهيم','sara@modern-construction.com','+20 101 234 5678','الإسكندرية، مصر - كورنيش البحر 45','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a (\\u0634\\u0631\\u0643\\u0627\\u062a)\",\"quantity\":1,\"rate\":20000,\"amount\":20000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a (\\u0623\\u0641\\u0631\\u0627\\u062f)\",\"quantity\":1,\"rate\":8000,\"amount\":8000},{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629 \\u0645\\u0628\\u062f\\u0626\\u064a\\u0629\",\"quantity\":1,\"rate\":12000,\"amount\":12000}]',40000.00,15.00,6000.00,46000.00,'EGP','sent','2026-01-16',3,'2026-02-19',NULL,'فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,'2026-01-18 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(3,NULL,'INV-2026-0102',3,NULL,NULL,'محمد خالد حسن','mohamed.khaled@email.com','+20 102 345 6789','الجيزة، مصر - شارع الهرم','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0642\\u0648\\u0627\\u0626\\u0645 \\u0645\\u0627\\u0644\\u064a\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":18000,\"amount\":18000},{\"description\":\"\\u062a\\u062f\\u0642\\u064a\\u0642 \\u062f\\u0627\\u062e\\u0644\\u064a\",\"quantity\":1,\"rate\":22000,\"amount\":22000}]',40000.00,15.00,6000.00,46000.00,'EGP','paid','2025-12-31',3,'2026-01-20','2026-01-13','فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,'2026-01-02 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(4,NULL,'INV-2026-0103',4,NULL,NULL,'فاطمة محمود سعيد','fatima@international-trade.com','+20 103 456 7890','القاهرة، مصر - مدينة نصر','[{\"description\":\"\\u062a\\u062d\\u0644\\u064a\\u0644 \\u0648\\u062a\\u062e\\u0637\\u064a\\u0637 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":15000,\"amount\":15000},{\"description\":\"\\u0628\\u0627\\u0642\\u0629 \\u062e\\u062f\\u0645\\u0627\\u062a \\u0645\\u062d\\u0627\\u0633\\u0628\\u064a\\u0629 \\u0643\\u0627\\u0645\\u0644\\u0629\",\"quantity\":1,\"rate\":45000,\"amount\":45000},{\"description\":\"\\u0643\\u0634\\u0648\\u0641 \\u0631\\u0648\\u0627\\u062a\\u0628 \\u0648\\u0645\\u0633\\u0627\\u0647\\u0645\\u0627\\u062a\",\"quantity\":1,\"rate\":6000,\"amount\":6000}]',66000.00,15.00,9900.00,75900.00,'EGP','overdue','2026-03-14',3,'2026-03-14',NULL,'فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,'2026-03-19 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(5,NULL,'INV-2026-0104',5,NULL,NULL,'يوسف علي محمود','youssef@medical-services.com','+20 104 567 8901','المنصورة، مصر - شارع الجلاء','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 \\u0644\\u0644\\u0642\\u0648\\u0627\\u0626\\u0645 \\u0627\\u0644\\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":25000,\"amount\":25000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u062a\\u0642\\u0631\\u064a\\u0631 \\u0627\\u0644\\u0645\\u0631\\u0627\\u062c\\u0639\",\"quantity\":1,\"rate\":15000,\"amount\":15000},{\"description\":\"\\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u0629 \\u0645\\u062d\\u0627\\u0633\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',50000.00,15.00,7500.00,57500.00,'EGP','partially_paid','2026-02-28',3,'2026-04-06',NULL,'فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(6,NULL,'INV-2026-0105',6,NULL,NULL,'نادية رشيد كمال','nadia@integrated-systems.eg','+20 105 678 9012','القاهرة، مصر - المعادي','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a (\\u0634\\u0631\\u0643\\u0627\\u062a)\",\"quantity\":1,\"rate\":20000,\"amount\":20000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a (\\u0623\\u0641\\u0631\\u0627\\u062f)\",\"quantity\":1,\"rate\":8000,\"amount\":8000},{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629 \\u0645\\u0628\\u062f\\u0626\\u064a\\u0629\",\"quantity\":1,\"rate\":12000,\"amount\":12000}]',40000.00,15.00,6000.00,46000.00,'EGP','draft','2026-03-10',3,'2026-04-20',NULL,'فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(7,NULL,'INV-2026-0106',7,NULL,NULL,'عماد الدين سليمان','emad@realestate-group.com','+20 106 789 0123','القاهرة، مصر - الشيخ زايد','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0642\\u0648\\u0627\\u0626\\u0645 \\u0645\\u0627\\u0644\\u064a\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":18000,\"amount\":18000},{\"description\":\"\\u062a\\u062f\\u0642\\u064a\\u0642 \\u062f\\u0627\\u062e\\u0644\\u064a\",\"quantity\":1,\"rate\":22000,\"amount\":22000}]',40000.00,15.00,6000.00,46000.00,'EGP','sent','2026-01-17',3,'2026-02-12',NULL,'فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,'2026-01-19 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(8,NULL,'INV-2026-0107',8,NULL,NULL,'هالة إبراهيم فؤاد','hala.ibrahim@consultant.eg','+20 107 890 1234','الإسكندرية، مصر - سموحة','[{\"description\":\"\\u062a\\u062d\\u0644\\u064a\\u0644 \\u0648\\u062a\\u062e\\u0637\\u064a\\u0637 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":15000,\"amount\":15000},{\"description\":\"\\u0628\\u0627\\u0642\\u0629 \\u062e\\u062f\\u0645\\u0627\\u062a \\u0645\\u062d\\u0627\\u0633\\u0628\\u064a\\u0629 \\u0643\\u0627\\u0645\\u0644\\u0629\",\"quantity\":1,\"rate\":45000,\"amount\":45000},{\"description\":\"\\u0643\\u0634\\u0648\\u0641 \\u0631\\u0648\\u0627\\u062a\\u0628 \\u0648\\u0645\\u0633\\u0627\\u0647\\u0645\\u0627\\u062a\",\"quantity\":1,\"rate\":6000,\"amount\":6000}]',66000.00,15.00,9900.00,75900.00,'EGP','paid','2026-01-15',3,'2026-02-15','2026-02-11','فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,'2026-01-19 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(9,NULL,'INV-2026-0108',9,NULL,NULL,'كريم وائل عبدالله','karim@gulf-telecom.eg','+20 108 901 2345','القاهرة، مصر - مدينة 6 أكتوبر','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 \\u0644\\u0644\\u0642\\u0648\\u0627\\u0626\\u0645 \\u0627\\u0644\\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":25000,\"amount\":25000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u062a\\u0642\\u0631\\u064a\\u0631 \\u0627\\u0644\\u0645\\u0631\\u0627\\u062c\\u0639\",\"quantity\":1,\"rate\":15000,\"amount\":15000},{\"description\":\"\\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u0629 \\u0645\\u062d\\u0627\\u0633\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',50000.00,15.00,7500.00,57500.00,'EGP','overdue','2026-01-18',3,'2026-03-20',NULL,'فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,'2026-01-21 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(10,NULL,'INV-2026-0109',10,NULL,NULL,'دينا محسن حامد','dina@elearning-edu.eg','+20 109 012 3456','الجيزة، مصر - الدقي','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a (\\u0634\\u0631\\u0643\\u0627\\u062a)\",\"quantity\":1,\"rate\":20000,\"amount\":20000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a (\\u0623\\u0641\\u0631\\u0627\\u062f)\",\"quantity\":1,\"rate\":8000,\"amount\":8000},{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629 \\u0645\\u0628\\u062f\\u0626\\u064a\\u0629\",\"quantity\":1,\"rate\":12000,\"amount\":12000}]',40000.00,15.00,6000.00,46000.00,'EGP','partially_paid','2026-01-05',3,'2026-01-22',NULL,'فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(11,NULL,'INV-2026-0110',11,NULL,NULL,'طارق جمال الدين','tarek@fast-logistics.eg','+20 110 123 4568','القاهرة، مصر - العاشر من رمضان','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0642\\u0648\\u0627\\u0626\\u0645 \\u0645\\u0627\\u0644\\u064a\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":18000,\"amount\":18000},{\"description\":\"\\u062a\\u062f\\u0642\\u064a\\u0642 \\u062f\\u0627\\u062e\\u0644\\u064a\",\"quantity\":1,\"rate\":22000,\"amount\":22000}]',40000.00,15.00,6000.00,46000.00,'EGP','draft','2026-02-15',3,'2026-03-19',NULL,'فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(12,NULL,'INV-2026-0111',12,NULL,NULL,'منى حسين علي','mona@digital-marketing.eg','+20 111 234 5679','القاهرة، مصر - مصر الجديدة','[{\"description\":\"\\u062a\\u062d\\u0644\\u064a\\u0644 \\u0648\\u062a\\u062e\\u0637\\u064a\\u0637 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":15000,\"amount\":15000},{\"description\":\"\\u0628\\u0627\\u0642\\u0629 \\u062e\\u062f\\u0645\\u0627\\u062a \\u0645\\u062d\\u0627\\u0633\\u0628\\u064a\\u0629 \\u0643\\u0627\\u0645\\u0644\\u0629\",\"quantity\":1,\"rate\":45000,\"amount\":45000},{\"description\":\"\\u0643\\u0634\\u0648\\u0641 \\u0631\\u0648\\u0627\\u062a\\u0628 \\u0648\\u0645\\u0633\\u0627\\u0647\\u0645\\u0627\\u062a\",\"quantity\":1,\"rate\":6000,\"amount\":6000}]',66000.00,15.00,9900.00,75900.00,'EGP','sent','2026-03-07',3,'2026-03-22',NULL,'فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,'2026-03-11 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(13,NULL,'INV-2026-0112',13,NULL,NULL,'وليد ناصر محمد','waleed.nasser@gmail.com','+20 112 345 6780','المنصورة، مصر','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 \\u0644\\u0644\\u0642\\u0648\\u0627\\u0626\\u0645 \\u0627\\u0644\\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":25000,\"amount\":25000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u062a\\u0642\\u0631\\u064a\\u0631 \\u0627\\u0644\\u0645\\u0631\\u0627\\u062c\\u0639\",\"quantity\":1,\"rate\":15000,\"amount\":15000},{\"description\":\"\\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u0629 \\u0645\\u062d\\u0627\\u0633\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',50000.00,15.00,7500.00,57500.00,'EGP','paid','2026-01-23',3,'2026-03-02','2026-02-28','فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,'2026-01-25 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(14,NULL,'INV-2026-0113',14,NULL,NULL,'رانيا فتحي صبري','rania@audit-accounting.eg','+20 113 456 7891','القاهرة، مصر - الزمالك','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a (\\u0634\\u0631\\u0643\\u0627\\u062a)\",\"quantity\":1,\"rate\":20000,\"amount\":20000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a (\\u0623\\u0641\\u0631\\u0627\\u062f)\",\"quantity\":1,\"rate\":8000,\"amount\":8000},{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0636\\u0631\\u064a\\u0628\\u064a\\u0629 \\u0645\\u0628\\u062f\\u0626\\u064a\\u0629\",\"quantity\":1,\"rate\":12000,\"amount\":12000}]',40000.00,15.00,6000.00,46000.00,'EGP','overdue','2026-03-04',3,'2026-03-06',NULL,'فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,'2026-03-05 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(15,NULL,'INV-2026-0114',15,NULL,NULL,'شريف عبدالرحمن','sherif@electronics-factory.eg','+20 114 567 8902','العاشر من رمضان، مصر','[{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0642\\u0648\\u0627\\u0626\\u0645 \\u0645\\u0627\\u0644\\u064a\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":18000,\"amount\":18000},{\"description\":\"\\u062a\\u062f\\u0642\\u064a\\u0642 \\u062f\\u0627\\u062e\\u0644\\u064a\",\"quantity\":1,\"rate\":22000,\"amount\":22000}]',40000.00,15.00,6000.00,46000.00,'EGP','partially_paid','2026-01-24',3,'2026-03-04',NULL,'فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(16,NULL,'INV-2026-0115',16,NULL,NULL,'لينا عماد كريم','lina@research-center.eg','+20 115 678 9013','الجيزة، مصر - حدائق الأهرام','[{\"description\":\"\\u062a\\u062d\\u0644\\u064a\\u0644 \\u0648\\u062a\\u062e\\u0637\\u064a\\u0637 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":15000,\"amount\":15000},{\"description\":\"\\u0628\\u0627\\u0642\\u0629 \\u062e\\u062f\\u0645\\u0627\\u062a \\u0645\\u062d\\u0627\\u0633\\u0628\\u064a\\u0629 \\u0643\\u0627\\u0645\\u0644\\u0629\",\"quantity\":1,\"rate\":45000,\"amount\":45000},{\"description\":\"\\u0643\\u0634\\u0648\\u0641 \\u0631\\u0648\\u0627\\u062a\\u0628 \\u0648\\u0645\\u0633\\u0627\\u0647\\u0645\\u0627\\u062a\",\"quantity\":1,\"rate\":6000,\"amount\":6000}]',66000.00,15.00,9900.00,75900.00,'EGP','draft','2026-01-29',3,'2026-02-27',NULL,'فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(17,NULL,'INV-2026-0116',17,NULL,NULL,'ياسر محمود إسماعيل','yasser@transport-co.eg','+20 116 789 0124','الإسكندرية، مصر - برج العرب','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 \\u0644\\u0644\\u0642\\u0648\\u0627\\u0626\\u0645 \\u0627\\u0644\\u0645\\u0627\\u0644\\u064a\\u0629\",\"quantity\":1,\"rate\":25000,\"amount\":25000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u062a\\u0642\\u0631\\u064a\\u0631 \\u0627\\u0644\\u0645\\u0631\\u0627\\u062c\\u0639\",\"quantity\":1,\"rate\":15000,\"amount\":15000},{\"description\":\"\\u0627\\u0633\\u062a\\u0634\\u0627\\u0631\\u0629 \\u0645\\u062d\\u0627\\u0633\\u0628\\u064a\\u0629\",\"quantity\":1,\"rate\":10000,\"amount\":10000}]',50000.00,15.00,7500.00,57500.00,'EGP','sent','2026-03-14',3,'2026-04-12',NULL,'فاتورة أتعاب خدمات محاسبية / مراجعة',NULL,1,'2026-03-18 07:49:57','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL);
/*!40000 ALTER TABLE `invoices` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `job_batches`
--

DROP TABLE IF EXISTS `job_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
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

--
-- Dumping data for table `job_batches`
--

LOCK TABLES `job_batches` WRITE;
/*!40000 ALTER TABLE `job_batches` DISABLE KEYS */;
/*!40000 ALTER TABLE `job_batches` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `jobs`
--

DROP TABLE IF EXISTS `jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL,
  `reserved_at` int(10) unsigned DEFAULT NULL,
  `available_at` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`),
  KEY `jobs_queue_reserved_at_index` (`queue`,`reserved_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `jobs`
--

LOCK TABLES `jobs` WRITE;
/*!40000 ALTER TABLE `jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `jobs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `journal_entries`
--

DROP TABLE IF EXISTS `journal_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `journal_entries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `entry_number` varchar(50) NOT NULL,
  `entry_date` date NOT NULL,
  `fiscal_period_id` bigint(20) unsigned DEFAULT NULL,
  `description` text NOT NULL,
  `narration` text DEFAULT NULL,
  `entry_type` enum('Manual','AutoSales','AutoPurchase','AutoPayroll','AutoExpense','AutoPayment','Adjustment','Closing') NOT NULL DEFAULT 'Manual',
  `status` enum('draft','posted') NOT NULL DEFAULT 'draft',
  `total_debit` decimal(15,2) NOT NULL DEFAULT 0.00,
  `total_credit` decimal(15,2) NOT NULL DEFAULT 0.00,
  `created_by` bigint(20) unsigned NOT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `posted_by` bigint(20) unsigned DEFAULT NULL,
  `posted_at` timestamp NULL DEFAULT NULL,
  `reference_type` varchar(255) DEFAULT NULL,
  `reference_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `journal_entries_entry_number_unique` (`entry_number`),
  KEY `journal_entries_created_by_foreign` (`created_by`),
  KEY `journal_entries_posted_by_foreign` (`posted_by`),
  KEY `journal_entries_status_entry_date_index` (`status`,`entry_date`),
  KEY `journal_entries_entry_number_index` (`entry_number`),
  KEY `journal_entries_fiscal_period_id_status_index` (`fiscal_period_id`,`status`),
  KEY `journal_entries_approved_by_foreign` (`approved_by`),
  KEY `journal_entries_entry_type_index` (`entry_type`),
  KEY `journal_entries_created_at_index` (`created_at`),
  KEY `journal_entries_entry_date_index` (`entry_date`),
  KEY `journal_entries_tenant_id_index` (`tenant_id`),
  KEY `journal_entries_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  CONSTRAINT `journal_entries_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `journal_entries_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `journal_entries_fiscal_period_id_foreign` FOREIGN KEY (`fiscal_period_id`) REFERENCES `fiscal_periods` (`id`),
  CONSTRAINT `journal_entries_posted_by_foreign` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`),
  CONSTRAINT `journal_entries_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `journal_entries`
--

LOCK TABLES `journal_entries` WRITE;
/*!40000 ALTER TABLE `journal_entries` DISABLE KEYS */;
INSERT INTO `journal_entries` VALUES (1,NULL,'JE-2026-001000','2026-03-16',NULL,'مبيعات نقدية','بيع بضائع نقداً للعميل أحمد محمد','Manual','posted',5000.00,5000.00,1,NULL,NULL,1,'2026-03-16 07:49:57',NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(2,NULL,'JE-2026-001001','2026-03-18',NULL,'دفع رواتب الموظفين','دفع رواتب شهر ديسمبر 2024','Manual','posted',15000.00,15000.00,1,NULL,NULL,1,'2026-03-18 07:49:57',NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(3,NULL,'JE-2026-001002','2026-03-21',NULL,'شراء بضائع بالآجل','شراء مواد خام من شركة النور التجارية','Manual','posted',8000.00,8000.00,1,NULL,NULL,1,'2026-03-21 07:49:57',NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(4,NULL,'JE-2026-001003','2026-03-23',NULL,'تكلفة البضاعة المباعة','تسجيل تكلفة البضائع المباعة','Manual','posted',3000.00,3000.00,1,NULL,NULL,1,'2026-03-23 07:49:57',NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(5,NULL,'JE-2026-001004','2026-03-25',NULL,'دفع للموردين','دفع جزء من المستحق لشركة النور التجارية','Manual','posted',5000.00,5000.00,1,NULL,NULL,1,'2026-03-25 07:49:57',NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57');
/*!40000 ALTER TABLE `journal_entries` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `journal_entry_lines`
--

DROP TABLE IF EXISTS `journal_entry_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `journal_entry_lines` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `journal_entry_id` bigint(20) unsigned NOT NULL,
  `account_id` bigint(20) unsigned NOT NULL,
  `description` text DEFAULT NULL,
  `debit_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `credit_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `line_order` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `journal_entry_lines_journal_entry_id_line_order_index` (`journal_entry_id`,`line_order`),
  KEY `journal_entry_lines_account_id_index` (`account_id`),
  KEY `journal_entry_lines_tenant_id_index` (`tenant_id`),
  CONSTRAINT `journal_entry_lines_account_id_foreign` FOREIGN KEY (`account_id`) REFERENCES `chart_of_accounts` (`id`),
  CONSTRAINT `journal_entry_lines_journal_entry_id_foreign` FOREIGN KEY (`journal_entry_id`) REFERENCES `journal_entries` (`id`) ON DELETE CASCADE,
  CONSTRAINT `journal_entry_lines_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `journal_entry_lines`
--

LOCK TABLES `journal_entry_lines` WRITE;
/*!40000 ALTER TABLE `journal_entry_lines` DISABLE KEYS */;
INSERT INTO `journal_entry_lines` VALUES (1,NULL,1,1,'استلام نقدية من مبيعات',5000.00,0.00,NULL,1,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(2,NULL,1,6,'إيراد مبيعات',0.00,5000.00,NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(3,NULL,2,7,'رواتب الموظفين',15000.00,0.00,NULL,1,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(4,NULL,2,1,'دفع نقدي للرواتب',0.00,15000.00,NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(5,NULL,3,1,'شراء مواد خام',8000.00,0.00,NULL,1,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(6,NULL,3,4,'مستحق للموردين',0.00,8000.00,NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(7,NULL,4,7,'تكلفة البضاعة المباعة',3000.00,0.00,NULL,1,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(8,NULL,4,1,'تخفيض المخزون',0.00,3000.00,NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(9,NULL,5,4,'تسديد للموردين',5000.00,0.00,NULL,1,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(10,NULL,5,1,'دفع نقدي',0.00,5000.00,NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57');
/*!40000 ALTER TABLE `journal_entry_lines` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kpi_measurements`
--

DROP TABLE IF EXISTS `kpi_measurements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `kpi_measurements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `kpi_id` bigint(20) unsigned NOT NULL,
  `kpi_period_id` bigint(20) unsigned DEFAULT NULL,
  `measured_value` decimal(15,2) NOT NULL,
  `measured_at` date NOT NULL,
  `calculation_method` enum('auto','manual') NOT NULL DEFAULT 'auto',
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `kpi_measurements_created_by_foreign` (`created_by`),
  KEY `kpi_measurements_kpi_id_index` (`kpi_id`),
  KEY `kpi_measurements_kpi_period_id_index` (`kpi_period_id`),
  KEY `kpi_measurements_measured_at_index` (`measured_at`),
  KEY `kpi_measurements_tenant_id_index` (`tenant_id`),
  CONSTRAINT `kpi_measurements_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `kpi_measurements_kpi_id_foreign` FOREIGN KEY (`kpi_id`) REFERENCES `kpis` (`id`) ON DELETE CASCADE,
  CONSTRAINT `kpi_measurements_kpi_period_id_foreign` FOREIGN KEY (`kpi_period_id`) REFERENCES `kpi_periods` (`id`) ON DELETE SET NULL,
  CONSTRAINT `kpi_measurements_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kpi_measurements`
--

LOCK TABLES `kpi_measurements` WRITE;
/*!40000 ALTER TABLE `kpi_measurements` DISABLE KEYS */;
INSERT INTO `kpi_measurements` VALUES (1,NULL,1,1,0.00,'2026-01-11','auto',NULL,1,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(2,NULL,1,2,100.00,'2026-02-11','auto',NULL,1,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(3,NULL,1,3,8.33,'2026-03-11','auto',NULL,1,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(4,NULL,3,NULL,82.00,'2026-03-26','manual','قياس يدوي',1,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(5,NULL,3,NULL,95.00,'2026-03-19','manual','قياس يدوي',1,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(6,NULL,3,NULL,100.00,'2026-03-12','manual','قياس يدوي',1,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(7,NULL,3,NULL,88.00,'2026-03-05','manual','قياس يدوي',1,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(8,NULL,3,NULL,91.00,'2026-02-26','manual','قياس يدوي',1,'2026-03-26 07:49:56','2026-03-26 07:49:56');
/*!40000 ALTER TABLE `kpi_measurements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kpi_periods`
--

DROP TABLE IF EXISTS `kpi_periods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `kpi_periods` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `kpi_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `period_type` enum('day','week','month','quarter','year','custom') NOT NULL DEFAULT 'month',
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `target_value` decimal(15,2) NOT NULL,
  `order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `kpi_periods_kpi_id_index` (`kpi_id`),
  KEY `kpi_periods_start_date_end_date_index` (`start_date`,`end_date`),
  KEY `kpi_periods_tenant_id_index` (`tenant_id`),
  CONSTRAINT `kpi_periods_kpi_id_foreign` FOREIGN KEY (`kpi_id`) REFERENCES `kpis` (`id`) ON DELETE CASCADE,
  CONSTRAINT `kpi_periods_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kpi_periods`
--

LOCK TABLES `kpi_periods` WRITE;
/*!40000 ALTER TABLE `kpi_periods` DISABLE KEYS */;
INSERT INTO `kpi_periods` VALUES (1,NULL,1,'يناير','month','2026-01-01','2026-01-31',90.00,0,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(2,NULL,1,'فبراير','month','2026-02-01','2026-02-28',90.00,1,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(3,NULL,1,'مارس','month','2026-03-01','2026-03-31',90.00,2,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(4,NULL,1,'أبريل','month','2026-04-01','2026-04-30',90.00,3,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(5,NULL,1,'مايو','month','2026-05-01','2026-05-31',90.00,4,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(6,NULL,1,'يونيو','month','2026-06-01','2026-06-30',90.00,5,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(7,NULL,1,'يوليو','month','2026-07-01','2026-07-31',90.00,6,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(8,NULL,1,'أغسطس','month','2026-08-01','2026-08-31',90.00,7,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(9,NULL,1,'سبتمبر','month','2026-09-01','2026-09-30',90.00,8,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(10,NULL,1,'أكتوبر','month','2026-10-01','2026-10-31',90.00,9,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(11,NULL,1,'نوفمبر','month','2026-11-01','2026-11-30',90.00,10,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(12,NULL,1,'ديسمبر','month','2026-12-01','2026-12-31',90.00,11,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(13,NULL,2,'ربع 1','quarter','2026-01-01','2026-03-31',150.00,0,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(14,NULL,2,'ربع 2','quarter','2026-04-01','2026-06-30',150.00,1,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(15,NULL,2,'ربع 3','quarter','2026-07-01','2026-09-30',150.00,2,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(16,NULL,2,'ربع 4','quarter','2026-10-01','2026-12-31',150.00,3,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(17,NULL,4,'يناير','month','2026-01-01','2026-01-31',85.00,0,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(18,NULL,4,'فبراير','month','2026-02-01','2026-02-28',85.00,1,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(19,NULL,4,'مارس','month','2026-03-01','2026-03-31',85.00,2,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(20,NULL,4,'أبريل','month','2026-04-01','2026-04-30',85.00,3,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(21,NULL,4,'مايو','month','2026-05-01','2026-05-31',85.00,4,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(22,NULL,4,'يونيو','month','2026-06-01','2026-06-30',85.00,5,'2026-03-26 07:49:56','2026-03-26 07:49:56');
/*!40000 ALTER TABLE `kpi_periods` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kpi_tasks`
--

DROP TABLE IF EXISTS `kpi_tasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `kpi_tasks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `kpi_id` bigint(20) unsigned NOT NULL,
  `task_id` bigint(20) unsigned DEFAULT NULL,
  `task_name` varchar(255) DEFAULT NULL,
  `is_completed` tinyint(1) NOT NULL DEFAULT 0,
  `completed_at` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `kpi_tasks_created_by_foreign` (`created_by`),
  KEY `kpi_tasks_kpi_id_index` (`kpi_id`),
  KEY `kpi_tasks_task_id_index` (`task_id`),
  KEY `kpi_tasks_is_completed_index` (`is_completed`),
  KEY `kpi_tasks_tenant_id_index` (`tenant_id`),
  CONSTRAINT `kpi_tasks_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `kpi_tasks_kpi_id_foreign` FOREIGN KEY (`kpi_id`) REFERENCES `kpis` (`id`) ON DELETE CASCADE,
  CONSTRAINT `kpi_tasks_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `kpi_tasks_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kpi_tasks`
--

LOCK TABLES `kpi_tasks` WRITE;
/*!40000 ALTER TABLE `kpi_tasks` DISABLE KEYS */;
INSERT INTO `kpi_tasks` VALUES (1,NULL,3,NULL,'إعداد تقرير شهري',1,'2026-03-21',NULL,1,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(2,NULL,3,NULL,'مراجعة الأداء',1,'2026-03-20',NULL,1,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(3,NULL,3,NULL,'تحليل البيانات',0,NULL,NULL,1,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(4,NULL,3,NULL,'تقديم عرض تقديمي',0,NULL,NULL,1,'2026-03-26 07:49:56','2026-03-26 07:49:56');
/*!40000 ALTER TABLE `kpi_tasks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kpis`
--

DROP TABLE IF EXISTS `kpis`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `kpis` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `department_id` bigint(20) unsigned DEFAULT NULL,
  `calculation_type` enum('dynamic','manual') NOT NULL DEFAULT 'dynamic',
  `calculation_rule` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`calculation_rule`)),
  `target_value` decimal(15,2) NOT NULL,
  `unit` varchar(255) NOT NULL DEFAULT 'percentage',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `kpis_created_by_foreign` (`created_by`),
  KEY `kpis_department_id_index` (`department_id`),
  KEY `kpis_is_active_index` (`is_active`),
  KEY `kpis_tenant_id_index` (`tenant_id`),
  CONSTRAINT `kpis_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `kpis_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `kpis_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kpis`
--

LOCK TABLES `kpis` WRITE;
/*!40000 ALTER TABLE `kpis` DISABLE KEYS */;
INSERT INTO `kpis` VALUES (1,NULL,'نسبة إتمام المهام','نسبة المهام المكتملة من إجمالي المهام (ملفات مراجعة، إقرارات، قوائم)',1,'dynamic','{\"type\":\"task_completion_percentage\",\"status_filter\":[\"todo\",\"in_progress\",\"review\",\"completed\"]}',90.00,'percentage',1,1,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(2,NULL,'عدد المهام المكتملة','إجمالي عدد المهام المكتملة شهرياً',2,'dynamic','{\"type\":\"task_count\",\"status_filter\":[\"completed\"]}',50.00,'number',1,1,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(3,NULL,'مؤشر أداء مخصص','مؤشر يدوي يمكن تعديله يدوياً',3,'manual',NULL,100.00,'number',1,1,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(4,NULL,'نسبة إتمام المهام - قسم المراجعة','نسبة المهام المكتملة لإدارة قسم المراجعة',2,'dynamic','{\"type\":\"task_completion_percentage\",\"status_filter\":[\"todo\",\"in_progress\",\"review\",\"completed\"]}',85.00,'percentage',1,1,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL);
/*!40000 ALTER TABLE `kpis` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `landing_contacts`
--

DROP TABLE IF EXISTS `landing_contacts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `landing_contacts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `message` text NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `landing_contacts`
--

LOCK TABLES `landing_contacts` WRITE;
/*!40000 ALTER TABLE `landing_contacts` DISABLE KEYS */;
/*!40000 ALTER TABLE `landing_contacts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `landing_trust_settings`
--

DROP TABLE IF EXISTS `landing_trust_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `landing_trust_settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `heading` varchar(500) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `landing_trust_settings`
--

LOCK TABLES `landing_trust_settings` WRITE;
/*!40000 ALTER TABLE `landing_trust_settings` DISABLE KEYS */;
INSERT INTO `landing_trust_settings` VALUES (1,'يثق بنا شركات ومؤسسات رائدة','2026-03-26 07:49:54','2026-03-26 07:49:54');
/*!40000 ALTER TABLE `landing_trust_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `landing_trusted_partners`
--

DROP TABLE IF EXISTS `landing_trusted_partners`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `landing_trusted_partners` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `show_name` tinyint(1) NOT NULL DEFAULT 1,
  `icon` varchar(80) NOT NULL DEFAULT 'tabler-building',
  `logo_path` varchar(255) DEFAULT NULL,
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `landing_trusted_partners`
--

LOCK TABLES `landing_trusted_partners` WRITE;
/*!40000 ALTER TABLE `landing_trusted_partners` DISABLE KEYS */;
INSERT INTO `landing_trusted_partners` VALUES (1,'شركة 1',1,'tabler-building-skyscraper',NULL,0,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(2,'شركة 2',1,'tabler-building-store',NULL,1,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(3,'شركة 3',1,'tabler-building-factory',NULL,2,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(4,'شركة 4',1,'tabler-building-warehouse',NULL,3,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(5,'شركة 5',1,'tabler-building-bank',NULL,4,1,'2026-03-26 07:49:54','2026-03-26 07:49:54');
/*!40000 ALTER TABLE `landing_trusted_partners` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `leave_balances`
--

DROP TABLE IF EXISTS `leave_balances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `leave_balances` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `leave_type_id` bigint(20) unsigned NOT NULL,
  `year` int(11) NOT NULL,
  `total_allocated` int(11) NOT NULL DEFAULT 0,
  `used` int(11) NOT NULL DEFAULT 0,
  `remaining` int(11) NOT NULL DEFAULT 0,
  `carried_forward` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `leave_balances_user_id_leave_type_id_year_unique` (`user_id`,`leave_type_id`,`year`),
  KEY `leave_balances_leave_type_id_foreign` (`leave_type_id`),
  KEY `leave_balances_user_id_year_index` (`user_id`,`year`),
  KEY `leave_balances_tenant_id_index` (`tenant_id`),
  CONSTRAINT `leave_balances_leave_type_id_foreign` FOREIGN KEY (`leave_type_id`) REFERENCES `leave_types` (`id`) ON DELETE CASCADE,
  CONSTRAINT `leave_balances_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `leave_balances_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `leave_balances`
--

LOCK TABLES `leave_balances` WRITE;
/*!40000 ALTER TABLE `leave_balances` DISABLE KEYS */;
/*!40000 ALTER TABLE `leave_balances` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `leave_types`
--

DROP TABLE IF EXISTS `leave_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `leave_types` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `name_ar` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `max_days_per_year` int(11) NOT NULL DEFAULT 0,
  `is_paid` tinyint(1) NOT NULL DEFAULT 1,
  `requires_approval` tinyint(1) NOT NULL DEFAULT 1,
  `is_carry_forward` tinyint(1) NOT NULL DEFAULT 0,
  `color` varchar(255) NOT NULL DEFAULT '#10B981',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `leave_types_tenant_id_index` (`tenant_id`),
  CONSTRAINT `leave_types_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `leave_types`
--

LOCK TABLES `leave_types` WRITE;
/*!40000 ALTER TABLE `leave_types` DISABLE KEYS */;
INSERT INTO `leave_types` VALUES (1,NULL,'Annual Leave','إجازة سنوية','إجازة سنوية مدفوعة',21,1,1,1,'#7367F0',1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(2,NULL,'Sick Leave','إجازة مرضية','إجازة مرضية',30,1,1,0,'#EA5455',1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(3,NULL,'Emergency Leave','إجازة طارئة','إجازة طارئة',5,0,1,0,'#FF9F43',1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(4,NULL,'Maternity Leave','إجازة أمومة','إجازة أمومة',90,1,1,0,'#00CFE8',1,'2026-03-26 07:49:54','2026-03-26 07:49:54');
/*!40000 ALTER TABLE `leave_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `leaves`
--

DROP TABLE IF EXISTS `leaves`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `leaves` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `leave_type_id` bigint(20) unsigned NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `total_days` int(11) NOT NULL,
  `reason` text DEFAULT NULL,
  `attachment` varchar(255) DEFAULT NULL,
  `status` varchar(255) NOT NULL DEFAULT 'pending',
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `admin_notes` text DEFAULT NULL,
  `is_paid` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `leaves_leave_type_id_foreign` (`leave_type_id`),
  KEY `leaves_approved_by_foreign` (`approved_by`),
  KEY `leaves_user_id_status_index` (`user_id`,`status`),
  KEY `leaves_start_date_end_date_index` (`start_date`,`end_date`),
  KEY `leaves_start_date_index` (`start_date`),
  KEY `leaves_status_index` (`status`),
  KEY `leaves_tenant_id_index` (`tenant_id`),
  CONSTRAINT `leaves_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `leaves_leave_type_id_foreign` FOREIGN KEY (`leave_type_id`) REFERENCES `leave_types` (`id`) ON DELETE CASCADE,
  CONSTRAINT `leaves_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `leaves_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `leaves`
--

LOCK TABLES `leaves` WRITE;
/*!40000 ALTER TABLE `leaves` DISABLE KEYS */;
/*!40000 ALTER TABLE `leaves` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `migrations`
--

DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=201 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `migrations`
--

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'0001_01_01_000000_create_users_table',1),(2,'0001_01_01_000001_create_cache_table',1),(3,'0001_01_01_000002_create_jobs_table',1),(4,'2024_01_22_000001_create_short_leave_requests_table',1),(5,'2024_01_22_000002_create_salary_advance_requests_table',1),(6,'2024_01_22_000003_create_request_approvals_table',1),(7,'2025_01_15_000001_create_currencies_table',1),(8,'2025_01_15_000006_create_inventory_items_table',1),(9,'2025_01_15_000007_create_inventory_transactions_table',1),(10,'2025_12_05_032426_create_qr_codes_table',1),(11,'2025_12_05_051950_create_calendar_events_table',1),(12,'2025_12_05_061620_create_expenses_table',1),(13,'2025_12_05_061622_create_bank_accounts_table',1),(14,'2025_12_06_023656_add_quantity_to_inventory_items_table',1),(15,'2025_12_06_023657_create_assets_table',1),(16,'2025_12_22_230645_create_chart_of_accounts_table',1),(17,'2025_12_22_230651_create_journal_entries_table',1),(18,'2025_12_22_230657_create_journal_entry_lines_table',1),(19,'2025_12_22_235525_create_petty_cashes_table',1),(20,'2026_01_03_192000_fix_inventory_items_image_column',1),(21,'2026_01_14_013429_change_inventory_items_image_column_to_string',1),(22,'2026_01_17_040620_create_personal_access_tokens_table',1),(23,'2026_01_18_001059_add_two_factor_columns_to_users_table',1),(24,'2026_01_18_085225_create_roles_table',1),(25,'2026_01_18_085228_create_permissions_table',1),(26,'2026_01_18_085231_create_role_permission_table',1),(27,'2026_01_18_085233_create_user_role_table',1),(28,'2026_01_18_101142_create_clients_table',1),(29,'2026_01_18_101143_create_client_documents_table',1),(30,'2026_01_18_101200_create_tickets_table',1),(31,'2026_01_18_101201_create_invoices_table',1),(32,'2026_01_18_101202_create_payments_table',1),(33,'2026_01_18_101203_create_credit_notes_table',1),(34,'2026_01_18_102813_create_projects_table',1),(35,'2026_01_18_102814_create_tasks_table',1),(36,'2026_01_18_102815_create_tags_table',1),(37,'2026_01_18_102817_create_project_user_table',1),(38,'2026_01_18_102818_create_task_subtasks_table',1),(39,'2026_01_18_102819_create_task_attachments_table',1),(40,'2026_01_18_102819_create_task_comments_table',1),(41,'2026_01_18_102820_create_task_dependencies_table',1),(42,'2026_01_18_102820_create_task_tag_table',1),(43,'2026_01_18_102821_create_task_activities_table',1),(44,'2026_01_18_102822_create_contracts_table',1),(45,'2026_01_18_102822_create_roadmaps_table',1),(46,'2026_01_18_102822_create_timesheets_table',1),(47,'2026_01_18_102823_create_roadmap_milestones_table',1),(48,'2026_01_18_105103_add_hr_fields_to_users_table',1),(49,'2026_01_18_105103_create_departments_table',1),(50,'2026_01_18_105104_create_designations_table',1),(51,'2026_01_18_105104_create_shifts_table',1),(52,'2026_01_18_105105_create_employee_shifts_table',1),(53,'2026_01_18_105106_create_leave_types_table',1),(54,'2026_01_18_105107_create_leaves_table',1),(55,'2026_01_18_105108_create_leave_balances_table',1),(56,'2026_01_18_105109_create_attendance_table',1),(57,'2026_01_18_105110_create_attendance_requests_table',1),(58,'2026_01_18_105111_create_permission_requests_table',1),(59,'2026_01_18_105112_create_award_types_table',1),(60,'2026_01_18_105113_create_appreciations_table',1),(61,'2026_01_18_105114_create_employee_performance_table',1),(62,'2026_01_18_105115_create_salaries_table',1),(63,'2026_01_20_050218_create_fiscal_periods_table',1),(64,'2026_01_20_050219_create_account_balances_table',1),(65,'2026_01_20_050221_create_reconciliations_table',1),(66,'2026_01_20_050222_create_audit_logs_table',1),(67,'2026_01_20_050244_add_fiscal_period_to_journal_entries_table',1),(68,'2026_01_20_050246_add_fiscal_period_to_invoices_table',1),(69,'2026_01_20_050247_add_normal_balance_to_chart_of_accounts_table',1),(70,'2026_01_20_050248_add_fiscal_period_to_expenses_table',1),(71,'2026_01_20_050250_add_fiscal_period_to_payments_table',1),(72,'2026_01_20_050251_add_entry_type_and_approved_by_to_journal_entries_table',1),(73,'2026_01_20_051458_add_fiscal_period_to_salaries_table',1),(74,'2026_01_20_062109_add_project_account_department_to_expenses_table',1),(75,'2026_01_20_073325_add_bank_account_to_payments_and_expenses_table',1),(76,'2026_01_20_074803_add_contract_and_project_to_invoices_table',1),(77,'2026_01_20_080000_add_account_id_to_bank_accounts_table',1),(78,'2026_01_22_015547_add_termination_date_to_users_table',1),(79,'2026_01_22_015831_add_unique_constraint_to_employee_code',1),(80,'2026_01_22_114537_add_depreciation_rate_to_inventory_items_table',1),(81,'2026_01_24_121334_create_roadmap_phases_table',1),(82,'2026_01_24_121340_create_roadmap_tasks_table',1),(83,'2026_01_24_121342_create_roadmap_task_assignees_table',1),(84,'2026_01_24_121343_add_type_to_roadmaps_table',1),(85,'2026_01_24_124033_update_assets_table_add_status_and_location',1),(86,'2026_01_24_125351_create_kpis_table',1),(87,'2026_01_24_125353_create_kpi_periods_table',1),(88,'2026_01_24_125354_create_kpi_measurements_table',1),(89,'2026_01_24_125355_create_kpi_tasks_table',1),(90,'2026_01_24_130936_add_breakdown_to_salaries_table',1),(91,'2026_01_24_133533_create_vehicles_table',1),(92,'2026_01_24_133534_create_trips_table',1),(93,'2026_01_24_133535_create_trip_sections_table',1),(94,'2026_01_24_133537_create_trip_section_fields_table',1),(95,'2026_01_24_150000_create_branches_table',1),(96,'2026_01_24_150100_create_custodies_table',1),(97,'2026_01_24_150200_create_custody_expenses_table',1),(98,'2026_01_24_150300_create_custody_documents_table',1),(99,'2026_01_24_150400_add_branch_id_to_users_table',1),(100,'2026_01_27_100000_add_view_count_and_is_completed_to_task_attachments_table',1),(101,'2026_01_27_100001_create_contract_attachments_table',1),(102,'2026_01_27_120000_add_title_and_location_link_to_contracts_table',1),(103,'2026_01_27_140000_add_progress_and_delay_to_timesheets_table',1),(104,'2026_01_27_160000_create_invoice_attachments_table',1),(105,'2026_01_27_180000_add_type_to_custody_expenses_table',1),(106,'2026_01_27_180001_add_invoice_id_to_custodies_table',1),(107,'2026_01_27_180002_add_consumed_budget_to_projects_table',1),(108,'2026_01_28_100000_create_client_files_table',1),(109,'2026_01_28_100001_create_settlement_entries_table',1),(110,'2026_01_28_120000_create_client_activities_table',1),(111,'2026_02_05_100000_create_project_attachments_table',1),(112,'2026_02_05_110000_create_task_subtask_attachments_table',1),(113,'2026_02_09_085447_add_cancelled_at_to_leaves_table',1),(114,'2026_02_12_120000_create_custody_project_table',1),(115,'2026_02_12_120001_add_company_fields_to_custodies_table',1),(116,'2026_02_12_120002_add_billable_to_custody_expenses_table',1),(117,'2026_02_12_120055_remove_task_permissions_from_client_role',1),(118,'2026_03_10_120000_add_performance_indexes_for_audit',1),(119,'2026_03_10_140000_add_rbac_and_list_performance_indexes',1),(120,'2026_03_12_210141_create_notifications_table',1),(121,'2026_03_12_220000_ensure_notifications_table',1),(122,'2026_03_14_120000_add_chat_fields_to_task_comments',1),(123,'2026_03_14_120001_create_task_comment_attachments_table',1),(124,'2026_03_14_150000_create_attendance_logs_table',1),(125,'2026_03_14_150001_add_lat_lng_to_attendances_table',1),(126,'2026_03_14_150002_backfill_attendance_logs_from_attendances',1),(127,'2026_03_15_100000_create_user_permission_overrides_table',1),(128,'2026_03_16_100000_add_given_at_renewed_at_to_custodies_table',1),(129,'2026_03_16_100000_create_estimates_table',1),(130,'2026_03_16_100001_add_expense_category_to_custody_expenses_table',1),(131,'2026_03_16_110000_create_proposals_table',1),(132,'2026_03_16_120000_add_party_and_upload_only_to_contracts',1),(133,'2026_03_16_120000_create_custody_renewals_table',1),(134,'2026_03_16_120000_create_government_invoices_table',1),(135,'2026_03_16_120001_add_project_id_to_custody_expenses_table',1),(136,'2026_03_16_120002_add_assigned_approver_id_to_custodies_table',1),(137,'2026_03_16_140000_create_payroll_schema_table',1),(138,'2026_03_16_180000_add_performance_indexes_reports_ledger',1),(139,'2026_03_17_100000_add_performance_indexes_clients_notifications',1),(140,'2026_03_17_120000_add_contracts_client_id_index',1),(141,'2026_03_18_100000_create_ai_brain_alerts_table',1),(142,'2026_03_18_100000_create_autonomous_system_tables',1),(143,'2026_03_18_100000_create_erp_brain_tables',1),(144,'2026_03_18_100001_add_enterprise_performance_indexes',1),(145,'2026_03_18_120000_create_observability_tables',1),(146,'2026_03_19_100000_add_load_performance_indexes',1),(147,'2026_03_19_100000_create_landing_contacts_table',1),(148,'2026_03_19_120000_add_timesheets_and_list_performance_indexes',1),(149,'2026_03_20_100000_create_tenants_table',1),(150,'2026_03_20_100001_add_tenant_id_to_all_tables',1),(151,'2026_03_20_100002_seed_default_tenant_and_assign_tenant_id',1),(152,'2026_03_20_120000_create_project_chat_tables',1),(153,'2026_03_20_140000_add_notify_project_chat_to_users_table',1),(154,'2026_03_20_160000_add_notification_preferences_to_users_table',1),(155,'2026_03_20_180000_create_ux_product_events_table',1),(156,'2026_03_20_180100_add_ux_onboarding_completed_at_to_users_table',1),(157,'2026_03_20_200000_add_created_at_index_to_audit_logs_table',1),(158,'2026_03_21_100000_create_site_contact_infos_table',1),(159,'2026_03_21_100000_create_user_security_events_table',1),(160,'2026_03_21_100001_create_site_services_table',1),(161,'2026_03_21_120000_add_journal_entries_status_entry_date_index',1),(162,'2026_03_21_120000_make_landing_contacts_email_nullable',1),(163,'2026_03_21_140000_create_landing_trust_tables',1),(164,'2026_03_21_160000_add_follow_up_at_to_clients_table',1),(165,'2026_03_21_160000_rename_hr_kpis_permission_slugs_to_kpis_module',1),(166,'2026_03_21_180000_add_renewal_and_calendar_link_to_client_documents',1),(167,'2026_03_21_200000_add_sort_order_to_clients_table',1),(168,'2026_03_21_200000_create_price_quotes_table',1),(169,'2026_03_22_100000_create_warehouses_table',1),(170,'2026_03_22_100001_add_warehouse_id_to_inventory_items_table',1),(171,'2026_03_22_100002_create_stock_movements_table',1),(172,'2026_03_22_100003_create_damage_records_table',1),(173,'2026_03_22_120000_add_tenant_created_index_to_ux_product_events_table',1),(174,'2026_03_22_140000_add_notifications_notifiable_created_index',1),(175,'2026_03_22_160000_custodies_employee_only_drop_client_project_links',1),(176,'2026_03_23_100000_add_dashboard_and_invoice_performance_indexes',1),(177,'2026_03_23_160000_add_logo_path_to_landing_trusted_partners_table',1),(178,'2026_03_23_170000_backfill_null_tenant_id_on_custodies_table',1),(179,'2026_03_23_180000_create_user_sessions_table',1),(180,'2026_03_23_200000_add_branches_listing_index',1),(181,'2026_03_23_200000_add_tenant_created_at_list_indexes',1),(182,'2026_03_23_210000_add_projects_tasks_branches_tenant_created_at_indexes',1),(183,'2026_03_23_220000_add_status_created_at_listing_indexes',1),(184,'2026_03_23_220000_add_users_tenant_created_at_list_index',1),(185,'2026_03_23_230000_add_invoices_expenses_tenant_created_at_indexes',1),(186,'2026_03_23_240000_add_payments_estimates_tenant_created_at_indexes',1),(187,'2026_03_23_250000_add_credit_notes_proposals_tenant_created_at_indexes',1),(188,'2026_03_24_030000_add_custodies_tenant_created_at_index',1),(189,'2026_03_24_120000_add_stock_movements_journal_entries_tenant_created_at_indexes',1),(190,'2026_03_24_140000_add_custody_expenses_documents_tenant_created_at_indexes',1),(191,'2026_03_24_154336_create_push_subscriptions_table',1),(192,'2026_03_24_160000_payroll_schema_templates_and_user_payroll_link',1),(193,'2026_03_24_200000_add_portal_password_recoverable_to_users_table',1),(194,'2026_03_24_200000_add_project_renewal_fields_to_projects_table',1),(195,'2026_03_24_210000_add_show_name_to_landing_trusted_partners_table',1),(196,'2026_03_24_220000_add_jobs_and_sessions_performance_indexes',1),(197,'2026_03_24_220000_add_late_flexibility_to_payroll_schema_table',1),(198,'2026_03_24_230000_add_settlement_fields_to_clients_table',1),(199,'2026_03_25_070000_add_must_change_password_to_users_table',1),(200,'2026_03_25_090000_create_forgot_password_requests_table',1);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notifications` (
  `id` char(36) NOT NULL,
  `type` varchar(255) NOT NULL,
  `notifiable_type` varchar(255) NOT NULL,
  `notifiable_id` bigint(20) unsigned NOT NULL,
  `data` text NOT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notifications_notifiable_type_notifiable_id_index` (`notifiable_type`,`notifiable_id`),
  KEY `notifications_read_at_index` (`read_at`),
  KEY `notifications_notifiable_created_at_index` (`notifiable_type`,`notifiable_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `observability_error_logs`
--

DROP TABLE IF EXISTS `observability_error_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `observability_error_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `error_type` varchar(128) NOT NULL,
  `severity` varchar(32) NOT NULL DEFAULT 'error',
  `message` text NOT NULL,
  `stack_trace` text DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `route` varchar(512) DEFAULT NULL,
  `method` varchar(16) DEFAULT NULL,
  `request_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`request_data`)),
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(512) DEFAULT NULL,
  `resolved` tinyint(1) NOT NULL DEFAULT 0,
  `resolved_at` timestamp NULL DEFAULT NULL,
  `resolved_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `observability_error_logs_error_type_index` (`error_type`),
  KEY `observability_error_logs_severity_index` (`severity`),
  KEY `observability_error_logs_user_id_index` (`user_id`),
  KEY `observability_error_logs_route_index` (`route`),
  KEY `observability_error_logs_resolved_index` (`resolved`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `observability_error_logs`
--

LOCK TABLES `observability_error_logs` WRITE;
/*!40000 ALTER TABLE `observability_error_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `observability_error_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `observability_metrics_snapshots`
--

DROP TABLE IF EXISTS `observability_metrics_snapshots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `observability_metrics_snapshots` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `metric_key` varchar(128) NOT NULL,
  `value` decimal(18,4) NOT NULL,
  `unit` varchar(32) DEFAULT NULL,
  `tags` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`tags`)),
  `measured_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `observability_metrics_snapshots_metric_key_index` (`metric_key`),
  KEY `observability_metrics_snapshots_measured_at_index` (`measured_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `observability_metrics_snapshots`
--

LOCK TABLES `observability_metrics_snapshots` WRITE;
/*!40000 ALTER TABLE `observability_metrics_snapshots` DISABLE KEYS */;
/*!40000 ALTER TABLE `observability_metrics_snapshots` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `observability_system_alerts`
--

DROP TABLE IF EXISTS `observability_system_alerts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `observability_system_alerts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(64) NOT NULL,
  `severity` varchar(32) NOT NULL DEFAULT 'warning',
  `title` varchar(255) NOT NULL,
  `message` text DEFAULT NULL,
  `context` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`context`)),
  `acknowledged` tinyint(1) NOT NULL DEFAULT 0,
  `acknowledged_at` timestamp NULL DEFAULT NULL,
  `acknowledged_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `observability_system_alerts_type_index` (`type`),
  KEY `observability_system_alerts_severity_index` (`severity`),
  KEY `observability_system_alerts_acknowledged_index` (`acknowledged`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `observability_system_alerts`
--

LOCK TABLES `observability_system_alerts` WRITE;
/*!40000 ALTER TABLE `observability_system_alerts` DISABLE KEYS */;
/*!40000 ALTER TABLE `observability_system_alerts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `password_reset_tokens`
--

DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `password_reset_tokens`
--

LOCK TABLES `password_reset_tokens` WRITE;
/*!40000 ALTER TABLE `password_reset_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `password_reset_tokens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payments`
--

DROP TABLE IF EXISTS `payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `payments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `payment_number` varchar(255) DEFAULT NULL,
  `invoice_id` bigint(20) unsigned DEFAULT NULL,
  `client_id` bigint(20) unsigned DEFAULT NULL,
  `client_name` varchar(255) NOT NULL,
  `invoice_number` varchar(255) DEFAULT NULL,
  `amount` decimal(15,2) NOT NULL,
  `currency` varchar(3) NOT NULL DEFAULT 'EGP',
  `payment_method` enum('cash','bank_transfer','credit_card','cheque','online','other') NOT NULL DEFAULT 'bank_transfer',
  `bank_account_id` bigint(20) unsigned DEFAULT NULL,
  `status` enum('pending','processing','completed','failed','cancelled','refunded') NOT NULL DEFAULT 'pending',
  `payment_date` date NOT NULL,
  `fiscal_period_id` bigint(20) unsigned DEFAULT NULL,
  `reference_number` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `processed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `payments_payment_number_unique` (`payment_number`),
  KEY `payments_created_by_foreign` (`created_by`),
  KEY `payments_client_id_status_index` (`client_id`,`status`),
  KEY `payments_invoice_id_status_index` (`invoice_id`,`status`),
  KEY `payments_payment_date_index` (`payment_date`),
  KEY `payments_fiscal_period_id_status_index` (`fiscal_period_id`,`status`),
  KEY `payments_bank_account_id_status_index` (`bank_account_id`,`status`),
  KEY `payments_payment_method_status_index` (`payment_method`,`status`),
  KEY `payments_fiscal_period_id_index` (`fiscal_period_id`),
  KEY `payments_tenant_id_index` (`tenant_id`),
  KEY `payments_status_payment_date_index` (`status`,`payment_date`),
  KEY `payments_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  CONSTRAINT `payments_bank_account_id_foreign` FOREIGN KEY (`bank_account_id`) REFERENCES `bank_accounts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_fiscal_period_id_foreign` FOREIGN KEY (`fiscal_period_id`) REFERENCES `fiscal_periods` (`id`),
  CONSTRAINT `payments_invoice_id_foreign` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `payments_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payments`
--

LOCK TABLES `payments` WRITE;
/*!40000 ALTER TABLE `payments` DISABLE KEYS */;
INSERT INTO `payments` VALUES (1,NULL,NULL,3,3,'محمد خالد حسن',NULL,46000.00,'EGP','online',NULL,'completed','2026-01-13',NULL,'PAY-2026-0003',NULL,'دفعة للفاتورة رقم INV-2026-0102',1,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(2,NULL,NULL,8,8,'هالة إبراهيم فؤاد',NULL,75900.00,'EGP','online',NULL,'completed','2026-02-11',NULL,'PAY-2026-0008',NULL,'دفعة للفاتورة رقم INV-2026-0107',1,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(3,NULL,NULL,13,13,'وليد ناصر محمد',NULL,57500.00,'EGP','bank_transfer',NULL,'completed','2026-02-28',NULL,'PAY-2026-0013',NULL,'دفعة للفاتورة رقم INV-2026-0112',1,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(4,NULL,NULL,NULL,1,'أحمد محمد علي',NULL,18929.00,'EGP','online',NULL,'pending','2026-02-12',NULL,'PAY-2026-2793',NULL,'دفعة مستقلة من العميل',1,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(5,NULL,NULL,NULL,2,'سارة أحمد إبراهيم',NULL,29568.00,'EGP','credit_card',NULL,'pending','2026-02-21',NULL,'PAY-2026-2537',NULL,'دفعة مستقلة من العميل',1,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(6,NULL,NULL,NULL,3,'محمد خالد حسن',NULL,25809.00,'EGP','credit_card',NULL,'processing','2026-03-17',NULL,'PAY-2026-2602',NULL,'دفعة مستقلة من العميل',1,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(7,NULL,NULL,NULL,4,'فاطمة محمود سعيد',NULL,23681.00,'EGP','cheque',NULL,'completed','2026-02-17',NULL,'PAY-2026-2490',NULL,'دفعة مستقلة من العميل',1,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(8,NULL,NULL,NULL,5,'يوسف علي محمود',NULL,40948.00,'EGP','cash',NULL,'processing','2026-02-09',NULL,'PAY-2026-2018',NULL,'دفعة مستقلة من العميل',1,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL);
/*!40000 ALTER TABLE `payments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `payroll_schema`
--

DROP TABLE IF EXISTS `payroll_schema`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `payroll_schema` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL DEFAULT 'Default',
  `name_ar` varchar(255) DEFAULT NULL,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `late_deduction_type` varchar(20) NOT NULL DEFAULT 'per_occurrence',
  `late_deduction_value` decimal(10,2) NOT NULL DEFAULT 10.00,
  `late_grace_minutes` int(10) unsigned NOT NULL DEFAULT 0,
  `late_strict_mode` tinyint(1) NOT NULL DEFAULT 0,
  `transport_allowance_default` decimal(10,2) NOT NULL DEFAULT 0.00,
  `misconduct_deduction_default` decimal(10,2) NOT NULL DEFAULT 0.00,
  `leave_deduction_daily_ratio` decimal(8,4) NOT NULL DEFAULT 0.0333,
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `bonus_default` decimal(10,2) NOT NULL DEFAULT 0.00,
  `incentive_items` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`incentive_items`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `payroll_schema_tenant_id_index` (`tenant_id`),
  CONSTRAINT `payroll_schema_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `payroll_schema`
--

LOCK TABLES `payroll_schema` WRITE;
/*!40000 ALTER TABLE `payroll_schema` DISABLE KEYS */;
INSERT INTO `payroll_schema` VALUES (1,'Default','قالب افتراضي',1,'per_occurrence',10.00,0,0,0.00,0.00,0.0333,1,0.00,NULL,'2026-03-26 07:43:36','2026-03-26 07:43:55');
/*!40000 ALTER TABLE `payroll_schema` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `permission_requests`
--

DROP TABLE IF EXISTS `permission_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `permission_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `type` varchar(255) NOT NULL DEFAULT 'leave',
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `status` varchar(255) NOT NULL DEFAULT 'pending',
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `admin_notes` text DEFAULT NULL,
  `attachment` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `permission_requests_approved_by_foreign` (`approved_by`),
  KEY `permission_requests_user_id_status_index` (`user_id`,`status`),
  KEY `permission_requests_start_date_end_date_index` (`start_date`,`end_date`),
  KEY `permission_requests_tenant_id_index` (`tenant_id`),
  CONSTRAINT `permission_requests_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `permission_requests_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `permission_requests_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `permission_requests`
--

LOCK TABLES `permission_requests` WRITE;
/*!40000 ALTER TABLE `permission_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `permission_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `permissions`
--

DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `permissions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `name_ar` varchar(255) DEFAULT NULL,
  `slug` varchar(255) NOT NULL,
  `module` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `description_ar` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_slug_unique` (`slug`),
  KEY `permissions_slug_index` (`slug`),
  KEY `permissions_module_index` (`module`),
  KEY `permissions_is_active_index` (`is_active`),
  KEY `permissions_tenant_id_index` (`tenant_id`),
  CONSTRAINT `permissions_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=244 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `permissions`
--

LOCK TABLES `permissions` WRITE;
/*!40000 ALTER TABLE `permissions` DISABLE KEYS */;
INSERT INTO `permissions` VALUES (1,1,'Create Clients','إنشاء عملاء','clients.create','clients','Permission to create in clients module','صلاحية إنشاء عملاء في وحدة clients',1,'2026-03-26 07:43:22','2026-03-26 07:43:22',NULL),(2,1,'View Clients','عرض العملاء','clients.view','clients','Permission to view in clients module','صلاحية عرض العملاء في وحدة clients',1,'2026-03-26 07:43:22','2026-03-26 07:43:22',NULL),(3,1,'Edit Clients','تعديل العملاء','clients.edit','clients','Permission to edit in clients module','صلاحية تعديل العملاء في وحدة clients',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(4,1,'Delete Clients','حذف العملاء','clients.delete','clients','Permission to delete in clients module','صلاحية حذف العملاء في وحدة clients',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(5,1,'Export Clients','تصدير العملاء','clients.export','clients','Permission to export in clients module','صلاحية تصدير العملاء في وحدة clients',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(6,1,'View/copy client portal login','عرض ونسخ بيانات دخول بوابة العميل','clients.copy_portal_credentials','clients','Permission to copy_portal_credentials in clients module','صلاحية عرض ونسخ بيانات دخول بوابة العميل في وحدة clients',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(7,1,'Create Projects','إنشاء ملفات','work.projects.create','work','Permission to projects.create in work module','صلاحية إنشاء ملفات في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(8,1,'Optional project honorarium','إنشاء ملف دون إلزام بتحديد الأتعاب','work.projects.optional_honorarium','work','Permission to projects.optional_honorarium in work module','صلاحية إنشاء ملف دون إلزام بتحديد الأتعاب في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(9,1,'View Projects','عرض الملفات','work.projects.view','work','Permission to projects.view in work module','صلاحية عرض الملفات في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(10,1,'Edit Projects','تعديل الملفات','work.projects.edit','work','Permission to projects.edit in work module','صلاحية تعديل الملفات في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(11,1,'Delete Projects','حذف الملفات','work.projects.delete','work','Permission to projects.delete in work module','صلاحية حذف الملفات في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(12,1,'Export Projects','تصدير الملفات','work.projects.export','work','Permission to projects.export in work module','صلاحية تصدير الملفات في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(13,1,'Create Tasks','إنشاء مهام','work.tasks.create','work','Permission to tasks.create in work module','صلاحية إنشاء مهام في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(14,1,'View Tasks','عرض المهام','work.tasks.view','work','Permission to tasks.view in work module','صلاحية عرض المهام في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(15,1,'Edit Tasks','تعديل المهام','work.tasks.edit','work','Permission to tasks.edit in work module','صلاحية تعديل المهام في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(16,1,'Delete Tasks','حذف المهام','work.tasks.delete','work','Permission to tasks.delete in work module','صلاحية حذف المهام في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(17,1,'Export Tasks','تصدير المهام','work.tasks.export','work','Permission to tasks.export in work module','صلاحية تصدير المهام في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(18,1,'Create Contracts','إنشاء عقود','work.contracts.create','work','Permission to contracts.create in work module','صلاحية إنشاء عقود في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(19,1,'View Contracts','عرض العقود','work.contracts.view','work','Permission to contracts.view in work module','صلاحية عرض العقود في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(20,1,'Edit Contracts','تعديل العقود','work.contracts.edit','work','Permission to contracts.edit in work module','صلاحية تعديل العقود في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(21,1,'Delete Contracts','حذف العقود','work.contracts.delete','work','Permission to contracts.delete in work module','صلاحية حذف العقود في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(22,1,'Export Contracts','تصدير العقود','work.contracts.export','work','Permission to contracts.export in work module','صلاحية تصدير العقود في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(23,1,'View Timesheets','عرض سجلات الوقت','work.timesheets.view','work','Permission to timesheets.view in work module','صلاحية عرض سجلات الوقت في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(24,1,'Create Timesheets','إنشاء سجل وقت','work.timesheets.create','work','Permission to timesheets.create in work module','صلاحية إنشاء سجل وقت في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(25,1,'Edit Timesheets','تعديل سجلات الوقت','work.timesheets.edit','work','Permission to timesheets.edit in work module','صلاحية تعديل سجلات الوقت في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(26,1,'Delete Timesheets','حذف سجلات الوقت','work.timesheets.delete','work','Permission to timesheets.delete in work module','صلاحية حذف سجلات الوقت في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(27,1,'Export Timesheets','تصدير سجلات الوقت','work.timesheets.export','work','Permission to timesheets.export in work module','صلاحية تصدير سجلات الوقت في وحدة work',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(28,1,'View Branches','عرض الفروع','branches.view','branches','Permission to view in branches module','صلاحية عرض الفروع في وحدة branches',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(29,1,'Create Branches','إنشاء فرع','branches.create','branches','Permission to create in branches module','صلاحية إنشاء فرع في وحدة branches',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(30,1,'Edit Branches','تعديل الفروع','branches.edit','branches','Permission to edit in branches module','صلاحية تعديل الفروع في وحدة branches',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(31,1,'Delete Branches','حذف الفروع','branches.delete','branches','Permission to delete in branches module','صلاحية حذف الفروع في وحدة branches',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(32,1,'Export Branches','تصدير الفروع','branches.export','branches','Permission to export in branches module','صلاحية تصدير الفروع في وحدة branches',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(33,1,'Create Employees','إنشاء موظفين','hr.employees.create','hr','Permission to employees.create in hr module','صلاحية إنشاء موظفين في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(34,1,'View Employees','عرض الموظفين','hr.employees.view','hr','Permission to employees.view in hr module','صلاحية عرض الموظفين في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(35,1,'Edit Employees','تعديل الموظفين','hr.employees.edit','hr','Permission to employees.edit in hr module','صلاحية تعديل الموظفين في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(36,1,'Delete Employees','حذف الموظفين','hr.employees.delete','hr','Permission to employees.delete in hr module','صلاحية حذف الموظفين في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(37,1,'Export Employees','تصدير الموظفين','hr.employees.export','hr','Permission to employees.export in hr module','صلاحية تصدير الموظفين في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(38,1,'View/copy employee login','عرض ونسخ بيانات دخول الموظف','hr.employees.copy_credentials','hr','Permission to employees.copy_credentials in hr module','صلاحية عرض ونسخ بيانات دخول الموظف في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(39,1,'View Departments','عرض الأقسام','hr.departments.view','hr','Permission to departments.view in hr module','صلاحية عرض الأقسام في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(40,1,'Create Departments','إنشاء قسم','hr.departments.create','hr','Permission to departments.create in hr module','صلاحية إنشاء قسم في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(41,1,'Edit Departments','تعديل الأقسام','hr.departments.edit','hr','Permission to departments.edit in hr module','صلاحية تعديل الأقسام في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(42,1,'Delete Departments','حذف الأقسام','hr.departments.delete','hr','Permission to departments.delete in hr module','صلاحية حذف الأقسام في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(43,1,'Export Departments','تصدير الأقسام','hr.departments.export','hr','Permission to departments.export in hr module','صلاحية تصدير الأقسام في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(44,1,'View Designations','عرض المسميات','hr.designations.view','hr','Permission to designations.view in hr module','صلاحية عرض المسميات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(45,1,'Create Designations','إنشاء مسمى','hr.designations.create','hr','Permission to designations.create in hr module','صلاحية إنشاء مسمى في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(46,1,'Edit Designations','تعديل المسميات','hr.designations.edit','hr','Permission to designations.edit in hr module','صلاحية تعديل المسميات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(47,1,'Delete Designations','حذف المسميات','hr.designations.delete','hr','Permission to designations.delete in hr module','صلاحية حذف المسميات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(48,1,'Export Designations','تصدير المسميات','hr.designations.export','hr','Permission to designations.export in hr module','صلاحية تصدير المسميات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(49,1,'View Shifts','عرض الورديات','hr.shifts.view','hr','Permission to shifts.view in hr module','صلاحية عرض الورديات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(50,1,'Create Shifts','إنشاء وردية','hr.shifts.create','hr','Permission to shifts.create in hr module','صلاحية إنشاء وردية في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(51,1,'Edit Shifts','تعديل الورديات','hr.shifts.edit','hr','Permission to shifts.edit in hr module','صلاحية تعديل الورديات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(52,1,'Delete Shifts','حذف الورديات','hr.shifts.delete','hr','Permission to shifts.delete in hr module','صلاحية حذف الورديات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(53,1,'Export Shifts','تصدير الورديات','hr.shifts.export','hr','Permission to shifts.export in hr module','صلاحية تصدير الورديات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(54,1,'View Leaves','عرض الإجازات','hr.leaves.view','hr','Permission to leaves.view in hr module','صلاحية عرض الإجازات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(55,1,'View All Leaves','عرض كل الإجازات','hr.leaves.view_all','hr','Permission to leaves.view_all in hr module','صلاحية عرض كل الإجازات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(56,1,'Create Leaves','إنشاء إجازة','hr.leaves.create','hr','Permission to leaves.create in hr module','صلاحية إنشاء إجازة في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(57,1,'Edit Leaves','تعديل الإجازات','hr.leaves.edit','hr','Permission to leaves.edit in hr module','صلاحية تعديل الإجازات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(58,1,'Approve Leaves','الموافقة على الإجازات','hr.leaves.approve','hr','Permission to leaves.approve in hr module','صلاحية الموافقة على الإجازات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(59,1,'Delete Leaves','حذف الإجازات','hr.leaves.delete','hr','Permission to leaves.delete in hr module','صلاحية حذف الإجازات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(60,1,'Export Leaves','تصدير الإجازات','hr.leaves.export','hr','Permission to leaves.export in hr module','صلاحية تصدير الإجازات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(61,1,'View Attendance','عرض الحضور','hr.attendance.view','hr','Permission to attendance.view in hr module','صلاحية عرض الحضور في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(62,1,'View All Attendance','عرض كل الحضور','hr.attendance.view_all','hr','Permission to attendance.view_all in hr module','صلاحية عرض كل الحضور في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(63,1,'Self check-in/out attendance','تسجيل حضور/انصراف ذاتي','hr.attendance.checkin','hr','Permission to attendance.checkin in hr module','صلاحية تسجيل حضور/انصراف ذاتي في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(64,1,'Create Attendance','تسجيل حضور','hr.attendance.create','hr','Permission to attendance.create in hr module','صلاحية تسجيل حضور في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(65,1,'Edit Attendance','تعديل الحضور','hr.attendance.edit','hr','Permission to attendance.edit in hr module','صلاحية تعديل الحضور في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(66,1,'Export Attendance','تصدير الحضور','hr.attendance.export','hr','Permission to attendance.export in hr module','صلاحية تصدير الحضور في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(67,1,'View Salaries','عرض الرواتب','hr.salaries.view','hr','Permission to salaries.view in hr module','صلاحية عرض الرواتب في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(68,1,'View All Salaries','عرض كل الرواتب','hr.salaries.view_all','hr','Permission to salaries.view_all in hr module','صلاحية عرض كل الرواتب في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(69,1,'Create Salaries','إنشاء راتب','hr.salaries.create','hr','Permission to salaries.create in hr module','صلاحية إنشاء راتب في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(70,1,'Edit Salaries','تعديل الرواتب','hr.salaries.edit','hr','Permission to salaries.edit in hr module','صلاحية تعديل الرواتب في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(71,1,'Approve Salaries','اعتماد الرواتب','hr.salaries.approve','hr','Permission to salaries.approve in hr module','صلاحية اعتماد الرواتب في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(72,1,'Delete/Cancel Salaries','حذف/إلغاء الرواتب','hr.salaries.delete','hr','Permission to salaries.delete in hr module','صلاحية حذف/إلغاء الرواتب في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(73,1,'Export Salaries','تصدير الرواتب','hr.salaries.export','hr','Permission to salaries.export in hr module','صلاحية تصدير الرواتب في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(74,1,'View Permission Requests','عرض طلبات الأذونات','hr.permission_requests.view','hr','Permission to permission_requests.view in hr module','صلاحية عرض طلبات الأذونات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(75,1,'View All Permission Requests','عرض كل طلبات الأذونات','hr.permission_requests.view_all','hr','Permission to permission_requests.view_all in hr module','صلاحية عرض كل طلبات الأذونات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(76,1,'Approve Permission Requests','الموافقة على طلبات الأذونات','hr.permission_requests.approve','hr','Permission to permission_requests.approve in hr module','صلاحية الموافقة على طلبات الأذونات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(77,1,'View Short Leave','عرض الإجازات القصيرة','hr.short_leave.view','hr','Permission to short_leave.view in hr module','صلاحية عرض الإجازات القصيرة في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(78,1,'View All Short Leave','عرض كل طلبات الإجازات القصيرة','hr.short_leave.view_all','hr','Permission to short_leave.view_all in hr module','صلاحية عرض كل طلبات الإجازات القصيرة في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(79,1,'Approve Short Leave','الموافقة على الإجازات القصيرة','hr.short_leave.approve','hr','Permission to short_leave.approve in hr module','صلاحية الموافقة على الإجازات القصيرة في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(80,1,'View Salary Advance','عرض طلبات السلف','hr.salary_advance.view','hr','Permission to salary_advance.view in hr module','صلاحية عرض طلبات السلف في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(81,1,'View All Salary Advance','عرض كل طلبات السلف','hr.salary_advance.view_all','hr','Permission to salary_advance.view_all in hr module','صلاحية عرض كل طلبات السلف في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(82,1,'Approve Salary Advance','الموافقة على السلف','hr.salary_advance.approve','hr','Permission to salary_advance.approve in hr module','صلاحية الموافقة على السلف في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(83,1,'View Appreciations','عرض التقديرات','hr.appreciations.view','hr','Permission to appreciations.view in hr module','صلاحية عرض التقديرات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(84,1,'Create Appreciations','إضافة تقدير','hr.appreciations.create','hr','Permission to appreciations.create in hr module','صلاحية إضافة تقدير في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(85,1,'Edit Appreciations','تعديل التقديرات','hr.appreciations.edit','hr','Permission to appreciations.edit in hr module','صلاحية تعديل التقديرات في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(86,1,'View Performance','عرض الأداء','hr.performance.view','hr','Permission to performance.view in hr module','صلاحية عرض الأداء في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(87,1,'Manage Performance','إدارة الأداء','hr.performance.manage','hr','Permission to performance.manage in hr module','صلاحية إدارة الأداء في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(88,1,'View HR Dashboard','عرض لوحة الموارد البشرية','hr.dashboard.view','hr','Permission to dashboard.view in hr module','صلاحية عرض لوحة الموارد البشرية في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(89,1,'View HR Reports','عرض تقارير الموارد البشرية','hr.reports.view','hr','Permission to reports.view in hr module','صلاحية عرض تقارير الموارد البشرية في وحدة hr',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(90,1,'View KPIs','عرض مؤشرات الأداء','kpis.view','kpis','Permission to view in kpis module','صلاحية عرض مؤشرات الأداء في وحدة kpis',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(91,1,'Create KPIs','إنشاء مؤشرات أداء','kpis.create','kpis','Permission to create in kpis module','صلاحية إنشاء مؤشرات أداء في وحدة kpis',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(92,1,'Edit KPIs','تعديل مؤشرات الأداء','kpis.edit','kpis','Permission to edit in kpis module','صلاحية تعديل مؤشرات الأداء في وحدة kpis',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(93,1,'Delete KPIs','حذف مؤشرات الأداء','kpis.delete','kpis','Permission to delete in kpis module','صلاحية حذف مؤشرات الأداء في وحدة kpis',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(94,1,'Manage KPIs','إدارة مؤشرات الأداء','kpis.manage','kpis','Permission to manage in kpis module','صلاحية إدارة مؤشرات الأداء في وحدة kpis',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(95,1,'View Finance Dashboard','عرض لوحة المالية','finance.dashboard.view','finance','Permission to dashboard.view in finance module','صلاحية عرض لوحة المالية في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(96,1,'View Chart of Accounts','عرض دليل الحسابات','finance.chart_of_accounts.view','finance','Permission to chart_of_accounts.view in finance module','صلاحية عرض دليل الحسابات في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(97,1,'Create Chart of Accounts','إنشاء حساب','finance.chart_of_accounts.create','finance','Permission to chart_of_accounts.create in finance module','صلاحية إنشاء حساب في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(98,1,'Edit Chart of Accounts','تعديل دليل الحسابات','finance.chart_of_accounts.edit','finance','Permission to chart_of_accounts.edit in finance module','صلاحية تعديل دليل الحسابات في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(99,1,'Delete Chart of Accounts','حذف حساب','finance.chart_of_accounts.delete','finance','Permission to chart_of_accounts.delete in finance module','صلاحية حذف حساب في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(100,1,'View Journal Entries','عرض قيود اليومية','finance.journal_entries.view','finance','Permission to journal_entries.view in finance module','صلاحية عرض قيود اليومية في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(101,1,'Create Journal Entries','إنشاء قيد','finance.journal_entries.create','finance','Permission to journal_entries.create in finance module','صلاحية إنشاء قيد في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(102,1,'Edit Journal Entries','تعديل القيود','finance.journal_entries.edit','finance','Permission to journal_entries.edit in finance module','صلاحية تعديل القيود في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(103,1,'Delete Journal Entries','حذف قيد','finance.journal_entries.delete','finance','Permission to journal_entries.delete in finance module','صلاحية حذف قيد في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(104,1,'Manage Journal Entry Line Actions','إدارة إجراءات بنود القيد','finance.journal_entries.line_actions','finance','Permission to journal_entries.line_actions in finance module','صلاحية إدارة إجراءات بنود القيد في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(105,1,'View Fiscal Periods','عرض الفترات المالية','finance.fiscal_periods.view','finance','Permission to fiscal_periods.view in finance module','صلاحية عرض الفترات المالية في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(106,1,'Create Fiscal Periods','إنشاء فترة','finance.fiscal_periods.create','finance','Permission to fiscal_periods.create in finance module','صلاحية إنشاء فترة في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(107,1,'Edit Fiscal Periods','تعديل الفترات','finance.fiscal_periods.edit','finance','Permission to fiscal_periods.edit in finance module','صلاحية تعديل الفترات في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(108,1,'Delete Fiscal Periods','حذف الفترة المالية','finance.fiscal_periods.delete','finance','Permission to fiscal_periods.delete in finance module','صلاحية حذف الفترة المالية في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(109,1,'Close Fiscal Periods','إغلاق الفترة','finance.fiscal_periods.close','finance','Permission to fiscal_periods.close in finance module','صلاحية إغلاق الفترة في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(110,1,'Create Invoices','إنشاء فواتير','finance.invoices.create','finance','Permission to invoices.create in finance module','صلاحية إنشاء فواتير في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(111,1,'View Invoices','عرض الفواتير','finance.invoices.view','finance','Permission to invoices.view in finance module','صلاحية عرض الفواتير في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(112,1,'Edit Invoices','تعديل الفواتير','finance.invoices.edit','finance','Permission to invoices.edit in finance module','صلاحية تعديل الفواتير في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(113,1,'Delete Invoices','حذف الفواتير','finance.invoices.delete','finance','Permission to invoices.delete in finance module','صلاحية حذف الفواتير في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(114,1,'Export Invoices','تصدير الفواتير','finance.invoices.export','finance','Permission to invoices.export in finance module','صلاحية تصدير الفواتير في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(115,1,'View Estimates','عرض التقديرات','finance.estimates.view','finance','Permission to estimates.view in finance module','صلاحية عرض التقديرات في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(116,1,'Create Estimates','إنشاء تقدير','finance.estimates.create','finance','Permission to estimates.create in finance module','صلاحية إنشاء تقدير في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(117,1,'Edit Estimates','تعديل التقديرات','finance.estimates.edit','finance','Permission to estimates.edit in finance module','صلاحية تعديل التقديرات في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(118,1,'Delete Estimates','حذف التقدير','finance.estimates.delete','finance','Permission to estimates.delete in finance module','صلاحية حذف التقدير في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(119,1,'View Proposals','عرض المقترحات','finance.proposals.view','finance','Permission to proposals.view in finance module','صلاحية عرض المقترحات في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(120,1,'Create Proposals','إنشاء مقترح','finance.proposals.create','finance','Permission to proposals.create in finance module','صلاحية إنشاء مقترح في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(121,1,'Edit Proposals','تعديل المقترحات','finance.proposals.edit','finance','Permission to proposals.edit in finance module','صلاحية تعديل المقترحات في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(122,1,'Delete Proposals','حذف المقترحات','finance.proposals.delete','finance','Permission to proposals.delete in finance module','صلاحية حذف المقترحات في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(123,1,'View Price Quotes','عرض عروض الأسعار','finance.price_quotes.view','finance','Permission to price_quotes.view in finance module','صلاحية عرض عروض الأسعار في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(124,1,'Create Price Quotes','إنشاء عرض سعر','finance.price_quotes.create','finance','Permission to price_quotes.create in finance module','صلاحية إنشاء عرض سعر في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(125,1,'Edit Price Quotes','تعديل عروض الأسعار','finance.price_quotes.edit','finance','Permission to price_quotes.edit in finance module','صلاحية تعديل عروض الأسعار في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(126,1,'Delete Price Quotes','حذف عرض سعر','finance.price_quotes.delete','finance','Permission to price_quotes.delete in finance module','صلاحية حذف عرض سعر في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(127,1,'View Government Invoices','عرض الفواتير الحكومية','finance.government_invoices.view','finance','Permission to government_invoices.view in finance module','صلاحية عرض الفواتير الحكومية في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(128,1,'Create Government Invoices','إنشاء فاتورة حكومية','finance.government_invoices.create','finance','Permission to government_invoices.create in finance module','صلاحية إنشاء فاتورة حكومية في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(129,1,'Edit Government Invoices','تعديل الفواتير الحكومية','finance.government_invoices.edit','finance','Permission to government_invoices.edit in finance module','صلاحية تعديل الفواتير الحكومية في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(130,1,'Delete Government Invoices','حذف الفاتورة الحكومية','finance.government_invoices.delete','finance','Permission to government_invoices.delete in finance module','صلاحية حذف الفاتورة الحكومية في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(131,1,'View Credit Notes','عرض إشعارات الائتمان','finance.credit_notes.view','finance','Permission to credit_notes.view in finance module','صلاحية عرض إشعارات الائتمان في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(132,1,'Create Credit Notes','إنشاء إشعار ائتمان','finance.credit_notes.create','finance','Permission to credit_notes.create in finance module','صلاحية إنشاء إشعار ائتمان في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(133,1,'Edit Credit Notes','تعديل إشعارات الائتمان','finance.credit_notes.edit','finance','Permission to credit_notes.edit in finance module','صلاحية تعديل إشعارات الائتمان في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(134,1,'Delete Credit Notes','حذف إشعار ائتمان','finance.credit_notes.delete','finance','Permission to credit_notes.delete in finance module','صلاحية حذف إشعار ائتمان في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(135,1,'View Payments','عرض المدفوعات','finance.payments.view','finance','Permission to payments.view in finance module','صلاحية عرض المدفوعات في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(136,1,'Create Payments','إنشاء دفعة','finance.payments.create','finance','Permission to payments.create in finance module','صلاحية إنشاء دفعة في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(137,1,'Edit Payments','تعديل المدفوعات','finance.payments.edit','finance','Permission to payments.edit in finance module','صلاحية تعديل المدفوعات في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(138,1,'Delete Payments','حذف المدفوعات','finance.payments.delete','finance','Permission to payments.delete in finance module','صلاحية حذف المدفوعات في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(139,1,'Approve Payments','الموافقة على المدفوعات','finance.payments.approve','finance','Permission to payments.approve in finance module','صلاحية الموافقة على المدفوعات في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(140,1,'View Bank Accounts','عرض الحسابات المصرفية','finance.bank_accounts.view','finance','Permission to bank_accounts.view in finance module','صلاحية عرض الحسابات المصرفية في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(141,1,'Create Bank Accounts','إنشاء حساب مصرفي','finance.bank_accounts.create','finance','Permission to bank_accounts.create in finance module','صلاحية إنشاء حساب مصرفي في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(142,1,'Edit Bank Accounts','تعديل الحسابات المصرفية','finance.bank_accounts.edit','finance','Permission to bank_accounts.edit in finance module','صلاحية تعديل الحسابات المصرفية في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(143,1,'Delete Bank Accounts','حذف الحساب المصرفي','finance.bank_accounts.delete','finance','Permission to bank_accounts.delete in finance module','صلاحية حذف الحساب المصرفي في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(144,1,'View Expenses','عرض المصروفات','finance.expenses.view','finance','Permission to expenses.view in finance module','صلاحية عرض المصروفات في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(145,1,'Create Expenses','إنشاء مصروف','finance.expenses.create','finance','Permission to expenses.create in finance module','صلاحية إنشاء مصروف في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(146,1,'Edit Expenses','تعديل المصروفات','finance.expenses.edit','finance','Permission to expenses.edit in finance module','صلاحية تعديل المصروفات في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(147,1,'Delete Expenses','حذف مصروف','finance.expenses.delete','finance','Permission to expenses.delete in finance module','صلاحية حذف مصروف في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(148,1,'View Custodies','عرض العهد','finance.custodies.view','finance','Permission to custodies.view in finance module','صلاحية عرض العهد في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(149,1,'Create Custodies','إنشاء عهد','finance.custodies.create','finance','Permission to custodies.create in finance module','صلاحية إنشاء عهد في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(150,1,'Activate custody on create (no admin wait)','تفعيل العهدة عند الإنشاء دون انتظار أدمن','finance.custodies.activate_on_create','finance','Permission to custodies.activate_on_create in finance module','صلاحية تفعيل العهدة عند الإنشاء دون انتظار أدمن في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(151,1,'Edit Custodies','تعديل العهد','finance.custodies.edit','finance','Permission to custodies.edit in finance module','صلاحية تعديل العهد في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(152,1,'Approve Custodies','الموافقة على العهد','finance.custodies.approve','finance','Permission to custodies.approve in finance module','صلاحية الموافقة على العهد في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(153,1,'Delete Custodies','حذف العهد','finance.custodies.delete','finance','Permission to custodies.delete in finance module','صلاحية حذف العهد في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(154,1,'View Reconciliations','عرض التسويات المصرفية','finance.reconciliations.view','finance','Permission to reconciliations.view in finance module','صلاحية عرض التسويات المصرفية في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(155,1,'Create Reconciliations','إنشاء تسوية','finance.reconciliations.create','finance','Permission to reconciliations.create in finance module','صلاحية إنشاء تسوية في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(156,1,'View Finance Reports','عرض التقارير المالية','finance.reports.view','finance','Permission to reports.view in finance module','صلاحية عرض التقارير المالية في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(157,1,'Export Finance Reports','تصدير التقارير المالية','finance.reports.export','finance','Permission to reports.export in finance module','صلاحية تصدير التقارير المالية في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(158,1,'View Petty Cash','عرض الصندوق الصغير','finance.petty_cash.view','finance','Permission to petty_cash.view in finance module','صلاحية عرض الصندوق الصغير في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(159,1,'Create Petty Cash','إنشاء صندوق صغير','finance.petty_cash.create','finance','Permission to petty_cash.create in finance module','صلاحية إنشاء صندوق صغير في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(160,1,'Edit Petty Cash','تعديل الصندوق الصغير','finance.petty_cash.edit','finance','Permission to petty_cash.edit in finance module','صلاحية تعديل الصندوق الصغير في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(161,1,'Delete Petty Cash','حذف الصندوق الصغير','finance.petty_cash.delete','finance','Permission to petty_cash.delete in finance module','صلاحية حذف الصندوق الصغير في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(162,1,'Approve Petty Cash','اعتماد الصندوق الصغير','finance.petty_cash.approve','finance','Permission to petty_cash.approve in finance module','صلاحية اعتماد الصندوق الصغير في وحدة finance',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(163,1,'Create Items','إنشاء عناصر','inventory.items.create','inventory','Permission to items.create in inventory module','صلاحية إنشاء عناصر في وحدة inventory',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(164,1,'View Items','عرض العناصر','inventory.items.view','inventory','Permission to items.view in inventory module','صلاحية عرض العناصر في وحدة inventory',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(165,1,'Edit Items','تعديل العناصر','inventory.items.edit','inventory','Permission to items.edit in inventory module','صلاحية تعديل العناصر في وحدة inventory',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(166,1,'Delete Items','حذف العناصر','inventory.items.delete','inventory','Permission to items.delete in inventory module','صلاحية حذف العناصر في وحدة inventory',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(167,1,'View Warehouses','عرض المخازن','warehouses.main.view','warehouses','Permission to main.view in warehouses module','صلاحية عرض المخازن في وحدة warehouses',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(168,1,'Create Warehouses','إنشاء مخزن','warehouses.main.create','warehouses','Permission to main.create in warehouses module','صلاحية إنشاء مخزن في وحدة warehouses',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(169,1,'Edit Warehouses','تعديل المخازن','warehouses.main.edit','warehouses','Permission to main.edit in warehouses module','صلاحية تعديل المخازن في وحدة warehouses',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(170,1,'Delete Warehouses','حذف المخازن','warehouses.main.delete','warehouses','Permission to main.delete in warehouses module','صلاحية حذف المخازن في وحدة warehouses',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(171,1,'View Warehouse Items','عرض أصناف المخازن','warehouses.items.view','warehouses','Permission to items.view in warehouses module','صلاحية عرض أصناف المخازن في وحدة warehouses',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(172,1,'Create Warehouse Items','إضافة صنف','warehouses.items.create','warehouses','Permission to items.create in warehouses module','صلاحية إضافة صنف في وحدة warehouses',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(173,1,'Edit Warehouse Items','تعديل الأصناف','warehouses.items.edit','warehouses','Permission to items.edit in warehouses module','صلاحية تعديل الأصناف في وحدة warehouses',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(174,1,'Delete Warehouse Items','حذف الأصناف','warehouses.items.delete','warehouses','Permission to items.delete in warehouses module','صلاحية حذف الأصناف في وحدة warehouses',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(175,1,'View Stock Movements','عرض حركة المخزون','warehouses.movements.view','warehouses','Permission to movements.view in warehouses module','صلاحية عرض حركة المخزون في وحدة warehouses',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(176,1,'Create Stock Movement','تسجيل حركة','warehouses.movements.create','warehouses','Permission to movements.create in warehouses module','صلاحية تسجيل حركة في وحدة warehouses',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(177,1,'View Transfers','عرض التحويلات','warehouses.transfers.view','warehouses','Permission to transfers.view in warehouses module','صلاحية عرض التحويلات في وحدة warehouses',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(178,1,'Create Transfer','تحويل','warehouses.transfers.create','warehouses','Permission to transfers.create in warehouses module','صلاحية تحويل في وحدة warehouses',1,'2026-03-26 07:43:23','2026-03-26 07:43:23',NULL),(179,1,'View Damage Records','عرض التالف','warehouses.damage.view','warehouses','Permission to damage.view in warehouses module','صلاحية عرض التالف في وحدة warehouses',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(180,1,'Create Damage Record','تسجيل تالف','warehouses.damage.create','warehouses','Permission to damage.create in warehouses module','صلاحية تسجيل تالف في وحدة warehouses',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(181,1,'Approve Damage','اعتماد التالف','warehouses.damage.approve','warehouses','Permission to damage.approve in warehouses module','صلاحية اعتماد التالف في وحدة warehouses',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(182,1,'View Stock Count','عرض الجرد','warehouses.count.view','warehouses','Permission to count.view in warehouses module','صلاحية عرض الجرد في وحدة warehouses',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(183,1,'View Assets','عرض الأصول','assets.main.view','assets','Permission to main.view in assets module','صلاحية عرض الأصول في وحدة assets',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(184,1,'Create Assets','إنشاء أصل','assets.main.create','assets','Permission to main.create in assets module','صلاحية إنشاء أصل في وحدة assets',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(185,1,'Edit Assets','تعديل الأصول','assets.main.edit','assets','Permission to main.edit in assets module','صلاحية تعديل الأصول في وحدة assets',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(186,1,'Delete Assets','حذف الأصول','assets.main.delete','assets','Permission to main.delete in assets module','صلاحية حذف الأصول في وحدة assets',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(187,1,'Assign Assets','تعيين الأصول','assets.main.assign','assets','Permission to main.assign in assets module','صلاحية تعيين الأصول في وحدة assets',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(188,1,'View Calendar','عرض التقويم','calendar.view','calendar','Permission to view in calendar module','صلاحية عرض التقويم في وحدة calendar',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(189,1,'Create Calendar Events','إنشاء حدث','calendar.create','calendar','Permission to create in calendar module','صلاحية إنشاء حدث في وحدة calendar',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(190,1,'Edit Calendar Events','تعديل الأحداث','calendar.edit','calendar','Permission to edit in calendar module','صلاحية تعديل الأحداث في وحدة calendar',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(191,1,'Delete Calendar Events','حذف الأحداث','calendar.delete','calendar','Permission to delete in calendar module','صلاحية حذف الأحداث في وحدة calendar',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(192,1,'View Tickets','عرض الشكاوي','tickets.view','tickets','Permission to view in tickets module','صلاحية عرض الشكاوي في وحدة tickets',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(193,1,'View All Tickets','عرض كل الشكاوي','tickets.view_all','tickets','Permission to view_all in tickets module','صلاحية عرض كل الشكاوي في وحدة tickets',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(194,1,'Create Tickets','إنشاء شكوى','tickets.create','tickets','Permission to create in tickets module','صلاحية إنشاء شكوى في وحدة tickets',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(195,1,'Edit Tickets','تعديل الشكاوي','tickets.edit','tickets','Permission to edit in tickets module','صلاحية تعديل الشكاوي في وحدة tickets',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(196,1,'Delete Tickets','حذف الشكاوي','tickets.delete','tickets','Permission to delete in tickets module','صلاحية حذف الشكاوي في وحدة tickets',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(197,1,'Export Tickets','تصدير الشكاوي','tickets.export','tickets','Permission to export in tickets module','صلاحية تصدير الشكاوي في وحدة tickets',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(198,1,'View QR Codes','عرض رموز QR','qr.view','qr','Permission to view in qr module','صلاحية عرض رموز QR في وحدة qr',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(199,1,'Create QR Codes','إنشاء رمز QR','qr.create','qr','Permission to create in qr module','صلاحية إنشاء رمز QR في وحدة qr',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(200,1,'Edit QR Codes','تعديل الرموز','qr.edit','qr','Permission to edit in qr module','صلاحية تعديل الرموز في وحدة qr',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(201,1,'Delete QR Codes','حذف الرموز','qr.delete','qr','Permission to delete in qr module','صلاحية حذف الرموز في وحدة qr',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(202,1,'Export QR Codes','تصدير رموز QR','qr.export','qr','Permission to export in qr module','صلاحية تصدير رموز QR في وحدة qr',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(203,1,'View Reports','عرض التقارير الشاملة','reports.view','reports','Permission to view in reports module','صلاحية عرض التقارير الشاملة في وحدة reports',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(204,1,'Export Reports','تصدير التقارير','reports.export','reports','Permission to export in reports module','صلاحية تصدير التقارير في وحدة reports',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(205,1,'View Roles','عرض الأدوار','settings.roles.view','settings','Permission to roles.view in settings module','صلاحية عرض الأدوار في وحدة settings',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(206,1,'Create Roles','إنشاء أدوار','settings.roles.create','settings','Permission to roles.create in settings module','صلاحية إنشاء أدوار في وحدة settings',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(207,1,'Edit Roles','تعديل الأدوار','settings.roles.edit','settings','Permission to roles.edit in settings module','صلاحية تعديل الأدوار في وحدة settings',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(208,1,'Delete Roles','حذف الأدوار','settings.roles.delete','settings','Permission to roles.delete in settings module','صلاحية حذف الأدوار في وحدة settings',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(209,1,'Manage Roles','إدارة الأدوار','settings.roles.manage','settings','Permission to roles.manage in settings module','صلاحية إدارة الأدوار في وحدة settings',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(210,1,'View Permissions','عرض الصلاحيات','settings.permissions.view','settings','Permission to permissions.view in settings module','صلاحية عرض الصلاحيات في وحدة settings',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(211,1,'Manage Permissions','إدارة الصلاحيات','settings.permissions.manage','settings','Permission to permissions.manage in settings module','صلاحية إدارة الصلاحيات في وحدة settings',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(212,1,'View System Settings','عرض إعدادات النظام','settings.system.view','settings','Permission to system.view in settings module','صلاحية عرض إعدادات النظام في وحدة settings',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(213,1,'Edit System Settings','تعديل إعدادات النظام','settings.system.edit','settings','Permission to system.edit in settings module','صلاحية تعديل إعدادات النظام في وحدة settings',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(214,1,'View AI ERP Brain','عرض ذكاء النظام (AI ERP Brain)','settings.ai_brain.view','settings','Permission to ai_brain.view in settings module','صلاحية عرض ذكاء النظام (AI ERP Brain) في وحدة settings',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(215,1,'View Users','عرض المستخدمين','users.view','users','Permission to view in users module','صلاحية عرض المستخدمين في وحدة users',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(216,1,'Create Users','إنشاء مستخدم','users.create','users','Permission to create in users module','صلاحية إنشاء مستخدم في وحدة users',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(217,1,'Edit Users','تعديل المستخدمين','users.edit','users','Permission to edit in users module','صلاحية تعديل المستخدمين في وحدة users',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(218,1,'Delete Users','حذف المستخدمين','users.delete','users','Permission to delete in users module','صلاحية حذف المستخدمين في وحدة users',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(219,1,'Export Users','تصدير المستخدمين','users.export','users','Permission to export in users module','صلاحية تصدير المستخدمين في وحدة users',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(220,1,'View Audit Logs','عرض سجل التدقيق','audit_logs.view','audit_logs','Permission to view in audit_logs module','صلاحية عرض سجل التدقيق في وحدة audit_logs',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(221,1,'View UX Intelligence','عرض تحليلات تجربة الاستخدام','ux_intelligence.view','ux_intelligence','Permission to view in ux_intelligence module','صلاحية عرض تحليلات تجربة الاستخدام في وحدة ux_intelligence',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(222,1,'Manage UX Intelligence','إدارة تحليلات تجربة الاستخدام','ux_intelligence.manage','ux_intelligence','Permission to manage in ux_intelligence module','صلاحية إدارة تحليلات تجربة الاستخدام في وحدة ux_intelligence',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(223,1,'View Dashboard','عرض لوحة التحكم','dashboard.view','dashboard','Permission to view in dashboard module','صلاحية عرض لوحة التحكم في وحدة dashboard',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(224,1,'View Notifications','عرض الإشعارات','notifications.view','notifications','Permission to view in notifications module','صلاحية عرض الإشعارات في وحدة notifications',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(225,1,'View Sensitive API Health','عرض فحوصات صحة API التفصيلية','api.health.sensitive','api','Permission to health.sensitive in api module','صلاحية عرض فحوصات صحة API التفصيلية في وحدة api',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(226,1,'View Landing Contacts','عرض رسائل الموقع','landing.contacts.view','landing','Permission to contacts.view in landing module','صلاحية عرض رسائل الموقع في وحدة landing',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(227,1,'Edit Landing Contacts','تعديل رسائل الموقع','landing.contacts.edit','landing','Permission to contacts.edit in landing module','صلاحية تعديل رسائل الموقع في وحدة landing',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(228,1,'Delete Landing Contacts','حذف رسائل الموقع','landing.contacts.delete','landing','Permission to contacts.delete in landing module','صلاحية حذف رسائل الموقع في وحدة landing',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(229,1,'View Landing Trust Section','عرض قسم يثق بنا (اللاندينغ)','landing.trusted.view','landing','Permission to trusted.view in landing module','صلاحية عرض قسم يثق بنا (اللاندينغ) في وحدة landing',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(230,1,'Create Landing Trust Items','إضافة شعارات قسم يثق بنا','landing.trusted.create','landing','Permission to trusted.create in landing module','صلاحية إضافة شعارات قسم يثق بنا في وحدة landing',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(231,1,'Edit Landing Trust Section','تعديل قسم يثق بنا والشعارات','landing.trusted.edit','landing','Permission to trusted.edit in landing module','صلاحية تعديل قسم يثق بنا والشعارات في وحدة landing',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(232,1,'Delete Landing Trust Items','حذف عناصر قسم يثق بنا','landing.trusted.delete','landing','Permission to trusted.delete in landing module','صلاحية حذف عناصر قسم يثق بنا في وحدة landing',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(233,1,'View Site Contact Info','عرض معلومات الاتصال بالموقع','site.contact_infos.view','site','Permission to contact_infos.view in site module','صلاحية عرض معلومات الاتصال بالموقع في وحدة site',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(234,1,'Create Site Contact Info','إضافة معلومات اتصال','site.contact_infos.create','site','Permission to contact_infos.create in site module','صلاحية إضافة معلومات اتصال في وحدة site',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(235,1,'Edit Site Contact Info','تعديل معلومات الاتصال','site.contact_infos.edit','site','Permission to contact_infos.edit in site module','صلاحية تعديل معلومات الاتصال في وحدة site',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(236,1,'Delete Site Contact Info','حذف معلومات الاتصال','site.contact_infos.delete','site','Permission to contact_infos.delete in site module','صلاحية حذف معلومات الاتصال في وحدة site',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(237,1,'View Site Services','عرض خدمات الموقع','site.services.view','site','Permission to services.view in site module','صلاحية عرض خدمات الموقع في وحدة site',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(238,1,'Create Site Services','إضافة خدمة','site.services.create','site','Permission to services.create in site module','صلاحية إضافة خدمة في وحدة site',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(239,1,'Edit Site Services','تعديل الخدمات','site.services.edit','site','Permission to services.edit in site module','صلاحية تعديل الخدمات في وحدة site',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(240,1,'Delete Site Services','حذف الخدمات','site.services.delete','site','Permission to services.delete in site module','صلاحية حذف الخدمات في وحدة site',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(241,1,'View AI ERP Brain','عرض لوحة الذكاء الاصطناعي للنظام','ai_brain.view','ai_brain','Permission to view in ai_brain module','صلاحية عرض لوحة الذكاء الاصطناعي للنظام في وحدة ai_brain',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(242,1,'View Financial Records','عرض السجلات المالية','financial_records.view','financial_records','Permission to view in financial_records module','صلاحية عرض السجلات المالية في وحدة financial_records',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL),(243,1,'Edit Financial Records','تعديل السجلات المالية','financial_records.edit','financial_records','Permission to edit in financial_records module','صلاحية تعديل السجلات المالية في وحدة financial_records',1,'2026-03-26 07:43:24','2026-03-26 07:43:24',NULL);
/*!40000 ALTER TABLE `permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `personal_access_tokens`
--

DROP TABLE IF EXISTS `personal_access_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `personal_access_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) NOT NULL,
  `tokenable_id` bigint(20) unsigned NOT NULL,
  `name` text NOT NULL,
  `token` varchar(64) NOT NULL,
  `abilities` text DEFAULT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`),
  KEY `personal_access_tokens_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `personal_access_tokens`
--

LOCK TABLES `personal_access_tokens` WRITE;
/*!40000 ALTER TABLE `personal_access_tokens` DISABLE KEYS */;
/*!40000 ALTER TABLE `personal_access_tokens` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `petty_cashes`
--

DROP TABLE IF EXISTS `petty_cashes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `petty_cashes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `expense_number` varchar(50) NOT NULL,
  `expense_date` date NOT NULL,
  `description` varchar(255) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `currency` varchar(3) NOT NULL DEFAULT 'EGP',
  `employee_name` varchar(255) NOT NULL,
  `category` varchar(255) DEFAULT NULL,
  `receipt_notes` text DEFAULT NULL,
  `receipt_file` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected','reimbursed') NOT NULL DEFAULT 'pending',
  `created_by` bigint(20) unsigned NOT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `reimbursed_by` bigint(20) unsigned DEFAULT NULL,
  `reimbursed_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `petty_cashes_expense_number_unique` (`expense_number`),
  KEY `petty_cashes_created_by_foreign` (`created_by`),
  KEY `petty_cashes_approved_by_foreign` (`approved_by`),
  KEY `petty_cashes_reimbursed_by_foreign` (`reimbursed_by`),
  KEY `petty_cashes_expense_date_status_index` (`expense_date`,`status`),
  KEY `petty_cashes_employee_name_status_index` (`employee_name`,`status`),
  KEY `petty_cashes_category_index` (`category`),
  KEY `petty_cashes_tenant_id_index` (`tenant_id`),
  CONSTRAINT `petty_cashes_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`),
  CONSTRAINT `petty_cashes_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `petty_cashes_reimbursed_by_foreign` FOREIGN KEY (`reimbursed_by`) REFERENCES `users` (`id`),
  CONSTRAINT `petty_cashes_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `petty_cashes`
--

LOCK TABLES `petty_cashes` WRITE;
/*!40000 ALTER TABLE `petty_cashes` DISABLE KEYS */;
INSERT INTO `petty_cashes` VALUES (1,NULL,'PC-2026-0001','2026-03-14','مصروفات صغيرة - مراجعة',648.00,'EGP','خالد سعيد','سفر','ملاحظات على الإيصال',NULL,'approved',1,1,'2026-03-18 07:49:57',NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(2,NULL,'PC-2026-0002','2026-03-22','مصروفات صغيرة - سفر',1917.00,'EGP','فاطمة علي','مكتبية','ملاحظات على الإيصال',NULL,'reimbursed',1,1,'2026-03-26 07:49:57',1,'2026-03-29 07:49:57',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(3,NULL,'PC-2026-0003','2026-03-12','مصروفات صغيرة - مراجعة',1407.00,'EGP','أحمد محمد','مكتبية','ملاحظات على الإيصال',NULL,'pending',1,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(4,NULL,'PC-2026-0004','2026-03-06','مصروفات صغيرة - مكتبية',1122.00,'EGP','محمد حسن','صيانة','ملاحظات على الإيصال',NULL,'approved',1,1,'2026-03-11 07:49:57',NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(5,NULL,'PC-2026-0005','2026-02-18','مصروفات صغيرة - قرطاسية',537.00,'EGP','أحمد محمد','مكتبية','ملاحظات على الإيصال',NULL,'pending',1,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(6,NULL,'PC-2026-0006','2026-02-26','مصروفات صغيرة - سفر',1170.00,'EGP','أحمد محمد','قرطاسية','ملاحظات على الإيصال',NULL,'reimbursed',1,1,'2026-03-02 07:49:57',1,'2026-03-08 07:49:57',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(7,NULL,'PC-2026-0007','2026-02-15','مصروفات صغيرة - سفر',1974.00,'EGP','محمد حسن','مكتبية','ملاحظات على الإيصال',NULL,'pending',1,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(8,NULL,'PC-2026-0008','2026-03-18','مصروفات صغيرة - مكتبية',1406.00,'EGP','سارة أحمد','مكتبية','ملاحظات على الإيصال',NULL,'reimbursed',1,1,'2026-03-23 07:49:57',1,'2026-03-31 07:49:57',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(9,NULL,'PC-2026-0009','2026-02-05','مصروفات صغيرة - صيانة',101.00,'EGP','خالد سعيد','قرطاسية','ملاحظات على الإيصال',NULL,'pending',1,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(10,NULL,'PC-2026-0010','2026-03-21','مصروفات صغيرة - سفر',1407.00,'EGP','أحمد محمد','قرطاسية','ملاحظات على الإيصال',NULL,'pending',1,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(11,NULL,'PC-2026-0011','2026-02-24','مصروفات صغيرة - مراجعة',1010.00,'EGP','فاطمة علي','صيانة','ملاحظات على الإيصال',NULL,'pending',1,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(12,NULL,'PC-2026-0012','2026-02-24','مصروفات صغيرة - قرطاسية',678.00,'EGP','محمد حسن','مراجعة','ملاحظات على الإيصال',NULL,'reimbursed',1,1,'2026-02-27 07:49:57',1,'2026-03-01 07:49:57',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(13,NULL,'PC-2026-0013','2026-02-14','مصروفات صغيرة - قرطاسية',1868.00,'EGP','خالد سعيد','سفر','ملاحظات على الإيصال',NULL,'pending',1,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(14,NULL,'PC-2026-0014','2026-03-22','مصروفات صغيرة - مكتبية',1294.00,'EGP','أحمد محمد','قرطاسية','ملاحظات على الإيصال',NULL,'pending',1,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(15,NULL,'PC-2026-0015','2026-02-13','مصروفات صغيرة - مكتبية',346.00,'EGP','أحمد محمد','سفر','ملاحظات على الإيصال',NULL,'reimbursed',1,1,'2026-02-15 07:49:57',1,'2026-02-22 07:49:57',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(16,NULL,'PC-2026-0016','2026-03-15','مصروفات صغيرة - قرطاسية',1138.00,'EGP','خالد سعيد','مراجعة','ملاحظات على الإيصال',NULL,'approved',1,1,'2026-03-18 07:49:57',NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(17,NULL,'PC-2026-0017','2026-03-01','مصروفات صغيرة - قرطاسية',133.00,'EGP','أحمد محمد','قرطاسية','ملاحظات على الإيصال',NULL,'pending',1,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(18,NULL,'PC-2026-0018','2026-03-07','مصروفات صغيرة - مكتبية',99.00,'EGP','فاطمة علي','قرطاسية','ملاحظات على الإيصال',NULL,'pending',1,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(19,NULL,'PC-2026-0019','2026-03-06','مصروفات صغيرة - مكتبية',1698.00,'EGP','فاطمة علي','صيانة','ملاحظات على الإيصال',NULL,'pending',1,NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(20,NULL,'PC-2026-0020','2026-02-17','مصروفات صغيرة - صيانة',701.00,'EGP','خالد سعيد','صيانة','ملاحظات على الإيصال',NULL,'reimbursed',1,1,'2026-02-20 07:49:57',1,'2026-03-02 07:49:57',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL);
/*!40000 ALTER TABLE `petty_cashes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `price_quotes`
--

DROP TABLE IF EXISTS `price_quotes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `price_quotes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `quote_number` varchar(255) DEFAULT NULL,
  `client_id` bigint(20) unsigned DEFAULT NULL,
  `client_name` varchar(255) NOT NULL,
  `client_email` varchar(255) DEFAULT NULL,
  `client_phone` varchar(255) DEFAULT NULL,
  `client_address` text DEFAULT NULL,
  `columns` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`columns`)),
  `items` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`items`)),
  `tax_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `tax_mode` varchar(20) NOT NULL DEFAULT 'document',
  `document_tax_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `total` decimal(15,2) NOT NULL DEFAULT 0.00,
  `currency` varchar(10) NOT NULL DEFAULT 'EGP',
  `status` varchar(20) NOT NULL DEFAULT 'draft',
  `quote_date` date NOT NULL,
  `expiry_date` date DEFAULT NULL,
  `description` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `import_source` varchar(20) DEFAULT NULL,
  `import_legacy_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `price_quotes_quote_number_unique` (`quote_number`),
  KEY `price_quotes_tenant_id_index` (`tenant_id`),
  KEY `price_quotes_client_id_status_index` (`client_id`,`status`),
  KEY `price_quotes_status_quote_date_index` (`status`,`quote_date`),
  KEY `price_quotes_created_by_index` (`created_by`),
  KEY `price_quotes_import_source_import_legacy_id_index` (`import_source`,`import_legacy_id`),
  CONSTRAINT `price_quotes_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE SET NULL,
  CONSTRAINT `price_quotes_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `price_quotes_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `price_quotes`
--

LOCK TABLES `price_quotes` WRITE;
/*!40000 ALTER TABLE `price_quotes` DISABLE KEYS */;
/*!40000 ALTER TABLE `price_quotes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `project_attachments`
--

DROP TABLE IF EXISTS `project_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `project_attachments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `project_id` bigint(20) unsigned NOT NULL,
  `filename` varchar(255) NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_size` bigint(20) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `uploaded_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `project_attachments_uploaded_by_foreign` (`uploaded_by`),
  KEY `project_attachments_project_id_index` (`project_id`),
  KEY `project_attachments_tenant_id_index` (`tenant_id`),
  CONSTRAINT `project_attachments_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `project_attachments_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `project_attachments_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `project_attachments`
--

LOCK TABLES `project_attachments` WRITE;
/*!40000 ALTER TABLE `project_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `project_attachments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `project_chat_messages`
--

DROP TABLE IF EXISTS `project_chat_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `project_chat_messages` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `project_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `type` varchar(32) NOT NULL,
  `body` text DEFAULT NULL,
  `meta` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`meta`)),
  `file_path` varchar(255) DEFAULT NULL,
  `original_filename` varchar(255) DEFAULT NULL,
  `mime_type` varchar(191) DEFAULT NULL,
  `file_size` bigint(20) unsigned DEFAULT NULL,
  `edited_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `project_chat_messages_tenant_id_foreign` (`tenant_id`),
  KEY `project_chat_messages_user_id_foreign` (`user_id`),
  KEY `project_chat_messages_project_id_id_index` (`project_id`,`id`),
  KEY `project_chat_messages_project_id_created_at_index` (`project_id`,`created_at`),
  CONSTRAINT `project_chat_messages_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `project_chat_messages_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE SET NULL,
  CONSTRAINT `project_chat_messages_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `project_chat_messages`
--

LOCK TABLES `project_chat_messages` WRITE;
/*!40000 ALTER TABLE `project_chat_messages` DISABLE KEYS */;
/*!40000 ALTER TABLE `project_chat_messages` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `project_chat_participant_states`
--

DROP TABLE IF EXISTS `project_chat_participant_states`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `project_chat_participant_states` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `project_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `last_read_message_id` bigint(20) unsigned DEFAULT NULL,
  `last_delivered_message_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `project_chat_participant_states_project_id_user_id_unique` (`project_id`,`user_id`),
  KEY `project_chat_participant_states_tenant_id_foreign` (`tenant_id`),
  KEY `project_chat_participant_states_user_id_foreign` (`user_id`),
  CONSTRAINT `project_chat_participant_states_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `project_chat_participant_states_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE SET NULL,
  CONSTRAINT `project_chat_participant_states_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `project_chat_participant_states`
--

LOCK TABLES `project_chat_participant_states` WRITE;
/*!40000 ALTER TABLE `project_chat_participant_states` DISABLE KEYS */;
/*!40000 ALTER TABLE `project_chat_participant_states` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `project_user`
--

DROP TABLE IF EXISTS `project_user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `project_user` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `project_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `role` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `project_user_project_id_user_id_unique` (`project_id`,`user_id`),
  KEY `project_user_user_id_foreign` (`user_id`),
  CONSTRAINT `project_user_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `project_user_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `project_user`
--

LOCK TABLES `project_user` WRITE;
/*!40000 ALTER TABLE `project_user` DISABLE KEYS */;
INSERT INTO `project_user` VALUES (1,1,2,NULL,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(2,1,5,NULL,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(3,2,2,NULL,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(4,2,5,NULL,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(5,3,2,NULL,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(6,3,5,NULL,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(7,4,2,NULL,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(8,4,5,NULL,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(9,5,2,NULL,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(10,5,5,NULL,'2026-03-26 07:49:55','2026-03-26 07:49:55');
/*!40000 ALTER TABLE `project_user` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `projects`
--

DROP TABLE IF EXISTS `projects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `projects` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `code` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `client_id` bigint(20) unsigned DEFAULT NULL,
  `status` enum('planning','in_progress','on_hold','completed','cancelled') NOT NULL DEFAULT 'planning',
  `progress` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `hide_progress_from_client` tinyint(1) NOT NULL DEFAULT 0,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `renewal_reminder_date` date DEFAULT NULL,
  `renewal_note` text DEFAULT NULL,
  `renewal_reminded_at` timestamp NULL DEFAULT NULL,
  `budget` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`budget`)),
  `consumed_budget_amount` decimal(15,2) NOT NULL DEFAULT 0.00 COMMENT 'المبلغ المستهلك من الميزانية (عهد مالية)',
  `currency` varchar(3) NOT NULL DEFAULT 'EGP',
  `project_manager_id` bigint(20) unsigned DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `projects_code_unique` (`code`),
  KEY `projects_project_manager_id_foreign` (`project_manager_id`),
  KEY `projects_created_by_foreign` (`created_by`),
  KEY `projects_status_index` (`status`),
  KEY `projects_client_id_index` (`client_id`),
  KEY `projects_start_date_end_date_index` (`start_date`,`end_date`),
  KEY `projects_client_id_status_index` (`client_id`,`status`),
  KEY `projects_created_at_index` (`created_at`),
  KEY `projects_tenant_id_index` (`tenant_id`),
  KEY `projects_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  KEY `projects_status_created_at_index` (`status`,`created_at`),
  CONSTRAINT `projects_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE SET NULL,
  CONSTRAINT `projects_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `projects_project_manager_id_foreign` FOREIGN KEY (`project_manager_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `projects_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `projects`
--

LOCK TABLES `projects` WRITE;
/*!40000 ALTER TABLE `projects` DISABLE KEYS */;
INSERT INTO `projects` VALUES (1,NULL,'PRJ-2026-0001','مراجعة سنوية - قوائم مالية','مراجعة سنوية للقوائم المالية وإعداد تقرير المراجع',13,'in_progress',0,0,'2026-01-26','2026-07-26',NULL,NULL,NULL,'{\"fees\":50000,\"honorarium\":10000,\"total\":60000}',0.00,'EGP',2,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(2,NULL,'PRJ-2026-0002','إعداد إقرار ضريبي - شركة','إعداد إقرار ضريبي سنوي ومراجعة ضريبية',8,'planning',0,0,'2026-04-02','2026-09-26',NULL,NULL,NULL,'{\"fees\":35000,\"honorarium\":8000,\"total\":43000}',0.00,'EGP',5,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(3,NULL,'PRJ-2026-0003','تدقيق داخلي','تدقيق داخلي للعمليات المالية والإجراءات',16,'in_progress',0,0,'2026-02-26','2026-05-26',NULL,NULL,NULL,'{\"fees\":30000,\"honorarium\":5000,\"total\":35000}',0.00,'EGP',2,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(4,NULL,'PRJ-2026-0004','إعداد قوائم مالية سنوية','إعداد قوائم مالية وملاحظات مرفقة وفق المعايير',4,'completed',100,0,'2025-12-26','2026-02-26',NULL,NULL,NULL,'{\"fees\":20000,\"honorarium\":3000,\"total\":23000}',0.00,'EGP',5,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(5,NULL,'PRJ-2026-0005','استشارة ضريبية ومنح','استشارة ضريبية ودراسة منح وإعفاءات',4,'on_hold',0,0,'2026-02-26','2026-06-26',NULL,NULL,NULL,'{\"fees\":25000,\"honorarium\":5000,\"total\":30000}',0.00,'EGP',5,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL);
/*!40000 ALTER TABLE `projects` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `proposals`
--

DROP TABLE IF EXISTS `proposals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `proposals` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `proposal_number` varchar(255) DEFAULT NULL,
  `client_id` bigint(20) unsigned DEFAULT NULL,
  `client_name` varchar(255) NOT NULL,
  `client_email` varchar(255) DEFAULT NULL,
  `client_phone` varchar(255) DEFAULT NULL,
  `client_address` text DEFAULT NULL,
  `items` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`items`)),
  `subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `tax_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(15,2) NOT NULL DEFAULT 0.00,
  `total` decimal(15,2) NOT NULL DEFAULT 0.00,
  `currency` varchar(10) NOT NULL DEFAULT 'EGP',
  `status` varchar(20) NOT NULL DEFAULT 'draft',
  `proposal_date` date NOT NULL,
  `expiry_date` date DEFAULT NULL,
  `description` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `proposals_proposal_number_unique` (`proposal_number`),
  KEY `proposals_client_id_status_index` (`client_id`,`status`),
  KEY `proposals_status_proposal_date_index` (`status`,`proposal_date`),
  KEY `proposals_created_by_index` (`created_by`),
  KEY `proposals_tenant_id_index` (`tenant_id`),
  KEY `proposals_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  CONSTRAINT `proposals_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE SET NULL,
  CONSTRAINT `proposals_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `proposals_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `proposals`
--

LOCK TABLES `proposals` WRITE;
/*!40000 ALTER TABLE `proposals` DISABLE KEYS */;
INSERT INTO `proposals` VALUES (1,NULL,'PROP-2026-0300',17,'ياسر محمود إسماعيل','yasser@transport-co.eg','+20 116 789 0124','الإسكندرية، مصر - برج العرب','[{\"description\":\"\\u0639\\u0642\\u062f \\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":36000,\"amount\":36000},{\"description\":\"\\u0645\\u062a\\u0627\\u0628\\u0639\\u0629 \\u0634\\u0647\\u0631\\u064a\\u0629\",\"quantity\":12,\"rate\":1500,\"amount\":18000}]',54000.00,14.00,7560.00,61560.00,'EGP','sent','2026-02-10','2026-03-02','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(2,NULL,'PROP-2026-0301',12,'منى حسين علي','mona@digital-marketing.eg','+20 111 234 5679','القاهرة، مصر - مصر الجديدة','[{\"description\":\"\\u0639\\u0642\\u062f \\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":36000,\"amount\":36000},{\"description\":\"\\u0645\\u062a\\u0627\\u0628\\u0639\\u0629 \\u0634\\u0647\\u0631\\u064a\\u0629\",\"quantity\":12,\"rate\":1500,\"amount\":18000}]',54000.00,14.00,7560.00,61560.00,'EGP','draft','2026-02-15','2026-03-24','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(3,NULL,'PROP-2026-0302',13,'وليد ناصر محمد','waleed.nasser@gmail.com','+20 112 345 6780','المنصورة، مصر','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 - \\u0645\\u0631\\u062d\\u0644\\u0629 \\u0623\\u0648\\u0644\\u0649\",\"quantity\":1,\"rate\":80000,\"amount\":80000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":60000,\"amount\":60000}]',140000.00,14.00,19600.00,159600.00,'EGP','draft','2026-02-16','2026-03-30','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(4,NULL,'PROP-2026-0303',13,'وليد ناصر محمد','waleed.nasser@gmail.com','+20 112 345 6780','المنصورة، مصر','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 - \\u0645\\u0631\\u062d\\u0644\\u0629 \\u0623\\u0648\\u0644\\u0649\",\"quantity\":1,\"rate\":80000,\"amount\":80000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":60000,\"amount\":60000}]',140000.00,14.00,19600.00,159600.00,'EGP','accepted','2026-03-14','2026-04-09','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(5,NULL,'PROP-2026-0304',7,'عماد الدين سليمان','emad@realestate-group.com','+20 106 789 0123','القاهرة، مصر - الشيخ زايد','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 - \\u0645\\u0631\\u062d\\u0644\\u0629 \\u0623\\u0648\\u0644\\u0649\",\"quantity\":1,\"rate\":80000,\"amount\":80000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":60000,\"amount\":60000}]',140000.00,14.00,19600.00,159600.00,'EGP','rejected','2026-01-11','2026-02-01','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(6,NULL,'PROP-2026-0305',11,'طارق جمال الدين','tarek@fast-logistics.eg','+20 110 123 4568','القاهرة، مصر - العاشر من رمضان','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 - \\u0645\\u0631\\u062d\\u0644\\u0629 \\u0623\\u0648\\u0644\\u0649\",\"quantity\":1,\"rate\":80000,\"amount\":80000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":60000,\"amount\":60000}]',140000.00,14.00,19600.00,159600.00,'EGP','draft','2026-01-30','2026-03-08','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(7,NULL,'PROP-2026-0306',13,'وليد ناصر محمد','waleed.nasser@gmail.com','+20 112 345 6780','المنصورة، مصر','[{\"description\":\"\\u0639\\u0642\\u062f \\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":36000,\"amount\":36000},{\"description\":\"\\u0645\\u062a\\u0627\\u0628\\u0639\\u0629 \\u0634\\u0647\\u0631\\u064a\\u0629\",\"quantity\":12,\"rate\":1500,\"amount\":18000}]',54000.00,14.00,7560.00,61560.00,'EGP','draft','2025-12-29','2026-01-27','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(8,NULL,'PROP-2026-0307',10,'دينا محسن حامد','dina@elearning-edu.eg','+20 109 012 3456','الجيزة، مصر - الدقي','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 - \\u0645\\u0631\\u062d\\u0644\\u0629 \\u0623\\u0648\\u0644\\u0649\",\"quantity\":1,\"rate\":80000,\"amount\":80000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":60000,\"amount\":60000}]',140000.00,14.00,19600.00,159600.00,'EGP','sent','2026-01-24','2026-02-15','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(9,NULL,'PROP-2026-0308',6,'نادية رشيد كمال','nadia@integrated-systems.eg','+20 105 678 9012','القاهرة، مصر - المعادي','[{\"description\":\"\\u0639\\u0642\\u062f \\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":36000,\"amount\":36000},{\"description\":\"\\u0645\\u062a\\u0627\\u0628\\u0639\\u0629 \\u0634\\u0647\\u0631\\u064a\\u0629\",\"quantity\":12,\"rate\":1500,\"amount\":18000}]',54000.00,14.00,7560.00,61560.00,'EGP','draft','2026-01-01','2026-02-02','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(10,NULL,'PROP-2026-0309',5,'يوسف علي محمود','youssef@medical-services.com','+20 104 567 8901','المنصورة، مصر - شارع الجلاء','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 - \\u0645\\u0631\\u062d\\u0644\\u0629 \\u0623\\u0648\\u0644\\u0649\",\"quantity\":1,\"rate\":80000,\"amount\":80000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":60000,\"amount\":60000}]',140000.00,14.00,19600.00,159600.00,'EGP','draft','2026-03-15','2026-04-21','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(11,NULL,'PROP-2026-0310',2,'سارة أحمد إبراهيم','sara@modern-construction.com','+20 101 234 5678','الإسكندرية، مصر - كورنيش البحر 45','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 - \\u0645\\u0631\\u062d\\u0644\\u0629 \\u0623\\u0648\\u0644\\u0649\",\"quantity\":1,\"rate\":80000,\"amount\":80000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":60000,\"amount\":60000}]',140000.00,14.00,19600.00,159600.00,'EGP','accepted','2026-01-19','2026-02-17','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(12,NULL,'PROP-2026-0311',3,'محمد خالد حسن','mohamed.khaled@email.com','+20 102 345 6789','الجيزة، مصر - شارع الهرم','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 - \\u0645\\u0631\\u062d\\u0644\\u0629 \\u0623\\u0648\\u0644\\u0649\",\"quantity\":1,\"rate\":80000,\"amount\":80000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":60000,\"amount\":60000}]',140000.00,14.00,19600.00,159600.00,'EGP','accepted','2026-01-28','2026-03-14','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(13,NULL,'PROP-2026-0312',13,'وليد ناصر محمد','waleed.nasser@gmail.com','+20 112 345 6780','المنصورة، مصر','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 - \\u0645\\u0631\\u062d\\u0644\\u0629 \\u0623\\u0648\\u0644\\u0649\",\"quantity\":1,\"rate\":80000,\"amount\":80000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":60000,\"amount\":60000}]',140000.00,14.00,19600.00,159600.00,'EGP','sent','2026-01-28','2026-02-21','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(14,NULL,'PROP-2026-0313',17,'ياسر محمود إسماعيل','yasser@transport-co.eg','+20 116 789 0124','الإسكندرية، مصر - برج العرب','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 - \\u0645\\u0631\\u062d\\u0644\\u0629 \\u0623\\u0648\\u0644\\u0649\",\"quantity\":1,\"rate\":80000,\"amount\":80000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":60000,\"amount\":60000}]',140000.00,14.00,19600.00,159600.00,'EGP','rejected','2026-01-27','2026-02-20','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(15,NULL,'PROP-2026-0314',13,'وليد ناصر محمد','waleed.nasser@gmail.com','+20 112 345 6780','المنصورة، مصر','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 - \\u0645\\u0631\\u062d\\u0644\\u0629 \\u0623\\u0648\\u0644\\u0649\",\"quantity\":1,\"rate\":80000,\"amount\":80000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":60000,\"amount\":60000}]',140000.00,14.00,19600.00,159600.00,'EGP','rejected','2026-03-10','2026-04-22','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(16,NULL,'PROP-2026-0315',5,'يوسف علي محمود','youssef@medical-services.com','+20 104 567 8901','المنصورة، مصر - شارع الجلاء','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 - \\u0645\\u0631\\u062d\\u0644\\u0629 \\u0623\\u0648\\u0644\\u0649\",\"quantity\":1,\"rate\":80000,\"amount\":80000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":60000,\"amount\":60000}]',140000.00,14.00,19600.00,159600.00,'EGP','draft','2026-02-09','2026-02-26','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(17,NULL,'PROP-2026-0316',15,'شريف عبدالرحمن','sherif@electronics-factory.eg','+20 114 567 8902','العاشر من رمضان، مصر','[{\"description\":\"\\u0639\\u0642\\u062f \\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":36000,\"amount\":36000},{\"description\":\"\\u0645\\u062a\\u0627\\u0628\\u0639\\u0629 \\u0634\\u0647\\u0631\\u064a\\u0629\",\"quantity\":12,\"rate\":1500,\"amount\":18000}]',54000.00,14.00,7560.00,61560.00,'EGP','sent','2026-02-22','2026-03-20','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(18,NULL,'PROP-2026-0317',3,'محمد خالد حسن','mohamed.khaled@email.com','+20 102 345 6789','الجيزة، مصر - شارع الهرم','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 - \\u0645\\u0631\\u062d\\u0644\\u0629 \\u0623\\u0648\\u0644\\u0649\",\"quantity\":1,\"rate\":80000,\"amount\":80000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":60000,\"amount\":60000}]',140000.00,14.00,19600.00,159600.00,'EGP','rejected','2026-03-05','2026-04-02','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(19,NULL,'PROP-2026-0318',10,'دينا محسن حامد','dina@elearning-edu.eg','+20 109 012 3456','الجيزة، مصر - الدقي','[{\"description\":\"\\u0639\\u0642\\u062f \\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629\",\"quantity\":1,\"rate\":36000,\"amount\":36000},{\"description\":\"\\u0645\\u062a\\u0627\\u0628\\u0639\\u0629 \\u0634\\u0647\\u0631\\u064a\\u0629\",\"quantity\":12,\"rate\":1500,\"amount\":18000}]',54000.00,14.00,7560.00,61560.00,'EGP','draft','2026-01-28','2026-03-01','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(20,NULL,'PROP-2026-0319',15,'شريف عبدالرحمن','sherif@electronics-factory.eg','+20 114 567 8902','العاشر من رمضان، مصر','[{\"description\":\"\\u0645\\u0631\\u0627\\u062c\\u0639\\u0629 \\u0633\\u0646\\u0648\\u064a\\u0629 - \\u0645\\u0631\\u062d\\u0644\\u0629 \\u0623\\u0648\\u0644\\u0649\",\"quantity\":1,\"rate\":80000,\"amount\":80000},{\"description\":\"\\u0625\\u0639\\u062f\\u0627\\u062f \\u0625\\u0642\\u0631\\u0627\\u0631 \\u0636\\u0631\\u064a\\u0628\\u064a\",\"quantity\":1,\"rate\":60000,\"amount\":60000}]',140000.00,14.00,19600.00,159600.00,'EGP','accepted','2026-02-15','2026-03-11','عرض مقترح خدمات',NULL,2,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL);
/*!40000 ALTER TABLE `proposals` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `push_subscriptions`
--

DROP TABLE IF EXISTS `push_subscriptions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `push_subscriptions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `subscribable_type` varchar(255) NOT NULL,
  `subscribable_id` bigint(20) unsigned NOT NULL,
  `endpoint` varchar(500) NOT NULL,
  `public_key` varchar(255) DEFAULT NULL,
  `auth_token` varchar(255) DEFAULT NULL,
  `content_encoding` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `push_subscriptions_endpoint_unique` (`endpoint`),
  KEY `push_subscriptions_subscribable_morph_idx` (`subscribable_type`,`subscribable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `push_subscriptions`
--

LOCK TABLES `push_subscriptions` WRITE;
/*!40000 ALTER TABLE `push_subscriptions` DISABLE KEYS */;
/*!40000 ALTER TABLE `push_subscriptions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `qr_codes`
--

DROP TABLE IF EXISTS `qr_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `qr_codes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `content` text NOT NULL COMMENT 'The message/data encoded in QR',
  `type` enum('text','url','wifi','phone','sms','whatsapp','skype','upi','email','vcard') NOT NULL DEFAULT 'text',
  `status` enum('active','inactive','expired') NOT NULL DEFAULT 'active',
  `logo_path` varchar(255) DEFAULT NULL,
  `logo_size` smallint(5) unsigned NOT NULL DEFAULT 50 COMMENT 'Logo size percentage',
  `size` smallint(5) unsigned NOT NULL DEFAULT 200 COMMENT 'QR code size in pixels',
  `margin` smallint(5) unsigned NOT NULL DEFAULT 10 COMMENT 'QR code margin',
  `background_color` varchar(7) NOT NULL DEFAULT '#FFFFFF',
  `foreground_color` varchar(7) NOT NULL DEFAULT '#000000',
  `qr_image_path` varchar(255) DEFAULT NULL COMMENT 'Path to generated QR image',
  `scans_count` int(10) unsigned NOT NULL DEFAULT 0,
  `last_scanned_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `qr_codes_status_index` (`status`),
  KEY `qr_codes_type_index` (`type`),
  KEY `qr_codes_user_id_status_index` (`user_id`,`status`),
  KEY `qr_codes_tenant_id_index` (`tenant_id`),
  CONSTRAINT `qr_codes_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `qr_codes_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `qr_codes`
--

LOCK TABLES `qr_codes` WRITE;
/*!40000 ALTER TABLE `qr_codes` DISABLE KEYS */;
INSERT INTO `qr_codes` VALUES (1,NULL,1,'موقع الشركة','https://dar-elkhebra.rootk-eg.com','url','active',NULL,50,200,10,'#FFFFFF','#000000',NULL,245,'2026-03-21 07:49:58',NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(2,NULL,1,'معلومات الاتصال','+966501234567','phone','active',NULL,50,200,10,'#FFFFFF','#000000',NULL,189,'2026-03-20 07:49:58',NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(3,NULL,1,'شبكة الواي فاي','WIFI:T:WPA;S:DarElkhebraCRM;P:password123;;','wifi','inactive',NULL,50,250,15,'#FFFFFF','#333333',NULL,67,'2026-03-16 07:49:58',NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(4,NULL,1,'واتساب الدعم الفني','https://wa.me/966501234567','whatsapp','active',NULL,50,200,10,'#FFFFFF','#25D366',NULL,423,'2026-03-25 07:49:58',NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(5,NULL,1,'البريد الإلكتروني','mailto:info@dar-elkhebra.com','email','active',NULL,50,180,10,'#FFFFFF','#000000',NULL,156,'2026-03-23 07:49:58',NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(6,NULL,1,'رسالة ترحيب','مرحباً بكم في نظام دار الخبرة لإدارة العملاء','text','active',NULL,50,200,10,'#F5F5F5','#997B1B',NULL,89,'2026-03-19 07:49:58',NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(7,NULL,1,'صفحة المنتجات','https://dar-elkhebra.rootk-eg.com/products','url','expired',NULL,50,200,10,'#FFFFFF','#000000',NULL,34,'2026-02-24 07:49:58','2026-03-21 07:49:58',NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(8,NULL,1,'رقم خدمة العملاء','SMSTO:920001234:مرحباً، أحتاج مساعدة','sms','active',NULL,50,220,12,'#FFFFFF','#0066CC',NULL,112,'2026-03-24 07:49:58',NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL);
/*!40000 ALTER TABLE `qr_codes` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reconciliations`
--

DROP TABLE IF EXISTS `reconciliations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reconciliations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `reconciliation_type` enum('Bank','Customer','Vendor','Account') NOT NULL,
  `reconciliation_date` date NOT NULL,
  `entity_type` varchar(255) DEFAULT NULL,
  `entity_id` bigint(20) unsigned DEFAULT NULL,
  `account_id` bigint(20) unsigned DEFAULT NULL,
  `system_balance` decimal(15,2) NOT NULL,
  `actual_balance` decimal(15,2) NOT NULL,
  `difference` decimal(15,2) NOT NULL,
  `status` enum('Pending','Reconciled','Adjustments Needed') NOT NULL DEFAULT 'Pending',
  `reconciled_by` bigint(20) unsigned DEFAULT NULL,
  `reconciled_at` datetime DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `reconciliations_account_id_foreign` (`account_id`),
  KEY `reconciliations_reconciled_by_foreign` (`reconciled_by`),
  KEY `reconciliations_reconciliation_date_status_index` (`reconciliation_date`,`status`),
  KEY `reconciliations_entity_type_entity_id_index` (`entity_type`,`entity_id`),
  KEY `reconciliations_tenant_id_index` (`tenant_id`),
  CONSTRAINT `reconciliations_account_id_foreign` FOREIGN KEY (`account_id`) REFERENCES `chart_of_accounts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reconciliations_reconciled_by_foreign` FOREIGN KEY (`reconciled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reconciliations_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reconciliations`
--

LOCK TABLES `reconciliations` WRITE;
/*!40000 ALTER TABLE `reconciliations` DISABLE KEYS */;
/*!40000 ALTER TABLE `reconciliations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `request_approvals`
--

DROP TABLE IF EXISTS `request_approvals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `request_approvals` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `approvable_type` varchar(255) NOT NULL,
  `approvable_id` bigint(20) unsigned NOT NULL,
  `approval_level` enum('hr','admin') NOT NULL,
  `action` enum('approved','rejected') NOT NULL,
  `approved_by` bigint(20) unsigned NOT NULL,
  `notes` text DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `approved_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `request_approvals_approvable_type_approvable_id_index` (`approvable_type`,`approvable_id`),
  KEY `request_approvals_approved_by_foreign` (`approved_by`),
  KEY `request_approvals_approval_level_action_index` (`approval_level`,`action`),
  KEY `request_approvals_tenant_id_index` (`tenant_id`),
  CONSTRAINT `request_approvals_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `request_approvals_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `request_approvals`
--

LOCK TABLES `request_approvals` WRITE;
/*!40000 ALTER TABLE `request_approvals` DISABLE KEYS */;
/*!40000 ALTER TABLE `request_approvals` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roadmap_milestones`
--

DROP TABLE IF EXISTS `roadmap_milestones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roadmap_milestones` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `roadmap_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `target_date` date NOT NULL,
  `progress` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `status` enum('pending','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending',
  `order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `roadmap_milestones_roadmap_id_index` (`roadmap_id`),
  KEY `roadmap_milestones_status_index` (`status`),
  KEY `roadmap_milestones_tenant_id_index` (`tenant_id`),
  CONSTRAINT `roadmap_milestones_roadmap_id_foreign` FOREIGN KEY (`roadmap_id`) REFERENCES `roadmaps` (`id`) ON DELETE CASCADE,
  CONSTRAINT `roadmap_milestones_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roadmap_milestones`
--

LOCK TABLES `roadmap_milestones` WRITE;
/*!40000 ALTER TABLE `roadmap_milestones` DISABLE KEYS */;
/*!40000 ALTER TABLE `roadmap_milestones` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roadmap_phases`
--

DROP TABLE IF EXISTS `roadmap_phases`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roadmap_phases` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `roadmap_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `target_date` date NOT NULL,
  `progress` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `status` enum('pending','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending',
  `order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `roadmap_phases_roadmap_id_index` (`roadmap_id`),
  KEY `roadmap_phases_status_index` (`status`),
  KEY `roadmap_phases_roadmap_id_order_index` (`roadmap_id`,`order`),
  KEY `roadmap_phases_tenant_id_index` (`tenant_id`),
  CONSTRAINT `roadmap_phases_roadmap_id_foreign` FOREIGN KEY (`roadmap_id`) REFERENCES `roadmaps` (`id`) ON DELETE CASCADE,
  CONSTRAINT `roadmap_phases_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roadmap_phases`
--

LOCK TABLES `roadmap_phases` WRITE;
/*!40000 ALTER TABLE `roadmap_phases` DISABLE KEYS */;
INSERT INTO `roadmap_phases` VALUES (1,NULL,1,'الربع الأول - التخطيط والتحضير','مرحلة التخطيط والتحضير للتوسع','2026-06-26',20,'in_progress',1,'2026-03-26 07:49:55','2026-03-26 07:49:56'),(2,NULL,1,'الربع الثاني - التنفيذ الأولي','بدء التنفيذ الفعلي للتوسع','2026-09-26',35,'in_progress',2,'2026-03-26 07:49:55','2026-03-26 07:49:56'),(3,NULL,1,'الربع الثالث - التوسع الكامل','إكمال التوسع في جميع المجالات','2026-12-26',11,'in_progress',3,'2026-03-26 07:49:55','2026-03-26 07:49:56'),(4,NULL,1,'الربع الرابع - التقييم والتحسين','تقييم النتائج وتحسين الأداء','2027-03-26',23,'in_progress',4,'2026-03-26 07:49:55','2026-03-26 07:49:56'),(5,NULL,2,'تحليل العمليات الحالية','تحليل شامل للعمليات الحالية وتحديد نقاط التحسين','2026-04-26',30,'in_progress',1,'2026-03-26 07:49:55','2026-03-26 07:49:56'),(6,NULL,2,'تطبيق التحسينات','تنفيذ التحسينات المخطط لها','2026-06-26',16,'in_progress',2,'2026-03-26 07:49:55','2026-03-26 07:49:56'),(7,NULL,2,'المراقبة والتقييم','مراقبة النتائج وتقييم فعالية التحسينات','2026-09-26',36,'in_progress',3,'2026-03-26 07:49:55','2026-03-26 07:49:56'),(8,NULL,3,'تخطيط الرقمنة','تحديد البرامج المحاسبية وأرشفة المستندات المطلوبة','2026-05-26',22,'in_progress',1,'2026-03-26 07:49:55','2026-03-26 07:49:56'),(9,NULL,3,'التنفيذ','تطبيق البرامج وأرشفة المستندات','2026-07-26',25,'in_progress',2,'2026-03-26 07:49:55','2026-03-26 07:49:56'),(10,NULL,3,'الاختبار والتدريب','اختبار الأنظمة وتدريب الفريق على البرامج المحاسبية','2026-09-26',45,'in_progress',3,'2026-03-26 07:49:55','2026-03-26 07:49:56'),(11,NULL,4,'مرحلة التخطيط','التخطيط التفصيلي للمشروع','2026-04-26',11,'in_progress',1,'2026-03-26 07:49:55','2026-03-26 07:49:56'),(12,NULL,4,'مرحلة التنفيذ','بدء التنفيذ الفعلي للمشروع','2026-06-26',21,'in_progress',2,'2026-03-26 07:49:55','2026-03-26 07:49:56'),(13,NULL,4,'مرحلة المراجعة والاختبار','مراجعة النتائج واختبار الجودة','2026-08-26',25,'in_progress',3,'2026-03-26 07:49:55','2026-03-26 07:49:56'),(14,NULL,4,'مرحلة التسليم','التسليم النهائي للمشروع','2026-09-26',34,'in_progress',4,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(15,NULL,5,'مرحلة التخطيط','التخطيط التفصيلي للمشروع','2026-04-26',20,'in_progress',1,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(16,NULL,5,'مرحلة التنفيذ','بدء التنفيذ الفعلي للمشروع','2026-06-26',27,'in_progress',2,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(17,NULL,5,'مرحلة المراجعة والاختبار','مراجعة النتائج واختبار الجودة','2026-08-26',38,'in_progress',3,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(18,NULL,5,'مرحلة التسليم','التسليم النهائي للمشروع','2026-09-26',23,'in_progress',4,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(19,NULL,6,'مرحلة التخطيط','التخطيط التفصيلي للمشروع','2026-04-26',21,'in_progress',1,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(20,NULL,6,'مرحلة التنفيذ','بدء التنفيذ الفعلي للمشروع','2026-06-26',29,'in_progress',2,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(21,NULL,6,'مرحلة المراجعة والاختبار','مراجعة النتائج واختبار الجودة','2026-08-26',17,'in_progress',3,'2026-03-26 07:49:56','2026-03-26 07:49:56'),(22,NULL,6,'مرحلة التسليم','التسليم النهائي للمشروع','2026-09-26',9,'in_progress',4,'2026-03-26 07:49:56','2026-03-26 07:49:56');
/*!40000 ALTER TABLE `roadmap_phases` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roadmap_task_assignees`
--

DROP TABLE IF EXISTS `roadmap_task_assignees`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roadmap_task_assignees` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `roadmap_task_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `assigned_by` bigint(20) unsigned DEFAULT NULL,
  `role` enum('primary','secondary') NOT NULL DEFAULT 'primary',
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roadmap_task_assignees_roadmap_task_id_user_id_unique` (`roadmap_task_id`,`user_id`),
  KEY `roadmap_task_assignees_assigned_by_foreign` (`assigned_by`),
  KEY `roadmap_task_assignees_roadmap_task_id_index` (`roadmap_task_id`),
  KEY `roadmap_task_assignees_user_id_index` (`user_id`),
  KEY `roadmap_task_assignees_tenant_id_index` (`tenant_id`),
  CONSTRAINT `roadmap_task_assignees_assigned_by_foreign` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `roadmap_task_assignees_roadmap_task_id_foreign` FOREIGN KEY (`roadmap_task_id`) REFERENCES `roadmap_tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `roadmap_task_assignees_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `roadmap_task_assignees_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=128 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roadmap_task_assignees`
--

LOCK TABLES `roadmap_task_assignees` WRITE;
/*!40000 ALTER TABLE `roadmap_task_assignees` DISABLE KEYS */;
INSERT INTO `roadmap_task_assignees` VALUES (1,NULL,1,4,4,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(2,NULL,1,6,6,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(3,NULL,2,1,2,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(4,NULL,2,6,6,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(5,NULL,3,1,5,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(6,NULL,3,5,1,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(7,NULL,4,4,5,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(8,NULL,5,5,1,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(9,NULL,6,5,5,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(10,NULL,7,2,1,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(11,NULL,8,2,1,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(12,NULL,8,6,4,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(13,NULL,9,5,2,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(14,NULL,10,2,5,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(15,NULL,11,1,1,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(16,NULL,12,1,2,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(17,NULL,13,5,1,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(18,NULL,13,6,5,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(19,NULL,14,1,2,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(20,NULL,15,2,4,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(21,NULL,16,5,5,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(22,NULL,16,6,4,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(23,NULL,17,1,2,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(24,NULL,17,2,5,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(25,NULL,18,4,1,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(26,NULL,19,1,5,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(27,NULL,19,6,1,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(28,NULL,20,1,6,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(29,NULL,20,4,1,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(30,NULL,21,2,2,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(31,NULL,21,5,2,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(32,NULL,22,2,5,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(33,NULL,22,5,5,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(34,NULL,23,1,6,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(35,NULL,24,1,2,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(36,NULL,25,4,2,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(37,NULL,26,6,4,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(38,NULL,27,1,5,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(39,NULL,28,4,5,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(40,NULL,29,2,2,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(41,NULL,30,1,1,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(42,NULL,31,2,4,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(43,NULL,32,1,5,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(44,NULL,33,1,5,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(45,NULL,34,5,2,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(46,NULL,35,5,4,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(47,NULL,36,4,2,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(48,NULL,36,5,2,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(49,NULL,37,5,4,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(50,NULL,38,2,2,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(51,NULL,38,4,4,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(52,NULL,39,2,6,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(53,NULL,40,6,4,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(54,NULL,41,4,4,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(55,NULL,42,1,4,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(56,NULL,42,4,1,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(57,NULL,43,4,6,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(58,NULL,44,4,4,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(59,NULL,45,6,5,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(60,NULL,46,2,4,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(61,NULL,46,5,1,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(62,NULL,47,2,2,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(63,NULL,47,6,2,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(64,NULL,48,1,2,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(65,NULL,48,5,5,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(66,NULL,49,5,1,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(67,NULL,50,6,4,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(68,NULL,51,6,5,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(69,NULL,52,1,2,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(70,NULL,52,6,5,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(71,NULL,53,5,4,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(72,NULL,54,6,5,'primary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(73,NULL,55,5,6,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(74,NULL,56,5,6,'secondary','2026-03-26 07:49:55','2026-03-26 07:49:55','2026-03-26 07:49:55'),(75,NULL,57,6,1,'secondary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(76,NULL,58,5,2,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(77,NULL,59,2,2,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(78,NULL,59,6,1,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(79,NULL,60,1,2,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(80,NULL,60,2,5,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(81,NULL,61,2,6,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(82,NULL,62,5,6,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(83,NULL,63,6,4,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(84,NULL,64,4,1,'secondary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(85,NULL,65,6,4,'secondary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(86,NULL,66,4,4,'secondary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(87,NULL,67,2,5,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(88,NULL,67,6,6,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(89,NULL,68,5,5,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(90,NULL,69,4,6,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(91,NULL,69,5,1,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(92,NULL,70,6,2,'secondary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(93,NULL,71,5,6,'secondary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(94,NULL,72,2,4,'secondary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(95,NULL,73,1,6,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(96,NULL,74,6,1,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(97,NULL,75,5,5,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(98,NULL,76,6,4,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(99,NULL,77,1,5,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(100,NULL,78,5,5,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(101,NULL,79,6,4,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(102,NULL,80,1,2,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(103,NULL,81,2,5,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(104,NULL,81,6,2,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(105,NULL,82,2,2,'secondary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(106,NULL,83,4,1,'secondary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(107,NULL,84,2,4,'secondary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(108,NULL,85,1,5,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(109,NULL,86,1,4,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(110,NULL,86,5,5,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(111,NULL,87,1,6,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(112,NULL,87,6,1,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(113,NULL,88,2,6,'secondary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(114,NULL,89,2,2,'secondary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(115,NULL,90,6,6,'secondary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(116,NULL,91,4,1,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(117,NULL,91,5,1,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(118,NULL,92,5,6,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(119,NULL,92,6,1,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(120,NULL,93,5,1,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(121,NULL,94,2,1,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(122,NULL,95,4,2,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(123,NULL,95,6,6,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(124,NULL,96,2,6,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(125,NULL,96,4,6,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(126,NULL,97,1,5,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56'),(127,NULL,98,6,1,'primary','2026-03-26 07:49:56','2026-03-26 07:49:56','2026-03-26 07:49:56');
/*!40000 ALTER TABLE `roadmap_task_assignees` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roadmap_tasks`
--

DROP TABLE IF EXISTS `roadmap_tasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roadmap_tasks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `roadmap_id` bigint(20) unsigned DEFAULT NULL,
  `phase_id` bigint(20) unsigned DEFAULT NULL,
  `parent_task_id` bigint(20) unsigned DEFAULT NULL,
  `task_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `progress` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `status` enum('todo','in_progress','review','completed','cancelled') NOT NULL DEFAULT 'todo',
  `start_date` date DEFAULT NULL,
  `due_date` date DEFAULT NULL,
  `priority` enum('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
  `order` int(11) NOT NULL DEFAULT 0,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `roadmap_tasks_task_id_foreign` (`task_id`),
  KEY `roadmap_tasks_created_by_foreign` (`created_by`),
  KEY `roadmap_tasks_roadmap_id_index` (`roadmap_id`),
  KEY `roadmap_tasks_phase_id_index` (`phase_id`),
  KEY `roadmap_tasks_parent_task_id_index` (`parent_task_id`),
  KEY `roadmap_tasks_status_index` (`status`),
  KEY `roadmap_tasks_priority_index` (`priority`),
  KEY `roadmap_tasks_roadmap_id_order_index` (`roadmap_id`,`order`),
  KEY `roadmap_tasks_phase_id_order_index` (`phase_id`,`order`),
  KEY `roadmap_tasks_tenant_id_index` (`tenant_id`),
  CONSTRAINT `roadmap_tasks_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `roadmap_tasks_parent_task_id_foreign` FOREIGN KEY (`parent_task_id`) REFERENCES `roadmap_tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `roadmap_tasks_phase_id_foreign` FOREIGN KEY (`phase_id`) REFERENCES `roadmap_phases` (`id`) ON DELETE CASCADE,
  CONSTRAINT `roadmap_tasks_roadmap_id_foreign` FOREIGN KEY (`roadmap_id`) REFERENCES `roadmaps` (`id`) ON DELETE CASCADE,
  CONSTRAINT `roadmap_tasks_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `roadmap_tasks_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=99 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roadmap_tasks`
--

LOCK TABLES `roadmap_tasks` WRITE;
/*!40000 ALTER TABLE `roadmap_tasks` DISABLE KEYS */;
INSERT INTO `roadmap_tasks` VALUES (1,NULL,1,1,NULL,NULL,'إعداد خطة العمل التفصيلية','إعداد خطة عمل شاملة ومفصلة',1,'todo','2026-03-26','2026-04-09','high',1,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(2,NULL,1,1,NULL,NULL,'تحديد الموارد المطلوبة','تحديد جميع الموارد البشرية والمادية المطلوبة',16,'todo','2026-04-02','2026-04-16','high',2,4,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(3,NULL,1,1,NULL,NULL,'إعداد الميزانية','إعداد ميزانية تفصيلية للمرحلة',44,'todo','2026-04-02','2026-04-09','medium',3,1,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(4,NULL,1,2,NULL,NULL,'بدء التنفيذ الفعلي','بدء تنفيذ الخطة الموضوعة',44,'todo','2026-04-26','2026-05-26','urgent',1,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(5,NULL,1,2,NULL,NULL,'متابعة التقدم','متابعة مستمرة لتقدم العمل',29,'todo','2026-04-26','2026-05-26','high',2,1,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(6,NULL,1,2,NULL,NULL,'حل المشاكل الطارئة','التعامل مع أي مشاكل أو تحديات',32,'todo','2026-04-26','2026-05-26','urgent',3,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(7,NULL,1,3,NULL,NULL,'مراجعة النتائج','مراجعة شاملة للنتائج المحققة',11,'todo','2026-07-26','2026-08-26','medium',1,6,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(8,NULL,1,3,NULL,NULL,'تقييم الأداء','تقييم أداء الفريق والعمليات',11,'todo','2026-07-26','2026-08-26','medium',2,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(9,NULL,1,4,NULL,NULL,'مراجعة النتائج','مراجعة شاملة للنتائج المحققة',15,'todo','2026-07-26','2026-08-26','medium',1,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(10,NULL,1,4,9,NULL,'تحضير المواد اللازمة','تحضير جميع المواد والمستندات المطلوبة',49,'in_progress','2026-07-26','2026-08-26','medium',1,6,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(11,NULL,1,4,9,NULL,'التنسيق مع الأطراف المعنية','التنسيق مع جميع الأطراف المعنية',48,'in_progress','2026-07-26','2026-08-26','high',2,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(12,NULL,1,4,9,NULL,'المراجعة النهائية','المراجعة النهائية قبل التنفيذ',72,'in_progress','2026-07-26','2026-08-26','medium',3,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(13,NULL,1,4,NULL,NULL,'تقييم الأداء','تقييم أداء الفريق والعمليات',30,'todo','2026-07-26','2026-08-26','medium',2,6,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(14,NULL,1,NULL,NULL,NULL,'اجتماع دوري مع الفريق','اجتماع أسبوعي لمتابعة التقدم',17,'in_progress','2026-03-26','2026-09-26','medium',1,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(15,NULL,1,NULL,NULL,NULL,'تحديث التقارير','تحديث التقارير الدورية',1,'in_progress','2026-03-26','2026-09-26','low',2,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(16,NULL,2,5,NULL,NULL,'إعداد خطة العمل التفصيلية','إعداد خطة عمل شاملة ومفصلة',11,'todo','2026-03-26','2026-04-09','high',1,4,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(17,NULL,2,5,NULL,NULL,'تحديد الموارد المطلوبة','تحديد جميع الموارد البشرية والمادية المطلوبة',34,'todo','2026-04-02','2026-04-16','high',2,4,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(18,NULL,2,5,NULL,NULL,'إعداد الميزانية','إعداد ميزانية تفصيلية للمرحلة',44,'todo','2026-04-02','2026-04-09','medium',3,4,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(19,NULL,2,6,NULL,NULL,'بدء التنفيذ الفعلي','بدء تنفيذ الخطة الموضوعة',26,'todo','2026-04-26','2026-05-26','urgent',1,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(20,NULL,2,6,NULL,NULL,'متابعة التقدم','متابعة مستمرة لتقدم العمل',20,'todo','2026-04-26','2026-05-26','high',2,6,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(21,NULL,2,6,NULL,NULL,'حل المشاكل الطارئة','التعامل مع أي مشاكل أو تحديات',2,'todo','2026-04-26','2026-05-26','urgent',3,1,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(22,NULL,2,7,NULL,NULL,'مراجعة النتائج','مراجعة شاملة للنتائج المحققة',38,'todo','2026-07-26','2026-08-26','medium',1,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(23,NULL,2,7,NULL,NULL,'تقييم الأداء','تقييم أداء الفريق والعمليات',33,'todo','2026-07-26','2026-08-26','medium',2,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(24,NULL,2,NULL,NULL,NULL,'اجتماع دوري مع الفريق','اجتماع أسبوعي لمتابعة التقدم',28,'in_progress','2026-03-26','2026-09-26','medium',1,4,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(25,NULL,2,NULL,NULL,NULL,'تحديث التقارير','تحديث التقارير الدورية',8,'in_progress','2026-03-26','2026-09-26','low',2,6,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(26,NULL,3,8,NULL,NULL,'إعداد خطة العمل التفصيلية','إعداد خطة عمل شاملة ومفصلة',47,'todo','2026-03-26','2026-04-09','high',1,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(27,NULL,3,8,26,NULL,'تحضير المواد اللازمة','تحضير جميع المواد والمستندات المطلوبة',8,'in_progress','2026-03-26','2026-04-09','medium',1,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(28,NULL,3,8,26,NULL,'التنسيق مع الأطراف المعنية','التنسيق مع جميع الأطراف المعنية',78,'in_progress','2026-03-26','2026-04-09','high',2,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(29,NULL,3,8,26,NULL,'المراجعة النهائية','المراجعة النهائية قبل التنفيذ',8,'in_progress','2026-03-26','2026-04-09','medium',3,4,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(30,NULL,3,8,NULL,NULL,'تحديد الموارد المطلوبة','تحديد جميع الموارد البشرية والمادية المطلوبة',8,'todo','2026-04-02','2026-04-16','high',2,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(31,NULL,3,8,NULL,NULL,'إعداد الميزانية','إعداد ميزانية تفصيلية للمرحلة',12,'todo','2026-04-02','2026-04-09','medium',3,6,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(32,NULL,3,9,NULL,NULL,'بدء التنفيذ الفعلي','بدء تنفيذ الخطة الموضوعة',3,'todo','2026-04-26','2026-05-26','urgent',1,6,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(33,NULL,3,9,32,NULL,'تحضير المواد اللازمة','تحضير جميع المواد والمستندات المطلوبة',46,'in_progress','2026-04-26','2026-05-26','medium',1,1,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(34,NULL,3,9,32,NULL,'التنسيق مع الأطراف المعنية','التنسيق مع جميع الأطراف المعنية',59,'in_progress','2026-04-26','2026-05-26','high',2,6,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(35,NULL,3,9,32,NULL,'المراجعة النهائية','المراجعة النهائية قبل التنفيذ',35,'in_progress','2026-04-26','2026-05-26','medium',3,4,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(36,NULL,3,9,NULL,NULL,'متابعة التقدم','متابعة مستمرة لتقدم العمل',34,'todo','2026-04-26','2026-05-26','high',2,4,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(37,NULL,3,9,NULL,NULL,'حل المشاكل الطارئة','التعامل مع أي مشاكل أو تحديات',39,'todo','2026-04-26','2026-05-26','urgent',3,4,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(38,NULL,3,10,NULL,NULL,'مراجعة النتائج','مراجعة شاملة للنتائج المحققة',44,'todo','2026-07-26','2026-08-26','medium',1,6,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(39,NULL,3,10,38,NULL,'تحضير المواد اللازمة','تحضير جميع المواد والمستندات المطلوبة',4,'in_progress','2026-07-26','2026-08-26','medium',1,1,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(40,NULL,3,10,38,NULL,'التنسيق مع الأطراف المعنية','التنسيق مع جميع الأطراف المعنية',2,'in_progress','2026-07-26','2026-08-26','high',2,1,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(41,NULL,3,10,38,NULL,'المراجعة النهائية','المراجعة النهائية قبل التنفيذ',18,'in_progress','2026-07-26','2026-08-26','medium',3,4,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(42,NULL,3,10,NULL,NULL,'تقييم الأداء','تقييم أداء الفريق والعمليات',45,'todo','2026-07-26','2026-08-26','medium',2,1,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(43,NULL,3,NULL,NULL,NULL,'اجتماع دوري مع الفريق','اجتماع أسبوعي لمتابعة التقدم',30,'in_progress','2026-03-26','2026-09-26','medium',1,4,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(44,NULL,3,NULL,NULL,NULL,'تحديث التقارير','تحديث التقارير الدورية',26,'in_progress','2026-03-26','2026-09-26','low',2,1,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(45,NULL,4,11,NULL,NULL,'إعداد خطة العمل التفصيلية','إعداد خطة عمل شاملة ومفصلة',11,'todo','2026-03-26','2026-04-09','high',1,4,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(46,NULL,4,11,NULL,NULL,'تحديد الموارد المطلوبة','تحديد جميع الموارد البشرية والمادية المطلوبة',16,'todo','2026-04-02','2026-04-16','high',2,4,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(47,NULL,4,11,NULL,NULL,'إعداد الميزانية','إعداد ميزانية تفصيلية للمرحلة',5,'todo','2026-04-02','2026-04-09','medium',3,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(48,NULL,4,12,NULL,NULL,'بدء التنفيذ الفعلي','بدء تنفيذ الخطة الموضوعة',34,'todo','2026-04-26','2026-05-26','urgent',1,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(49,NULL,4,12,48,NULL,'تحضير المواد اللازمة','تحضير جميع المواد والمستندات المطلوبة',40,'in_progress','2026-04-26','2026-05-26','medium',1,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(50,NULL,4,12,48,NULL,'التنسيق مع الأطراف المعنية','التنسيق مع جميع الأطراف المعنية',19,'in_progress','2026-04-26','2026-05-26','high',2,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(51,NULL,4,12,48,NULL,'المراجعة النهائية','المراجعة النهائية قبل التنفيذ',58,'in_progress','2026-04-26','2026-05-26','medium',3,6,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(52,NULL,4,12,NULL,NULL,'متابعة التقدم','متابعة مستمرة لتقدم العمل',22,'todo','2026-04-26','2026-05-26','high',2,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(53,NULL,4,12,NULL,NULL,'حل المشاكل الطارئة','التعامل مع أي مشاكل أو تحديات',6,'todo','2026-04-26','2026-05-26','urgent',3,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(54,NULL,4,13,NULL,NULL,'مراجعة النتائج','مراجعة شاملة للنتائج المحققة',20,'todo','2026-07-26','2026-08-26','medium',1,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(55,NULL,4,13,54,NULL,'تحضير المواد اللازمة','تحضير جميع المواد والمستندات المطلوبة',58,'in_progress','2026-07-26','2026-08-26','medium',1,6,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(56,NULL,4,13,54,NULL,'التنسيق مع الأطراف المعنية','التنسيق مع جميع الأطراف المعنية',57,'in_progress','2026-07-26','2026-08-26','high',2,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(57,NULL,4,13,54,NULL,'المراجعة النهائية','المراجعة النهائية قبل التنفيذ',62,'in_progress','2026-07-26','2026-08-26','medium',3,4,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(58,NULL,4,13,NULL,NULL,'تقييم الأداء','تقييم أداء الفريق والعمليات',29,'todo','2026-07-26','2026-08-26','medium',2,5,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(59,NULL,4,14,NULL,NULL,'مراجعة النتائج','مراجعة شاملة للنتائج المحققة',49,'todo','2026-07-26','2026-08-26','medium',1,6,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(60,NULL,4,14,NULL,NULL,'تقييم الأداء','تقييم أداء الفريق والعمليات',19,'todo','2026-07-26','2026-08-26','medium',2,5,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(61,NULL,4,NULL,NULL,NULL,'اجتماع دوري مع الفريق','اجتماع أسبوعي لمتابعة التقدم',9,'in_progress','2026-03-26','2026-09-26','medium',1,2,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(62,NULL,4,NULL,NULL,NULL,'تحديث التقارير','تحديث التقارير الدورية',5,'in_progress','2026-03-26','2026-09-26','low',2,4,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(63,NULL,5,15,NULL,NULL,'إعداد خطة العمل التفصيلية','إعداد خطة عمل شاملة ومفصلة',21,'todo','2026-03-26','2026-04-09','high',1,6,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(64,NULL,5,15,63,NULL,'تحضير المواد اللازمة','تحضير جميع المواد والمستندات المطلوبة',53,'in_progress','2026-03-26','2026-04-09','medium',1,1,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(65,NULL,5,15,63,NULL,'التنسيق مع الأطراف المعنية','التنسيق مع جميع الأطراف المعنية',30,'in_progress','2026-03-26','2026-04-09','high',2,2,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(66,NULL,5,15,63,NULL,'المراجعة النهائية','المراجعة النهائية قبل التنفيذ',35,'in_progress','2026-03-26','2026-04-09','medium',3,1,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(67,NULL,5,15,NULL,NULL,'تحديد الموارد المطلوبة','تحديد جميع الموارد البشرية والمادية المطلوبة',21,'todo','2026-04-02','2026-04-16','high',2,6,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(68,NULL,5,15,NULL,NULL,'إعداد الميزانية','إعداد ميزانية تفصيلية للمرحلة',18,'todo','2026-04-02','2026-04-09','medium',3,6,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(69,NULL,5,16,NULL,NULL,'بدء التنفيذ الفعلي','بدء تنفيذ الخطة الموضوعة',35,'todo','2026-04-26','2026-05-26','urgent',1,6,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(70,NULL,5,16,69,NULL,'تحضير المواد اللازمة','تحضير جميع المواد والمستندات المطلوبة',5,'in_progress','2026-04-26','2026-05-26','medium',1,2,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(71,NULL,5,16,69,NULL,'التنسيق مع الأطراف المعنية','التنسيق مع جميع الأطراف المعنية',41,'in_progress','2026-04-26','2026-05-26','high',2,4,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(72,NULL,5,16,69,NULL,'المراجعة النهائية','المراجعة النهائية قبل التنفيذ',3,'in_progress','2026-04-26','2026-05-26','medium',3,6,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(73,NULL,5,16,NULL,NULL,'متابعة التقدم','متابعة مستمرة لتقدم العمل',42,'todo','2026-04-26','2026-05-26','high',2,2,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(74,NULL,5,16,NULL,NULL,'حل المشاكل الطارئة','التعامل مع أي مشاكل أو تحديات',5,'todo','2026-04-26','2026-05-26','urgent',3,1,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(75,NULL,5,17,NULL,NULL,'مراجعة النتائج','مراجعة شاملة للنتائج المحققة',41,'todo','2026-07-26','2026-08-26','medium',1,4,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(76,NULL,5,17,NULL,NULL,'تقييم الأداء','تقييم أداء الفريق والعمليات',35,'todo','2026-07-26','2026-08-26','medium',2,6,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(77,NULL,5,18,NULL,NULL,'مراجعة النتائج','مراجعة شاملة للنتائج المحققة',24,'todo','2026-07-26','2026-08-26','medium',1,4,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(78,NULL,5,18,NULL,NULL,'تقييم الأداء','تقييم أداء الفريق والعمليات',21,'todo','2026-07-26','2026-08-26','medium',2,1,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(79,NULL,5,NULL,NULL,NULL,'اجتماع دوري مع الفريق','اجتماع أسبوعي لمتابعة التقدم',20,'in_progress','2026-03-26','2026-09-26','medium',1,2,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(80,NULL,5,NULL,NULL,NULL,'تحديث التقارير','تحديث التقارير الدورية',30,'in_progress','2026-03-26','2026-09-26','low',2,5,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(81,NULL,6,19,NULL,NULL,'إعداد خطة العمل التفصيلية','إعداد خطة عمل شاملة ومفصلة',11,'todo','2026-03-26','2026-04-09','high',1,1,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(82,NULL,6,19,81,NULL,'تحضير المواد اللازمة','تحضير جميع المواد والمستندات المطلوبة',11,'in_progress','2026-03-26','2026-04-09','medium',1,6,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(83,NULL,6,19,81,NULL,'التنسيق مع الأطراف المعنية','التنسيق مع جميع الأطراف المعنية',4,'in_progress','2026-03-26','2026-04-09','high',2,6,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(84,NULL,6,19,81,NULL,'المراجعة النهائية','المراجعة النهائية قبل التنفيذ',18,'in_progress','2026-03-26','2026-04-09','medium',3,6,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(85,NULL,6,19,NULL,NULL,'تحديد الموارد المطلوبة','تحديد جميع الموارد البشرية والمادية المطلوبة',11,'todo','2026-04-02','2026-04-16','high',2,6,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(86,NULL,6,19,NULL,NULL,'إعداد الميزانية','إعداد ميزانية تفصيلية للمرحلة',41,'todo','2026-04-02','2026-04-09','medium',3,2,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(87,NULL,6,20,NULL,NULL,'بدء التنفيذ الفعلي','بدء تنفيذ الخطة الموضوعة',48,'todo','2026-04-26','2026-05-26','urgent',1,6,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(88,NULL,6,20,87,NULL,'تحضير المواد اللازمة','تحضير جميع المواد والمستندات المطلوبة',37,'in_progress','2026-04-26','2026-05-26','medium',1,6,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(89,NULL,6,20,87,NULL,'التنسيق مع الأطراف المعنية','التنسيق مع جميع الأطراف المعنية',75,'in_progress','2026-04-26','2026-05-26','high',2,1,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(90,NULL,6,20,87,NULL,'المراجعة النهائية','المراجعة النهائية قبل التنفيذ',32,'in_progress','2026-04-26','2026-05-26','medium',3,6,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(91,NULL,6,20,NULL,NULL,'متابعة التقدم','متابعة مستمرة لتقدم العمل',31,'todo','2026-04-26','2026-05-26','high',2,6,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(92,NULL,6,20,NULL,NULL,'حل المشاكل الطارئة','التعامل مع أي مشاكل أو تحديات',7,'todo','2026-04-26','2026-05-26','urgent',3,5,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(93,NULL,6,21,NULL,NULL,'مراجعة النتائج','مراجعة شاملة للنتائج المحققة',3,'todo','2026-07-26','2026-08-26','medium',1,2,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(94,NULL,6,21,NULL,NULL,'تقييم الأداء','تقييم أداء الفريق والعمليات',30,'todo','2026-07-26','2026-08-26','medium',2,2,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(95,NULL,6,22,NULL,NULL,'مراجعة النتائج','مراجعة شاملة للنتائج المحققة',12,'todo','2026-07-26','2026-08-26','medium',1,1,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(96,NULL,6,22,NULL,NULL,'تقييم الأداء','تقييم أداء الفريق والعمليات',5,'todo','2026-07-26','2026-08-26','medium',2,1,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(97,NULL,6,NULL,NULL,NULL,'اجتماع دوري مع الفريق','اجتماع أسبوعي لمتابعة التقدم',23,'in_progress','2026-03-26','2026-09-26','medium',1,4,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL),(98,NULL,6,NULL,NULL,NULL,'تحديث التقارير','تحديث التقارير الدورية',15,'in_progress','2026-03-26','2026-09-26','low',2,2,'2026-03-26 07:49:56','2026-03-26 07:49:56',NULL);
/*!40000 ALTER TABLE `roadmap_tasks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roadmaps`
--

DROP TABLE IF EXISTS `roadmaps`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roadmaps` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `type` enum('company','project') NOT NULL DEFAULT 'project',
  `project_id` bigint(20) unsigned DEFAULT NULL,
  `status` enum('draft','active','completed','cancelled') NOT NULL DEFAULT 'draft',
  `progress` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `roadmaps_created_by_foreign` (`created_by`),
  KEY `roadmaps_project_id_index` (`project_id`),
  KEY `roadmaps_status_index` (`status`),
  KEY `roadmaps_tenant_id_index` (`tenant_id`),
  CONSTRAINT `roadmaps_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `roadmaps_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `roadmaps_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roadmaps`
--

LOCK TABLES `roadmaps` WRITE;
/*!40000 ALTER TABLE `roadmaps` DISABLE KEYS */;
INSERT INTO `roadmaps` VALUES (1,NULL,'خطة توسيع مكتب المحاسبة 2026','خطة استراتيجية لتوسيع نطاق عمل المكتب وزيادة قاعدة العملاء خلال عام 2026','company',NULL,'active',22,'2026-01-01','2026-12-31',1,'2026-03-26 07:49:55','2026-03-26 07:49:56',NULL),(2,NULL,'تحسين إجراءات المراجعة والمحاسبة','خطة لتحسين كفاءة إجراءات المراجعة وتوحيد النماذج والمراجع','company',NULL,'active',27,'2026-01-26','2026-07-26',1,'2026-03-26 07:49:55','2026-03-26 07:49:56',NULL),(3,NULL,'الرقمنة والبرامج المحاسبية','خطة لتحديث البرامج المحاسبية ورقمنة أرشفة المستندات','company',NULL,'active',31,'2026-04-26','2026-09-26',1,'2026-03-26 07:49:55','2026-03-26 07:49:56',NULL),(4,NULL,'خارطة زمنية - مراجعة سنوية - قوائم مالية','خطة تنفيذ مشروع مراجعة سنوية - قوائم مالية مع المراحل والمهام المطلوبة','project',1,'active',23,'2026-01-26','2026-07-26',1,'2026-03-26 07:49:55','2026-03-26 07:49:56',NULL),(5,NULL,'خارطة زمنية - إعداد إقرار ضريبي - شركة','خطة تنفيذ مشروع إعداد إقرار ضريبي - شركة مع المراحل والمهام المطلوبة','project',2,'active',27,'2026-04-02','2026-09-26',1,'2026-03-26 07:49:55','2026-03-26 07:49:56',NULL),(6,NULL,'خارطة زمنية - تدقيق داخلي','خطة تنفيذ مشروع تدقيق داخلي مع المراحل والمهام المطلوبة','project',3,'active',19,'2026-02-26','2026-05-26',1,'2026-03-26 07:49:55','2026-03-26 07:49:56',NULL);
/*!40000 ALTER TABLE `roadmaps` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `role_permission`
--

DROP TABLE IF EXISTS `role_permission`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `role_permission` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `role_id` bigint(20) unsigned NOT NULL,
  `permission_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `role_permission_role_id_permission_id_unique` (`role_id`,`permission_id`),
  KEY `role_permission_role_id_index` (`role_id`),
  KEY `role_permission_permission_id_index` (`permission_id`),
  CONSTRAINT `role_permission_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `role_permission_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=1054 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `role_permission`
--

LOCK TABLES `role_permission` WRITE;
/*!40000 ALTER TABLE `role_permission` DISABLE KEYS */;
INSERT INTO `role_permission` VALUES (1,1,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(2,1,2,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(3,1,3,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(4,1,4,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(5,1,5,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(6,1,6,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(7,1,7,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(8,1,8,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(9,1,9,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(10,1,10,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(11,1,11,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(12,1,12,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(13,1,13,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(14,1,14,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(15,1,15,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(16,1,16,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(17,1,17,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(18,1,18,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(19,1,19,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(20,1,20,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(21,1,21,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(22,1,22,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(23,1,23,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(24,1,24,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(25,1,25,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(26,1,26,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(27,1,27,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(28,1,28,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(29,1,29,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(30,1,30,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(31,1,31,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(32,1,32,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(33,1,33,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(34,1,34,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(35,1,35,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(36,1,36,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(37,1,37,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(38,1,38,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(39,1,39,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(40,1,40,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(41,1,41,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(42,1,42,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(43,1,43,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(44,1,44,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(45,1,45,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(46,1,46,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(47,1,47,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(48,1,48,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(49,1,49,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(50,1,50,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(51,1,51,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(52,1,52,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(53,1,53,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(54,1,54,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(55,1,55,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(56,1,56,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(57,1,57,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(58,1,58,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(59,1,59,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(60,1,60,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(61,1,61,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(62,1,62,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(63,1,63,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(64,1,64,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(65,1,65,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(66,1,66,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(67,1,67,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(68,1,68,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(69,1,69,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(70,1,70,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(71,1,71,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(72,1,72,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(73,1,73,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(74,1,74,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(75,1,75,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(76,1,76,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(77,1,77,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(78,1,78,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(79,1,79,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(80,1,80,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(81,1,81,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(82,1,82,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(83,1,83,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(84,1,84,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(85,1,85,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(86,1,86,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(87,1,87,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(88,1,88,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(89,1,89,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(90,1,90,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(91,1,91,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(92,1,92,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(93,1,93,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(94,1,94,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(95,1,95,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(96,1,96,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(97,1,97,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(98,1,98,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(99,1,99,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(100,1,100,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(101,1,101,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(102,1,102,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(103,1,103,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(104,1,104,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(105,1,105,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(106,1,106,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(107,1,107,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(108,1,108,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(109,1,109,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(110,1,110,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(111,1,111,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(112,1,112,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(113,1,113,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(114,1,114,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(115,1,115,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(116,1,116,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(117,1,117,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(118,1,118,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(119,1,119,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(120,1,120,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(121,1,121,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(122,1,122,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(123,1,123,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(124,1,124,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(125,1,125,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(126,1,126,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(127,1,127,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(128,1,128,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(129,1,129,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(130,1,130,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(131,1,131,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(132,1,132,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(133,1,133,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(134,1,134,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(135,1,135,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(136,1,136,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(137,1,137,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(138,1,138,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(139,1,139,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(140,1,140,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(141,1,141,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(142,1,142,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(143,1,143,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(144,1,144,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(145,1,145,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(146,1,146,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(147,1,147,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(148,1,148,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(149,1,149,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(150,1,150,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(151,1,151,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(152,1,152,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(153,1,153,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(154,1,154,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(155,1,155,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(156,1,156,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(157,1,157,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(158,1,158,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(159,1,159,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(160,1,160,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(161,1,161,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(162,1,162,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(163,1,163,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(164,1,164,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(165,1,165,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(166,1,166,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(167,1,167,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(168,1,168,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(169,1,169,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(170,1,170,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(171,1,171,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(172,1,172,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(173,1,173,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(174,1,174,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(175,1,175,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(176,1,176,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(177,1,177,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(178,1,178,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(179,1,179,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(180,1,180,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(181,1,181,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(182,1,182,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(183,1,183,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(184,1,184,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(185,1,185,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(186,1,186,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(187,1,187,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(188,1,188,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(189,1,189,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(190,1,190,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(191,1,191,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(192,1,192,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(193,1,193,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(194,1,194,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(195,1,195,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(196,1,196,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(197,1,197,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(198,1,198,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(199,1,199,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(200,1,200,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(201,1,201,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(202,1,202,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(203,1,203,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(204,1,204,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(205,1,205,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(206,1,206,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(207,1,207,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(208,1,208,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(209,1,209,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(210,1,210,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(211,1,211,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(212,1,212,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(213,1,213,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(214,1,214,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(215,1,215,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(216,1,216,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(217,1,217,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(218,1,218,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(219,1,219,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(220,1,220,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(221,1,221,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(222,1,222,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(223,1,223,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(224,1,224,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(225,1,225,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(226,1,226,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(227,1,227,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(228,1,228,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(229,1,229,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(230,1,230,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(231,1,231,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(232,1,232,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(233,1,233,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(234,1,234,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(235,1,235,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(236,1,236,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(237,1,237,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(238,1,238,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(239,1,239,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(240,1,240,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(241,1,241,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(242,1,242,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(243,1,243,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(244,2,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(245,2,2,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(246,2,3,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(247,2,4,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(248,2,5,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(249,2,7,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(250,2,8,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(251,2,9,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(252,2,10,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(253,2,11,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(254,2,12,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(255,2,13,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(256,2,14,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(257,2,15,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(258,2,16,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(259,2,17,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(260,2,18,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(261,2,19,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(262,2,20,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(263,2,21,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(264,2,22,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(265,2,23,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(266,2,24,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(267,2,25,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(268,2,26,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(269,2,27,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(270,2,28,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(271,2,29,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(272,2,30,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(273,2,31,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(274,2,32,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(275,2,33,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(276,2,34,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(277,2,35,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(278,2,36,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(279,2,37,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(280,2,39,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(281,2,40,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(282,2,41,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(283,2,42,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(284,2,43,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(285,2,44,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(286,2,45,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(287,2,46,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(288,2,47,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(289,2,48,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(290,2,49,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(291,2,50,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(292,2,51,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(293,2,52,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(294,2,53,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(295,2,54,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(296,2,55,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(297,2,56,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(298,2,57,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(299,2,58,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(300,2,59,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(301,2,60,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(302,2,61,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(303,2,62,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(304,2,63,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(305,2,64,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(306,2,65,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(307,2,66,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(308,2,67,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(309,2,68,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(310,2,69,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(311,2,70,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(312,2,71,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(313,2,72,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(314,2,73,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(315,2,74,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(316,2,75,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(317,2,76,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(318,2,77,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(319,2,78,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(320,2,79,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(321,2,80,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(322,2,81,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(323,2,82,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(324,2,83,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(325,2,84,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(326,2,85,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(327,2,86,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(328,2,87,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(329,2,88,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(330,2,89,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(331,2,90,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(332,2,91,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(333,2,92,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(334,2,93,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(335,2,94,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(336,2,95,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(337,2,96,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(338,2,97,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(339,2,98,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(340,2,99,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(341,2,100,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(342,2,101,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(343,2,102,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(344,2,103,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(345,2,104,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(346,2,105,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(347,2,106,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(348,2,107,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(349,2,108,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(350,2,109,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(351,2,110,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(352,2,111,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(353,2,112,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(354,2,113,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(355,2,114,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(356,2,115,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(357,2,116,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(358,2,117,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(359,2,118,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(360,2,119,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(361,2,120,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(362,2,121,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(363,2,122,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(364,2,123,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(365,2,124,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(366,2,125,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(367,2,126,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(368,2,127,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(369,2,128,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(370,2,129,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(371,2,130,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(372,2,131,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(373,2,132,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(374,2,133,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(375,2,134,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(376,2,135,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(377,2,136,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(378,2,137,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(379,2,138,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(380,2,139,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(381,2,140,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(382,2,141,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(383,2,142,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(384,2,143,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(385,2,144,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(386,2,145,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(387,2,146,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(388,2,147,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(389,2,148,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(390,2,149,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(391,2,150,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(392,2,151,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(393,2,152,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(394,2,153,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(395,2,154,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(396,2,155,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(397,2,156,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(398,2,157,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(399,2,158,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(400,2,159,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(401,2,160,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(402,2,161,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(403,2,162,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(404,2,163,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(405,2,164,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(406,2,165,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(407,2,166,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(408,2,167,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(409,2,168,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(410,2,169,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(411,2,170,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(412,2,171,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(413,2,172,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(414,2,173,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(415,2,174,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(416,2,175,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(417,2,176,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(418,2,177,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(419,2,178,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(420,2,179,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(421,2,180,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(422,2,181,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(423,2,182,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(424,2,183,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(425,2,184,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(426,2,185,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(427,2,186,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(428,2,187,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(429,2,188,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(430,2,189,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(431,2,190,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(432,2,191,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(433,2,192,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(434,2,193,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(435,2,194,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(436,2,195,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(437,2,196,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(438,2,197,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(439,2,198,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(440,2,199,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(441,2,200,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(442,2,201,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(443,2,202,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(444,2,203,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(445,2,204,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(446,2,205,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(447,2,206,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(448,2,207,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(449,2,209,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(450,2,210,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(451,2,211,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(452,2,212,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(453,2,213,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(454,2,214,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(455,2,215,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(456,2,216,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(457,2,217,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(458,2,218,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(459,2,219,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(460,2,220,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(461,2,221,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(462,2,222,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(463,2,223,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(464,2,224,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(465,2,225,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(466,2,226,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(467,2,227,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(468,2,228,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(469,2,233,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(470,2,234,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(471,2,235,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(472,2,236,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(473,2,237,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(474,2,238,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(475,2,239,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(476,2,240,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(477,2,241,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(478,2,242,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(479,2,243,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(480,4,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(481,4,2,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(482,4,3,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(483,4,5,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(484,4,7,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(485,4,9,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(486,4,10,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(487,4,12,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(488,4,13,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(489,4,14,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(490,4,15,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(491,4,17,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(492,4,18,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(493,4,19,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(494,4,20,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(495,4,22,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(496,4,23,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(497,4,24,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(498,4,25,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(499,4,27,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(500,4,28,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(501,4,29,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(502,4,30,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(503,4,32,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(504,4,33,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(505,4,34,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(506,4,35,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(507,4,37,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(508,4,39,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(509,4,40,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(510,4,41,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(511,4,43,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(512,4,44,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(513,4,45,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(514,4,46,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(515,4,48,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(516,4,49,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(517,4,50,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(518,4,51,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(519,4,53,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(520,4,54,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(521,4,55,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(522,4,56,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(523,4,57,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(524,4,60,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(525,4,61,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(526,4,62,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(527,4,64,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(528,4,65,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(529,4,66,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(530,4,67,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(531,4,68,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(532,4,69,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(533,4,70,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(534,4,73,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(535,4,74,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(536,4,75,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(537,4,77,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(538,4,78,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(539,4,80,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(540,4,81,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(541,4,83,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(542,4,84,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(543,4,85,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(544,4,86,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(545,4,88,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(546,4,89,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(547,4,90,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(548,4,91,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(549,4,92,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(550,4,95,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(551,4,96,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(552,4,97,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(553,4,98,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(554,4,100,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(555,4,101,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(556,4,102,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(557,4,105,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(558,4,106,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(559,4,107,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(560,4,110,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(561,4,111,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(562,4,112,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(563,4,114,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(564,4,115,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(565,4,116,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(566,4,117,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(567,4,119,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(568,4,120,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(569,4,121,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(570,4,123,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(571,4,124,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(572,4,125,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(573,4,127,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(574,4,128,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(575,4,129,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(576,4,131,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(577,4,132,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(578,4,133,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(579,4,135,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(580,4,136,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(581,4,137,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(582,4,140,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(583,4,141,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(584,4,142,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(585,4,144,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(586,4,145,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(587,4,146,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(588,4,148,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(589,4,149,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(590,4,151,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(591,4,154,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(592,4,155,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(593,4,156,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(594,4,157,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(595,4,158,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(596,4,159,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(597,4,160,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(598,4,163,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(599,4,164,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(600,4,165,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(601,4,167,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(602,4,168,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(603,4,169,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(604,4,171,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(605,4,172,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(606,4,173,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(607,4,175,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(608,4,176,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(609,4,177,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(610,4,178,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(611,4,179,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(612,4,180,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(613,4,182,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(614,4,183,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(615,4,184,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(616,4,185,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(617,4,188,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(618,4,189,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(619,4,190,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(620,4,192,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(621,4,193,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(622,4,194,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(623,4,195,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(624,4,197,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(625,4,198,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(626,4,199,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(627,4,200,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(628,4,202,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(629,4,203,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(630,4,204,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(631,4,205,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(632,4,206,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(633,4,207,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(634,4,210,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(635,4,212,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(636,4,213,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(637,4,214,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(638,4,215,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(639,4,216,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(640,4,217,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(641,4,223,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(642,4,224,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(643,4,241,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(644,4,242,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(645,4,243,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(646,3,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(647,3,2,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(648,3,3,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(649,3,5,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(650,3,7,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(651,3,9,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(652,3,10,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(653,3,12,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(654,3,13,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(655,3,14,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(656,3,15,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(657,3,17,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(658,3,18,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(659,3,19,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(660,3,20,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(661,3,22,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(662,3,23,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(663,3,24,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(664,3,25,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(665,3,27,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(666,3,28,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(667,3,29,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(668,3,30,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(669,3,32,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(670,3,33,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(671,3,34,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(672,3,35,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(673,3,37,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(674,3,39,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(675,3,40,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(676,3,41,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(677,3,43,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(678,3,44,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(679,3,45,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(680,3,46,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(681,3,48,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(682,3,49,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(683,3,50,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(684,3,51,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(685,3,53,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(686,3,54,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(687,3,55,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(688,3,56,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(689,3,57,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(690,3,60,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(691,3,61,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(692,3,62,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(693,3,64,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(694,3,65,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(695,3,66,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(696,3,67,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(697,3,68,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(698,3,69,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(699,3,70,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(700,3,73,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(701,3,74,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(702,3,75,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(703,3,77,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(704,3,78,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(705,3,80,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(706,3,81,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(707,3,83,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(708,3,84,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(709,3,85,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(710,3,86,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(711,3,88,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(712,3,89,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(713,3,90,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(714,3,91,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(715,3,92,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(716,3,95,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(717,3,96,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(718,3,97,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(719,3,98,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(720,3,100,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(721,3,101,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(722,3,102,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(723,3,105,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(724,3,106,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(725,3,107,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(726,3,110,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(727,3,111,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(728,3,112,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(729,3,114,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(730,3,115,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(731,3,116,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(732,3,117,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(733,3,119,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(734,3,120,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(735,3,121,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(736,3,123,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(737,3,124,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(738,3,125,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(739,3,127,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(740,3,128,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(741,3,129,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(742,3,131,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(743,3,132,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(744,3,133,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(745,3,135,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(746,3,136,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(747,3,137,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(748,3,140,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(749,3,141,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(750,3,142,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(751,3,144,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(752,3,145,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(753,3,146,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(754,3,148,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(755,3,149,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(756,3,151,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(757,3,154,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(758,3,155,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(759,3,156,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(760,3,157,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(761,3,158,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(762,3,159,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(763,3,160,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(764,3,163,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(765,3,164,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(766,3,165,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(767,3,167,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(768,3,168,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(769,3,169,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(770,3,171,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(771,3,172,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(772,3,173,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(773,3,175,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(774,3,176,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(775,3,177,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(776,3,178,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(777,3,179,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(778,3,180,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(779,3,182,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(780,3,183,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(781,3,184,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(782,3,185,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(783,3,188,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(784,3,189,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(785,3,190,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(786,3,192,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(787,3,193,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(788,3,194,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(789,3,195,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(790,3,197,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(791,3,198,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(792,3,199,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(793,3,200,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(794,3,202,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(795,3,203,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(796,3,204,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(797,3,205,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(798,3,206,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(799,3,207,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(800,3,210,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(801,3,212,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(802,3,213,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(803,3,214,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(804,3,215,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(805,3,216,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(806,3,217,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(807,3,223,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(808,3,224,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(809,3,241,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(810,3,242,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(811,3,243,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(812,5,2,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(813,5,9,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(814,5,12,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(815,5,14,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(816,5,17,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(817,5,19,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(818,5,23,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(819,5,24,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(820,5,25,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(821,5,27,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(822,5,28,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(823,5,34,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(824,5,39,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(825,5,44,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(826,5,49,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(827,5,54,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(828,5,56,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(829,5,57,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(830,5,60,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(831,5,61,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(832,5,63,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(833,5,66,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(834,5,67,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(835,5,74,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(836,5,77,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(837,5,80,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(838,5,83,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(839,5,86,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(840,5,88,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(841,5,89,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(842,5,90,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(843,5,95,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(844,5,111,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(845,5,115,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(846,5,119,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(847,5,123,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(848,5,127,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(849,5,131,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(850,5,135,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(851,5,140,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(852,5,144,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(853,5,148,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(854,5,154,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(855,5,156,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(856,5,158,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(857,5,164,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(858,5,167,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(859,5,171,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(860,5,175,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(861,5,177,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(862,5,179,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(863,5,182,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(864,5,183,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(865,5,188,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(866,5,189,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(867,5,190,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(868,5,192,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(869,5,198,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(870,5,203,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(871,5,223,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(872,5,224,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(873,5,233,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(874,5,237,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(875,5,241,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(876,5,242,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(877,6,2,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(878,6,9,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(879,6,19,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(880,6,111,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(881,6,114,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(882,6,188,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(883,6,192,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(884,6,197,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(885,6,203,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(886,6,223,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(887,6,224,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(888,7,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(889,7,2,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(890,7,3,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(891,7,5,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(892,7,7,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(893,7,9,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(894,7,10,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(895,7,12,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(896,7,13,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(897,7,14,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(898,7,15,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(899,7,17,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(900,7,18,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(901,7,19,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(902,7,20,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(903,7,22,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(904,7,23,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(905,7,24,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(906,7,25,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(907,7,27,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(908,7,28,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(909,7,29,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(910,7,30,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(911,7,32,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(912,7,33,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(913,7,34,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(914,7,35,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(915,7,37,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(916,7,39,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(917,7,40,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(918,7,41,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(919,7,43,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(920,7,44,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(921,7,45,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(922,7,46,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(923,7,48,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(924,7,49,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(925,7,50,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(926,7,51,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(927,7,53,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(928,7,54,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(929,7,55,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(930,7,56,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(931,7,57,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(932,7,60,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(933,7,61,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(934,7,62,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(935,7,64,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(936,7,65,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(937,7,66,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(938,7,67,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(939,7,68,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(940,7,69,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(941,7,70,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(942,7,73,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(943,7,74,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(944,7,75,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(945,7,77,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(946,7,78,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(947,7,80,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(948,7,81,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(949,7,83,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(950,7,84,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(951,7,85,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(952,7,86,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(953,7,88,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(954,7,89,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(955,7,90,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(956,7,91,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(957,7,92,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(958,7,95,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(959,7,96,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(960,7,97,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(961,7,98,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(962,7,100,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(963,7,101,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(964,7,102,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(965,7,105,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(966,7,106,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(967,7,107,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(968,7,110,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(969,7,111,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(970,7,112,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(971,7,114,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(972,7,115,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(973,7,116,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(974,7,117,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(975,7,119,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(976,7,120,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(977,7,121,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(978,7,123,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(979,7,124,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(980,7,125,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(981,7,127,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(982,7,128,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(983,7,129,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(984,7,131,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(985,7,132,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(986,7,133,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(987,7,135,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(988,7,136,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(989,7,137,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(990,7,140,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(991,7,141,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(992,7,142,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(993,7,144,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(994,7,145,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(995,7,146,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(996,7,148,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(997,7,149,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(998,7,151,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(999,7,154,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1000,7,155,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1001,7,156,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1002,7,157,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1003,7,158,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1004,7,159,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1005,7,160,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1006,7,163,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1007,7,164,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1008,7,165,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1009,7,167,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1010,7,168,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1011,7,169,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1012,7,171,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1013,7,172,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1014,7,173,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1015,7,175,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1016,7,176,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1017,7,177,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1018,7,178,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1019,7,179,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1020,7,180,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1021,7,182,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1022,7,183,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1023,7,184,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1024,7,185,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1025,7,188,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1026,7,189,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1027,7,190,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1028,7,192,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1029,7,193,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1030,7,194,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1031,7,195,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1032,7,197,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1033,7,198,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1034,7,199,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1035,7,200,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1036,7,202,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1037,7,203,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1038,7,204,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1039,7,205,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1040,7,206,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1041,7,207,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1042,7,210,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1043,7,212,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1044,7,213,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1045,7,214,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1046,7,215,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1047,7,216,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1048,7,217,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1049,7,223,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1050,7,224,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1051,7,241,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1052,7,242,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(1053,7,243,'2026-03-26 07:49:54','2026-03-26 07:49:54');
/*!40000 ALTER TABLE `role_permission` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roles`
--

DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `name_ar` varchar(255) DEFAULT NULL,
  `slug` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `description_ar` text DEFAULT NULL,
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_slug_unique` (`slug`),
  KEY `roles_slug_index` (`slug`),
  KEY `roles_is_active_index` (`is_active`),
  KEY `roles_tenant_id_index` (`tenant_id`),
  CONSTRAINT `roles_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roles`
--

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES (1,NULL,'Super Administrator','مدير عام','superadmin','Full system access with all permissions','وصول كامل للنظام مع جميع الصلاحيات',1,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(2,NULL,'Administrator','مدير','admin','Administrative access to manage system','وصول إداري لإدارة النظام',1,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(3,NULL,'Manager','مدير وحدة','manager','Manager with elevated access (view, create, edit; limited delete)','مدير وحدة مع صلاحيات أعلى (عرض، إنشاء، تعديل؛ حذف محدود)',0,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(4,NULL,'Staff','موظف','staff','Staff member with limited administrative access','عضو موظف مع وصول إداري محدود',0,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(5,NULL,'Employee','موظف','employee','Regular employee with basic access','موظف عادي مع وصول أساسي',0,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(6,NULL,'Client','عميل','client','Client with limited access to their own data','عميل مع وصول محدود لبياناته الخاصة',0,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(7,NULL,'Partner','شريك','partner','Business partner with shared access','شريك تجاري مع وصول مشترك',0,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL);
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `salaries`
--

DROP TABLE IF EXISTS `salaries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `salaries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `year` int(11) NOT NULL,
  `month` int(11) NOT NULL,
  `base_salary` decimal(10,2) NOT NULL,
  `bonuses` decimal(10,2) NOT NULL DEFAULT 0.00,
  `deductions` decimal(10,2) NOT NULL DEFAULT 0.00,
  `overtime` decimal(10,2) NOT NULL DEFAULT 0.00,
  `net_salary` decimal(10,2) NOT NULL,
  `status` varchar(255) NOT NULL DEFAULT 'pending',
  `payment_date` date DEFAULT NULL,
  `fiscal_period_id` bigint(20) unsigned DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `breakdown` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`breakdown`)),
  `processed_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `salaries_user_id_year_month_unique` (`user_id`,`year`,`month`),
  KEY `salaries_processed_by_foreign` (`processed_by`),
  KEY `salaries_user_id_year_month_index` (`user_id`,`year`,`month`),
  KEY `salaries_status_index` (`status`),
  KEY `salaries_fiscal_period_id_status_index` (`fiscal_period_id`,`status`),
  KEY `salaries_tenant_id_index` (`tenant_id`),
  CONSTRAINT `salaries_fiscal_period_id_foreign` FOREIGN KEY (`fiscal_period_id`) REFERENCES `fiscal_periods` (`id`),
  CONSTRAINT `salaries_processed_by_foreign` FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `salaries_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `salaries_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `salaries`
--

LOCK TABLES `salaries` WRITE;
/*!40000 ALTER TABLE `salaries` DISABLE KEYS */;
INSERT INTO `salaries` VALUES (1,NULL,2,2025,12,9795.00,1888.00,905.00,0.00,13014.00,'paid','2025-12-14',NULL,'راتب ديسمبر 2025','[{\"key\":\"\\u0628\\u062f\\u0644 \\u0633\\u0643\\u0646\",\"value\":1763,\"type\":\"income\"},{\"key\":\"\\u0628\\u062f\\u0644 \\u0645\\u0648\\u0627\\u0635\\u0644\\u0627\\u062a\",\"value\":473,\"type\":\"income\"}]',2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(2,NULL,2,2026,1,9795.00,1699.00,683.00,0.00,13016.00,'paid','2026-01-26',NULL,NULL,'[{\"key\":\"\\u0628\\u062f\\u0644 \\u0633\\u0643\\u0646\",\"value\":2205,\"type\":\"income\"}]',2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(3,NULL,2,2026,2,9795.00,0.00,123.00,0.00,13006.00,'paid','2026-02-28',NULL,'راتب فبراير 2026','[{\"key\":\"\\u0628\\u062f\\u0644 \\u0633\\u0643\\u0646\",\"value\":2883,\"type\":\"income\"},{\"key\":\"\\u0628\\u062f\\u0644 \\u0645\\u0648\\u0627\\u0635\\u0644\\u0627\\u062a\",\"value\":451,\"type\":\"income\"}]',2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(4,NULL,2,2026,3,9795.00,0.00,264.00,380.00,12426.00,'pending',NULL,NULL,NULL,'[{\"key\":\"\\u0628\\u062f\\u0644 \\u0633\\u0643\\u0646\",\"value\":2515,\"type\":\"income\"}]',2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(5,NULL,4,2025,12,9463.00,516.00,504.00,0.00,11608.00,'paid','2025-12-19',NULL,NULL,'[{\"key\":\"\\u0628\\u062f\\u0644 \\u0633\\u0643\\u0646\",\"value\":1913,\"type\":\"income\"},{\"key\":\"\\u0628\\u062f\\u0644 \\u0645\\u0648\\u0627\\u0635\\u0644\\u0627\\u062a\",\"value\":220,\"type\":\"income\"}]',2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(6,NULL,4,2026,1,9463.00,1168.00,368.00,235.00,12677.00,'paid','2026-01-03',NULL,NULL,'[{\"key\":\"\\u0628\\u062f\\u0644 \\u0633\\u0643\\u0646\",\"value\":1732,\"type\":\"income\"},{\"key\":\"\\u0628\\u062f\\u0644 \\u0645\\u0648\\u0627\\u0635\\u0644\\u0627\\u062a\",\"value\":447,\"type\":\"income\"}]',2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(7,NULL,4,2026,2,9463.00,1035.00,0.00,0.00,12222.00,'paid','2026-02-23',NULL,'راتب فبراير 2026','[{\"key\":\"\\u0628\\u062f\\u0644 \\u0633\\u0643\\u0646\",\"value\":1724,\"type\":\"income\"}]',2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(8,NULL,4,2026,3,9463.00,0.00,734.00,785.00,11014.00,'pending',NULL,NULL,NULL,'[{\"key\":\"\\u0628\\u062f\\u0644 \\u0633\\u0643\\u0646\",\"value\":1500,\"type\":\"income\"}]',2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(9,NULL,5,2025,12,13613.00,983.00,583.00,392.00,17643.00,'paid','2025-12-03',NULL,'راتب ديسمبر 2025','[{\"key\":\"\\u0628\\u062f\\u0644 \\u0633\\u0643\\u0646\",\"value\":2871,\"type\":\"income\"},{\"key\":\"\\u0628\\u062f\\u0644 \\u0645\\u0648\\u0627\\u0635\\u0644\\u0627\\u062a\",\"value\":367,\"type\":\"income\"}]',2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(10,NULL,5,2026,1,13613.00,0.00,817.00,0.00,14810.00,'paid','2026-01-15',NULL,'راتب يناير 2026','[{\"key\":\"\\u0628\\u062f\\u0644 \\u0633\\u0643\\u0646\",\"value\":1734,\"type\":\"income\"},{\"key\":\"\\u0628\\u062f\\u0644 \\u0645\\u0648\\u0627\\u0635\\u0644\\u0627\\u062a\",\"value\":280,\"type\":\"income\"}]',2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(11,NULL,5,2026,2,13613.00,943.00,0.00,1108.00,16959.00,'pending',NULL,NULL,'راتب فبراير 2026','[{\"key\":\"\\u0628\\u062f\\u0644 \\u0633\\u0643\\u0646\",\"value\":1295,\"type\":\"income\"}]',2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(12,NULL,5,2026,3,13613.00,0.00,0.00,0.00,16917.00,'pending',NULL,NULL,NULL,'[{\"key\":\"\\u0628\\u062f\\u0644 \\u0633\\u0643\\u0646\",\"value\":2918,\"type\":\"income\"},{\"key\":\"\\u0628\\u062f\\u0644 \\u0645\\u0648\\u0627\\u0635\\u0644\\u0627\\u062a\",\"value\":386,\"type\":\"income\"}]',2,'2026-03-26 07:49:55','2026-03-26 07:49:55');
/*!40000 ALTER TABLE `salaries` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `salary_advance_requests`
--

DROP TABLE IF EXISTS `salary_advance_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `salary_advance_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `reason` text NOT NULL,
  `repayment_type` enum('single','installments') NOT NULL DEFAULT 'single',
  `installment_months` int(11) DEFAULT NULL,
  `monthly_deduction` decimal(10,2) DEFAULT NULL,
  `expected_repayment_date` date DEFAULT NULL,
  `status` enum('pending_hr_review','pending_admin_review','approved','rejected','disbursed','repaid') NOT NULL DEFAULT 'pending_hr_review',
  `hr_notes` text DEFAULT NULL,
  `admin_notes` text DEFAULT NULL,
  `hr_reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `hr_reviewed_at` timestamp NULL DEFAULT NULL,
  `admin_reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `admin_reviewed_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `disbursement_date` date DEFAULT NULL,
  `remaining_balance` decimal(10,2) NOT NULL DEFAULT 0.00,
  `attachment` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `salary_advance_requests_hr_reviewed_by_foreign` (`hr_reviewed_by`),
  KEY `salary_advance_requests_admin_reviewed_by_foreign` (`admin_reviewed_by`),
  KEY `salary_advance_requests_user_id_status_index` (`user_id`,`status`),
  KEY `salary_advance_requests_status_created_at_index` (`status`,`created_at`),
  KEY `salary_advance_requests_tenant_id_index` (`tenant_id`),
  CONSTRAINT `salary_advance_requests_admin_reviewed_by_foreign` FOREIGN KEY (`admin_reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `salary_advance_requests_hr_reviewed_by_foreign` FOREIGN KEY (`hr_reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `salary_advance_requests_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `salary_advance_requests_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `salary_advance_requests`
--

LOCK TABLES `salary_advance_requests` WRITE;
/*!40000 ALTER TABLE `salary_advance_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `salary_advance_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sessions`
--

DROP TABLE IF EXISTS `sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `payload` longtext NOT NULL,
  `last_activity` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`),
  KEY `sessions_user_id_last_activity_index` (`user_id`,`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sessions`
--

LOCK TABLES `sessions` WRITE;
/*!40000 ALTER TABLE `sessions` DISABLE KEYS */;
/*!40000 ALTER TABLE `sessions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `settlement_entries`
--

DROP TABLE IF EXISTS `settlement_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `settlement_entries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `client_file_id` bigint(20) unsigned NOT NULL,
  `entry_date` date NOT NULL COMMENT 'التاريخ',
  `description` varchar(255) NOT NULL COMMENT 'بيان الاعمال',
  `fees` decimal(15,2) NOT NULL DEFAULT 0.00 COMMENT 'اتعاب',
  `charges` decimal(15,2) NOT NULL DEFAULT 0.00 COMMENT 'رسوم',
  `payment` decimal(15,2) NOT NULL DEFAULT 0.00 COMMENT 'الدفعات',
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `settlement_entries_created_by_foreign` (`created_by`),
  KEY `settlement_entries_client_file_id_entry_date_index` (`client_file_id`,`entry_date`),
  KEY `settlement_entries_tenant_id_index` (`tenant_id`),
  CONSTRAINT `settlement_entries_client_file_id_foreign` FOREIGN KEY (`client_file_id`) REFERENCES `client_files` (`id`) ON DELETE CASCADE,
  CONSTRAINT `settlement_entries_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `settlement_entries_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `settlement_entries`
--

LOCK TABLES `settlement_entries` WRITE;
/*!40000 ALTER TABLE `settlement_entries` DISABLE KEYS */;
/*!40000 ALTER TABLE `settlement_entries` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `shifts`
--

DROP TABLE IF EXISTS `shifts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `shifts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `name_ar` varchar(255) DEFAULT NULL,
  `shift_type` varchar(255) NOT NULL DEFAULT 'regular',
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `duration_minutes` int(11) NOT NULL DEFAULT 480,
  `break_start_time` time DEFAULT NULL,
  `break_end_time` time DEFAULT NULL,
  `break_duration_minutes` int(11) NOT NULL DEFAULT 60,
  `working_days` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`working_days`)),
  `color` varchar(255) NOT NULL DEFAULT '#3B82F6',
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `shifts_tenant_id_index` (`tenant_id`),
  CONSTRAINT `shifts_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `shifts`
--

LOCK TABLES `shifts` WRITE;
/*!40000 ALTER TABLE `shifts` DISABLE KEYS */;
INSERT INTO `shifts` VALUES (1,NULL,'Morning Shift','وردية صباحية','regular','08:00:00','17:00:00',540,'12:00:00','13:00:00',60,'[\"sunday\",\"monday\",\"tuesday\",\"wednesday\",\"thursday\"]','#7367F0',NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(2,NULL,'Night Shift','وردية ليلية','night','22:00:00','06:00:00',480,'02:00:00','02:30:00',30,'[\"sunday\",\"monday\",\"tuesday\",\"wednesday\",\"thursday\"]','#28C76F',NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL),(3,NULL,'Flexible Shift','وردية مرنة','flexible','09:00:00','18:00:00',540,'13:00:00','14:00:00',60,'[\"sunday\",\"monday\",\"tuesday\",\"wednesday\",\"thursday\"]','#FF9F43',NULL,1,'2026-03-26 07:49:54','2026-03-26 07:49:54',NULL);
/*!40000 ALTER TABLE `shifts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `short_leave_requests`
--

DROP TABLE IF EXISTS `short_leave_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `short_leave_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `date` date NOT NULL,
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `duration_minutes` int(11) DEFAULT NULL,
  `type` enum('half_day','early_leave','late_arrival','other') NOT NULL DEFAULT 'other',
  `reason` text NOT NULL,
  `status` enum('pending_hr_review','pending_admin_review','approved','rejected') NOT NULL DEFAULT 'pending_hr_review',
  `hr_notes` text DEFAULT NULL,
  `admin_notes` text DEFAULT NULL,
  `hr_reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `hr_reviewed_at` timestamp NULL DEFAULT NULL,
  `admin_reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `admin_reviewed_at` timestamp NULL DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `attachment` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `short_leave_requests_hr_reviewed_by_foreign` (`hr_reviewed_by`),
  KEY `short_leave_requests_admin_reviewed_by_foreign` (`admin_reviewed_by`),
  KEY `short_leave_requests_user_id_date_index` (`user_id`,`date`),
  KEY `short_leave_requests_status_created_at_index` (`status`,`created_at`),
  KEY `short_leave_requests_tenant_id_index` (`tenant_id`),
  CONSTRAINT `short_leave_requests_admin_reviewed_by_foreign` FOREIGN KEY (`admin_reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `short_leave_requests_hr_reviewed_by_foreign` FOREIGN KEY (`hr_reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `short_leave_requests_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `short_leave_requests_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `short_leave_requests`
--

LOCK TABLES `short_leave_requests` WRITE;
/*!40000 ALTER TABLE `short_leave_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `short_leave_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `site_contact_infos`
--

DROP TABLE IF EXISTS `site_contact_infos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `site_contact_infos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(32) NOT NULL,
  `label` varchar(120) DEFAULT NULL,
  `value` varchar(255) NOT NULL,
  `value_extra` varchar(500) DEFAULT NULL,
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `site_contact_infos`
--

LOCK TABLES `site_contact_infos` WRITE;
/*!40000 ALTER TABLE `site_contact_infos` DISABLE KEYS */;
INSERT INTO `site_contact_infos` VALUES (1,'email',NULL,'daralkhbra.2030@gmail.com',NULL,0,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(2,'phone_mobile','موبايل','01117013283','201117013283',1,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(3,'phone_mobile','موبايل','01014819045','201014819045',2,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(4,'phone_landline','المعادى','02-25198873','0225198873',3,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(5,'phone_landline','فيصل','02-35953585','0235953585',4,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(6,'branch','المركز الرئيسي','4 على 16 تقسيم اللاسلكى – امام طريق النصر الرئيسي الاتوستراد – ش مجدى سلامه – البساتين – القاهرة','https://www.google.com/maps/search/?api=1&query=البساتين+القاهرة',10,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(7,'branch','الفرع','2 شارع اسامة الشاذلي – شارع كعبيش – الطوابق – فيصل – الجيزة','https://www.google.com/maps/search/?api=1&query=فيصل+الجيزة',11,1,'2026-03-26 07:49:54','2026-03-26 07:49:54');
/*!40000 ALTER TABLE `site_contact_infos` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `site_services`
--

DROP TABLE IF EXISTS `site_services`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `site_services` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `slug` varchar(120) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `icon` varchar(80) DEFAULT NULL,
  `category` varchar(60) DEFAULT NULL,
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `site_services_slug_unique` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `site_services`
--

LOCK TABLES `site_services` WRITE;
/*!40000 ALTER TABLE `site_services` DISABLE KEYS */;
INSERT INTO `site_services` VALUES (1,'إعداد القوائم المالية',NULL,'إعداد وتحليل القوائم المالية بدقة وفق المعايير المحاسبية والمعايير الدولية للتقارير المالية.','tabler-report-money','accounting',0,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(2,'مراجعة الحسابات',NULL,'مراجعة شاملة للحسابات والقيود المالية لضمان دقة البيانات والامتثال للمعايير.','tabler-search','audit',1,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(3,'الإقرارات الضريبية',NULL,'إعداد وتقديم الإقرارات الضريبية (ضريبة القيمة المضافة، ضريبة الدخل) وفق التشريعات المصرية.','tabler-file-invoice','tax',2,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(4,'الاستشارات المالية',NULL,'تقديم حلول واستشارات مالية تساعد الشركات على اتخاذ القرارات والنمو المستدام.','tabler-bulb','advisory',3,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(5,'تأسيس الشركات',NULL,'إجراءات تأسيس الشركات والسجل التجاري والتراخيص والامتثال القانوني.','tabler-building-store','incorporation',4,1,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(6,'إدارة الحسابات',NULL,'إدارة كاملة للحسابات والسجلات المالية للشركات والمؤسسات بأحدث الأنظمة.','tabler-calculator','accounting',5,1,'2026-03-26 07:49:54','2026-03-26 07:49:54');
/*!40000 ALTER TABLE `site_services` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_movements`
--

DROP TABLE IF EXISTS `stock_movements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_movements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `warehouse_id` bigint(20) unsigned DEFAULT NULL,
  `item_id` bigint(20) unsigned NOT NULL,
  `type` varchar(255) NOT NULL,
  `quantity` int(11) NOT NULL,
  `previous_quantity` int(11) NOT NULL,
  `new_quantity` int(11) NOT NULL,
  `from_warehouse_id` bigint(20) unsigned DEFAULT NULL,
  `to_warehouse_id` bigint(20) unsigned DEFAULT NULL,
  `reference_type` varchar(255) DEFAULT NULL,
  `reference_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `movement_date` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `stock_movements_tenant_id_index` (`tenant_id`),
  KEY `stock_movements_from_warehouse_id_foreign` (`from_warehouse_id`),
  KEY `stock_movements_to_warehouse_id_foreign` (`to_warehouse_id`),
  KEY `stock_movements_user_id_foreign` (`user_id`),
  KEY `stock_movements_warehouse_id_movement_date_index` (`warehouse_id`,`movement_date`),
  KEY `stock_movements_item_id_movement_date_index` (`item_id`,`movement_date`),
  KEY `stock_movements_type_index` (`type`),
  KEY `stock_movements_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  CONSTRAINT `stock_movements_from_warehouse_id_foreign` FOREIGN KEY (`from_warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE SET NULL,
  CONSTRAINT `stock_movements_item_id_foreign` FOREIGN KEY (`item_id`) REFERENCES `inventory_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `stock_movements_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `stock_movements_to_warehouse_id_foreign` FOREIGN KEY (`to_warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE SET NULL,
  CONSTRAINT `stock_movements_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `stock_movements_warehouse_id_foreign` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_movements`
--

LOCK TABLES `stock_movements` WRITE;
/*!40000 ALTER TABLE `stock_movements` DISABLE KEYS */;
/*!40000 ALTER TABLE `stock_movements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tags`
--

DROP TABLE IF EXISTS `tags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tags` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `color` varchar(7) NOT NULL,
  `icon` varchar(50) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tags_name_unique` (`name`),
  KEY `tags_name_index` (`name`),
  KEY `tags_tenant_id_index` (`tenant_id`),
  CONSTRAINT `tags_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tags`
--

LOCK TABLES `tags` WRITE;
/*!40000 ALTER TABLE `tags` DISABLE KEYS */;
INSERT INTO `tags` VALUES (1,NULL,'مراجعة','#EF4444','file-check','2026-03-26 07:49:55','2026-03-26 07:49:55'),(2,NULL,'ضريبي','#3B82F6','receipt','2026-03-26 07:49:55','2026-03-26 07:49:55'),(3,NULL,'عاجل','#DC2626','exclamation','2026-03-26 07:49:55','2026-03-26 07:49:55'),(4,NULL,'قوائم مالية','#10B981','chart','2026-03-26 07:49:55','2026-03-26 07:49:55');
/*!40000 ALTER TABLE `tags` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_activities`
--

DROP TABLE IF EXISTS `task_activities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `task_activities` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `task_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `action` varchar(100) NOT NULL,
  `field_name` varchar(100) DEFAULT NULL,
  `old_value` text DEFAULT NULL,
  `new_value` text DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `task_activities_task_id_index` (`task_id`),
  KEY `task_activities_user_id_index` (`user_id`),
  KEY `task_activities_action_index` (`action`),
  KEY `task_activities_created_at_index` (`created_at`),
  KEY `task_activities_tenant_id_index` (`tenant_id`),
  CONSTRAINT `task_activities_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_activities_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_activities_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_activities`
--

LOCK TABLES `task_activities` WRITE;
/*!40000 ALTER TABLE `task_activities` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_activities` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_attachments`
--

DROP TABLE IF EXISTS `task_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `task_attachments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `task_id` bigint(20) unsigned NOT NULL,
  `filename` varchar(255) NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_size` bigint(20) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `uploaded_by` bigint(20) unsigned NOT NULL,
  `view_count` int(10) unsigned NOT NULL DEFAULT 0,
  `is_completed` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `task_attachments_task_id_index` (`task_id`),
  KEY `task_attachments_uploaded_by_index` (`uploaded_by`),
  KEY `task_attachments_mime_type_index` (`mime_type`),
  KEY `task_attachments_tenant_id_index` (`tenant_id`),
  CONSTRAINT `task_attachments_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_attachments_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_attachments_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_attachments`
--

LOCK TABLES `task_attachments` WRITE;
/*!40000 ALTER TABLE `task_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_attachments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_comment_attachments`
--

DROP TABLE IF EXISTS `task_comment_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `task_comment_attachments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `task_comment_id` bigint(20) unsigned NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `file_size` bigint(20) unsigned NOT NULL DEFAULT 0,
  `type` varchar(20) NOT NULL DEFAULT 'file',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `task_comment_attachments_task_comment_id_index` (`task_comment_id`),
  KEY `task_comment_attachments_tenant_id_index` (`tenant_id`),
  CONSTRAINT `task_comment_attachments_task_comment_id_foreign` FOREIGN KEY (`task_comment_id`) REFERENCES `task_comments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_comment_attachments_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_comment_attachments`
--

LOCK TABLES `task_comment_attachments` WRITE;
/*!40000 ALTER TABLE `task_comment_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_comment_attachments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_comments`
--

DROP TABLE IF EXISTS `task_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `task_comments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `task_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `content` text NOT NULL,
  `type` varchar(20) NOT NULL DEFAULT 'text',
  `is_edited` tinyint(1) NOT NULL DEFAULT 0,
  `read_at` timestamp NULL DEFAULT NULL,
  `location_lat` decimal(10,8) DEFAULT NULL,
  `location_lng` decimal(11,8) DEFAULT NULL,
  `location_label` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `task_comments_task_id_index` (`task_id`),
  KEY `task_comments_user_id_index` (`user_id`),
  KEY `task_comments_created_at_index` (`created_at`),
  KEY `task_comments_tenant_id_index` (`tenant_id`),
  CONSTRAINT `task_comments_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_comments_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_comments_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_comments`
--

LOCK TABLES `task_comments` WRITE;
/*!40000 ALTER TABLE `task_comments` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_comments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_dependencies`
--

DROP TABLE IF EXISTS `task_dependencies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `task_dependencies` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `task_id` bigint(20) unsigned NOT NULL,
  `depends_on_task_id` bigint(20) unsigned NOT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `task_dependencies_task_id_depends_on_task_id_unique` (`task_id`,`depends_on_task_id`),
  KEY `task_dependencies_task_id_index` (`task_id`),
  KEY `task_dependencies_depends_on_task_id_index` (`depends_on_task_id`),
  KEY `task_dependencies_created_by_index` (`created_by`),
  KEY `task_dependencies_tenant_id_index` (`tenant_id`),
  CONSTRAINT `task_dependencies_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_dependencies_depends_on_task_id_foreign` FOREIGN KEY (`depends_on_task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_dependencies_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_dependencies_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_dependencies`
--

LOCK TABLES `task_dependencies` WRITE;
/*!40000 ALTER TABLE `task_dependencies` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_dependencies` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_subtask_attachments`
--

DROP TABLE IF EXISTS `task_subtask_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `task_subtask_attachments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `task_subtask_id` bigint(20) unsigned NOT NULL,
  `filename` varchar(255) NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_size` bigint(20) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `uploaded_by` bigint(20) unsigned NOT NULL,
  `view_count` int(10) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `task_subtask_attachments_task_subtask_id_index` (`task_subtask_id`),
  KEY `task_subtask_attachments_uploaded_by_index` (`uploaded_by`),
  KEY `task_subtask_attachments_mime_type_index` (`mime_type`),
  CONSTRAINT `task_subtask_attachments_task_subtask_id_foreign` FOREIGN KEY (`task_subtask_id`) REFERENCES `task_subtasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_subtask_attachments_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_subtask_attachments`
--

LOCK TABLES `task_subtask_attachments` WRITE;
/*!40000 ALTER TABLE `task_subtask_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_subtask_attachments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_subtasks`
--

DROP TABLE IF EXISTS `task_subtasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `task_subtasks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `task_id` bigint(20) unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `government_entity` varchar(255) DEFAULT NULL,
  `city` varchar(255) DEFAULT NULL,
  `is_completed` tinyint(1) NOT NULL DEFAULT 0,
  `assigned_to` bigint(20) unsigned DEFAULT NULL,
  `order_index` int(11) NOT NULL DEFAULT 0,
  `created_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `task_subtasks_task_id_index` (`task_id`),
  KEY `task_subtasks_assigned_to_index` (`assigned_to`),
  KEY `task_subtasks_created_by_index` (`created_by`),
  KEY `task_subtasks_task_id_order_index_index` (`task_id`,`order_index`),
  KEY `task_subtasks_tenant_id_index` (`tenant_id`),
  CONSTRAINT `task_subtasks_assigned_to_foreign` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `task_subtasks_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_subtasks_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_subtasks_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_subtasks`
--

LOCK TABLES `task_subtasks` WRITE;
/*!40000 ALTER TABLE `task_subtasks` DISABLE KEYS */;
/*!40000 ALTER TABLE `task_subtasks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `task_tag`
--

DROP TABLE IF EXISTS `task_tag`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `task_tag` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `task_id` bigint(20) unsigned NOT NULL,
  `tag_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `task_tag_task_id_tag_id_unique` (`task_id`,`tag_id`),
  KEY `task_tag_task_id_index` (`task_id`),
  KEY `task_tag_tag_id_index` (`tag_id`),
  CONSTRAINT `task_tag_tag_id_foreign` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`id`) ON DELETE CASCADE,
  CONSTRAINT `task_tag_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=37 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `task_tag`
--

LOCK TABLES `task_tag` WRITE;
/*!40000 ALTER TABLE `task_tag` DISABLE KEYS */;
INSERT INTO `task_tag` VALUES (1,1,2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(2,2,3,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(3,2,4,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(4,3,3,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(5,4,2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(6,5,1,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(7,5,2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(8,6,4,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(9,7,4,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(10,8,2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(11,8,3,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(12,9,2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(13,9,4,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(14,10,3,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(15,11,2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(16,12,1,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(17,12,2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(18,13,2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(19,14,2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(20,14,4,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(21,15,2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(22,15,4,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(23,16,1,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(24,16,3,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(25,17,4,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(26,18,4,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(27,19,4,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(28,20,4,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(29,21,3,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(30,22,2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(31,22,4,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(32,23,2,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(33,23,3,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(34,24,3,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(35,25,3,'2026-03-26 07:49:55','2026-03-26 07:49:55'),(36,25,4,'2026-03-26 07:49:55','2026-03-26 07:49:55');
/*!40000 ALTER TABLE `task_tag` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tasks`
--

DROP TABLE IF EXISTS `tasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tasks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `government_entity` varchar(255) DEFAULT NULL,
  `city` varchar(255) DEFAULT NULL,
  `project_id` bigint(20) unsigned NOT NULL,
  `assigned_to` bigint(20) unsigned DEFAULT NULL,
  `priority` enum('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
  `status` enum('todo','in_progress','review','completed','cancelled') NOT NULL DEFAULT 'todo',
  `progress` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `start_date` date DEFAULT NULL,
  `due_date` date DEFAULT NULL,
  `completed_at` date DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `tasks_created_by_foreign` (`created_by`),
  KEY `tasks_status_index` (`status`),
  KEY `tasks_project_id_index` (`project_id`),
  KEY `tasks_assigned_to_index` (`assigned_to`),
  KEY `tasks_priority_index` (`priority`),
  KEY `tasks_project_id_status_index` (`project_id`,`status`),
  KEY `tasks_created_at_index` (`created_at`),
  KEY `tasks_status_updated_at_index` (`status`,`updated_at`),
  KEY `tasks_tenant_id_index` (`tenant_id`),
  KEY `tasks_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  KEY `tasks_status_created_at_index` (`status`,`created_at`),
  CONSTRAINT `tasks_assigned_to_foreign` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `tasks_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=26 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tasks`
--

LOCK TABLES `tasks` WRITE;
/*!40000 ALTER TABLE `tasks` DISABLE KEYS */;
INSERT INTO `tasks` VALUES (1,NULL,'جمع المستندات والبيانات','جمع القوائم والمستندات المالية من العميل','الهيئة العامة للضرائب','القاهرة',1,5,'high','completed',100,'2026-01-26','2026-04-02','2026-03-21',2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(2,NULL,'مراجعة الحسابات الأولية','مراجعة دفاتر اليومية والقيود والكشوف','الهيئة العامة للضرائب','القاهرة',1,5,'high','in_progress',60,'2026-03-23','2026-04-05',NULL,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(3,NULL,'إعداد مسودات القوائم','إعداد مسودات قائمة المركز المالي وقائمة الدخل','الهيئة العامة للضرائب','القاهرة',1,2,'medium','in_progress',40,'2026-03-24','2026-04-10',NULL,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(4,NULL,'مراجعة ضريبية','مراجعة الالتزامات الضريبية والإقرارات','الهيئة العامة للضرائب','القاهرة',1,2,'high','todo',0,'2026-03-31','2026-04-15',NULL,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(5,NULL,'إعداد التقرير النهائي','إعداد تقرير المراجع وملاحظات الإفصاح','الهيئة العامة للضرائب','القاهرة',1,5,'medium','todo',0,'2026-04-20','2026-04-30',NULL,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(6,NULL,'جمع المستندات والبيانات','جمع القوائم والمستندات المالية من العميل','الهيئة العامة للضرائب','القاهرة',2,2,'high','completed',100,'2026-04-02','2026-04-02','2026-03-21',2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(7,NULL,'مراجعة الحسابات الأولية','مراجعة دفاتر اليومية والقيود والكشوف','الهيئة العامة للضرائب','القاهرة',2,2,'high','in_progress',60,'2026-03-23','2026-04-05',NULL,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(8,NULL,'إعداد مسودات القوائم','إعداد مسودات قائمة المركز المالي وقائمة الدخل','الهيئة العامة للضرائب','القاهرة',2,5,'medium','in_progress',40,'2026-03-24','2026-04-10',NULL,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(9,NULL,'مراجعة ضريبية','مراجعة الالتزامات الضريبية والإقرارات','الهيئة العامة للضرائب','القاهرة',2,5,'high','todo',0,'2026-03-31','2026-04-15',NULL,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(10,NULL,'إعداد التقرير النهائي','إعداد تقرير المراجع وملاحظات الإفصاح','الهيئة العامة للضرائب','القاهرة',2,2,'medium','todo',0,'2026-04-20','2026-04-30',NULL,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(11,NULL,'جمع المستندات والبيانات','جمع القوائم والمستندات المالية من العميل','الهيئة العامة للضرائب','القاهرة',3,5,'high','completed',100,'2026-02-26','2026-04-02','2026-03-21',2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(12,NULL,'مراجعة الحسابات الأولية','مراجعة دفاتر اليومية والقيود والكشوف','الهيئة العامة للضرائب','القاهرة',3,2,'high','in_progress',60,'2026-03-23','2026-04-05',NULL,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(13,NULL,'إعداد مسودات القوائم','إعداد مسودات قائمة المركز المالي وقائمة الدخل','الهيئة العامة للضرائب','القاهرة',3,2,'medium','in_progress',40,'2026-03-24','2026-04-10',NULL,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(14,NULL,'مراجعة ضريبية','مراجعة الالتزامات الضريبية والإقرارات','الهيئة العامة للضرائب','القاهرة',3,2,'high','todo',0,'2026-03-31','2026-04-15',NULL,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(15,NULL,'إعداد التقرير النهائي','إعداد تقرير المراجع وملاحظات الإفصاح','الهيئة العامة للضرائب','القاهرة',3,2,'medium','todo',0,'2026-04-20','2026-04-30',NULL,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(16,NULL,'جمع المستندات والبيانات','جمع القوائم والمستندات المالية من العميل','الهيئة العامة للضرائب','القاهرة',4,5,'high','completed',100,'2025-12-26','2026-04-02','2026-03-21',2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(17,NULL,'مراجعة الحسابات الأولية','مراجعة دفاتر اليومية والقيود والكشوف','الهيئة العامة للضرائب','القاهرة',4,2,'high','in_progress',60,'2026-03-23','2026-04-05',NULL,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(18,NULL,'إعداد مسودات القوائم','إعداد مسودات قائمة المركز المالي وقائمة الدخل','الهيئة العامة للضرائب','القاهرة',4,5,'medium','in_progress',40,'2026-03-24','2026-04-10',NULL,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(19,NULL,'مراجعة ضريبية','مراجعة الالتزامات الضريبية والإقرارات','الهيئة العامة للضرائب','القاهرة',4,2,'high','todo',0,'2026-03-31','2026-04-15',NULL,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(20,NULL,'إعداد التقرير النهائي','إعداد تقرير المراجع وملاحظات الإفصاح','الهيئة العامة للضرائب','القاهرة',4,5,'medium','todo',0,'2026-04-20','2026-04-30',NULL,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(21,NULL,'جمع المستندات والبيانات','جمع القوائم والمستندات المالية من العميل','الهيئة العامة للضرائب','القاهرة',5,2,'high','completed',100,'2026-02-26','2026-04-02','2026-03-21',2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(22,NULL,'مراجعة الحسابات الأولية','مراجعة دفاتر اليومية والقيود والكشوف','الهيئة العامة للضرائب','القاهرة',5,2,'high','in_progress',60,'2026-03-23','2026-04-05',NULL,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(23,NULL,'إعداد مسودات القوائم','إعداد مسودات قائمة المركز المالي وقائمة الدخل','الهيئة العامة للضرائب','القاهرة',5,2,'medium','in_progress',40,'2026-03-24','2026-04-10',NULL,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(24,NULL,'مراجعة ضريبية','مراجعة الالتزامات الضريبية والإقرارات','الهيئة العامة للضرائب','القاهرة',5,2,'high','todo',0,'2026-03-31','2026-04-15',NULL,2,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL),(25,NULL,'إعداد التقرير النهائي','إعداد تقرير المراجع وملاحظات الإفصاح','الهيئة العامة للضرائب','القاهرة',5,2,'medium','todo',0,'2026-04-20','2026-04-30',NULL,5,'2026-03-26 07:49:55','2026-03-26 07:49:55',NULL);
/*!40000 ALTER TABLE `tasks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tenants`
--

DROP TABLE IF EXISTS `tenants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tenants` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL COMMENT 'Subdomain or tenant identifier',
  `domain` varchar(255) DEFAULT NULL COMMENT 'Custom domain if any',
  `email` varchar(255) DEFAULT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `logo` varchar(255) DEFAULT NULL,
  `timezone` varchar(50) NOT NULL DEFAULT 'Africa/Cairo',
  `locale` varchar(10) NOT NULL DEFAULT 'ar',
  `settings` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Tenant-specific config' CHECK (json_valid(`settings`)),
  `status` enum('active','suspended','trial') NOT NULL DEFAULT 'active',
  `trial_ends_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tenants_slug_unique` (`slug`),
  KEY `tenants_slug_index` (`slug`),
  KEY `tenants_status_index` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tenants`
--

LOCK TABLES `tenants` WRITE;
/*!40000 ALTER TABLE `tenants` DISABLE KEYS */;
INSERT INTO `tenants` VALUES (1,'Default Company','default',NULL,NULL,NULL,NULL,NULL,'Africa/Cairo','ar',NULL,'active',NULL,'2026-03-26 07:43:48','2026-03-26 07:43:48');
/*!40000 ALTER TABLE `tenants` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ticket_messages`
--

DROP TABLE IF EXISTS `ticket_messages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ticket_messages` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `ticket_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `message` text NOT NULL,
  `is_internal` tinyint(1) NOT NULL DEFAULT 0,
  `attachments` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`attachments`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ticket_messages_user_id_foreign` (`user_id`),
  KEY `ticket_messages_ticket_id_index` (`ticket_id`),
  KEY `ticket_messages_tenant_id_index` (`tenant_id`),
  CONSTRAINT `ticket_messages_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ticket_messages_ticket_id_foreign` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ticket_messages_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ticket_messages`
--

LOCK TABLES `ticket_messages` WRITE;
/*!40000 ALTER TABLE `ticket_messages` DISABLE KEYS */;
INSERT INTO `ticket_messages` VALUES (1,NULL,1,2,'نود معرفة الموعد المتوقع لتسليم تقرير المراجعة السنوية.',0,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(2,NULL,1,4,'شكراً لتواصلك معنا. سنقوم بمراجعة طلبك والرد عليك في أقرب وقت.',0,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(3,NULL,1,1,'ملاحظة داخلية: يجب متابعة هذه التذكرة بشكل عاجل.',1,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(4,NULL,2,2,'أرجو إرسال نسخة مصدقة من القوائم المالية المعتمدة.',0,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(5,NULL,2,4,'تم استلام طلبك وجاري العمل عليه.',0,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(6,NULL,3,2,'الفاتورة الأخيرة تحتوي على مبلغ خاطئ. أرجو إصدار فاتورة تصحيحية.',0,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(7,NULL,3,2,'نحتاج مزيداً من المعلومات لحل مشكلتك. هل يمكنك تزويدنا بالتفاصيل؟',0,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(8,NULL,3,2,'ملاحظة داخلية: يجب متابعة هذه التذكرة بشكل عاجل.',1,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(9,NULL,4,2,'أود معرفة تفاصيل أتعاب المراجعة السنوية والخدمات الإضافية.',0,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(10,NULL,4,2,'تم حل المشكلة. نرجو إخبارنا إذا كنت بحاجة لأي مساعدة إضافية.',0,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(11,NULL,5,2,'موعد تقديم الإقرار قريب. أرجو إعطاء ملفنا أولوية.',0,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(12,NULL,5,2,'شكراً لصبرك. فريقنا يعمل على حل المشكلة.',0,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(13,NULL,5,2,'ملاحظة داخلية: يجب متابعة هذه التذكرة بشكل عاجل.',1,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(14,NULL,6,2,'الفاتورة المرسلة تحتوي على بند غير متفق عليه. أرجو المراجعة.',0,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(15,NULL,7,2,'نرغب في تحديد موعد اجتماع لتسليم التقرير ومناقشة الملاحظات.',0,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(16,NULL,7,2,'ملاحظة داخلية: يجب متابعة هذه التذكرة بشكل عاجل.',1,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(17,NULL,8,2,'لم يصلنا إشعار بموعد جلسة الموافقة. أرجو التأكد من بيانات التواصل.',0,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58');
/*!40000 ALTER TABLE `ticket_messages` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tickets`
--

DROP TABLE IF EXISTS `tickets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `tickets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `ticket_number` varchar(255) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `requester_id` bigint(20) unsigned NOT NULL,
  `assigned_to` bigint(20) unsigned DEFAULT NULL,
  `client_id` bigint(20) unsigned DEFAULT NULL,
  `status` enum('open','pending','resolved','closed') NOT NULL DEFAULT 'open',
  `priority` enum('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
  `type` varchar(255) DEFAULT NULL,
  `category` varchar(255) DEFAULT NULL,
  `last_response_at` timestamp NULL DEFAULT NULL,
  `resolved_at` timestamp NULL DEFAULT NULL,
  `closed_at` timestamp NULL DEFAULT NULL,
  `resolution_notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tickets_ticket_number_unique` (`ticket_number`),
  KEY `tickets_client_id_foreign` (`client_id`),
  KEY `tickets_status_priority_index` (`status`,`priority`),
  KEY `tickets_requester_id_index` (`requester_id`),
  KEY `tickets_assigned_to_index` (`assigned_to`),
  KEY `tickets_tenant_id_index` (`tenant_id`),
  CONSTRAINT `tickets_assigned_to_foreign` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tickets_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tickets_requester_id_foreign` FOREIGN KEY (`requester_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `tickets_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tickets`
--

LOCK TABLES `tickets` WRITE;
/*!40000 ALTER TABLE `tickets` DISABLE KEYS */;
INSERT INTO `tickets` VALUES (1,NULL,'TKT202603260001','استفسار عن موعد تسليم تقرير المراجعة','نود معرفة الموعد المتوقع لتسليم تقرير المراجعة السنوية.',2,2,1,'open','high','support',NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(2,NULL,'TKT202603260002','طلب نسخة من القوائم المالية','أرجو إرسال نسخة مصدقة من القوائم المالية المعتمدة.',2,2,3,'pending','medium','feature',NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(3,NULL,'TKT202603260003','تصحيح في الفاتورة - رقم المبلغ','الفاتورة الأخيرة تحتوي على مبلغ خاطئ. أرجو إصدار فاتورة تصحيحية.',2,4,3,'open','urgent','bug',NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(4,NULL,'TKT202603260004','استفسار عن أتعاب المراجعة','أود معرفة تفاصيل أتعاب المراجعة السنوية والخدمات الإضافية.',2,2,4,'resolved','low','inquiry',NULL,NULL,'2026-03-24 07:49:58',NULL,'تم إرسال عرض الأتعاب للعميل عبر البريد الإلكتروني.','2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(5,NULL,'TKT202603260005','طلب تسريع إعداد الإقرار الضريبي','موعد تقديم الإقرار قريب. أرجو إعطاء ملفنا أولوية.',2,1,1,'closed','medium','complaint',NULL,NULL,'2026-03-21 07:49:58','2026-03-22 07:49:58','تم إعداد الإقرار وتسليمه في الموعد.','2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(6,NULL,'TKT202603260006','مراجعة فاتورة أتعاب شهر أكتوبر','الفاتورة المرسلة تحتوي على بند غير متفق عليه. أرجو المراجعة.',2,1,1,'pending','high','support',NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(7,NULL,'TKT202603260007','طلب اجتماع لتسليم التقرير النهائي','نرغب في تحديد موعد اجتماع لتسليم التقرير ومناقشة الملاحظات.',2,4,5,'open','low','general',NULL,NULL,NULL,NULL,NULL,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(8,NULL,'TKT202603260008','عدم استلام إشعار موعد الموافقة الضريبية','لم يصلنا إشعار بموعد جلسة الموافقة. أرجو التأكد من بيانات التواصل.',2,4,1,'resolved','medium','bug',NULL,NULL,'2026-03-25 07:49:58',NULL,'تم تحديث البريد وإعادة إرسال الإشعار.','2026-03-26 07:49:58','2026-03-26 07:49:58',NULL);
/*!40000 ALTER TABLE `tickets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `timesheets`
--

DROP TABLE IF EXISTS `timesheets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `timesheets` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `project_id` bigint(20) unsigned DEFAULT NULL,
  `task_id` bigint(20) unsigned DEFAULT NULL,
  `date` date NOT NULL,
  `due_date` date DEFAULT NULL,
  `start_time` time NOT NULL,
  `end_time` time DEFAULT NULL,
  `hours` decimal(5,2) NOT NULL DEFAULT 0.00,
  `description` text DEFAULT NULL,
  `progress_percentage` tinyint(3) unsigned DEFAULT NULL,
  `status` enum('draft','pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `is_delayed` tinyint(1) NOT NULL DEFAULT 0,
  `delay_notes` text DEFAULT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `timesheets_approved_by_foreign` (`approved_by`),
  KEY `timesheets_user_id_index` (`user_id`),
  KEY `timesheets_project_id_index` (`project_id`),
  KEY `timesheets_task_id_index` (`task_id`),
  KEY `timesheets_date_index` (`date`),
  KEY `timesheets_status_index` (`status`),
  KEY `timesheets_user_id_status_index` (`user_id`,`status`),
  KEY `timesheets_tenant_id_index` (`tenant_id`),
  CONSTRAINT `timesheets_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `timesheets_project_id_foreign` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`) ON DELETE SET NULL,
  CONSTRAINT `timesheets_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE SET NULL,
  CONSTRAINT `timesheets_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `timesheets_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `timesheets`
--

LOCK TABLES `timesheets` WRITE;
/*!40000 ALTER TABLE `timesheets` DISABLE KEYS */;
/*!40000 ALTER TABLE `timesheets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `trip_section_fields`
--

DROP TABLE IF EXISTS `trip_section_fields`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `trip_section_fields` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `trip_section_id` bigint(20) unsigned NOT NULL,
  `key` varchar(255) NOT NULL,
  `value` text DEFAULT NULL,
  `order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `trip_section_fields_trip_section_id_foreign` (`trip_section_id`),
  KEY `trip_section_fields_tenant_id_index` (`tenant_id`),
  CONSTRAINT `trip_section_fields_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `trip_section_fields_trip_section_id_foreign` FOREIGN KEY (`trip_section_id`) REFERENCES `trip_sections` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `trip_section_fields`
--

LOCK TABLES `trip_section_fields` WRITE;
/*!40000 ALTER TABLE `trip_section_fields` DISABLE KEYS */;
INSERT INTO `trip_section_fields` VALUES (1,NULL,1,'نوع الرحلة','عمل',1,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(2,NULL,1,'الغرض','اجتماع عمل',2,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(3,NULL,2,'عدد الركاب','3',1,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(4,NULL,2,'وقت الوصول','09:15',2,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(5,NULL,3,'عدد الصناديق','15',1,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(6,NULL,3,'الوزن','250 كجم',2,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(7,NULL,4,'عدد الضيوف','2',1,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(8,NULL,4,'رقم الرحلة','SV-123',2,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(9,NULL,5,'نوع الصيانة','دورية',1,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(10,NULL,5,'الورشة','ورشة الصيانة المركزية',2,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(11,NULL,6,'نوع الاجتماع','اجتماع عمل',1,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(12,NULL,6,'المدة المتوقعة','3 ساعات',2,'2026-03-26 07:49:58','2026-03-26 07:49:58');
/*!40000 ALTER TABLE `trip_section_fields` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `trip_sections`
--

DROP TABLE IF EXISTS `trip_sections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `trip_sections` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `trip_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `trip_sections_trip_id_foreign` (`trip_id`),
  KEY `trip_sections_tenant_id_index` (`tenant_id`),
  CONSTRAINT `trip_sections_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `trip_sections_trip_id_foreign` FOREIGN KEY (`trip_id`) REFERENCES `trips` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `trip_sections`
--

LOCK TABLES `trip_sections` WRITE;
/*!40000 ALTER TABLE `trip_sections` DISABLE KEYS */;
INSERT INTO `trip_sections` VALUES (1,NULL,1,'معلومات الرحلة',1,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(2,NULL,1,'تفاصيل إضافية',2,'2026-03-26 07:49:57','2026-03-26 07:49:57'),(3,NULL,2,'معلومات التسليم',1,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(4,NULL,3,'معلومات الاستقبال',1,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(5,NULL,4,'معلومات الصيانة',1,'2026-03-26 07:49:58','2026-03-26 07:49:58'),(6,NULL,5,'معلومات الاجتماع',1,'2026-03-26 07:49:58','2026-03-26 07:49:58');
/*!40000 ALTER TABLE `trip_sections` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `trips`
--

DROP TABLE IF EXISTS `trips`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `trips` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `vehicle_id` bigint(20) unsigned NOT NULL,
  `trip_name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `trip_date` date NOT NULL,
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `duration_minutes` int(11) DEFAULT NULL,
  `origin` varchar(255) DEFAULT NULL,
  `destination` varchar(255) DEFAULT NULL,
  `distance_km` decimal(10,2) DEFAULT NULL,
  `cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `driver_type` enum('employee','external') NOT NULL DEFAULT 'employee',
  `driver_id` bigint(20) unsigned DEFAULT NULL,
  `external_driver_name` varchar(255) DEFAULT NULL,
  `external_driver_phone` varchar(255) DEFAULT NULL,
  `external_driver_id_number` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `trips_vehicle_id_foreign` (`vehicle_id`),
  KEY `trips_driver_id_foreign` (`driver_id`),
  KEY `trips_created_by_foreign` (`created_by`),
  KEY `trips_tenant_id_index` (`tenant_id`),
  CONSTRAINT `trips_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `trips_driver_id_foreign` FOREIGN KEY (`driver_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `trips_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `trips_vehicle_id_foreign` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `trips`
--

LOCK TABLES `trips` WRITE;
/*!40000 ALTER TABLE `trips` DISABLE KEYS */;
INSERT INTO `trips` VALUES (1,NULL,7,'رحلة عمل - زيارة العميل','رحلة لزيارة عميل في منطقة الرياض','2026-03-21','08:00:00','12:30:00',NULL,'المكتب الرئيسي - الرياض','مكتب العميل - حي العليا',45.50,150.00,'employee',2,NULL,NULL,NULL,'رحلة ناجحة - تم إتمام المهمة',1,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(2,NULL,1,'رحلة تسليم - منتجات','تسليم منتجات للعميل','2026-03-23','10:00:00','15:00:00',NULL,'المستودع','موقع العميل - جدة',120.00,350.00,'external',NULL,'أحمد محمد','0501234567','1234567890','تم التسليم بنجاح',5,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(3,NULL,1,'رحلة استقبال - ضيوف','استقبال ضيوف من المطار','2026-03-25','14:00:00','16:30:00',NULL,'مطار الملك خالد','الفندق - الرياض',35.00,200.00,'employee',4,NULL,NULL,NULL,'رحلة مريحة',2,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(4,NULL,5,'رحلة صيانة - السيارة','نقل السيارة للصيانة','2026-03-16','09:00:00','10:30:00',NULL,'المكتب','ورشة الصيانة',20.00,80.00,'employee',3,NULL,NULL,NULL,'تم نقل السيارة بنجاح',2,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL),(5,NULL,2,'رحلة عمل - اجتماع','رحلة لحضور اجتماع مهم','2026-03-28','07:30:00','11:00:00',NULL,'المكتب','مركز المؤتمرات',30.00,120.00,'employee',6,NULL,NULL,NULL,'رحلة مخططة',2,'2026-03-26 07:49:58','2026-03-26 07:49:58',NULL);
/*!40000 ALTER TABLE `trips` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_permission_overrides`
--

DROP TABLE IF EXISTS `user_permission_overrides`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_permission_overrides` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `permission_id` bigint(20) unsigned NOT NULL,
  `granted` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_permission_overrides_user_id_permission_id_unique` (`user_id`,`permission_id`),
  KEY `user_permission_overrides_permission_id_foreign` (`permission_id`),
  KEY `user_permission_overrides_user_id_index` (`user_id`),
  KEY `user_permission_overrides_tenant_id_index` (`tenant_id`),
  CONSTRAINT `user_permission_overrides_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `user_permission_overrides_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `user_permission_overrides_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_permission_overrides`
--

LOCK TABLES `user_permission_overrides` WRITE;
/*!40000 ALTER TABLE `user_permission_overrides` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_permission_overrides` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_role`
--

DROP TABLE IF EXISTS `user_role`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_role` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `role_id` bigint(20) unsigned NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `assigned_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_role_user_id_role_id_unique` (`user_id`,`role_id`),
  KEY `user_role_assigned_by_foreign` (`assigned_by`),
  KEY `user_role_user_id_index` (`user_id`),
  KEY `user_role_role_id_index` (`role_id`),
  CONSTRAINT `user_role_assigned_by_foreign` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `user_role_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `user_role_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_role`
--

LOCK TABLES `user_role` WRITE;
/*!40000 ALTER TABLE `user_role` DISABLE KEYS */;
INSERT INTO `user_role` VALUES (1,1,1,'2026-03-26 07:49:54',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(2,2,2,'2026-03-26 07:49:54',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(3,3,6,'2026-03-26 07:49:54',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(4,4,4,'2026-03-26 07:49:54',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(5,5,5,'2026-03-26 07:49:54',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54'),(6,6,7,'2026-03-26 07:49:54',NULL,'2026-03-26 07:49:54','2026-03-26 07:49:54');
/*!40000 ALTER TABLE `user_role` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_security_events`
--

DROP TABLE IF EXISTS `user_security_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_security_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `session_id` varchar(191) DEFAULT NULL,
  `event_type` varchar(40) NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `device_label` varchar(512) DEFAULT NULL,
  `location_summary` varchar(512) DEFAULT NULL,
  `meta` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`meta`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_security_events_user_id_created_at_index` (`user_id`,`created_at`),
  KEY `user_security_events_session_id_index` (`session_id`),
  CONSTRAINT `user_security_events_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_security_events`
--

LOCK TABLES `user_security_events` WRITE;
/*!40000 ALTER TABLE `user_security_events` DISABLE KEYS */;
INSERT INTO `user_security_events` VALUES (1,NULL,NULL,'login_failed','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','Chrome — Windows 10/11',NULL,'{\"email\":\"superadmin@admin.com\"}','2026-03-26 07:47:57','2026-03-26 07:47:57');
/*!40000 ALTER TABLE `user_security_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_sessions`
--

DROP TABLE IF EXISTS `user_sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_sessions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `personal_access_token_id` bigint(20) unsigned DEFAULT NULL,
  `laravel_session_id` varchar(191) DEFAULT NULL,
  `device_info` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `last_seen_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_sessions_personal_access_token_id_unique` (`personal_access_token_id`),
  UNIQUE KEY `user_sessions_laravel_session_id_unique` (`laravel_session_id`),
  KEY `user_sessions_user_id_last_seen_at_index` (`user_id`,`last_seen_at`),
  KEY `user_sessions_expires_at_index` (`expires_at`),
  KEY `user_sessions_last_seen_at_index` (`last_seen_at`),
  CONSTRAINT `user_sessions_personal_access_token_id_foreign` FOREIGN KEY (`personal_access_token_id`) REFERENCES `personal_access_tokens` (`id`) ON DELETE CASCADE,
  CONSTRAINT `user_sessions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_sessions`
--

LOCK TABLES `user_sessions` WRITE;
/*!40000 ALTER TABLE `user_sessions` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_sessions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `first_name` varchar(255) DEFAULT NULL,
  `last_name` varchar(255) DEFAULT NULL,
  `email` varchar(255) NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `two_factor_secret` text DEFAULT NULL,
  `two_factor_recovery_codes` text DEFAULT NULL,
  `two_factor_confirmed_at` timestamp NULL DEFAULT NULL,
  `role` varchar(255) NOT NULL DEFAULT 'client',
  `department_id` bigint(20) unsigned DEFAULT NULL,
  `branch_id` bigint(20) unsigned DEFAULT NULL,
  `designation_id` bigint(20) unsigned DEFAULT NULL,
  `employee_code` varchar(255) DEFAULT NULL,
  `phone` varchar(255) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `gender` enum('male','female') DEFAULT NULL,
  `joining_date` date DEFAULT NULL,
  `termination_date` date DEFAULT NULL,
  `employment_type` enum('full-time','part-time','contract') DEFAULT NULL,
  `salary` decimal(10,2) DEFAULT NULL,
  `payroll_mode` varchar(20) NOT NULL DEFAULT 'schema',
  `payroll_schema_id` bigint(20) unsigned DEFAULT NULL,
  `payroll_custom_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`payroll_custom_json`)),
  `status` enum('active','inactive','suspended') NOT NULL DEFAULT 'active',
  `address` text DEFAULT NULL,
  `city` varchar(255) DEFAULT NULL,
  `postal_code` varchar(255) DEFAULT NULL,
  `emergency_contact_name` varchar(255) DEFAULT NULL,
  `emergency_contact_phone` varchar(255) DEFAULT NULL,
  `profile_picture` varchar(255) DEFAULT NULL,
  `permissions` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`permissions`)),
  `last_activity_at` timestamp NULL DEFAULT NULL,
  `notify_project_chat` tinyint(1) NOT NULL DEFAULT 1,
  `notification_preferences` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`notification_preferences`)),
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `portal_password_recoverable` text DEFAULT NULL,
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  UNIQUE KEY `users_employee_code_unique` (`employee_code`),
  KEY `users_branch_id_foreign` (`branch_id`),
  KEY `users_role_index` (`role`),
  KEY `users_status_index` (`status`),
  KEY `users_department_id_status_index` (`department_id`,`status`),
  KEY `users_tenant_id_index` (`tenant_id`),
  KEY `users_tenant_id_created_at_index` (`tenant_id`,`created_at`),
  KEY `users_payroll_schema_id_foreign` (`payroll_schema_id`),
  CONSTRAINT `users_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `branches` (`id`) ON DELETE SET NULL,
  CONSTRAINT `users_payroll_schema_id_foreign` FOREIGN KEY (`payroll_schema_id`) REFERENCES `payroll_schema` (`id`) ON DELETE SET NULL,
  CONSTRAINT `users_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,1,'مدير عام المكتب','مدير عام','المكتب','superadmin@admin.com','2026-03-26 07:49:52','$2y$12$OE/bP/3pWjeKIgOcgAstA.DjiRwHBdaKf6QtCEVGYECP6tNeE.cGO',NULL,NULL,NULL,'superadmin',2,1,7,'EMP0001',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'schema',NULL,NULL,'active',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,1,NULL,NULL,'2026-03-26 07:49:52','2026-03-26 07:49:58',NULL,NULL,NULL,0),(2,1,'مدير النظام - مكتب المحاسبة','مدير النظام','مكتب المحاسبة','admin@demo.com','2026-03-26 07:49:53','$2y$12$F/dIzeOF9jTqbtqxMnjz8.ko7JNna.dZc6OLR4z/NmnVQV3s5wEVC',NULL,NULL,NULL,'admin',1,1,5,'EMP0002',NULL,NULL,NULL,NULL,NULL,NULL,9795.00,'schema',NULL,NULL,'active',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,1,NULL,NULL,'2026-03-26 07:49:53','2026-03-26 07:49:58',NULL,NULL,NULL,0),(3,1,'شركة العميل للمراجعة','شركة العميل','للمراجعة','client@demo.com','2026-03-26 07:49:53','$2y$12$yEH8XE7qWBawK09ch2wrXuQCVTw07khHw6dMX2Kpc3DMpHWx3PiS2',NULL,NULL,NULL,'client',NULL,2,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'schema',NULL,NULL,'active',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,1,NULL,NULL,'2026-03-26 07:49:53','2026-03-26 07:49:58',NULL,NULL,NULL,0),(4,1,'محاسب أول - فريق المراجعة','محاسب أول','فريق المراجعة','staff@demo.com','2026-03-26 07:49:53','$2y$12$s54NLIB7/.WmjNW/FtcxQ.7BOX5sTN0LUGrdAWhAnwY4GjLd.kJzy',NULL,NULL,NULL,'staff',5,2,1,'EMP0004',NULL,NULL,NULL,NULL,NULL,NULL,9463.00,'schema',NULL,NULL,'active',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,1,NULL,NULL,'2026-03-26 07:49:53','2026-03-26 07:49:58',NULL,NULL,NULL,0),(5,1,'محاسب - قسم المحاسبة','محاسب','قسم المحاسبة','employee@demo.com','2026-03-26 07:49:53','$2y$12$byURN0L1cxjDEgPKlvWdNucWhMyGIc3YG0qpAhVscjh3FeRUkaLHy',NULL,NULL,NULL,'employee',3,3,4,'EMP0005',NULL,NULL,NULL,NULL,NULL,NULL,13613.00,'schema',NULL,NULL,'active',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,1,NULL,NULL,'2026-03-26 07:49:53','2026-03-26 07:49:58',NULL,NULL,NULL,0),(6,1,'شريك المكتب المحاسبي','شريك المكتب','المحاسبي','partner@demo.com','2026-03-26 07:49:54','$2y$12$OkGKVJ1ZUuuW5AlgfO.8cu20oCebf1HTw8AGTzsEQqKd6OuPD9wti',NULL,NULL,NULL,'partner',NULL,3,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'schema',NULL,NULL,'active',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,1,NULL,NULL,'2026-03-26 07:49:54','2026-03-26 07:49:58',NULL,NULL,NULL,0);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vehicles`
--

DROP TABLE IF EXISTS `vehicles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `plate_number` varchar(255) NOT NULL,
  `type` varchar(255) DEFAULT NULL,
  `brand` varchar(255) DEFAULT NULL,
  `model` varchar(255) DEFAULT NULL,
  `year` year(4) DEFAULT NULL,
  `color` varchar(255) DEFAULT NULL,
  `source_type` enum('asset','rented') NOT NULL DEFAULT 'asset',
  `asset_id` bigint(20) unsigned DEFAULT NULL,
  `rental_company` varchar(255) DEFAULT NULL,
  `rental_contact` varchar(255) DEFAULT NULL,
  `rental_cost` decimal(10,2) DEFAULT NULL,
  `status` enum('available','in_use','maintenance','out_of_service') NOT NULL DEFAULT 'available',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `vehicles_plate_number_unique` (`plate_number`),
  KEY `vehicles_asset_id_foreign` (`asset_id`),
  KEY `vehicles_tenant_id_index` (`tenant_id`),
  CONSTRAINT `vehicles_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `vehicles_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vehicles`
--

LOCK TABLES `vehicles` WRITE;
/*!40000 ALTER TABLE `vehicles` DISABLE KEYS */;
INSERT INTO `vehicles` VALUES (1,NULL,'تويوتا كامري - 001','ABC-1234','سيدان','تويوتا','كامري',2023,'أبيض','asset',1,NULL,NULL,NULL,'available',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(2,NULL,'تويوتا كامري - 002','ABC-1235','سيدان','تويوتا','كامري',2023,'أسود','asset',2,NULL,NULL,NULL,'available',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(3,NULL,'هوندا أكورد - 001','DEF-5678','سيدان','هوندا','أكورد',2022,'فضي','asset',3,NULL,NULL,NULL,'in_use',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(4,NULL,'نيسان ألتيما - 001','GHI-9012','سيدان','نيسان','ألتيما',2024,'أزرق','asset',4,NULL,NULL,NULL,'available',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(5,NULL,'تويوتا هايلوكس - 001','JKL-3456','شاحنة','تويوتا','هايلوكس',2022,'أبيض','asset',5,NULL,NULL,NULL,'maintenance',NULL,'2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(6,NULL,'سيارة تأجير - مرسيدس','RENT-001','سيدان','مرسيدس','C-Class',2024,'أسود','rented',NULL,'شركة تأجير السيارات الفاخرة','01234567890',5000.00,'available','سيارة تأجير شهري','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL),(7,NULL,'سيارة تأجير - BMW','RENT-002','سيدان','BMW','Series 3',2024,'أبيض','rented',NULL,'شركة تأجير السيارات الفاخرة','01234567890',6000.00,'available','سيارة تأجير شهري','2026-03-26 07:49:57','2026-03-26 07:49:57',NULL);
/*!40000 ALTER TABLE `vehicles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `warehouses`
--

DROP TABLE IF EXISTS `warehouses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `warehouses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tenant_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `code` varchar(50) DEFAULT NULL,
  `location` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `warehouses_code_unique` (`code`),
  KEY `warehouses_tenant_id_index` (`tenant_id`),
  CONSTRAINT `warehouses_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `warehouses`
--

LOCK TABLES `warehouses` WRITE;
/*!40000 ALTER TABLE `warehouses` DISABLE KEYS */;
/*!40000 ALTER TABLE `warehouses` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-03-26 10:06:18
