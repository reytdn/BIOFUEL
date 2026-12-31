-- BioLoop: the whole database with sample data in one import (phpMyAdmin > Import).
-- For a NEW setup only: it deletes and recreates the `bioloop` database.
DROP DATABASE IF EXISTS bioloop;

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

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `bioloop` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci */;

USE `bioloop`;
DROP TABLE IF EXISTS `access_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `access_requests` (
  `request_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `first_name` varchar(60) NOT NULL,
  `middle_name` varchar(60) DEFAULT NULL,
  `last_name` varchar(60) NOT NULL,
  `suffix` enum('Jr.','Sr.','II','III','IV','V') DEFAULT NULL,
  `affiliation_id` int(10) unsigned NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` datetime DEFAULT NULL,
  `reviewed_by` int(10) unsigned DEFAULT NULL,
  `granted_credential_id` int(10) unsigned DEFAULT NULL,
  `contact_number` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`request_id`),
  KEY `ix_requests_status` (`status`,`created_at`),
  KEY `ix_requests_email` (`email`),
  KEY `fk_request_affiliation` (`affiliation_id`),
  KEY `fk_request_reviewer` (`reviewed_by`),
  KEY `fk_request_granted` (`granted_credential_id`),
  CONSTRAINT `fk_request_affiliation` FOREIGN KEY (`affiliation_id`) REFERENCES `affiliation` (`affiliation_id`),
  CONSTRAINT `fk_request_granted` FOREIGN KEY (`granted_credential_id`) REFERENCES `user_credentials` (`credential_id`),
  CONSTRAINT `fk_request_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `user_credentials` (`credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `access_requests` WRITE;
/*!40000 ALTER TABLE `access_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `access_requests` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `account_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `account_events` (
  `event_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `credential_id` int(10) unsigned DEFAULT NULL,
  `actor_id` int(10) unsigned DEFAULT NULL,
  `event_type` varchar(30) NOT NULL,
  `detail` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`event_id`),
  KEY `ix_events_time` (`created_at`),
  KEY `ix_events_account` (`credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `account_events` WRITE;
/*!40000 ALTER TABLE `account_events` DISABLE KEYS */;
/*!40000 ALTER TABLE `account_events` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `admin_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_accounts` (
  `credential_id` int(10) unsigned NOT NULL,
  `account_code` varchar(12) NOT NULL,
  `first_name` varchar(60) NOT NULL,
  `middle_name` varchar(60) DEFAULT NULL,
  `last_name` varchar(60) NOT NULL,
  `suffix` enum('Jr.','Sr.','II','III','IV','V') DEFAULT NULL,
  `affiliation_id` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`credential_id`),
  UNIQUE KEY `uq_admin_code` (`account_code`),
  KEY `fk_admin_affiliation` (`affiliation_id`),
  CONSTRAINT `fk_admin_affiliation` FOREIGN KEY (`affiliation_id`) REFERENCES `affiliation` (`affiliation_id`),
  CONSTRAINT `fk_admin_credentials` FOREIGN KEY (`credential_id`) REFERENCES `user_credentials` (`credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `admin_accounts` WRITE;
/*!40000 ALTER TABLE `admin_accounts` DISABLE KEYS */;
INSERT INTO `admin_accounts` VALUES
(1,'ADM-MR26001','Maria',NULL,'Reyes',NULL,1,'2026-12-27 21:46:56');
/*!40000 ALTER TABLE `admin_accounts` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `adviser_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `adviser_accounts` (
  `credential_id` int(10) unsigned NOT NULL,
  `account_code` varchar(12) NOT NULL,
  `first_name` varchar(60) NOT NULL,
  `middle_name` varchar(60) DEFAULT NULL,
  `last_name` varchar(60) NOT NULL,
  `suffix` enum('Jr.','Sr.','II','III','IV','V') DEFAULT NULL,
  `affiliation_id` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`credential_id`),
  UNIQUE KEY `uq_adviser_code` (`account_code`),
  KEY `fk_adviser_affiliation` (`affiliation_id`),
  CONSTRAINT `fk_adviser_affiliation` FOREIGN KEY (`affiliation_id`) REFERENCES `affiliation` (`affiliation_id`),
  CONSTRAINT `fk_adviser_credentials` FOREIGN KEY (`credential_id`) REFERENCES `user_credentials` (`credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `adviser_accounts` WRITE;
/*!40000 ALTER TABLE `adviser_accounts` DISABLE KEYS */;
INSERT INTO `adviser_accounts` VALUES
(8,'ADV-CI26001','Crisostomo',NULL,'Ibarra',NULL,4,'2026-12-27 21:46:57');
/*!40000 ALTER TABLE `adviser_accounts` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `affiliation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `affiliation` (
  `affiliation_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `access_level` enum('admin','adviser','operator','donor') NOT NULL,
  `affiliation_name` varchar(60) NOT NULL,
  `sort_order` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `category` enum('individual','school','restaurant','stall') DEFAULT NULL,
  PRIMARY KEY (`affiliation_id`),
  UNIQUE KEY `uq_affiliation` (`access_level`,`affiliation_name`)
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `affiliation` WRITE;
/*!40000 ALTER TABLE `affiliation` DISABLE KEYS */;
INSERT INTO `affiliation` VALUES
(1,'admin','Data Team',1,1,NULL),
(2,'admin','Developer',2,1,NULL),
(3,'adviser','School Adviser',1,1,NULL),
(4,'adviser','Lab Adviser',2,1,NULL),
(5,'operator','Operator',1,1,NULL),
(6,'donor','Restaurant A',1,1,'restaurant'),
(7,'donor','Restaurant B',2,1,'restaurant'),
(8,'donor','Restaurant C',3,1,'restaurant'),
(9,'donor','Stall A',4,1,'stall'),
(10,'donor','Stall B',5,1,'stall'),
(11,'donor','Stall C',6,1,'stall'),
(12,'donor','NU Canteen',7,1,'school'),
(13,'donor','Individual',0,1,'individual');
/*!40000 ALTER TABLE `affiliation` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `app_setting`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `app_setting` (
  `setting_key` varchar(40) NOT NULL,
  `setting_value` varchar(255) NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  `updated_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`setting_key`),
  KEY `fk_setting_updated_by` (`updated_by`),
  CONSTRAINT `fk_setting_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `user_credentials` (`credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `app_setting` WRITE;
/*!40000 ALTER TABLE `app_setting` DISABLE KEYS */;
INSERT INTO `app_setting` VALUES
('points_per_liter','10',NULL,NULL);
/*!40000 ALTER TABLE `app_setting` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `audit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_log` (
  `log_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `area` enum('record','batch','config') NOT NULL,
  `ref_id` int(10) unsigned NOT NULL,
  `ref_code` varchar(130) NOT NULL,
  `action` enum('create','edit','delete') NOT NULL,
  `reason` varchar(255) NOT NULL,
  `snapshot` text NOT NULL,
  `changed_by` int(10) unsigned NOT NULL,
  `changed_at` datetime NOT NULL,
  PRIMARY KEY (`log_id`),
  KEY `ix_audit_ref` (`area`,`ref_id`,`log_id`),
  KEY `ix_audit_time` (`changed_at`),
  KEY `fk_audit_user` (`changed_by`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`changed_by`) REFERENCES `user_credentials` (`credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `audit_log` WRITE;
/*!40000 ALTER TABLE `audit_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `audit_log` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `batch`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `batch` (
  `batch_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `batch_code` varchar(13) NOT NULL,
  `stage` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `created_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`batch_id`),
  UNIQUE KEY `uq_batch_code` (`batch_code`),
  KEY `fk_batch_creator` (`created_by`),
  KEY `fk_batch_stage` (`stage`),
  CONSTRAINT `fk_batch_creator` FOREIGN KEY (`created_by`) REFERENCES `user_credentials` (`credential_id`),
  CONSTRAINT `fk_batch_stage` FOREIGN KEY (`stage`) REFERENCES `batch_stage` (`stage_no`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `batch` WRITE;
/*!40000 ALTER TABLE `batch` DISABLE KEYS */;
INSERT INTO `batch` VALUES
(1,'UCO-26-0001',0,5,'2026-12-23 21:46:57','2026-12-23 21:46:57'),
(2,'UCO-26-0002',0,5,'2026-12-25 21:46:57','2026-12-25 21:46:57'),
(3,'UCO-26-0003',0,5,'2026-12-27 19:46:57','2026-12-27 19:46:57');
/*!40000 ALTER TABLE `batch` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `batch_decision`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `batch_decision` (
  `batch_id` int(10) unsigned NOT NULL,
  `decision` enum('on_hold','rejected') NOT NULL,
  `decided_by` int(10) unsigned NOT NULL,
  `decided_at` datetime NOT NULL,
  PRIMARY KEY (`batch_id`),
  KEY `fk_decision_user` (`decided_by`),
  CONSTRAINT `fk_decision_batch` FOREIGN KEY (`batch_id`) REFERENCES `batch` (`batch_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_decision_user` FOREIGN KEY (`decided_by`) REFERENCES `user_credentials` (`credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `batch_decision` WRITE;
/*!40000 ALTER TABLE `batch_decision` DISABLE KEYS */;
/*!40000 ALTER TABLE `batch_decision` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `batch_profile`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `batch_profile` (
  `batch_id` int(10) unsigned NOT NULL,
  `appearance` varchar(80) DEFAULT NULL,
  `biodiesel_kg` decimal(8,2) DEFAULT NULL,
  `glycerol_kg` decimal(8,2) DEFAULT NULL,
  PRIMARY KEY (`batch_id`),
  CONSTRAINT `fk_profile_batch` FOREIGN KEY (`batch_id`) REFERENCES `batch` (`batch_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `batch_profile` WRITE;
/*!40000 ALTER TABLE `batch_profile` DISABLE KEYS */;
/*!40000 ALTER TABLE `batch_profile` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `batch_reagent`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `batch_reagent` (
  `batch_id` int(10) unsigned NOT NULL,
  `step` enum('esterification','transesterification') NOT NULL,
  `reagent_id` int(10) unsigned NOT NULL,
  `amount` decimal(8,2) NOT NULL,
  PRIMARY KEY (`batch_id`,`step`,`reagent_id`),
  KEY `ix_br_reagent` (`reagent_id`),
  CONSTRAINT `fk_br_reagent` FOREIGN KEY (`reagent_id`) REFERENCES `reagent` (`reagent_id`),
  CONSTRAINT `fk_br_step` FOREIGN KEY (`batch_id`, `step`) REFERENCES `batch_step` (`batch_id`, `step`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `batch_reagent` WRITE;
/*!40000 ALTER TABLE `batch_reagent` DISABLE KEYS */;
/*!40000 ALTER TABLE `batch_reagent` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `batch_source`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `batch_source` (
  `batch_id` int(10) unsigned NOT NULL,
  `pickup_id` int(10) unsigned NOT NULL,
  `liters` decimal(8,2) NOT NULL,
  PRIMARY KEY (`batch_id`,`pickup_id`),
  KEY `ix_source_pickup` (`pickup_id`),
  CONSTRAINT `fk_source_batch` FOREIGN KEY (`batch_id`) REFERENCES `batch` (`batch_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_source_pickup` FOREIGN KEY (`pickup_id`) REFERENCES `pickup_request` (`pickup_id`),
  CONSTRAINT `ck_source_liters` CHECK (`liters` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `batch_source` WRITE;
/*!40000 ALTER TABLE `batch_source` DISABLE KEYS */;
INSERT INTO `batch_source` VALUES
(1,1,60.00),
(2,2,30.00),
(2,3,25.00),
(3,4,40.00);
/*!40000 ALTER TABLE `batch_source` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `batch_stage`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `batch_stage` (
  `stage_no` tinyint(3) unsigned NOT NULL,
  `stage_name` varchar(30) NOT NULL,
  PRIMARY KEY (`stage_no`),
  UNIQUE KEY `uq_stage_name` (`stage_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `batch_stage` WRITE;
/*!40000 ALTER TABLE `batch_stage` DISABLE KEYS */;
INSERT INTO `batch_stage` VALUES
(0,'Intake'),
(1,'Processing'),
(2,'Release');
/*!40000 ALTER TABLE `batch_stage` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `batch_stage_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `batch_stage_log` (
  `batch_id` int(10) unsigned NOT NULL,
  `stage_no` tinyint(3) unsigned NOT NULL,
  `entered_at` datetime NOT NULL,
  `entered_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`batch_id`,`stage_no`),
  KEY `ix_stage_log_stage` (`stage_no`),
  KEY `fk_bsl_user` (`entered_by`),
  CONSTRAINT `fk_bsl_batch` FOREIGN KEY (`batch_id`) REFERENCES `batch` (`batch_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bsl_stage` FOREIGN KEY (`stage_no`) REFERENCES `batch_stage` (`stage_no`),
  CONSTRAINT `fk_bsl_user` FOREIGN KEY (`entered_by`) REFERENCES `user_credentials` (`credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `batch_stage_log` WRITE;
/*!40000 ALTER TABLE `batch_stage_log` DISABLE KEYS */;
INSERT INTO `batch_stage_log` VALUES
(1,0,'2026-12-23 21:46:57',5),
(2,0,'2026-12-25 21:46:57',5),
(3,0,'2026-12-27 19:46:57',5);
/*!40000 ALTER TABLE `batch_stage_log` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `batch_step`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `batch_step` (
  `batch_id` int(10) unsigned NOT NULL,
  `step` enum('esterification','transesterification') NOT NULL,
  `temperature_c` decimal(5,1) DEFAULT NULL,
  `time_min` decimal(7,1) DEFAULT NULL,
  `molar_ratio` decimal(5,2) DEFAULT NULL,
  `agitation_rpm` decimal(7,1) DEFAULT NULL,
  `settling_h` decimal(6,1) DEFAULT NULL,
  `resulting_ffa` decimal(5,2) DEFAULT NULL,
  PRIMARY KEY (`batch_id`,`step`),
  CONSTRAINT `fk_step_batch` FOREIGN KEY (`batch_id`) REFERENCES `batch` (`batch_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `batch_step` WRITE;
/*!40000 ALTER TABLE `batch_step` DISABLE KEYS */;
/*!40000 ALTER TABLE `batch_step` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `bin`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `bin` (
  `bin_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `bin_code` varchar(10) NOT NULL,
  `location_id` int(10) unsigned NOT NULL,
  `bin_sensor` varchar(30) NOT NULL DEFAULT 'ESP32',
  `bin_status` enum('online','offline','maintenance') NOT NULL DEFAULT 'online',
  `bin_marked_full` tinyint(1) NOT NULL DEFAULT 0,
  `bin_capacity` decimal(7,2) NOT NULL DEFAULT 200.00,
  `bin_current_volume` decimal(7,2) NOT NULL DEFAULT 0.00,
  `bin_current_weight` decimal(8,2) GENERATED ALWAYS AS (round(`bin_current_volume` * 0.915,2)) STORED,
  `bin_current_moisture` decimal(5,2) NOT NULL DEFAULT 0.00,
  `bin_temperature` decimal(4,1) NOT NULL DEFAULT 0.0,
  PRIMARY KEY (`bin_id`),
  UNIQUE KEY `uq_bin_code` (`bin_code`),
  KEY `fk_bin_location` (`location_id`),
  CONSTRAINT `fk_bin_location` FOREIGN KEY (`location_id`) REFERENCES `location` (`location_id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `bin` WRITE;
/*!40000 ALTER TABLE `bin` DISABLE KEYS */;
INSERT INTO `bin` (`bin_id`, `bin_code`, `location_id`, `bin_sensor`, `bin_status`, `bin_marked_full`, `bin_capacity`, `bin_current_volume`, `bin_current_moisture`, `bin_temperature`) VALUES
(1,'BIN-001',1,'ESP32','online',0,200.00,134.00,1.38,28.4),
(2,'BIN-002',2,'ESP32','offline',0,200.00,80.00,3.00,29.3),
(3,'BIN-003',3,'ESP32','online',0,200.00,178.00,1.40,27.9);
/*!40000 ALTER TABLE `bin` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `code_counters`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `code_counters` (
  `counter_key` varchar(8) NOT NULL,
  `year_code` char(2) NOT NULL,
  `last_number` int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`counter_key`,`year_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `code_counters` WRITE;
/*!40000 ALTER TABLE `code_counters` DISABLE KEYS */;
INSERT INTO `code_counters` VALUES
('ADM','26',1),
('ADV','26',1),
('DEL','26',0),
('DEP','26',8),
('DON','26',3),
('OPR','26',3),
('PU','26',6),
('TR','26',14),
('UCO','26',3);
/*!40000 ALTER TABLE `code_counters` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `delivery_batch`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `delivery_batch` (
  `delivery_id` int(10) unsigned NOT NULL,
  `batch_id` int(10) unsigned NOT NULL,
  `liters` decimal(8,2) NOT NULL,
  PRIMARY KEY (`delivery_id`,`batch_id`),
  KEY `ix_delivery_batch_batch` (`batch_id`),
  CONSTRAINT `fk_dbat_batch` FOREIGN KEY (`batch_id`) REFERENCES `batch` (`batch_id`),
  CONSTRAINT `fk_dbat_delivery` FOREIGN KEY (`delivery_id`) REFERENCES `delivery_order` (`delivery_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `delivery_batch` WRITE;
/*!40000 ALTER TABLE `delivery_batch` DISABLE KEYS */;
/*!40000 ALTER TABLE `delivery_batch` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `delivery_order`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `delivery_order` (
  `delivery_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `delivery_code` varchar(13) NOT NULL,
  `recipient_id` int(10) unsigned NOT NULL,
  `status` enum('scheduled','in_transit','delivered') NOT NULL DEFAULT 'scheduled',
  `scheduled_date` date NOT NULL,
  `in_transit_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `created_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`delivery_id`),
  UNIQUE KEY `uq_delivery_code` (`delivery_code`),
  KEY `ix_delivery_status` (`status`,`scheduled_date`),
  KEY `fk_delivery_creator` (`created_by`),
  KEY `fk_delivery_recipient` (`recipient_id`),
  CONSTRAINT `fk_delivery_creator` FOREIGN KEY (`created_by`) REFERENCES `user_credentials` (`credential_id`),
  CONSTRAINT `fk_delivery_recipient` FOREIGN KEY (`recipient_id`) REFERENCES `recipient` (`recipient_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `delivery_order` WRITE;
/*!40000 ALTER TABLE `delivery_order` DISABLE KEYS */;
/*!40000 ALTER TABLE `delivery_order` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `deposit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `deposit` (
  `deposit_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `bin_id` int(10) unsigned NOT NULL,
  `deposit_volume` decimal(7,2) NOT NULL,
  `deposit_weight` decimal(8,2) GENERATED ALWAYS AS (round(`deposit_volume` * 0.915,2)) STORED,
  `deposited_at` datetime NOT NULL,
  PRIMARY KEY (`deposit_id`),
  KEY `idx_deposit_bin_time` (`bin_id`,`deposited_at`),
  CONSTRAINT `fk_deposit_bin` FOREIGN KEY (`bin_id`) REFERENCES `bin` (`bin_id`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `deposit` WRITE;
/*!40000 ALTER TABLE `deposit` DISABLE KEYS */;
INSERT INTO `deposit` (`deposit_id`, `bin_id`, `deposit_volume`, `deposited_at`) VALUES
(1,1,2.62,'2026-12-27 21:45:57'),
(2,1,5.70,'2026-12-03 21:46:57'),
(3,1,8.40,'2026-12-07 21:46:57'),
(4,1,4.10,'2026-12-13 21:46:57'),
(5,3,6.20,'2026-12-18 21:46:57'),
(6,1,4.90,'2026-12-21 21:46:57'),
(7,3,7.50,'2026-12-24 21:46:57'),
(8,1,13.20,'2026-12-26 21:46:57'),
(9,1,4.80,'2026-12-27 21:01:57'),
(10,1,3.40,'2026-12-27 21:28:57');
/*!40000 ALTER TABLE `deposit` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `donor_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `donor_accounts` (
  `credential_id` int(10) unsigned NOT NULL,
  `account_code` varchar(12) NOT NULL,
  `first_name` varchar(60) NOT NULL,
  `middle_name` varchar(60) DEFAULT NULL,
  `last_name` varchar(60) NOT NULL,
  `suffix` enum('Jr.','Sr.','II','III','IV','V') DEFAULT NULL,
  `affiliation_id` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `contact_number` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`credential_id`),
  UNIQUE KEY `uq_donor_code` (`account_code`),
  KEY `fk_donor_affiliation` (`affiliation_id`),
  CONSTRAINT `fk_donor_affiliation` FOREIGN KEY (`affiliation_id`) REFERENCES `affiliation` (`affiliation_id`),
  CONSTRAINT `fk_donor_credentials` FOREIGN KEY (`credential_id`) REFERENCES `user_credentials` (`credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `donor_accounts` WRITE;
/*!40000 ALTER TABLE `donor_accounts` DISABLE KEYS */;
INSERT INTO `donor_accounts` VALUES
(2,'DON-JC26001','Juan',NULL,'Cruz',NULL,6,'2026-12-27 21:46:57',NULL),
(3,'DON-AS26002','Ana',NULL,'Santos',NULL,7,'2026-12-27 21:46:57',NULL),
(4,'DON-LG26003','Liza',NULL,'Garcia',NULL,12,'2026-12-27 21:46:57',NULL);
/*!40000 ALTER TABLE `donor_accounts` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `donor_alert_setting`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `donor_alert_setting` (
  `donor_id` int(10) unsigned NOT NULL,
  `sms` tinyint(1) NOT NULL DEFAULT 1,
  `in_app` tinyint(1) NOT NULL DEFAULT 1,
  `reward_reminders` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`donor_id`),
  CONSTRAINT `fk_alert_donor` FOREIGN KEY (`donor_id`) REFERENCES `donor_accounts` (`credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `donor_alert_setting` WRITE;
/*!40000 ALTER TABLE `donor_alert_setting` DISABLE KEYS */;
/*!40000 ALTER TABLE `donor_alert_setting` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `donor_deposit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `donor_deposit` (
  `entry_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `entry_code` varchar(15) NOT NULL,
  `donor_id` int(10) unsigned NOT NULL,
  `bin_id` int(10) unsigned NOT NULL,
  `scanned_at` datetime NOT NULL,
  `status` enum('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  `deposit_id` int(10) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `reviewed_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`entry_id`),
  UNIQUE KEY `uq_dd_code` (`entry_code`),
  UNIQUE KEY `uq_dd_deposit` (`deposit_id`),
  KEY `ix_dd_donor` (`donor_id`,`scanned_at`),
  KEY `ix_dd_status` (`status`,`scanned_at`),
  KEY `fk_dd_bin` (`bin_id`),
  KEY `fk_dd_reviewer` (`reviewed_by`),
  CONSTRAINT `fk_dd_bin` FOREIGN KEY (`bin_id`) REFERENCES `bin` (`bin_id`),
  CONSTRAINT `fk_dd_deposit` FOREIGN KEY (`deposit_id`) REFERENCES `deposit` (`deposit_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_dd_donor` FOREIGN KEY (`donor_id`) REFERENCES `donor_accounts` (`credential_id`),
  CONSTRAINT `fk_dd_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `operator_accounts` (`credential_id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `donor_deposit` WRITE;
/*!40000 ALTER TABLE `donor_deposit` DISABLE KEYS */;
INSERT INTO `donor_deposit` VALUES
(1,'DEP-26-000001',2,1,'2026-12-03 21:44:57','verified',2,'2026-12-03 21:46:57',5),
(2,'DEP-26-000002',3,1,'2026-12-07 21:44:57','verified',3,'2026-12-07 21:46:57',5),
(3,'DEP-26-000003',2,1,'2026-12-13 21:44:57','verified',4,'2026-12-13 21:46:57',5),
(4,'DEP-26-000004',4,3,'2026-12-18 21:44:57','verified',5,'2026-12-18 21:46:57',5),
(5,'DEP-26-000005',2,1,'2026-12-21 21:44:57','verified',6,'2026-12-21 21:46:57',5),
(6,'DEP-26-000006',3,3,'2026-12-24 21:44:57','verified',7,'2026-12-24 21:46:57',5),
(7,'DEP-26-000007',2,1,'2026-12-26 21:44:57','verified',8,'2026-12-26 21:46:57',5),
(8,'DEP-26-000008',2,1,'2026-12-27 21:26:57','pending',NULL,NULL,NULL);
/*!40000 ALTER TABLE `donor_deposit` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `lab_tester`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `lab_tester` (
  `tester_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `tester_name` varchar(80) NOT NULL,
  PRIMARY KEY (`tester_id`),
  UNIQUE KEY `uq_tester_name` (`tester_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `lab_tester` WRITE;
/*!40000 ALTER TABLE `lab_tester` DISABLE KEYS */;
/*!40000 ALTER TABLE `lab_tester` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `ledger_entry_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ledger_entry_type` (
  `type_id` tinyint(3) unsigned NOT NULL,
  `type_name` varchar(20) NOT NULL,
  `counts_as_earned` tinyint(1) NOT NULL,
  PRIMARY KEY (`type_id`),
  UNIQUE KEY `uq_ledger_type_name` (`type_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ledger_entry_type` WRITE;
/*!40000 ALTER TABLE `ledger_entry_type` DISABLE KEYS */;
INSERT INTO `ledger_entry_type` VALUES
(1,'deposit',1),
(2,'redemption',0),
(3,'refund',0),
(4,'adjustment',1);
/*!40000 ALTER TABLE `ledger_entry_type` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `location`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `location` (
  `location_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `location_name` varchar(100) NOT NULL,
  `address` varchar(255) DEFAULT NULL,
  `latitude` decimal(9,6) NOT NULL,
  `longitude` decimal(9,6) NOT NULL,
  PRIMARY KEY (`location_id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `location` WRITE;
/*!40000 ALTER TABLE `location` DISABLE KEYS */;
INSERT INTO `location` VALUES
(1,'NU Bacolod Collection Site',NULL,10.676500,122.945500),
(2,'Bacolod City Plaza Hub',NULL,10.667000,122.950000),
(3,'Talisay Bio Refinery Drop',NULL,10.744000,122.969000),
(4,'Barangay generator set (sample)',NULL,10.660000,122.962000),
(5,'Farm cooperative (sample)',NULL,10.655000,122.975000);
/*!40000 ALTER TABLE `location` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `login_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `login_codes` (
  `credential_id` int(10) unsigned NOT NULL,
  `code_hash` varchar(255) NOT NULL,
  `sent_at` datetime NOT NULL,
  `expires_at` datetime NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`credential_id`),
  CONSTRAINT `fk_code_credentials` FOREIGN KEY (`credential_id`) REFERENCES `user_credentials` (`credential_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `login_codes` WRITE;
/*!40000 ALTER TABLE `login_codes` DISABLE KEYS */;
/*!40000 ALTER TABLE `login_codes` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `notification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notification` (
  `notification_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `donor_id` int(10) unsigned NOT NULL,
  `kind` enum('points','deposits','rewards') NOT NULL,
  `title` varchar(120) NOT NULL,
  `body` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL,
  `read_at` datetime DEFAULT NULL,
  PRIMARY KEY (`notification_id`),
  KEY `ix_notif_donor` (`donor_id`,`created_at`),
  CONSTRAINT `fk_notif_donor` FOREIGN KEY (`donor_id`) REFERENCES `donor_accounts` (`credential_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `notification` WRITE;
/*!40000 ALTER TABLE `notification` DISABLE KEYS */;
INSERT INTO `notification` VALUES
(1,2,'points','+132 BioPoints credited','Your deposit DEP-26-000007 (13.2 L) was verified.','2026-12-26 21:46:57',NULL),
(2,2,'deposits','Scan recorded','DEP-26-000008 at BIN-001 is waiting for verification.','2026-12-27 21:26:57',NULL);
/*!40000 ALTER TABLE `notification` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `operator_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `operator_accounts` (
  `credential_id` int(10) unsigned NOT NULL,
  `account_code` varchar(12) NOT NULL,
  `first_name` varchar(60) NOT NULL,
  `middle_name` varchar(60) DEFAULT NULL,
  `last_name` varchar(60) NOT NULL,
  `suffix` enum('Jr.','Sr.','II','III','IV','V') DEFAULT NULL,
  `affiliation_id` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`credential_id`),
  UNIQUE KEY `uq_operator_code` (`account_code`),
  KEY `fk_operator_affiliation` (`affiliation_id`),
  CONSTRAINT `fk_operator_affiliation` FOREIGN KEY (`affiliation_id`) REFERENCES `affiliation` (`affiliation_id`),
  CONSTRAINT `fk_operator_credentials` FOREIGN KEY (`credential_id`) REFERENCES `user_credentials` (`credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `operator_accounts` WRITE;
/*!40000 ALTER TABLE `operator_accounts` DISABLE KEYS */;
INSERT INTO `operator_accounts` VALUES
(5,'OPR-OP26001','Oliver',NULL,'Perez',NULL,5,'2026-12-27 21:46:57'),
(6,'OPR-CR26002','Carlo',NULL,'Ramos',NULL,5,'2026-12-27 21:46:57'),
(7,'OPR-JV26003','Joy',NULL,'Villanueva',NULL,5,'2026-12-27 21:46:57');
/*!40000 ALTER TABLE `operator_accounts` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `operator_activity`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `operator_activity` (
  `activity_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `operator_id` int(10) unsigned NOT NULL,
  `kind` enum('pickups','batches','tests','orders') NOT NULL,
  `title` varchar(120) NOT NULL,
  `detail` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`activity_id`),
  KEY `ix_activity_operator` (`operator_id`,`created_at`),
  CONSTRAINT `fk_activity_operator` FOREIGN KEY (`operator_id`) REFERENCES `operator_accounts` (`credential_id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `operator_activity` WRITE;
/*!40000 ALTER TABLE `operator_activity` DISABLE KEYS */;
INSERT INTO `operator_activity` VALUES
(1,5,'pickups','Logged pickup PU-26-0004','BIN-003 • 36.6 kg','2026-12-26 21:46:57'),
(2,5,'batches','Created UCO-26-0003','BIN-003 • 40.0 L of UCO','2026-12-27 19:46:57'),
(3,5,'tests','Saved TR-26-00011','Free fatty acid (FFA) 1.45 % • linked to UCO-26-0003','2026-12-27 20:46:57');
/*!40000 ALTER TABLE `operator_activity` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `password_reset_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_reset_requests` (
  `request_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `credential_id` int(10) unsigned NOT NULL,
  `status` enum('pending','done','dismissed') NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `completed_at` datetime DEFAULT NULL,
  `handled_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`request_id`),
  KEY `ix_reset_account` (`credential_id`,`status`),
  KEY `fk_reset_handler` (`handled_by`),
  CONSTRAINT `fk_reset_credentials` FOREIGN KEY (`credential_id`) REFERENCES `user_credentials` (`credential_id`),
  CONSTRAINT `fk_reset_handler` FOREIGN KEY (`handled_by`) REFERENCES `user_credentials` (`credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `password_reset_requests` WRITE;
/*!40000 ALTER TABLE `password_reset_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `password_reset_requests` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `pickup_request`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pickup_request` (
  `pickup_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `pickup_code` varchar(12) NOT NULL,
  `pickup_bin_id` int(10) unsigned NOT NULL,
  `pickup_requester_id` int(10) unsigned NOT NULL,
  `pickup_status` enum('scheduled','en_route','collected','cancelled') NOT NULL DEFAULT 'scheduled',
  `pickup_priority` enum('standard','high','urgent') NOT NULL DEFAULT 'standard',
  `pickup_instructions` text DEFAULT NULL,
  `pickup_load_volume` decimal(7,2) DEFAULT NULL,
  `pickup_load_weight` decimal(8,2) GENERATED ALWAYS AS (round(`pickup_load_volume` * 0.915,2)) STORED,
  `pickup_requested_at` datetime NOT NULL DEFAULT current_timestamp(),
  `pickup_scheduled_time` datetime NOT NULL,
  `pickup_enroute_time` datetime DEFAULT NULL,
  `pickup_collected_time` datetime DEFAULT NULL,
  `pickup_collected_by` int(10) unsigned DEFAULT NULL,
  `pickup_collected_volume` decimal(7,2) DEFAULT NULL,
  `pickup_collected_weight` decimal(8,2) GENERATED ALWAYS AS (round(`pickup_collected_volume` * 0.915,2)) STORED,
  `pickup_note` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`pickup_id`),
  UNIQUE KEY `uq_pickup_code` (`pickup_code`),
  KEY `idx_pickup_bin_status` (`pickup_bin_id`,`pickup_status`),
  KEY `idx_pickup_collected` (`pickup_collected_time`),
  KEY `fk_pickup_requester` (`pickup_requester_id`),
  KEY `fk_pickup_collector` (`pickup_collected_by`),
  CONSTRAINT `fk_pickup_bin` FOREIGN KEY (`pickup_bin_id`) REFERENCES `bin` (`bin_id`),
  CONSTRAINT `fk_pickup_collector` FOREIGN KEY (`pickup_collected_by`) REFERENCES `operator_accounts` (`credential_id`),
  CONSTRAINT `fk_pickup_requester` FOREIGN KEY (`pickup_requester_id`) REFERENCES `user_credentials` (`credential_id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `pickup_request` WRITE;
/*!40000 ALTER TABLE `pickup_request` DISABLE KEYS */;
INSERT INTO `pickup_request` (`pickup_id`, `pickup_code`, `pickup_bin_id`, `pickup_requester_id`, `pickup_status`, `pickup_priority`, `pickup_instructions`, `pickup_load_volume`, `pickup_requested_at`, `pickup_scheduled_time`, `pickup_enroute_time`, `pickup_collected_time`, `pickup_collected_by`, `pickup_collected_volume`, `pickup_note`) VALUES
(1,'PU-26-0001',1,5,'collected','standard',NULL,120.00,'2026-12-22 21:46:57','2026-12-22 21:46:57',NULL,'2026-12-22 21:46:57',5,120.00,NULL),
(2,'PU-26-0002',1,5,'collected','standard',NULL,30.00,'2026-12-23 21:46:57','2026-12-24 22:16:57','2026-12-24 21:16:57','2026-12-24 21:46:57',5,30.00,NULL),
(3,'PU-26-0003',2,5,'collected','standard',NULL,25.00,'2026-12-24 21:46:57','2026-12-25 21:16:57','2026-12-25 20:16:57','2026-12-25 20:46:57',5,25.00,NULL),
(4,'PU-26-0004',3,5,'collected','standard',NULL,40.00,'2026-12-25 21:46:57','2026-12-26 20:46:57','2026-12-26 21:16:57','2026-12-26 21:46:57',5,40.00,NULL),
(5,'PU-26-0005',2,5,'scheduled','standard',NULL,18.00,'2026-12-26 21:46:57','2026-12-27 19:46:57',NULL,NULL,NULL,NULL,NULL),
(6,'PU-26-0006',3,5,'en_route','standard',NULL,12.00,'2026-12-27 16:46:57','2026-12-27 22:46:57','2026-12-27 21:26:57',NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `pickup_request` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `point_ledger`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `point_ledger` (
  `ledger_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `donor_id` int(10) unsigned NOT NULL,
  `type_id` tinyint(3) unsigned NOT NULL,
  `delta` int(11) NOT NULL,
  `reason` varchar(120) NOT NULL,
  `reference` varchar(30) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`ledger_id`),
  UNIQUE KEY `uq_ledger_reference` (`reference`),
  KEY `ix_ledger_donor` (`donor_id`,`created_at`),
  KEY `fk_ledger_type` (`type_id`),
  CONSTRAINT `fk_ledger_donor` FOREIGN KEY (`donor_id`) REFERENCES `donor_accounts` (`credential_id`),
  CONSTRAINT `fk_ledger_type` FOREIGN KEY (`type_id`) REFERENCES `ledger_entry_type` (`type_id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `point_ledger` WRITE;
/*!40000 ALTER TABLE `point_ledger` DISABLE KEYS */;
INSERT INTO `point_ledger` VALUES
(1,2,1,57,'Deposit verified','DEP-26-000001','2026-12-03 21:46:57'),
(2,3,1,84,'Deposit verified','DEP-26-000002','2026-12-07 21:46:57'),
(3,2,1,41,'Deposit verified','DEP-26-000003','2026-12-13 21:46:57'),
(4,4,1,62,'Deposit verified','DEP-26-000004','2026-12-18 21:46:57'),
(5,2,1,49,'Deposit verified','DEP-26-000005','2026-12-21 21:46:57'),
(6,3,1,75,'Deposit verified','DEP-26-000006','2026-12-24 21:46:57'),
(7,2,1,132,'Deposit verified','DEP-26-000007','2026-12-26 21:46:57');
/*!40000 ALTER TABLE `point_ledger` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `reagent`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reagent` (
  `reagent_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `reagent_name` varchar(30) NOT NULL,
  `reagent_kind` enum('catalyst','alcohol') NOT NULL,
  PRIMARY KEY (`reagent_id`),
  UNIQUE KEY `uq_reagent_name` (`reagent_name`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `reagent` WRITE;
/*!40000 ALTER TABLE `reagent` DISABLE KEYS */;
INSERT INTO `reagent` VALUES
(1,'H2SO4','catalyst'),
(2,'KOH','catalyst'),
(3,'NaOH','catalyst'),
(4,'Methanol','alcohol'),
(5,'Ethanol','alcohol');
/*!40000 ALTER TABLE `reagent` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `recipient`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `recipient` (
  `recipient_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `recipient_name` varchar(100) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `location_id` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`recipient_id`),
  UNIQUE KEY `uq_recipient_name` (`recipient_name`),
  KEY `fk_recipient_location` (`location_id`),
  CONSTRAINT `fk_recipient_location` FOREIGN KEY (`location_id`) REFERENCES `location` (`location_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `recipient` WRITE;
/*!40000 ALTER TABLE `recipient` DISABLE KEYS */;
INSERT INTO `recipient` VALUES
(1,'Barangay generator set',1,4),
(2,'Farm cooperative',1,5);
/*!40000 ALTER TABLE `recipient` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `reward`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reward` (
  `reward_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `reward_name` varchar(80) NOT NULL,
  `description` varchar(160) DEFAULT NULL,
  `cost` int(10) unsigned NOT NULL,
  `stock` int(10) unsigned DEFAULT NULL COMMENT 'NULL = unlimited',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` datetime DEFAULT NULL,
  `updated_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`reward_id`),
  UNIQUE KEY `uq_reward_name` (`reward_name`),
  KEY `fk_reward_updated_by` (`updated_by`),
  CONSTRAINT `fk_reward_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `user_credentials` (`credential_id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `reward` WRITE;
/*!40000 ALTER TABLE `reward` DISABLE KEYS */;
INSERT INTO `reward` VALUES
(1,'₱50 GCash','Redeem with BioPoints',100,NULL,1,NULL,NULL),
(2,'Cooking Oil Voucher','Redeem with BioPoints',150,NULL,1,NULL,NULL),
(3,'Rice Voucher','Redeem with BioPoints',200,NULL,1,NULL,NULL),
(4,'Grocery Package','Redeem with BioPoints',250,NULL,1,NULL,NULL),
(5,'Electric Bill Assistance','Redeem with BioPoints',500,NULL,1,NULL,NULL),
(6,'Community Recognition Award','Redeem with BioPoints',1000,NULL,1,NULL,NULL);
/*!40000 ALTER TABLE `reward` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `reward_claim`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reward_claim` (
  `claim_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `claim_code` varchar(30) NOT NULL,
  `donor_id` int(10) unsigned NOT NULL,
  `reward_id` int(10) unsigned NOT NULL,
  `reward_name` varchar(80) NOT NULL,
  `cost` int(10) unsigned NOT NULL,
  `status` enum('pending','claimed','cancelled') NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL,
  `handled_at` datetime DEFAULT NULL,
  `handled_by` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`claim_id`),
  UNIQUE KEY `uq_claim_code` (`claim_code`),
  KEY `ix_claim_status` (`status`,`created_at`),
  KEY `ix_claim_donor` (`donor_id`,`created_at`),
  KEY `fk_claim_reward` (`reward_id`),
  KEY `fk_claim_handler` (`handled_by`),
  CONSTRAINT `fk_claim_donor` FOREIGN KEY (`donor_id`) REFERENCES `donor_accounts` (`credential_id`),
  CONSTRAINT `fk_claim_handler` FOREIGN KEY (`handled_by`) REFERENCES `admin_accounts` (`credential_id`),
  CONSTRAINT `fk_claim_reward` FOREIGN KEY (`reward_id`) REFERENCES `reward` (`reward_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `reward_claim` WRITE;
/*!40000 ALTER TABLE `reward_claim` DISABLE KEYS */;
/*!40000 ALTER TABLE `reward_claim` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `reward_tier`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reward_tier` (
  `tier_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `tier_name` varchar(30) NOT NULL,
  `min_points` int(10) unsigned NOT NULL,
  PRIMARY KEY (`tier_id`),
  UNIQUE KEY `uq_tier_name` (`tier_name`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `reward_tier` WRITE;
/*!40000 ALTER TABLE `reward_tier` DISABLE KEYS */;
INSERT INTO `reward_tier` VALUES
(1,'Bronze',0),
(2,'Silver',150),
(3,'Gold',200);
/*!40000 ALTER TABLE `reward_tier` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `standard_parameter`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `standard_parameter` (
  `standard_id` int(10) unsigned NOT NULL,
  `parameter_id` int(10) unsigned NOT NULL,
  `limit_type` enum('max','min') NOT NULL,
  `limit_value` decimal(12,4) NOT NULL,
  `unit` varchar(20) NOT NULL,
  `method` varchar(80) NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`standard_id`,`parameter_id`),
  KEY `ix_sp_parameter` (`parameter_id`),
  CONSTRAINT `fk_sp_parameter` FOREIGN KEY (`parameter_id`) REFERENCES `test_parameter` (`parameter_id`),
  CONSTRAINT `fk_sp_standard` FOREIGN KEY (`standard_id`) REFERENCES `test_standard` (`standard_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `standard_parameter` WRITE;
/*!40000 ALTER TABLE `standard_parameter` DISABLE KEYS */;
INSERT INTO `standard_parameter` VALUES
(1,1,'max',2.0000,'%','AOCS Ca 5a-40','2026-12-27 21:46:57'),
(1,2,'max',0.5000,'%','AOCS Ca 2c-25','2026-12-27 21:46:57'),
(1,7,'min',105.0000,'BHP','Engine dynamometer','2026-12-27 21:46:57'),
(1,8,'max',40.0000,'%','Opacimeter (light extinction)','2026-12-27 21:46:57'),
(2,3,'min',93.0000,'°C','ASTM D93','2026-12-27 21:46:57'),
(2,4,'max',0.5000,'mg KOH/g','ASTM D664','2026-12-27 21:46:57'),
(2,5,'max',0.2400,'% mass','ASTM D6584','2026-12-27 21:46:57'),
(3,3,'min',52.0000,'°C','ASTM D93','2026-12-27 21:46:57'),
(3,6,'max',0.0500,'% vol','ASTM D2709','2026-12-27 21:46:57'),
(4,16,'max',0.2000,'% m/m','Headspace gas chromatography','2026-12-27 21:46:57');
/*!40000 ALTER TABLE `standard_parameter` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `team_notification`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `team_notification` (
  `notification_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `kind` enum('bins','batches','tests','deliveries') NOT NULL,
  `title` varchar(120) NOT NULL,
  `body` varchar(255) NOT NULL,
  `ref` varchar(60) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`notification_id`),
  UNIQUE KEY `uq_team_notif_ref` (`ref`),
  KEY `ix_team_notif_time` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `team_notification` WRITE;
/*!40000 ALTER TABLE `team_notification` DISABLE KEYS */;
INSERT INTO `team_notification` VALUES
(1,'tests','TR-26-00014: Fail','UCO-26-0003 has a result outside its limit.','seed-1','2026-12-27 21:16:57'),
(2,'batches','UCO-26-0003 created','40.0 L of used cooking oil is at intake.','seed-2','2026-12-27 19:46:57');
/*!40000 ALTER TABLE `team_notification` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `team_notification_read`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `team_notification_read` (
  `notification_id` int(10) unsigned NOT NULL,
  `operator_id` int(10) unsigned NOT NULL,
  `read_at` datetime NOT NULL,
  PRIMARY KEY (`notification_id`,`operator_id`),
  KEY `fk_tnr_operator` (`operator_id`),
  CONSTRAINT `fk_tnr_notif` FOREIGN KEY (`notification_id`) REFERENCES `team_notification` (`notification_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tnr_operator` FOREIGN KEY (`operator_id`) REFERENCES `operator_accounts` (`credential_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `team_notification_read` WRITE;
/*!40000 ALTER TABLE `team_notification_read` DISABLE KEYS */;
/*!40000 ALTER TABLE `team_notification_read` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `test_parameter`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `test_parameter` (
  `parameter_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `category` enum('Feedstock','Biodiesel','Engine','Emissions') NOT NULL,
  `parameter_name` varchar(80) NOT NULL,
  `is_required` tinyint(1) NOT NULL DEFAULT 0,
  `batch_field` enum('ffa','moisture','post_ffa') DEFAULT NULL,
  PRIMARY KEY (`parameter_id`),
  UNIQUE KEY `uq_parameter` (`category`,`parameter_name`),
  UNIQUE KEY `uq_parameter_field` (`batch_field`)
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `test_parameter` WRITE;
/*!40000 ALTER TABLE `test_parameter` DISABLE KEYS */;
INSERT INTO `test_parameter` VALUES
(1,'Feedstock','Free fatty acid (FFA)',1,'ffa'),
(2,'Feedstock','Moisture content',1,'moisture'),
(3,'Biodiesel','Flash point',1,NULL),
(4,'Biodiesel','Acid number',1,NULL),
(5,'Biodiesel','Total glycerin',1,NULL),
(6,'Biodiesel','Water and sediment',0,NULL),
(7,'Engine','Brake horsepower',0,NULL),
(8,'Emissions','Smoke opacity',0,NULL),
(16,'Biodiesel','Methanol content',1,NULL);
/*!40000 ALTER TABLE `test_parameter` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `test_record`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `test_record` (
  `test_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `test_code` varchar(11) NOT NULL,
  `tested_batch_id` int(10) unsigned NOT NULL,
  `biodiesel_blend` enum('B5','B10','B20','B100') DEFAULT NULL,
  `test_result` decimal(12,4) NOT NULL,
  `test_unit` varchar(20) NOT NULL,
  `test_limit` decimal(12,4) NOT NULL,
  `limit_unit` varchar(20) NOT NULL,
  `limit_type` enum('max','min') NOT NULL,
  `test_method` varchar(80) NOT NULL,
  `attached_file` varchar(255) DEFAULT NULL,
  `created_by` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `recorded_at` datetime NOT NULL DEFAULT current_timestamp(),
  `tester_id` int(10) unsigned DEFAULT NULL,
  `parameter_id` int(10) unsigned NOT NULL,
  `standard_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`test_id`),
  UNIQUE KEY `uq_test_code` (`test_code`),
  KEY `ix_test_batch` (`tested_batch_id`),
  KEY `fk_trec_creator` (`created_by`),
  KEY `fk_trec_tester` (`tester_id`),
  KEY `fk_trec_parameter` (`parameter_id`),
  KEY `fk_trec_standard` (`standard_id`),
  KEY `ix_test_date` (`created_at`),
  CONSTRAINT `fk_trec_batch` FOREIGN KEY (`tested_batch_id`) REFERENCES `batch` (`batch_id`),
  CONSTRAINT `fk_trec_creator` FOREIGN KEY (`created_by`) REFERENCES `user_credentials` (`credential_id`),
  CONSTRAINT `fk_trec_parameter` FOREIGN KEY (`parameter_id`) REFERENCES `test_parameter` (`parameter_id`),
  CONSTRAINT `fk_trec_standard` FOREIGN KEY (`standard_id`) REFERENCES `test_standard` (`standard_id`),
  CONSTRAINT `fk_trec_tester` FOREIGN KEY (`tester_id`) REFERENCES `lab_tester` (`tester_id`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `test_record` WRITE;
/*!40000 ALTER TABLE `test_record` DISABLE KEYS */;
INSERT INTO `test_record` VALUES
(1,'TR-26-00001',1,NULL,1.9000,'%',2.0000,'%','max','AOCS Ca 5a-40',NULL,5,'2026-12-23 23:46:57','2026-12-23 23:46:57','2026-12-23 23:46:57',NULL,1,1),
(2,'TR-26-00002',1,NULL,0.3800,'%',0.5000,'%','max','AOCS Ca 2c-25',NULL,5,'2026-12-24 00:46:57','2026-12-24 00:46:57','2026-12-24 00:46:57',NULL,2,1),
(3,'TR-26-00003',1,'B100',112.0000,'°C',93.0000,'°C','min','ASTM D93',NULL,5,'2026-12-25 02:46:57','2026-12-25 02:46:57','2026-12-25 02:46:57',NULL,3,2),
(4,'TR-26-00004',1,'B100',0.3200,'mg KOH/g',0.5000,'mg KOH/g','max','ASTM D664',NULL,5,'2026-12-25 03:46:57','2026-12-25 03:46:57','2026-12-25 03:46:57',NULL,4,2),
(5,'TR-26-00005',1,'B100',0.2100,'% mass',0.2400,'% mass','max','ASTM D6584',NULL,5,'2026-12-25 04:46:57','2026-12-25 04:46:57','2026-12-25 04:46:57',NULL,5,2),
(6,'TR-26-00006',2,NULL,2.6000,'%',2.0000,'%','max','AOCS Ca 5a-40',NULL,5,'2026-12-25 23:46:57','2026-12-25 23:46:57','2026-12-25 23:46:57',NULL,1,1),
(7,'TR-26-00007',2,NULL,0.6200,'%',0.5000,'%','max','AOCS Ca 2c-25',NULL,5,'2026-12-26 00:46:57','2026-12-26 00:46:57','2026-12-26 00:46:57',NULL,2,1),
(8,'TR-26-00008',2,'B20',64.0000,'°C',52.0000,'°C','min','ASTM D93',NULL,5,'2026-12-26 22:46:57','2026-12-26 22:46:57','2026-12-26 22:46:57',NULL,3,3),
(9,'TR-26-00009',2,'B20',0.0400,'% vol',0.0500,'% vol','max','ASTM D2709',NULL,5,'2026-12-26 23:46:57','2026-12-26 23:46:57','2026-12-26 23:46:57',NULL,6,3),
(10,'TR-26-00010',2,'B100',0.5800,'mg KOH/g',0.5000,'mg KOH/g','max','ASTM D664',NULL,5,'2026-12-27 01:46:57','2026-12-27 01:46:57','2026-12-27 01:46:57',NULL,4,2),
(11,'TR-26-00011',3,NULL,1.4500,'%',2.0000,'%','max','AOCS Ca 5a-40',NULL,5,'2026-12-27 20:46:57','2026-12-27 20:46:57','2026-12-27 20:46:57',NULL,1,1),
(12,'TR-26-00012',3,'B10',102.0000,'BHP',105.0000,'BHP','min','Engine dynamometer',NULL,5,'2026-12-27 20:56:57','2026-12-27 20:56:57','2026-12-27 20:56:57',NULL,7,1),
(13,'TR-26-00013',3,'B10',32.0000,'%',40.0000,'%','max','Opacimeter (light extinction)',NULL,5,'2026-12-27 21:06:57','2026-12-27 21:06:57','2026-12-27 21:06:57',NULL,8,1),
(14,'TR-26-00014',3,'B20',45.0000,'%',40.0000,'%','max','Opacimeter (light extinction)',NULL,5,'2026-12-27 21:16:57','2026-12-27 21:16:57','2026-12-27 21:16:57',NULL,8,1);
/*!40000 ALTER TABLE `test_record` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `test_remark`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `test_remark` (
  `remark_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `test_id` int(10) unsigned NOT NULL,
  `author_id` int(10) unsigned NOT NULL,
  `body` varchar(1000) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`remark_id`),
  KEY `ix_remark_test` (`test_id`,`created_at`),
  KEY `fk_remark_author` (`author_id`),
  CONSTRAINT `fk_remark_author` FOREIGN KEY (`author_id`) REFERENCES `user_credentials` (`credential_id`),
  CONSTRAINT `fk_remark_test` FOREIGN KEY (`test_id`) REFERENCES `test_record` (`test_id`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `test_remark` WRITE;
/*!40000 ALTER TABLE `test_remark` DISABLE KEYS */;
INSERT INTO `test_remark` VALUES
(1,1,5,'Within the 2% limit for single-step transesterification.','2026-12-23 23:51:57'),
(2,5,5,'Close to the limit. Worth watching on the next batch.','2026-12-25 04:56:57'),
(3,5,8,'Noted. Please retest the next batch before release.','2026-12-26 00:46:57'),
(4,6,5,'Above the 2% limit. Acid esterification before transesterification is recommended.','2026-12-25 23:56:57'),
(5,6,8,'Agreed. Hold this batch until the esterification step is confirmed.','2026-12-26 02:46:57'),
(6,7,5,'Dry the oil before processing.','2026-12-26 00:56:57'),
(7,10,8,'Slightly over the limit. Retest after washing.','2026-12-27 01:56:57'),
(8,10,5,'Washed and queued for retest.','2026-12-27 03:46:57'),
(9,10,8,'Please attach the retest result when it is in.','2026-12-27 04:46:57'),
(10,12,5,'A little below the diesel baseline.','2026-12-27 21:01:57'),
(11,14,5,'Over the 40% limit at B20. Opacity rises with the blend ratio.','2026-12-27 21:21:57'),
(12,14,8,'Check the injectors and rerun at the same load. Please attach the dynamometer log.','2026-12-27 21:26:57');
/*!40000 ALTER TABLE `test_remark` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `test_standard`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `test_standard` (
  `standard_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `standard_name` varchar(40) NOT NULL,
  PRIMARY KEY (`standard_id`),
  UNIQUE KEY `uq_standard_name` (`standard_name`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `test_standard` WRITE;
/*!40000 ALTER TABLE `test_standard` DISABLE KEYS */;
INSERT INTO `test_standard` VALUES
(2,'ASTM D6751'),
(3,'ASTM D7467'),
(1,'Custom'),
(4,'EN 14214');
/*!40000 ALTER TABLE `test_standard` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `user_credentials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_credentials` (
  `credential_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `access_level` enum('admin','adviser','operator','donor') NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  `failed_attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `locked_until` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `password_changed_at` datetime DEFAULT NULL,
  `session_version` int(10) unsigned NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `needs_code` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`credential_id`),
  UNIQUE KEY `uq_credentials_email` (`email`),
  KEY `ix_credentials_level` (`access_level`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `user_credentials` WRITE;
/*!40000 ALTER TABLE `user_credentials` DISABLE KEYS */;
INSERT INTO `user_credentials` VALUES
(1,'maria.reyes@bioloop.test','$2y$12$eG5EDRNaY9P3vCDFFCDgDOFymSdshxPL.nr4uGZkE76YlsnSAcaJu','admin',1,0,0,NULL,NULL,NULL,1,'2026-12-27 21:46:56',0),
(2,'donor@bioloop.test','$2y$12$vkibEFl9mw09Bwq3JfDDMOLRWFJMPbzW.oJZ9pxWKc.A1pB6i37T.','donor',1,0,0,NULL,NULL,NULL,1,'2026-12-27 21:46:57',0),
(3,'donor2@bioloop.test','$2y$12$pQbrj.2I9vk9qNA4UgSM.eHHiKRY6DhX95DCcUpL.lcEh5kI3I4DO','donor',1,0,0,NULL,NULL,NULL,1,'2026-12-27 21:46:57',0),
(4,'donor3@bioloop.test','$2y$12$cTTAPpqsoH4ik3A4mE4kbefpYcZW2dua8GN74AuTBTNaSadzjcwmC','donor',1,0,0,NULL,NULL,NULL,1,'2026-12-27 21:46:57',0),
(5,'operator@bioloop.test','$2y$12$rKm7OgXO/TwpffNNzp2xAORUROU2Frme3jExSo1ghl7UNRfpLVx9y','operator',1,0,0,NULL,NULL,NULL,1,'2026-12-27 21:46:57',0),
(6,'operator2@bioloop.test','$2y$10$XE2n5SECqIkHM4OeKw4db.GCmhLCgJfWz4q741IX1pxYb.Hw0DPGm','operator',1,0,0,NULL,NULL,NULL,1,'2026-12-27 21:46:57',0),
(7,'operator3@bioloop.test','$2y$10$OV6H6Kwt5j9OLdWJ5SNH8OS8o6zyxlnAz7.vS/F0ka630PuJ9k8S.','operator',1,0,0,NULL,NULL,NULL,1,'2026-12-27 21:46:57',0),
(8,'adviser@bioloop.test','$2y$12$H.8RdejgVwOFJ.EaIhypvO/bBTn9asFPWlnyt0OZ/fJyET9IGOb6y','adviser',1,0,0,NULL,NULL,NULL,1,'2026-12-27 21:46:57',0);
/*!40000 ALTER TABLE `user_credentials` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `v_batch`;
/*!50001 DROP VIEW IF EXISTS `v_batch`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_batch` AS SELECT
 1 AS `batch_id`,
  1 AS `batch_code`,
  1 AS `stage`,
  1 AS `created_by`,
  1 AS `created_at`,
  1 AS `updated_at`,
  1 AS `liters` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_batch_source`;
/*!50001 DROP VIEW IF EXISTS `v_batch_source`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_batch_source` AS SELECT
 1 AS `batch_id`,
  1 AS `bin_id` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_delivery_total`;
/*!50001 DROP VIEW IF EXISTS `v_delivery_total`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_delivery_total` AS SELECT
 1 AS `delivery_id`,
  1 AS `liters` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_donor_rewards`;
/*!50001 DROP VIEW IF EXISTS `v_donor_rewards`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_donor_rewards` AS SELECT
 1 AS `donor_id`,
  1 AS `donor_code`,
  1 AS `donor_name`,
  1 AS `affiliation_name`,
  1 AS `email`,
  1 AS `balance`,
  1 AS `earned`,
  1 AS `liters`,
  1 AS `deposits`,
  1 AS `tier` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_pickup_remaining`;
/*!50001 DROP VIEW IF EXISTS `v_pickup_remaining`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_pickup_remaining` AS SELECT
 1 AS `pickup_id`,
  1 AS `collected`,
  1 AS `used`,
  1 AS `remaining` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_test_record`;
/*!50001 DROP VIEW IF EXISTS `v_test_record`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_test_record` AS SELECT
 1 AS `test_id`,
  1 AS `test_code`,
  1 AS `tested_batch_id`,
  1 AS `test_category`,
  1 AS `biodiesel_blend`,
  1 AS `parameter_id`,
  1 AS `test_parameter`,
  1 AS `batch_field`,
  1 AS `test_result`,
  1 AS `test_unit`,
  1 AS `test_limit`,
  1 AS `limit_unit`,
  1 AS `limit_type`,
  1 AS `test_method`,
  1 AS `standard_id`,
  1 AS `test_standard`,
  1 AS `attached_file`,
  1 AS `tester_id`,
  1 AS `created_by`,
  1 AS `created_at`,
  1 AS `updated_at`,
  1 AS `recorded_at` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_user_name`;
/*!50001 DROP VIEW IF EXISTS `v_user_name`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `v_user_name` AS SELECT
 1 AS `credential_id`,
  1 AS `full_name` */;
SET character_set_client = @saved_cs_client;

USE `bioloop`;
/*!50001 DROP VIEW IF EXISTS `v_batch`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY DEFINER */
/*!50001 VIEW `v_batch` AS select `b`.`batch_id` AS `batch_id`,`b`.`batch_code` AS `batch_code`,`b`.`stage` AS `stage`,`b`.`created_by` AS `created_by`,`b`.`created_at` AS `created_at`,`b`.`updated_at` AS `updated_at`,coalesce((select sum(`s`.`liters`) from `batch_source` `s` where `s`.`batch_id` = `b`.`batch_id`),0) AS `liters` from `batch` `b` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_batch_source`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY DEFINER */
/*!50001 VIEW `v_batch_source` AS select distinct `bs`.`batch_id` AS `batch_id`,`pr`.`pickup_bin_id` AS `bin_id` from (`batch_source` `bs` join `pickup_request` `pr` on(`pr`.`pickup_id` = `bs`.`pickup_id`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_delivery_total`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY DEFINER */
/*!50001 VIEW `v_delivery_total` AS select `d`.`delivery_id` AS `delivery_id`,coalesce((select sum(`delivery_batch`.`liters`) from `delivery_batch` where `delivery_batch`.`delivery_id` = `d`.`delivery_id`),0) AS `liters` from `delivery_order` `d` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_donor_rewards`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY DEFINER */
/*!50001 VIEW `v_donor_rewards` AS select `a`.`credential_id` AS `donor_id`,`a`.`account_code` AS `donor_code`,concat(`a`.`first_name`,' ',`a`.`last_name`) AS `donor_name`,`f`.`affiliation_name` AS `affiliation_name`,`u`.`email` AS `email`,coalesce(`b`.`balance`,0) AS `balance`,coalesce(`b`.`earned`,0) AS `earned`,coalesce(`d`.`liters`,0) AS `liters`,coalesce(`d`.`deposits`,0) AS `deposits`,(select `t`.`tier_name` from `reward_tier` `t` where `t`.`min_points` <= coalesce(`b`.`earned`,0) order by `t`.`min_points` desc limit 1) AS `tier` from ((((`donor_accounts` `a` join `affiliation` `f` on(`f`.`affiliation_id` = `a`.`affiliation_id`)) join `user_credentials` `u` on(`u`.`credential_id` = `a`.`credential_id`)) left join (select `p`.`donor_id` AS `donor_id`,sum(`p`.`delta`) AS `balance`,sum(case when `p`.`delta` > 0 and `t`.`counts_as_earned` = 1 then `p`.`delta` else 0 end) AS `earned` from (`point_ledger` `p` join `ledger_entry_type` `t` on(`t`.`type_id` = `p`.`type_id`)) group by `p`.`donor_id`) `b` on(`b`.`donor_id` = `a`.`credential_id`)) left join (select `dd`.`donor_id` AS `donor_id`,sum(`x`.`deposit_volume`) AS `liters`,count(0) AS `deposits` from (`donor_deposit` `dd` join `deposit` `x` on(`x`.`deposit_id` = `dd`.`deposit_id`)) where `dd`.`status` = 'verified' group by `dd`.`donor_id`) `d` on(`d`.`donor_id` = `a`.`credential_id`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_pickup_remaining`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY DEFINER */
/*!50001 VIEW `v_pickup_remaining` AS select `p`.`pickup_id` AS `pickup_id`,`p`.`pickup_collected_volume` AS `collected`,coalesce(sum(`bs`.`liters`),0) AS `used`,`p`.`pickup_collected_volume` - coalesce(sum(`bs`.`liters`),0) AS `remaining` from (`pickup_request` `p` left join `batch_source` `bs` on(`bs`.`pickup_id` = `p`.`pickup_id`)) where `p`.`pickup_status` = 'collected' and `p`.`pickup_collected_volume` is not null group by `p`.`pickup_id`,`p`.`pickup_collected_volume` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_test_record`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY DEFINER */
/*!50001 VIEW `v_test_record` AS select `t`.`test_id` AS `test_id`,`t`.`test_code` AS `test_code`,`t`.`tested_batch_id` AS `tested_batch_id`,`p`.`category` AS `test_category`,`t`.`biodiesel_blend` AS `biodiesel_blend`,`t`.`parameter_id` AS `parameter_id`,`p`.`parameter_name` AS `test_parameter`,`p`.`batch_field` AS `batch_field`,`t`.`test_result` AS `test_result`,`t`.`test_unit` AS `test_unit`,`t`.`test_limit` AS `test_limit`,`t`.`limit_unit` AS `limit_unit`,`t`.`limit_type` AS `limit_type`,`t`.`test_method` AS `test_method`,`t`.`standard_id` AS `standard_id`,`s`.`standard_name` AS `test_standard`,`t`.`attached_file` AS `attached_file`,`t`.`tester_id` AS `tester_id`,`t`.`created_by` AS `created_by`,`t`.`created_at` AS `created_at`,`t`.`updated_at` AS `updated_at`,`t`.`recorded_at` AS `recorded_at` from ((`test_record` `t` join `test_parameter` `p` on(`p`.`parameter_id` = `t`.`parameter_id`)) join `test_standard` `s` on(`s`.`standard_id` = `t`.`standard_id`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_user_name`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013  SQL SECURITY DEFINER */
/*!50001 VIEW `v_user_name` AS select `u`.`credential_id` AS `credential_id`,coalesce(concat(`a`.`first_name`,' ',`a`.`last_name`),concat(`o`.`first_name`,' ',`o`.`last_name`),concat(`v`.`first_name`,' ',`v`.`last_name`),`u`.`email`) AS `full_name` from (((`user_credentials` `u` left join `admin_accounts` `a` on(`a`.`credential_id` = `u`.`credential_id`)) left join `operator_accounts` `o` on(`o`.`credential_id` = `u`.`credential_id`)) left join `adviser_accounts` `v` on(`v`.`credential_id` = `u`.`credential_id`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Reports Generation. Import once after bioloop_full.sql (safe to re-run).
CREATE TABLE IF NOT EXISTS report_type (
  type_id TINYINT UNSIGNED PRIMARY KEY, type_key VARCHAR(20) UNIQUE, type_name VARCHAR(40), summary VARCHAR(100), module_name VARCHAR(30),
  scope_kind ENUM('none','batch','bin') DEFAULT 'none', is_available TINYINT(1) DEFAULT 1);
CREATE TABLE IF NOT EXISTS report_section (section_id TINYINT UNSIGNED PRIMARY KEY, section_key VARCHAR(20) UNIQUE, section_name VARCHAR(40));
CREATE TABLE IF NOT EXISTS content_item (content_id TINYINT UNSIGNED PRIMARY KEY, content_key VARCHAR(20) UNIQUE, content_name VARCHAR(50));
-- associative: report type <-> content
CREATE TABLE IF NOT EXISTS report_type_content (type_id TINYINT UNSIGNED, content_id TINYINT UNSIGNED, PRIMARY KEY (type_id, content_id),
  FOREIGN KEY (type_id) REFERENCES report_type(type_id), FOREIGN KEY (content_id) REFERENCES content_item(content_id));
CREATE TABLE IF NOT EXISTS export_request (
  request_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_code VARCHAR(12) UNIQUE, requester_id INT UNSIGNED NOT NULL, type_id TINYINT UNSIGNED NOT NULL,
  file_format ENUM('pdf','xlsx','csv'), date_from DATE NULL, date_to DATE NULL, scope_id INT UNSIGNED NULL, scope_label VARCHAR(40), reason VARCHAR(255),
  status ENUM('pending','approved','rejected') DEFAULT 'pending', requested_at DATETIME, decided_by INT UNSIGNED NULL, decided_at DATETIME NULL, remarks VARCHAR(255) NULL,
  FOREIGN KEY (requester_id) REFERENCES user_credentials(credential_id), FOREIGN KEY (type_id) REFERENCES report_type(type_id));
-- associative: request <-> content (what was asked for)
CREATE TABLE IF NOT EXISTS export_request_content (request_id INT UNSIGNED, content_id TINYINT UNSIGNED, is_included TINYINT(1), PRIMARY KEY (request_id, content_id),
  FOREIGN KEY (request_id) REFERENCES export_request(request_id) ON DELETE CASCADE, FOREIGN KEY (content_id) REFERENCES content_item(content_id));
CREATE TABLE IF NOT EXISTS report_run (
  run_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, type_id TINYINT UNSIGNED NOT NULL, request_id INT UNSIGNED NULL UNIQUE,
  purpose ENUM('internal','adviser','evaluator'), file_format ENUM('pdf','xlsx','csv'), scope_label VARCHAR(40), file_name VARCHAR(60),
  created_by INT UNSIGNED NOT NULL, created_at DATETIME, expires_at DATETIME,
  FOREIGN KEY (type_id) REFERENCES report_type(type_id), FOREIGN KEY (request_id) REFERENCES export_request(request_id), FOREIGN KEY (created_by) REFERENCES user_credentials(credential_id));
-- associative: generated report <-> section
CREATE TABLE IF NOT EXISTS report_run_section (run_id INT UNSIGNED, section_id TINYINT UNSIGNED, PRIMARY KEY (run_id, section_id),
  FOREIGN KEY (run_id) REFERENCES report_run(run_id) ON DELETE CASCADE, FOREIGN KEY (section_id) REFERENCES report_section(section_id));
-- associative: generated report <-> user who downloaded it
CREATE TABLE IF NOT EXISTS report_download (download_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, run_id INT UNSIGNED, downloaded_by INT UNSIGNED, downloaded_at DATETIME,
  FOREIGN KEY (run_id) REFERENCES report_run(run_id) ON DELETE CASCADE, FOREIGN KEY (downloaded_by) REFERENCES user_credentials(credential_id));

INSERT IGNORE INTO report_type VALUES
 (1,'smartbins','Smart Bins','Bin status, deposits, and production estimations','Bin Monitoring','bin',1),
 (2,'batches','Batch history','Feedstock sources and end-to-end records','Traceability','batch',1),
 (3,'tests','Test records','Batch processing results, remarks, and clearance','Testing','batch',1),
 (4,'donations','Donation data','Donor contributions and reward balances','Donor Rewards','none',1),
 (5,'accounting','Accounting','Sales, billing, payments, and expenses','Accounting','none',0),
 (6,'logistics','Logistics','Pickups, deliveries, and recipient confirmations','Logistics','none',1),
 (7,'analytics','Analytics','Overall system indicators and module summaries','Analytics','none',1);
INSERT IGNORE INTO report_section VALUES (1,'summary','Summary'),(2,'tables','Detailed tables'),(3,'charts','Charts'),(4,'remarks','Adviser remarks & sign-offs');
INSERT IGNORE INTO content_item VALUES (1,'bins','Bin status'),(2,'deposits','Bin deposits'),(3,'batches','Batch records'),(4,'sources','Feedstock sources'),(5,'results','Test results'),
 (6,'donations','Donations'),(7,'balances','Reward balances'),(8,'billing','Billing statements'),(9,'payments','Payment records'),(10,'pickups','Pickups'),(11,'deliveries','Deliveries'),
 (12,'indicators','System indicators'),(13,'personal','Personal data (names)');
INSERT IGNORE INTO report_type_content VALUES (1,1),(1,2),(2,3),(2,4),(3,5),(4,6),(4,7),(4,13),(5,8),(5,9),(5,13),(6,10),(6,11),(6,13),(7,12);

-- post-lab FFA test (migrate_post_ffa.sql)

INSERT INTO test_parameter (category, parameter_name, is_required, batch_field)
SELECT 'Biodiesel', 'Free fatty acid (FFA)', 0, 'post_ffa'
 WHERE NOT EXISTS (SELECT 1 FROM test_parameter WHERE batch_field = 'post_ffa');

INSERT INTO standard_parameter (standard_id, parameter_id, limit_type, limit_value, unit, method, updated_at)
SELECT s.standard_id, p.parameter_id, 'max', 0.5, '%', 'AOCS Ca 5a-40', NOW()
  FROM test_standard s JOIN test_parameter p ON p.batch_field = 'post_ffa'
 WHERE s.standard_name = 'Custom'
   AND NOT EXISTS (SELECT 1 FROM standard_parameter x WHERE x.standard_id = s.standard_id AND x.parameter_id = p.parameter_id);

-- sample batch process data (seed_batch_profile.sql)

INSERT INTO batch_profile (batch_id, appearance, biodiesel_kg, glycerol_kg)
SELECT batch_id, 'Dark brown, clear', 48.20, 5.10 FROM batch WHERE batch_code = 'UCO-26-0001'
ON DUPLICATE KEY UPDATE appearance = VALUES(appearance), biodiesel_kg = VALUES(biodiesel_kg), glycerol_kg = VALUES(glycerol_kg);
INSERT INTO batch_profile (batch_id, appearance, biodiesel_kg, glycerol_kg)
SELECT batch_id, 'Light brown, slightly cloudy', NULL, NULL FROM batch WHERE batch_code = 'UCO-26-0002'
ON DUPLICATE KEY UPDATE appearance = VALUES(appearance);

INSERT IGNORE INTO batch_step (batch_id, step, temperature_c, time_min, molar_ratio, agitation_rpm, settling_h, resulting_ffa)
SELECT batch_id, 'transesterification', 60.0, 90.0, 6.00, 600.0, 12.0, NULL FROM batch WHERE batch_code = 'UCO-26-0001';
INSERT IGNORE INTO batch_step (batch_id, step, temperature_c, time_min, molar_ratio, agitation_rpm, settling_h, resulting_ffa)
SELECT batch_id, 'esterification', 60.0, 60.0, 9.00, 500.0, NULL, 0.90 FROM batch WHERE batch_code = 'UCO-26-0002';

INSERT IGNORE INTO batch_reagent (batch_id, step, reagent_id, amount)
SELECT b.batch_id, 'transesterification', g.reagent_id, IF(g.reagent_kind = 'catalyst', 330.00, 11.00)
  FROM batch b JOIN reagent g ON g.reagent_name IN ('KOH', 'Methanol') WHERE b.batch_code = 'UCO-26-0001';
INSERT IGNORE INTO batch_reagent (batch_id, step, reagent_id, amount)
SELECT b.batch_id, 'esterification', g.reagent_id, IF(g.reagent_kind = 'catalyst', 40.00, 14.00)
  FROM batch b JOIN reagent g ON g.reagent_name IN ('H2SO4', 'Methanol') WHERE b.batch_code = 'UCO-26-0002';

INSERT IGNORE INTO test_record (test_code, tested_batch_id, biodiesel_blend, test_result, test_unit, test_limit, limit_unit, limit_type, test_method,
                                created_by, created_at, updated_at, recorded_at, parameter_id, standard_id)
SELECT 'TR-26-00015', b.batch_id, 'B100', 0.21, '%', sp.limit_value, sp.unit, sp.limit_type, sp.method,
       (SELECT created_by FROM test_record WHERE test_id = 1), NOW(), NOW(), NOW(), p.parameter_id, sp.standard_id
  FROM batch b JOIN test_parameter p ON p.batch_field = 'post_ffa' JOIN standard_parameter sp ON sp.parameter_id = p.parameter_id
 WHERE b.batch_code = 'UCO-26-0001' ORDER BY sp.standard_id LIMIT 1;
UPDATE code_counters SET last_number = GREATEST(last_number, 15) WHERE counter_key = 'TR' AND year_code = 26;
