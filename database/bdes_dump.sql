-- MySQL dump 10.13  Distrib 8.0.45, for Linux (x86_64)
--
-- Host: 127.0.0.1    Database: BDES
-- ------------------------------------------------------
-- Server version	8.0.45-0ubuntu0.24.04.1

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `accessories`
--

DROP TABLE IF EXISTS `accessories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `accessories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `asset_type_id` bigint unsigned DEFAULT NULL,
  `supplier_id` bigint unsigned DEFAULT NULL,
  `quantity_in_stock` int NOT NULL DEFAULT '0',
  `unit_cost` decimal(10,2) DEFAULT NULL,
  `status` enum('in_stock','low_stock','out_of_stock') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'in_stock',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `accessories_asset_type_id_foreign` (`asset_type_id`),
  KEY `accessories_supplier_id_foreign` (`supplier_id`),
  CONSTRAINT `accessories_asset_type_id_foreign` FOREIGN KEY (`asset_type_id`) REFERENCES `asset_types` (`id`) ON DELETE SET NULL,
  CONSTRAINT `accessories_supplier_id_foreign` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `accessories`
--

LOCK TABLES `accessories` WRITE;
/*!40000 ALTER TABLE `accessories` DISABLE KEYS */;
/*!40000 ALTER TABLE `accessories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `asset_accessories`
--

DROP TABLE IF EXISTS `asset_accessories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_accessories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `asset_id` bigint unsigned NOT NULL,
  `asset_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `accessory_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `quantity` int NOT NULL DEFAULT '0',
  `unit_cost` decimal(10,2) NOT NULL DEFAULT '0.00',
  `status` enum('Available','Not Available') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Not Available',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `asset_accessories_asset_id_index` (`asset_id`),
  KEY `asset_accessories_status_index` (`status`),
  KEY `asset_accessories_asset_type_index` (`asset_type`),
  CONSTRAINT `asset_accessories_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `asset_accessories`
--

LOCK TABLES `asset_accessories` WRITE;
/*!40000 ALTER TABLE `asset_accessories` DISABLE KEYS */;
INSERT INTO `asset_accessories` VALUES (1,1,'Fire Truck','1½-inch Fog / Straight Stream Pistol Grip Nozzle',2,4200.00,'Not Available','2026-12-10 05:27:41','2026-12-10 05:27:41'),(2,1,'Fire Truck','2½-inch Brass Fire Hose Coupling Gasket Set',6,350.00,'Not Available','2026-12-10 05:27:41','2026-12-10 05:27:41'),(3,13,'Chainsaw','Spare Chainsaw Chain & Spark Plug Kit (Large & Small)',4,1250.00,'Not Available','2026-12-10 05:27:41','2026-12-10 05:27:41');
/*!40000 ALTER TABLE `asset_accessories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `asset_categories`
--

DROP TABLE IF EXISTS `asset_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `status` enum('active','inactive') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deletion_reason` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `asset_categories_status_index` (`status`),
  KEY `asset_categories_deleted_by_index` (`deleted_by`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `asset_categories`
--

LOCK TABLES `asset_categories` WRITE;
/*!40000 ALTER TABLE `asset_categories` DISABLE KEYS */;
INSERT INTO `asset_categories` VALUES (1,'Communication','Radios, megaphones, and dispatch equipment for fire and rescue coordination.','active','2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(2,'Emergency Equipment','Firefighting hoses, nozzles, couplings, fire extinguishers, and emergency power equipment.','active','2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(3,'Medical Supplies','First aid kits, stretchers, defibrillators, and emergency medical tools.','active','2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(4,'Rescue Equipment','Chainsaws, hydraulic jacks, bolt cutters, clearing tools (machetes, rakes, ropes), and mechanical hand tools.','active','2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(6,'Transportation','Fire trucks (Tanker and Penetrator), rescue boats, and emergency response vehicles.','active','2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL);
/*!40000 ALTER TABLE `asset_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `asset_documents`
--

DROP TABLE IF EXISTS `asset_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_documents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `asset_id` bigint unsigned NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `document_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'other',
  `file_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_size` bigint unsigned NOT NULL DEFAULT '0',
  `mime_type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `uploaded_by` bigint unsigned DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `asset_documents_uploaded_by_foreign` (`uploaded_by`),
  KEY `asset_documents_asset_id_index` (`asset_id`),
  KEY `asset_documents_document_type_index` (`document_type`),
  KEY `asset_documents_expiry_date_index` (`expiry_date`),
  CONSTRAINT `asset_documents_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `asset_documents_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `asset_documents`
--

LOCK TABLES `asset_documents` WRITE;
/*!40000 ALTER TABLE `asset_documents` DISABLE KEYS */;
/*!40000 ALTER TABLE `asset_documents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `asset_needs`
--

DROP TABLE IF EXISTS `asset_needs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_needs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `asset_id` bigint unsigned NOT NULL,
  `asset_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `requirement` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `unit` enum('Liters','Units') COLLATE utf8mb4_unicode_ci NOT NULL,
  `maximum_capacity` decimal(10,2) NOT NULL,
  `minimum_level` decimal(10,2) NOT NULL DEFAULT '0.00',
  `current_level` decimal(10,2) NOT NULL DEFAULT '0.00',
  `status` enum('Monitoring Only','Requires Maintenance','Under Maintenance') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Monitoring Only',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `asset_needs_asset_id_index` (`asset_id`),
  KEY `asset_needs_status_index` (`status`),
  KEY `asset_needs_unit_index` (`unit`),
  CONSTRAINT `asset_needs_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `asset_needs`
--

LOCK TABLES `asset_needs` WRITE;
/*!40000 ALTER TABLE `asset_needs` DISABLE KEYS */;
INSERT INTO `asset_needs` VALUES (1,1,'Communication','Backup Battery / Power Supply','Units',10.00,3.00,8.00,'Monitoring Only','2026-12-06 01:43:58','2026-12-06 01:43:58'),(2,13,'Chainsaw','Bar & Chain Oil (4 Chainsaws)','Liters',8.00,2.00,0.00,'Monitoring Only','2026-12-10 05:27:41','2026-12-10 05:27:41'),(3,13,'Chainsaw','2-Stroke Fuel Premix (4 Chainsaws)','Liters',15.00,4.00,10.00,'Monitoring Only','2026-12-10 05:27:41','2026-12-10 05:27:41'),(4,5,'Generator','Diesel Fuel','Liters',50.00,15.00,40.00,'Monitoring Only','2026-12-10 05:27:41','2026-12-10 05:27:41'),(5,13,'Chainsaw','Bar & Chain Oil (4 Chainsaws)','Liters',8.00,2.00,0.00,'Monitoring Only','2026-12-10 05:28:41','2026-12-10 05:28:41'),(6,13,'Chainsaw','2-Stroke Fuel Premix (4 Chainsaws)','Liters',15.00,4.00,10.00,'Monitoring Only','2026-12-10 05:28:41','2026-12-10 05:28:41'),(7,5,'Generator','Diesel Fuel','Liters',50.00,15.00,40.00,'Monitoring Only','2026-12-10 05:28:41','2026-12-10 05:28:41');
/*!40000 ALTER TABLE `asset_needs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `asset_types`
--

DROP TABLE IF EXISTS `asset_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `asset_types` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `category_id` bigint unsigned NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `serialized` tinyint(1) NOT NULL DEFAULT '0',
  `borrowable` tinyint(1) NOT NULL DEFAULT '0',
  `requires_maintenance` tinyint(1) NOT NULL DEFAULT '0',
  `requires_inspection` tinyint(1) NOT NULL DEFAULT '0',
  `has_accessories` tinyint(1) NOT NULL DEFAULT '0',
  `has_attachments` tinyint(1) NOT NULL DEFAULT '0',
  `requires_operational_requirements` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deletion_reason` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `asset_types_category_id_index` (`category_id`),
  KEY `asset_types_deleted_by_index` (`deleted_by`),
  CONSTRAINT `asset_types_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `asset_categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `asset_types`
--

LOCK TABLES `asset_types` WRITE;
/*!40000 ALTER TABLE `asset_types` DISABLE KEYS */;
INSERT INTO `asset_types` VALUES (1,1,'Fire Extinguisher',1,1,1,1,0,0,0,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(2,1,'Generator Set',1,1,1,1,1,0,1,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(3,2,'First Aid Kit (Trauma)',0,1,0,1,0,0,0,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(4,2,'Defibrillator (AED)',1,1,1,1,0,0,0,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(5,2,'Stretcher',1,1,1,1,0,0,0,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(6,3,'Rescue Rope (100m)',1,1,0,1,0,0,0,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(7,3,'Chainsaw',1,1,1,1,0,0,1,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(8,4,'Handheld Radio (VHF)',1,1,1,1,0,0,0,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(9,4,'Megaphone',1,1,0,1,0,0,0,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(10,1,'Rescue Boat',1,0,1,1,0,0,1,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(11,1,'Multi-cab / Patrol Vehicle',1,0,1,1,0,0,0,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(12,1,'Fire Truck',1,0,1,1,1,0,1,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(13,1,'Fire Hose & Fittings',0,1,1,1,1,0,0,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(14,3,'Hydraulic & Lifting Tool',0,1,1,1,0,0,1,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(15,3,'Clearing & Cutting Tool',0,1,0,1,0,0,0,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(16,3,'Mechanical & Hand Tool',0,1,0,1,0,0,0,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(17,1,'Legacy Analog VHF Two-Way Radio (Obsolete)',1,1,0,0,0,0,0,'2026-12-10 05:27:42','2026-12-10 05:28:42','2026-11-05 05:28:42',1,'Phased out analog radio category in compliance with national migration mandate to digital DMR Tier II encrypted channels.');
/*!40000 ALTER TABLE `asset_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `assets`
--

DROP TABLE IF EXISTS `assets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `assets` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category_id` bigint unsigned DEFAULT NULL,
  `type_id` bigint unsigned DEFAULT NULL,
  `serial_number` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `manufacturer` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `purchase_date` date DEFAULT NULL,
  `acquisition_cost` decimal(12,2) DEFAULT NULL,
  `useful_life_years` int NOT NULL DEFAULT '5',
  `salvage_value` decimal(12,2) DEFAULT NULL,
  `salvage_notes` text COLLATE utf8mb4_unicode_ci,
  `warranty_expiry` date DEFAULT NULL,
  `location_id` bigint unsigned DEFAULT NULL,
  `condition` enum('excellent','good','fair','poor') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'good',
  `status` enum('available','deployed','under_maintenance','out_of_service','lost','retired') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'available',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `retirement_date` date DEFAULT NULL,
  `retirement_reason` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `retired_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deletion_reason` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  UNIQUE KEY `assets_code_unique` (`code`),
  KEY `assets_type_id_foreign` (`type_id`),
  KEY `assets_location_id_foreign` (`location_id`),
  KEY `assets_code_index` (`code`),
  KEY `assets_category_id_index` (`category_id`),
  KEY `assets_status_index` (`status`),
  KEY `assets_retired_by_foreign` (`retired_by`),
  KEY `assets_deleted_by_index` (`deleted_by`),
  CONSTRAINT `assets_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `asset_categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `assets_location_id_foreign` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `assets_retired_by_foreign` FOREIGN KEY (`retired_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `assets_type_id_foreign` FOREIGN KEY (`type_id`) REFERENCES `asset_types` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assets`
--

LOCK TABLES `assets` WRITE;
/*!40000 ALTER TABLE `assets` DISABLE KEYS */;
INSERT INTO `assets` VALUES (1,'COM-001','INFINIX SMART 7',1,NULL,NULL,'Infinix','2026-12-06',2000.00,5,0.00,'Semi-Expendable Property (< ₱50,000.00 threshold). Non-depreciable; residual value set to ₱0.00.','2027-12-06',1,'good','deployed',NULL,NULL,NULL,'2026-12-06 00:20:39','2026-12-10 14:18:09',NULL,NULL,NULL,NULL),(2,'COM-002','INFINIX SMART 7',1,NULL,NULL,'Infinix','2032-12-06',50000.00,5,10000.00,'Standard 10% residual value applied per COA Circular No. 2003-007 / GAM for LGUs.','2030-12-06',1,'good','available',NULL,NULL,NULL,'2026-12-06 00:57:40','2026-12-06 01:28:00',NULL,NULL,NULL,NULL),(3,'FE-001','Main Hall Fire Extinguisher A',1,1,'SN-FE-100234','Safety First Inc.','2023-01-15',3500.00,5,NULL,'Dry chemical fire extinguisher.','2025-01-15',1,'good','available','10 lbs ABC Dry Chemical',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 10:14:20',NULL,NULL,NULL,NULL),(4,'FE-002','Purok A Fire Extinguisher',1,1,'SN-FE-100235','Safety First Inc.','2023-01-15',5000.00,5,NULL,'Statutory 10% residual value under COA circular.','2025-01-15',2,'good','available','10 lbs ABC Dry Chemical',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL,NULL),(5,'GEN-001','Honda 5kVA Generator',1,2,'GEN-HONDA-5K-099','Honda','2019-05-10',45000.00,7,NULL,'Fire station standby 5kVA generator — reached end of 7-year lifespan (fully depreciated to 10% salvage value).','2024-05-10',1,'good','available','Portable generator for evacuation center use',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 05:28:41',NULL,NULL,NULL,NULL),(6,'GEN-002','Yamaha 3kVA Generator',1,2,'GEN-YAM-3K-442','Yamaha','2022-08-20',5000.00,5,NULL,'Statutory 10% residual value under COA circular.','2024-08-20',2,'fair','under_maintenance','Currently undergoing oil change',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL,NULL),(7,'FH-003','2½-inch Fire Hoses – 3 (Tanker)',1,13,'FH-25-TNK-SET3','Key Hose / Angus Fire','2020-05-10',28500.00,5,NULL,'3 rolls of 2½-inch fire hoses (Tanker) — reached end of 5-year lifespan (fully depreciated to 10% salvage value).','2023-05-10',2,'good','available','3 rolls of 2½-inch high-volume supply fire hoses assigned to Fire Truck – Tanker.',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 05:28:41',NULL,NULL,NULL,NULL),(8,'FH-004','2½-inch Fire Hoses – 2 (Penetrator)',1,13,'FH-25-PEN-SET2','Key Hose / Angus Fire','2023-05-10',19000.00,5,NULL,'2 rolls of 2½-inch fire hoses (Penetrator) — semi-expendable firefighting hose set.','2026-05-10',2,'good','available','2 rolls of 2½-inch high-volume supply fire hoses assigned to Fire Truck – Penetrator.',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 05:28:41',NULL,NULL,NULL,NULL),(9,'HP-001','2½-inch Hose Peed – 1 (each truck)',1,13,'HP-25-TRK-SET2','Akron Brass','2023-05-12',17000.00,7,NULL,'2 units of 2½-inch brass hose peed / wye (1 Tanker, 1 Penetrator).','2026-05-12',2,'good','available','2 units total: 1 assigned to Tanker and 1 assigned to Penetrator for 2½-inch hose line division.',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 05:28:41',NULL,NULL,NULL,NULL),(10,'AED-001','Zoll AED Plus',2,4,'AED-ZOLL-9988','Zoll','2021-12-01',5000.00,5,NULL,'Statutory 10% residual value under COA circular.','2026-12-01',3,'good','available','Batteries replaced 2024',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL,NULL),(11,'STR-001','Folding Stretcher A',2,5,'STR-FLD-01','MediCorp','2022-03-15',5000.00,5,NULL,'Statutory 10% residual value under COA circular.',NULL,4,'good','available','Deployed for sports event standby',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 05:30:15',NULL,NULL,NULL,NULL),(12,'ROP-001','100m Static Rescue Rope',3,6,'ROP-100-ST-01','Heavy Duty Rescues Ltd.','2023-06-10',10000.00,3,NULL,'4 coils of rescue and utility ropes (Pisi).','2028-06-10',1,'good','available','High visibility orange',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 10:14:20',NULL,NULL,NULL,NULL),(13,'SAW-001','Stihl Chainsaw MS 250',3,7,'SAW-STI-250-98','Stihl','2022-09-05',101000.00,5,10100.00,'4 Stihl chainsaws (2 large, 2 small) — engine block and guide bar salvage value.','2024-09-05',1,'poor','out_of_service','Needs carburetor replacement',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 05:28:41',NULL,NULL,NULL,NULL),(14,'RAD-001','VHF Radio 1 (Commander)',4,8,'RAD-MOT-VHF-01','Motorola','2023-02-15',16500.00,5,NULL,'VHF fire & rescue dispatch radio.','2025-02-15',1,'good','available','Assigned to Brgy Captain',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 10:14:20',NULL,NULL,NULL,NULL),(15,'RAD-002','VHF Radio 2 (Patrol)',4,8,'RAD-MOT-VHF-02','Motorola','2023-02-15',5000.00,5,NULL,'Statutory 10% residual value under COA circular.','2025-02-15',2,'good','deployed','With roaming patrol team',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL,NULL),(16,'MEG-001','Bullhorn Megaphone 50W',4,9,'MEG-PYL-50-01','Pyle','2021-04-10',5000.00,5,NULL,'Statutory 10% residual value under COA circular.',NULL,4,'fair','under_maintenance','Battery compartment lid is loose',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 17:10:01',NULL,NULL,NULL,NULL),(17,'BOT-001','Fiberglass Rescue Boat 1',1,10,'BOT-FBR-001','MarineCraft','2020-11-20',5000.00,5,NULL,'Statutory 10% residual value under COA circular.','2025-11-20',5,'good','available','With 15HP outboard motor',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL,NULL),(18,'VEH-001','Barangay Patrol Multicab',1,11,'PLT-ABC-1234','Suzuki','2019-08-15',5000.00,5,NULL,'Statutory 10% residual value under COA circular.',NULL,1,'good','available','Plate No. ABC-1234',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 05:30:15',NULL,NULL,NULL,NULL),(19,'AST-ARC-001','Yamaha 2.5kVA Standby Generator (Overheated)',1,1,'YAM-98124-GEN','Yamaha Motor Corp.',NULL,38500.00,5,NULL,NULL,NULL,1,'poor','retired',NULL,NULL,NULL,'2026-12-10 05:27:42','2026-12-10 05:28:42',NULL,'2026-11-26 05:28:42',1,'Engine block cracked due to overheat during 2024 operations; cost of repair exceeds replacement value. Salvaged for usable electrical switches and officially retired.'),(20,'AST-ARC-002','Icom IC-V80 VHF Handheld Radio (Water Damaged)',1,1,'ICOM-55421-VHF','Icom Inc.',NULL,6200.00,5,NULL,NULL,NULL,1,'poor','retired',NULL,NULL,NULL,'2026-12-10 05:27:42','2026-12-10 05:28:42',NULL,'2026-12-04 05:28:42',2,'Internal transceiver circuit board completely oxidized and shorted following prolonged saltwater submersion during sea rescue. Beyond economic repair.'),(21,'AST-ARC-003','Heavy Duty Canvas Frame Tent 4m x 6m (Relief Shelter)',1,1,'TNT-004-REL','ShelterCraft Philippines',NULL,14000.00,5,NULL,NULL,NULL,1,'poor','retired',NULL,NULL,NULL,'2026-12-10 05:27:42','2026-12-10 05:28:42',NULL,'2026-12-08 05:28:42',1,'Severe mildew rot and widespread structural canvas tears after extended field deployment during seasonal monsoon evacuation. Condemned by safety officer.');
/*!40000 ALTER TABLE `assets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `attachments`
--

DROP TABLE IF EXISTS `attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `attachments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `asset_type_id` bigint unsigned DEFAULT NULL,
  `asset_id` bigint unsigned DEFAULT NULL,
  `quantity` int NOT NULL DEFAULT '1',
  `unit_cost` decimal(12,2) NOT NULL DEFAULT '0.00',
  `condition` enum('excellent','good','fair','poor') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'good',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deletion_reason` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `attachments_asset_type_id_foreign` (`asset_type_id`),
  KEY `attachments_asset_id_foreign` (`asset_id`),
  KEY `attachments_deleted_by_index` (`deleted_by`),
  KEY `attachments_code_index` (`code`),
  CONSTRAINT `attachments_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `attachments_asset_type_id_foreign` FOREIGN KEY (`asset_type_id`) REFERENCES `asset_types` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=71 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `attachments`
--

LOCK TABLES `attachments` WRITE;
/*!40000 ALTER TABLE `attachments` DISABLE KEYS */;
INSERT INTO `attachments` VALUES (1,'CHG-001','charger','Component',NULL,1,1,800.00,'good','2026-12-06 00:30:36','2026-12-10 10:38:44',NULL,NULL,NULL),(2,'CHG-002','charger','Component',NULL,1,1,800.00,'good','2026-12-06 00:42:42','2026-12-10 10:38:44',NULL,NULL,NULL),(3,'FH-001','1½-inch fire hoses (Tanker)','Component',NULL,7,1,6500.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(4,'FH-002','1½-inch fire hoses (Penetrator)','Component',NULL,8,1,6500.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(5,'FH-003','2½-inch fire hoses (Tanker)','Component',NULL,7,1,9500.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(6,'FH-004','2½-inch fire hoses (Penetrator)','Component',NULL,8,1,9500.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(7,'HP-001','2½-inch hose peed (Tanker)','Component',NULL,9,1,8500.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(8,'HP-002','2½-inch hose peed (Penetrator)','Component',NULL,9,1,8500.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(9,'SPN-001','Spanner (Tanker)','Component',NULL,7,1,650.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(10,'SPN-002','Spanner (Penetrator)','Component',NULL,8,1,650.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(11,'YT-001','Yabie tubo (Tanker)','Component',NULL,5,1,1200.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(12,'YT-002','Yabie tubo (Penetrator)','Component',NULL,6,1,1200.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(13,'VG-001','Vice grip (Tanker)','Component',NULL,18,1,750.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(14,'VG-002','Vice grip (Penetrator)','Component',NULL,18,1,750.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(15,'CP-001','Cutter pliers (Tanker)','Component',NULL,5,1,550.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(16,'CP-002','Cutter pliers (Penetrator)','Component',NULL,6,1,550.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(17,'EP-001','Electrical pliers (Tanker)','Component',NULL,5,1,650.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(18,'EP-002','Electrical pliers (Penetrator)','Component',NULL,6,1,650.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(19,'JCK-001','Jack','Component',NULL,18,1,3800.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(20,'CHN-001','Chainsaws (Large)','Component',7,13,1,32000.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(21,'CHN-002','Chainsaws (Small)','Component',7,13,1,18500.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(22,'MCH-001','Machetes (Sundang)','Component',NULL,12,1,600.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(23,'ROP-001','Ropes (Pisi)','Component',6,12,1,2500.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(24,'RIC-001','Rick','Component',NULL,1,14,450.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44','2026-12-10 10:19:59',1,'Archived via system management interface.'),(25,'BC-001','Bull cutter','Component',NULL,13,1,2800.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(26,'CP-003','Cutter pliers','Component',NULL,5,1,550.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(27,'EP-003','Electrical pliers','Component',NULL,6,1,650.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(28,'VG-003','Vice grips','Component',NULL,18,1,750.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(29,'YT-003','Yabie tubo','Component',NULL,5,1,1200.00,'good','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(30,'FH-005','1½-inch fire hose','Component',NULL,7,1,6500.00,'poor','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(31,'FH-006','2½-inch fire hose','Component',NULL,8,1,9500.00,'poor','2026-12-10 05:27:41','2026-12-10 10:38:44',NULL,NULL,NULL),(32,'2CDH-001','2-inch Canvas Discharge Hose 50ft (Punctured)','hose',1,1,1,0.00,'poor','2026-12-10 05:27:42','2026-12-10 10:38:44','2026-11-30 05:28:42',2,'Multiple seam punctures identified under pressure hydrostatic testing. Unfit for pressurized flood pumping.'),(33,'S2GB-001','Stihl 20-inch Guide Bar (Pinched Groove)','blade',1,1,1,0.00,'poor','2026-12-10 05:27:42','2026-12-10 10:38:44','2026-12-07 05:28:42',2,'Guide bar warped and chain rail crushed during debris road clearing operations. Discarded and replaced with hardened alloy bar.'),(34,'CHG-003','Phone Charger & USB Cable','Component',NULL,2,1,0.00,'good','2026-12-10 10:22:08','2026-12-10 10:38:44',NULL,NULL,NULL),(35,'FE-001','Fire Extinguisher Pressure Gauge & Hose','Component',NULL,3,1,0.00,'good','2026-12-10 10:22:08','2026-12-10 10:38:44',NULL,NULL,NULL),(36,'FE-002','Fire Extinguisher Wall Bracket & Pin','Component',NULL,4,1,0.00,'good','2026-12-10 10:22:08','2026-12-10 10:38:44',NULL,NULL,NULL),(37,'BAT-001','AED Replacement Electrode Pads & Battery','Component',NULL,10,1,0.00,'good','2026-12-10 10:22:08','2026-12-10 10:38:44',NULL,NULL,NULL),(38,'STR-001','Stretcher Safety Straps Set','Component',NULL,11,1,0.00,'good','2026-12-10 10:22:08','2026-12-10 10:38:44',NULL,NULL,NULL),(39,'BAT-002','Two-Way Radio Battery Pack & Antenna','Component',NULL,14,1,0.00,'good','2026-12-10 10:22:08','2026-12-10 10:38:44',NULL,NULL,NULL),(40,'RAD-001','Two-Way Radio Belt Clip & Mic','Component',NULL,15,1,0.00,'good','2026-12-10 10:22:08','2026-12-10 10:38:44',NULL,NULL,NULL),(41,'BAT-003','Megaphone Rechargeable Battery Pack','Component',NULL,16,1,0.00,'good','2026-12-10 10:22:08','2026-12-10 10:38:44',NULL,NULL,NULL),(42,'BOT-001','Rescue Boat Paddle & Life Ring Set','Component',NULL,17,1,0.00,'good','2026-12-10 10:22:08','2026-12-10 10:38:44',NULL,NULL,NULL),(43,'FH-007','1½-inch fire hoses (Tanker)','Component',NULL,7,1,6500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(44,'FH-008','1½-inch fire hoses (Tanker)','Component',NULL,7,1,6500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(45,'FH-009','1½-inch fire hoses (Tanker)','Component',NULL,7,1,6500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(46,'FH-010','1½-inch fire hoses (Tanker)','Component',NULL,7,1,6500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(47,'FH-011','1½-inch fire hoses (Tanker)','Component',NULL,7,1,6500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(48,'FH-012','1½-inch fire hoses (Tanker)','Component',NULL,7,1,6500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(49,'FH-013','1½-inch fire hoses (Penetrator)','Component',NULL,8,1,6500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(50,'FH-014','1½-inch fire hoses (Penetrator)','Component',NULL,8,1,6500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(51,'FH-015','1½-inch fire hoses (Penetrator)','Component',NULL,8,1,6500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(52,'FH-016','1½-inch fire hoses (Penetrator)','Component',NULL,8,1,6500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(53,'FH-017','1½-inch fire hoses (Penetrator)','Component',NULL,8,1,6500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(54,'FH-018','2½-inch fire hoses (Tanker)','Component',NULL,7,1,9500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(55,'FH-019','2½-inch fire hoses (Tanker)','Component',NULL,7,1,9500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(56,'FH-020','2½-inch fire hoses (Penetrator)','Component',NULL,8,1,9500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(57,'JCK-002','Jack','Component',NULL,18,1,3800.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(58,'JCK-003','Jack','Component',NULL,18,1,3800.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(59,'CHN-003','Chainsaws (Large)','Component',7,13,1,32000.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(60,'CHN-004','Chainsaws (Small)','Component',7,13,1,18500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(61,'MCH-002','Machetes (Sundang)','Component',NULL,12,1,600.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(62,'MCH-003','Machetes (Sundang)','Component',NULL,12,1,600.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(63,'MCH-004','Machetes (Sundang)','Component',NULL,12,1,600.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(64,'ROP-002','Ropes (Pisi)','Component',6,12,1,2500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(65,'ROP-003','Ropes (Pisi)','Component',6,12,1,2500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(66,'ROP-004','Ropes (Pisi)','Component',6,12,1,2500.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(67,'CP-004','Cutter pliers','Component',NULL,5,1,550.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(68,'EP-004','Electrical pliers','Component',NULL,6,1,650.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(69,'VG-004','Vice grips','Component',NULL,18,1,750.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL),(70,'YT-004','Yabie tubo','Component',NULL,5,1,1200.00,'good','2026-12-10 10:38:44','2026-12-10 10:38:44',NULL,NULL,NULL);
/*!40000 ALTER TABLE `attachments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `auditable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `auditable_id` bigint unsigned NOT NULL,
  `event` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `old_values` json DEFAULT NULL,
  `new_values` json DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `audit_logs_auditable_type_auditable_id_index` (`auditable_type`,`auditable_id`),
  KEY `audit_logs_user_id_index` (`user_id`),
  KEY `audit_logs_event_index` (`event`),
  KEY `audit_logs_created_at_index` (`created_at`),
  CONSTRAINT `audit_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=32 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_logs`
--

LOCK TABLES `audit_logs` WRITE;
/*!40000 ALTER TABLE `audit_logs` DISABLE KEYS */;
INSERT INTO `audit_logs` VALUES (1,1,'App\\Models\\Asset',1,'created','Asset [INFINIX SMART 7] (COM-001) registered into inventory.',NULL,'{\"code\": \"COM-001\", \"name\": \"INFINIX SMART 7\", \"status\": \"available\", \"condition\": \"good\", \"category_id\": \"1\", \"location_id\": \"1\", \"acquisition_cost\": \"2000.00\"}','127.0.0.1','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','2026-12-06 00:20:39'),(2,1,'App\\Models\\Asset',1,'status_changed','Lifecycle transition: changed from [available] to [deployed]. Reason: Dispatched to [Purok mabolo] for mission: Emergency response','{\"status\": \"available\"}','{\"status\": \"deployed\", \"retirement_date\": null, \"retirement_reason\": null}','127.0.0.1','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','2026-12-06 00:55:44'),(3,1,'App\\Models\\Deployment',1,'created','Asset [COM-001] deployed to [Purok mabolo]. Assigned custodian: SIr bryan.',NULL,'{\"asset_id\": \"1\", \"destination\": \"Purok mabolo\", \"deployment_date\": \"2026-12-06T00:00:00.000000Z\", \"responsible_person\": \"SIr bryan\", \"expected_return_date\": \"2026-12-07T00:00:00.000000Z\"}','127.0.0.1','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','2026-12-06 00:55:44'),(4,1,'App\\Models\\Asset',2,'created','Asset [INFINIX SMART 7] (COM-002) registered into inventory.',NULL,'{\"code\": \"COM-002\", \"name\": \"INFINIX SMART 7\", \"status\": \"available\", \"condition\": \"good\", \"category_id\": \"1\", \"location_id\": \"1\", \"acquisition_cost\": \"50000.00\"}','127.0.0.1','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','2026-12-06 00:57:40'),(5,1,'App\\Models\\Asset',2,'updated','Asset [COM-002] profile updated.','{\"code\": \"COM-002\", \"name\": \"INFINIX SMART 7\", \"status\": \"available\", \"type_id\": null, \"condition\": \"good\", \"category_id\": 1, \"location_id\": 1, \"manufacturer\": \"Infinix\", \"serial_number\": null, \"acquisition_cost\": \"50000.00\"}','{\"code\": \"COM-002\", \"name\": \"INFINIX SMART 7\", \"status\": \"available\", \"type_id\": null, \"condition\": \"good\", \"category_id\": \"1\", \"location_id\": \"1\", \"manufacturer\": \"Infinix\", \"serial_number\": null, \"acquisition_cost\": \"50000.00\"}','127.0.0.1','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','2026-12-06 01:05:40'),(6,1,'App\\Models\\Asset',2,'updated','Asset [COM-002] profile updated.','{\"code\": \"COM-002\", \"name\": \"INFINIX SMART 7\", \"status\": \"available\", \"type_id\": null, \"condition\": \"good\", \"category_id\": 1, \"location_id\": 1, \"manufacturer\": \"Infinix\", \"serial_number\": null, \"acquisition_cost\": \"50000.00\"}','{\"code\": \"COM-002\", \"name\": \"INFINIX SMART 7\", \"status\": \"available\", \"type_id\": null, \"condition\": \"good\", \"category_id\": \"1\", \"location_id\": \"1\", \"manufacturer\": \"Infinix\", \"serial_number\": null, \"acquisition_cost\": \"50000.00\"}','127.0.0.1','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','2026-12-06 01:06:03'),(7,1,'App\\Models\\Asset',2,'updated','Asset [COM-002] profile updated.','{\"code\": \"COM-002\", \"name\": \"INFINIX SMART 7\", \"status\": \"available\", \"type_id\": null, \"condition\": \"good\", \"category_id\": 1, \"location_id\": 1, \"manufacturer\": \"Infinix\", \"serial_number\": null, \"acquisition_cost\": \"50000.00\"}','{\"code\": \"COM-002\", \"name\": \"INFINIX SMART 7\", \"status\": \"available\", \"type_id\": null, \"condition\": \"good\", \"category_id\": \"1\", \"location_id\": \"1\", \"manufacturer\": \"Infinix\", \"serial_number\": null, \"acquisition_cost\": \"50000.00\"}','127.0.0.1','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','2026-12-06 01:07:10'),(8,1,'App\\Models\\Asset',2,'updated','Asset [COM-002] profile updated.','{\"code\": \"COM-002\", \"name\": \"INFINIX SMART 7\", \"status\": \"available\", \"type_id\": null, \"condition\": \"good\", \"category_id\": 1, \"location_id\": 1, \"manufacturer\": \"Infinix\", \"serial_number\": null, \"acquisition_cost\": \"50000.00\"}','{\"code\": \"COM-002\", \"name\": \"INFINIX SMART 7\", \"status\": \"available\", \"type_id\": null, \"condition\": \"good\", \"category_id\": \"1\", \"location_id\": \"1\", \"manufacturer\": \"Infinix\", \"serial_number\": null, \"acquisition_cost\": \"50000.00\"}','127.0.0.1','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','2026-12-06 01:13:01'),(9,1,'App\\Models\\Asset',2,'updated','Asset [COM-002] profile updated.','{\"code\": \"COM-002\", \"name\": \"INFINIX SMART 7\", \"status\": \"available\", \"type_id\": null, \"condition\": \"good\", \"category_id\": 1, \"location_id\": 1, \"manufacturer\": \"Infinix\", \"serial_number\": null, \"acquisition_cost\": \"50000.00\"}','{\"code\": \"COM-002\", \"name\": \"INFINIX SMART 7\", \"status\": \"available\", \"type_id\": null, \"condition\": \"good\", \"category_id\": \"1\", \"location_id\": \"1\", \"manufacturer\": \"Infinix\", \"serial_number\": null, \"acquisition_cost\": \"50000.00\"}','127.0.0.1','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','2026-12-06 01:27:36'),(10,1,'App\\Models\\Asset',2,'updated','Asset [COM-002] profile updated.','{\"code\": \"COM-002\", \"name\": \"INFINIX SMART 7\", \"status\": \"available\", \"type_id\": null, \"condition\": \"good\", \"category_id\": 1, \"location_id\": 1, \"manufacturer\": \"Infinix\", \"serial_number\": null, \"acquisition_cost\": \"50000.00\"}','{\"code\": \"COM-002\", \"name\": \"INFINIX SMART 7\", \"status\": \"available\", \"type_id\": null, \"condition\": \"good\", \"category_id\": \"1\", \"location_id\": \"1\", \"manufacturer\": \"Infinix\", \"serial_number\": null, \"acquisition_cost\": \"50000.00\"}','127.0.0.1','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','2026-12-06 01:28:00'),(11,2,'App\\Models\\Deployment',1,'updated','Deployment #1 details updated.',NULL,NULL,'127.0.0.1','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','2026-12-06 05:22:34'),(12,2,'App\\Models\\Asset',13,'updated','Inspected all 4 chainsaws (2 large, 2 small) and topped up 2-stroke fuel premix and bar oil.','{\"condition\": \"good\"}','{\"notes\": \"2 large and 2 small chainsaws ready for storm clearing.\", \"condition\": \"good\"}','127.0.0.1','BDES-Workstation/Chrome','2026-12-03 05:27:42'),(13,1,'App\\Models\\Asset',19,'archived','Asset [AST-ARC-001] archived. Reason: Engine block cracked due to overheat during 2024 operations; cost of repair exceeds replacement value. Salvaged for usable electrical switches and officially retired.','{\"id\": 19, \"code\": \"AST-ARC-001\", \"name\": \"Yamaha 2.5kVA Standby Generator (Overheated)\", \"status\": \"retired\", \"type_id\": 1, \"condition\": \"poor\", \"created_at\": \"2026-12-10T13:27:42.000000Z\", \"deleted_at\": \"2026-11-26T13:27:42.000000Z\", \"deleted_by\": 1, \"updated_at\": \"2026-12-10T13:27:42.000000Z\", \"category_id\": 1, \"location_id\": 1, \"manufacturer\": \"Yamaha Motor Corp.\", \"serial_number\": \"YAM-98124-GEN\", \"deletion_reason\": \"Engine block cracked due to overheat during 2024 operations; cost of repair exceeds replacement value. Salvaged for usable electrical switches and officially retired.\", \"acquisition_cost\": \"38500.00\"}','{\"deleted_at\": \"2026-11-26 13:27:42\", \"deleted_by\": 1, \"deletion_reason\": \"Engine block cracked due to overheat during 2024 operations; cost of repair exceeds replacement value. Salvaged for usable electrical switches and officially retired.\"}','127.0.0.1','BDES Seeder / System','2026-11-26 05:27:42'),(14,2,'App\\Models\\Asset',20,'archived','Asset [AST-ARC-002] archived. Reason: Internal transceiver circuit board completely oxidized and shorted following prolonged saltwater submersion during sea rescue. Beyond economic repair.','{\"id\": 20, \"code\": \"AST-ARC-002\", \"name\": \"Icom IC-V80 VHF Handheld Radio (Water Damaged)\", \"status\": \"retired\", \"type_id\": 1, \"condition\": \"poor\", \"created_at\": \"2026-12-10T13:27:42.000000Z\", \"deleted_at\": \"2026-12-04T13:27:42.000000Z\", \"deleted_by\": 2, \"updated_at\": \"2026-12-10T13:27:42.000000Z\", \"category_id\": 1, \"location_id\": 1, \"manufacturer\": \"Icom Inc.\", \"serial_number\": \"ICOM-55421-VHF\", \"deletion_reason\": \"Internal transceiver circuit board completely oxidized and shorted following prolonged saltwater submersion during sea rescue. Beyond economic repair.\", \"acquisition_cost\": \"6200.00\"}','{\"deleted_at\": \"2026-12-04 13:27:42\", \"deleted_by\": 2, \"deletion_reason\": \"Internal transceiver circuit board completely oxidized and shorted following prolonged saltwater submersion during sea rescue. Beyond economic repair.\"}','127.0.0.1','BDES Seeder / System','2026-12-04 05:27:42'),(15,1,'App\\Models\\Asset',21,'archived','Asset [AST-ARC-003] archived. Reason: Severe mildew rot and widespread structural canvas tears after extended field deployment during seasonal monsoon evacuation. Condemned by safety officer.','{\"id\": 21, \"code\": \"AST-ARC-003\", \"name\": \"Heavy Duty Canvas Frame Tent 4m x 6m (Relief Shelter)\", \"status\": \"retired\", \"type_id\": 1, \"condition\": \"poor\", \"created_at\": \"2026-12-10T13:27:42.000000Z\", \"deleted_at\": \"2026-12-08T13:27:42.000000Z\", \"deleted_by\": 1, \"updated_at\": \"2026-12-10T13:27:42.000000Z\", \"category_id\": 1, \"location_id\": 1, \"manufacturer\": \"ShelterCraft Philippines\", \"serial_number\": \"TNT-004-REL\", \"deletion_reason\": \"Severe mildew rot and widespread structural canvas tears after extended field deployment during seasonal monsoon evacuation. Condemned by safety officer.\", \"acquisition_cost\": \"14000.00\"}','{\"deleted_at\": \"2026-12-08 13:27:42\", \"deleted_by\": 1, \"deletion_reason\": \"Severe mildew rot and widespread structural canvas tears after extended field deployment during seasonal monsoon evacuation. Condemned by safety officer.\"}','127.0.0.1','BDES Seeder / System','2026-12-08 05:27:42'),(16,2,'App\\Models\\Attachment',32,'archived','Attachment [#32] archived. Reason: Multiple seam punctures identified under pressure hydrostatic testing. Unfit for pressurized flood pumping.','{\"id\": 32, \"name\": \"2-inch Canvas Discharge Hose 50ft (Punctured)\", \"type\": \"hose\", \"asset_id\": 1, \"quantity\": 1, \"condition\": \"poor\", \"created_at\": \"2026-12-10T13:27:42.000000Z\", \"deleted_at\": \"2026-11-30T13:27:42.000000Z\", \"deleted_by\": 2, \"updated_at\": \"2026-12-10T13:27:42.000000Z\", \"asset_type_id\": 1, \"deletion_reason\": \"Multiple seam punctures identified under pressure hydrostatic testing. Unfit for pressurized flood pumping.\"}','{\"deleted_at\": \"2026-11-30 13:27:42\", \"deleted_by\": 2, \"deletion_reason\": \"Multiple seam punctures identified under pressure hydrostatic testing. Unfit for pressurized flood pumping.\"}','127.0.0.1','BDES Seeder / System','2026-11-30 05:27:42'),(17,2,'App\\Models\\Attachment',33,'archived','Attachment [#33] archived. Reason: Guide bar warped and chain rail crushed during debris road clearing operations. Discarded and replaced with hardened alloy bar.','{\"id\": 33, \"name\": \"Stihl 20-inch Guide Bar (Pinched Groove)\", \"type\": \"blade\", \"asset_id\": 1, \"quantity\": 1, \"condition\": \"poor\", \"created_at\": \"2026-12-10T13:27:42.000000Z\", \"deleted_at\": \"2026-12-07T13:27:42.000000Z\", \"deleted_by\": 2, \"updated_at\": \"2026-12-10T13:27:42.000000Z\", \"asset_type_id\": 1, \"deletion_reason\": \"Guide bar warped and chain rail crushed during debris road clearing operations. Discarded and replaced with hardened alloy bar.\"}','{\"deleted_at\": \"2026-12-07 13:27:42\", \"deleted_by\": 2, \"deletion_reason\": \"Guide bar warped and chain rail crushed during debris road clearing operations. Discarded and replaced with hardened alloy bar.\"}','127.0.0.1','BDES Seeder / System','2026-12-07 05:27:42'),(18,1,'App\\Models\\OperationalRequirement',11,'archived','OperationalRequirement [2-Stroke Mineral Oil (Legacy Spec)] archived. Reason: Standardized all field 2-stroke tools to synthetic JASO-FD low-smoke oil. Mineral specification retired to prevent spark plug fouling.','{\"id\": 11, \"unit\": \"Liters\", \"created_at\": \"2026-12-10T13:27:42.000000Z\", \"deleted_at\": \"2026-11-22T13:27:42.000000Z\", \"deleted_by\": 1, \"updated_at\": \"2026-12-10T13:27:42.000000Z\", \"description\": \"Mineral-based 2-stroke lubricant for older chainsaw models.\", \"using_assets\": [{\"id\": 3, \"code\": \"FE-001\", \"name\": \"Main Hall Fire Extinguisher A\", \"notes\": \"10 lbs ABC Dry Chemical\", \"status\": \"available\", \"type_id\": 1, \"location\": {\"id\": 1, \"name\": \"Main Barangay Hall Storage\"}, \"condition\": \"excellent\", \"created_at\": \"2026-12-10T13:27:41.000000Z\", \"deleted_at\": null, \"deleted_by\": null, \"retired_by\": null, \"updated_at\": \"2026-12-10T13:27:41.000000Z\", \"category_id\": 1, \"location_id\": 1, \"manufacturer\": \"Safety First Inc.\", \"purchase_date\": \"2023-01-15T00:00:00.000000Z\", \"salvage_notes\": \"Dry chemical fire extinguisher.\", \"salvage_value\": null, \"serial_number\": \"SN-FE-100234\", \"deletion_reason\": null, \"retirement_date\": null, \"warranty_expiry\": \"2025-01-15T00:00:00.000000Z\", \"acquisition_cost\": \"3500.00\", \"retirement_reason\": null, \"useful_life_years\": 5}, {\"id\": 4, \"code\": \"FE-002\", \"name\": \"Purok A Fire Extinguisher\", \"notes\": \"10 lbs ABC Dry Chemical\", \"status\": \"available\", \"type_id\": 1, \"location\": {\"id\": 2, \"name\": \"Purok A Fire Station\"}, \"condition\": \"good\", \"created_at\": \"2026-12-10T13:27:41.000000Z\", \"deleted_at\": null, \"deleted_by\": null, \"retired_by\": null, \"updated_at\": \"2026-12-10T13:27:41.000000Z\", \"category_id\": 1, \"location_id\": 2, \"manufacturer\": \"Safety First Inc.\", \"purchase_date\": \"2023-01-15T00:00:00.000000Z\", \"salvage_notes\": \"Statutory 10% residual value under COA circular.\", \"salvage_value\": null, \"serial_number\": \"SN-FE-100235\", \"deletion_reason\": null, \"retirement_date\": null, \"warranty_expiry\": \"2025-01-15T00:00:00.000000Z\", \"acquisition_cost\": \"5000.00\", \"retirement_reason\": null, \"useful_life_years\": 5}], \"asset_type_id\": 1, \"current_level\": \"0.00\", \"minimum_level\": \"2.00\", \"deletion_reason\": \"Standardized all field 2-stroke tools to synthetic JASO-FD low-smoke oil. Mineral specification retired to prevent spark plug fouling.\", \"maximum_capacity\": \"10.00\", \"requirement_type\": \"2-Stroke Mineral Oil (Legacy Spec)\"}','{\"deleted_at\": \"2026-11-22 13:27:42\", \"deleted_by\": 1, \"deletion_reason\": \"Standardized all field 2-stroke tools to synthetic JASO-FD low-smoke oil. Mineral specification retired to prevent spark plug fouling.\"}','127.0.0.1','BDES Seeder / System','2026-11-22 05:27:42'),(19,2,'App\\Models\\Maintenance',4,'archived','Maintenance [WO-ARC-001] archived. Reason: Duplicate work order entry created accidentally. Work was already scheduled and performed under WO-2026-004.','{\"id\": 4, \"cost\": \"0.00\", \"type\": \"repair\", \"notes\": \"Accidental duplicate work order logged during network reconnection timeout.\", \"status\": \"pending\", \"asset_id\": 1, \"created_at\": \"2026-12-10T13:27:42.000000Z\", \"deleted_at\": \"2026-12-02T13:27:42.000000Z\", \"deleted_by\": 2, \"technician\": \"Mang Kanor (In-house)\", \"updated_at\": \"2026-12-10T13:27:42.000000Z\", \"scheduled_date\": \"2026-11-28T00:00:00.000000Z\", \"deletion_reason\": \"Duplicate work order entry created accidentally. Work was already scheduled and performed under WO-2026-004.\", \"work_order_number\": \"WO-ARC-001\", \"estimated_duration\": \"1 day\"}','{\"deleted_at\": \"2026-12-02 13:27:42\", \"deleted_by\": 2, \"deletion_reason\": \"Duplicate work order entry created accidentally. Work was already scheduled and performed under WO-2026-004.\"}','127.0.0.1','BDES Seeder / System','2026-12-02 05:27:42'),(20,2,'App\\Models\\Maintenance',5,'archived','Maintenance [WO-ARC-002] archived. Reason: Service contract was terminated due to vendor delivery failure. Reassigned to authorized municipal service station.','{\"id\": 5, \"cost\": \"0.00\", \"type\": \"routine\", \"notes\": \"Quarterly contractor chassis inspection and tune-up.\", \"status\": \"scheduled\", \"asset_id\": 1, \"created_at\": \"2026-12-10T13:27:42.000000Z\", \"deleted_at\": \"2026-11-24T13:27:42.000000Z\", \"deleted_by\": 2, \"technician\": \"Delta Heavy Equipment Services\", \"updated_at\": \"2026-12-10T13:27:42.000000Z\", \"scheduled_date\": \"2026-11-20T00:00:00.000000Z\", \"deletion_reason\": \"Service contract was terminated due to vendor delivery failure. Reassigned to authorized municipal service station.\", \"work_order_number\": \"WO-ARC-002\", \"estimated_duration\": \"3 days\"}','{\"deleted_at\": \"2026-11-24 13:27:42\", \"deleted_by\": 2, \"deletion_reason\": \"Service contract was terminated due to vendor delivery failure. Reassigned to authorized municipal service station.\"}','127.0.0.1','BDES Seeder / System','2026-11-24 05:27:42'),(21,2,'App\\Models\\Inspection',4,'archived','Inspection [#4] archived. Reason: Informal volunteer draft inspection record superseded by official certified BFP inspection report #2026-081.','{\"id\": 4, \"result\": \"conditional_pass\", \"status\": \"completed\", \"asset_id\": 1, \"findings\": \"Preliminary visual observations note (Draft only - not certified).\", \"inspector\": \"Barangay Volunteer Tanod Sison\", \"created_at\": \"2026-12-10T13:27:42.000000Z\", \"deleted_at\": \"2026-11-28T13:27:42.000000Z\", \"deleted_by\": 2, \"updated_at\": \"2026-12-10T13:27:42.000000Z\", \"deletion_reason\": \"Informal volunteer draft inspection record superseded by official certified BFP inspection report #2026-081.\", \"inspection_date\": \"2026-11-25T00:00:00.000000Z\"}','{\"deleted_at\": \"2026-11-28 13:27:42\", \"deleted_by\": 2, \"deletion_reason\": \"Informal volunteer draft inspection record superseded by official certified BFP inspection report #2026-081.\"}','127.0.0.1','BDES Seeder / System','2026-11-28 05:27:42'),(22,1,'App\\Models\\MaintenanceSchedule',3,'archived','MaintenanceSchedule [Bi-weekly Battery Electrolyte Level Top-Up] archived. Reason: Flooded lead-acid batteries replaced with sealed maintenance-free AGM battery units. Manual distilled water top-up schedule is obsolete.','{\"id\": 3, \"asset_id\": 1, \"asset_type\": \"Generator\", \"created_at\": \"2026-12-10T13:27:42.000000Z\", \"deleted_at\": \"2026-11-18T13:27:42.000000Z\", \"deleted_by\": 1, \"updated_at\": \"2026-12-10T13:27:42.000000Z\", \"interval_days\": 30, \"interval_type\": \"Monthly\", \"next_due_date\": \"2026-11-30T00:00:00.000000Z\", \"deletion_reason\": \"Flooded lead-acid batteries replaced with sealed maintenance-free AGM battery units. Manual distilled water top-up schedule is obsolete.\", \"maintenance_task\": \"Bi-weekly Battery Electrolyte Level Top-Up\", \"last_maintenance_date\": \"2026-10-31T00:00:00.000000Z\"}','{\"deleted_at\": \"2026-11-18 13:27:42\", \"deleted_by\": 1, \"deletion_reason\": \"Flooded lead-acid batteries replaced with sealed maintenance-free AGM battery units. Manual distilled water top-up schedule is obsolete.\"}','127.0.0.1','BDES Seeder / System','2026-11-18 05:27:42'),(23,1,'App\\Models\\Deployment',9,'archived','Deployment [#9] archived. Reason: Drill canceled by Municipal Disaster Office due to heavy thunderstorm alert; staging deployment never dispatched.','{\"id\": 9, \"status\": \"returned\", \"purpose\": \"Barangay-wide simulated flood evacuation staging exercise.\", \"asset_id\": 1, \"created_at\": \"2026-12-10T13:27:42.000000Z\", \"deleted_at\": \"2026-12-01T13:27:42.000000Z\", \"deleted_by\": 1, \"updated_at\": \"2026-12-10T13:27:42.000000Z\", \"destination\": \"Sitio Riverside Outpost (Simulated Drill)\", \"assigned_team\": \"Bravo Water Rescue Unit\", \"borrower_type\": \"personnel\", \"deletion_reason\": \"Drill canceled by Municipal Disaster Office due to heavy thunderstorm alert; staging deployment never dispatched.\", \"deployment_date\": \"2026-11-29T00:00:00.000000Z\", \"responsible_person\": \"Team Leader Alonzo\", \"expected_return_date\": \"2026-11-30T00:00:00.000000Z\"}','{\"deleted_at\": \"2026-12-01 13:27:42\", \"deleted_by\": 1, \"deletion_reason\": \"Drill canceled by Municipal Disaster Office due to heavy thunderstorm alert; staging deployment never dispatched.\"}','127.0.0.1','BDES Seeder / System','2026-12-01 05:27:42'),(24,2,'App\\Models\\ReportedAsset',10,'archived','ReportedAsset [#10] archived. Reason: Item was located in Patrol Multicab secondary storage drawer. False loss incident report officially withdrawn.','{\"id\": 10, \"action\": \"Found in secondary vehicle tool compartment; report closed.\", \"status\": \"Done\", \"asset_id\": 1, \"location\": \"Main Storage Tool Rack C\", \"asset_name\": \"INFINIX SMART 7\", \"created_at\": \"2026-12-10T13:27:42.000000Z\", \"deleted_at\": \"2026-12-06T13:27:42.000000Z\", \"deleted_by\": 2, \"updated_at\": \"2026-12-10T13:27:42.000000Z\", \"description\": \"Reported missing 17mm socket wrench and ratchet from field tool bag.\", \"reported_by\": 2, \"reported_date\": \"2026-12-03T00:00:00.000000Z\", \"reported_type\": \"Missing\", \"asset_category\": \"Communication\", \"deletion_reason\": \"Item was located in Patrol Multicab secondary storage drawer. False loss incident report officially withdrawn.\"}','{\"deleted_at\": \"2026-12-06 13:27:42\", \"deleted_by\": 2, \"deletion_reason\": \"Item was located in Patrol Multicab secondary storage drawer. False loss incident report officially withdrawn.\"}','127.0.0.1','BDES Seeder / System','2026-12-06 05:27:42'),(25,1,'App\\Models\\Location',6,'archived','Location [Purok 7 Covered Court Staging Post (Temporary)] archived. Reason: Temporary emergency relief distribution outpost deactivated and closed following the completion of recovery operations. Equipment consolidated into Main Depot.','{\"id\": 6, \"name\": \"Purok 7 Covered Court Staging Post (Temporary)\", \"type\": \"field\", \"address\": \"Purok 7 Riverside Covered Court\", \"created_at\": \"2026-12-10T13:27:42.000000Z\", \"deleted_at\": \"2026-11-12T13:27:42.000000Z\", \"deleted_by\": 1, \"updated_at\": \"2026-12-10T13:27:42.000000Z\", \"deletion_reason\": \"Temporary emergency relief distribution outpost deactivated and closed following the completion of recovery operations. Equipment consolidated into Main Depot.\", \"storage_capacity\": 25}','{\"deleted_at\": \"2026-11-12 13:27:42\", \"deleted_by\": 1, \"deletion_reason\": \"Temporary emergency relief distribution outpost deactivated and closed following the completion of recovery operations. Equipment consolidated into Main Depot.\"}','127.0.0.1','BDES Seeder / System','2026-11-12 05:27:42'),(26,1,'App\\Models\\AssetType',17,'archived','AssetType [Legacy Analog VHF Two-Way Radio (Obsolete)] archived. Reason: Phased out analog radio category in compliance with national migration mandate to digital DMR Tier II encrypted channels.','{\"id\": 17, \"name\": \"Legacy Analog VHF Two-Way Radio (Obsolete)\", \"borrowable\": true, \"created_at\": \"2026-12-10T13:27:42.000000Z\", \"deleted_at\": \"2026-11-05T13:27:42.000000Z\", \"deleted_by\": 1, \"serialized\": true, \"updated_at\": \"2026-12-10T13:27:42.000000Z\", \"category_id\": 1, \"deletion_reason\": \"Phased out analog radio category in compliance with national migration mandate to digital DMR Tier II encrypted channels.\"}','{\"deleted_at\": \"2026-11-05 13:27:42\", \"deleted_by\": 1, \"deletion_reason\": \"Phased out analog radio category in compliance with national migration mandate to digital DMR Tier II encrypted channels.\"}','127.0.0.1','BDES Seeder / System','2026-11-05 05:27:42'),(27,1,'App\\Models\\User',4,'archived','User [09171000099] archived. Reason: 3-month emergency volunteer internship contract concluded. User account deactivated and archived per security protocol.','{\"id\": 4, \"name\": \"Intern Trainee Carlo Mendoza\", \"role\": \"viewer\", \"email\": \"cmendoza_trainee@bdes.gov\", \"username\": \"09171000099\", \"is_active\": false, \"last_name\": \"Mendoza\", \"created_at\": \"2026-12-10T13:27:42.000000Z\", \"deleted_at\": \"2026-10-26T13:27:42.000000Z\", \"deleted_by\": 1, \"first_name\": \"Carlo\", \"updated_at\": \"2026-12-10T13:27:42.000000Z\", \"phone_number\": \"+639171000099\", \"deletion_reason\": \"3-month emergency volunteer internship contract concluded. User account deactivated and archived per security protocol.\", \"email_verified_at\": \"2026-09-11T13:27:42.000000Z\", \"must_change_password\": false}','{\"deleted_at\": \"2026-10-26 13:27:42\", \"deleted_by\": 1, \"deletion_reason\": \"3-month emergency volunteer internship contract concluded. User account deactivated and archived per security protocol.\"}','127.0.0.1','BDES Seeder / System','2026-10-26 05:27:42'),(28,2,'App\\Models\\Asset',13,'updated','Inspected all 4 chainsaws (2 large, 2 small) and topped up 2-stroke fuel premix and bar oil.','{\"condition\": \"good\"}','{\"notes\": \"2 large and 2 small chainsaws ready for storm clearing.\", \"condition\": \"good\"}','127.0.0.1','BDES-Workstation/Chrome','2026-12-03 05:28:42'),(29,1,'App\\Models\\Attachment',24,'archived','Attachment [Rick] archived. Reason: Archived via system management interface.','{\"id\": 24, \"code\": null, \"name\": \"Rick\", \"type\": \"Component\", \"asset_id\": 1, \"quantity\": 14, \"condition\": \"good\", \"unit_cost\": \"450.00\", \"created_at\": \"2026-12-10T13:27:41.000000Z\", \"deleted_at\": null, \"deleted_by\": 1, \"updated_at\": \"2026-12-10T18:19:59.000000Z\", \"asset_type_id\": null, \"deletion_reason\": \"Archived via system management interface.\"}','{\"deleted_at\": \"2026-12-10T18:19:59.922772Z\", \"deleted_by\": 1, \"deletion_reason\": \"Archived via system management interface.\"}','127.0.0.1','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','2026-12-10 10:19:59'),(30,5,'App\\Models\\Asset',1,'status_changed','Asset returned from deployment to [Purok mabolo]. Post-operation condition: [good]. Returned to: Main Barangay Hall Storage','{\"status\": \"deployed\"}','{\"status\": \"available\", \"condition\": \"good\"}','127.0.0.1','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','2026-12-10 14:11:44'),(31,5,'App\\Models\\AssetReturn',9,'created','Return custody verified for deployment #1. Condition: good.',NULL,'{\"id\": 9, \"status\": \"received\", \"asset_id\": 1, \"condition\": \"good\", \"created_at\": \"2026-12-10T22:11:44.000000Z\", \"updated_at\": \"2026-12-10T22:11:44.000000Z\", \"received_by\": \"5\", \"return_date\": \"2026-12-10T00:00:00.000000Z\", \"returned_by\": \"Sir bryan\", \"damage_notes\": null, \"deployment_id\": 1, \"actual_location\": \"Main Barangay Hall Storage\", \"missing_accessories\": null}','127.0.0.1','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','2026-12-10 14:11:44');
/*!40000 ALTER TABLE `audit_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cache`
--

DROP TABLE IF EXISTS `cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cache`
--

LOCK TABLES `cache` WRITE;
/*!40000 ALTER TABLE `cache` DISABLE KEYS */;
INSERT INTO `cache` VALUES ('bdes-cache-ac3478d69a3c81fa62e60f5c3696165a4e5e6ac4','i:2;',1796935745),('bdes-cache-ac3478d69a3c81fa62e60f5c3696165a4e5e6ac4:timer','i:1796935745;',1796935745),('bdes-cache-bdes_read_notifs_user_1','a:34:{i:0;s:7:\"maint-3\";i:1;s:7:\"maint-1\";i:2;s:8:\"deploy-4\";i:3;s:9:\"deploy-12\";i:4;s:8:\"deploy-3\";i:5;s:9:\"deploy-11\";i:6;s:12:\"asset-new-18\";i:7;s:12:\"asset-new-17\";i:8;s:12:\"asset-new-16\";i:9;s:12:\"asset-new-15\";i:10;s:12:\"asset-new-14\";i:11;s:12:\"asset-new-13\";i:12;s:12:\"asset-new-12\";i:13;s:12:\"asset-new-11\";i:14;s:12:\"asset-new-10\";i:15;s:11:\"asset-new-9\";i:16;s:11:\"asset-new-8\";i:17;s:11:\"asset-new-7\";i:18;s:11:\"asset-new-6\";i:19;s:11:\"asset-new-5\";i:20;s:11:\"asset-new-4\";i:21;s:11:\"asset-new-3\";i:22;s:8:\"deploy-2\";i:23;s:9:\"deploy-10\";i:24;s:8:\"report-6\";i:25;s:8:\"report-9\";i:26;s:9:\"report-15\";i:27;s:9:\"report-18\";i:28;s:8:\"deploy-1\";i:29;s:11:\"asset-new-2\";i:30;s:11:\"asset-new-1\";i:31;s:7:\"sched-1\";i:32;s:7:\"sched-2\";i:33;s:7:\"sched-4\";}',1802097753),('bdes-cache-maintenance@bdes.gov|127.0.0.1','i:2;',1796941115),('bdes-cache-maintenance@bdes.gov|127.0.0.1:timer','i:1796941115;',1796941115);
/*!40000 ALTER TABLE `cache` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cache_locks`
--

DROP TABLE IF EXISTS `cache_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `owner` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` bigint NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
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
-- Table structure for table `deployments`
--

DROP TABLE IF EXISTS `deployments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `deployments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `asset_id` bigint unsigned NOT NULL,
  `destination` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `assigned_team` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `borrower_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'personnel',
  `borrower_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `borrower_contact` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `borrower_address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `borrower_id_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `borrower_id_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `responsible_person` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `deployment_date` date NOT NULL,
  `expected_return_date` date DEFAULT NULL,
  `purpose` text COLLATE utf8mb4_unicode_ci,
  `condition_before` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('active','pending_return','returned') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deletion_reason` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `deployments_asset_id_index` (`asset_id`),
  KEY `deployments_status_index` (`status`),
  KEY `deployments_deployment_date_index` (`deployment_date`),
  KEY `deployments_approved_by_foreign` (`approved_by`),
  KEY `deployments_deleted_by_index` (`deleted_by`),
  CONSTRAINT `deployments_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `deployments_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `deployments`
--

LOCK TABLES `deployments` WRITE;
/*!40000 ALTER TABLE `deployments` DISABLE KEYS */;
INSERT INTO `deployments` VALUES (1,1,'Purok mabolo','Alpha team','personnel',NULL,NULL,NULL,'Barangay ID',NULL,'Sir bryan','2026-12-06','2026-12-07',NULL,'good','returned','2026-12-06 00:55:44','2026-12-10 14:11:44',1,NULL,NULL,NULL),(2,1,'Purok 2 Commercial Zone','Alpha Fire Suppression Crew','personnel',NULL,NULL,NULL,NULL,NULL,'Fire Marshall Garcia','2026-12-10','2026-12-10','Fire Truck – Tanker (with 7x 1½-inch hoses, 3x 2½-inch hoses, 2½-inch hose peed, and truck tool kit) on fire safety standby.',NULL,'active','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL,NULL),(3,13,'Zone 3 Highway & Riverside Road','Bravo Clearing & Rescue Team','personnel',NULL,NULL,NULL,NULL,NULL,'Team Leader Ramos','2026-12-09','2026-12-11','Chainsaws (2 large, 2 small) deployed for clearing fallen trees blocking emergency access road.',NULL,'active','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL,NULL),(4,15,'Purok 4 Community Canal & Plaza','Barangay Clean-Up & Clearing Brigade','resident','Maria Teresa Santos','09171234567','House #42, Purok 4, Riverside Street','PhilSys National ID','9876-5432-1098-7654','Maria Teresa Santos','2026-12-09','2026-12-12','14 Ricks (rakes) and Machetes (Sundang) deployed for post-storm debris and drainage clearing.',NULL,'active','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL,NULL),(5,1,'Purok B Residential Fire Incident','Alpha Fire Suppression Crew','personnel',NULL,NULL,NULL,NULL,NULL,'Fire Marshall Garcia','2026-12-04','2026-12-05','Deployed 1½-inch fire hose line for interior fire attack at Purok B.',NULL,'returned','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL,NULL),(6,1,'Zone 2 Warehouse Fire Hydrant Relay','Rapid Intervention Fire Unit','personnel',NULL,NULL,NULL,NULL,NULL,'Kagawad Fernandez','2026-12-06','2026-12-07','High-volume water supply relay from municipal hydrant to Tanker.',NULL,'returned','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL,NULL),(7,2,'Purok C Narrow Alley Residential Area','Rapid Intervention Fire Unit','personnel',NULL,NULL,NULL,NULL,NULL,'Kagawad Fernandez','2026-11-30','2026-12-01','Fire Truck – Penetrator (with 6x 1½-inch hoses and 2x 2½-inch hoses) dispatched for grass fire containment.',NULL,'returned','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL,NULL),(8,12,'Purok 1 Riverbank Sector','Search & Rescue Volunteers','resident','Juan Carlos Dela Cruz','09289876543','Block 2 Lot 15, Villa San Roque','Driver\'s License','N02-18-987654','Juan Carlos Dela Cruz','2026-12-05','2026-12-07','4 Ropes (Pisi) and Machetes (Sundang) used for riverbank stabilization and rescue drill.',NULL,'returned','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL,NULL),(9,1,'Sitio Riverside Outpost (Simulated Drill)','Bravo Water Rescue Unit','personnel',NULL,NULL,NULL,NULL,NULL,'Team Leader Alonzo','2026-11-29','2026-11-30','Barangay-wide simulated flood evacuation staging exercise.',NULL,'returned','2026-12-10 05:27:42','2026-12-10 05:28:42',NULL,'2026-12-01 05:28:42',1,'Drill canceled by Municipal Disaster Office due to heavy thunderstorm alert; staging deployment never dispatched.'),(10,1,'Purok 2 Commercial Zone','Alpha Fire Suppression Crew','personnel',NULL,NULL,NULL,NULL,NULL,'Fire Marshall Garcia','2026-12-10','2026-12-10','Fire Truck – Tanker (with 7x 1½-inch hoses, 3x 2½-inch hoses, 2½-inch hose peed, and truck tool kit) on fire safety standby.',NULL,'active','2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL,NULL),(11,13,'Zone 3 Highway & Riverside Road','Bravo Clearing & Rescue Team','personnel',NULL,NULL,NULL,NULL,NULL,'Team Leader Ramos','2026-12-09','2026-12-11','Chainsaws (2 large, 2 small) deployed for clearing fallen trees blocking emergency access road.',NULL,'active','2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL,NULL),(12,15,'Purok 4 Community Canal & Plaza','Barangay Clean-Up & Clearing Brigade','resident','Maria Teresa Santos','09171234567','House #42, Purok 4, Riverside Street','PhilSys National ID','9876-5432-1098-7654','Maria Teresa Santos','2026-12-09','2026-12-12','14 Ricks (rakes) and Machetes (Sundang) deployed for post-storm debris and drainage clearing.',NULL,'active','2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL,NULL),(13,1,'Purok B Residential Fire Incident','Alpha Fire Suppression Crew','personnel',NULL,NULL,NULL,NULL,NULL,'Fire Marshall Garcia','2026-12-04','2026-12-05','Deployed 1½-inch fire hose line for interior fire attack at Purok B.',NULL,'returned','2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL,NULL),(14,1,'Zone 2 Warehouse Fire Hydrant Relay','Rapid Intervention Fire Unit','personnel',NULL,NULL,NULL,NULL,NULL,'Kagawad Fernandez','2026-12-06','2026-12-07','High-volume water supply relay from municipal hydrant to Tanker.',NULL,'returned','2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL,NULL),(15,2,'Purok C Narrow Alley Residential Area','Rapid Intervention Fire Unit','personnel',NULL,NULL,NULL,NULL,NULL,'Kagawad Fernandez','2026-11-30','2026-12-01','Fire Truck – Penetrator (with 6x 1½-inch hoses and 2x 2½-inch hoses) dispatched for grass fire containment.',NULL,'returned','2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL,NULL),(16,12,'Purok 1 Riverbank Sector','Search & Rescue Volunteers','resident','Juan Carlos Dela Cruz','09289876543','Block 2 Lot 15, Villa San Roque','Driver\'s License','N02-18-987654','Juan Carlos Dela Cruz','2026-12-05','2026-12-07','4 Ropes (Pisi) and Machetes (Sundang) used for riverbank stabilization and rescue drill.',NULL,'returned','2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `deployments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `failed_jobs`
--

DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `connection` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`),
  KEY `failed_jobs_connection_queue_failed_at_index` (`connection`,`queue`,`failed_at`)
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
-- Table structure for table `incident_reports`
--

DROP TABLE IF EXISTS `incident_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `incident_reports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `asset_id` bigint unsigned DEFAULT NULL,
  `type` enum('loss','damage','theft','misuse','expiration') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `severity` enum('critical','high','medium','low') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'medium',
  `reported_by` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `status` enum('open','investigating','resolved','closed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `incident_reports_asset_id_foreign` (`asset_id`),
  CONSTRAINT `incident_reports_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `incident_reports`
--

LOCK TABLES `incident_reports` WRITE;
/*!40000 ALTER TABLE `incident_reports` DISABLE KEYS */;
/*!40000 ALTER TABLE `incident_reports` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inspections`
--

DROP TABLE IF EXISTS `inspections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inspections` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `asset_id` bigint unsigned NOT NULL,
  `inspector` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `inspection_date` date NOT NULL,
  `result` enum('passed','failed','conditional_pass') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'passed',
  `findings` text COLLATE utf8mb4_unicode_ci,
  `next_due_date` date DEFAULT NULL,
  `status` enum('scheduled','completed','overdue') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'scheduled',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deletion_reason` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `inspections_asset_id_foreign` (`asset_id`),
  KEY `inspections_deleted_by_index` (`deleted_by`),
  CONSTRAINT `inspections_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inspections`
--

LOCK TABLES `inspections` WRITE;
/*!40000 ALTER TABLE `inspections` DISABLE KEYS */;
INSERT INTO `inspections` VALUES (1,1,'Inventory Officer','2026-12-03','passed','Routine physical and operational inspection passed for INFINIX SMART 7 (COM-001).','2027-03-06','completed','2026-12-06 01:43:58','2026-12-06 01:43:58',NULL,NULL,NULL),(2,13,'Chief Rescuer Reyes','2026-12-03','passed','All 4 chainsaws (2 large, 2 small) started on first pull; chain brake and oiler functioning properly.','2027-02-10','completed','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(3,12,'Chief Rescuer Reyes','2026-11-30','failed','4 Ropes (Pisi) inspected; 3 coils in top condition, 1 coil has minor surface wear near end knot—monitor during heavy hauling.','2027-03-10','completed','2026-12-10 05:27:41','2026-12-10 12:17:06',NULL,NULL,NULL),(4,1,'Barangay Volunteer Tanod Sison','2026-11-25','failed','Preliminary visual observations note (Draft only - not certified).',NULL,'completed','2026-12-10 05:27:42','2026-12-10 12:17:06','2026-11-28 05:28:42',2,'Informal volunteer draft inspection record superseded by official certified BFP inspection report #2026-081.'),(5,13,'Chief Rescuer Reyes','2026-12-03','passed','All 4 chainsaws (2 large, 2 small) started on first pull; chain brake and oiler functioning properly.','2027-02-10','completed','2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(6,12,'Chief Rescuer Reyes','2026-11-30','failed','4 Ropes (Pisi) inspected; 3 coils in top condition, 1 coil has minor surface wear near end knot—monitor during heavy hauling.','2027-03-10','completed','2026-12-10 05:28:41','2026-12-10 12:17:06',NULL,NULL,NULL);
/*!40000 ALTER TABLE `inspections` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `job_batches`
--

DROP TABLE IF EXISTS `job_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `job_batches` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` mediumtext COLLATE utf8mb4_unicode_ci,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL,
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
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempts` smallint unsigned NOT NULL,
  `reserved_at` int unsigned DEFAULT NULL,
  `available_at` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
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
-- Table structure for table `locations`
--

DROP TABLE IF EXISTS `locations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `locations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `storage_capacity` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deletion_reason` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `locations_deleted_by_index` (`deleted_by`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `locations`
--

LOCK TABLES `locations` WRITE;
/*!40000 ALTER TABLE `locations` DISABLE KEYS */;
INSERT INTO `locations` VALUES (1,'Main Barangay Hall Storage','headquarters','Barangay Hall Complex, Main Street',1000,'2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(2,'Purok A Fire Station','outpost','Zone 1, Purok A',500,'2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(3,'Medical Response Center','clinic','Barangay Health Center',300,'2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(4,'Evacuation Center Warehouse','warehouse','Gymnasium Complex',2000,'2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(5,'River Patrol Outpost','outpost','Riverside Area',100,'2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(6,'Purok 7 Covered Court Staging Post (Temporary)','field','Purok 7 Riverside Covered Court',25,'2026-12-10 05:27:42','2026-12-10 05:28:42','2026-11-12 05:28:42',1,'Temporary emergency relief distribution outpost deactivated and closed following the completion of recovery operations. Equipment consolidated into Main Depot.');
/*!40000 ALTER TABLE `locations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `maintenance_parts`
--

DROP TABLE IF EXISTS `maintenance_parts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenance_parts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `maintenance_id` bigint unsigned NOT NULL,
  `inventory_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `inventory_id` bigint unsigned DEFAULT NULL,
  `part_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `quantity` int NOT NULL DEFAULT '1',
  `unit` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pcs',
  `unit_cost` decimal(10,2) NOT NULL DEFAULT '0.00',
  `total_cost` decimal(10,2) NOT NULL DEFAULT '0.00',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `maintenance_parts_maintenance_id_foreign` (`maintenance_id`),
  CONSTRAINT `maintenance_parts_maintenance_id_foreign` FOREIGN KEY (`maintenance_id`) REFERENCES `maintenances` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `maintenance_parts`
--

LOCK TABLES `maintenance_parts` WRITE;
/*!40000 ALTER TABLE `maintenance_parts` DISABLE KEYS */;
/*!40000 ALTER TABLE `maintenance_parts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `maintenance_schedules`
--

DROP TABLE IF EXISTS `maintenance_schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenance_schedules` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `asset_id` bigint unsigned NOT NULL,
  `asset_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `maintenance_task` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `interval_type` enum('Monthly','Quarterly','Yearly') COLLATE utf8mb4_unicode_ci NOT NULL,
  `interval_days` int NOT NULL,
  `last_maintenance_date` date NOT NULL,
  `next_due_date` date NOT NULL,
  `status` enum('Monitoring Only','Maintenance Due','Overdue') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Monitoring Only',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deletion_reason` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `maintenance_schedules_asset_id_index` (`asset_id`),
  KEY `maintenance_schedules_status_index` (`status`),
  KEY `maintenance_schedules_interval_type_index` (`interval_type`),
  KEY `maintenance_schedules_next_due_date_index` (`next_due_date`),
  KEY `maintenance_schedules_deleted_by_index` (`deleted_by`),
  CONSTRAINT `maintenance_schedules_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `maintenance_schedules`
--

LOCK TABLES `maintenance_schedules` WRITE;
/*!40000 ALTER TABLE `maintenance_schedules` DISABLE KEYS */;
INSERT INTO `maintenance_schedules` VALUES (1,1,'Communication','Quarterly Routine Checkup (INFINIX SMART 7)','Quarterly',90,'2026-09-05','2026-12-04','Overdue','2026-12-06 01:43:58','2026-12-10 17:29:06',NULL,NULL,NULL),(2,13,'Chainsaw','Chain Sharpening & Carburetor Tune-Up (2 Large, 2 Small)','Quarterly',90,'2026-09-06','2026-12-05','Maintenance Due','2026-12-10 05:27:41','2026-12-10 05:31:49',NULL,NULL,NULL),(3,1,'Generator','Bi-weekly Battery Electrolyte Level Top-Up','Monthly',30,'2026-10-31','2026-11-30','Monitoring Only','2026-12-10 05:27:42','2026-12-10 05:28:42','2026-11-18 05:28:42',1,'Flooded lead-acid batteries replaced with sealed maintenance-free AGM battery units. Manual distilled water top-up schedule is obsolete.'),(4,13,'Chainsaw','Chain Sharpening & Carburetor Tune-Up (2 Large, 2 Small)','Quarterly',90,'2026-09-06','2026-12-05','Maintenance Due','2026-12-10 05:28:41','2026-12-10 05:31:49',NULL,NULL,NULL);
/*!40000 ALTER TABLE `maintenance_schedules` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `maintenance_user`
--

DROP TABLE IF EXISTS `maintenance_user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenance_user` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `maintenance_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `maintenance_user_maintenance_id_user_id_unique` (`maintenance_id`,`user_id`),
  KEY `maintenance_user_user_id_foreign` (`user_id`),
  CONSTRAINT `maintenance_user_maintenance_id_foreign` FOREIGN KEY (`maintenance_id`) REFERENCES `maintenances` (`id`) ON DELETE CASCADE,
  CONSTRAINT `maintenance_user_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `maintenance_user`
--

LOCK TABLES `maintenance_user` WRITE;
/*!40000 ALTER TABLE `maintenance_user` DISABLE KEYS */;
/*!40000 ALTER TABLE `maintenance_user` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `maintenances`
--

DROP TABLE IF EXISTS `maintenances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenances` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `work_order_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `asset_id` bigint unsigned NOT NULL,
  `inspection_id` bigint unsigned DEFAULT NULL,
  `type` enum('routine','preventive','repair','inspection') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'routine',
  `priority` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'medium',
  `technician` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `scheduled_date` date DEFAULT NULL,
  `started_at` timestamp NULL DEFAULT NULL,
  `estimated_duration` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cost` decimal(10,2) DEFAULT NULL,
  `parts_used` text COLLATE utf8mb4_unicode_ci,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `completed_at` timestamp NULL DEFAULT NULL,
  `final_condition` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `verified_by` bigint unsigned DEFAULT NULL,
  `verification_notes` text COLLATE utf8mb4_unicode_ci,
  `status` enum('scheduled','in_progress','completed','pending') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'scheduled',
  `confirmed_at` timestamp NULL DEFAULT NULL,
  `confirmed_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `assigned_to` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deletion_reason` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  UNIQUE KEY `maintenances_work_order_number_unique` (`work_order_number`),
  KEY `maintenances_asset_id_index` (`asset_id`),
  KEY `maintenances_assigned_to_foreign` (`assigned_to`),
  KEY `maintenances_confirmed_by_foreign` (`confirmed_by`),
  KEY `maintenances_inspection_id_foreign` (`inspection_id`),
  KEY `maintenances_verified_by_foreign` (`verified_by`),
  KEY `maintenances_deleted_by_index` (`deleted_by`),
  CONSTRAINT `maintenances_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `maintenances_assigned_to_foreign` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `maintenances_confirmed_by_foreign` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `maintenances_inspection_id_foreign` FOREIGN KEY (`inspection_id`) REFERENCES `inspections` (`id`) ON DELETE SET NULL,
  CONSTRAINT `maintenances_verified_by_foreign` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `maintenances`
--

LOCK TABLES `maintenances` WRITE;
/*!40000 ALTER TABLE `maintenances` DISABLE KEYS */;
INSERT INTO `maintenances` VALUES (1,'WO-2026-001',1,NULL,'preventive','medium','Barangay Equipment Maintenance Unit','2026-12-13',NULL,'1 day',NULL,NULL,'Scheduled preventive checkup and diagnostics for INFINIX SMART 7 (COM-001).',NULL,NULL,NULL,NULL,'scheduled',NULL,NULL,'2026-12-06 01:43:58','2026-12-06 01:43:58',2,NULL,NULL,NULL),(2,'WO-2026-002',1,NULL,'routine','low','Barangay Equipment Maintenance Unit','2026-11-26',NULL,'1 day',500.00,NULL,'Completed routine maintenance and system check for INFINIX SMART 7 (COM-001).','2026-11-27 02:04:32','good',1,NULL,'completed','2026-11-26 02:04:32',1,'2026-12-06 02:04:32','2026-12-06 02:04:32',2,NULL,NULL,NULL),(3,'WO-2026-003',13,NULL,'routine','medium','Mang Kanor (In-house Mechanic)','2026-12-15',NULL,'1 day',NULL,NULL,'Chainsaws (2 large, 2 small): Guide bar dressing, chain sharpening, spark plug check, and air filter cleaning.',NULL,NULL,NULL,NULL,'scheduled',NULL,NULL,'2026-12-10 05:27:41','2026-12-10 05:28:41',2,NULL,NULL,NULL),(4,'WO-ARC-001',1,NULL,'repair','medium','Mang Kanor (In-house)','2026-11-28',NULL,'1 day',0.00,NULL,'Accidental duplicate work order logged during network reconnection timeout.',NULL,NULL,NULL,NULL,'pending',NULL,NULL,'2026-12-10 05:27:42','2026-12-10 05:28:42',NULL,'2026-12-02 05:28:42',2,'Duplicate work order entry created accidentally. Work was already scheduled and performed under WO-2026-004.'),(5,'WO-ARC-002',1,NULL,'routine','medium','Delta Heavy Equipment Services','2026-11-20',NULL,'3 days',0.00,NULL,'Quarterly contractor chassis inspection and tune-up.',NULL,NULL,NULL,NULL,'scheduled',NULL,NULL,'2026-12-10 05:27:42','2026-12-10 05:28:42',NULL,'2026-11-24 05:28:42',2,'Service contract was terminated due to vendor delivery failure. Reassigned to authorized municipal service station.');
/*!40000 ALTER TABLE `maintenances` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `migrations`
--

DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=46 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `migrations`
--

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'0001_01_01_000000_create_users_table',1),(2,'0001_01_01_000001_create_cache_table',1),(3,'0001_01_01_000002_create_jobs_table',1),(4,'2024_07_13_120001_create_asset_categories_table',1),(5,'2024_07_13_120002_create_asset_types_table',1),(6,'2024_07_13_120003_create_locations_table',1),(7,'2024_07_13_120004_create_suppliers_table',1),(8,'2024_07_13_120005_create_assets_table',1),(9,'2024_07_13_120006_create_accessories_table',1),(10,'2024_07_13_120007_create_attachments_table',1),(11,'2024_07_13_120008_create_deployments_table',1),(12,'2024_07_13_120009_create_returns_table',1),(13,'2024_07_13_120010_create_maintenances_table',1),(14,'2024_07_13_120011_create_inspections_table',1),(15,'2024_07_13_120012_create_incident_reports_table',1),(16,'2024_07_13_120013_create_operational_requirements_table',1),(17,'2026_07_15_000001_add_role_to_users_table',1),(18,'2026_07_24_154711_update_users_table_for_role_expansion',1),(19,'2026_07_24_155329_add_soft_deletes_to_asset_categories_table',1),(20,'2026_07_24_155404_add_rule_flags_to_asset_types_table',1),(21,'2026_07_24_155614_replace_operational_requirements_schema',1),(22,'2026_07_25_000000_add_deployment_date_index_to_deployments_table',1),(23,'2026_08_18_000001_create_asset_needs_table',1),(24,'2026_08_18_000002_create_maintenance_schedules_table',1),(25,'2026_08_22_000001_create_asset_accessories_table',1),(26,'2026_08_28_000001_create_reported_assets_table',1),(27,'2026_08_28_000002_create_reported_asset_status_histories_table',1),(28,'2026_09_11_000001_add_deployment_id_to_returns_table',1),(29,'2026_09_19_000001_add_lifecycle_and_retirement_to_assets_table',1),(30,'2026_09_19_000002_create_audit_logs_table',1),(31,'2026_09_19_000003_create_asset_documents_table',1),(32,'2026_09_19_000004_enhance_operations_and_maintenance_tables',1),(33,'2026_09_21_000001_add_financial_fields_to_assets_table',1),(34,'2026_10_18_000001_create_receipts_table',1),(35,'2026_10_19_000001_add_name_parts_and_soft_deletes_to_users_table',1),(36,'2026_10_19_000002_add_unit_cost_to_attachments_table',1),(37,'2026_10_19_000003_create_operational_requirement_restocks_table',1),(38,'2026_10_19_000004_add_resident_borrower_fields_to_deployments_table',1),(39,'2026_10_19_000005_make_asset_type_id_nullable_on_operational_requirements_table',1),(40,'2026_11_03_000001_add_confirmation_and_multiple_personnel_assignments',1),(41,'2026_11_03_000002_enhance_maintenance_module_parts_and_verification',1),(42,'2026_11_03_000003_add_soft_deletes_and_archive_metadata',1),(43,'2026_11_10_000001_add_phone_otp_and_first_login_fields_to_users_table',1),(44,'2026_12_06_000001_add_code_to_attachments_table',2),(45,'2026_12_11_000001_drop_unique_code_on_attachments_table',3);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `operational_requirement_restocks`
--

DROP TABLE IF EXISTS `operational_requirement_restocks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `operational_requirement_restocks` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `operational_requirement_id` bigint unsigned NOT NULL,
  `quantity` decimal(10,2) NOT NULL,
  `unit_cost` decimal(12,2) NOT NULL DEFAULT '0.00',
  `total_cost` decimal(14,2) NOT NULL DEFAULT '0.00',
  `restocked_at` date DEFAULT NULL,
  `supplier` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `recorded_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `orr_op_requirement_id_foreign` (`operational_requirement_id`),
  KEY `operational_requirement_restocks_recorded_by_foreign` (`recorded_by`),
  CONSTRAINT `operational_requirement_restocks_recorded_by_foreign` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `orr_op_requirement_id_foreign` FOREIGN KEY (`operational_requirement_id`) REFERENCES `operational_requirements` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `operational_requirement_restocks`
--

LOCK TABLES `operational_requirement_restocks` WRITE;
/*!40000 ALTER TABLE `operational_requirement_restocks` DISABLE KEYS */;
INSERT INTO `operational_requirement_restocks` VALUES (1,2,120.00,62.50,7500.00,'2026-11-22','Petron Barangay Station','Bulk diesel replenishment for Fire Truck Tanker and Penetrator reserve.',2,'2026-12-10 05:27:41','2026-12-10 05:27:41'),(2,3,25.00,380.00,9500.00,'2026-11-15','Metro Fire Safety & Suppression Corp.','Initial AFFF 3% foam concentrate delivery.',2,'2026-12-10 05:27:41','2026-12-10 05:27:41'),(3,4,16.00,310.00,4960.00,'2026-11-26','Caltex Lubricants Depot','Engine and PTO pump 15W-40 lubricant replenishment.',2,'2026-12-10 05:27:41','2026-12-10 05:27:41'),(4,5,14.00,95.00,1330.00,'2026-11-30','Shell Rescue Fuel Hub','50:1 synthetic 2-stroke fuel premix for chainsaw operations.',2,'2026-12-10 05:27:41','2026-12-10 05:27:41'),(5,6,6.00,240.00,1440.00,'2026-11-18','Makita & Rescue Hardware Supply','Bar and chain adhesive lubricant for chainsaw maintenance.',2,'2026-12-10 05:27:41','2026-12-10 05:27:41'),(6,7,4.00,420.00,1680.00,'2026-11-28','Industrial Hydraulics PH','Anti-wear ISO VG 32 hydraulic fluid for rescue jacks.',2,'2026-12-10 05:27:41','2026-12-10 05:27:41'),(7,8,40.00,63.00,2520.00,'2026-12-03','Petron Barangay Station','Standby generator set diesel fuel refill.',2,'2026-12-10 05:27:41','2026-12-10 05:27:41'),(8,9,5.00,295.00,1475.00,'2026-11-25','Caltex Lubricants Depot','Generator 4-stroke engine oil stock.',2,'2026-12-10 05:27:41','2026-12-10 05:27:41'),(9,10,45.00,68.00,3060.00,'2026-12-05','Seaport Marine Fuel Supply','Octane 95 unleaded gasoline refill for rescue boat outboard motor.',2,'2026-12-10 05:27:41','2026-12-10 05:27:41');
/*!40000 ALTER TABLE `operational_requirement_restocks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `operational_requirements`
--

DROP TABLE IF EXISTS `operational_requirements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `operational_requirements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `asset_type_id` bigint unsigned DEFAULT NULL,
  `requirement_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `unit` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `current_level` decimal(10,2) NOT NULL DEFAULT '0.00',
  `maximum_capacity` decimal(10,2) NOT NULL,
  `minimum_level` decimal(10,2) NOT NULL DEFAULT '0.00',
  `description` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deletion_reason` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `operational_requirements_asset_type_id_foreign` (`asset_type_id`),
  KEY `operational_requirements_deleted_by_index` (`deleted_by`),
  CONSTRAINT `operational_requirements_asset_type_id_foreign` FOREIGN KEY (`asset_type_id`) REFERENCES `asset_types` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `operational_requirements`
--

LOCK TABLES `operational_requirements` WRITE;
/*!40000 ALTER TABLE `operational_requirements` DISABLE KEYS */;
INSERT INTO `operational_requirements` VALUES (1,NULL,'Backup Battery / Power Supply','Units',8.00,10.00,3.00,'Operational power supply reserve for INFINIX SMART 7 (COM-001).','2026-12-06 01:43:58','2026-12-06 01:43:58',NULL,NULL,NULL),(2,12,'Automotive Diesel Fuel (Tanker & Penetrator)','Liters',180.00,250.00,80.00,'Diesel fuel reserve for Fire Truck – Tanker and Fire Truck – Penetrator apparatus.','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(3,12,'Aqueous Film-Forming Foam (AFFF 3%)','Liters',25.00,100.00,40.00,'Fire suppression foam concentrate for Tanker and Penetrator 1½-inch and 2½-inch hose lines.','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(4,12,'Heavy-Duty Diesel Engine Oil (15W-40)','Liters',16.00,20.00,6.00,'Engine and PTO fire pump lubricant for Tanker and Penetrator fire trucks.','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(5,7,'2-Stroke Fuel Premix (50:1)','Liters',14.00,20.00,6.00,'Premixed gasoline and 2T synthetic oil for the 4 chainsaws (2 large, 2 small).','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(6,7,'Bar and Chain Oil','Liters',2.50,12.00,4.00,'High-tack bar and chain adhesive oil for the 2 large and 2 small chainsaws.','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(7,14,'ISO VG 32 Hydraulic Jack Oil','Liters',4.00,5.00,1.50,'Anti-wear hydraulic fluid for the 3 heavy-duty rescue jacks.','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(8,2,'Diesel Fuel','Liters',38.50,50.00,15.00,'Ultra-low sulfur diesel fuel for fire station emergency standby power generation.','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(9,2,'Engine Oil (15W-40)','Liters',4.20,5.00,2.00,'Heavy-duty 4-stroke engine lubricant.','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(10,10,'Marine Gasoline (Unleaded)','Liters',45.00,60.00,20.00,'Octane 95 unleaded gasoline for outboard marine rescue motor.','2026-12-10 05:27:41','2026-12-10 05:27:41',NULL,NULL,NULL),(11,1,'2-Stroke Mineral Oil (Legacy Spec)','Liters',0.00,10.00,2.00,'Mineral-based 2-stroke lubricant for older chainsaw models.','2026-12-10 05:27:42','2026-12-10 05:28:42','2026-11-22 05:28:42',1,'Standardized all field 2-stroke tools to synthetic JASO-FD low-smoke oil. Mineral specification retired to prevent spark plug fouling.');
/*!40000 ALTER TABLE `operational_requirements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `password_reset_tokens`
--

DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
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
-- Table structure for table `receipts`
--

DROP TABLE IF EXISTS `receipts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `receipts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `receiptable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `receiptable_id` bigint unsigned NOT NULL,
  `reference_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_size` bigint unsigned NOT NULL DEFAULT '0',
  `mime_type` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `uploaded_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `receipts_receiptable_type_receiptable_id_index` (`receiptable_type`,`receiptable_id`),
  KEY `receipts_uploaded_by_foreign` (`uploaded_by`),
  CONSTRAINT `receipts_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `receipts`
--

LOCK TABLES `receipts` WRITE;
/*!40000 ALTER TABLE `receipts` DISABLE KEYS */;
/*!40000 ALTER TABLE `receipts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reported_asset_status_histories`
--

DROP TABLE IF EXISTS `reported_asset_status_histories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reported_asset_status_histories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reported_asset_id` bigint unsigned NOT NULL,
  `from_status` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `to_status` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `changed_by` bigint unsigned DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `reported_asset_status_histories_changed_by_foreign` (`changed_by`),
  KEY `reported_asset_status_histories_reported_asset_id_index` (`reported_asset_id`),
  CONSTRAINT `reported_asset_status_histories_changed_by_foreign` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reported_asset_status_histories_reported_asset_id_foreign` FOREIGN KEY (`reported_asset_id`) REFERENCES `reported_assets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=39 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reported_asset_status_histories`
--

LOCK TABLES `reported_asset_status_histories` WRITE;
/*!40000 ALTER TABLE `reported_asset_status_histories` DISABLE KEYS */;
INSERT INTO `reported_asset_status_histories` VALUES (1,2,NULL,'Pending',3,'Report created.','2026-12-10 05:27:41','2026-12-10 05:27:41'),(2,2,'Pending','For Review',1,'Post-deployment damage report and failed inspection findings submitted for review.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(3,2,'For Review','Ongoing',1,'Report confirmed by Administrator. Asset marked Poor & Out of Service; repair work order WO-2026-001 dispatched.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(4,3,NULL,'Pending',3,'Report created.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(5,3,'Pending','For Review',1,'Return damage noted and hydrostatic test failure logged for admin confirmation.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(6,4,NULL,'Pending',3,'Report created.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(7,4,'Pending','For Review',1,'Logged by clearing team leader after road clearing operation.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(8,4,'For Review','Ongoing',1,'Confirmed. In-house mechanic servicing guide bar and tensioner assembly.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(9,5,NULL,'Pending',3,'Report created.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(10,5,'Pending','Ongoing',1,'Disassembled valve gate and flushed sediment.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(11,5,'Ongoing','Done',1,'Silicone grease applied and pressure-tested leak-free on Tanker.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(12,6,NULL,'Pending',3,'Report created.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(13,7,NULL,'Pending',3,'Report created.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(14,7,'Pending','Ongoing',1,'Pump pressure test and hose coupling gasket check initiated.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(15,7,'Ongoing','Done',1,'All Tanker hoses and tools verified complete and operational.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(16,8,NULL,'Pending',3,'Report created.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(17,8,'Pending','Ongoing',1,'Calibrating jaw gap tolerance.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(18,8,'Ongoing','Done',1,'Jaws aligned and tested cleanly on 10mm steel rod.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(19,9,NULL,'Pending',3,'Report created.','2026-12-10 05:27:42','2026-12-10 05:27:42'),(20,11,NULL,'Pending',3,'Report created.','2026-12-10 05:28:41','2026-12-10 05:28:41'),(21,11,'Pending','For Review',1,'Post-deployment damage report and failed inspection findings submitted for review.','2026-12-10 05:28:41','2026-12-10 05:28:41'),(22,11,'For Review','Ongoing',1,'Report confirmed by Administrator. Asset marked Poor & Out of Service; repair work order WO-2026-001 dispatched.','2026-12-10 05:28:41','2026-12-10 05:28:41'),(23,12,NULL,'Pending',3,'Report created.','2026-12-10 05:28:41','2026-12-10 05:28:41'),(24,12,'Pending','For Review',1,'Return damage noted and hydrostatic test failure logged for admin confirmation.','2026-12-10 05:28:41','2026-12-10 05:28:41'),(25,13,NULL,'Pending',3,'Report created.','2026-12-10 05:28:41','2026-12-10 05:28:41'),(26,13,'Pending','For Review',1,'Logged by clearing team leader after road clearing operation.','2026-12-10 05:28:41','2026-12-10 05:28:41'),(27,13,'For Review','Ongoing',1,'Confirmed. In-house mechanic servicing guide bar and tensioner assembly.','2026-12-10 05:28:41','2026-12-10 05:28:41'),(28,14,NULL,'Pending',3,'Report created.','2026-12-10 05:28:41','2026-12-10 05:28:41'),(29,14,'Pending','Ongoing',1,'Disassembled valve gate and flushed sediment.','2026-12-10 05:28:41','2026-12-10 05:28:41'),(30,14,'Ongoing','Done',1,'Silicone grease applied and pressure-tested leak-free on Tanker.','2026-12-10 05:28:41','2026-12-10 05:28:41'),(31,15,NULL,'Pending',3,'Report created.','2026-12-10 05:28:41','2026-12-10 05:28:41'),(32,16,NULL,'Pending',3,'Report created.','2026-12-10 05:28:41','2026-12-10 05:28:41'),(33,16,'Pending','Ongoing',1,'Pump pressure test and hose coupling gasket check initiated.','2026-12-10 05:28:41','2026-12-10 05:28:41'),(34,16,'Ongoing','Done',1,'All Tanker hoses and tools verified complete and operational.','2026-12-10 05:28:41','2026-12-10 05:28:41'),(35,17,NULL,'Pending',3,'Report created.','2026-12-10 05:28:42','2026-12-10 05:28:42'),(36,17,'Pending','Ongoing',1,'Calibrating jaw gap tolerance.','2026-12-10 05:28:42','2026-12-10 05:28:42'),(37,17,'Ongoing','Done',1,'Jaws aligned and tested cleanly on 10mm steel rod.','2026-12-10 05:28:42','2026-12-10 05:28:42'),(38,18,NULL,'Pending',3,'Report created.','2026-12-10 05:28:42','2026-12-10 05:28:42');
/*!40000 ALTER TABLE `reported_asset_status_histories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reported_asset_user`
--

DROP TABLE IF EXISTS `reported_asset_user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reported_asset_user` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `reported_asset_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reported_asset_user_reported_asset_id_user_id_unique` (`reported_asset_id`,`user_id`),
  KEY `reported_asset_user_user_id_foreign` (`user_id`),
  CONSTRAINT `reported_asset_user_reported_asset_id_foreign` FOREIGN KEY (`reported_asset_id`) REFERENCES `reported_assets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `reported_asset_user_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reported_asset_user`
--

LOCK TABLES `reported_asset_user` WRITE;
/*!40000 ALTER TABLE `reported_asset_user` DISABLE KEYS */;
INSERT INTO `reported_asset_user` VALUES (1,2,2,'2026-12-10 05:27:41','2026-12-10 05:27:41'),(2,4,2,'2026-12-10 05:27:42','2026-12-10 05:27:42'),(3,5,2,'2026-12-10 05:27:42','2026-12-10 05:27:42'),(4,7,2,'2026-12-10 05:27:42','2026-12-10 05:27:42'),(5,8,2,'2026-12-10 05:27:42','2026-12-10 05:27:42'),(6,11,2,'2026-12-10 05:28:41','2026-12-10 05:28:41'),(7,13,2,'2026-12-10 05:28:41','2026-12-10 05:28:41'),(8,14,2,'2026-12-10 05:28:41','2026-12-10 05:28:41'),(9,16,2,'2026-12-10 05:28:41','2026-12-10 05:28:41'),(10,17,2,'2026-12-10 05:28:41','2026-12-10 05:28:41');
/*!40000 ALTER TABLE `reported_asset_user` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reported_assets`
--

DROP TABLE IF EXISTS `reported_assets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reported_assets` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `asset_id` bigint unsigned NOT NULL,
  `asset_category` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `asset_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reported_by` bigint unsigned NOT NULL,
  `reported_type` enum('Damage','Missing','Malfunction','Maintenance','Replacement','Other') COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('Pending','For Review','Ongoing','Escalated','Done','Closed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `confirmed_at` timestamp NULL DEFAULT NULL,
  `confirmed_by` bigint unsigned DEFAULT NULL,
  `location` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `action` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reported_date` date NOT NULL,
  `resolved_date` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deletion_reason` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `reported_assets_reported_by_foreign` (`reported_by`),
  KEY `reported_assets_asset_id_index` (`asset_id`),
  KEY `reported_assets_status_index` (`status`),
  KEY `reported_assets_reported_type_index` (`reported_type`),
  KEY `reported_assets_confirmed_by_foreign` (`confirmed_by`),
  KEY `reported_assets_deleted_by_index` (`deleted_by`),
  CONSTRAINT `reported_assets_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `reported_assets_confirmed_by_foreign` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reported_assets_reported_by_foreign` FOREIGN KEY (`reported_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reported_assets`
--

LOCK TABLES `reported_assets` WRITE;
/*!40000 ALTER TABLE `reported_assets` DISABLE KEYS */;
INSERT INTO `reported_assets` VALUES (1,1,'Communication','COM-001 — INFINIX SMART 7',3,'Maintenance','For Review',NULL,NULL,'Main Barangay Hall Storage','Routine field check noted minor wear on INFINIX SMART 7 (COM-001); logged for review.','Pending administrator review for preventive checkup','2026-12-06',NULL,'2026-12-06 01:43:58','2026-12-06 01:43:58',NULL,NULL,NULL),(2,11,'Emergency Equipment','Folding Stretcher A',3,'Damage','Ongoing','2026-12-04 18:00:00',1,'Purok A Fire Station','1½-inch Fire Hose – 1 returned from Purok B fire suppression with punctured inner rubber lining and abraded outer canvas jacket. Failed post-operation pressure test.','Assigned to BFP Hose Maintenance Unit under Work Order WO-2026-001','2026-12-05',NULL,'2026-12-10 05:27:41','2026-12-10 05:27:42',NULL,NULL,NULL),(3,1,'Communication','INFINIX SMART 7',3,'Damage','For Review',NULL,NULL,'Purok A Fire Station','2½-inch Fire Hose – 1 returned from Zone 2 hydrant relay with split outer jacket seam near female brass coupling.','Pending confirmation for vulcanizing repair or coupling re-attachment (WO-2026-002)','2026-12-07',NULL,'2026-12-10 05:27:42','2026-12-10 05:27:42',NULL,NULL,NULL),(4,13,'Medical Supplies','Stihl Chainsaw MS 250',3,'Maintenance','Ongoing','2026-12-07 18:00:00',1,'Main Barangay Hall Storage','1 of the 2 small chainsaws requires chain tensioner adjustment and guide bar dressing after heavy storm clearing.','Adjust tensioner screw and sharpen chains on all 4 units','2026-12-08',NULL,'2026-12-10 05:27:42','2026-12-10 05:27:42',NULL,NULL,NULL),(5,9,'Communication','2½-inch Hose Peed – 1 (each truck)',3,'Maintenance','Done','2026-11-29 18:00:00',1,'Purok A Fire Station','Quarter-turn ball valve on Tanker 2½-inch hose peed stiff to operate under pressure.','Lubricated valve seals and replaced rubber washer','2026-11-30',NULL,'2026-12-10 05:27:42','2026-12-10 05:27:42',NULL,NULL,NULL),(6,9,'Communication','2½-inch Hose Peed – 1 (each truck)',3,'Maintenance','Pending',NULL,NULL,'Purok A Fire Station','One of the 3 hydraulic jacks exhibits slow ram return and requires hydraulic oil bleed and seal check.','Bleed air from hydraulic cylinder and top up jack oil','2026-12-10',NULL,'2026-12-10 05:27:42','2026-12-10 05:27:42',NULL,NULL,NULL),(7,6,'Communication','Yamaha 3kVA Generator',3,'Maintenance','Done','2026-11-25 18:00:00',1,'Purok A Fire Station','Scheduled preventive check of PTO fire pump, 7x 1½-inch hoses, 3x 2½-inch hoses, and onboard tools (spanner, yabie tubo, vice grip, cutter pliers, electrical pliers).','Completed full apparatus & hose inventory verification','2026-11-26',NULL,'2026-12-10 05:27:42','2026-12-10 05:27:42',NULL,NULL,NULL),(8,8,'Communication','2½-inch Fire Hoses – 2 (Penetrator)',3,'Maintenance','Done','2026-11-21 18:00:00',1,'Purok A Fire Station','Bull cutter jaw alignment slightly offset after cutting hardened steel padlock during fire forcible entry.','Adjusted eccentric pivot bolts and lubricated jaws','2026-11-22',NULL,'2026-12-10 05:27:42','2026-12-10 05:27:42',NULL,NULL,NULL),(9,10,'Emergency Equipment','Zoll AED Plus',3,'Maintenance','Pending',NULL,NULL,'Evacuation Center Warehouse','Routine post-deployment cleaning and rust-preventive oiling required for the 14 Ricks and 4 Machetes (Sundang).','Wash mud off tines, sharpen blades, and apply anti-rust oil','2026-12-10',NULL,'2026-12-10 05:27:42','2026-12-10 05:27:42',NULL,NULL,NULL),(10,1,'Communication','INFINIX SMART 7',2,'Missing','Done',NULL,NULL,'Main Storage Tool Rack C','Reported missing 17mm socket wrench and ratchet from field tool bag.','Found in secondary vehicle tool compartment; report closed.','2026-12-03',NULL,'2026-12-10 05:27:42','2026-12-10 05:28:42','2026-12-06 05:28:42',2,'Item was located in Patrol Multicab secondary storage drawer. False loss incident report officially withdrawn.'),(11,10,'Emergency Equipment','Zoll AED Plus',3,'Damage','Ongoing','2026-12-04 18:00:00',1,'Purok A Fire Station','1½-inch Fire Hose – 1 returned from Purok B fire suppression with punctured inner rubber lining and abraded outer canvas jacket. Failed post-operation pressure test.','Assigned to BFP Hose Maintenance Unit under Work Order WO-2026-001','2026-12-05',NULL,'2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(12,12,'Medical Supplies','100m Static Rescue Rope',3,'Damage','For Review',NULL,NULL,'Purok A Fire Station','2½-inch Fire Hose – 1 returned from Zone 2 hydrant relay with split outer jacket seam near female brass coupling.','Pending confirmation for vulcanizing repair or coupling re-attachment (WO-2026-002)','2026-12-07',NULL,'2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(13,13,'Medical Supplies','Stihl Chainsaw MS 250',3,'Maintenance','Ongoing','2026-12-07 18:00:00',1,'Main Barangay Hall Storage','1 of the 2 small chainsaws requires chain tensioner adjustment and guide bar dressing after heavy storm clearing.','Adjust tensioner screw and sharpen chains on all 4 units','2026-12-08',NULL,'2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(14,9,'Communication','2½-inch Hose Peed – 1 (each truck)',3,'Maintenance','Done','2026-11-29 18:00:00',1,'Purok A Fire Station','Quarter-turn ball valve on Tanker 2½-inch hose peed stiff to operate under pressure.','Lubricated valve seals and replaced rubber washer','2026-11-30',NULL,'2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(15,1,'Communication','INFINIX SMART 7',3,'Maintenance','Pending',NULL,NULL,'Purok A Fire Station','One of the 3 hydraulic jacks exhibits slow ram return and requires hydraulic oil bleed and seal check.','Bleed air from hydraulic cylinder and top up jack oil','2026-12-10',NULL,'2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(16,3,'Communication','Main Hall Fire Extinguisher A',3,'Maintenance','Done','2026-11-25 18:00:00',1,'Purok A Fire Station','Scheduled preventive check of PTO fire pump, 7x 1½-inch hoses, 3x 2½-inch hoses, and onboard tools (spanner, yabie tubo, vice grip, cutter pliers, electrical pliers).','Completed full apparatus & hose inventory verification','2026-11-26',NULL,'2026-12-10 05:28:41','2026-12-10 05:28:41',NULL,NULL,NULL),(17,15,'Rescue Equipment','VHF Radio 2 (Patrol)',3,'Maintenance','Done','2026-11-21 18:00:00',1,'Purok A Fire Station','Bull cutter jaw alignment slightly offset after cutting hardened steel padlock during fire forcible entry.','Adjusted eccentric pivot bolts and lubricated jaws','2026-11-22',NULL,'2026-12-10 05:28:41','2026-12-10 05:28:42',NULL,NULL,NULL),(18,14,'Rescue Equipment','VHF Radio 1 (Commander)',3,'Maintenance','Pending',NULL,NULL,'Evacuation Center Warehouse','Routine post-deployment cleaning and rust-preventive oiling required for the 14 Ricks and 4 Machetes (Sundang).','Wash mud off tines, sharpen blades, and apply anti-rust oil','2026-12-10',NULL,'2026-12-10 05:28:42','2026-12-10 05:28:42',NULL,NULL,NULL);
/*!40000 ALTER TABLE `reported_assets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `returns`
--

DROP TABLE IF EXISTS `returns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `returns` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `deployment_id` bigint unsigned DEFAULT NULL,
  `asset_id` bigint unsigned NOT NULL,
  `returned_by` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `return_date` date NOT NULL,
  `condition` enum('excellent','good','fair','poor') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'good',
  `damage_notes` text COLLATE utf8mb4_unicode_ci,
  `missing_accessories` text COLLATE utf8mb4_unicode_ci,
  `actual_location` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('received','damage_noted','incomplete_accessories') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'received',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `received_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `returns_asset_id_foreign` (`asset_id`),
  KEY `returns_deployment_id_foreign` (`deployment_id`),
  KEY `returns_received_by_foreign` (`received_by`),
  CONSTRAINT `returns_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `returns_deployment_id_foreign` FOREIGN KEY (`deployment_id`) REFERENCES `deployments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `returns_received_by_foreign` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `returns`
--

LOCK TABLES `returns` WRITE;
/*!40000 ALTER TABLE `returns` DISABLE KEYS */;
INSERT INTO `returns` VALUES (1,5,1,'Fire Marshall Garcia','2026-12-05','poor','Punctured inner rubber lining and abraded outer canvas jacket caused by sharp sheet metal debris during fire suppression.',NULL,'Purok A Fire Station','damage_noted','2026-12-10 05:27:41','2026-12-10 05:27:41',1),(2,6,1,'Kagawad Fernandez','2026-12-07','poor','Outer jacket seam split near female brass coupling under 150 PSI pump surge.',NULL,'Purok A Fire Station','damage_noted','2026-12-10 05:27:41','2026-12-10 05:27:41',1),(3,7,2,'Rapid Intervention Fire Unit','2026-12-01','good','All 6x 1½-inch hoses, 2x 2½-inch hoses, spanner, yabie tubo, vice grip, cutter pliers, and electrical pliers accounted for and washed.',NULL,'Purok A Fire Station','received','2026-12-10 05:27:41','2026-12-10 05:27:41',1),(4,8,12,'Juan Carlos Dela Cruz','2026-12-07','good','All 4 ropes dried, coiled, and inspected with zero fraying.',NULL,'Main Barangay Hall Storage','received','2026-12-10 05:27:41','2026-12-10 05:27:41',1),(5,13,1,'Fire Marshall Garcia','2026-12-05','poor','Punctured inner rubber lining and abraded outer canvas jacket caused by sharp sheet metal debris during fire suppression.',NULL,'Purok A Fire Station','damage_noted','2026-12-10 05:28:41','2026-12-10 05:28:41',1),(6,14,1,'Kagawad Fernandez','2026-12-07','poor','Outer jacket seam split near female brass coupling under 150 PSI pump surge.',NULL,'Purok A Fire Station','damage_noted','2026-12-10 05:28:41','2026-12-10 05:28:41',1),(7,15,2,'Rapid Intervention Fire Unit','2026-12-01','good','All 6x 1½-inch hoses, 2x 2½-inch hoses, spanner, yabie tubo, vice grip, cutter pliers, and electrical pliers accounted for and washed.',NULL,'Purok A Fire Station','received','2026-12-10 05:28:41','2026-12-10 05:28:41',1),(8,16,12,'Juan Carlos Dela Cruz','2026-12-07','good','All 4 ropes dried, coiled, and inspected with zero fraying.',NULL,'Main Barangay Hall Storage','received','2026-12-10 05:28:41','2026-12-10 05:28:41',1),(9,1,1,'Sir bryan','2026-12-10','good',NULL,NULL,'Main Barangay Hall Storage','received','2026-12-10 14:11:44','2026-12-10 14:11:44',5);
/*!40000 ALTER TABLE `returns` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sessions`
--

DROP TABLE IF EXISTS `sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `sessions` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_activity` int NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sessions`
--

LOCK TABLES `sessions` WRITE;
/*!40000 ALTER TABLE `sessions` DISABLE KEYS */;
INSERT INTO `sessions` VALUES ('ix4sQlryDkYQRTo5cm490EUYTPSXIRdbtzVXLuQq',5,'127.0.0.1','Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/146.0.0.0 Safari/537.36','eyJfdG9rZW4iOiJXNGd0VjRzVGV5d3c5Q0lYaWFIcmJVZHVwdGhqRW53VGRzTEZ0Qm5BIiwiX2ZsYXNoIjp7Im9sZCI6W10sIm5ldyI6W119LCJfcHJldmlvdXMiOnsidXJsIjoiaHR0cDpcL1wvMTI3LjAuMC4xOjgwMDBcL2Rhc2hib2FyZCIsInJvdXRlIjoiZGFzaGJvYXJkIn0sImxvZ2luX3dlYl81OWJhMzZhZGRjMmIyZjk0MDE1ODBmMDE0YzdmNThlYTRlMzA5ODlkIjo1fQ==',1796952641);
/*!40000 ALTER TABLE `sessions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `suppliers`
--

DROP TABLE IF EXISTS `suppliers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `suppliers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contact_person` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `status` enum('active','inactive') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `suppliers`
--

LOCK TABLES `suppliers` WRITE;
/*!40000 ALTER TABLE `suppliers` DISABLE KEYS */;
/*!40000 ALTER TABLE `suppliers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_otps`
--

DROP TABLE IF EXISTS `user_otps`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_otps` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `otp_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` timestamp NOT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_otps_user_id_expires_at_index` (`user_id`,`expires_at`),
  CONSTRAINT `user_otps_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_otps`
--

LOCK TABLES `user_otps` WRITE;
/*!40000 ALTER TABLE `user_otps` DISABLE KEYS */;
INSERT INTO `user_otps` VALUES (1,5,'$2y$12$QFUwyaS9L2MnYqXWKr3sRuPEji0hWRBWQZqIV0ZRaKXLTOI9nuNhq','2026-12-10 12:52:21','2026-12-10 12:48:05',0,'2026-12-10 12:47:22','2026-12-10 12:48:05');
/*!40000 ALTER TABLE `user_otps` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `first_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `middle_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `suffix` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `username` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone_number` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone_verified_at` timestamp NULL DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `must_change_password` tinyint(1) NOT NULL DEFAULT '0',
  `role` enum('administrator','barangay_captain','inventory_officer','maintenance_officer','bdrrmc_officer','viewer') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'viewer',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  `deletion_reason` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  UNIQUE KEY `users_username_unique` (`username`),
  UNIQUE KEY `users_phone_number_unique` (`phone_number`),
  KEY `users_deleted_by_index` (`deleted_by`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'System',NULL,'Administrator',NULL,'System Administrator','09171000001','admin@bdes.gov','09171000001','2026-12-10 05:28:41','2026-12-10 05:28:41','$2y$12$ld1DjyG4f/HTH/prvj//aeMdGITkKaCHOf.F78IeUshy10u2x3L2C',0,'administrator',1,NULL,'2026-12-06 00:16:30','2026-12-10 05:28:41',NULL,NULL,NULL),(2,'Inventory',NULL,'Officer',NULL,'Inventory & Maintenance Officer','09171000002','inventory@bdes.gov','09171000002','2026-12-10 05:28:41','2026-12-10 05:28:41','$2y$12$jsLfIqZ1u/GSfLSGSgRfK.Eivnb7WIWMQW.ZOPPflMFrl.1ip6Cfu',0,'inventory_officer',1,NULL,'2026-12-06 00:16:30','2026-12-10 05:28:41',NULL,NULL,NULL),(3,'Barangay',NULL,'Staff',NULL,'Barangay Staff Member','09171000003','staff@bdes.gov','09171000003','2026-12-10 05:28:41','2026-12-10 05:28:41','$2y$12$LJ9Zlwy2s5JtV5Q1GA903eiAq/YfyvqP9n.GcUodQSd3vcie18alG',0,'viewer',1,NULL,'2026-12-06 00:16:30','2026-12-10 05:28:41',NULL,NULL,NULL),(4,'Carlo',NULL,'Mendoza',NULL,'Intern Trainee Carlo Mendoza','09171000099','cmendoza_trainee@bdes.gov','+639171000099',NULL,'2026-09-11 05:28:42','$2y$12$A78NDt2zVgMA3r/boMs/Zu/DE3d4lv1rUPOPCMhJ6E0gGmx5AJTT2',0,'viewer',0,NULL,'2026-12-10 05:27:42','2026-12-10 05:28:42','2026-10-26 05:28:42',1,'3-month emergency volunteer internship contract concluded. User account deactivated and archived per security protocol.'),(5,'Pablo','P','Torres',NULL,'Pablo P Torres','09460096566',NULL,'+639460096566','2026-12-10 12:48:05',NULL,'$2y$12$RxxLQhI0webyiXkgW0EVJue6SfgubdT58PSCY0OaHP3FBk9Adj3xC',0,'inventory_officer',1,NULL,'2026-12-10 12:47:21','2026-12-10 14:11:15',NULL,NULL,NULL);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-11  9:45:15
