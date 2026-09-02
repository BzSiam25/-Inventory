-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: 127.0.0.1    Database: inventory_db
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
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admin`
--

LOCK TABLES `admin` WRITE;
/*!40000 ALTER TABLE `admin` DISABLE KEYS */;
INSERT INTO `admin` VALUES (1,'12000130','Abu Hena ','123','2024-11-24 09:04:51','2025-04-30 05:49:04'),(8,'200','Test1','test123','2025-09-16 06:41:39','2025-09-16 06:41:39'),(9,'300','Test2','test123','2025-09-20 07:03:14','2025-09-20 07:03:14'),(11,'17009464','Nusrat','123','2025-09-21 07:57:47','2025-09-21 07:57:47'),(12,'2026','Admin User','123456','2026-07-04 09:51:48','2026-07-04 09:51:48'),(13,'2002','nodi','12345','2026-07-22 10:10:01','2026-07-22 10:10:01');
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
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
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
  `custom_fields` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`custom_fields`)),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_assets_category_id` (`category_id`),
  CONSTRAINT `fk_assets_category_id` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5842 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `assets`
--

LOCK TABLES `assets` WRITE;
/*!40000 ALTER TABLE `assets` DISABLE KEYS */;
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
) ENGINE=MyISAM AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `branch_stocks`
--

LOCK TABLES `branch_stocks` WRITE;
/*!40000 ALTER TABLE `branch_stocks` DISABLE KEYS */;
INSERT INTO `branch_stocks` VALUES (1,1,'HO',18,'2026-07-23 09:08:41'),(2,3,'HO',21,'2026-07-28 08:33:54'),(3,4,'HO',3,'2026-07-28 10:57:27'),(4,5,'HO',4,'2026-08-01 04:21:08'),(5,6,'HO',17,'2026-08-04 05:36:54'),(6,8,'HO',5,'2026-08-06 06:39:58'),(7,9,'HO',7,'2026-08-11 08:52:37');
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
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES (1,'Server','server','fas fa-server','active'),(2,'Laptop','laptop','fas fa-laptop','active'),(3,'Desktop-PC','desktop_pc','fas fa-desktop','active'),(4,'Printer','printer','fas fa-print','active'),(5,'Scanner','scanner','fas fa-qrcode','active'),(6,'Router and AP','router_and_ap','fas fa-wifi','active'),(7,'Switch','switch','fas fa-exchange-alt','active'),(8,'Photocopier','photocopier','fas fa-copy','active'),(9,'DVR-NVR','dvr_nvr','fas fa-video','active'),(10,'CCTV Camera','cctv','fas fa-camera','active'),(11,'Projector','projector','fas fa-film','active'),(12,'PABX','pabx','fas fa-phone','active'),(13,'Attendance Device','attendance_device','fas fa-fingerprint','active'),(14,'Accessories and Others','accessories_and_others','fas fa-tools','active'),(15,'Smart TV','smart-tv','fas fa-tags','active'),(16,'Cooling fan','cooling-fan','fas fa-tags','active'),(17,'Robotic Cat','robotic-cat','fas fa-tags','active');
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
INSERT INTO `companies` VALUES (1,'HO','Head Office','Purbani Group Head Office, Dhaka',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(2,'STML','Shohagpur Textiles Mills LTD.','Shohagpur Textiles Mills Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(3,'KSML','Karim Spinning Mills LTD.','Karim Spinning Mills Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(4,'KTL','Karim Textile LTD.','Karim Textile Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(5,'PFL','Purbani Fabrics LTD.','Purbani Fabrics Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(6,'PYDL','Purbani Yarn Dyeing LTD.','Purbani Yarn Dyeing Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(7,'PRSL','Purbani Rotor Spinning LTD.','Purbani Rotor Spinning Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(8,'PSSL','Purbani Synthetic Spinning LTD.','Purbani Synthetic Spinning Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(9,'PFS','Purbani Fashion LTD.','Purbani Fashion Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(11,'ASDF','dsfgbsdfb','sdfbsdfb','sdfbsdn','','rtgjhnmern',1,'2026-09-02 08:59:40','2026-09-02 09:20:14'),(12,'BH','Baridhara Home','Bashundhara Residential area','','','',1,'2026-09-02 09:10:25','2026-09-02 09:26:07');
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
  `table_name` varchar(64) NOT NULL,
  `column_name` varchar(64) NOT NULL,
  `label` varchar(255) NOT NULL,
  `data_type` enum('text','number','date') NOT NULL DEFAULT 'text',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_table_column` (`table_name`,`column_name`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `custom_columns`
--

LOCK TABLES `custom_columns` WRITE;
/*!40000 ALTER TABLE `custom_columns` DISABLE KEYS */;
INSERT INTO `custom_columns` VALUES (4,'laptop','old_user','old user','text','2026-08-06 07:02:37');
/*!40000 ALTER TABLE `custom_columns` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `dynamic_requisition_items`
--

DROP TABLE IF EXISTS `dynamic_requisition_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dynamic_requisition_items` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `requisition_id` varchar(50) NOT NULL COMMENT 'References product_requisition.requisition_id',
  `item_category` varchar(100) DEFAULT NULL COMMENT 'Category of the item',
  `item_name` varchar(150) NOT NULL,
  `specification` text DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `unit` varchar(20) DEFAULT 'pcs' COMMENT 'Unit of measurement (e.g., pcs, kg, box)',
  `estimated_cost` decimal(10,2) DEFAULT NULL COMMENT 'Estimated cost per unit',
  `purpose_reason` text DEFAULT NULL,
  `status` enum('Pending','Approved','Rejected','Procured') DEFAULT 'Pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_requisition_id` (`requisition_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Stores multiple items for a single product requisition';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `dynamic_requisition_items`
--

LOCK TABLES `dynamic_requisition_items` WRITE;
/*!40000 ALTER TABLE `dynamic_requisition_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `dynamic_requisition_items` ENABLE KEYS */;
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
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `edit_history`
--

LOCK TABLES `edit_history` WRITE;
/*!40000 ALTER TABLE `edit_history` DISABLE KEYS */;
INSERT INTO `edit_history` VALUES (3,'laptop','HO-LP-1','HO','{\"company_code\":\"HO\",\"unique_code\":\"LP\",\"serial_no\":\"1\",\"purbani_serial_number\":\"HO-LP-1\",\"item_name\":\"Laptop\",\"prd_serial_number\":\"PF17EWAQL\",\"brand_model\":\"ASUS Notebook X456 U\",\"processor\":\"Intel Core i5-8250U 1.60 GHz\",\"ram\":\"\",\"nv\":\"\",\"ssd\":\"\",\"hdd\":\"HDD 500 GB\",\"display_size\":\"0.00\",\"existing_user\":\"\",\"existing_user_id\":null,\"existing_user_designation\":\"\",\"existing_dept\":\"\",\"existing_company\":\"\",\"purchased_for_user\":\"Sharif Razi Al Mahmud\",\"purchased_for_user_id\":null,\"purchased_for_dept\":\"\",\"purchase_date\":\"0000-00-00\",\"replacement_warranty\":\"43392\",\"service_warranty\":\"\",\"purchase_from_vendor\":\"\",\"present_condition\":\"Out of Order\",\"servicing_date\":\"0000-00-00\",\"comments\":\"Old User: Md. Abu Hena Mostafa Kamal, 12000130, Manager-IT, IT, Head Office\",\"emp_id\":\"2026\",\"h_w_replace_history\":\"\",\"delete_flag\":\"0\",\"transfer_flag\":\"0\",\"scrap_flag\":\"0\",\"location\":null,\"date_and_time\":\"2026-08-04 15:46:12\",\"existing_section\":\"\",\"purchased_for_user_section\":\"\",\"purchased_for_user_company\":\"\",\"return_status\":null,\"item_condition\":null,\"old_user\":\"mr.xyz\"}','{\"company_code\":\"HO\",\"unique_code\":\"LP\",\"serial_no\":\"1\",\"purbani_serial_number\":\"HO-LP-1\",\"item_name\":\"Laptop\",\"prd_serial_number\":\"PF17EWAQL\",\"brand_model\":\"ASUS Notebook X456 U\",\"processor\":\"Intel Core i5-8250U 1.60 GHz\",\"ram\":\"\",\"nv\":\"\",\"ssd\":\"\",\"hdd\":\"HDD 500 GB\",\"display_size\":\"0.00\",\"existing_user\":\"\",\"existing_user_id\":\"\",\"existing_user_designation\":\"\",\"existing_section\":\"\",\"existing_dept\":\"\",\"existing_company\":\"\",\"purchased_for_user\":\"Sharif Razi Al Mahmud\",\"purchased_for_user_id\":\"\",\"purchased_for_user_section\":\"\",\"purchased_for_user_company\":\"\",\"purchased_for_dept\":\"\",\"purchase_date\":\"\",\"replacement_warranty\":\"43392\",\"service_warranty\":\"\",\"purchase_from_vendor\":\"\",\"present_condition\":\"Out of Order\",\"servicing_date\":\"\",\"existing_hw_history\":\"\",\"h_w_replace_history\":\"\",\"comments\":\"Old User: Md. Abu Hena Mostafa Kamal, 12000130, Manager-IT, IT, Head Office\",\"old_user\":\"\"}','purchase_date, servicing_date, old_user','2026','2026-08-06 07:03:27'),(4,'laptop','HO-LP-5','HO','{\"company_code\":\"HO\",\"unique_code\":\"LP\",\"serial_no\":\"5\",\"purbani_serial_number\":\"HO-LP-5\",\"item_name\":\"Laptop\",\"prd_serial_number\":\"27507680 7000511\",\"brand_model\":\"Sony Vaio Notebook\",\"processor\":\"Intel core 2Duo P9700(2.80GHz)\",\"ram\":\"6GB\",\"nv\":\"\",\"ssd\":\"\",\"hdd\":\"320GB\",\"display_size\":\"13.00\",\"existing_user\":\"Md. Shakhawat Hossain\",\"existing_user_id\":\"12000129\",\"existing_user_designation\":\"Sr. Manager\",\"existing_dept\":\"IT\",\"existing_company\":\"Head Office\",\"purchased_for_user\":\"Md. Shakhawat Hossain\",\"purchased_for_user_id\":\"12000129\",\"purchased_for_dept\":\"IT\",\"purchase_date\":null,\"replacement_warranty\":\"\",\"service_warranty\":\"\",\"purchase_from_vendor\":\"\",\"present_condition\":\"Out of Order\",\"servicing_date\":null,\"comments\":\"\",\"emp_id\":\"2026\",\"h_w_replace_history\":\"N\\/A\",\"delete_flag\":\"0\",\"transfer_flag\":\"0\",\"scrap_flag\":\"0\",\"location\":\"HO-1st Floor\",\"date_and_time\":\"2026-08-08 11:21:20\",\"existing_section\":null,\"purchased_for_user_section\":null,\"purchased_for_user_company\":\"\",\"return_status\":null,\"item_condition\":null,\"old_user\":null}','{\"company_code\":\"HO\",\"unique_code\":\"LP\",\"serial_no\":\"5\",\"purbani_serial_number\":\"HO-LP-5\",\"prd_serial_number\":\"27507680 7000511\",\"item_name\":\"Laptop\",\"brand_model\":\"Sony Vaio Notebook\",\"processor\":\"Intel core 2Duo P9700(2.80GHz)\",\"ram\":\"8GB\",\"nv\":\"\",\"ssd\":\"\",\"hdd\":\"320GB\",\"display_size\":\"13.00\",\"existing_user\":\"Md. Shakhawat Hossain\",\"existing_user_id\":\"12000129\",\"existing_user_designation\":\"Sr. Manager\",\"existing_section\":\"\",\"existing_dept\":\"IT\",\"existing_company\":\"Head Office\",\"purchased_for_user\":\"Md. Shakhawat Hossain\",\"purchased_for_user_id\":\"12000129\",\"purchased_for_user_section\":\"\",\"purchased_for_user_company\":\"\",\"purchased_for_dept\":\"IT\",\"purchase_date\":\"\",\"replacement_warranty\":\"\",\"service_warranty\":\"\",\"purchase_from_vendor\":\"\",\"present_condition\":\"Out of Order\",\"servicing_date\":\"\",\"comments\":\"\",\"old_user\":\"\",\"editable_hw_entry\":\"\",\"existing_hw_history\":\"N\\/A\",\"last_entry_date\":\"\",\"h_w_replace_history\":\"\"}','ram','2026','2026-08-09 09:22:42'),(5,'printer','HO-PRNT-13','HO','{\"company_code\":\"HO\",\"unique_code\":\"PRNT\",\"serial_no\":\"13\",\"purbani_serial_number\":\"HO-PRNT-13\",\"item_name\":\"Canon\",\"brand_model\":\"Canon\",\"specification\":\"Canon E500\",\"prd_serial_number\":\"LHFA56624\",\"existing_user\":null,\"user_designation\":null,\"existing_dept\":null,\"type\":null,\"color_bw\":\"Color\",\"toner_cartiage\":null,\"purchase_from\":null,\"purchase_date\":null,\"warranty_period\":null,\"present_condition\":\"Out of Order\",\"installed_location\":null,\"comments\":\"Sold\",\"created_at\":\"2026-08-04 15:47:47\",\"updated_at\":\"2026-08-06 16:11:19\",\"emp_id\":\"2026\",\"delete_flag\":\"0\",\"transfer_flag\":\"0\",\"scrap_flag\":\"0\",\"location\":null,\"date_and_time\":\"2026-08-04 15:47:47\",\"assignment_type\":\"employee\",\"assigned_department\":null,\"existing_user_id\":null}','{\"company_code\":\"HO\",\"unique_code\":\"PRNT\",\"serial_no\":\"13\",\"purbani_serial_number\":\"HO-PRNT-13\",\"prd_serial_number\":\"LHFA56624\",\"item_name\":\"Canon\",\"brand_model\":\"Canon\",\"specification\":\"Canon E500\",\"assignment_type\":\"employee\",\"existing_user_id\":\"\",\"existing_user\":\"\",\"user_designation\":\"\",\"assigned_department\":\"\",\"existing_dept\":\"\",\"type\":\"\",\"color_bw\":\"Color\",\"toner_cartiage\":\"\",\"purchase_from\":\"\",\"purchase_date\":\"\",\"warranty_period\":\"\",\"present_condition\":\"stock out\",\"installed_location\":\"\",\"comments\":\"Sold\"}','present_condition','2026','2026-08-09 09:30:07');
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
) ENGINE=InnoDB AUTO_INCREMENT=1016 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `email_info`
--

LOCK TABLES `email_info` WRITE;
/*!40000 ALTER TABLE `email_info` DISABLE KEYS */;
INSERT INTO `email_info` VALUES (814,'HO','rkbanik@purbanigroup.com',NULL,'Ram Krishna Banik','Sr. AGM','Procurement','Foreign',11000101,NULL,'2026-08-06 16:22:02'),(815,'HO','aminul.pro@purbanigroup.com',NULL,'Aminul Islam','Manager','Procurement','Local',11000102,NULL,'2026-08-06 16:22:02'),(816,'HO','sm.alamin@purbanigroup.com',NULL,'S.M. All Amin','Asst. Manager','Procurement','Foreign',11000105,NULL,'2026-08-06 16:22:02'),(817,'HO','md.nurullah@purbanigroup.com',NULL,'Md. Narullah','Sr. Executive','Procurement','Local',11000106,NULL,'2026-08-06 16:22:02'),(818,'HO','shohidul.islam@purbanigroup.com',NULL,'Md. Shohidul  Islam','DGM (Legal)','Finance & Accounts','Legal',11000109,NULL,'2026-08-06 16:22:02'),(819,'HO','mamazid@purbanigroup.com',NULL,'M. Anowarul Mazid (Maruf)','Dy. Manager','Finance & Accounts','Legal',11000110,NULL,'2026-08-06 16:22:02'),(820,'HO','delowara.begam@purbanigroup.com',NULL,'Delowara Begam','Manager','Finance & Accounts','Collection & Credit Manag',11000112,NULL,'2026-08-06 16:22:02'),(821,'HO','kjahan@purbanigroup.com',NULL,'Kaiysher Jahan','Asst. Manager','Marketing','In House Documentation',11000113,NULL,'2026-08-06 16:22:02'),(822,'HO','bulbulahmmed@purbanigroup.com',NULL,'Bulbul Ahmmed','AGM','Marketing','Yarn Sales',11000114,NULL,'2026-08-06 16:22:02'),(823,'HO','manjurul.hasan@purbanigroup.com',NULL,'Md. Manjurul Hasan','Asst. Manager','Finance & Accounts','Collection & Credit Manag',11000115,NULL,'2026-08-06 16:22:02'),(824,'HO','smrithy.akter@purbanigroup.com',NULL,'Smrithy Akter','Sr. Executive','Marketing','In House Documentation',11000116,NULL,'2026-08-06 16:22:02'),(825,'HO','shakil.bhuiyan@purbanigroup.com',NULL,'Md. Shakil Bhuiyan','Manager','Marketing','Yarn Sales',11000117,NULL,'2026-08-06 16:22:02'),(826,'HO','N/A',NULL,'Md. Jahidul Islam','Supervisor','Marketing','Despatch',11000118,NULL,'2026-08-06 16:22:02'),(827,'HO','N/A',NULL,'Ayesha Khatun Lucky','Sr. Officer','HR & Administration','Admin',11000122,NULL,'2026-08-06 16:22:02'),(828,'HO','N/A',NULL,'Debasis Kumar Chakroborti','Officer','HR & Administration','Transport',11000123,NULL,'2026-08-06 16:22:02'),(829,'HO','N/A',NULL,'Monzurul Haque','Sr. Driver','HR & Administration','Transport',11000125,NULL,'2026-08-06 16:22:02'),(830,'HO','N/A',NULL,'Md. Jahangir Alam','Sr. Driver','HR & Administration','Transport',11000127,NULL,'2026-08-06 16:22:02'),(831,'HO','elias.it@purbanigroup.com',NULL,'Md. Elyas Sarder','Sr. IT Assistant','HR & Administration','IT',11000129,NULL,'2026-08-06 16:22:02'),(832,'HO','N/A',NULL,'Md. Rubel Hossain','Driver','HR & Administration','Transport',11000134,NULL,'2026-08-06 16:22:02'),(833,'HO','abkhan@purbanigroup.com',NULL,'Abdul Baten Khan','Sr. Manager','HR & Administration','Admin',11001821,NULL,'2026-08-06 16:22:02'),(834,'HO','abdul.mannan@purbanigroup.com',NULL,'Abdul Mannan Sarker','Asst. Manager (PA to Chairman)','HR & Administration','General',11001844,NULL,'2026-08-06 16:22:02'),(835,'HO','N/A',NULL,'Md. Zakir Hossain','Driver','HR & Administration','Transport',11001850,NULL,'2026-08-06 16:22:02'),(836,'HO','goutam@purbanigroup.com',NULL,'Goutam Mitra','Sr. DGM','Marketing','Yarn Sales',11003337,NULL,'2026-08-06 16:22:02'),(837,'HO','N/A',NULL,'Omar Faruk','Supervisor','Marketing','Despatch',11004250,NULL,'2026-08-06 16:22:02'),(838,'HO','N/A',NULL,'Feroj Miah','Sr. Procurement Asst.','Marketing','Despatch',11005338,NULL,'2026-08-06 16:22:02'),(839,'HO','sumsul.islam@purbanigroup.com',NULL,'Sumsul Islam','Asst. Manager','Procurement','Foreign',11005955,NULL,'2026-08-06 16:22:02'),(840,'HO','N/A',NULL,'Palas Sheil','Driver','HR & Administration','Transport',11006319,NULL,'2026-08-06 16:22:02'),(841,'HO','N/A',NULL,'Sharif Molla','Peon','HR & Administration','Admin',11006613,NULL,'2026-08-06 16:22:02'),(842,'HO','N/A',NULL,'Md. Ibrahim Hossen','Peon','HR & Administration','Admin',11006614,NULL,'2026-08-06 16:22:02'),(843,'HO','sakib.aud@purbanigroup.com',NULL,'Md. Sakib Rayhan','Sr. Officer','Internal Audit','Internal Audit',11006805,NULL,'2026-08-06 16:22:02'),(844,'HO','N/A',NULL,'Asma Begum','Cleaner','HR & Administration','Admin',11007439,NULL,'2026-08-06 16:22:02'),(845,'HO','nafis.hr@purbanigroup.com',NULL,'Nafis Al Farhan','Officer','HR & Administration','HR',11008530,NULL,'2026-08-06 16:22:02'),(846,'HO','N/A',NULL,'Badsha Bulbul','Driver','HR & Administration','Transport',11008531,NULL,'2026-08-06 16:22:02'),(847,'HO','zarzis.aud@purbanigroup.com',NULL,'Md. Zarzis Hossain','AGM','Internal Audit','Internal Audit',11008641,NULL,'2026-08-06 16:22:02'),(848,'HO','N/A',NULL,'Md. Masud Rana','Messenger','Marketing','Despatch',11008918,NULL,'2026-08-06 16:22:02'),(849,'HO','mahbubul.islam@purbanigroup.com',NULL,'Mahbubul Islam Ripon','Manager','Procurement','Local',12000104,NULL,'2026-08-06 16:22:02'),(850,'HO','sheuli.roy@purbanigroup.com',NULL,'Sheuli Roy','Executive','Procurement','Local',12000105,NULL,'2026-08-06 16:22:02'),(851,'HO','subrata_ch@purbanigroup.com',NULL,'Subrata Chowdhury','Assistant General Manager','Finance & Accounts','Accounts',12000109,NULL,'2026-08-06 16:22:02'),(852,'HO','kajol.chowdhury@purbanigroup.com',NULL,'M. H. Chowdhury (Kajol)','Dy. Manager','Finance & Accounts','Finance',12000110,NULL,'2026-08-06 16:22:02'),(853,'HO','shafiul.alam@purbanigroup.com',NULL,'Md. Shafiul Alam','Deputy Manager','Finance & Accounts','Finance',12000111,NULL,'2026-08-06 16:22:02'),(854,'HO','mozaharul.islam@purbanigroup.com',NULL,'Md. Mozaharul  Islam','Executive','Finance & Accounts','Accounts',12000117,NULL,'2026-08-06 16:22:02'),(855,'HO','shahinksml@purbanigroup.com',NULL,'Md. Shahin','Sr. Manager','Finance & Accounts','Collection & Credit Manag',12000118,NULL,'2026-08-06 16:22:02'),(856,'HO','nur.alam@purbanigroup.com',NULL,'Md. Nur Alam Siddique','Sr. Officer','Marketing','Despatch',12000120,NULL,'2026-08-06 16:22:02'),(857,'HO','hasan.rahman@purbanigroup.com',NULL,'Hasan-Al- Rahman','Executive','Finance & Accounts','Collection & Credit Manag',12000121,NULL,'2026-08-06 16:22:02'),(858,'HO','ali.ansar@purbanigroup.com',NULL,'Md. Ali Ansar','Sr. Executive','Finance & Accounts','Collection & Credit Manag',12000122,NULL,'2026-08-06 16:22:02'),(859,'HO','abdul.hannan@purbanigroup.com',NULL,'Md. Abdul Hannan Miah','Executive','Finance & Accounts','Collection & Credit Manag',12000124,NULL,'2026-08-06 16:22:02'),(860,'HO','N/A',NULL,'Md. Kabir Hossain','Sr. Supervisor','HR & Administration','Admin',12000127,NULL,'2026-08-06 16:22:02'),(861,'HO','N/A',NULL,'Kazi Salauddin','Sr. Driver','HR & Administration','Transport',12000128,NULL,'2026-08-06 16:22:02'),(862,'HO','shakhawat@purbanigroup.com',NULL,'Md. Shakhawat Hossain','Sr. Manager','HR & Administration','IT',12000129,NULL,'2026-08-06 16:22:02'),(863,'HO','abuhena@purbanigroup.com',NULL,'Md. Abu Hena Mostafa Kamal','Manager','HR & Administration','IT',12000130,NULL,'2026-08-06 16:22:02'),(864,'HO','sagar@purbanigroup.com',NULL,'Md. Sarjamin Sagar','Senior Manager','HR & Administration','Civil',12000131,NULL,'2026-08-06 16:22:02'),(865,'HO','zahidul.islam@purbanigroup.com',NULL,'Md. Zahidul Islam','Sr. Officer','Procurement','Foreign',12000132,NULL,'2026-08-06 16:22:02'),(866,'HO','shaila.samad@purbanigroup.com',NULL,'Shaila Samad','Sr. Officer','HR & Administration','Admin',12000133,NULL,'2026-08-06 16:22:02'),(867,'HO','roselim.dipika@purbanigroup.com',NULL,'Roselim Dipika Baroi','Front Desk Executive','HR & Administration','Admin',12000134,NULL,'2026-08-06 16:22:02'),(868,'HO','kamal.thander@purbanigroup.com',NULL,'Kamal Hossain Thander','Sr. Executive','HR & Administration','HR',12000137,NULL,'2026-08-06 16:22:02'),(869,'HO','N/A',NULL,'Md. Farhad Hossain (Farid)','Peon','HR & Administration','Admin',12000139,NULL,'2026-08-06 16:22:02'),(870,'HO','mohammad.hossain@purbanigroup.com',NULL,'Mohammad Hossain','Deputy Manager','Finance & Accounts','Legal',12001666,NULL,'2026-08-06 16:22:02'),(871,'HO','shoaib.hossain@purbanigroup.com',NULL,'Shoaib Hossain','Sr. Officer','Finance & Accounts','Legal',12003059,NULL,'2026-08-06 16:22:02'),(872,'HO','shahrier.civil@purbanigroup.com',NULL,'A. M. Shahrier','Assistant Manager','HR & Administration','Civil',12004487,NULL,'2026-08-06 16:22:02'),(873,'HO','mehedi.audit@purbanigroup.com',NULL,'Sheikh Mehedi Hasan','Officer','Internal Audit','Internal Audit',12004494,NULL,'2026-08-06 16:22:02'),(874,'HO','N/A',NULL,'Md. Rafiur Rahman','Messenger','Marketing','Despatch',12004703,NULL,'2026-08-06 16:22:02'),(875,'HO','anika.fin@purbanigroup.com',NULL,'Afifa Hossain Anika','Asst. Officer','Finance & Accounts','Accounts',12004853,NULL,'2026-08-06 16:22:02'),(876,'HO','anika.fin@purbanigroup.com',NULL,'Md. Nazmul Hossain','Asst. Officer','Internal Audit','Internal Audit',12005080,NULL,'2026-08-06 16:22:02'),(877,'HO','mithun.pro@purbanigroup.com',NULL,'Mithun Roy','Sr. Officer','Procurement','Local',12005370,NULL,'2026-08-06 16:22:02'),(878,'HO','nure.alom@purbanigroup.com',NULL,'Md. Nurealam Siddki','Assistant General Manager','Procurement','Foreign',12005683,NULL,'2026-08-06 16:22:02'),(879,'HO','islam.khokon@purbanigroup.com',NULL,'Md. Monirul Islam (Khokon)','Asst. Manager','Finance & Accounts','Collection & Credit Manag',13000100,NULL,'2026-08-06 16:22:02'),(880,'HO','nizam.uddin@purbanigroup.com',NULL,'Md. Nizam Uddin','Sr. Officer','Procurement','Local',13000101,NULL,'2026-08-06 16:22:02'),(881,'HO','shafayat.hossain@purbanigroup.com',NULL,'Md. Shafayat Hossain','Officer','Procurement','Local',13000102,NULL,'2026-08-06 16:22:02'),(882,'HO','golam.hossain@purbanigroup.com',NULL,'Md. Golam Hossain','Executive','Marketing','In House Documentation',13000108,NULL,'2026-08-06 16:22:02'),(883,'HO','hosne.aktar@purbanigroup.com',NULL,'Hosne Aktar Swapna','Sr. Officer','Finance & Accounts','Collection & Credit Manag',13000592,NULL,'2026-08-06 16:22:02'),(884,'HO','mokter.hossain@purbanigroup.com',NULL,'Md. Mokter Hossain','Executive','HR & Administration','Civil',13001248,NULL,'2026-08-06 16:22:02'),(885,'HO','N/A',NULL,'Suruzul Jamader','Driver','HR & Administration','Transport',13001249,NULL,'2026-08-06 16:22:02'),(886,'HO','hh.imtiaz@purbanigroup.com',NULL,'Habibul Hasan Imtiaz','Sr. Executive','Finance & Accounts','Accounts',13001422,NULL,'2026-08-06 16:22:02'),(887,'HO','rezaur.hr@purbanigoup.com',NULL,'Md. Rezaur Rahman','Dy. Manager','HR & Administration','HR',13001429,NULL,'2026-08-06 16:22:02'),(888,'HO','ijajcma@purbanigroup.com',NULL,'Md. Ijajul Karim','Sr. Deputy General Manager','Finance & Accounts','Accounts',14000100,NULL,'2026-08-06 16:22:02'),(889,'HO','serajul.islam@purbanigroup.com',NULL,'Serajul Islam','Sr. Manager','Finance & Accounts','Accounts',14000102,NULL,'2026-08-06 16:22:02'),(890,'HO','kundal.baidya@purbanigroup.com',NULL,'Kundal Baidya','Manager','Finance & Accounts','Accounts',14000103,NULL,'2026-08-06 16:22:02'),(891,'HO','istiaque_ahmmed@purbanigroup.com',NULL,'Sheikh Md. Istiaque Ahmmed','Manager','Marketing','Yarn Sales',14000105,NULL,'2026-08-06 16:22:02'),(892,'HO','zakir.pro@purbanigroup.com',NULL,'Md. Zakir Hossain','Asst. Officer','Procurement','Local',14000106,NULL,'2026-08-06 16:22:02'),(893,'HO','abdur.razzak@purbanigroup.com',NULL,'Md. Abdur  Razzak','Executive','Finance & Accounts','Collection & Credit Manag',14000107,NULL,'2026-08-06 16:22:02'),(894,'HO','kazi.aminul@purbanigroup.com',NULL,'Kazi Aminul Islam','Senior Supervisor','Finance & Accounts','Finance',14000109,NULL,'2026-08-06 16:22:02'),(895,'HO','N/A',NULL,'Md. Tipu Sultan','Peon','HR & Administration','Admin',14000110,NULL,'2026-08-06 16:22:02'),(896,'HO','dewan.ahmed@purbanigroup.com',NULL,'Dewan Salimuddin Ahmed','Sr. Manager','HR & Administration','General',14000111,NULL,'2026-08-06 16:22:02'),(897,'HO','fahmid.aud@purbanigroup.com',NULL,'Md. Fahmid Hasan Chowdhury','Asst. Manager','Internal Audit','Internal Audit',14000114,NULL,'2026-08-06 16:22:02'),(898,'HO','akter.hossain@purbanigroup.com',NULL,'Md. Akter Hossain','Senior Manager (Marketing Yarn)','Marketing','Yarn Sales',14000190,NULL,'2026-08-06 16:22:02'),(899,'HO','N/A',NULL,'Aslam Sheikh','Driver','HR & Administration','Transport',14001348,NULL,'2026-08-06 16:22:02'),(900,'HO','N/A',NULL,'Parvin Mahbub','Cleaner','HR & Administration','Admin',14002068,NULL,'2026-08-06 16:22:02'),(901,'HO','N/A',NULL,'Nasirul Islam','Driver','HR & Administration','Transport',14002583,NULL,'2026-08-06 16:22:02'),(902,'HO','N/A',NULL,'Md. Jamal Khan','Driver','HR & Administration','Admin',14003125,NULL,'2026-08-06 16:22:02'),(903,'HO','rokon.uddin@purbanigroup.com',NULL,'Md. Rokon Uddin','Dy. Manager','Procurement','Local',15000101,NULL,'2026-08-06 16:22:02'),(904,'HO','mrbmilad@purbanigroup.com',NULL,'Mushfiqur Rahman Bhuiyan','AGM','Finance & Accounts','Treasurey',15000102,NULL,'2026-08-06 16:22:02'),(905,'HO','mamun.cp@purbanigroup.com',NULL,'Mohammad Ali','Sr. AGM','Finance & Accounts','Finance',15000103,NULL,'2026-08-06 16:22:02'),(906,'HO','mofidul.islam@purbanigroup.com',NULL,'Mofidul Islam','Manager','Finance & Accounts','Finance',15000104,NULL,'2026-08-06 16:22:02'),(907,'HO','abu.syed@purbanigroup.com',NULL,'Abu Syed','Manager','Finance & Accounts','Accounts',15000105,NULL,'2026-08-06 16:22:02'),(908,'HO','shaidur.rahaman@purbanigroup.com',NULL,'Shaidur Rahaman  Sajeeb','Officer','Finance & Accounts','Collection & Credit Manag',15000107,NULL,'2026-08-06 16:22:02'),(909,'HO','abu.halim@purbanigroup.com',NULL,'Abu Halim','Sr. Executive','Finance & Accounts','Collection & Credit Manag',15000110,NULL,'2026-08-06 16:22:02'),(910,'HO','monzurul.ehsan@purbanigroup.com',NULL,'Md. Monjurul Ehsan Bhuyan','Sr. Executive','Finance & Accounts','Collection & Credit Manag',15000115,NULL,'2026-08-06 16:22:02'),(911,'HO','robi.islam@purbanigroup.com',NULL,'Rafiqul Islam  Robi','Officer','HR & Administration','Admin',15000116,NULL,'2026-08-06 16:22:02'),(912,'HO','N/A',NULL,'Md. Alamgir Kabir','Sr. Driver','HR & Administration','Transport',15000117,NULL,'2026-08-06 16:22:02'),(913,'HO','N/A',NULL,'Rina .','Office Cleaner','HR & Administration','Admin',15000119,NULL,'2026-08-06 16:22:02'),(914,'HO','suranjit.aud@purbanigroup.com',NULL,'Suranjit Das','Dy. Manager','Internal Audit','Internal Audit',15000121,NULL,'2026-08-06 16:22:02'),(915,'HO','kuhali@purbanigroup.com',NULL,'Kuhali Teresa Gomes','Manager','Marketing','Co-Ordination',15000122,NULL,'2026-08-06 16:22:02'),(916,'HO','ataur.rahman@purbanigroup.com',NULL,'Mohammad Ataur Rahman','Deputy Manager (Yarn Marketing)','Marketing','Yarn Sales',15001115,NULL,'2026-08-06 16:22:02'),(917,'HO','N/A',NULL,'Razia Begum','Cleaner','HR & Administration','Admin',15001261,NULL,'2026-08-06 16:22:02'),(918,'HO','N/A',NULL,'Asiqur Rahman','Sr. Driver','HR & Administration','Transport',15001690,NULL,'2026-08-06 16:22:02'),(919,'HO','jerin.finance@purbanigroup.com',NULL,'Jannat Ara Sultana Jerin','Assistant Officer','Finance & Accounts','Accounts',15001732,NULL,'2026-08-06 16:22:02'),(920,'HO','N/A',NULL,'Md. Liton','Driver','HR & Administration','Transport',15001824,NULL,'2026-08-06 16:22:02'),(921,'HO','sharif.pro@purbanigroup.com',NULL,'Ahmed Sharif','Deputy Manager','Procurement','Foreign',15002084,NULL,'2026-08-06 16:22:02'),(922,'HO','abdur.rahim@purbanigroup.com',NULL,'Md. Abdur Rahim','Deputy General Manager','Marketing','Dyeing Sales (Sub-Contact',16000100,NULL,'2026-08-06 16:22:02'),(923,'HO','asadur.rahman@purbanigroup.com',NULL,'Mohammad Asadur Rahman','Manager','Finance & Accounts','Finance',16000102,NULL,'2026-08-06 16:22:02'),(924,'HO','palash.quazi@purbanigroup.com',NULL,'Palash Quazi','Executive','Finance & Accounts','Finance',16000104,NULL,'2026-08-06 16:22:02'),(925,'HO','shafiul.alam@purbanigroup.com',NULL,'Md. Safiqul Islam','Asst. Manager','Commercial','Export',16000105,NULL,'2026-08-06 16:22:02'),(926,'HO','ismat.kabir@purbanigroup.com',NULL,'Syed Md. Ismat Kabir','Sr. Manager','Procurement','Foreign',16000106,NULL,'2026-08-06 16:22:02'),(927,'HO','ismail.hossain@purbanigroup.com',NULL,'Ismail Hossain Sarker','Manager','Finance & Accounts','Treasurey',16000108,NULL,'2026-08-06 16:22:02'),(928,'HO','sanjoy.paul@purbanigroup.com',NULL,'Sanjoy Kumar Paul','Deputy Manager','Finance & Accounts','Accounts',16000109,NULL,'2026-08-06 16:22:02'),(929,'HO','N/A',NULL,'Nazrul  Islam','Peon','HR & Administration','Admin',16000112,NULL,'2026-08-06 16:22:02'),(930,'HO','N/A',NULL,'Zalal Uddin','Transport Assistant','HR & Administration','Transport',16000113,NULL,'2026-08-06 16:22:02'),(931,'HO','noman@purbanigroup.com',NULL,'A. K. M. Noman','Asst. Manager','HR & Administration','IT',16000114,NULL,'2026-08-06 16:22:02'),(932,'HO','N/A',NULL,'Md. Farid Mia','Driver','HR & Administration','Transport',16000116,NULL,'2026-08-06 16:22:02'),(933,'HO','N/A',NULL,'Md. Omar Faruk','Driver','HR & Administration','Transport',16000119,NULL,'2026-08-06 16:22:02'),(934,'HO','ishtiaque.quddus@purbanigroup.com',NULL,'Md. Ishtiaque Bin Quddus','DGM (Procurement)','Procurement','Local',16000822,NULL,'2026-08-06 16:22:02'),(935,'HO','sumon.ahmed@purbanigroup.com',NULL,'Sumon Ahmed','Sr. Officer','Commercial','Customs',16000866,NULL,'2026-08-06 16:22:02'),(936,'HO','kamal.tarafder@purbanigroup.com',NULL,'Kamal Kanta Tarafder','Manager','Procurement','Foreign',16001105,NULL,'2026-08-06 16:22:02'),(937,'HO','hasan.hr@purbanigroup.com',NULL,'Md. Hasan Habibur Rahman','Assistant General Manager','HR & Administration','HR',16001591,NULL,'2026-08-06 16:22:02'),(938,'HO','N/A',NULL,'Md. Sha Poran','Sr. Driver','HR & Administration','Transport',16001916,NULL,'2026-08-06 16:22:02'),(939,'HO','N/A',NULL,'Md. Ripon Sarkar','Driver','HR & Administration','Transport',16002128,NULL,'2026-08-06 16:22:02'),(940,'HO','foysal.scm@purbanigroup.com',NULL,'Md. Kamrul Hasan Foysal','Officer','Procurement','Apparel',16002185,NULL,'2026-08-06 16:22:02'),(941,'HO','kashem.aud@purbanigroup.com',NULL,'Md. Abul Kashem','Sr. Executive','Internal Audit','Internal Audit',16002349,NULL,'2026-08-06 16:22:02'),(942,'HO','ragib.shahrear@purbanigroup.com',NULL,'Ragib Shahrear Rochi','Assistant Manager','HR & Administration','HR',16002472,NULL,'2026-08-06 16:22:02'),(943,'HO','N/A',NULL,'Md. Hasanur Rahman','Driver','HR & Administration','Transport',16002523,NULL,'2026-08-06 16:22:02'),(944,'HO','monirul.legal@purbanigroup.com',NULL,'Md. Monirul Islam','Sr. Executive','Finance & Accounts','Legal',16002541,NULL,'2026-08-06 16:22:02'),(945,'HO','irfan.scm@purbanigroup.com',NULL,'Irfan Mahmud','Officer','Procurement','Apparel',16002785,NULL,'2026-08-06 16:22:02'),(946,'HO','susmoy.saha@purbanigroup.com',NULL,'Susmoy Saha','Asst.Officer','Finance & Accounts','Accounts',16002848,NULL,'2026-08-06 16:22:02'),(947,'HO','monirul.fin@purbanigroup.com',NULL,'Md. Monirul Islam','Officer','Finance & Accounts','Finance',16002915,NULL,'2026-08-06 16:22:02'),(948,'HO','abu.hasan@purbanigroup.com',NULL,'Md. Abu Hasan','Assistant Manager','Commercial','Export',16003365,NULL,'2026-08-06 16:22:02'),(949,'HO','mahfuz.mia@purbanigroup.com',NULL,'Md. Mahfuz Alam','Officer (Civil)','HR & Administration','Civil',16003416,NULL,'2026-08-06 16:22:02'),(950,'HO','shaon.aud@purbanigroup.com',NULL,'Md. Shaon Sheikh Nahid','Executive','Internal Audit','Internal Audit',16003528,NULL,'2026-08-06 16:22:02'),(951,'HO','nazmul.pro@purbanigroup.com',NULL,'Md. Nazmul Hasan','Executive','Procurement','Foreign',16003529,NULL,'2026-08-06 16:22:02'),(952,'HO','rizvi@purbanigroup.com',NULL,'Quashem Rahman (Rizvi)','Deputy Manager','Commercial','Import & Banking',17000101,NULL,'2026-08-06 16:22:02'),(953,'HO','kazi.maruf@purbanigroup.com',NULL,'Kazi Maruf Hasan','Asst. Manager','Commercial','Export',17000102,NULL,'2026-08-06 16:22:02'),(954,'HO','akbasak@purbanigroup.com',NULL,'Ajoy Kumer Basak','Sr. AGM','HR & Administration','Admin',17000109,NULL,'2026-08-06 16:22:02'),(955,'HO','shofiqur.rahman@purbanigroup.com',NULL,'A. K. M. Shofiqur  Rahman','Executive','Finance & Accounts','Accounts',17000112,NULL,'2026-08-06 16:22:02'),(956,'HO','N/A',NULL,'Krishno Pado Roy (Palash)','Sr. Driver','HR & Administration','Transport',17000115,NULL,'2026-08-06 16:22:02'),(957,'HO','N/A',NULL,'Md. Abul Hasan','Sr. Messenger','Commercial','Export',17002688,NULL,'2026-08-06 16:22:02'),(958,'HO','kalimullah.pro@purbanigroup.com',NULL,'Kalim Ullah','Asst. Officer','Procurement','Local',17003443,NULL,'2026-08-06 16:22:02'),(959,'HO','rasel.sarker@purbanigroup.com',NULL,'Md. Rasel Sarker','Asst. Manager','HR & Administration','Transport',17003479,NULL,'2026-08-06 16:22:02'),(960,'HO','zahangir.alam@purbanigroup.com',NULL,'Zahangir Alam','Executive','Commercial','Export',17004793,NULL,'2026-08-06 16:22:02'),(961,'HO','masud.rana1@purbanigroup.com',NULL,'Masud Rana','Sr. Manager','Commercial','Export',17005000,NULL,'2026-08-06 16:22:02'),(962,'HO','paris@purbanigroup.com',NULL,'Md Paris','Sr. Executive','Commercial','Export',17005589,NULL,'2026-08-06 16:22:02'),(963,'HO','kawsar.alam@purbanigroup.com',NULL,'Kawsar Alam','Sr. Executive','Procurement','Apparel',17006778,NULL,'2026-08-06 16:22:02'),(964,'HO','nurnabi.import@purbanigroup.com',NULL,'Nurnabi Akter','Officer','Commercial','Import & Banking',17007953,NULL,'2026-08-06 16:22:02'),(965,'HO','masum.acc@purbanigroup.com\'',NULL,'Mohammad Hydar Ullah','Officer','Finance & Accounts','Accounts',17009154,NULL,'2026-08-06 16:22:02'),(966,'HO','rashidul.islam@purbanigroup.com',NULL,'Md. Rashidul Islam','Manager','HR & Administration','General',17009418,NULL,'2026-08-06 16:22:02'),(967,'HO','nusrar.it@purbanigroup.com',NULL,'Nusrat Jahan Marjana','Sr. Officer','HR & Administration','IT',17009464,NULL,'2026-08-06 16:22:02'),(968,'HO','ahsan.scm@purbanigroup.com',NULL,'Ahsan Ibne Zaman','Dy. Manager','Procurement','Apparel',17010032,NULL,'2026-08-06 16:22:02'),(969,'HO','masum@purbanigroup.com',NULL,'Md. Masum Biswas','Executive Director','HR & Administration','Admin',17010405,NULL,'2026-08-06 16:22:02'),(970,'HO','N/A',NULL,'Md. Ratul Islam Raj','Peon','HR & Administration','Admin',17011060,NULL,'2026-08-06 16:22:02'),(971,'HO','ahsan.scm@purbanigroup.com',NULL,'Kamrul Islam Emon','Assistant Officer','Procurement','Apparel',17011222,NULL,'2026-08-06 16:22:02'),(972,'HO','alamin.it@purbanigroup.com',NULL,'Md. Al-Amin','Assistant Officer','HR & Administration','IT',17011223,NULL,'2026-08-06 16:22:02'),(973,'HO','win2.sustainability@purbanigroup.com',NULL,'Tahmina Akter','Assistant Officer','HR & Administration','General',17011461,NULL,'2026-08-06 16:22:02'),(974,'HO','ruqaiah.scm@purbanigroup.com',NULL,'Ruqaiah Rahman Tabassum','Assistant Officer','Procurement','Apparel',17011463,NULL,'2026-08-06 16:22:02'),(975,'HO','khalilur.aud@purbanigroup.com',NULL,'Md. Khalilur Rahman','Assistant Manager','Internal Audit','Internal Audit',17011761,NULL,'2026-08-06 16:22:02'),(976,'HO','mzaman@purbanigroup.com',NULL,'Md. Moniruzzaman  Biswas','Deputy General Manager','Commercial','Export',17011763,NULL,'2026-08-06 16:22:02'),(977,'HO','emtiaz.arman@purbanigroup.com',NULL,'Istiaqe Arman','Deputy Manager','Procurement','Local',17011917,NULL,'2026-08-06 16:22:02'),(978,'HO','murad.pro@purbanigroup.com',NULL,'Md. Mehedi Hassan Murad','Deputy Manager','Procurement','Local',17011954,NULL,'2026-08-06 16:22:02'),(979,'HO','komela.scm@purbanigroup.com',NULL,'Mst. Komela Khatun','Executive','Procurement','Apparel',17012025,NULL,'2026-08-06 16:22:02'),(980,'HO','N/A',NULL,'Md. Jshidul Islam','Driver','HR & Administration','Transport',17012066,NULL,'2026-08-06 16:22:02'),(981,'HO','dinislam.imp@purbanigroup.com',NULL,'Md. Din Islam Pathan','Assistant Officer','Commercial','Import & Banking',17012305,NULL,'2026-08-06 16:22:02'),(982,'HO','asif.mer@purbanigroup.com',NULL,'Asif Islam','Assistant Merchandiser','Marketing','Co-Ordination',18002301,NULL,'2026-08-06 16:22:02'),(983,'HO','biplob.exp@purbanigroup.com',NULL,'Md. Biplob Hossain','Assistant Officer','Commercial','Export',18003357,NULL,'2026-08-06 16:22:02'),(984,'HO','ashis.imp@purbanigroup.com',NULL,'Ashis Kumar Bhattacharzee','Senior Executive','Commercial','Import & Banking',18003394,NULL,'2026-08-06 16:22:02'),(985,'HO','nazmul.sakit@purbanigroup.com',NULL,'Mohammad Nazmul Sakit','Senior Executive','Commercial','Export',18003397,NULL,'2026-08-06 16:22:02'),(986,'HO','azad.export@purbanigroup.com',NULL,'Abul Kalam Azad','Assistant Manager','Commercial','Export',18003399,NULL,'2026-08-06 16:22:02'),(987,'HO','emon.scm@purbanigroup.com',NULL,'Kamrul Islam','Senior Officer','Commercial','Export',18003401,NULL,'2026-08-06 16:22:02'),(988,'HO','N/A',NULL,'Md. Nasim','Messenger','Commercial','Export',18003404,NULL,'2026-08-06 16:22:02'),(989,'HO','aktaruzzaman.scm@purbanigroup.com',NULL,'T M Aktaruzzaman Ananda','Assistant Officer','Procurement','Apparel',18003405,NULL,'2026-08-06 16:22:02'),(990,'HO','tarikuzzaman.exp@purbanigroup.com',NULL,'Md. Tarikuzzaman Biswas','Senior Executive','Commercial','Export',18003406,NULL,'2026-08-06 16:22:02'),(991,'HO','shihab.scm@purbanigroup.com',NULL,'Shihab Uddin Khan','Assistant General Manager','Procurement','Apparel',18003407,NULL,'2026-08-06 16:22:02'),(992,'HO','rafiquel.aud@purbanigroup.com',NULL,'Md. Rafiquel Islam','Assistant Manager','Internal Audit','Internal Audit',18003469,NULL,'2026-08-06 16:22:02'),(993,'HO','rony.rahman@purbanigroup.com',NULL,'Mohammad Mahbubur Rahman','Senior Manager','Marketing','Co-Ordination',18003487,NULL,'2026-08-06 16:22:02'),(994,'HO','nafis.scm@purbanigroup.com',NULL,'Abu Nafis Md. Shiam','Assistant Officer','Procurement','Apparel',18003601,NULL,'2026-08-06 16:22:02'),(995,'HO','yiasin.com@purbanigroup.com',NULL,'Yiasin Ali','Officer','Commercial','Export',18003640,NULL,'2026-08-06 16:22:02'),(996,'HO','rayhan.mer@purbanigroup.com',NULL,'Md. Rayhan Chowdhury','Senior Merchandiser','Marketing','Co-Ordination',18003774,NULL,'2026-08-06 16:22:02'),(997,'HO','ammani.mer@purbanigroup.com',NULL,'Ammani Akter Lili','Senior Merchandiser','Marketing','Co-Ordination',18003775,NULL,'2026-08-06 16:22:02'),(998,'HO','orbit.mer@purbanigroup.com',NULL,'S M Nahinul Islam','Deputy Manager','Marketing','Co-Ordination',18003776,NULL,'2026-08-06 16:22:02'),(999,'HO','khalid.mer@purbanigroup.com',NULL,'Khalid Hassan','Merchandiser','Marketing','Co-Ordination',18003777,NULL,'2026-08-06 16:22:02'),(1000,'HO','arnob.mer@purbanigroup.com',NULL,'Asif Khan Arnob','Merchandiser','Marketing','Co-Ordination',18003778,NULL,'2026-08-06 16:22:02'),(1001,'HO','N/A',NULL,'Md. Aladin','Driver','HR & Administration','Transport',18003834,NULL,'2026-08-06 16:22:02'),(1002,'HO','siam.it@purbanigroup.com',NULL,'Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT',18003835,NULL,'2026-08-06 16:22:02'),(1003,'HO','shajalal.lifestyle@purbanigroup.com',NULL,'Md. Shahjalal Sordar','Assistant General Manager','Sales & Retail Operation','Operation',19000100,NULL,'2026-08-06 16:22:02'),(1004,'HO','barisha@purbanigroup.com',NULL,'Barisha Israt Pramanik','Assistant Manager','Design & Product Development','Design',19000101,NULL,'2026-08-06 16:22:02'),(1005,'HO','jubair.sarwar@purbanigroup.com',NULL,'Jubair Sarwar','Assistant Manager','Marketing & Branding','Marketing & Branding',19000102,NULL,'2026-08-06 16:22:02'),(1006,'HO','sushanta.fashion@purbanigroup.com',NULL,'Sushanta Kumer Shil','Executive','Merchandising','Merchandising',19000103,NULL,'2026-08-06 16:22:02'),(1007,'HO','khurshed.store@purbanigroup.com',NULL,'Md. Khurshed Alom','Assistant Officer','Wearhouse','Wearhouse',19000105,NULL,'2026-08-06 16:22:02'),(1008,'HO','rafsanjani@purbanigroup.com',NULL,'Md. Rafsanjani','Assistant Officer','Marketing & Branding','Marketing & Branding',19000107,NULL,'2026-08-06 16:22:02'),(1009,'HO','mehedi.plsl@purbanigroup.com',NULL,'Md. Mehedi Hasan','Merchandiser','Merchandising','Merchandising',19000109,NULL,'2026-08-06 16:22:02'),(1010,'HO','happy.plsl@purbanigroup.com',NULL,'Rabeya Bosry Happy','Executive-CRM','Marketing & Branding','Marketing & Branding',19000110,NULL,'2026-08-06 16:22:02'),(1011,'HO','N/A',NULL,'Sadia Ul Mim','Junior Fashion Designer','Design & Product Development','Design',19000112,NULL,'2026-08-06 16:22:02'),(1012,'HO','ashiqul.plsl@purbanigroup.com',NULL,'Ashiqul Islam','Senior Executive','Marketing & Branding','Marketing & Branding',19000113,NULL,'2026-08-17 17:10:43'),(1013,'HO','alamin.it@purbanigroup.com',NULL,'Md. Al-Amin','Assistant Officer','HR & Administration','IT',17011223,NULL,'2026-08-17 17:12:23'),(1014,'HO','mozo@purbanigroup.com','CloN4854%_2020','Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT',18003835,'2026','2026-08-19 09:27:50'),(1015,'HO','jahidulislam.marketing@purbanigroup.com','XiiR1944&H','Md. Jahidul Islam','Supervisor','Marketing','Despatch',11000118,'User (17009464)','2026-08-22 07:28:25');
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
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `email_requisition`
--

LOCK TABLES `email_requisition` WRITE;
/*!40000 ALTER TABLE `email_requisition` DISABLE KEYS */;
INSERT INTO `email_requisition` VALUES (2,'HO-Email-1','2026-08-11','2026-08-01','New','Md.Rabiul Islam','Sr.Manager','HRAC',NULL,'18003610',NULL,NULL,NULL,NULL,NULL,'Email',NULL,NULL,NULL,NULL,NULL,'2026-08-11 07:05:03','shamiul.pfs','','New  Joining '),(3,'HO-Email-2','2026-08-12','2025-04-06','New','Md. Abu Hena Mostafa Kamal','Manager','HR & Administration','IT','12000130','Md. Al-Amin','17011223','Assistant Officer','HR & Administration','IT','Email',NULL,NULL,NULL,NULL,NULL,'2026-08-12 08:32:45','alamin.it','','new joining '),(4,'HO-Email-3','2026-08-12','2025-04-06','New','Md. Abu Hena Mostafa Kamal','Manager','HR & Administration','IT','12000130','Md. Al-Amin','17011223','Assistant Officer','HR & Administration','IT','Email',NULL,NULL,NULL,NULL,NULL,'2026-08-12 10:18:14','alamin.it','','For Official work'),(6,'HO-Email-4','2026-09-01','2023-10-01','New','Nusrat Jahan Marjana','Sr. Officer','HR & Administration','IT','17009464','Nusrat Jahan Marjana','17009464','Sr. Officer','HR & Administration','IT','Email',NULL,NULL,NULL,NULL,NULL,'2026-09-01 04:54:06','nusrat.it@purbanigroup.com','','Official');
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
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `email_requisition_beneficiaries`
--

LOCK TABLES `email_requisition_beneficiaries` WRITE;
/*!40000 ALTER TABLE `email_requisition_beneficiaries` DISABLE KEYS */;
INSERT INTO `email_requisition_beneficiaries` VALUES (5,'HO-Email-4','New','2023-10-01','17009464','Nusrat Jahan Marjana','Sr. Officer','HR & Administration','IT','2026-09-01 04:54:06');
/*!40000 ALTER TABLE `email_requisition_beneficiaries` ENABLE KEYS */;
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
INSERT INTO `employee_info` VALUES (1001,'Playwright Test User','test@example.com','Tester','IT','HO',NULL,'IT'),(2026,'Admin User',NULL,'Admin','IT','HO',NULL,''),(11000101,'Ram Krishna Banik','rkbanik@purbanigroup.com','Sr. AGM','Procurement','HO','1996-09-14','Foreign'),(11000102,'Aminul Islam','aminul.pro@purbanigroup.com','Manager','Procurement','HO','1990-09-24','Local'),(11000105,'S.M. All Amin','sm.alamin@purbanigroup.com','Asst. Manager','Procurement','HO','2010-07-05','Foreign'),(11000106,'Md. Narullah','md.nurullah@purbanigroup.com','Sr. Executive','Procurement','HO','2016-04-16','Local'),(11000109,'Md. Shohidul  Islam','shohidul.islam@purbanigroup.com','DGM (Legal)','Finance & Accounts','HO','1990-08-06','Legal'),(11000110,'M. Anowarul Mazid (Maruf)','mamazid@purbanigroup.com','Dy. Manager','Finance & Accounts','HO','1993-04-01','Legal'),(11000112,'Delowara Begam','delowara.begam@purbanigroup.com','Manager','Finance & Accounts','HO','1990-01-05','Collection & Credit Manag'),(11000113,'Kaiysher Jahan','kjahan@purbanigroup.com','Asst. Manager','Marketing','HO','1993-05-02','In House Documentation'),(11000114,'Bulbul Ahmmed','bulbulahmmed@purbanigroup.com','AGM','Marketing','HO','2008-02-25','Yarn Sales'),(11000115,'Md. Manjurul Hasan','manjurul.hasan@purbanigroup.com','Asst. Manager','Finance & Accounts','HO','2008-08-05','Collection & Credit Manag'),(11000116,'Smrithy Akter','smrithy.akter@purbanigroup.com','Sr. Executive','Marketing','HO','2010-08-17','In House Documentation'),(11000117,'Md. Shakil Bhuiyan','shakil.bhuiyan@purbanigroup.com','Manager','Marketing','HO','2012-11-01','Yarn Sales'),(11000118,'Md. Jahidul Islam','N/A','Supervisor','Marketing','HO','2013-08-18','Despatch'),(11000122,'Ayesha Khatun Lucky','N/A','Sr. Officer','HR & Administration','HO','1991-11-23','Admin'),(11000123,'Debasis Kumar Chakroborti','N/A','Officer','HR & Administration','HO','1998-02-15','Transport'),(11000125,'Monzurul Haque','N/A','Sr. Driver','HR & Administration','HO','2005-04-06','Transport'),(11000127,'Md. Jahangir Alam','N/A','Sr. Driver','HR & Administration','HO','2009-12-01','Transport'),(11000129,'Md. Elyas Sarder','elias.it@purbanigroup.com','Sr. IT Assistant','HR & Administration','HO','2010-06-05','IT'),(11000134,'Md. Rubel Hossain','N/A','Driver','HR & Administration','HO','2016-11-16','Transport'),(11001821,'Abdul Baten Khan','abkhan@purbanigroup.com','Sr. Manager','HR & Administration','HO','1990-01-01','Admin'),(11001844,'Abdul Mannan Sarker','abdul.mannan@purbanigroup.com','Asst. Manager (PA to Chairman)','HR & Administration','HO','1991-10-01','General'),(11001850,'Md. Zakir Hossain','N/A','Driver','HR & Administration','HO','2017-06-01','Transport'),(11003337,'Goutam Mitra','goutam@purbanigroup.com','Sr. DGM','Marketing','HO','2019-03-31','Yarn Sales'),(11004250,'Omar Faruk','N/A','Supervisor','Marketing','HO','2020-02-22','Despatch'),(11005338,'Feroj Miah','N/A','Sr. Procurement Asst.','Marketing','HO','2021-04-01','Despatch'),(11005955,'Sumsul Islam','sumsul.islam@purbanigroup.com','Asst. Manager','Procurement','HO','2021-10-10','Foreign'),(11006319,'Palas Sheil','N/A','Driver','HR & Administration','HO','2022-02-01','Transport'),(11006613,'Sharif Molla','N/A','Peon','HR & Administration','HO','2022-06-01','Admin'),(11006614,'Md. Ibrahim Hossen','N/A','Peon','HR & Administration','HO','2022-06-01','Admin'),(11006805,'Md. Sakib Rayhan','sakib.aud@purbanigroup.com','Sr. Officer','Internal Audit','HO','2022-09-01','Internal Audit'),(11007439,'Asma Begum','N/A','Cleaner','HR & Administration','HO','2023-10-01','Admin'),(11008530,'Nafis Al Farhan','nafis.hr@purbanigroup.com','Officer','HR & Administration','HO','2024-11-03','HR'),(11008531,'Badsha Bulbul','N/A','Driver','HR & Administration','HO','2024-12-10','Transport'),(11008641,'Md. Zarzis Hossain','zarzis.aud@purbanigroup.com','AGM','Internal Audit','HO','2025-03-01','Internal Audit'),(11008918,'Md. Masud Rana','N/A','Messenger','Marketing','HO','2025-07-03','Despatch'),(12000104,'Mahbubul Islam Ripon','mahbubul.islam@purbanigroup.com','Manager','Procurement','HO','2002-08-11','Local'),(12000105,'Sheuli Roy','sheuli.roy@purbanigroup.com','Executive','Procurement','HO','2006-05-20','Local'),(12000109,'Subrata Chowdhury','subrata_ch@purbanigroup.com','Assistant General Manager','Finance & Accounts','HO','2000-09-10','Accounts'),(12000110,'M. H. Chowdhury (Kajol)','kajol.chowdhury@purbanigroup.com','Dy. Manager','Finance & Accounts','HO','2005-01-02','Finance'),(12000111,'Md. Shafiul Alam','shafiul.alam@purbanigroup.com','Deputy Manager','Finance & Accounts','HO','2008-08-02','Finance'),(12000117,'Md. Mozaharul  Islam','mozaharul.islam@purbanigroup.com','Executive','Finance & Accounts','HO','2015-01-01','Accounts'),(12000118,'Md. Shahin','shahinksml@purbanigroup.com','Sr. Manager','Finance & Accounts','HO','2005-05-05','Collection & Credit Manag'),(12000120,'Md. Nur Alam Siddique','nur.alam@purbanigroup.com','Sr. Officer','Marketing','HO','2010-08-01','Despatch'),(12000121,'Hasan-Al- Rahman','hasan.rahman@purbanigroup.com','Executive','Finance & Accounts','HO','2013-12-08','Collection & Credit Manag'),(12000122,'Md. Ali Ansar','ali.ansar@purbanigroup.com','Sr. Executive','Finance & Accounts','HO','2014-02-15','Collection & Credit Manag'),(12000124,'Md. Abdul Hannan Miah','abdul.hannan@purbanigroup.com','Executive','Finance & Accounts','HO','2015-05-20','Collection & Credit Manag'),(12000127,'Md. Kabir Hossain','N/A','Sr. Supervisor','HR & Administration','HO','1993-08-01','Admin'),(12000128,'Kazi Salauddin','N/A','Sr. Driver','HR & Administration','HO','2000-08-01','Transport'),(12000129,'Md. Shakhawat Hossain','shakhawat@purbanigroup.com','Sr. Manager','HR & Administration','HO','2006-04-15','IT'),(12000130,'Md. Abu Hena Mostafa Kamal','abuhena@purbanigroup.com','Manager','HR & Administration','HO','2010-11-21','IT'),(12000131,'Md. Sarjamin Sagar','sagar@purbanigroup.com','Senior Manager','HR & Administration','HO','2006-06-01','Civil'),(12000132,'Md. Zahidul Islam','zahidul.islam@purbanigroup.com','Sr. Officer','Procurement','HO','2012-01-01','Foreign'),(12000133,'Shaila Samad','shaila.samad@purbanigroup.com','Sr. Officer','HR & Administration','HO','2012-05-12','Admin'),(12000134,'Roselim Dipika Baroi','roselim.dipika@purbanigroup.com','Front Desk Executive','HR & Administration','HO','2013-08-01','Admin'),(12000137,'Kamal Hossain Thander','kamal.thander@purbanigroup.com','Sr. Executive','HR & Administration','HO','2015-04-01','HR'),(12000139,'Md. Farhad Hossain (Farid)','N/A','Peon','HR & Administration','HO','2016-01-26','Admin'),(12001666,'Mohammad Hossain','mohammad.hossain@purbanigroup.com','Deputy Manager','Finance & Accounts','HO','2018-10-01','Legal'),(12003059,'Shoaib Hossain','shoaib.hossain@purbanigroup.com','Sr. Officer','Finance & Accounts','HO','2020-12-01','Legal'),(12004487,'A. M. Shahrier','shahrier.civil@purbanigroup.com','Assistant Manager','HR & Administration','HO','2023-03-05','Civil'),(12004494,'Sheikh Mehedi Hasan','mehedi.audit@purbanigroup.com','Officer','Internal Audit','HO','2023-06-10','Internal Audit'),(12004703,'Md. Rafiur Rahman','N/A','Messenger','Marketing','HO','2023-11-01','Despatch'),(12004853,'Afifa Hossain Anika','anika.fin@purbanigroup.com','Asst. Officer','Finance & Accounts','HO','2024-02-24','Accounts'),(12005080,'Md. Nazmul Hossain','anika.fin@purbanigroup.com','Asst. Officer','Internal Audit','HO','2024-08-04','Internal Audit'),(12005370,'Mithun Roy','mithun.pro@purbanigroup.com','Sr. Officer','Procurement','HO','2025-02-22','Local'),(12005683,'Md. Nurealam Siddki','nure.alom@purbanigroup.com','Assistant General Manager','Procurement','HO','2025-12-01','Foreign'),(13000100,'Md. Monirul Islam (Khokon)','islam.khokon@purbanigroup.com','Asst. Manager','Finance & Accounts','HO','2009-05-02','Collection & Credit Manag'),(13000101,'Md. Nizam Uddin','nizam.uddin@purbanigroup.com','Sr. Officer','Procurement','HO','2013-01-17','Local'),(13000102,'Md. Shafayat Hossain','shafayat.hossain@purbanigroup.com','Officer','Procurement','HO','2014-02-09','Local'),(13000108,'Md. Golam Hossain','golam.hossain@purbanigroup.com','Executive','Marketing','HO','2010-07-20','In House Documentation'),(13000592,'Hosne Aktar Swapna','hosne.aktar@purbanigroup.com','Sr. Officer','Finance & Accounts','HO','2018-07-03','Collection & Credit Manag'),(13001248,'Md. Mokter Hossain','mokter.hossain@purbanigroup.com','Executive','HR & Administration','HO','2021-04-03','Civil'),(13001249,'Suruzul Jamader','N/A','Driver','HR & Administration','HO','2021-04-01','Transport'),(13001422,'Habibul Hasan Imtiaz','hh.imtiaz@purbanigroup.com','Sr. Executive','Finance & Accounts','HO','2022-01-01','Accounts'),(13001429,'Md. Rezaur Rahman','rezaur.hr@purbanigoup.com','Dy. Manager','HR & Administration','HO','2022-02-06','HR'),(14000100,'Md. Ijajul Karim','ijajcma@purbanigroup.com','Sr. Deputy General Manager','Finance & Accounts','HO','2010-02-07','Accounts'),(14000102,'Serajul Islam','serajul.islam@purbanigroup.com','Sr. Manager','Finance & Accounts','HO','2004-10-02','Accounts'),(14000103,'Kundal Baidya','kundal.baidya@purbanigroup.com','Manager','Finance & Accounts','HO','2011-04-23','Accounts'),(14000105,'Sheikh Md. Istiaque Ahmmed','istiaque_ahmmed@purbanigroup.com','Manager','Marketing','HO','2009-05-02','Yarn Sales'),(14000106,'Md. Zakir Hossain','zakir.pro@purbanigroup.com','Asst. Officer','Procurement','HO','2012-03-11','Local'),(14000107,'Md. Abdur  Razzak','abdur.razzak@purbanigroup.com','Executive','Finance & Accounts','HO','2013-03-11','Collection & Credit Manag'),(14000109,'Kazi Aminul Islam','kazi.aminul@purbanigroup.com','Senior Supervisor','Finance & Accounts','HO','2016-05-02','Finance'),(14000110,'Md. Tipu Sultan','N/A','Peon','HR & Administration','HO','2012-04-02','Admin'),(14000111,'Dewan Salimuddin Ahmed','dewan.ahmed@purbanigroup.com','Sr. Manager','HR & Administration','HO','2012-04-15','General'),(14000114,'Md. Fahmid Hasan Chowdhury','fahmid.aud@purbanigroup.com','Asst. Manager','Internal Audit','HO','2015-03-01','Internal Audit'),(14000190,'Md. Akter Hossain','akter.hossain@purbanigroup.com','Senior Manager (Marketing Yarn)','Marketing','HO','2018-07-10','Yarn Sales'),(14001348,'Aslam Sheikh','N/A','Driver','HR & Administration','HO','2020-01-01','Transport'),(14002068,'Parvin Mahbub','N/A','Cleaner','HR & Administration','HO','2021-09-01','Admin'),(14002583,'Nasirul Islam','N/A','Driver','HR & Administration','HO','2017-10-10','Transport'),(14003125,'Md. Jamal Khan','N/A','Driver','HR & Administration','HO','2025-04-20','Admin'),(15000101,'Md. Rokon Uddin','rokon.uddin@purbanigroup.com','Dy. Manager','Procurement','HO','2012-01-26','Local'),(15000102,'Mushfiqur Rahman Bhuiyan','mrbmilad@purbanigroup.com','AGM','Finance & Accounts','HO','1996-03-25','Treasurey'),(15000103,'Mohammad Ali','mamun.cp@purbanigroup.com','Sr. AGM','Finance & Accounts','HO','2003-01-15','Finance'),(15000104,'Mofidul Islam','mofidul.islam@purbanigroup.com','Manager','Finance & Accounts','HO','2005-09-10','Finance'),(15000105,'Abu Syed','abu.syed@purbanigroup.com','Manager','Finance & Accounts','HO','2013-07-01','Accounts'),(15000107,'Shaidur Rahaman  Sajeeb','shaidur.rahaman@purbanigroup.com','Officer','Finance & Accounts','HO','2009-04-20','Collection & Credit Manag'),(15000110,'Abu Halim','abu.halim@purbanigroup.com','Sr. Executive','Finance & Accounts','HO','2007-01-20','Collection & Credit Manag'),(15000115,'Md. Monjurul Ehsan Bhuyan','monzurul.ehsan@purbanigroup.com','Sr. Executive','Finance & Accounts','HO','2013-05-02','Collection & Credit Manag'),(15000116,'Rafiqul Islam  Robi','robi.islam@purbanigroup.com','Officer','HR & Administration','HO','2005-02-10','Admin'),(15000117,'Md. Alamgir Kabir','N/A','Sr. Driver','HR & Administration','HO','2009-10-04','Transport'),(15000119,'Rina .','N/A','Office Cleaner','HR & Administration','HO','2011-07-06','Admin'),(15000121,'Suranjit Das','suranjit.aud@purbanigroup.com','Dy. Manager','Internal Audit','HO','2013-08-18','Internal Audit'),(15000122,'Kuhali Teresa Gomes','kuhali@purbanigroup.com','Manager','Marketing','HO','2008-08-16','Co-Ordination'),(15001115,'Mohammad Ataur Rahman','ataur.rahman@purbanigroup.com','Deputy Manager (Yarn Marketing)','Marketing','HO','2018-10-25','Yarn Sales'),(15001261,'Razia Begum','N/A','Cleaner','HR & Administration','HO','2018-11-17','Admin'),(15001690,'Asiqur Rahman','N/A','Sr. Driver','HR & Administration','HO','2022-03-01','Transport'),(15001732,'Jannat Ara Sultana Jerin','jerin.finance@purbanigroup.com','Assistant Officer','Finance & Accounts','HO','2022-07-02','Accounts'),(15001824,'Md. Liton','N/A','Driver','HR & Administration','HO','2022-10-01','Transport'),(15002084,'Ahmed Sharif','sharif.pro@purbanigroup.com','Deputy Manager','Procurement','HO','2024-12-01','Foreign'),(16000100,'Md. Abdur Rahim','abdur.rahim@purbanigroup.com','Deputy General Manager','Marketing','HO','2008-05-14','Dyeing Sales (Sub-Contact'),(16000102,'Mohammad Asadur Rahman','asadur.rahman@purbanigroup.com','Manager','Finance & Accounts','HO','2004-05-01','Finance'),(16000104,'Palash Quazi','palash.quazi@purbanigroup.com','Executive','Finance & Accounts','HO','2014-07-01','Finance'),(16000105,'Md. Safiqul Islam','shafiul.alam@purbanigroup.com','Asst. Manager','Commercial','HO','2014-07-01','Export'),(16000106,'Syed Md. Ismat Kabir','ismat.kabir@purbanigroup.com','Sr. Manager','Procurement','HO','2012-05-17','Foreign'),(16000108,'Ismail Hossain Sarker','ismail.hossain@purbanigroup.com','Manager','Finance & Accounts','HO','1997-11-12','Treasurey'),(16000109,'Sanjoy Kumar Paul','sanjoy.paul@purbanigroup.com','Deputy Manager','Finance & Accounts','HO','2011-12-17','Accounts'),(16000112,'Nazrul  Islam','N/A','Peon','HR & Administration','HO','2005-06-01','Admin'),(16000113,'Zalal Uddin','N/A','Transport Assistant','HR & Administration','HO','1992-02-10','Transport'),(16000114,'A. K. M. Noman','noman@purbanigroup.com','Asst. Manager','HR & Administration','HO','2003-10-01','IT'),(16000116,'Md. Farid Mia','N/A','Driver','HR & Administration','HO','2014-12-01','Transport'),(16000119,'Md. Omar Faruk','N/A','Driver','HR & Administration','HO','2016-08-23','Transport'),(16000822,'Md. Ishtiaque Bin Quddus','ishtiaque.quddus@purbanigroup.com','DGM (Procurement)','Procurement','HO','2018-04-05','Local'),(16000866,'Sumon Ahmed','sumon.ahmed@purbanigroup.com','Sr. Officer','Commercial','HO','2018-06-27','Customs'),(16001105,'Kamal Kanta Tarafder','kamal.tarafder@purbanigroup.com','Manager','Procurement','HO','2019-04-01','Foreign'),(16001591,'Md. Hasan Habibur Rahman','hasan.hr@purbanigroup.com','Assistant General Manager','HR & Administration','HO','2021-02-01','HR'),(16001916,'Md. Sha Poran','N/A','Sr. Driver','HR & Administration','HO','2021-11-01','Transport'),(16002128,'Md. Ripon Sarkar','N/A','Driver','HR & Administration','HO','2022-04-01','Transport'),(16002185,'Md. Kamrul Hasan Foysal','foysal.scm@purbanigroup.com','Officer','Procurement','HO','2022-07-17','Apparel'),(16002349,'Md. Abul Kashem','kashem.aud@purbanigroup.com','Sr. Executive','Internal Audit','HO','2022-09-20','Internal Audit'),(16002472,'Ragib Shahrear Rochi','ragib.shahrear@purbanigroup.com','Assistant Manager','HR & Administration','HO','2022-11-20','HR'),(16002523,'Md. Hasanur Rahman','N/A','Driver','HR & Administration','HO','2023-02-12','Transport'),(16002541,'Md. Monirul Islam','monirul.legal@purbanigroup.com','Sr. Executive','Finance & Accounts','HO','2023-05-01','Legal'),(16002785,'Irfan Mahmud','irfan.scm@purbanigroup.com','Officer','Procurement','HO','2024-03-21','Apparel'),(16002848,'Susmoy Saha','susmoy.saha@purbanigroup.com','Asst.Officer','Finance & Accounts','HO','2024-06-01','Accounts'),(16002915,'Md. Monirul Islam','monirul.fin@purbanigroup.com','Officer','Finance & Accounts','HO','2024-06-10','Finance'),(16003365,'Md. Abu Hasan','abu.hasan@purbanigroup.com','Assistant Manager','Commercial','HO','2018-01-01','Export'),(16003416,'Md. Mahfuz Alam','mahfuz.mia@purbanigroup.com','Officer (Civil)','HR & Administration','HO','2025-10-04','Civil'),(16003528,'Md. Shaon Sheikh Nahid','shaon.aud@purbanigroup.com','Executive','Internal Audit','HO','2026-03-28','Internal Audit'),(16003529,'Md. Nazmul Hasan','nazmul.pro@purbanigroup.com','Executive','Procurement','HO','2026-04-01','Foreign'),(16003610,'Nazma Khatun','#N/A','Peon','HR & Administration','HO','2026-06-01','Admin'),(17000101,'Quashem Rahman (Rizvi)','rizvi@purbanigroup.com','Deputy Manager','Commercial','HO','1995-11-15','Import & Banking'),(17000102,'Kazi Maruf Hasan','kazi.maruf@purbanigroup.com','Asst. Manager','Commercial','HO','2004-11-17','Export'),(17000109,'Ajoy Kumer Basak','akbasak@purbanigroup.com','Sr. AGM','HR & Administration','HO','1997-07-13','Admin'),(17000112,'A. K. M. Shofiqur  Rahman','shofiqur.rahman@purbanigroup.com','Executive','Finance & Accounts','HO','2013-12-01','Accounts'),(17000115,'Krishno Pado Roy (Palash)','N/A','Sr. Driver','HR & Administration','HO','2006-11-01','Transport'),(17002688,'Md. Abul Hasan','N/A','Sr. Messenger','Commercial','HO','2018-02-14','Export'),(17003443,'Kalim Ullah','kalimullah.pro@purbanigroup.com','Asst. Officer','Procurement','HO','2018-08-01','Local'),(17003479,'Md. Rasel Sarker','rasel.sarker@purbanigroup.com','Asst. Manager','HR & Administration','HO','2018-10-01','Transport'),(17004793,'Zahangir Alam','zahangir.alam@purbanigroup.com','Executive','Commercial','HO','2020-01-01','Export'),(17005000,'Masud Rana','masud.rana1@purbanigroup.com','Sr. Manager','Commercial','HO','2020-03-01','Export'),(17005589,'Md Paris','paris@purbanigroup.com','Sr. Executive','Commercial','HO','2020-12-07','Export'),(17006778,'Kawsar Alam','kawsar.alam@purbanigroup.com','Sr. Executive','Procurement','HO','2021-10-02','Apparel'),(17007953,'Nurnabi Akter','nurnabi.import@purbanigroup.com','Officer','Commercial','HO','2022-08-01','Import & Banking'),(17009154,'Mohammad Hydar Ullah','masum.acc@purbanigroup.com\'','Officer','Finance & Accounts','HO','2023-08-15','Accounts'),(17009418,'Md. Rashidul Islam','rashidul.islam@purbanigroup.com','Manager','HR & Administration','HO','2023-11-11','General'),(17009464,'Nusrat Jahan Marjana','nusrar.it@purbanigroup.com','Sr. Officer','HR & Administration','HO','2023-10-01','IT'),(17010032,'Ahsan Ibne Zaman','ahsan.scm@purbanigroup.com','Dy. Manager','Procurement','HO','2024-04-20','Apparel'),(17010405,'Md. Masum Biswas','masum@purbanigroup.com','Executive Director','HR & Administration','HO','2024-09-11','Admin'),(17011060,'Md. Ratul Islam Raj','N/A','Peon','HR & Administration','HO','2024-10-01','Admin'),(17011222,'Kamrul Islam Emon','ahsan.scm@purbanigroup.com','Assistant Officer','Procurement','HO','2025-04-06','Apparel'),(17011223,'Md. Al-Amin','alamin.it@purbanigroup.com','Assistant Officer','HR & Administration','HO','2025-04-06','IT'),(17011461,'Tahmina Akter','win2.sustainability@purbanigroup.com','Assistant Officer','HR & Administration','HO','2025-05-17','General'),(17011463,'Ruqaiah Rahman Tabassum','ruqaiah.scm@purbanigroup.com','Assistant Officer','Procurement','HO','2025-06-05','Apparel'),(17011761,'Md. Khalilur Rahman','khalilur.aud@purbanigroup.com','Assistant Manager','Internal Audit','HO','2025-08-16','Internal Audit'),(17011763,'Md. Moniruzzaman  Biswas','mzaman@purbanigroup.com','Deputy General Manager','Commercial','HO','2006-10-01','Export'),(17011917,'Istiaqe Arman','emtiaz.arman@purbanigroup.com','Deputy Manager','Procurement','HO','2025-09-18','Local'),(17011954,'Md. Mehedi Hassan Murad','murad.pro@purbanigroup.com','Deputy Manager','Procurement','HO','2025-10-04','Local'),(17012025,'Mst. Komela Khatun','komela.scm@purbanigroup.com','Executive','Procurement','HO','2025-10-12','Apparel'),(17012066,'Md. Jshidul Islam','N/A','Driver','HR & Administration','HO','2025-10-09','Transport'),(17012305,'Md. Din Islam Pathan','dinislam.imp@purbanigroup.com','Assistant Officer','Commercial','HO','2026-01-09','Import & Banking'),(17012458,'Md. Sulaiman Rabby','#N/A','Assistant Officer','Finance & Accounts','HO','2026-07-08','Accounts'),(18000291,'Md. Sahadot Hossain','0','Officer','Procurement','HO','2022-01-15','Apparel'),(18002301,'Asif Islam','asif.mer@purbanigroup.com','Assistant Merchandiser','Marketing','HO','2023-10-07','Co-Ordination'),(18003357,'Md. Biplob Hossain','biplob.exp@purbanigroup.com','Assistant Officer','Commercial','HO','2025-05-13','Export'),(18003394,'Ashis Kumar Bhattacharzee','ashis.imp@purbanigroup.com','Senior Executive','Commercial','HO','2025-08-10','Import & Banking'),(18003397,'Mohammad Nazmul Sakit','nazmul.sakit@purbanigroup.com','Senior Executive','Commercial','HO','2020-01-01','Export'),(18003399,'Abul Kalam Azad','azad.export@purbanigroup.com','Assistant Manager','Commercial','HO','2021-12-04','Export'),(18003401,'Kamrul Islam','emon.scm@purbanigroup.com','Senior Officer','Commercial','HO','2020-09-01','Export'),(18003404,'Md. Nasim','N/A','Messenger','Commercial','HO','2024-11-02','Export'),(18003405,'T M Aktaruzzaman Ananda','aktaruzzaman.scm@purbanigroup.com','Assistant Officer','Procurement','HO','2024-10-06','Apparel'),(18003406,'Md. Tarikuzzaman Biswas','tarikuzzaman.exp@purbanigroup.com','Senior Executive','Commercial','HO','2025-05-03','Export'),(18003407,'Shihab Uddin Khan','shihab.scm@purbanigroup.com','Assistant General Manager','Procurement','HO','2025-07-01','Apparel'),(18003469,'Md. Rafiquel Islam','rafiquel.aud@purbanigroup.com','Assistant Manager','Internal Audit','HO','2025-10-04','Internal Audit'),(18003487,'Mohammad Mahbubur Rahman','rony.rahman@purbanigroup.com','Senior Manager','Marketing','HO','2025-10-04','Co-Ordination'),(18003601,'Abu Nafis Md. Shiam','nafis.scm@purbanigroup.com','Assistant Officer','Procurement','HO','2025-10-20','Apparel'),(18003640,'Yiasin Ali','yiasin.com@purbanigroup.com','Officer','Commercial','HO','2026-01-01','Export'),(18003774,'Md. Rayhan Chowdhury','rayhan.mer@purbanigroup.com','Senior Merchandiser','Marketing','HO','2026-03-03','Co-Ordination'),(18003775,'Ammani Akter Lili','ammani.mer@purbanigroup.com','Senior Merchandiser','Marketing','HO','2026-03-08','Co-Ordination'),(18003776,'S M Nahinul Islam','orbit.mer@purbanigroup.com','Deputy Manager','Marketing','HO','2026-03-28','Co-Ordination'),(18003777,'Khalid Hassan','khalid.mer@purbanigroup.com','Merchandiser','Marketing','HO','2026-03-28','Co-Ordination'),(18003778,'Asif Khan Arnob','arnob.mer@purbanigroup.com','Merchandiser','Marketing','HO','2026-04-01','Co-Ordination'),(18003834,'Md. Aladin','N/A','Driver','HR & Administration','HO','2026-04-22','Transport'),(18003835,'Md. Bayezid Hasan Siam','siam.it@purbanigroup.com','Assistant Officer','HR & Administration','HO','2026-05-16','IT'),(19000100,'Md. Shahjalal Sordar','shajalal.lifestyle@purbanigroup.com','Assistant General Manager','Sales & Retail Operation','HO','2025-08-17','Operation'),(19000101,'Barisha Israt Pramanik','barisha@purbanigroup.com','Assistant Manager','Design & Product Development','HO','2020-01-15','Design'),(19000102,'Jubair Sarwar','jubair.sarwar@purbanigroup.com','Assistant Manager','Marketing & Branding','HO','2023-02-15','Marketing & Branding'),(19000103,'Sushanta Kumer Shil','sushanta.fashion@purbanigroup.com','Executive','Merchandising','HO','2023-03-25','Merchandising'),(19000104,'Md. Munna','0','Officer','Wearhouse','HO','2023-06-04','Wearhouse'),(19000105,'Md. Khurshed Alom','khurshed.store@purbanigroup.com','Assistant Officer','Wearhouse','HO','2023-11-01','Wearhouse'),(19000106,'Md. Efran Dali','0','Fashion Designer','Design & Product Development','HO','2024-03-09','Design'),(19000107,'Md. Rafsanjani','rafsanjani@purbanigroup.com','Assistant Officer','Marketing & Branding','HO','2024-10-01','Marketing & Branding'),(19000109,'Md. Mehedi Hasan','mehedi.plsl@purbanigroup.com','Merchandiser','Merchandising','HO','2025-11-01','Merchandising'),(19000110,'Rabeya Bosry Happy','happy.plsl@purbanigroup.com','Executive-CRM','Marketing & Branding','HO','2025-11-01','Marketing & Branding'),(19000111,'Md. Abul Kalam Azad','0','Assistant Manager','Quality Assurance','HO','2026-01-01','Quality'),(19000112,'Sadia Ul Mim','N/A','Junior Fashion Designer','Design & Product Development','HO','2026-05-23','Design'),(19000113,'Ashiqul Islam','#N/A','Senior Executive','Marketing & Branding','HO','2026-07-18','Marketing & Branding');
/*!40000 ALTER TABLE `employee_info` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `list`
--

DROP TABLE IF EXISTS `list`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `list` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_name` varchar(100) NOT NULL,
  `short_name` varchar(50) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=35 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `list`
--

LOCK TABLES `list` WRITE;
/*!40000 ALTER TABLE `list` DISABLE KEYS */;
INSERT INTO `list` VALUES (17,'Desktop_PC','DC','2026-08-02 07:17:59','2026-08-02 07:17:59'),(18,'Laptop','LP','2026-08-02 07:17:59','2026-08-02 07:17:59'),(19,'Router_and_AP','RT','2026-08-02 07:17:59','2026-08-02 07:17:59'),(20,'Switch','SW','2026-08-02 07:17:59','2026-08-02 07:17:59'),(21,'Server','SVR','2026-08-02 07:17:59','2026-08-02 07:17:59'),(22,'CCTV','CCTV','2026-08-02 07:17:59','2026-08-02 07:17:59'),(23,'DVR','DVR','2026-08-02 07:17:59','2026-08-02 07:17:59'),(24,'NVR','NVR','2026-08-02 07:17:59','2026-08-02 07:17:59'),(25,'PABX','PBX','2026-08-02 07:17:59','2026-08-02 07:17:59'),(26,'Printer','PNTR','2026-08-02 07:17:59','2026-08-02 07:17:59'),(27,'Scanner','SCN','2026-08-02 07:17:59','2026-08-02 07:17:59'),(28,'Photocopier','PHTR','2026-08-02 07:17:59','2026-08-02 07:17:59'),(29,'Attendance_Device','ATT','2026-08-02 07:17:59','2026-08-02 07:17:59'),(30,'Projector','PRJ','2026-08-02 07:17:59','2026-08-02 07:17:59'),(31,'Accessories_and_Others','OTH','2026-08-02 07:17:59','2026-08-02 07:17:59'),(32,'Fire Alarm','Fire Alarm','2026-08-04 09:09:02','2026-08-04 09:09:02'),(33,'Cooling fan','CN','2026-08-17 11:03:38','2026-08-17 11:03:38'),(34,'Robotic Cat','RC','2026-09-02 05:38:50','2026-09-02 05:38:50');
/*!40000 ALTER TABLE `list` ENABLE KEYS */;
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
) ENGINE=InnoDB AUTO_INCREMENT=24 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
INSERT INTO `notifications` VALUES (1,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-1 issued for IT','HO-Requisition-1','Requisition',NULL,'IT','print_product_req.php?req_id=HO-Requisition-1',1,'2026-08-06 15:50:25'),(2,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-2 issued for IT','HO-Requisition-2','Requisition',NULL,'IT','print_product_req.php?req_id=HO-Requisition-2',1,'2026-08-06 15:54:57'),(3,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-3 issued for Md. Al-Amin','HO-Requisition-3','Requisition',NULL,'Md. Al-Amin','print_product_req.php?req_id=HO-Requisition-3',1,'2026-08-12 14:23:19'),(4,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-4 issued for Md. Al-Amin','HO-Requisition-4','Requisition',NULL,'Md. Al-Amin','print_product_req.php?req_id=HO-Requisition-4',1,'2026-08-12 14:33:47'),(5,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-5 issued for Md. Bayezid Hasan Siam','HO-Requisition-5','Requisition',NULL,'Md. Bayezid Hasan Siam','print_product_req.php?req_id=HO-Requisition-5',1,'2026-08-12 14:46:20'),(6,'Email Requisition','Email Requisition Issued','Req #HO-Email-1 (shamiul.pfs) for Md.Rabiul Islam','HO-Email-1','Requisition',NULL,'Md.Rabiul Islam','print_email_req.php?req_id=HO-Email-1',1,'2026-08-11 13:05:03'),(7,'Email Requisition','Email Requisition Issued','Req #HO-Email-2 (alamin.it) for Md. Al-Amin','HO-Email-2','Requisition',NULL,'Md. Al-Amin','print_email_req.php?req_id=HO-Email-2',1,'2026-08-12 14:32:45'),(8,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-6 issued for Md. Al-Amin','HO-Requisition-6','Requisition',NULL,'Md. Al-Amin','print_product_req.php?req_id=HO-Requisition-6',1,'2026-08-12 16:08:10'),(9,'Email Requisition','Email Requisition Issued','Req #HO-Email-3 (alamin.it) for Md. Al-Amin','HO-Email-3','Requisition',NULL,'Md. Al-Amin','print_email_req.php?req_id=HO-Email-3',1,'2026-08-12 16:18:14'),(10,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-7 issued for 2 beneficiaries (Md. Bayezid Hasan Siam, etc.)','HO-Requisition-7','Requisition',NULL,'Md. Bayezid Hasan Siam','print_product_req.php?req_id=HO-Requisition-7',1,'2026-08-13 15:26:13'),(11,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-8 issued for 2 beneficiaries (Md. Bayezid Hasan Siam, etc.)','HO-Requisition-8','Requisition',NULL,'Md. Bayezid Hasan Siam','print_product_req.php?req_id=HO-Requisition-8',1,'2026-08-13 15:58:43'),(12,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-9 issued for Md. Bayezid Hasan Siam','HO-Requisition-9','Requisition',NULL,'Md. Bayezid Hasan Siam','print_product_req.php?req_id=HO-Requisition-9',1,'2026-08-13 16:09:36'),(13,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-10 issued for Md. Bayezid Hasan Siam','HO-Requisition-10','Requisition',NULL,'Md. Bayezid Hasan Siam','print_product_req.php?req_id=HO-Requisition-10',1,'2026-08-13 16:34:18'),(14,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-11 issued for 2 beneficiaries (Md. Bayezid Hasan Siam, etc.)','HO-Requisition-11','Requisition',NULL,'Md. Bayezid Hasan Siam','print_product_req.php?req_id=HO-Requisition-11',1,'2026-08-13 16:49:00'),(15,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-12 issued for Sadia Ul Mim','HO-Requisition-12','Requisition',NULL,'Sadia Ul Mim','print_product_req.php?req_id=HO-Requisition-12',1,'2026-08-15 12:34:15'),(16,'System','New Category Added','Added new category Smart TV (Slug: smart-tv)','2026','Category',NULL,'Smart TV','manage_categories.php',1,'2026-08-17 13:57:30'),(17,'System','New Master Item Added','Added new master item Cooling fan','2026','Category',NULL,'Cooling fan','manage_categories.php',1,'2026-08-17 17:03:38'),(18,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-13 issued for Nusrat Jahan Marjana','HO-Requisition-13','Requisition',NULL,'Nusrat Jahan Marjana','print_product_req.php?req_id=HO-Requisition-13',1,'2026-09-01 10:52:10'),(19,'Email Requisition','Email Requisition Issued','Req #HO-Email-4 (nusrat.it@purbanigroup.com) for Nusrat Jahan Marjana','HO-Email-4','Requisition',NULL,'Nusrat Jahan Marjana','print_email_req.php?req_id=HO-Email-4',1,'2026-09-01 10:54:06'),(20,'System','New Master Item Added','Added new master item Robotic Cat','2026','Category',NULL,'Robotic Cat','manage_categories.php',0,'2026-09-02 11:38:50'),(21,'System','New Company Added','Added new company google (GOOGLE)','2026','Company',NULL,'google','manage_companies.php',0,'2026-09-02 14:53:41'),(22,'System','New Company Added','Added new company dsfgbsdfb (ASDF)','2026','Company',NULL,'dsfgbsdfb','manage_companies.php',1,'2026-09-02 14:59:40'),(23,'System','New Company Added','Added new company Baridhara Home (BH)','17009464','Company',NULL,'Baridhara Home','manage_companies.php',0,'2026-09-02 15:10:25');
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
  PRIMARY KEY (`id`),
  KEY `idx_req_id` (`requisition_id`)
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `product_requisition`
--

LOCK TABLES `product_requisition` WRITE;
/*!40000 ALTER TABLE `product_requisition` DISABLE KEYS */;
INSERT INTO `product_requisition` VALUES (3,'HO-Requisition-1','2026-08-06','2026-08-01','New','IT','Manager','HR & Administration',NULL,'12000130',NULL,NULL,NULL,NULL,NULL,'Laptop','',NULL,NULL,NULL,1,NULL,NULL,NULL,NULL,'2026-08-06 09:50:25'),(4,'HO-Requisition-2','2026-08-06','2010-10-21','Old','IT','Manager','HR & Administration',NULL,'12000130',NULL,NULL,NULL,NULL,NULL,'Laptop','',NULL,NULL,NULL,1,NULL,NULL,NULL,NULL,'2026-08-06 09:54:57'),(5,'HO-Requisition-3','2026-08-12','2025-04-06','New','Md. Abu Hena Mostafa Kamal','Manager','HR & Administration','IT','12000130','Md. Al-Amin','17011223','Assistant Officer','HR & Administration','IT','Laptop','',NULL,NULL,NULL,1,NULL,NULL,NULL,NULL,'2026-08-12 08:23:19'),(6,'HO-Requisition-4','2026-08-12','2025-04-06','New','Md. Abu Hena Mostafa Kamal','Manager','HR & Administration','IT','12000130','Md. Al-Amin','17011223','Assistant Officer','HR & Administration','IT','laptop','',NULL,NULL,NULL,1,NULL,NULL,NULL,NULL,'2026-08-12 08:33:47'),(7,'HO-Requisition-5','2026-08-12','2026-05-16','New','Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT','18003835','Md. Bayezid Hasan Siam','18003835','Assistant Officer','HR & Administration','IT','sfgbxnsadhjmlcksehukfsh er gerugnfjkgnijg jnngje b','',NULL,NULL,NULL,1,NULL,NULL,NULL,NULL,'2026-08-12 08:46:20'),(8,'HO-Requisition-6','2026-08-12','2025-04-06','New','Md. Abu Hena Mostafa Kamal','Manager','HR & Administration','IT','12000130','Md. Al-Amin','17011223','Assistant Officer','HR & Administration','IT','','',NULL,NULL,NULL,1,NULL,NULL,NULL,NULL,'2026-08-12 10:08:10'),(12,'HO-Requisition-7','2026-08-13','2026-05-16','New','Aminul Islam','Manager','Procurement','Local','11000102','Md. Bayezid Hasan Siam','18003835','Assistant Officer','HR & Administration','IT','','',NULL,NULL,NULL,1,NULL,NULL,NULL,NULL,'2026-08-13 09:26:13'),(13,'HO-Requisition-8','2026-08-13','2026-05-16','New','M. Anowarul Mazid (Maruf)','Dy. Manager','Finance & Accounts','Legal','11000110','Md. Bayezid Hasan Siam','18003835','Assistant Officer','HR & Administration','IT','','',NULL,NULL,NULL,1,NULL,NULL,NULL,NULL,'2026-08-13 09:58:43'),(14,'HO-Requisition-9','2026-08-13','2026-05-16','New','Delowara Begam','Manager','Finance & Accounts','Collection & Credit Manag','11000112','Md. Bayezid Hasan Siam','18003835','Assistant Officer','HR & Administration','IT','','',NULL,NULL,NULL,1,NULL,NULL,NULL,NULL,'2026-08-13 10:09:36'),(15,'HO-Requisition-10','2026-08-13','2026-05-16','New','Delowara Begam','Manager','Finance & Accounts','Collection & Credit Manag','11000112','Md. Bayezid Hasan Siam','18003835','Assistant Officer','HR & Administration','IT','','',NULL,NULL,NULL,1,NULL,NULL,NULL,NULL,'2026-08-13 10:34:18'),(16,'HO-Requisition-11','2026-08-13','2026-05-16','New','Delowara Begam','Manager','Finance & Accounts','Collection & Credit Manag','11000112','Md. Bayezid Hasan Siam','18003835','Assistant Officer','HR & Administration','IT','','',NULL,NULL,NULL,1,NULL,NULL,NULL,NULL,'2026-08-13 10:49:00'),(17,'HO-Requisition-12','2026-08-15','2026-05-23','New','Md. Efran Dali','Fashion Designer','Design & Product Development','Design','19000106','Sadia Ul Mim','19000112','Junior Fashion Designer','Design & Product Development','Design','','',NULL,NULL,NULL,1,NULL,NULL,NULL,NULL,'2026-08-15 06:34:15'),(18,'HO-Requisition-13','2026-09-01','2023-10-01','Old','Nusrat Jahan Marjana','Sr. Officer','HR & Administration','IT','17009464','Nusrat Jahan Marjana','17009464','Sr. Officer','HR & Administration','IT','','',NULL,NULL,NULL,1,NULL,NULL,NULL,NULL,'2026-09-01 04:52:10');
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
  `tracking_type` varchar(50) DEFAULT 'Quantity Only',
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `products`
--

LOCK TABLES `products` WRITE;
/*!40000 ALTER TABLE `products` DISABLE KEYS */;
INSERT INTO `products` VALUES (7,'Tecno Megabook T14 Air','DESKTOP',0,'2026-08-04 06:51:58','Serialized Asset'),(6,'HP Elitebook 840-g6','LAPTOP',17,'2026-08-04 05:35:02','Quantity Only'),(8,'Printer Siam','PRINTER',5,'2026-08-06 06:39:02','Quantity Only'),(9,'Motherboard','ACCESSORIES',7,'2026-08-11 08:42:03','Serialized Asset');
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
) ENGINE=InnoDB AUTO_INCREMENT=27 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `requisition_beneficiaries`
--

LOCK TABLES `requisition_beneficiaries` WRITE;
/*!40000 ALTER TABLE `requisition_beneficiaries` DISABLE KEYS */;
INSERT INTO `requisition_beneficiaries` VALUES (13,'HO-Requisition-7','New','2026-05-16','18003835','Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT','2026-08-13 09:26:13'),(14,'HO-Requisition-7','New','1993-04-01','11000110','M. Anowarul Mazid (Maruf)','Dy. Manager','Finance & Accounts','Legal','2026-08-13 09:26:13'),(19,'HO-Requisition-8','New','2026-05-16','18003835','Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT','2026-08-13 09:59:35'),(20,'HO-Requisition-8','New','1990-01-05','11000112','Delowara Begam','Manager','Finance & Accounts','Collection & Credit Manag','2026-08-13 09:59:35'),(21,'HO-Requisition-9','New','2026-05-16','18003835','Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT','2026-08-13 10:09:36'),(22,'HO-Requisition-10','New','2026-05-16','18003835','Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT','2026-08-13 10:34:18'),(23,'HO-Requisition-11','New','2026-05-16','18003835','Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT','2026-08-13 10:49:00'),(24,'HO-Requisition-11','New','1990-08-06','11000109','Md. Shohidul  Islam','DGM (Legal)','Finance & Accounts','Legal','2026-08-13 10:49:00'),(25,'HO-Requisition-12','New','2026-05-23','19000112','Sadia Ul Mim','Junior Fashion Designer','Design & Product Development','Design','2026-08-15 06:34:15'),(26,'HO-Requisition-13','Old','2023-10-01','17009464','Nusrat Jahan Marjana','Sr. Officer','HR & Administration','IT','2026-09-01 04:52:10');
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
  PRIMARY KEY (`id`),
  KEY `idx_req_id` (`requisition_id`)
) ENGINE=InnoDB AUTO_INCREMENT=27 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `requisition_items`
--

LOCK TABLES `requisition_items` WRITE;
/*!40000 ALTER TABLE `requisition_items` DISABLE KEYS */;
INSERT INTO `requisition_items` VALUES (3,'HO-Requisition-1','Ram','16 GB','1','it','Needed','Replacement','HO',NULL),(4,'HO-Requisition-2','HP','Intel Core i3-10100y (4MB Cache, 1.3GHzâ€“3.9GHz)','1','It','Needed','New','HO',NULL),(5,'HO-Requisition-3','HP Notebook','8GB RAM, Intel Core i5','1','Md. Al-Amin','For working purposes','New','HO',NULL),(7,'HO-Requisition-4','HP Notebook',NULL,'1','Md. Al-Amin','For working purposes','New','HO',NULL),(8,'HO-Requisition-5','wegvsd','123','1','asdfgvasdfgb',' sadf vb','New','sxfvsd',NULL),(9,'HO-Requisition-6','Laptop(HP Notebook)','8GB RAM, Intel Core i5','1','Md. Al-Amin','For working purposes','New','HO',NULL),(13,'HO-Requisition-7','csdfcsdv','zxc vafsd f s ef wefb wefb','1','axc asdf ','wcercgwerg','New','vzcx vac',NULL),(14,'HO-Requisition-7','xadgfag','axdrgwsr','1','aexrfgwgf','wsxrfgbwgh','New','axrgfwarg',NULL),(19,'HO-Requisition-8','sdvs','sfdbsdfb','1','sdfbwdf','sfbvsdfbs','New','sfdvs',NULL),(20,'HO-Requisition-8','sdfvgsdfv','sdfbsd','1','sdfvbsdfb','sdfbsdfb','New','sdfbvsdf',NULL),(21,'HO-Requisition-9','qwe','scvzsv ','1','sxfdvcs','sz xcfszx ','New','ewd',NULL),(22,'HO-Requisition-10','qwe','scvzsv ','1','sxfdvcs','sz xcfszx ','New','ewd',NULL),(23,'HO-Requisition-11','xsdfgvsfgvs','sdafbs','1','sdfbvsd','sdfbsdfb','New','asfbvsad',NULL),(24,'HO-Requisition-11','sdfbsdb','sdfb sdfb','1','sdfbsdfb','sdfb dsfb','New','sdfbsdfb',NULL),(25,'HO-Requisition-12','HP Notebook','8GB RAM, Intel Core i5','1','Sadia Ul Mim','For working purposes','New','HO',NULL),(26,'HO-Requisition-13','Laptop','','1','Official Use','','New','HO',NULL);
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
INSERT INTO `scrap` VALUES ('BH','SCRA',100,'BH-SCRA-100','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',101,'BH-SCRA-101','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',102,'BH-SCRA-102','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',103,'BH-SCRA-103','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',104,'BH-SCRA-104','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',105,'BH-SCRA-105','Scrap',NULL,NULL,NULL,NULL,NULL,'Comments',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',106,'BH-SCRA-106','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',107,'BH-SCRA-107','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',108,'BH-SCRA-108','Scrap',NULL,NULL,NULL,NULL,NULL,'Comments',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',109,'BH-SCRA-109','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:41','2026-09-02 09:12:41',NULL,'2026-09-02 11:12:41',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',110,'BH-SCRA-110','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:41','2026-09-02 09:12:41',NULL,'2026-09-02 11:12:41',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',111,'BH-SCRA-111','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:41','2026-09-02 09:12:41',NULL,'2026-09-02 11:12:41',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',112,'BH-SCRA-112','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:41','2026-09-02 09:12:41',NULL,'2026-09-02 11:12:41',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',113,'BH-SCRA-113','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:41','2026-09-02 09:12:41',NULL,'2026-09-02 11:12:41',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',114,'BH-SCRA-114','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:41','2026-09-02 09:12:41',NULL,'2026-09-02 11:12:41',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',115,'BH-SCRA-115','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:41','2026-09-02 09:12:41',NULL,'2026-09-02 11:12:41',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',116,'BH-SCRA-116','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:41','2026-09-02 09:12:41',NULL,'2026-09-02 11:12:41',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',117,'BH-SCRA-117','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:41','2026-09-02 09:12:41',NULL,'2026-09-02 11:12:41',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',118,'BH-SCRA-118','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:41','2026-09-02 09:12:41',NULL,'2026-09-02 11:12:41',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',119,'BH-SCRA-119','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:41','2026-09-02 09:12:41',NULL,'2026-09-02 11:12:41',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',74,'BH-SCRA-74','Scrap','ZKTeco Multibio 700',NULL,NULL,NULL,NULL,'Stored in store room',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',75,'BH-SCRA-75','Scrap',NULL,'Canon E610',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Legal',NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',76,'BH-SCRA-76','Scrap',NULL,'Canon PIXMA IP1980',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Malakar Sir',NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',77,'BH-SCRA-77','Scrap','Canon','Canon Laser short LBP 1210',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Accounts',NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',78,'BH-SCRA-78','Scrap','HP','HP Officejet 7000 Series',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'MD Sir',NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',79,'BH-SCRA-79','Scrap','Epson','Epson LQ-310',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Accounts',NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',80,'BH-SCRA-80','Scrap','Canon','Canon Pixma ip2770',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Mukul Sir',NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',81,'BH-SCRA-81','Scrap','Canon','Canon LBP-6300dn',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Acc&Fin',NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',82,'BH-SCRA-82','Scrap','HP','HP Laserjet Pro M102A',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Ishtiaque Bin Quddus',NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',83,'BH-SCRA-83','Scrap','HP','Hp Deskjet ink advantage',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Farhan sir',NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',84,'BH-SCRA-84','Scrap','Canon','Canon MG6170',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'MD Sir',NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',85,'BH-SCRA-85','Scrap','Canon','Canon E500',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Previous ED sir',NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',86,'BH-SCRA-86','Scrap','Canon','Canon E500',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',87,'BH-SCRA-87','Scrap','HP','HP Laserjet Pro 400',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'IT',NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',88,'BH-SCRA-88','Scrap','Canon','CANON Lide 120',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',89,'BH-SCRA-89','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',90,'BH-SCRA-90','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',91,'BH-SCRA-91','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',92,'BH-SCRA-92','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',93,'BH-SCRA-93','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',94,'BH-SCRA-94','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',95,'BH-SCRA-95','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',96,'BH-SCRA-96','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',97,'BH-SCRA-97','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',98,'BH-SCRA-98','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('BH','SCRA',99,'BH-SCRA-99','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,17009464,'2026-09-02 09:12:40','2026-09-02 09:12:40',NULL,'2026-09-02 11:12:40',NULL,NULL,NULL,NULL,'employee',NULL),('HO','PRNT',22,'HO-PRNT-22','Canon','Canon','Canon Pixma G3020','0000-00-00','','Stock in Hand','','KMTK37390',NULL,'Lake House(Lifesyle)','',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'Lifestyle',0,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'N/A',NULL,NULL,NULL,'','Color','GI-71',NULL,NULL,NULL,NULL,NULL,'',NULL,2026,'2026-08-04 09:47:47','2026-08-06 10:11:19','HO','2026-08-04 15:47:47',NULL,NULL,NULL,NULL,'employee',''),('HO','SCN',2,'HO-SCN-2','Canon','Canon','Canon Lide 120','0000-00-00','','Running','Incentive','',NULL,'HO 1st floor','',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,'N/A',NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,'',NULL,2026,'2026-08-04 09:48:18','2026-08-06 10:11:19','HO','2026-08-04 15:48:18',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',23,'HO-SCRA-23','Scrap','ZKTeco Multibio 700',NULL,NULL,NULL,NULL,'Stored in store room',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',24,'HO-SCRA-24','Scrap',NULL,'Canon E610',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Legal',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',25,'HO-SCRA-25','Scrap',NULL,'Canon PIXMA IP1980',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Malakar Sir',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',26,'HO-SCRA-26','Scrap','Canon','Canon Laser short LBP 1210',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Accounts',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',27,'HO-SCRA-27','Scrap','HP','HP Officejet 7000 Series',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'MD Sir',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',28,'HO-SCRA-28','Scrap','Epson','Epson LQ-310',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Accounts',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',29,'HO-SCRA-29','Scrap','Canon','Canon Pixma ip2770',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Mukul Sir',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',30,'HO-SCRA-30','Scrap','Canon','Canon LBP-6300dn',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Acc&Fin',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',31,'HO-SCRA-31','Scrap','HP','HP Laserjet Pro M102A',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Ishtiaque Bin Quddus',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',32,'HO-SCRA-32','Scrap','HP','Hp Deskjet ink advantage',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Farhan sir',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',33,'HO-SCRA-33','Scrap','Canon','Canon MG6170',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'MD Sir',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',34,'HO-SCRA-34','Scrap','Canon','Canon E500',NULL,NULL,NULL,NULL,'LHFA56624',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Mostofa Sir (Acc&Fin)',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',35,'HO-SCRA-35','Scrap','Canon','Canon E500',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'Previous ED sir',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',36,'HO-SCRA-36','Scrap','Canon','Canon E500',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',37,'HO-SCRA-37','Scrap','HP','HP Laserjet Pro 400',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'IT',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',38,'HO-SCRA-38','Scrap','Canon','CANON Lide 120',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',39,'HO-SCRA-39','Scrap','TOSHIBA','TOSHIBA 2TB',NULL,NULL,NULL,NULL,'76IATQWXTPGC',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'IT',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',40,'HO-SCRA-40','Scrap','TOSHIBA','TOSHIBA 2TB',NULL,NULL,NULL,NULL,'76IATQWZTPGC',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'IT',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',41,'HO-SCRA-41','Scrap','Canon','CANON Lide 110',NULL,NULL,NULL,NULL,'KEFF00225',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'5th Floor',NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',42,'HO-SCRA-42','Scrap','EPSON','LQ310',NULL,NULL,NULL,NULL,'R9DY129708',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',43,'HO-SCRA-43','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',44,'HO-SCRA-44','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',45,'HO-SCRA-45','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',46,'HO-SCRA-46','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',47,'HO-SCRA-47','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',48,'HO-SCRA-48','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',49,'HO-SCRA-49','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',50,'HO-SCRA-50','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',51,'HO-SCRA-51','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',52,'HO-SCRA-52','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',53,'HO-SCRA-53','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',54,'HO-SCRA-54','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',55,'HO-SCRA-55','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',56,'HO-SCRA-56','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',57,'HO-SCRA-57','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',58,'HO-SCRA-58','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',59,'HO-SCRA-59','Scrap',NULL,NULL,NULL,NULL,NULL,'Comments',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',60,'HO-SCRA-60','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',61,'HO-SCRA-61','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',62,'HO-SCRA-62','Scrap',NULL,NULL,NULL,NULL,NULL,'Comments',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',63,'HO-SCRA-63','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',64,'HO-SCRA-64','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',65,'HO-SCRA-65','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',66,'HO-SCRA-66','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',67,'HO-SCRA-67','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',68,'HO-SCRA-68','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',69,'HO-SCRA-69','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',70,'HO-SCRA-70','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',71,'HO-SCRA-71','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',72,'HO-SCRA-72','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL),('HO','SCRA',73,'HO-SCRA-73','Scrap',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,2026,'2026-09-02 08:06:25','2026-09-02 08:06:25',NULL,'2026-09-02 10:06:25',NULL,NULL,NULL,NULL,'employee',NULL);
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
  PRIMARY KEY (`id`)
) ENGINE=MyISAM AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_in`
--

LOCK TABLES `stock_in` WRITE;
/*!40000 ALTER TABLE `stock_in` DISABLE KEYS */;
INSERT INTO `stock_in` VALUES (13,6,18,'2026-08-04 05:36:54','HO','LP','',NULL,'HP','Processor: Intel(R) Core(TM) i7-7700T CPU @ 2.90GHz (8 CPUs) | Ram: 8 GB | Ssd: 500 GB | Hdd: 1TB | Nv: N/A | Display size: 14.00','','2026-08-04','huyef','15625','Computer Source','15Days','3 Years Service Warrenty','','','','','','','In Stock','',''),(14,8,5,'2026-08-06 06:39:58','HO','PNTR','',NULL,'','Black and White','','2026-08-06','HO','909090','Ryans','5','5','','','','','','','In Stock','',''),(15,9,7,'2026-08-11 08:52:37','HO','OTH','195',NULL,'GIGABYTE','Support for Intel Core i7 processors/Intel Core i5 processors/Intel Core i3 processors/Intel Pentium processors/Intel Celeron processors in the LGA1150 package L3 cache varies with CPU','120006AA','2026-08-11','HO','17181920','xyz','15Days','3 years','','','','','','','In Stock','[Multi-Asset Stock In of 7 items. First item shown here. All assets created in accessories_and_others] ','HO-OTH-195');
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
  KEY `idx_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_in_documents`
--

LOCK TABLES `stock_in_documents` WRITE;
/*!40000 ALTER TABLE `stock_in_documents` DISABLE KEYS */;
INSERT INTO `stock_in_documents` VALUES (9,13,'Challan','test.csv data.pdf','HO_STOCKIN_20260804_073654_8B65C0.pdf','pdf','application/pdf',51822,'uploads/stock_documents/2026/08/HO/HO_STOCKIN_20260804_073654_8B65C0.pdf','2026','active','','2026-08-04 05:36:54'),(10,14,'Challan','Untitled document.pdf','HO_STOCKIN_20260806_083958_2AB8C5.pdf','pdf','application/pdf',8959,'uploads/stock_documents/2026/08/HO/HO_STOCKIN_20260806_083958_2AB8C5.pdf','2026','active','','2026-08-06 06:39:58'),(11,15,'Challan','Print Requisition - HO-Requisition-2.pdf','HO_STOCKIN_20260811_105237_7D19F9.pdf','pdf','application/pdf',139136,'uploads/stock_documents/2026/08/HO/HO_STOCKIN_20260811_105237_7D19F9.pdf','2026','active','','2026-08-11 08:52:37');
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
) ENGINE=MyISAM AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_out`
--

LOCK TABLES `stock_out` WRITE;
/*!40000 ALTER TABLE `stock_out` DISABLE KEYS */;
INSERT INTO `stock_out` VALUES (4,6,1,'2026-08-04','12000130','Assigned via Laptop entry (Brand: HP | S/N: 124563245-A | User: Md. Abu Hena Mostafa Kamal | Dept: HR & Administration)','2026-08-04 05:38:36','HO'),(5,6,1,'2026-08-04','18003835','Assigned via Laptop entry (Brand: HP | S/N: 332211 | User: Md. Bayezid Hasan Siam | Dept: HR & Administration)','2026-08-04 07:01:22','HO'),(6,6,1,'2026-08-11','18003610','','2026-08-11 09:47:43','HO');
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
  `device_type` varchar(64) DEFAULT NULL,
  `installed_services` varchar(64) DEFAULT NULL,
  `Host_name` varchar(64) DEFAULT NULL,
  `ip_address` varchar(64) DEFAULT NULL,
  `gateway` varchar(64) DEFAULT NULL,
  `login_url` varchar(2083) DEFAULT NULL,
  `login_port` int(11) DEFAULT NULL,
  `ssh_port` int(11) DEFAULT NULL,
  `other_device_port` int(11) DEFAULT NULL,
  `login_user` varchar(64) DEFAULT NULL,
  `login_password` varchar(64) DEFAULT NULL,
  `db_user` varchar(64) DEFAULT NULL,
  `db_password` varchar(64) DEFAULT NULL,
  `db_version` varchar(100) DEFAULT NULL,
  `wifi_ssid` varchar(100) DEFAULT NULL,
  `ssid_password` varchar(64) DEFAULT NULL,
  `wifi_mode` varchar(64) DEFAULT NULL,
  `installed_location` varchar(100) DEFAULT NULL,
  `p2p` varchar(500) DEFAULT NULL,
  `sn` varchar(500) DEFAULT NULL,
  `others_info` varchar(512) DEFAULT NULL,
  `remarks` varchar(512) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `system_info`
--

LOCK TABLES `system_info` WRITE;
/*!40000 ALTER TABLE `system_info` DISABLE KEYS */;
INSERT INTO `system_info` VALUES (6,'HO','Server','siam','siam','192.168.123.43','192.168.123.44','http://localhost/inventory/system_info.php',2,2,2,'siam','asdf','asd','asd','aa11','','','','siam','asdf','siam234','asdcf','asdc');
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
) ENGINE=InnoDB AUTO_INCREMENT=85 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transfer_history`
--

LOCK TABLES `transfer_history` WRITE;
/*!40000 ALTER TABLE `transfer_history` DISABLE KEYS */;
INSERT INTO `transfer_history` VALUES (84,'2026-08-06 08:05:30','HO','STML','laptop','HO-LP-1',1,2026,'2026-08-06 14:05:30');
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
) ENGINE=InnoDB AUTO_INCREMENT=116 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `upload_history`
--

LOCK TABLES `upload_history` WRITE;
/*!40000 ALTER TABLE `upload_history` DISABLE KEYS */;
INSERT INTO `upload_history` VALUES (53,'[HO] Server.xlsx','Admin User (2026)','2026-08-02 07:02:01','server',17,0,17,17),(54,'[HO] Server.xlsx','Admin User (2026)','2026-08-02 07:02:41','server',17,0,17,17),(55,'[HO] DesktopHO.xlsx','Admin User (2026)','2026-08-02 07:04:49','desktop_pc',119,2,117,117),(56,'[HO] DesktopHO.xlsx','Admin User (2026)','2026-08-02 07:13:17','desktop_pc',119,2,117,117),(57,'[KTL] Server.xlsx','Admin User (2026)','2026-08-02 07:18:16','server',17,0,17,17),(58,'[HO] DesktopHO.xlsx','Admin User (2026)','2026-08-02 07:20:32','desktop_pc',119,17,102,102),(59,'[HO] Photocopios.xlsx','Admin User (2026)','2026-08-02 07:21:51','photocopier',4,0,4,4),(60,'[HO] DesktopHO.xlsx','Admin User (2026)','2026-08-02 07:56:36','desktop_pc',119,118,1,1),(61,'[HO] Server.xlsx','Admin User (2026)','2026-08-02 07:59:10','server',17,0,17,17),(62,'[HO] Server.xlsx','Admin User (2026)','2026-08-02 08:08:19','server',17,9,8,8),(63,'[HO] Photocopios.xlsx','Admin User (2026)','2026-08-02 08:13:33','photocopier',4,4,0,0),(64,'[HO] printer.xlsx','Admin User (2026)','2026-08-02 08:14:30','printer',1,1,0,0),(65,'[HO] PrinterHO.xlsx','Admin User (2026)','2026-08-02 08:16:19','printer',78,78,0,0),(66,'[HO] Laptop.xlsx','Admin User (2026)','2026-08-02 08:18:40','laptop',140,140,0,0),(67,'[HO] printer.xlsx','Admin User (2026)','2026-08-02 08:22:02','printer',1,1,0,0),(68,'[HO] PrinterHO.xlsx','Admin User (2026)','2026-08-02 08:23:03','printer',78,78,0,0),(69,'[HO] PrinterHO.xlsx','Admin User (2026)','2026-08-02 08:28:39','printer',56,56,0,0),(70,'[HO] Laptop.xlsx','Admin User (2026)','2026-08-02 08:35:00','laptop',140,140,0,0),(71,'[HO] Sccaner.xlsx','Admin User (2026)','2026-08-02 08:37:45','scanner',76,76,0,0),(72,'[HO] Laptop.xlsx','Admin User (2026)','2026-08-02 09:04:33','laptop',140,140,0,0),(73,'[HO] Laptop.xlsx','Admin User (2026)','2026-08-02 09:24:31','laptop',140,140,0,0),(74,'[HO] Laptop.xlsx','Admin User (2026)','2026-08-02 09:41:00','laptop',140,140,0,0),(75,'[HO] Server.xlsx','Admin User (2026)','2026-08-02 09:42:24','server',17,17,0,0),(76,'[HO] Laptop.xlsx','Admin User (2026)','2026-08-02 09:50:19','laptop',140,140,0,0),(77,'[HO] Server.xlsx','Admin User (2026)','2026-08-02 09:54:09','server',17,17,0,0),(78,'[HO] Printer.xlsx','Admin User (2026)','2026-08-02 09:56:47','printer',78,78,0,0),(79,'[HO] Printer.xlsx','Admin User (2026)','2026-08-02 10:07:21','printer',78,78,0,0),(80,'[HO] Printer.xlsx','Admin User (2026)','2026-08-02 10:21:36','printer',78,78,0,0),(81,'[HO] DesktopHO.xlsx','Admin User (2026)','2026-08-02 10:53:39','desktop_pc',119,119,0,0),(82,'[HO] Sccaner.xlsx','Admin User (2026)','2026-08-02 10:54:34','scanner',76,76,0,0),(83,'[HO] Photocopios.xlsx','Admin User (2026)','2026-08-02 10:56:13','photocopier',4,4,0,0),(84,'[HO] switch.xlsx','Admin User (2026)','2026-08-02 11:01:09','switch',34,34,0,0),(85,'[HO] Router&AP.xlsx','Admin User (2026)','2026-08-02 11:02:41','router_and_ap',76,74,2,2),(86,'[HO] Router&AP.xlsx','Admin User (2026)','2026-08-02 11:10:07','router_and_ap',76,76,0,0),(87,'[HO] nvr.xlsx','Admin User (2026)','2026-08-02 11:16:57','dvr_nvr',86,7,79,79),(88,'[HO] Book4.xlsx','Admin User (2026)','2026-08-02 11:20:40','cctv',31,31,0,0),(89,'[HO] Book4.xlsx','Admin User (2026)','2026-08-02 11:21:53','projector',31,31,0,0),(90,'[HO] PABX.xlsx','Admin User (2026)','2026-08-04 05:07:28','pabx',23,23,0,0),(91,'[HO] ATTANDANCE.xlsx','Admin User (2026)','2026-08-04 05:09:00','attendance_device',9,9,0,0),(92,'[HO] Laptop.xlsx','Admin User (2026)','2026-08-04 06:59:47','laptop',140,140,0,0),(93,'[HO] Router&AP.xlsx','Admin User (2026)','2026-08-04 07:54:23','router_and_ap',76,76,0,0),(94,'[HO] Book4.xlsx','Admin User (2026)','2026-08-04 08:16:01','accessories_and_others',31,31,0,0),(95,'[HO] DVD-NVR.xlsx','Admin User (2026)','2026-08-04 08:52:50','dvr_nvr',86,7,79,79),(96,'[HO] Server.xlsx','Admin User (2026)','2026-08-04 09:41:09','server',17,8,9,9),(97,'[HO] Server.xlsx','Admin User (2026)','2026-08-04 09:44:30','server',17,17,0,0),(98,'[HO] Laptop.xlsx','Admin User (2026)','2026-08-04 09:46:12','laptop',140,140,0,0),(99,'[HO] DesktopHO.xlsx','Admin User (2026)','2026-08-04 09:47:17','desktop_pc',119,119,0,0),(100,'[HO] PrinterHO.xlsx','Admin User (2026)','2026-08-04 09:47:47','printer',56,56,0,0),(101,'[HO] Sccaner.xlsx','Admin User (2026)','2026-08-04 09:48:18','scanner',76,76,0,0),(102,'[HO] Router&AP.xlsx','Admin User (2026)','2026-08-04 09:52:51','router_and_ap',76,76,0,0),(103,'[HO] switch.xlsx','Admin User (2026)','2026-08-04 09:54:08','switch',34,34,0,0),(104,'[HO] Photocopios.xlsx','Admin User (2026)','2026-08-04 09:54:47','photocopier',4,4,0,0),(105,'[HO] PABX.xlsx','Admin User (2026)','2026-08-04 09:55:47','pabx',23,23,0,0),(106,'[HO] ATTANDANCE.xlsx','Admin User (2026)','2026-08-04 09:56:10','attendance_device',9,9,0,0),(107,'[HO] BOOK8.xlsx','Admin User (2026)','2026-08-04 09:56:59','accessories_and_others',244,194,50,50),(108,'[HO] BOOK8.xlsx','Admin User (2026)','2026-08-04 10:00:02','accessories_and_others',244,194,50,50),(109,'[HO] DesktopHO.xlsx','Admin User (2026)','2026-08-09 10:01:11','desktop_pc',119,119,0,0),(110,'[HO] Server.xlsx','Admin User (2026)','2026-08-09 10:58:07','server',17,17,0,0),(111,'[HO] Sccaner.xlsx','Admin User (2026)','2026-08-11 06:57:00','scanner',76,76,0,0),(112,'[HO] Laptop.xlsx','Admin User (2026)','2026-09-02 04:20:38','laptop',140,0,140,140),(113,'[HO] Laptop.xlsx','Admin User (2026)','2026-09-02 04:51:14','laptop',140,0,140,140),(114,'[HO] Laptop.xlsx','Admin User (2026)','2026-09-02 04:56:37','laptop',140,140,0,0),(115,'[HO] DVD-NVR.xlsx','Admin User (2026)','2026-09-02 05:28:58','dvr_nvr',86,86,0,0);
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
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_history`
--

LOCK TABLES `user_history` WRITE;
/*!40000 ALTER TABLE `user_history` DISABLE KEYS */;
INSERT INTO `user_history` VALUES (1,'0','Abu hena Mostofa Kamal','Manager','N/A','2026-08-01','2026-08-05','Laptop','HO-LP-128','N/A','2026-08-04 16:16:30','Returned to IT','Good'),(2,'0','Md. Abu Hena Mostafa Kamal','Manager','N/A','2026-08-01','2026-08-05','Laptop','HO-LP-61','PF17EWAQ','2026-08-04 16:16:30','Returned to IT','Good'),(3,'0','Abu hena Mostofa Kamal','Manager','N/A','2026-08-01','2026-08-05','Laptop','HO-LP-128','N/A','2026-08-04 16:16:41','Returned to IT','Good'),(4,'0','Md. Abu Hena Mostafa Kamal','Manager','N/A','2026-08-01','2026-08-05','Laptop','HO-LP-61','PF17EWAQ','2026-08-04 16:16:41','Returned to IT','Good'),(5,'0','N/A','N/A','N/A','2026-08-01','2026-08-04','Unknown','HO-LP-128','N/A','2026-08-04 16:17:34','Returned to IT','Good'),(6,'0','N/A','N/A','N/A','2026-08-01','2026-08-04','Unknown','HO-LP-61','N/A','2026-08-04 16:17:34','Returned to IT','Good'),(7,'12000130','Abu hena Mostofa Kamal','Manager','N/A','2026-08-01','2026-08-04','Laptop','HO-LP-128','N/A','2026-08-04 16:22:11','Returned to IT','Good'),(8,'12000130','Md. Abu Hena Mostafa Kamal','Manager','N/A','2026-08-01','2026-08-04','Laptop','HO-LP-61','PF17EWAQ','2026-08-04 16:22:11','Returned to IT','Good'),(9,'11000101','Ram Krishna Banik','Sr. AGM','N/A','2026-07-29','2026-08-04','Laptop','HO-LP-93','PF4ZCHAW','2026-08-04 16:23:30','Returned to IT','Good'),(10,'11000101','R K Banik','N/A','N/A','2026-07-29','2026-08-04','Printer','HO-PRNT-33','KMAW68822','2026-08-04 16:23:30','Returned to IT','Good'),(11,'11000101','Ram Krishna Banik','Sr. AGM','N/A','2026-07-29','2026-08-04','Laptop','HO-LP-93','PF4ZCHAW','2026-08-04 16:43:03','Returned to IT','Good'),(12,'11000101','R K Banik','N/A','N/A','2026-07-29','2026-08-04','Printer','HO-PRNT-33','KMAW68822','2026-08-04 16:43:03','Returned to IT','Good'),(13,'12000130','Abu hena Mostofa Kamal','Manager','N/A','2026-08-01','2026-08-06','Laptop','HO-LP-128','N/A','2026-08-06 13:32:02','Returned to IT','Good'),(14,'12000130','Md. Abu Hena Mostafa Kamal','Manager','N/A','2026-08-01','2026-08-06','Laptop','HO-LP-61','PF17EWAQ','2026-08-06 13:32:02','Returned to IT','Good'),(15,'17005589','Md Paris','Sr. Officer','Commercial','2026-08-11','2026-08-19','Laptop','HO-LP-13','9WBV3G3','2026-08-19 15:44:23','Returned to IT','Good'),(16,'18002301','Asif Islam','Trainee Marchandiser','Marketing','2026-07-27','2026-08-19','Laptop','HO-LP-20','5CG6291JKN','2026-08-19 17:25:10','Returned to IT','Minor Wear');
/*!40000 ALTER TABLE `user_history` ENABLE KEYS */;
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
  `factory_name` varchar(50) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_users_emp_id` (`emp_id`),
  CONSTRAINT `fk_users_emp_id` FOREIGN KEY (`emp_id`) REFERENCES `employee_info` (`emp_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=108 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (105,18003835,'Md. Bayezid Hasan Siam','Assistant Officer','IT','123456','HO','2026-08-04 10:44:59','2026-08-04 10:44:59'),(107,1001,'Playwright Test User','Tester','IT','123456','HO','2026-08-17 05:00:58','2026-08-17 05:00:58');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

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

-- Dump completed on 2026-09-02 16:22:55
