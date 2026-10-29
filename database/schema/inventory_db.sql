-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: inventory_db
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
-- Table structure for table `admin`
--

DROP TABLE IF EXISTS `admin`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admin` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `emp_id` varchar(50) NOT NULL,
  `name` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `emp_id` (`emp_id`)
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admin`
--

LOCK TABLES `admin` WRITE;
/*!40000 ALTER TABLE `admin` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `admin` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `asset_repairs`
--

DROP TABLE IF EXISTS `asset_repairs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `asset_repairs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `asset_id` int(11) NOT NULL,
  `serial_number` varchar(255) NOT NULL,
  `repair_date` date NOT NULL,
  `issue_description` text NOT NULL,
  `cost` decimal(10,2) NOT NULL,
  `receipt_file` varchar(255) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `asset_id` (`asset_id`),
  CONSTRAINT `asset_repairs_ibfk_1` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `asset_repairs`
--

LOCK TABLES `asset_repairs` WRITE;
/*!40000 ALTER TABLE `asset_repairs` DISABLE KEYS */;
/*!40000 ALTER TABLE `asset_repairs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `assets`
--

DROP TABLE IF EXISTS `assets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `assets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `company_code` varchar(255) DEFAULT NULL,
  `unique_code` varchar(255) DEFAULT NULL,
  `serial_no` int(11) DEFAULT NULL,
  `purbani_serial_number` varchar(100) DEFAULT NULL,
  `prd_serial_number` varchar(191) DEFAULT NULL,
  `item_name` varchar(255) DEFAULT NULL,
  `brand_model` varchar(255) DEFAULT NULL,
  `purchase_from` varchar(255) DEFAULT NULL,
  `purchase_date` date DEFAULT NULL,
  `warranty_period` varchar(100) DEFAULT NULL,
  `present_condition` varchar(100) DEFAULT NULL,
  `comments` text DEFAULT NULL,
  `emp_id` int(11) DEFAULT NULL,
  `delete_flag` int(11) DEFAULT 0,
  `transfer_flag` int(11) DEFAULT 0,
  `scrap_flag` int(11) DEFAULT 0,
  `location` varchar(255) DEFAULT NULL,
  `date_and_time` datetime DEFAULT NULL,
  `custom_fields` longtext DEFAULT NULL CHECK (json_valid(`custom_fields`)),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `unit_price` decimal(12,2) DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `fk_assets_category_id` (`category_id`),
  CONSTRAINT `fk_assets_category_id` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=726 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assets`
--

LOCK TABLES `assets` WRITE;
/*!40000 ALTER TABLE `assets` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `assets` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `branch_stocks`
--

DROP TABLE IF EXISTS `branch_stocks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `branch_stocks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `company_name` varchar(150) NOT NULL,
  `current_stock` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_branch_stock` (`product_id`,`company_name`)
) ENGINE=MyISAM AUTO_INCREMENT=44 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `branch_stocks`
--

LOCK TABLES `branch_stocks` WRITE;
/*!40000 ALTER TABLE `branch_stocks` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `branch_stocks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `categories`
--

DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `slug` varchar(150) NOT NULL,
  `icon_class` varchar(100) NOT NULL,
  `status` varchar(50) DEFAULT 'active',
  `short_name` varchar(50) DEFAULT NULL COMMENT 'Asset code prefix (e.g. LP, SVR, DC)',
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES (1,'Server','server','fas fa-server','active','SVR'),(2,'Laptop','laptop','fas fa-laptop','active','LP'),(3,'Desktop-PC','desktop_pc','fas fa-desktop','active','DC'),(4,'Printer','printer','fas fa-print','active','PNTR'),(5,'Scanner','scanner','fas fa-qrcode','active','SCN'),(6,'Router and AP','router_and_ap','fas fa-wifi','active','RT'),(7,'Switch','switch','fas fa-exchange-alt','active','SW'),(8,'Photocopier','photocopier','fas fa-copy','active','PHTR'),(9,'DVR-NVR','dvr_nvr','fas fa-video','active','DVR'),(10,'CCTV Camera','cctv','fas fa-camera','active','CCTV'),(11,'Projector','projector','fas fa-film','active','PRJ'),(12,'PABX','pabx','fas fa-phone','active','PBX'),(13,'Attendance Device','attendance_device','fas fa-fingerprint','active','ATT'),(14,'Accessories and Others','accessories_and_others','fas fa-tools','active','OTH'),(15,'Smart TV','smart-tv','fas fa-tags','active','TV'),(18,'Starlink Device','starlink-device','fas fa-tags','active','STRD'),(20,'Firewall','firewall','fas fa-tags','active','FW'),(21,'Sensor','sensor','fas fa-tags','active','Sr');
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `companies`
--

DROP TABLE IF EXISTS `companies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `companies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_code` varchar(50) NOT NULL,
  `company_name` varchar(255) NOT NULL,
  `address` text DEFAULT NULL,
  `contact_person` varchar(150) DEFAULT NULL,
  `contact_email` varchar(150) DEFAULT NULL,
  `contact_phone` varchar(50) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `company_code` (`company_code`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `companies`
--

LOCK TABLES `companies` WRITE;
/*!40000 ALTER TABLE `companies` DISABLE KEYS */;
INSERT INTO `companies` VALUES (1,'HO','Head Office','Purbani Group Head Office, Dhaka',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(2,'STML','Shohagpur Textiles Mills LTD.','Shohagpur Textiles Mills Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(3,'KSML','Karim Spinning Mills LTD.','Karim Spinning Mills Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(4,'KTL','Karim Textile LTD.','Karim Textile Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(5,'PFL','Purbani Fabrics LTD.','Purbani Fabrics Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(6,'PYDL','Purbani Yarn Dyeing LTD.','Purbani Yarn Dyeing Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(7,'PRSL','Purbani Rotor Spinning LTD.','Purbani Rotor Spinning Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(8,'PSSL','Purbani Synthetic Spinning LTD.','Purbani Synthetic Spinning Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(9,'PFS','Purbani Fashion LTD.','Purbani Fashion Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(12,'BH','Baridhara Residence','Bashundhara Residential area','','','',1,'2026-09-02 09:10:25','2026-09-02 11:15:14');
/*!40000 ALTER TABLE `companies` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `custom_columns`
--

DROP TABLE IF EXISTS `custom_columns`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `custom_columns` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_slug` varchar(100) NOT NULL,
  `company_code` varchar(50) DEFAULT NULL,
  `column_name` varchar(100) NOT NULL,
  `label` varchar(150) NOT NULL,
  `data_type` enum('text','number','date') DEFAULT 'text',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_category_company_column` (`category_slug`,`company_code`,`column_name`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `custom_columns`
--

LOCK TABLES `custom_columns` WRITE;
/*!40000 ALTER TABLE `custom_columns` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `custom_columns` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `edit_history`
--

DROP TABLE IF EXISTS `edit_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `edit_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `table_name` varchar(100) NOT NULL,
  `purbani_serial_number` varchar(100) DEFAULT NULL,
  `company_code` varchar(50) DEFAULT NULL,
  `old_data` longtext DEFAULT NULL,
  `new_data` longtext DEFAULT NULL,
  `changed_fields` text DEFAULT NULL,
  `edited_by` varchar(100) DEFAULT NULL,
  `edited_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_table_ps` (`table_name`,`purbani_serial_number`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `edit_history`
--

LOCK TABLES `edit_history` WRITE;
/*!40000 ALTER TABLE `edit_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `edit_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `email_info`
--

DROP TABLE IF EXISTS `email_info`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `email_info` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password` varchar(255) DEFAULT NULL,
  `name` varchar(150) DEFAULT NULL,
  `designation` varchar(150) DEFAULT NULL,
  `department` varchar(150) DEFAULT NULL,
  `section` varchar(255) DEFAULT NULL,
  `emp_id` int(11) DEFAULT NULL,
  `created_by` varchar(100) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_email_info_emp_id` (`emp_id`),
  CONSTRAINT `fk_email_info_emp_id` FOREIGN KEY (`emp_id`) REFERENCES `employee_info` (`emp_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=1029 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `email_info`
--

LOCK TABLES `email_info` WRITE;
/*!40000 ALTER TABLE `email_info` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `email_info` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `email_requisition`
--

DROP TABLE IF EXISTS `email_requisition`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `email_requisition` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `requisition_id` varchar(50) NOT NULL,
  `req_date` date DEFAULT NULL,
  `emp_join_date` date DEFAULT NULL,
  `emp_status` varchar(50) DEFAULT NULL,
  `requested_by` varchar(150) DEFAULT NULL,
  `designation` varchar(100) DEFAULT NULL,
  `dept` varchar(100) DEFAULT NULL,
  `section` varchar(150) DEFAULT NULL,
  `emp_id` varchar(50) DEFAULT NULL,
  `beneficiary_name` varchar(150) DEFAULT NULL,
  `beneficiary_emp_id` varchar(50) DEFAULT NULL,
  `beneficiary_designation` varchar(150) DEFAULT NULL,
  `beneficiary_dept` varchar(150) DEFAULT NULL,
  `beneficiary_section` varchar(150) DEFAULT NULL,
  `required_type` varchar(50) DEFAULT 'Email',
  `serial_no` varchar(50) DEFAULT NULL,
  `user_name` varchar(100) DEFAULT NULL,
  `user_id` varchar(50) DEFAULT NULL,
  `email_id` varchar(100) DEFAULT NULL,
  `company_name` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `suggested_email` varchar(150) DEFAULT NULL,
  `group_access` text DEFAULT NULL,
  `justification` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `email_requisition`
--

LOCK TABLES `email_requisition` WRITE;
/*!40000 ALTER TABLE `email_requisition` DISABLE KEYS */;
/*!40000 ALTER TABLE `email_requisition` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `email_requisition_beneficiaries`
--

DROP TABLE IF EXISTS `email_requisition_beneficiaries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `email_requisition_beneficiaries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `requisition_id` varchar(50) NOT NULL,
  `employee_status` varchar(50) DEFAULT 'New',
  `employee_join_date` date DEFAULT NULL,
  `beneficiary_emp_id` varchar(50) NOT NULL,
  `beneficiary_name` varchar(150) NOT NULL,
  `beneficiary_designation` varchar(150) DEFAULT NULL,
  `beneficiary_dept` varchar(150) DEFAULT NULL,
  `beneficiary_section` varchar(150) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_email_req_emp` (`requisition_id`,`beneficiary_emp_id`),
  KEY `idx_email_req_id` (`requisition_id`),
  KEY `idx_email_beneficiary_emp_id` (`beneficiary_emp_id`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `email_requisition_beneficiaries`
--

LOCK TABLES `email_requisition_beneficiaries` WRITE;
/*!40000 ALTER TABLE `email_requisition_beneficiaries` DISABLE KEYS */;
/*!40000 ALTER TABLE `email_requisition_beneficiaries` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `email_requisition_items`
--

DROP TABLE IF EXISTS `email_requisition_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `email_requisition_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `requisition_id` varchar(50) NOT NULL,
  `suggested_email` varchar(150) DEFAULT NULL,
  `group_access` text DEFAULT NULL,
  `justification` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_items_req_id` (`requisition_id`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `email_requisition_items`
--

LOCK TABLES `email_requisition_items` WRITE;
/*!40000 ALTER TABLE `email_requisition_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `email_requisition_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `employee_info`
--

DROP TABLE IF EXISTS `employee_info`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `employee_info` (
  `emp_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `designation` varchar(255) DEFAULT NULL,
  `department` varchar(255) DEFAULT NULL,
  `company` varchar(255) DEFAULT NULL,
  `date_of_joining` date DEFAULT NULL,
  `section` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`emp_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `employee_info`
--

LOCK TABLES `employee_info` WRITE;
/*!40000 ALTER TABLE `employee_info` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `employee_info` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` varchar(50) NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `reference_no` varchar(100) DEFAULT NULL,
  `module` varchar(50) DEFAULT NULL,
  `related_id` int(11) DEFAULT NULL,
  `person_name` varchar(150) DEFAULT NULL,
  `target_url` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_is_read` (`is_read`),
  KEY `idx_type` (`type`),
  KEY `idx_module` (`module`),
  KEY `idx_reference` (`reference_no`)
) ENGINE=InnoDB AUTO_INCREMENT=159 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `product_requisition`
--

DROP TABLE IF EXISTS `product_requisition`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `product_requisition` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `requisition_id` varchar(50) NOT NULL,
  `req_date` date DEFAULT NULL,
  `emp_join_date` date DEFAULT NULL,
  `emp_status` varchar(50) DEFAULT NULL,
  `requested_by` varchar(150) DEFAULT NULL,
  `designation` varchar(100) DEFAULT NULL,
  `dept` varchar(100) DEFAULT NULL,
  `section` varchar(100) DEFAULT NULL,
  `emp_id` varchar(50) DEFAULT NULL,
  `beneficiary_name` varchar(150) DEFAULT NULL,
  `beneficiary_emp_id` varchar(50) DEFAULT NULL,
  `beneficiary_designation` varchar(100) DEFAULT NULL,
  `beneficiary_dept` varchar(100) DEFAULT NULL,
  `beneficiary_section` varchar(100) DEFAULT NULL,
  `required_type` varchar(50) DEFAULT 'IT Product',
  `others_type` varchar(150) DEFAULT NULL,
  `serial_no` varchar(50) DEFAULT NULL,
  `item_name` varchar(150) DEFAULT NULL,
  `specification` text DEFAULT NULL,
  `quantity` int(11) DEFAULT 1,
  `required_for` varchar(150) DEFAULT NULL,
  `purpose_reason` text DEFAULT NULL,
  `product_status` varchar(50) DEFAULT NULL,
  `company_name` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `receiving_status` varchar(50) NOT NULL DEFAULT 'Pending',
  `payment_slip_path` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_req_id` (`requisition_id`)
) ENGINE=InnoDB AUTO_INCREMENT=64 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `product_requisition`
--

LOCK TABLES `product_requisition` WRITE;
/*!40000 ALTER TABLE `product_requisition` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `product_requisition` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `products`
--

DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_name` varchar(150) NOT NULL,
  `category` varchar(100) DEFAULT NULL,
  `current_stock` int(11) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `tracking_type` varchar(50) NOT NULL DEFAULT 'Serialized Asset',
  `unit_price` decimal(12,2) DEFAULT 0.00,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=64 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `products`
--

LOCK TABLES `products` WRITE;
/*!40000 ALTER TABLE `products` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `products` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `recycle_bin`
--

DROP TABLE IF EXISTS `recycle_bin`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `recycle_bin` (
  `company_code` varchar(50) DEFAULT NULL,
  `unique_code` varchar(50) DEFAULT NULL,
  `serial_no` int(11) DEFAULT NULL,
  `purbani_serial_number` varchar(50) NOT NULL,
  `item_name` varchar(255) DEFAULT NULL,
  `brand_model` varchar(255) DEFAULT NULL,
  `specification` mediumtext DEFAULT NULL,
  `purchase_date` date DEFAULT NULL,
  `warranty_period` varchar(50) DEFAULT NULL,
  `present_condition` varchar(100) DEFAULT NULL,
  `comments` mediumtext DEFAULT NULL,
  `prd_serial_number` varchar(50) DEFAULT NULL,
  `used_for` varchar(32) DEFAULT NULL,
  `installed_location` varchar(255) DEFAULT NULL,
  `purchase_from` varchar(255) DEFAULT NULL,
  `purchase_from_vendor` varchar(255) DEFAULT NULL,
  `processor` varchar(255) DEFAULT NULL,
  `ram` varchar(50) DEFAULT NULL,
  `nv` varchar(50) DEFAULT NULL,
  `ssd` varchar(50) DEFAULT NULL,
  `hdd` varchar(50) DEFAULT NULL,
  `display_size` decimal(5,2) DEFAULT NULL,
  `existing_user` varchar(255) DEFAULT NULL,
  `existing_user_id` int(11) DEFAULT NULL,
  `existing_user_designation` varchar(255) DEFAULT NULL,
  `existing_dept` varchar(255) DEFAULT NULL,
  `existing_company` varchar(255) DEFAULT NULL,
  `purchased_for_user` varchar(255) DEFAULT NULL,
  `purchased_for_user_designation` text DEFAULT NULL,
  `purchased_for_user_id` int(11) DEFAULT NULL,
  `replacement_warranty` varchar(50) DEFAULT NULL,
  `service_warranty` varchar(50) DEFAULT NULL,
  `servicing_date` date DEFAULT NULL,
  `replacement_cost` int(11) DEFAULT NULL,
  `h_w_replace_history` varchar(500) DEFAULT 'N/A',
  `motherboard` varchar(255) DEFAULT NULL,
  `existing_user_name` varchar(255) DEFAULT NULL,
  `purchased_for_dept` varchar(255) DEFAULT NULL,
  `type` varchar(50) DEFAULT NULL,
  `color_bw` varchar(50) DEFAULT NULL,
  `toner_cartiage` varchar(50) DEFAULT NULL,
  `purchase_for` varchar(100) DEFAULT NULL,
  `mode` varchar(255) DEFAULT NULL,
  `quantity` varchar(50) DEFAULT NULL,
  `assign_date` date DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_designation` varchar(32) DEFAULT NULL,
  `user_dept` varchar(40) DEFAULT NULL,
  `emp_id` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `date_and_time` datetime DEFAULT current_timestamp(),
  `existing_section` varchar(255) DEFAULT NULL,
  `purchased_for_user_section` varchar(255) DEFAULT NULL,
  `purchased_for_user_company` varchar(255) DEFAULT NULL,
  `assignment_type` varchar(50) DEFAULT 'employee',
  `assigned_department` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`purbani_serial_number`),
  UNIQUE KEY `purbani_serial_number` (`purbani_serial_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `recycle_bin`
--

LOCK TABLES `recycle_bin` WRITE;
/*!40000 ALTER TABLE `recycle_bin` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `recycle_bin` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `requisition_beneficiaries`
--

DROP TABLE IF EXISTS `requisition_beneficiaries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `requisition_beneficiaries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `requisition_id` varchar(50) NOT NULL,
  `employee_status` varchar(50) DEFAULT 'New',
  `employee_join_date` date DEFAULT NULL,
  `beneficiary_emp_id` varchar(50) NOT NULL,
  `beneficiary_name` varchar(150) NOT NULL,
  `beneficiary_designation` varchar(100) DEFAULT NULL,
  `beneficiary_dept` varchar(100) DEFAULT NULL,
  `beneficiary_section` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_req_emp` (`requisition_id`,`beneficiary_emp_id`),
  KEY `idx_req_id` (`requisition_id`),
  KEY `idx_beneficiary_emp_id` (`beneficiary_emp_id`)
) ENGINE=InnoDB AUTO_INCREMENT=109 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `requisition_beneficiaries`
--

LOCK TABLES `requisition_beneficiaries` WRITE;
/*!40000 ALTER TABLE `requisition_beneficiaries` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `requisition_beneficiaries` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `requisition_items`
--

DROP TABLE IF EXISTS `requisition_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `requisition_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `requisition_id` varchar(150) NOT NULL,
  `item_name` varchar(255) DEFAULT NULL,
  `specification` text DEFAULT NULL,
  `quantity` varchar(50) DEFAULT NULL,
  `required_for` varchar(255) DEFAULT NULL,
  `purpose_reason` text DEFAULT NULL,
  `product_status` varchar(100) DEFAULT NULL,
  `company_name` varchar(255) DEFAULT NULL,
  `serial_no` varchar(150) DEFAULT NULL,
  `requested_qty` int(11) NOT NULL DEFAULT 0,
  `received_qty` int(11) NOT NULL DEFAULT 0,
  `due_qty` int(11) NOT NULL DEFAULT 0,
  `receiving_status` varchar(50) NOT NULL DEFAULT 'Pending',
  PRIMARY KEY (`id`),
  KEY `idx_req_id` (`requisition_id`)
) ENGINE=InnoDB AUTO_INCREMENT=121 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `requisition_items`
--

LOCK TABLES `requisition_items` WRITE;
/*!40000 ALTER TABLE `requisition_items` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `requisition_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `scrap`
--

DROP TABLE IF EXISTS `scrap`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `scrap` (
  `company_code` varchar(50) DEFAULT NULL,
  `unique_code` varchar(50) DEFAULT NULL,
  `serial_no` int(11) DEFAULT NULL,
  `purbani_serial_number` varchar(50) NOT NULL,
  `item_name` varchar(255) DEFAULT NULL,
  `brand_model` varchar(255) DEFAULT NULL,
  `specification` mediumtext DEFAULT NULL,
  `purchase_date` date DEFAULT NULL,
  `warranty_period` varchar(50) DEFAULT NULL,
  `present_condition` varchar(100) DEFAULT NULL,
  `comments` mediumtext DEFAULT NULL,
  `prd_serial_number` varchar(50) DEFAULT NULL,
  `used_for` varchar(32) DEFAULT NULL,
  `installed_location` varchar(255) DEFAULT NULL,
  `purchase_from` varchar(255) DEFAULT NULL,
  `purchase_from_vendor` varchar(255) DEFAULT NULL,
  `processor` varchar(255) DEFAULT NULL,
  `ram` varchar(50) DEFAULT NULL,
  `nv` varchar(50) DEFAULT NULL,
  `ssd` varchar(50) DEFAULT NULL,
  `hdd` varchar(50) DEFAULT NULL,
  `display_size` decimal(5,2) DEFAULT NULL,
  `existing_user` varchar(255) DEFAULT NULL,
  `existing_user_id` int(11) DEFAULT NULL,
  `existing_user_designation` varchar(255) DEFAULT NULL,
  `existing_dept` varchar(255) DEFAULT NULL,
  `existing_company` varchar(255) DEFAULT NULL,
  `purchased_for_user` varchar(255) DEFAULT NULL,
  `purchased_for_user_id` int(11) DEFAULT NULL,
  `replacement_warranty` varchar(50) DEFAULT NULL,
  `service_warranty` varchar(50) DEFAULT NULL,
  `servicing_date` date DEFAULT NULL,
  `replacement_cost` int(11) DEFAULT NULL,
  `h_w_replace_history` varchar(500) DEFAULT 'N/A',
  `motherboard` varchar(255) DEFAULT NULL,
  `existing_user_name` varchar(255) DEFAULT NULL,
  `purchased_for_dept` varchar(255) DEFAULT NULL,
  `type` varchar(50) DEFAULT NULL,
  `color_bw` varchar(50) DEFAULT NULL,
  `toner_cartiage` varchar(50) DEFAULT NULL,
  `purchase_for` varchar(100) DEFAULT NULL,
  `mode` varchar(255) DEFAULT NULL,
  `quantity` varchar(50) DEFAULT NULL,
  `assign_date` date DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `user_designation` varchar(32) DEFAULT NULL,
  `user_dept` varchar(40) DEFAULT NULL,
  `emp_id` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `location` varchar(255) DEFAULT NULL,
  `date_and_time` datetime DEFAULT current_timestamp(),
  `existing_section` varchar(255) DEFAULT NULL,
  `purchased_for_user_section` varchar(255) DEFAULT NULL,
  `purchased_for_user_company` varchar(255) DEFAULT NULL,
  `purchased_for_user_designation` text DEFAULT NULL,
  `assignment_type` varchar(50) DEFAULT 'employee',
  `assigned_department` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`purbani_serial_number`),
  UNIQUE KEY `purbani_serial_number` (`purbani_serial_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `scrap`
--

LOCK TABLES `scrap` WRITE;
/*!40000 ALTER TABLE `scrap` DISABLE KEYS */;
/*!40000 ALTER TABLE `scrap` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_in`
--

DROP TABLE IF EXISTS `stock_in`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_in` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `company_code` varchar(100) DEFAULT NULL,
  `unique_id` varchar(100) DEFAULT NULL,
  `sl_no` varchar(100) DEFAULT NULL,
  `purbani_serial_number` varchar(150) DEFAULT NULL,
  `product_serial_number` varchar(150) DEFAULT NULL,
  `brand_model` varchar(150) DEFAULT NULL,
  `specification` text DEFAULT NULL,
  `prd_serial_number` varchar(150) DEFAULT NULL,
  `sr_date` date DEFAULT NULL,
  `consignee_company` varchar(150) DEFAULT NULL,
  `challan_no` varchar(100) DEFAULT NULL,
  `purchase_from` varchar(150) DEFAULT NULL,
  `replacement_warranty` varchar(100) DEFAULT NULL,
  `service_warranty` varchar(100) DEFAULT NULL,
  `purchase_for_user` varchar(150) DEFAULT NULL,
  `purchased_for_user_id` varchar(100) DEFAULT NULL,
  `purchased_user_designation` varchar(150) DEFAULT NULL,
  `purchased_user_dept` varchar(150) DEFAULT NULL,
  `purchased_user_section` varchar(150) DEFAULT NULL,
  `existing_user_company` varchar(150) DEFAULT NULL,
  `present_status` varchar(100) DEFAULT NULL,
  `comments` text DEFAULT NULL,
  `product_prd_serial_number` varchar(150) DEFAULT NULL,
  `unit_price` decimal(12,2) DEFAULT 0.00,
  `total_cost` decimal(12,2) DEFAULT 0.00,
  `requisition_id` varchar(100) DEFAULT NULL,
  `requisition_item_id` int(11) DEFAULT NULL,
  `details_status` varchar(50) NOT NULL DEFAULT 'completed',
  `assigned_employee_id` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_stock_in_req` (`requisition_id`),
  KEY `idx_stock_in_req_item` (`requisition_item_id`),
  KEY `idx_stock_in_details_status` (`details_status`),
  KEY `idx_stock_in_assigned_emp` (`assigned_employee_id`)
) ENGINE=InnoDB AUTO_INCREMENT=136 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_in`
--

LOCK TABLES `stock_in` WRITE;
/*!40000 ALTER TABLE `stock_in` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `stock_in` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_in_documents`
--

DROP TABLE IF EXISTS `stock_in_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_in_documents` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `stock_in_id` int(11) NOT NULL,
  `document_type` varchar(100) NOT NULL DEFAULT 'Challan',
  `original_file_name` varchar(255) NOT NULL,
  `stored_file_name` varchar(255) NOT NULL,
  `file_extension` varchar(20) DEFAULT NULL,
  `mime_type` varchar(100) DEFAULT NULL,
  `file_size` bigint(20) DEFAULT 0,
  `file_path` varchar(500) DEFAULT NULL,
  `uploaded_by` varchar(100) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `remarks` text DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_stock_in_id` (`stock_in_id`),
  KEY `idx_status` (`status`),
  CONSTRAINT `fk_stock_in_documents_stock_in` FOREIGN KEY (`stock_in_id`) REFERENCES `stock_in` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=74 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_in_documents`
--

LOCK TABLES `stock_in_documents` WRITE;
/*!40000 ALTER TABLE `stock_in_documents` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `stock_in_documents` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_out`
--

DROP TABLE IF EXISTS `stock_out`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stock_out` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `out_date` date NOT NULL,
  `emp_id` varchar(100) NOT NULL,
  `remarks` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `company_code` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=47 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_out`
--

LOCK TABLES `stock_out` WRITE;
/*!40000 ALTER TABLE `stock_out` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `stock_out` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `system_info`
--

DROP TABLE IF EXISTS `system_info`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `system_info` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company` varchar(10) NOT NULL,
  `unique_code` varchar(50) DEFAULT NULL,
  `device_type` varchar(64) DEFAULT NULL,
  `brand_model` varchar(255) DEFAULT NULL,
  `specification` text DEFAULT NULL,
  `installed_services` varchar(64) DEFAULT NULL,
  `Host_name` varchar(64) DEFAULT NULL,
  `os_version` varchar(100) DEFAULT NULL,
  `ip_address` varchar(64) DEFAULT NULL,
  `mac_address` varchar(100) DEFAULT NULL,
  `gateway` varchar(64) DEFAULT NULL,
  `login_url` varchar(2083) DEFAULT NULL,
  `login_port` int(11) DEFAULT NULL,
  `ssh_port` int(11) DEFAULT NULL,
  `other_device_port` int(11) DEFAULT NULL,
  `login_user` varchar(64) DEFAULT NULL,
  `login_password` varchar(64) DEFAULT NULL,
  `vnc_password` varchar(64) DEFAULT NULL,
  `db_user` varchar(64) DEFAULT NULL,
  `db_password` varchar(64) DEFAULT NULL,
  `db_version` varchar(100) DEFAULT NULL,
  `wifi_ssid` varchar(100) DEFAULT NULL,
  `ssid_password` varchar(64) DEFAULT NULL,
  `wifi_ssid_5g` varchar(100) DEFAULT NULL,
  `ssid_password_5g` varchar(64) DEFAULT NULL,
  `wifi_mode` varchar(64) DEFAULT NULL,
  `installed_location` varchar(100) DEFAULT NULL,
  `present_condition` varchar(100) DEFAULT NULL,
  `p2p` varchar(500) DEFAULT NULL,
  `sn` varchar(500) DEFAULT NULL,
  `purbani_serial_number` varchar(100) DEFAULT NULL,
  `others_info` varchar(512) DEFAULT NULL,
  `remarks` varchar(512) DEFAULT NULL,
  `rack_number` varchar(255) DEFAULT NULL,
  `sdv` varchar(255) DEFAULT NULL,
  `motherboard` varchar(150) DEFAULT NULL,
  `processor` varchar(255) DEFAULT NULL,
  `ram` varchar(50) DEFAULT NULL,
  `ssd` varchar(50) DEFAULT NULL,
  `hdd` varchar(50) DEFAULT NULL,
  `nv` varchar(50) DEFAULT NULL,
  `display_size` varchar(50) DEFAULT NULL,
  `existing_user` varchar(150) DEFAULT NULL,
  `existing_user_id` varchar(100) DEFAULT NULL,
  `existing_dept` varchar(150) DEFAULT NULL,
  `existing_section` varchar(150) DEFAULT NULL,
  `existing_company` varchar(100) DEFAULT NULL,
  `existing_user_designation` varchar(150) DEFAULT NULL,
  `assign_date` date DEFAULT NULL,
  `installation_date` date DEFAULT NULL,
  `antivirus` varchar(100) DEFAULT NULL,
  `urbackup_status` varchar(50) DEFAULT NULL,
  `local_printer` varchar(50) DEFAULT NULL,
  `ups` varchar(50) DEFAULT NULL,
  `pabx_no` varchar(50) DEFAULT NULL,
  `printer_type` varchar(100) DEFAULT NULL,
  `color_bw` varchar(50) DEFAULT NULL,
  `toner_cartiage` varchar(100) DEFAULT NULL,
  `last_repairing_date` date DEFAULT NULL,
  `last_repairing_parts` varchar(255) DEFAULT NULL,
  `new_purchase_parts` varchar(255) DEFAULT NULL,
  `last_repairing_cost` decimal(12,2) DEFAULT NULL,
  `total_repairing_cost` decimal(12,2) DEFAULT NULL,
  `replacement_cost` decimal(12,2) DEFAULT NULL,
  `h_w_replace_history` text DEFAULT NULL,
  `repair_count` int(11) DEFAULT NULL,
  `servicing_date` date DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `system_info`
--

LOCK TABLES `system_info` WRITE;
/*!40000 ALTER TABLE `system_info` DISABLE KEYS */;
/*!40000 ALTER TABLE `system_info` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transfer_history`
--

DROP TABLE IF EXISTS `transfer_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transfer_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transfer_date` timestamp NULL DEFAULT current_timestamp(),
  `from_company_code` varchar(100) DEFAULT NULL,
  `to_location` varchar(100) DEFAULT NULL,
  `category` varchar(255) NOT NULL,
  `purbani_serial_number` varchar(50) NOT NULL,
  `serial_no` int(11) NOT NULL,
  `emp_id` int(11) NOT NULL,
  `transfer_datetime` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=95 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_history`
--

LOCK TABLES `transfer_history` WRITE;
/*!40000 ALTER TABLE `transfer_history` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `transfer_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `upload_history`
--

DROP TABLE IF EXISTS `upload_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `upload_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `file_name` varchar(255) NOT NULL,
  `uploaded_by` varchar(50) NOT NULL,
  `upload_time` timestamp NOT NULL DEFAULT current_timestamp(),
  `category` varchar(50) NOT NULL,
  `total_rows` int(11) NOT NULL,
  `inserted_rows` int(11) NOT NULL,
  `skipped_rows` int(11) NOT NULL,
  `failed_rows` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=171 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `upload_history`
--

LOCK TABLES `upload_history` WRITE;
/*!40000 ALTER TABLE `upload_history` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `upload_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_history`
--

DROP TABLE IF EXISTS `user_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `emp_id` varchar(100) DEFAULT NULL,
  `emp_name` varchar(255) DEFAULT NULL,
  `designation` varchar(255) DEFAULT NULL,
  `department` varchar(255) DEFAULT NULL,
  `resign_date` date DEFAULT NULL,
  `last_working_date` date DEFAULT NULL,
  `device_category` varchar(100) DEFAULT NULL,
  `purbani_serial_number` varchar(100) DEFAULT NULL,
  `original_prd_serial_number` varchar(255) DEFAULT NULL,
  `clearance_date` datetime DEFAULT current_timestamp(),
  `return_status` varchar(100) DEFAULT NULL,
  `item_condition` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_history`
--

LOCK TABLES `user_history` WRITE;
/*!40000 ALTER TABLE `user_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_logs`
--

DROP TABLE IF EXISTS `user_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `emp_id` varchar(50) NOT NULL,
  `user_name` varchar(150) DEFAULT NULL,
  `role` varchar(50) NOT NULL DEFAULT 'User',
  `company_code` varchar(50) DEFAULT NULL,
  `action_type` varchar(50) NOT NULL DEFAULT 'Login',
  `description` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_emp` (`emp_id`),
  KEY `idx_company` (`company_code`),
  KEY `idx_action` (`action_type`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=321 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_logs`
--

LOCK TABLES `user_logs` WRITE;
/*!40000 ALTER TABLE `user_logs` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `user_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `emp_id` int(11) DEFAULT NULL,
  `name` varchar(100) NOT NULL,
  `designation` varchar(100) DEFAULT NULL,
  `department` varchar(100) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','moderator') NOT NULL DEFAULT 'moderator',
  `factory_name` varchar(50) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_users_emp_id` (`emp_id`),
  CONSTRAINT `fk_users_emp_id` FOREIGN KEY (`emp_id`) REFERENCES `employee_info` (`emp_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=138 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
-- Runtime data omitted from the repository baseline.

/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping events for database 'inventory_db'
--

--
-- Dumping routines for database 'inventory_db'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-10-05 14:03:20
