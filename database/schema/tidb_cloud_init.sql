CREATE DATABASE IF NOT EXISTS `inventory_db`;
USE `inventory_db`;
SET FOREIGN_KEY_CHECKS = 0;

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

/*!40000 ALTER TABLE `admin` DISABLE KEYS */;
INSERT INTO `admin` VALUES (14,'18003835','Md. Bayezid Hasan Siam','Asdf_1234','2026-09-08 09:20:48','2026-09-14 06:23:38'),(15,'17009464','Nusrat Jahan Marjana','123','2026-09-20 08:17:22','2026-09-20 08:17:22'),(16,'12000130','Admin User','123','2026-10-05 07:08:34','2026-10-05 07:08:34');
/*!40000 ALTER TABLE `admin` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `asset_repairs` DISABLE KEYS */;
/*!40000 ALTER TABLE `asset_repairs` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `assets` DISABLE KEYS */;
INSERT INTO `assets` VALUES (11,2,'PRSL','LP',1,'PRSL-LP-1','PF17EWAQL','Laptop','ASUS Notebook X456 U',NULL,'2016-10-20','Expired','Out of Order','Old User: Md. Abu Hena Mostafa Kamal, 12000130, Manager-IT, IT, Head Office',18003835,1,1,0,'PRSL','2026-09-16 11:22:26','{\"h_w_replace_history\": \"\", \"processor\": \"Intel Core i5-8250U 1.60 GHz\", \"ram\": \"8 GB\", \"nv\": null, \"ssd\": null, \"hdd\": \"HDD 500 GB\", \"display_size\": \"14\", \"existing_user\": null, \"existing_user_id\": null, \"existing_user_designation\": null, \"existing_section\": \"IT\", \"existing_dept\": null, \"existing_company\": \"Head Office\", \"purchased_for_user\": \"Sharif Razi Al Mahmud\", \"purchased_for_user_id\": \"16000120\", \"purchased_for_user_designation\": \"Manager\", \"purchased_for_dept\": \"HR & Administration\", \"purchased_for_user_company\": \"HO\", \"orig_ndex\": null}','2026-09-16 09:22:26','2026-10-04 09:31:59',0.00),(12,2,'KSML','LP',2,'KSML-LP-2','CND1516QKV','Laptop','HP Laptop 15s-du3561TU',NULL,NULL,NULL,'Running',NULL,18003835,1,1,0,'KSML','2026-09-16 11:22:26','{\"h_w_replace_history\": \"\", \"processor\": \"HP 8th Gen Intel Core i5 8250U (1.60-3.40GHz, 4GB 2400MHz (2 Slot),\\r\\n 1TB 5400rpm HDD, 2GB NVIDIA GeForce 930MX (Laptop)\", \"ram\": \"8 GB\", \"nv\": null, \"ssd\": \"256 GB\", \"hdd\": \"1 TB\", \"display_size\": \"14\", \"existing_user\": \"Md. Shakhawat Hossain\", \"existing_user_id\": \"12000129\", \"existing_user_designation\": \"Sr. Manager\", \"existing_section\": \"IT\", \"existing_dept\": \"HRM & Administration\", \"existing_company\": \"Head Office\", \"purchased_for_user\": \"Md. Shakhawat Hossain\", \"purchased_for_user_id\": \"12000129\", \"purchased_for_user_designation\": \"Sr. Manager\", \"purchased_for_dept\": \"HR & Administration\", \"purchased_for_user_company\": \"HO\", \"orig_ndex\": \"1\", \"update\": \"\"}','2026-09-16 09:22:26','2026-10-04 09:31:59',0.00),(136,2,'KTL','LP',126,'KTL-LP-126','5CG0429PWB','Laptop','HP Elitebook 840-g6','BYTEX (Alpona Plaza, New Elephant Road (Science Lab))','2025-11-10','5Years Service Warrenty','Running',NULL,18003835,1,1,0,'KTL','2026-09-16 11:22:26','{\"h_w_replace_history\": \"\", \"processor\": \"Core i5 8th Gen core i5  8265U\", \"ram\": \"8 GB\", \"nv\": \"512GB\", \"ssd\": null, \"hdd\": null, \"display_size\": \"14\", \"existing_user\": \"Nusrat Jahan Marjana\", \"existing_user_id\": \"17009464\", \"existing_user_designation\": \"Sr. Officer\", \"existing_section\": \"IT\", \"existing_dept\": \"HR & Administration\", \"existing_company\": \"Head Office\", \"purchased_for_user\": \"Emergency IT Support 2\", \"purchased_for_user_id\": null, \"purchased_for_user_designation\": null, \"purchased_for_dept\": \"HR & Administration\", \"purchased_for_user_company\": \"HO\", \"orig_ndex\": \"125\", \"update\": \"\"}','2026-09-16 09:22:26','2026-10-04 09:31:59',0.00),(454,13,'STML','ATT',1,'STML-ATT-1',NULL,'Attendance Device','ZKTeco Multibio 800H',NULL,NULL,'Expired','Running',NULL,18003835,1,1,0,'STML','2026-09-16 11:22:27','{\"specification\": null, \"purchase_for\": \"Head office\", \"orig_ndex\": null}','2026-09-16 09:22:27','2026-09-20 09:11:48',0.00),(692,4,'STML','PNTR',1,'STML-PNTR-1','15423366','Printer','Canon Pixma','Vendor A','2026-09-17','1 Year','In Stock','Test assignment',17101270,1,0,0,NULL,'2026-09-17 14:31:21','{\"specification\": \"Print Speed - 4 PPM Printing Method - Inkjet Resolution - 4800x600 DPI Connectivity - Hi-Speed USB 2.0\", \"existing_user\": \"Md.S\", \"existing_user_id\": 17101270, \"existing_dept\": \"HR & Administration\", \"color_bw\": \"B&W\", \"toner_cartiage\": \"Toner\", \"siam\": \"\"}','2026-09-17 07:20:33','2026-10-04 09:31:59',0.00),(693,4,'STML','PNTR',2,'STML-PNTR-2','5156623258','Printer','Canon MG2570S','Prekite Technologies','2026-09-17','1 Year','Assigned','',18003835,1,0,0,NULL,'2026-09-20 14:06:35','{\"specification\":\"Print Speed - 4 PPM Printing Method - Inkjet Resolution - 4800x600 DPI Connectivity - Hi-Speed USB 2.0\",\"existing_user\":\"Md. Bayezid Hasan Siam\",\"existing_user_id\":\"18003835\",\"existing_dept\":\"HR & Administration\",\"color_bw\":\"\",\"toner_cartiage\":\"\",\"siam\":\"123\",\"user_designation\":\"Assistant Officer\",\"assignment_type\":\"employee\",\"assigned_department\":null,\"type\":\"\",\"installed_location\":\"\"}','2026-09-17 07:20:33','2026-10-04 09:31:59',0.00),(694,3,'STML','DC',105,'STML-DC-105','N/A','Desktop Pc','Clone','','2026-09-17','3 Years','Assigned','',18003835,1,0,0,NULL,'2026-09-17 13:24:21','{\"motherboard\":\"\",\"processor\":\"Intel core i7 12th Gen\",\"ram\":\"32GB\",\"ssd\":\"500 GB\",\"hdd\":\"N/A\",\"existing_user_name\":\"Md.S\",\"existing_user_id\":\"17101270\",\"existing_user_designation\":\"Assistant Officer\",\"existing_section\":\"IT\",\"existing_dept\":\"HR & Administration\",\"existing_company\":\"STML\",\"purchased_for_user\":\"Md.S\",\"purchased_for_user_designation\":\"Assistant Officer\",\"purchased_for_user_section\":\"IT\",\"purchased_for_user_company\":\"STML\",\"purchased_for_dept\":\"HR & Administration\",\"purchased_for_user_id\":\"17101270\",\"installed_location\":\"4rd\",\"graphics_card\":\"N/A\",\"orig_ndex\":\"\"}','2026-09-17 07:24:21','2026-10-04 09:31:59',0.00),(696,13,'STML','ATT',10,'STML-ATT-10','N/A','Attendance Device','SFGJ','Prekite Technologies','2026-09-09','3 Years','Assigned','',18003835,1,0,0,NULL,'2026-09-17 13:35:32','{\"specification\":\"YJKGG\",\"purchase_for\":\"STML\",\"orig_ndex\":\"\"}','2026-09-17 07:35:32','2026-09-20 09:11:48',0.00),(697,10,'STML','CCTV',54,'STML-CCTV-54','N/A','CCTV Camera','DAHUA','Prekite Technologies','2026-09-01','','Assigned','',18003835,1,0,0,NULL,'2026-09-17 13:36:15','{\"specification\":\"YJKGG\",\"purchase_for\":\"STML\",\"installed_date\":\"\",\"orig_ndex\":\"\"}','2026-09-17 07:36:15','2026-09-20 09:11:58',0.00),(698,11,'STML','PRJ',4,'STML-PRJ-4','N/A','Projector','SFGJ','Prekite Technologies','2026-09-02','','Assigned','',18003835,1,0,0,NULL,'2026-09-17 13:39:22','{\"specification\":\"YJKGG\",\"purchase_for\":\"STML\",\"installed_location\":\"4rd\",\"orig_ndex\":\"\"}','2026-09-17 07:39:22','2026-10-04 09:31:59',0.00),(699,12,'HO','PBX',105,'HO-PBX-105','N/A','PABX Machine','Clone','Prekite Technologies','2026-09-01','','Assigned','',18003835,1,1,0,'HO','2026-09-17 13:39:49','{\"specification\":\"YJKGG\",\"purchase_for\":\"STML\",\"installed_location\":\"4rd\",\"orig_ndex\":\"\"}','2026-09-17 07:39:49','2026-10-04 09:31:59',0.00),(700,9,'STML','DVR',5,'STML-DVR-5','N/A','DVR','SFREG','Prekite Technologies','2026-09-01','','Assigned','',18003835,1,0,0,NULL,'2026-09-17 13:41:37','{\"specification\":\"GFJKMYK\",\"purchase_for\":\"STML\",\"orig_ndex\":\"\"}','2026-09-17 07:41:37','2026-10-04 09:31:59',0.00),(701,8,'STML','PHTR',6,'STML-PHTR-6','N/A','Photocopier','TUTKI','Prekite Technologies','2026-09-17','','Assigned','',18003835,1,0,0,NULL,NULL,'{\"specification\":\"VFT756I\",\"purchase_for\":\"STML\",\"installed_location\":\"4rd\",\"installed_date\":\"\",\"orig_ndex\":\"\"}','2026-09-17 07:42:06','2026-10-04 09:31:59',0.00),(702,7,'STML','SW',35,'STML-SW-35','N/A','Switch','IFYJUGJ','Prekite Technologies','2026-09-17','','Assigned','',18003835,1,0,0,NULL,'2026-09-17 13:42:32','{\"specification\":\"GT7U IJYU\",\"purchase_for\":\"STML\",\"orig_ndex\":\"\"}','2026-09-17 07:42:32','2026-10-04 09:31:59',0.00),(703,2,'HO','LP',135,'HO-LP-135','123qwedsa543','Laptop','Asus Tuf Gaming F-15','Ryans','2026-09-20','3 month','Assigned','',18003835,1,0,0,NULL,'2026-09-20 14:11:10','{\"service_warranty\": \"2 years\", \"item_condition\": \"In Stock\", \"purchased_for_user\": \"Md. Bayezid Hasan Siam\", \"purchased_for_user_id\": \"18003835\", \"purchased_for_user_designation\": \"Assistant Officer\", \"purchased_for_dept\": \"HR & Administration\", \"purchased_for_user_section\": \"IT\", \"purchased_for_user_company\": \"HO\", \"existing_user\": \"Md. Bayezid Hasan Siam\", \"existing_user_id\": \"18003835\", \"existing_user_designation\": \"Assistant Officer\", \"existing_dept\": \"HR & Administration\", \"existing_section\": \"IT\", \"existing_company\": \"HO\", \"h_w_replace_history\": \"N/A\", \"processor\": \"core i5 10th gen\", \"ram\": \"16\", \"ssd\": \"256\", \"hdd\": \"1 TB\", \"display_size\": \"15.00\", \"nv\": \"\", \"servicing_date\": \"2026-09-20\"}','2026-09-20 08:09:13','2026-09-23 08:56:12',0.00),(704,6,'KTL','RT',1,'KTL-RT-1','141589KTL','Router','Tenda','Sys Computer','2026-09-01','2 month','Running','',18003835,1,0,0,NULL,'2026-09-21 10:43:08','{\"mode\":\"Router\",\"specification\":\"rsfrhng\",\"purchase_for\":\"N/A\"}','2026-09-21 04:43:08','2026-10-04 09:31:59',0.00),(705,4,'KTL','PNTR',3,'KTL-PNTR-3','14588766795KTL','Printer','Canon','Sys Computer','2026-09-01','','Assigned','',18003835,1,0,0,NULL,'2026-09-21 10:46:51','{\"specification\":\"\",\"existing_user\":null,\"user_designation\":null,\"assignment_type\":\"department\",\"existing_user_id\":null,\"assigned_department\":\"IT\",\"existing_dept\":null,\"type\":\"Shared\",\"color_bw\":\"Color\",\"toner_cartiage\":\"Toner\",\"installed_location\":\"Lake office - IT\"}','2026-09-21 04:46:51','2026-10-04 09:31:59',0.00),(706,5,'KTL','SCN',1,'KTL-SCN-1','181710111161KTL','Scanner','lenovo Thinkpad','Dtech','2026-09-01','','Assigned','',18003835,1,0,0,NULL,'2026-09-21 10:48:16','{\"specification\":\"aaaaa\",\"purchase_for\":null,\"existing_dept\":\"HR & Administration\",\"user_designation\":\"Sr. Manager\",\"installed_location\":\"Lake office - IT\"}','2026-09-21 04:48:16','2026-10-04 09:31:59',0.00),(707,3,'KTL','DC',106,'KTL-DC-106','15161718KTL','Desktop Pc','HP Elitebook 840 G6','','2026-09-01','2 month','Running','',18003835,1,0,0,NULL,'2026-09-21 10:51:50','{\"motherboard\":\"H410\",\"processor\":\"HP 8th Gen Intel Core i5 8250U (1.60-3.40GHz, 4GB 2400MHz (2 Slot), 1TB 5400rpm HDD, 2GB NVIDIA GeForce 930MX (Laptop)\",\"ram\":\"8 GB\",\"ssd\":\"512 GB\",\"hdd\":\"\",\"existing_user_name\":\"Mr.KTL\",\"existing_user_id\":\"1920212223\",\"existing_user_designation\":\"Assistant Officer\",\"existing_section\":\"Marketing & Branding\",\"existing_dept\":\"Marketing\",\"existing_company\":\"KTL\",\"purchased_for_user\":\"Mr.KTL\",\"purchased_for_user_designation\":\"Assistant Officer\",\"purchased_for_user_section\":\"Marketing & Branding\",\"purchased_for_user_company\":\"KTL\",\"purchased_for_dept\":\"Marketing\",\"purchased_for_user_id\":\"1920212220\",\"installed_location\":\"\"}','2026-09-21 04:51:50','2026-10-04 09:31:59',0.00),(708,3,'KTL','DC',107,'KTL-DC-107','ktl14151679578','Desktop Pc','Clone','','2026-09-01','2 month','Running','',18003835,1,0,0,NULL,'2026-09-21 10:55:13','{\"motherboard\":\"H410\",\"processor\":\"Intel(R) Core(TM) i5-8365U CPU @ 1.90GHz\",\"ram\":\"8 GB\",\"ssd\":\"512 GB\",\"hdd\":\"\",\"existing_user_name\":\"Mr.KTL\",\"existing_user_id\":\"1920212223\",\"existing_user_designation\":\"Assistant Officer\",\"existing_section\":\"Marketing & Branding\",\"existing_dept\":\"Marketing\",\"existing_company\":\"KTL\",\"purchased_for_user\":\"Md. Abu Hena Mostafa Kamal\",\"purchased_for_user_designation\":\"Manager\",\"purchased_for_user_section\":\"IT\",\"purchased_for_user_company\":\"HO\",\"purchased_for_dept\":\"HR & Administration\",\"purchased_for_user_id\":\"12000130\",\"installed_location\":\"\"}','2026-09-21 04:55:13','2026-10-04 09:31:59',0.00),(709,20,'HO','FW',1,'HO-FW-1','183562900','Firewall','FortiGate 120G','Bluepill','2026-09-21','3 month','In Stock','',18003835,1,0,0,NULL,'2026-09-21 12:36:20','{\"specification\":\"3123123123123\",\"purchase_for\":\"Nusrat Jahan Marjana\",\"installed_location\":\"\"}','2026-09-21 06:34:39','2026-10-04 09:31:59',0.00),(710,10,'HO','CCTV',1,'HO-CCTV-1','679679679','CCTV Camera','','Dtech','2026-09-21','679679679','In Stock','68568',18003835,1,0,0,NULL,'2026-09-21 12:53:00','{\"specification\":\"\",\"purchase_for\":\"Nusrat Jahan Marjana\"}','2026-09-21 06:51:52','2026-10-04 09:31:59',0.00),(716,2,'KTL','LP',1,'KTL-LP-1','W4N0CX0081314B','Laptop','ASUS Zenbook 14 OLED','','2026-09-22','3 Years','Running','',17009464,1,1,0,'KTL','2026-09-22 16:49:17','{\"service_warranty\":\"\",\"item_condition\":\"Assigned\",\"purchased_for_user\":\"Shah Md. Amanat Ullah\",\"purchased_for_user_id\":\"18004400\",\"purchased_for_user_designation\":\"Head of Marketing\",\"purchased_for_dept\":\"Marketing\",\"purchased_for_user_section\":\"Marketing\",\"purchased_for_user_company\":\"HO\",\"existing_user\":\"Shah Md. Amanat Ullah\",\"existing_user_id\":\"18004400\",\"existing_user_designation\":\"Head of Marketing\",\"existing_dept\":\"Marketing\",\"existing_section\":\"Marketing\",\"existing_company\":\"HO\",\"h_w_replace_history\":\"N/A\",\"processor\":\"UX3405CA QL236W INTEL CORE ULTRA 5CPU 225H 4.90GHZ 13TOP 16GBLPDDR5X\",\"ram\":\"16GB\",\"ssd\":\"512GB\",\"hdd\":\"N/A\",\"nv\":\"N/A\",\"display_size\":\"14.00\",\"servicing_date\":\"0000-00-00\",\"update\":\"\"}','2026-09-22 10:47:23','2026-10-04 09:31:59',0.00),(717,2,NULL,NULL,1,'--1',NULL,'Laptop',NULL,NULL,'0000-00-00',NULL,'Assigned',NULL,18003835,1,0,0,NULL,'2026-09-23 14:56:12','{\"processor\":null,\"ram\":null,\"nv\":null,\"ssd\":null,\"hdd\":null,\"display_size\":\"0.00\",\"existing_user\":null,\"existing_user_id\":null,\"existing_user_designation\":null,\"existing_section\":null,\"existing_dept\":null,\"existing_company\":null,\"purchased_for_user\":null,\"purchased_for_user_id\":null,\"purchased_for_user_section\":null,\"purchased_for_user_company\":null,\"purchased_for_dept\":null,\"service_warranty\":null,\"purchase_condition\":\"New Laptop\",\"servicing_date\":\"0000-00-00\",\"testwarranty\":\"\"}','2026-09-23 08:55:55','2026-10-04 09:31:59',0.00),(718,4,'STML','PNTR',3,'STML-PNTR-3','15423366A','Printer','Canon','Prekite Technologies','2026-09-24','3 Years','Assigned','',20441962,1,0,0,NULL,'2026-09-24 10:47:22','{\"specification\":\"Print Speed - 4 PPM Printing Method - Inkjet Resolution - 4800x600 DPI Connectivity - Hi-Speed USB 2.0\",\"existing_user\":\"Md.S\",\"existing_user_id\":\"17101270\",\"existing_dept\":\"HR & Administration\",\"color_bw\":\"B&W\",\"toner_cartiage\":\"\",\"user_designation\":\"Assistant Officer\",\"assignment_type\":\"employee\",\"assigned_department\":null,\"type\":\"share\",\"installed_location\":\"4rd\",\"siam\":\"\"}','2026-09-24 04:35:56','2026-10-04 09:31:59',0.00),(719,9,'KSML','DVR',1,'KSML-DVR-1','15423366NVR','Tenda TN3116 16 Channel NVR','Tenda TN3116 16 Channel NVR','startech','2026-09-24','1 Years','Assigned','',20441892,1,0,0,NULL,'2026-09-24 11:29:25','{\"specification\":\"Model: TN3108-8P No of Channels: Up to 16-ch Up to 10 TB capacity HDD Sync Playback: Up to 8ch, Backup Mode: Up to 8ch Input Bandwidth: 80Mbps\",\"purchase_for\":\"\"}','2026-09-24 05:29:25','2026-10-04 09:31:59',0.00),(720,2,'KSML','LP',3,'KSML-LP-3','57948','Laptop','Laptop','Requisition #HO-Requisition-5','2026-09-28','3 month','Running','Auto-received from Requisition #HO-Requisition-5',17009464,1,0,0,NULL,'2026-09-28 10:08:45','{\"processor\":\"Core i5 8th Gen core i5  8265U\",\"ram\":\"\",\"nv\":\"M.2 NVMe512GB\",\"ssd\":\"\",\"hdd\":\"\",\"display_size\":\"14.00\",\"existing_user\":\"Nodi\",\"existing_user_id\":\"20441892\",\"existing_user_designation\":\"intern\",\"existing_section\":\"\",\"existing_dept\":\"HR and Administration\",\"existing_company\":\"KSML\",\"purchased_for_user\":\"Nodi\",\"purchased_for_user_id\":\"20441892\",\"purchased_for_user_section\":\"\",\"purchased_for_user_company\":\"KSML\",\"purchased_for_dept\":\"HR and Administration\",\"service_warranty\":\"1 mnth\",\"purchase_condition\":\"RF Laptop\",\"servicing_date\":\"2026-09-28\"}','2026-09-28 04:08:45','2026-10-04 09:31:59',0.00),(721,14,'HO','OTH',1,'HO-OTH-1','1233321','Mouse','','Ryans','2026-09-28','1 Year','Good','Auto-received from Requisition #HO-Requisition-9',18003835,1,0,0,NULL,'2026-09-29 11:40:11','{\"specification\":\"Officea\",\"quantity\":\"1\",\"assign_date\":\"2026-09-28\",\"purchased_for_user\":\"Null\",\"user_id\":\"0\",\"user_designation\":\"Null\",\"user_dept\":\"Null\"}','2026-09-29 05:40:11','2026-10-04 07:03:01',0.00),(722,2,'HO','LP',1,'HO-LP-1','774411','Laptop','Laptop','Star Tech','2026-09-30','','Good','Auto-received from Requisition #HO-Requisition-10',18003835,1,0,0,NULL,'2026-09-30 13:03:15','{\"processor\":\"Core i3, 14th\",\"ram\":\"16\",\"nv\":\"\",\"ssd\":\"256\",\"hdd\":\"1 TB\",\"display_size\":\"15.00\",\"existing_user\":\"Md. Shohidul  Islam\",\"existing_user_id\":\"11000109\",\"existing_user_designation\":\"DGM (Legal)\",\"existing_section\":\"Legal\",\"existing_dept\":\"Finance & Accounts\",\"existing_company\":\"HO\",\"purchased_for_user\":\"Md. Shohidul  Islam\",\"purchased_for_user_id\":\"11000109\",\"purchased_for_user_section\":\"Legal\",\"purchased_for_user_company\":\"HO\",\"purchased_for_dept\":\"Finance & Accounts\",\"service_warranty\":\"\",\"purchase_condition\":\"New Laptop\",\"servicing_date\":\"0000-00-00\"}','2026-09-30 07:03:15','2026-09-30 07:08:43',0.00),(723,14,'HO','OTH',2,'HO-OTH-2','78978978','Mouse','Mouse','Sys Computer','2026-09-30','3423','Assigned','Auto-received from Requisition #HO-Requisition-3 | hjghj',17009464,1,0,0,NULL,'2026-09-30 16:12:33','{\"specification\":\"\",\"quantity\":\"\",\"assign_date\":\"2026-09-30\",\"purchased_for_user\":\"Md. Shakhawat Hossain\",\"user_id\":\"12000129\",\"user_designation\":\"Sr. Manager\",\"user_dept\":\"HR & Administration\"}','2026-09-30 10:12:33','2026-10-04 07:03:01',0.00),(724,2,'HO','LP',1,'HO-LP-1','112234','Laptop','Laptop','Ryans','2026-10-01','1','Running','Auto-received from Requisition #HO-Requisition-9',18003835,1,0,0,NULL,'2026-10-03 10:36:34','{\"processor\":\"core i5, 12th gen\",\"ram\":\"\",\"nv\":\"\",\"ssd\":\"256\",\"hdd\":\"1 TB\",\"display_size\":\"14.00\",\"existing_user\":\"Md. Sakib Rayhan\",\"existing_user_id\":\"11006805\",\"existing_user_designation\":\"Sr. Officer\",\"existing_section\":\"Internal Audit\",\"existing_dept\":\"Internal Audit\",\"existing_company\":\"HO\",\"purchased_for_user\":\"Md. Sakib Rayhan\",\"purchased_for_user_id\":\"11006805\",\"purchased_for_user_section\":\"Internal Audit\",\"purchased_for_user_company\":\"HO\",\"purchased_for_dept\":\"Internal Audit\",\"service_warranty\":\"1\",\"purchase_condition\":\"New Laptop\",\"servicing_date\":\"0000-00-00\"}','2026-10-03 04:36:34','2026-10-04 09:31:59',0.00),(725,2,'HO','LP',1,'HO-LP-1','246810','Laptop','Laptop','Ryans','2026-10-04','','Running','Auto-received from Requisition #HO-Requisition-10 | ergf',18003835,0,0,0,NULL,'2026-10-04 15:54:26','{\"processor\":\"core i5 10th gen\",\"ram\":\"23\",\"nv\":\"\",\"ssd\":\"234\",\"hdd\":\"\",\"display_size\":\"23.00\",\"existing_user\":\"Nusrat Jahan Marjana\",\"existing_user_id\":\"17009464\",\"existing_user_designation\":\"Sr. Officer\",\"existing_section\":\"IT\",\"existing_dept\":\"HR & Administration\",\"existing_company\":\"HO\",\"purchased_for_user\":\"Nusrat Jahan Marjana\",\"purchased_for_user_id\":\"17009464\",\"purchased_for_user_section\":\"IT\",\"purchased_for_user_company\":\"HO\",\"purchased_for_dept\":\"HR & Administration\",\"service_warranty\":\"\",\"purchase_condition\":\"New Laptop\",\"servicing_date\":\"0000-00-00\"}','2026-10-04 09:54:26','2026-10-04 09:54:26',0.00);
/*!40000 ALTER TABLE `assets` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `branch_stocks` DISABLE KEYS */;
INSERT INTO `branch_stocks` VALUES (1,1,'HO',18,'2026-07-23 09:08:41'),(2,3,'HO',21,'2026-07-28 08:33:54'),(3,4,'HO',3,'2026-07-28 10:57:27'),(4,5,'HO',4,'2026-08-01 04:21:08'),(5,6,'HO',17,'2026-08-04 05:36:54'),(6,8,'HO',5,'2026-08-06 06:39:58'),(7,9,'HO',7,'2026-08-11 08:52:37'),(8,13,'HO',15,'2026-09-06 08:44:58'),(9,14,'HO',2,'2026-09-06 09:54:57'),(10,17,'HO',6,'2026-09-07 07:11:40'),(11,19,'KTL',6,'2026-09-08 10:34:54'),(12,20,'KTL',4,'2026-09-08 10:41:32'),(13,22,'STML',10,'2026-09-09 06:21:02'),(14,23,'HO',0,'2026-09-09 06:35:24'),(15,25,'HO',3,'2026-09-13 07:13:12'),(16,26,'HO',0,'2026-09-15 04:43:16'),(17,27,'STML',0,'2026-09-15 08:41:54'),(18,28,'STML',1,'2026-09-17 07:20:33'),(19,38,'HO',3,'2026-09-20 08:09:13'),(20,40,'HO',0,'2026-09-21 06:34:39'),(21,32,'HO',3,'2026-09-21 06:51:52'),(22,44,'HO',0,'2026-09-21 06:55:46'),(23,38,'',4,'2026-09-22 09:03:39'),(24,46,'HO',0,'2026-09-22 10:47:23'),(25,47,'HO',6,'2026-09-23 10:24:35'),(26,48,'HO',1,'2026-09-23 10:24:35'),(27,49,'STML',0,'2026-09-24 04:35:56'),(28,50,'HO',2,'2026-09-24 05:12:51'),(29,51,'HO',3,'2026-09-24 05:12:51'),(30,52,'HO',1,'2026-09-24 05:17:23'),(31,53,'KSML',0,'2026-09-24 05:28:27'),(32,54,'HO',2,'2026-09-24 05:58:10'),(33,55,'HO',3,'2026-09-24 05:58:10'),(34,56,'HO',2,'2026-09-24 07:16:44'),(35,57,'HO',3,'2026-09-24 07:16:44'),(36,28,'HO',1,'2026-09-24 08:59:26'),(37,58,'HO',8,'2026-09-28 04:01:45'),(38,47,'KSML',0,'2026-09-28 04:03:40'),(39,59,'HO',4,'2026-09-28 10:24:22'),(40,60,'HO',6,'2026-09-29 06:02:32'),(41,61,'HO',2,'2026-09-29 08:15:03'),(42,62,'HO',3,'2026-09-29 08:48:42'),(43,63,'HO',1,'2026-10-04 09:30:24');
/*!40000 ALTER TABLE `branch_stocks` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES (1,'Server','server','fas fa-server','active','SVR'),(2,'Laptop','laptop','fas fa-laptop','active','LP'),(3,'Desktop-PC','desktop_pc','fas fa-desktop','active','DC'),(4,'Printer','printer','fas fa-print','active','PNTR'),(5,'Scanner','scanner','fas fa-qrcode','active','SCN'),(6,'Router and AP','router_and_ap','fas fa-wifi','active','RT'),(7,'Switch','switch','fas fa-exchange-alt','active','SW'),(8,'Photocopier','photocopier','fas fa-copy','active','PHTR'),(9,'DVR-NVR','dvr_nvr','fas fa-video','active','DVR'),(10,'CCTV Camera','cctv','fas fa-camera','active','CCTV'),(11,'Projector','projector','fas fa-film','active','PRJ'),(12,'PABX','pabx','fas fa-phone','active','PBX'),(13,'Attendance Device','attendance_device','fas fa-fingerprint','active','ATT'),(14,'Accessories and Others','accessories_and_others','fas fa-tools','active','OTH'),(15,'Smart TV','smart-tv','fas fa-tags','active','TV'),(18,'Starlink Device','starlink-device','fas fa-tags','active','STRD'),(20,'Firewall','firewall','fas fa-tags','active','FW'),(21,'Sensor','sensor','fas fa-tags','active','Sr');
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `companies` DISABLE KEYS */;
INSERT INTO `companies` VALUES (1,'HO','Head Office','Purbani Group Head Office, Dhaka',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(2,'STML','Shohagpur Textiles Mills LTD.','Shohagpur Textiles Mills Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(3,'KSML','Karim Spinning Mills LTD.','Karim Spinning Mills Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(4,'KTL','Karim Textile LTD.','Karim Textile Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(5,'PFL','Purbani Fabrics LTD.','Purbani Fabrics Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(6,'PYDL','Purbani Yarn Dyeing LTD.','Purbani Yarn Dyeing Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(7,'PRSL','Purbani Rotor Spinning LTD.','Purbani Rotor Spinning Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(8,'PSSL','Purbani Synthetic Spinning LTD.','Purbani Synthetic Spinning Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(9,'PFS','Purbani Fashion LTD.','Purbani Fashion Ltd.',NULL,NULL,NULL,1,'2026-09-02 08:41:56','2026-09-02 08:41:56'),(12,'BH','Baridhara Residence','Bashundhara Residential area','','','',1,'2026-09-02 09:10:25','2026-09-02 11:15:14');
/*!40000 ALTER TABLE `companies` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `custom_columns` DISABLE KEYS */;
INSERT INTO `custom_columns` VALUES (5,'server','STML','siam','Siam','text','2026-09-20 06:10:44'),(7,'printer','STML','siam','Siam','text','2026-09-20 06:56:57');
/*!40000 ALTER TABLE `custom_columns` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `edit_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `edit_history` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `email_info` DISABLE KEYS */;
INSERT INTO `email_info` VALUES (1028,'HO','shahmdamanatullah@purbanigroup.com','LnfM8197%H','Shah Md. Amanat Ullah','Head of Marketing','Marketing','Marketing',18004400,'17009464','2026-09-22 12:53:40');
/*!40000 ALTER TABLE `email_info` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `email_requisition` DISABLE KEYS */;
/*!40000 ALTER TABLE `email_requisition` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `email_requisition_beneficiaries` DISABLE KEYS */;
/*!40000 ALTER TABLE `email_requisition_beneficiaries` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `email_requisition_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `email_requisition_items` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `employee_info` DISABLE KEYS */;
INSERT INTO `employee_info` VALUES (200,'Abc',NULL,'Def','Ijk','STML',NULL,''),(500,'asd',NULL,'qwe','rty','STML',NULL,''),(11000101,'Ram Krishna Banik','rkbanik@purbanigroup.com','Sr. AGM','Procurement','HO','1996-09-14','Foreign'),(11000102,'Aminul Islam','aminul.pro@purbanigroup.com','Manager','Procurement','HO','1990-09-24','Local'),(11000105,'S.M. All Amin','sm.alamin@purbanigroup.com','Asst. Manager','Procurement','HO','2010-07-05','Foreign'),(11000106,'Md. Narullah','md.nurullah@purbanigroup.com','Sr. Executive','Procurement','HO','2016-04-16','Local'),(11000109,'Md. Shohidul  Islam','shohidul.islam@purbanigroup.com','DGM (Legal)','Finance & Accounts','HO','1990-08-06','Legal'),(11000110,'M. Anowarul Mazid (Maruf)','mamazid@purbanigroup.com','Dy. Manager','Finance & Accounts','HO','1993-04-01','Legal'),(11000112,'Delowara Begam','delowara.begam@purbanigroup.com','Manager','Finance & Accounts','HO','1990-01-05','Collection & Credit Manag'),(11000113,'Kaiysher Jahan','kjahan@purbanigroup.com','Asst. Manager','Marketing','HO','1993-05-02','In House Documentation'),(11000114,'Bulbul Ahmmed','bulbulahmmed@purbanigroup.com','AGM','Marketing','HO','2008-02-25','Yarn Sales'),(11000115,'Md. Manjurul Hasan','manjurul.hasan@purbanigroup.com','Asst. Manager','Finance & Accounts','HO','2008-08-05','Collection & Credit Manag'),(11000116,'Smrithy Akter','smrithy.akter@purbanigroup.com','Sr. Executive','Marketing','HO','2010-08-17','In House Documentation'),(11000117,'Md. Shakil Bhuiyan','shakil.bhuiyan@purbanigroup.com','Manager','Marketing','HO','2012-11-01','Yarn Sales'),(11000118,'Md. Jahidul Islam',NULL,'Supervisor','Marketing','HO','2013-08-18','Despatch'),(11000122,'Ayesha Khatun Lucky',NULL,'Sr. Officer','HR & Administration','HO','1991-11-23','Admin'),(11000123,'Debasis Kumar Chakroborti',NULL,'Officer','HR & Administration','HO','1998-02-15','Transport'),(11000125,'Monzurul Haque',NULL,'Sr. Driver','HR & Administration','HO','2005-04-06','Transport'),(11000127,'Md. Jahangir Alam',NULL,'Sr. Driver','HR & Administration','HO','2009-12-01','Transport'),(11000129,'Md. Elyas Sarder','elias.it@purbanigroup.com','Sr. IT Assistant','HR & Administration','HO','2010-06-05','IT'),(11000134,'Md. Rubel Hossain',NULL,'Driver','HR & Administration','HO','2016-11-16','Transport'),(11001821,'Abdul Baten Khan','abkhan@purbanigroup.com','Sr. Manager','HR & Administration','HO','1990-01-01','Admin'),(11001844,'Abdul Mannan Sarker','abdul.mannan@purbanigroup.com','Asst. Manager (PA to Chairman)','HR & Administration','HO','1991-10-01','General'),(11001850,'Md. Zakir Hossain',NULL,'Driver','HR & Administration','HO','2017-06-01','Transport'),(11003337,'Goutam Mitra','goutam@purbanigroup.com','Sr. DGM','Marketing','HO','2019-03-31','Yarn Sales'),(11004250,'Omar Faruk',NULL,'Supervisor','Marketing','HO','2020-02-22','Despatch'),(11005338,'Feroj Miah',NULL,'Sr. Procurement Asst.','Marketing','HO','2021-04-01','Despatch'),(11005955,'Sumsul Islam','sumsul.islam@purbanigroup.com','Asst. Manager','Procurement','HO','2021-10-10','Foreign'),(11006319,'Palas Sheil',NULL,'Driver','HR & Administration','HO','2022-02-01','Transport'),(11006613,'Sharif Molla',NULL,'Peon','HR & Administration','HO','2022-06-01','Admin'),(11006614,'Md. Ibrahim Hossen',NULL,'Peon','HR & Administration','HO','2022-06-01','Admin'),(11006805,'Md. Sakib Rayhan','sakib.aud@purbanigroup.com','Sr. Officer','Internal Audit','HO','2022-09-01','Internal Audit'),(11007439,'Asma Begum',NULL,'Cleaner','HR & Administration','HO','2023-10-01','Admin'),(11008530,'Nafis Al Farhan','nafis.hr@purbanigroup.com','Officer','HR & Administration','HO','2024-11-03','HR'),(11008531,'Badsha Bulbul',NULL,'Driver','HR & Administration','HO','2024-12-10','Transport'),(11008641,'Md. Zarzis Hossain','zarzis.aud@purbanigroup.com','AGM','Internal Audit','HO','2025-03-01','Internal Audit'),(11008918,'Md. Masud Rana',NULL,'Messenger','Marketing','HO','2025-07-03','Despatch'),(12000104,'Mahbubul Islam Ripon','mahbubul.islam@purbanigroup.com','Manager','Procurement','HO','2002-08-11','Local'),(12000105,'Sheuli Roy','sheuli.roy@purbanigroup.com','Executive','Procurement','HO','2006-05-20','Local'),(12000109,'Subrata Chowdhury','subrata_ch@purbanigroup.com','Assistant General Manager','Finance & Accounts','HO','2000-09-10','Accounts'),(12000110,'M. H. Chowdhury (Kajol)','kajol.chowdhury@purbanigroup.com','Dy. Manager','Finance & Accounts','HO','2005-01-02','Finance'),(12000111,'Md. Shafiul Alam','shafiul.alam@purbanigroup.com','Deputy Manager','Finance & Accounts','HO','2008-08-02','Finance'),(12000117,'Md. Mozaharul  Islam','mozaharul.islam@purbanigroup.com','Executive','Finance & Accounts','HO','2015-01-01','Accounts'),(12000118,'Md. Shahin','shahinksml@purbanigroup.com','Sr. Manager','Finance & Accounts','HO','2005-05-05','Collection & Credit Manag'),(12000120,'Md. Nur Alam Siddique','nur.alam@purbanigroup.com','Sr. Officer','Marketing','HO','2010-08-01','Despatch'),(12000121,'Hasan-Al- Rahman','hasan.rahman@purbanigroup.com','Executive','Finance & Accounts','HO','2013-12-08','Collection & Credit Manag'),(12000122,'Md. Ali Ansar','ali.ansar@purbanigroup.com','Sr. Executive','Finance & Accounts','HO','2014-02-15','Collection & Credit Manag'),(12000124,'Md. Abdul Hannan Miah','abdul.hannan@purbanigroup.com','Executive','Finance & Accounts','HO','2015-05-20','Collection & Credit Manag'),(12000127,'Md. Kabir Hossain',NULL,'Sr. Supervisor','HR & Administration','HO','1993-08-01','Admin'),(12000128,'Kazi Salauddin',NULL,'Sr. Driver','HR & Administration','HO','2000-08-01','Transport'),(12000129,'Md. Shakhawat Hossain','shakhawat@purbanigroup.com','Sr. Manager','HR & Administration','HO','2006-04-15','IT'),(12000130,'Md. Abu Hena Mostafa Kamal','abuhena@purbanigroup.com','Manager','HR & Administration','HO','2010-11-21','IT'),(12000131,'Md. Sarjamin Sagar','sagar@purbanigroup.com','Senior Manager','HR & Administration','HO','2006-06-01','Civil'),(12000132,'Md. Zahidul Islam','zahidul.islam@purbanigroup.com','Sr. Officer','Procurement','HO','2012-01-01','Foreign'),(12000133,'Shaila Samad','shaila.samad@purbanigroup.com','Sr. Officer','HR & Administration','HO','2012-05-12','Admin'),(12000134,'Roselim Dipika Baroi','roselim.dipika@purbanigroup.com','Front Desk Executive','HR & Administration','HO','2013-08-01','Admin'),(12000137,'Kamal Hossain Thander','kamal.thander@purbanigroup.com','Sr. Executive','HR & Administration','HO','2015-04-01','HR'),(12000139,'Md. Farhad Hossain (Farid)',NULL,'Peon','HR & Administration','HO','2016-01-26','Admin'),(12001666,'Mohammad Hossain','mohammad.hossain@purbanigroup.com','Deputy Manager','Finance & Accounts','HO','2018-10-01','Legal'),(12003059,'Shoaib Hossain','shoaib.hossain@purbanigroup.com','Sr. Officer','Finance & Accounts','HO','2020-12-01','Legal'),(12004487,'A. M. Shahrier','shahrier.civil@purbanigroup.com','Assistant Manager','HR & Administration','HO','2023-03-05','Civil'),(12004494,'Sheikh Mehedi Hasan','mehedi.audit@purbanigroup.com','Officer','Internal Audit','HO','2023-06-10','Internal Audit'),(12004703,'Md. Rafiur Rahman',NULL,'Messenger','Marketing','HO','2023-11-01','Despatch'),(12004853,'Afifa Hossain Anika','anika.fin@purbanigroup.com','Asst. Officer','Finance & Accounts','HO','2024-02-24','Accounts'),(12005080,'Md. Nazmul Hossain','anika.fin@purbanigroup.com','Asst. Officer','Internal Audit','HO','2024-08-04','Internal Audit'),(12005370,'Mithun Roy','mithun.pro@purbanigroup.com','Sr. Officer','Procurement','HO','2025-02-22','Local'),(12005683,'Md. Nurealam Siddki','nure.alom@purbanigroup.com','Assistant General Manager','Procurement','HO','2025-12-01','Foreign'),(13000100,'Md. Monirul Islam (Khokon)','islam.khokon@purbanigroup.com','Asst. Manager','Finance & Accounts','HO','2009-05-02','Collection & Credit Manag'),(13000101,'Md. Nizam Uddin','nizam.uddin@purbanigroup.com','Sr. Officer','Procurement','HO','2013-01-17','Local'),(13000102,'Md. Shafayat Hossain','shafayat.hossain@purbanigroup.com','Officer','Procurement','HO','2014-02-09','Local'),(13000108,'Md. Golam Hossain','golam.hossain@purbanigroup.com','Executive','Marketing','HO','2010-07-20','In House Documentation'),(13000592,'Hosne Aktar Swapna','hosne.aktar@purbanigroup.com','Sr. Officer','Finance & Accounts','HO','2018-07-03','Collection & Credit Manag'),(13001248,'Md. Mokter Hossain','mokter.hossain@purbanigroup.com','Executive','HR & Administration','HO','2021-04-03','Civil'),(13001249,'Suruzul Jamader',NULL,'Driver','HR & Administration','HO','2021-04-01','Transport'),(13001422,'Habibul Hasan Imtiaz','hh.imtiaz@purbanigroup.com','Sr. Executive','Finance & Accounts','HO','2022-01-01','Accounts'),(13001429,'Md. Rezaur Rahman','rezaur.hr@purbanigoup.com','Dy. Manager','HR & Administration','HO','2022-02-06','HR'),(14000100,'Md. Ijajul Karim','ijajcma@purbanigroup.com','Sr. Deputy General Manager','Finance & Accounts','HO','2010-02-07','Accounts'),(14000102,'Serajul Islam','serajul.islam@purbanigroup.com','Sr. Manager','Finance & Accounts','HO','2004-10-02','Accounts'),(14000103,'Kundal Baidya','kundal.baidya@purbanigroup.com','Manager','Finance & Accounts','HO','2011-04-23','Accounts'),(14000105,'Sheikh Md. Istiaque Ahmmed','istiaque_ahmmed@purbanigroup.com','Manager','Marketing','HO','2009-05-02','Yarn Sales'),(14000106,'Md. Zakir Hossain','zakir.pro@purbanigroup.com','Asst. Officer','Procurement','HO','2012-03-11','Local'),(14000107,'Md. Abdur  Razzak','abdur.razzak@purbanigroup.com','Executive','Finance & Accounts','HO','2013-03-11','Collection & Credit Manag'),(14000109,'Kazi Aminul Islam','kazi.aminul@purbanigroup.com','Senior Supervisor','Finance & Accounts','HO','2016-05-02','Finance'),(14000110,'Md. Tipu Sultan',NULL,'Peon','HR & Administration','HO','2012-04-02','Admin'),(14000111,'Dewan Salimuddin Ahmed','dewan.ahmed@purbanigroup.com','Sr. Manager','HR & Administration','HO','2012-04-15','General'),(14000114,'Md. Fahmid Hasan Chowdhury','fahmid.aud@purbanigroup.com','Asst. Manager','Internal Audit','HO','2015-03-01','Internal Audit'),(14000190,'Md. Akter Hossain','akter.hossain@purbanigroup.com','Senior Manager (Marketing Yarn)','Marketing','HO','2018-07-10','Yarn Sales'),(14001348,'Aslam Sheikh',NULL,'Driver','HR & Administration','HO','2020-01-01','Transport'),(14002068,'Parvin Mahbub',NULL,'Cleaner','HR & Administration','HO','2021-09-01','Admin'),(14002583,'Nasirul Islam',NULL,'Driver','HR & Administration','HO','2017-10-10','Transport'),(14003125,'Md. Jamal Khan',NULL,'Driver','HR & Administration','HO','2025-04-20','Admin'),(15000101,'Md. Rokon Uddin','rokon.uddin@purbanigroup.com','Dy. Manager','Procurement','HO','2012-01-26','Local'),(15000102,'Mushfiqur Rahman Bhuiyan','mrbmilad@purbanigroup.com','AGM','Finance & Accounts','HO','1996-03-25','Treasurey'),(15000103,'Mohammad Ali','mamun.cp@purbanigroup.com','Sr. AGM','Finance & Accounts','HO','2003-01-15','Finance'),(15000104,'Mofidul Islam','mofidul.islam@purbanigroup.com','Manager','Finance & Accounts','HO','2005-09-10','Finance'),(15000105,'Abu Syed','abu.syed@purbanigroup.com','Manager','Finance & Accounts','HO','2013-07-01','Accounts'),(15000107,'Shaidur Rahaman  Sajeeb','shaidur.rahaman@purbanigroup.com','Officer','Finance & Accounts','HO','2009-04-20','Collection & Credit Manag'),(15000110,'Abu Halim','abu.halim@purbanigroup.com','Sr. Executive','Finance & Accounts','HO','2007-01-20','Collection & Credit Manag'),(15000115,'Md. Monjurul Ehsan Bhuyan','monzurul.ehsan@purbanigroup.com','Sr. Executive','Finance & Accounts','HO','2013-05-02','Collection & Credit Manag'),(15000116,'Rafiqul Islam  Robi','robi.islam@purbanigroup.com','Officer','HR & Administration','HO','2005-02-10','Admin'),(15000117,'Md. Alamgir Kabir',NULL,'Sr. Driver','HR & Administration','HO','2009-10-04','Transport'),(15000119,'Rina .',NULL,'Office Cleaner','HR & Administration','HO','2011-07-06','Admin'),(15000121,'Suranjit Das','suranjit.aud@purbanigroup.com','Dy. Manager','Internal Audit','HO','2013-08-18','Internal Audit'),(15000122,'Kuhali Teresa Gomes','kuhali@purbanigroup.com','Manager','Marketing','HO','2008-08-16','Co-Ordination'),(15001115,'Mohammad Ataur Rahman','ataur.rahman@purbanigroup.com','Deputy Manager (Yarn Marketing)','Marketing','HO','2018-10-25','Yarn Sales'),(15001261,'Razia Begum',NULL,'Cleaner','HR & Administration','HO','2018-11-17','Admin'),(15001690,'Asiqur Rahman',NULL,'Sr. Driver','HR & Administration','HO','2022-03-01','Transport'),(15001732,'Jannat Ara Sultana Jerin','jerin.finance@purbanigroup.com','Assistant Officer','Finance & Accounts','HO','2022-07-02','Accounts'),(15001824,'Md. Liton',NULL,'Driver','HR & Administration','HO','2022-10-01','Transport'),(15002084,'Ahmed Sharif','sharif.pro@purbanigroup.com','Deputy Manager','Procurement','HO','2024-12-01','Foreign'),(16000100,'Md. Abdur Rahim','abdur.rahim@purbanigroup.com','Deputy General Manager','Marketing','HO','2008-05-14','Dyeing Sales (Sub-Contact'),(16000102,'Mohammad Asadur Rahman','asadur.rahman@purbanigroup.com','Manager','Finance & Accounts','HO','2004-05-01','Finance'),(16000104,'Palash Quazi','palash.quazi@purbanigroup.com','Executive','Finance & Accounts','HO','2014-07-01','Finance'),(16000105,'Md. Safiqul Islam','shafiul.alam@purbanigroup.com','Asst. Manager','Commercial','HO','2014-07-01','Export'),(16000106,'Syed Md. Ismat Kabir','ismat.kabir@purbanigroup.com','Sr. Manager','Procurement','HO','2012-05-17','Foreign'),(16000108,'Ismail Hossain Sarker','ismail.hossain@purbanigroup.com','Manager','Finance & Accounts','HO','1997-11-12','Treasurey'),(16000109,'Sanjoy Kumar Paul','sanjoy.paul@purbanigroup.com','Deputy Manager','Finance & Accounts','HO','2011-12-17','Accounts'),(16000112,'Nazrul  Islam',NULL,'Peon','HR & Administration','HO','2005-06-01','Admin'),(16000113,'Zalal Uddin',NULL,'Transport Assistant','HR & Administration','HO','1992-02-10','Transport'),(16000114,'A. K. M. Noman','noman@purbanigroup.com','Asst. Manager','HR & Administration','HO','2003-10-01','IT'),(16000116,'Md. Farid Mia',NULL,'Driver','HR & Administration','HO','2014-12-01','Transport'),(16000119,'Md. Omar Faruk',NULL,'Driver','HR & Administration','HO','2016-08-23','Transport'),(16000822,'Md. Ishtiaque Bin Quddus','ishtiaque.quddus@purbanigroup.com','DGM (Procurement)','Procurement','HO','2018-04-05','Local'),(16000866,'Sumon Ahmed','sumon.ahmed@purbanigroup.com','Sr. Officer','Commercial','HO','2018-06-27','Customs'),(16001105,'Kamal Kanta Tarafder','kamal.tarafder@purbanigroup.com','Manager','Procurement','HO','2019-04-01','Foreign'),(16001591,'Md. Hasan Habibur Rahman','hasan.hr@purbanigroup.com','Assistant General Manager','HR & Administration','HO','2021-02-01','HR'),(16001916,'Md. Sha Poran',NULL,'Sr. Driver','HR & Administration','HO','2021-11-01','Transport'),(16002128,'Md. Ripon Sarkar',NULL,'Driver','HR & Administration','HO','2022-04-01','Transport'),(16002185,'Md. Kamrul Hasan Foysal','foysal.scm@purbanigroup.com','Officer','Procurement','HO','2022-07-17','Apparel'),(16002349,'Md. Abul Kashem','kashem.aud@purbanigroup.com','Sr. Executive','Internal Audit','HO','2022-09-20','Internal Audit'),(16002472,'Ragib Shahrear Rochi','ragib.shahrear@purbanigroup.com','Assistant Manager','HR & Administration','HO','2022-11-20','HR'),(16002523,'Md. Hasanur Rahman',NULL,'Driver','HR & Administration','HO','2023-02-12','Transport'),(16002541,'Md. Monirul Islam','monirul.legal@purbanigroup.com','Sr. Executive','Finance & Accounts','HO','2023-05-01','Legal'),(16002785,'Irfan Mahmud','irfan.scm@purbanigroup.com','Officer','Procurement','HO','2024-03-21','Apparel'),(16002848,'Susmoy Saha','susmoy.saha@purbanigroup.com','Asst.Officer','Finance & Accounts','HO','2024-06-01','Accounts'),(16002915,'Md. Monirul Islam','monirul.fin@purbanigroup.com','Officer','Finance & Accounts','HO','2024-06-10','Finance'),(16003365,'Md. Abu Hasan','abu.hasan@purbanigroup.com','Assistant Manager','Commercial','HO','2018-01-01','Export'),(16003416,'Md. Mahfuz Alam','mahfuz.mia@purbanigroup.com','Officer (Civil)','HR & Administration','HO','2025-10-04','Civil'),(16003528,'Md. Shaon Sheikh Nahid','shaon.aud@purbanigroup.com','Executive','Internal Audit','HO','2026-03-28','Internal Audit'),(16003529,'Md. Nazmul Hasan','nazmul.pro@purbanigroup.com','Executive','Procurement','HO','2026-04-01','Foreign'),(16003610,'Nazma Khatun','','Peon','HR & Administration','HO','2026-06-01','Admin'),(17000101,'Quashem Rahman (Rizvi)','rizvi@purbanigroup.com','Deputy Manager','Commercial','HO','1995-11-15','Import & Banking'),(17000102,'Kazi Maruf Hasan','kazi.maruf@purbanigroup.com','Asst. Manager','Commercial','HO','2004-11-17','Export'),(17000109,'Ajoy Kumer Basak','akbasak@purbanigroup.com','Sr. AGM','HR & Administration','HO','1997-07-13','Admin'),(17000112,'A. K. M. Shofiqur  Rahman','shofiqur.rahman@purbanigroup.com','Executive','Finance & Accounts','HO','2013-12-01','Accounts'),(17000115,'Krishno Pado Roy (Palash)',NULL,'Sr. Driver','HR & Administration','HO','2006-11-01','Transport'),(17002688,'Md. Abul Hasan',NULL,'Sr. Messenger','Commercial','HO','2018-02-14','Export'),(17003443,'Kalim Ullah','kalimullah.pro@purbanigroup.com','Asst. Officer','Procurement','HO','2018-08-01','Local'),(17003479,'Md. Rasel Sarker','rasel.sarker@purbanigroup.com','Asst. Manager','HR & Administration','HO','2018-10-01','Transport'),(17004793,'Zahangir Alam','zahangir.alam@purbanigroup.com','Executive','Commercial','HO','2020-01-01','Export'),(17005000,'Masud Rana','masud.rana1@purbanigroup.com','Sr. Manager','Commercial','HO','2020-03-01','Export'),(17005589,'Md Paris','paris@purbanigroup.com','Sr. Executive','Commercial','HO','2020-12-07','Export'),(17006778,'Kawsar Alam','kawsar.alam@purbanigroup.com','Sr. Executive','Procurement','HO','2021-10-02','Apparel'),(17007953,'Nurnabi Akter','nurnabi.import@purbanigroup.com','Officer','Commercial','HO','2022-08-01','Import & Banking'),(17009154,'Mohammad Hydar Ullah','masum.acc@purbanigroup.com\'','Officer','Finance & Accounts','HO','2023-08-15','Accounts'),(17009418,'Md. Rashidul Islam','rashidul.islam@purbanigroup.com','Manager','HR & Administration','HO','2023-11-11','General'),(17009464,'Nusrat Jahan Marjana','nusrar.it@purbanigroup.com','Sr. Officer','HR & Administration','HO','2023-10-01','IT'),(17010032,'Ahsan Ibne Zaman','ahsan.scm@purbanigroup.com','Dy. Manager','Procurement','HO','2024-04-20','Apparel'),(17010405,'Md. Masum Biswas','masum@purbanigroup.com','Executive Director','HR & Administration','HO','2024-09-11','Admin'),(17011060,'Md. Ratul Islam Raj',NULL,'Peon','HR & Administration','HO','2024-10-01','Admin'),(17011222,'Kamrul Islam Emon','ahsan.scm@purbanigroup.com','Assistant Officer','Procurement','HO','2025-04-06','Apparel'),(17011223,'Md. Al-Amin','alamin.it@purbanigroup.com','Assistant Officer','HR & Administration','HO','2025-04-06','IT'),(17011461,'Tahmina Akter','win2.sustainability@purbanigroup.com','Assistant Officer','HR & Administration','HO','2025-05-17','General'),(17011463,'Ruqaiah Rahman Tabassum','ruqaiah.scm@purbanigroup.com','Assistant Officer','Procurement','HO','2025-06-05','Apparel'),(17011761,'Md. Khalilur Rahman','khalilur.aud@purbanigroup.com','Assistant Manager','Internal Audit','HO','2025-08-16','Internal Audit'),(17011763,'Md. Moniruzzaman  Biswas','mzaman@purbanigroup.com','Deputy General Manager','Commercial','HO','2006-10-01','Export'),(17011917,'Istiaqe Arman','emtiaz.arman@purbanigroup.com','Deputy Manager','Procurement','HO','2025-09-18','Local'),(17011954,'Md. Mehedi Hassan Murad','murad.pro@purbanigroup.com','Deputy Manager','Procurement','HO','2025-10-04','Local'),(17012025,'Mst. Komela Khatun','komela.scm@purbanigroup.com','Executive','Procurement','HO','2025-10-12','Apparel'),(17012066,'Md. Jshidul Islam',NULL,'Driver','HR & Administration','HO','2025-10-09','Transport'),(17012305,'Md. Din Islam Pathan','dinislam.imp@purbanigroup.com','Assistant Officer','Commercial','HO','2026-01-09','Import & Banking'),(17012458,'Md. Sulaiman Rabby','','Assistant Officer','Finance & Accounts','HO','2026-07-08','Accounts'),(17101270,'Md.S','','Assistant Officer','HR & Administration','STML',NULL,'IT'),(17121371,'Md.B','','Sr.Officer','HR & Administration','KSML',NULL,'IT'),(18000291,'Md. Sahadot Hossain','0','Officer','Procurement','HO','2022-01-15','Apparel'),(18002301,'Asif Islam','asif.mer@purbanigroup.com','Assistant Merchandiser','Marketing','HO','2023-10-07','Co-Ordination'),(18003357,'Md. Biplob Hossain','biplob.exp@purbanigroup.com','Assistant Officer','Commercial','HO','2025-05-13','Export'),(18003394,'Ashis Kumar Bhattacharzee','ashis.imp@purbanigroup.com','Senior Executive','Commercial','HO','2025-08-10','Import & Banking'),(18003397,'Mohammad Nazmul Sakit','nazmul.sakit@purbanigroup.com','Senior Executive','Commercial','HO','2020-01-01','Export'),(18003399,'Abul Kalam Azad','azad.export@purbanigroup.com','Assistant Manager','Commercial','HO','2021-12-04','Export'),(18003401,'Kamrul Islam','emon.scm@purbanigroup.com','Senior Officer','Commercial','HO','2020-09-01','Export'),(18003404,'Md. Nasim',NULL,'Messenger','Commercial','HO','2024-11-02','Export'),(18003405,'T M Aktaruzzaman Ananda','aktaruzzaman.scm@purbanigroup.com','Assistant Officer','Procurement','HO','2024-10-06','Apparel'),(18003406,'Md. Tarikuzzaman Biswas','tarikuzzaman.exp@purbanigroup.com','Senior Executive','Commercial','HO','2025-05-03','Export'),(18003407,'Shihab Uddin Khan','shihab.scm@purbanigroup.com','Assistant General Manager','Procurement','HO','2025-07-01','Apparel'),(18003469,'Md. Rafiquel Islam','rafiquel.aud@purbanigroup.com','Assistant Manager','Internal Audit','HO','2025-10-04','Internal Audit'),(18003487,'Mohammad Mahbubur Rahman','rony.rahman@purbanigroup.com','Senior Manager','Marketing','HO','2025-10-04','Co-Ordination'),(18003601,'Abu Nafis Md. Shiam','nafis.scm@purbanigroup.com','Assistant Officer','Procurement','HO','2025-10-20','Apparel'),(18003640,'Yiasin Ali','yiasin.com@purbanigroup.com','Officer','Commercial','HO','2026-01-01','Export'),(18003774,'Md. Rayhan Chowdhury','rayhan.mer@purbanigroup.com','Senior Merchandiser','Marketing','HO','2026-03-03','Co-Ordination'),(18003775,'Ammani Akter Lili','ammani.mer@purbanigroup.com','Senior Merchandiser','Marketing','HO','2026-03-08','Co-Ordination'),(18003776,'S M Nahinul Islam','orbit.mer@purbanigroup.com','Deputy Manager','Marketing','HO','2026-03-28','Co-Ordination'),(18003777,'Khalid Hassan','khalid.mer@purbanigroup.com','Merchandiser','Marketing','HO','2026-03-28','Co-Ordination'),(18003778,'Asif Khan Arnob','arnob.mer@purbanigroup.com','Merchandiser','Marketing','HO','2026-04-01','Co-Ordination'),(18003834,'Md. Aladin',NULL,'Driver','HR & Administration','HO','2026-04-22','Transport'),(18003835,'Md. Bayezid Hasan Siam','siam.it@purbanigroup.com','Assistant Officer','HR & Administration','HO','2026-05-16','IT'),(18004400,'Shah Md. Amanat Ullah','','Head of Marketing','Marketing','HO','2026-09-06','Marketing'),(19000100,'Md. Shahjalal Sordar','shajalal.lifestyle@purbanigroup.com','Assistant General Manager','Sales & Retail Operation','HO','2025-08-17','Operation'),(19000101,'Barisha Israt Pramanik','barisha@purbanigroup.com','Assistant Manager','Design & Product Development','HO','2020-01-15','Design'),(19000102,'Jubair Sarwar','jubair.sarwar@purbanigroup.com','Assistant Manager','Marketing & Branding','HO','2023-02-15','Marketing & Branding'),(19000103,'Sushanta Kumer Shil','sushanta.fashion@purbanigroup.com','Executive','Merchandising','HO','2023-03-25','Merchandising'),(19000104,'Md. Munna','0','Officer','Wearhouse','HO','2023-06-04','Wearhouse'),(19000105,'Md. Khurshed Alom','khurshed.store@purbanigroup.com','Assistant Officer','Wearhouse','HO','2023-11-01','Wearhouse'),(19000106,'Md. Efran Dali','0','Fashion Designer','Design & Product Development','HO','2024-03-09','Design'),(19000107,'Md. Rafsanjani','rafsanjani@purbanigroup.com','Assistant Officer','Marketing & Branding','HO','2024-10-01','Marketing & Branding'),(19000109,'Md. Mehedi Hasan','mehedi.plsl@purbanigroup.com','Merchandiser','Merchandising','HO','2025-11-01','Merchandising'),(19000110,'Rabeya Bosry Happy','happy.plsl@purbanigroup.com','Executive-CRM','Marketing & Branding','HO','2025-11-01','Marketing & Branding'),(19000111,'Md. Abul Kalam Azad','0','Assistant Manager','Quality Assurance','HO','2026-01-01','Quality'),(19000112,'Sadia Ul Mim',NULL,'Junior Fashion Designer','Design & Product Development','HO','2026-05-23','Design'),(19000113,'Ashiqul Islam','','Senior Executive','Marketing & Branding','HO','2026-07-18','Marketing & Branding'),(20441892,'Nodi',NULL,'intern','HR and Administration','KSML',NULL,''),(20441962,'Nodi',NULL,'Intern','IT','HO',NULL,''),(1920212223,'Mr.KTL','','Assistant Officer','Marketing','KTL','2026-09-01','Marketing & Branding');
/*!40000 ALTER TABLE `employee_info` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
INSERT INTO `notifications` VALUES (84,'Employee','Bulk Employee Import','Processed and imported 205 employee record(s) via Excel','18003835','Employee',NULL,'Bulk Import','manage_employees.php',1,'2026-09-17 12:49:59'),(85,'Employee','Employee Saved','Saved employee Md.S (ID: 17101270) in STML - HR & Administration','17101270','Employee',NULL,'Md.S','manage_employees.php',1,'2026-09-17 13:08:18'),(86,'Employee','Employee Saved','Saved employee Md.B (ID: 17121371) in KSML - HR & Administration','17121371','Employee',NULL,'Md.B','manage_employees.php',1,'2026-09-17 13:14:39'),(87,'Stock In','Stock In Completed','Received 2 unit(s) into STML inventory','ID #60','Stock In',60,'18003835','view_stock_in.php',1,'2026-09-17 13:20:34'),(88,'Transfer','Asset Transferred','Transferred asset (PSN: HO-ATT-1) from HO to STML','HO-ATT-1','Transfer',NULL,'18003835','transfer_history.php',1,'2026-09-17 15:05:24'),(89,'Transfer','Asset Transferred','Transferred asset (PSN: HO-LP-1) from HO to PRSL','HO-LP-1','Transfer',NULL,'18003835','transfer_history.php',1,'2026-09-19 11:24:12'),(90,'Stock In','Stock In Completed','Received 1 unit(s) into HO inventory','ID #62','Stock In',62,'18003835','view_stock_in.php',1,'2026-09-20 14:09:13'),(91,'Transfer','Asset Transferred','Transferred asset (PSN: HO-LP-126) from HO to KSML','HO-LP-126','Transfer',NULL,'17009464','transfer_history.php',1,'2026-09-20 14:29:51'),(92,'Transfer','Asset Transferred','Transferred asset (PSN: HO-LP-2) from HO to KSML','HO-LP-2','Transfer',NULL,'17009464','transfer_history.php',1,'2026-09-20 14:31:30'),(93,'Employee','Employee Saved','Saved employee Mr.KTL (ID: 1920212223) in KTL - Marketing','1920212223','Employee',NULL,'Mr.KTL','manage_employees.php',1,'2026-09-21 10:40:13'),(94,'Stock In','Stock In Completed','Received 1 unit(s) into HO inventory','ID #63','Stock In',63,'18003835','view_stock_in.php',1,'2026-09-21 12:34:39'),(95,'Stock In','Stock In Completed','Received 1 unit(s) into HO inventory','ID #65','Stock In',65,'18003835','view_stock_in.php',1,'2026-09-21 12:51:52'),(96,'Stock In','Stock In Completed','Received 1 unit(s) into HO inventory','ID #66','Stock In',66,'18003835','view_stock_in.php',1,'2026-09-21 12:55:46'),(97,'Stock In','Stock In Completed','Received 2 unit(s) into HO inventory','ID #69','Stock In',69,'18003835','view_stock_in.php',1,'2026-09-22 12:04:52'),(98,'Stock In','Stock In Completed','Received 2 unit(s) into HO inventory','ID #71','Stock In',71,'18003835','view_stock_in.php',1,'2026-09-22 12:42:15'),(99,'Stock In','Stock In Completed','Received 2 unit(s) into  inventory','ID #73','Stock In',73,'Admin User','view_stock_in.php',1,'2026-09-22 15:03:39'),(100,'Stock In','Stock In Completed','Received 2 unit(s) into  inventory','ID #75','Stock In',75,'Admin User','view_stock_in.php',1,'2026-09-22 15:03:52'),(101,'Employee','Employee Saved','Saved employee Shah Md. Amanat Ullah (ID: 18004400) in HO - Marketing','18004400','Employee',NULL,'Shah Md. Amanat Ullah','manage_employees.php',1,'2026-09-22 16:34:20'),(102,'Stock In','Stock In Completed','Received 1 unit(s) into HO inventory','ID #77','Stock In',77,'17009464','stock_in.php',1,'2026-09-22 16:47:23'),(103,'Transfer','Asset Transferred','Transferred asset (PSN: STML-PBX-105) from STML to HO','STML-PBX-105','Transfer',NULL,'17009464','transfer_history.php',1,'2026-09-22 17:08:22'),(104,'Transfer','Asset Transferred','Transferred asset (PSN: HO-LP-1) from HO to KTL','HO-LP-1','Transfer',NULL,'17009464','transfer_history.php',1,'2026-09-22 17:23:10'),(108,'Stock In','Stock In Completed','Received 1 unit(s) into STML inventory','ID #80','Stock In',80,'18003835','stock_in.php',1,'2026-09-24 10:35:56'),(113,'Stock In','Stock In Completed','Received 1 unit(s) into KSML inventory','ID #86','Stock In',86,'20441892','stock_in.php',1,'2026-09-24 11:28:27'),(114,'Transfer','Asset Transferred','Transferred asset (PSN: KSML-LP-126) from KSML to KTL','KSML-LP-126','Transfer',NULL,'20441892','transfer_history.php',1,'2026-09-24 11:31:24'),(141,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-1 issued for 2 beneficiaries (Debasis Kumar Chakroborti, etc.)','HO-Requisition-1','Requisition',NULL,'Debasis Kumar Chakroborti','print_product_req.php?req_id=HO-Requisition-1',1,'2026-09-30 13:06:46'),(142,'Stock In','Requisition #HO-Requisition-1 Partially Received','Processed 1 unit(s) for Requisition #HO-Requisition-1 (Status: Partial).','HO-Requisition-1','Requisition',NULL,'Debasis Kumar Chakroborti','requisition_history.php?search_id=11000123',1,'2026-09-30 13:08:07'),(143,'Stock In','Requisition #HO-Requisition-1 Fully Received','Processed 1 unit(s) for Requisition #HO-Requisition-1 (Status: Completed).','HO-Requisition-1','Requisition',NULL,'Debasis Kumar Chakroborti','requisition_history.php?search_id=11000123',1,'2026-09-30 14:22:37'),(144,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-2 issued for Nusrat Jahan Marjana','HO-Requisition-2','Requisition',NULL,'Nusrat Jahan Marjana','print_product_req.php?req_id=HO-Requisition-2',1,'2026-09-30 15:54:14'),(145,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-3 issued for 4 beneficiaries (Nusrat Jahan Marjana, etc.)','HO-Requisition-3','Requisition',NULL,'Nusrat Jahan Marjana','print_product_req.php?req_id=HO-Requisition-3',1,'2026-09-30 16:03:51'),(146,'Stock In','Requisition #HO-Requisition-3 Partially Received','Processed 4 unit(s) for Requisition #HO-Requisition-3 (Status: Partial).','HO-Requisition-3','Requisition',NULL,'Nusrat Jahan Marjana','requisition_history.php?search_id=17009464',1,'2026-09-30 16:07:31'),(147,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-4 issued for 2 beneficiaries (Alice Tester, etc.)','HO-Requisition-4','Requisition',NULL,'Alice Tester','print_product_req.php?req_id=HO-Requisition-4',1,'2026-10-01 11:19:40'),(148,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-5 issued for 2 beneficiaries (Nusrat Jahan Marjana, etc.)','HO-Requisition-5','Requisition',NULL,'Nusrat Jahan Marjana','print_product_req.php?req_id=HO-Requisition-5',1,'2026-10-01 11:21:43'),(149,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-6 issued for 2 beneficiaries (Nusrat Jahan Marjana, etc.)','HO-Requisition-6','Requisition',NULL,'Nusrat Jahan Marjana','print_product_req.php?req_id=HO-Requisition-6',1,'2026-10-01 12:04:46'),(150,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-7 issued for 2 beneficiaries (Nusrat Jahan Marjana, etc.)','HO-Requisition-7','Requisition',NULL,'Nusrat Jahan Marjana','print_product_req.php?req_id=HO-Requisition-7',1,'2026-10-01 12:09:11'),(151,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-8 issued for 2 beneficiaries (Md. Al-Amin, etc.)','HO-Requisition-8','Requisition',NULL,'Md. Al-Amin','print_product_req.php?req_id=HO-Requisition-8',1,'2026-10-01 13:11:37'),(152,'Stock In','Requisition #HO-Requisition-8 Fully Received','Processed 2 unit(s) for Requisition #HO-Requisition-8 (Status: Completed).','HO-Requisition-8','Requisition',NULL,'Md. Al-Amin','requisition_history.php?search_id=17011223',1,'2026-10-01 13:14:57'),(153,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-9 issued for 2 beneficiaries (Omar Faruk, etc.)','HO-Requisition-9','Requisition',NULL,'Omar Faruk','print_product_req.php?req_id=HO-Requisition-9',1,'2026-10-01 14:30:43'),(154,'Stock In','Requisition #HO-Requisition-9 Fully Received','Processed 2 unit(s) for Requisition #HO-Requisition-9 (Status: Completed).','HO-Requisition-9','Requisition',NULL,'Omar Faruk','requisition_history.php?search_id=11004250',1,'2026-10-01 14:32:44'),(155,'Product Requisition','Product Requisition Issued','Req #HO-Requisition-10 issued for 2 beneficiaries (Nusrat Jahan Marjana, etc.)','HO-Requisition-10','Requisition',NULL,'Nusrat Jahan Marjana','print_product_req.php?req_id=HO-Requisition-10',1,'2026-10-04 13:06:23'),(156,'Stock In','Requisition #HO-Requisition-10 Partially Received','Processed 1 unit(s) for Requisition #HO-Requisition-10 (Status: Partial).','HO-Requisition-10','Requisition',NULL,'Nusrat Jahan Marjana','requisition_history.php?search_id=17009464',1,'2026-10-04 15:04:08'),(157,'Stock In','Requisition #HO-Requisition-10 Partially Received','Processed 1 unit(s) for Requisition #HO-Requisition-10 (Status: Partial).','HO-Requisition-10','Requisition',NULL,'Nusrat Jahan Marjana','requisition_history.php?search_id=17009464',1,'2026-10-04 15:30:24'),(158,'Stock In','Requisition #HO-Requisition-10 Partially Received','Processed 6 unit(s) for Requisition #HO-Requisition-10 (Status: Partial).','HO-Requisition-10','Requisition',NULL,'Nusrat Jahan Marjana','requisition_history.php?search_id=17009464',1,'2026-10-04 15:48:17');
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `product_requisition` DISABLE KEYS */;
INSERT INTO `product_requisition` VALUES (54,'HO-Requisition-1','2026-09-30','1998-02-15','New','Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT','18003835','Debasis Kumar Chakroborti, Md. Masud Rana','11000123, 11008918','Messenger, Officer','HR & Administration, Marketing','Despatch, Transport','','',NULL,'Laptop','Core i3, 14th',2,'Debasis Kumar Chakroborti (11000123), Md. Masud Rana (11008918)','Official Work','New','HO','2026-09-30 07:06:46','Completed','uploads/requisition_docs/payslip_HORequisition1_20260930_102237_129ae037f1e1.pdf'),(55,'HO-Requisition-2','2026-09-30','2023-10-01','New','Nusrat Jahan Marjana','Sr. Officer','HR & Administration','IT','17009464','Nusrat Jahan Marjana','17009464','Sr. Officer','HR & Administration','IT','','',NULL,'Laptop, Printer','Canon 1010',2,'Nusrat Jahan Marjana (17009464)','Official Use','New','HO','2026-09-30 09:54:14','Pending',NULL),(56,'HO-Requisition-3','2026-09-30','2023-10-01','Old','Nusrat Jahan Marjana','Sr. Officer','HR & Administration','IT','17009464','Md. Abu Hena Mostafa Kamal, Md. Bayezid Hasan Siam, Md. Shakhawat Hossain, Nusrat Jahan Marjana','12000129, 12000130, 17009464, 18003835','Assistant Officer, Manager, Sr. Manager, Sr. Officer','HR & Administration','IT','','',NULL,'Mouse',NULL,5,'Nusrat Jahan Marjana (17009464), Md. Bayezid Hasan Siam (18003835), Md. Abu Hena Mostafa Kamal (12000130), Md. Shakhawat Hossain (12000129)',NULL,'New','HO','2026-09-30 10:03:51','Partial','uploads/requisition_docs/payslip_HORequisition3_20260930_120731_264080296dc5.pdf'),(57,'HO-Requisition-4','2026-10-01',NULL,'New','Automated Test User','Senior Dev','IT','','1001','Alice Tester, Bob Tester','99001, 99002','','','','','',NULL,'Test Laptop X1','32GB RAM, 1TB SSD',1,'Alice Tester (99001)','Dev Workstation','New','HO','2026-10-01 05:19:39','Pending',NULL),(58,'HO-Requisition-5','2026-10-01','2023-10-01','New','Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT','18003835','Md. Abu Hena Mostafa Kamal, Nusrat Jahan Marjana','12000130, 17009464','Manager, Sr. Officer','HR & Administration','IT','','',NULL,'Laptop','Core i3, 10th',2,'Nusrat Jahan Marjana (17009464), Md. Abu Hena Mostafa Kamal (12000130)',NULL,'New','HO','2026-10-01 05:21:43','Pending',NULL),(59,'HO-Requisition-6','2026-10-01','2023-10-01','New','Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT','18003835','Md. Abu Hena Mostafa Kamal, Nusrat Jahan Marjana','12000130, 17009464','Manager, Sr. Officer','HR & Administration','IT','','',NULL,'Laptop','Core i3, 10th',2,'Nusrat Jahan Marjana (17009464), Md. Abu Hena Mostafa Kamal (12000130)',NULL,'New','HO','2026-10-01 06:04:46','Pending',NULL),(60,'HO-Requisition-7','2026-10-01','2023-10-01','New','Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT','18003835','Md. Abu Hena Mostafa Kamal, Nusrat Jahan Marjana','12000130, 17009464','Manager, Sr. Officer','HR & Administration','IT','','',NULL,'Laptop','Core i3, 10th',2,'Nusrat Jahan Marjana (17009464), Md. Abu Hena Mostafa Kamal (12000130)',NULL,'New','HO','2026-10-01 06:09:11','Pending',NULL),(61,'HO-Requisition-8','2026-10-01','2025-04-06','New','Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT','18003835','Md. Al-Amin, Nusrat Jahan Marjana','17009464, 17011223','Assistant Officer, Sr. Officer','HR & Administration','IT','','',NULL,'Laptop, Printer','100/100; Core i3, 10th',2,'Md. Al-Amin (17011223), Nusrat Jahan Marjana (17009464)','Official Work','New','HO','2026-10-01 07:11:37','Completed','uploads/requisition_docs/payslip_HORequisition8_20261001_131457_111133b1587b.pdf'),(62,'HO-Requisition-9','2026-10-01','2020-02-22','New','Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT','18003835','Md. Sakib Rayhan, Omar Faruk','11004250, 11006805','Sr. Officer, Supervisor','Internal Audit, Marketing','Despatch, Internal Audit','','','112233, 112234','Laptop','core i5, 10th gen; core i5, 12th gen',2,'Md. Sakib Rayhan (11006805), Omar Faruk (11004250)','Personal Work','New','HO','2026-10-01 08:30:43','Completed','uploads/requisition_docs/payslip_HORequisition9_20261001_143244_a97f62312065.pdf'),(63,'HO-Requisition-10','2026-10-04','2023-10-01','New','Nusrat Jahan Marjana','Sr. Officer','HR & Administration','IT','17009464','Md. Bayezid Hasan Siam, Nusrat Jahan Marjana','17009464, 18003835','Assistant Officer, Sr. Officer','HR & Administration','IT','','','246810, mmmmm','Keyboard, Laptop, Mobile, Printer','erer; erewr; eweqw; ewrwer; werwer',9,'Md. Bayezid Hasan Siam (18003835), Nusrat Jahan Marjana (17009464), Urgent User Support','erwer; qweqwe; werwe; werwerer','New','HO','2026-10-04 07:06:23','Partial','uploads/requisition_docs/payslip_HORequisition10_20261004_154817_b862d574e764.pdf');
/*!40000 ALTER TABLE `product_requisition` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `products` DISABLE KEYS */;
INSERT INTO `products` VALUES (41,'Dahua','CCTV Camera',0,'2026-09-21 06:40:08','Serialized Asset',0.00),(40,'Fortigate 120G','Firewall',0,'2026-09-21 06:28:49','Serialized Asset',0.00),(39,'Scanner','SCANNER',0,'2026-09-21 04:48:16','Serialized Asset',0.00),(38,'Asus Tuf Gaming F-15','Laptop',5,'2026-09-20 08:07:27','Serialized Asset',0.00),(37,'Switch','SWITCH',0,'2026-09-17 07:42:32','Serialized Asset',0.00),(36,'Photocopier','PHOTOCOPIER',0,'2026-09-17 07:42:06','Serialized Asset',0.00),(35,'Dvr nvr','DVR_NVR',0,'2026-09-17 07:41:37','Serialized Asset',0.00),(34,'Pabx','PABX',0,'2026-09-17 07:39:49','Serialized Asset',0.00),(33,'Projector','PROJECTOR',0,'2026-09-17 07:39:22','Serialized Asset',0.00),(32,'Cctv','CCTV',3,'2026-09-17 07:36:15','Serialized Asset',0.00),(31,'Attendance device','ATTENDANCE_DEVICE',0,'2026-09-17 07:35:32','Serialized Asset',0.00),(30,'Accessories and others','ACCESSORIES_AND_OTHERS',0,'2026-09-17 07:31:42','Serialized Asset',0.00),(29,'Desktop pc','DESKTOP_PC',0,'2026-09-17 07:24:21','Serialized Asset',0.00),(28,'Canon MG2570S','Printer',1,'2026-09-17 07:17:17','Serialized Asset',0.00),(42,'Bullet Camera - Dahua','CCTV Camera',0,'2026-09-21 06:40:43','Serialized Asset',0.00),(43,'Dome Camera','CCTV Camera',0,'2026-09-21 06:43:27','Serialized Asset',0.00),(44,'HO Pavilion','Laptop',0,'2026-09-21 06:54:08','Serialized Asset',0.00),(45,'Cudy','Router and AP',0,'2026-09-21 11:15:09','Serialized Asset',2000.00),(46,'ASUS Zenbook 14 OLED','Laptop',0,'2026-09-22 10:47:23','Serialized Asset',0.00),(47,'Laptop','General Hardware',6,'2026-09-23 10:24:35','Quantity Only',50000.00),(48,'Server','General Hardware',1,'2026-09-23 10:24:35','Quantity Only',0.00),(49,'Canon','Printer',0,'2026-09-24 04:35:56','Serialized Asset',100000.00),(58,'Mouse','Accessories and Others',8,'2026-09-28 04:01:45','Quantity Only',0.00),(53,'Tenda TN3116 16 Channel NVR','DVR-NVR',0,'2026-09-24 05:28:27','Serialized Asset',105000.00),(52,'zzzzzz','General Hardware',1,'2026-09-24 05:17:23','Quantity Only',10.00),(59,'printer','Printer',4,'2026-09-28 10:24:22','Quantity Only',99999.00),(60,'Keyboard','Accessories and Others',6,'2026-09-29 06:02:32','Quantity Only',0.00),(61,'bweherbqwf','General Hardware',2,'2026-09-29 08:15:03','Quantity Only',450.00),(62,'Test Office Monitor 24','Accessories and Others',3,'2026-09-29 08:48:42','Quantity Only',150.00),(63,'Mobile','General Hardware',1,'2026-10-04 09:30:24','Quantity Only',5000.00);
/*!40000 ALTER TABLE `products` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `recycle_bin` DISABLE KEYS */;
INSERT INTO `recycle_bin` VALUES ('HO','LP',1,'HO-LP-1','Laptop','Laptop',NULL,'2026-09-30',NULL,'Good','Auto-received from Requisition #HO-Requisition-10','774411',NULL,NULL,NULL,'Star Tech','Core i3, 14th','16','','256','1 TB',15.00,'Md. Shohidul  Islam',11000109,'DGM (Legal)','Finance & Accounts','HO','Md. Shohidul  Islam','',11000109,'','','0000-00-00',NULL,'',NULL,NULL,'Finance & Accounts',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,18003835,'2026-09-30 07:08:43','2026-09-30 07:08:43','2026-09-30 13:03:15','Legal','Legal','HO','employee',NULL),('HO','LP',135,'HO-LP-135','Laptop','Asus Tuf Gaming F-15',NULL,'2026-09-20',NULL,'Assigned','','123qwedsa543',NULL,NULL,NULL,'Ryans','core i5 10th gen','16','','256','1 TB',15.00,'Md. Bayezid Hasan Siam',18003835,'Assistant Officer','HR & Administration','HO','Md. Bayezid Hasan Siam','Assistant Officer',18003835,'3 month','3 month','2026-09-20',NULL,'N/A',NULL,NULL,'HR & Administration',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,18003835,'2026-09-20 09:11:19','2026-09-20 09:11:19','2026-09-20 14:11:10','IT','IT','HO','employee',NULL),('HO','OTH',1,'HO-OTH-1','Mouse','','Officea','2026-09-28','1 Year','Good','Auto-received from Requisition #HO-Requisition-9','1233321',NULL,NULL,'Ryans',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,'N/A',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'1','2026-09-28',0,'','',18003835,'0000-00-00 00:00:00','0000-00-00 00:00:00','2026-09-29 11:40:11',NULL,NULL,NULL,'employee',NULL),('HO','OTH',2,'HO-OTH-2','Mouse','Mouse','','2026-09-30','3423','Assigned','Auto-received from Requisition #HO-Requisition-3 | hjghj','78978978',NULL,NULL,'Sys Computer',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'Md. Shakhawat Hossain',NULL,NULL,NULL,NULL,NULL,NULL,'N/A',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'','2026-09-30',12000129,'Sr. Manager','HR & Administration',17009464,'0000-00-00 00:00:00','0000-00-00 00:00:00','2026-09-30 16:12:33',NULL,NULL,NULL,'employee',NULL),('KTL','DC',106,'KTL-DC-106','Desktop Pc','HP Elitebook 840 G6',NULL,'2026-09-01','2 month','Running','','15161718KTL',NULL,'',NULL,'','HP 8th Gen Intel Core i5 8250U (1.60-3.40GHz, 4GB 2400MHz (2 Slot), 1TB 5400rpm HDD, 2GB NVIDIA GeForce 930MX (Laptop)','8 GB',NULL,'512 GB','',NULL,NULL,1920212223,'Assistant Officer','Marketing','KTL','Mr.KTL','Assistant Officer',1920212220,NULL,NULL,NULL,NULL,'','H410','Mr.KTL','Marketing',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,18003835,'2026-10-04 09:31:59','2026-10-04 09:31:59','2026-09-21 10:51:50','Marketing & Branding','Marketing & Branding','KTL','employee',NULL),('KTL','DC',107,'KTL-DC-107','Desktop Pc','Clone',NULL,'2026-09-01','2 month','Running','','ktl14151679578',NULL,'',NULL,'','Intel(R) Core(TM) i5-8365U CPU @ 1.90GHz','8 GB',NULL,'512 GB','',NULL,NULL,1920212223,'Assistant Officer','Marketing','KTL','Md. Abu Hena Mostafa Kamal','Manager',12000130,NULL,NULL,NULL,NULL,'','H410','Mr.KTL','HR & Administration',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,18003835,'2026-10-04 09:31:59','2026-10-04 09:31:59','2026-09-21 10:55:13','Marketing & Branding','IT','HO','employee',NULL),('STML','ATT',1,'STML-ATT-1','Attendance Device','ZKTeco Multibio 800H','','0000-00-00','Expired','Running','','',NULL,NULL,'',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'N/A',NULL,NULL,NULL,NULL,NULL,NULL,'Head office',NULL,NULL,NULL,NULL,NULL,NULL,18003835,'0000-00-00 00:00:00','0000-00-00 00:00:00','2026-09-16 11:22:27',NULL,NULL,NULL,'employee',NULL),('STML','ATT',10,'STML-ATT-10','Attendance Device','SFGJ','YJKGG','2026-09-09','3 Years','Assigned','','N/A',NULL,NULL,'Prekite Technologies',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'N/A',NULL,NULL,NULL,NULL,NULL,NULL,'STML',NULL,NULL,NULL,NULL,NULL,NULL,18003835,'0000-00-00 00:00:00','0000-00-00 00:00:00','2026-09-17 13:35:32',NULL,NULL,NULL,'employee',NULL),('STML','CCTV',54,'STML-CCTV-54','CCTV Camera','DAHUA','YJKGG','2026-09-01','','Assigned','','N/A',NULL,NULL,'Prekite Technologies',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'N/A',NULL,NULL,NULL,NULL,NULL,NULL,'STML',NULL,NULL,NULL,NULL,NULL,NULL,18003835,'0000-00-00 00:00:00','0000-00-00 00:00:00','2026-09-17 13:36:15',NULL,NULL,NULL,'employee',NULL),('STML','DC',105,'STML-DC-105','Desktop Pc','Clone',NULL,'2026-09-17','3 Years','Assigned','','N/A',NULL,'4rd',NULL,'','Intel core i7 12th Gen','32GB',NULL,'500 GB','N/A',NULL,NULL,17101270,'Assistant Officer','HR & Administration','STML','Md.S','Assistant Officer',17101270,NULL,NULL,NULL,NULL,'','','Md.S','HR & Administration',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,18003835,'2026-10-04 09:31:59','2026-10-04 09:31:59','2026-09-17 13:24:21','IT','IT','STML','employee',NULL);
/*!40000 ALTER TABLE `recycle_bin` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `requisition_beneficiaries` DISABLE KEYS */;
INSERT INTO `requisition_beneficiaries` VALUES (85,'HO-Requisition-1','New','1998-02-15','11000123','Debasis Kumar Chakroborti','Officer','HR & Administration','Transport','2026-09-30 07:06:46'),(86,'HO-Requisition-1','New','2025-07-03','11008918','Md. Masud Rana','Messenger','Marketing','Despatch','2026-09-30 07:06:46'),(88,'HO-Requisition-2','New','2023-10-01','17009464','Nusrat Jahan Marjana','Sr. Officer','HR & Administration','IT','2026-09-30 09:54:31'),(89,'HO-Requisition-3','Old','2023-10-01','17009464','Nusrat Jahan Marjana','Sr. Officer','HR & Administration','IT','2026-09-30 10:03:51'),(90,'HO-Requisition-3','New','2026-05-16','18003835','Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT','2026-09-30 10:03:51'),(91,'HO-Requisition-3','New','2010-11-21','12000130','Md. Abu Hena Mostafa Kamal','Manager','HR & Administration','IT','2026-09-30 10:03:51'),(92,'HO-Requisition-3','New','2006-04-15','12000129','Md. Shakhawat Hossain','Sr. Manager','HR & Administration','IT','2026-09-30 10:03:51'),(93,'HO-Requisition-4','New',NULL,'99001','Alice Tester','','','','2026-10-01 05:19:39'),(94,'HO-Requisition-4','New',NULL,'99002','Bob Tester','','','','2026-10-01 05:19:40'),(95,'HO-Requisition-5','New','2023-10-01','17009464','Nusrat Jahan Marjana','Sr. Officer','HR & Administration','IT','2026-10-01 05:21:43'),(96,'HO-Requisition-5','New','2010-11-21','12000130','Md. Abu Hena Mostafa Kamal','Manager','HR & Administration','IT','2026-10-01 05:21:43'),(97,'HO-Requisition-6','New','2023-10-01','17009464','Nusrat Jahan Marjana','Sr. Officer','HR & Administration','IT','2026-10-01 06:04:46'),(98,'HO-Requisition-6','New','2010-11-21','12000130','Md. Abu Hena Mostafa Kamal','Manager','HR & Administration','IT','2026-10-01 06:04:46'),(99,'HO-Requisition-7','New','2023-10-01','17009464','Nusrat Jahan Marjana','Sr. Officer','HR & Administration','IT','2026-10-01 06:09:11'),(100,'HO-Requisition-7','New','2010-11-21','12000130','Md. Abu Hena Mostafa Kamal','Manager','HR & Administration','IT','2026-10-01 06:09:11'),(101,'HO-Requisition-8','New','2025-04-06','17011223','Md. Al-Amin','Assistant Officer','HR & Administration','IT','2026-10-01 07:11:37'),(102,'HO-Requisition-8','New','2023-10-01','17009464','Nusrat Jahan Marjana','Sr. Officer','HR & Administration','IT','2026-10-01 07:11:37'),(103,'HO-Requisition-9','New','2020-02-22','11004250','Omar Faruk','Supervisor','Marketing','Despatch','2026-10-01 08:30:43'),(104,'HO-Requisition-9','New','2022-09-01','11006805','Md. Sakib Rayhan','Sr. Officer','Internal Audit','Internal Audit','2026-10-01 08:30:43'),(107,'HO-Requisition-10','New','2023-10-01','17009464','Nusrat Jahan Marjana','Sr. Officer','HR & Administration','IT','2026-10-04 07:08:11'),(108,'HO-Requisition-10','New','2026-05-16','18003835','Md. Bayezid Hasan Siam','Assistant Officer','HR & Administration','IT','2026-10-04 07:08:11');
/*!40000 ALTER TABLE `requisition_beneficiaries` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `requisition_items` DISABLE KEYS */;
INSERT INTO `requisition_items` VALUES (97,'HO-Requisition-1','Laptop','Core i3, 14th','2','Debasis Kumar Chakroborti (11000123), Md. Masud Rana (11008918)','Official Work','New','HO',NULL,2,2,0,'Completed'),(100,'HO-Requisition-2','Laptop','','1','Nusrat Jahan Marjana (17009464)','','New','HO',NULL,1,0,1,'Pending'),(101,'HO-Requisition-2','Printer','Canon 1010','1','','Official Use','New','HO',NULL,1,0,1,'Pending'),(102,'HO-Requisition-3','Mouse','','5','Nusrat Jahan Marjana (17009464), Md. Bayezid Hasan Siam (18003835), Md. Abu Hena Mostafa Kamal (12000130), Md. Shakhawat Hossain (12000129)','','New','HO',NULL,5,4,1,'Partial'),(103,'HO-Requisition-4','Test Laptop X1','32GB RAM, 1TB SSD','1','Alice Tester (99001)','Dev Workstation','New','HO',NULL,1,0,1,'Pending'),(104,'HO-Requisition-5','Laptop','Core i3, 10th','2','Nusrat Jahan Marjana (17009464), Md. Abu Hena Mostafa Kamal (12000130)','','New','HO',NULL,2,0,2,'Pending'),(105,'HO-Requisition-6','Laptop','Core i3, 10th','2','Nusrat Jahan Marjana (17009464), Md. Abu Hena Mostafa Kamal (12000130)','','New','HO',NULL,2,0,2,'Pending'),(106,'HO-Requisition-7','Laptop','Core i3, 10th','2','Nusrat Jahan Marjana (17009464), Md. Abu Hena Mostafa Kamal (12000130)','','New','HO',NULL,2,0,2,'Pending'),(107,'HO-Requisition-8','Laptop','Core i3, 10th','1','Md. Al-Amin (17011223)','Official Work','New','HO',NULL,1,1,0,'Completed'),(108,'HO-Requisition-8','Printer','100/100','1','Nusrat Jahan Marjana (17009464)','Official Work','New','HO',NULL,1,1,0,'Completed'),(109,'HO-Requisition-9','Laptop','core i5, 10th gen','1','Omar Faruk (11004250)','Personal Work','New','HO','112233',1,1,0,'Completed'),(110,'HO-Requisition-9','Laptop','core i5, 12th gen','1','Md. Sakib Rayhan (11006805)','Personal Work','New','HO','112234',1,1,0,'Completed'),(116,'HO-Requisition-10','Mobile','erer','1','Nusrat Jahan Marjana (17009464)','werwerer','New','HO','mmmmm',1,1,0,'Completed'),(117,'HO-Requisition-10','Printer','ewrwer','1','Nusrat Jahan Marjana (17009464)','werwe','New','HO',NULL,1,1,0,'Completed'),(118,'HO-Requisition-10','Laptop','erewr','1','Nusrat Jahan Marjana (17009464)','erwer','New','HO','246810',1,1,0,'Completed'),(119,'HO-Requisition-10','Laptop','werwer','1','Md. Bayezid Hasan Siam (18003835)','werwe','New','HO',NULL,1,0,1,'Pending'),(120,'HO-Requisition-10','Keyboard','eweqw','5','Urgent User Support','qweqwe','New','HO',NULL,5,5,0,'Completed');
/*!40000 ALTER TABLE `requisition_items` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `scrap` DISABLE KEYS */;
/*!40000 ALTER TABLE `scrap` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `stock_in` DISABLE KEYS */;
INSERT INTO `stock_in` VALUES (118,47,1,'2026-09-30 07:08:07','HO','LP','1','HO-LP-1',NULL,'Laptop','Core i3, 14th','1122wwss','2026-09-30','HO','CH-55221144','Ryans','','','Debasis Kumar Chakroborti','11000123','Officer','HR & Administration','Transport','HO','In Stock','Auto-received from Requisition #HO-Requisition-1','',50000.00,50000.00,'HO-Requisition-1',97,'completed','11000123'),(119,47,1,'2026-09-30 08:22:37','HO','LP','2','HO-LP-2',NULL,'Laptop','Core i3, 14th','ddssaa','2026-09-30','HO','qqwweerr','Ryans','','','Md. Masud Rana','11008918','Messenger','Marketing','Despatch','HO','In Stock','Auto-received from Requisition #HO-Requisition-1','',0.00,0.00,'HO-Requisition-1',97,'completed','11008918'),(120,58,1,'2026-09-30 10:07:31','HO','OTH','2','HO-OTH-2',NULL,'Mouse','','9789789','2026-09-30','HO','678678','Sys Computer','1','2','A. K. M. Noman','16000114','Asst. Manager','HR & Administration','IT','HO','In Stock','Auto-received from Requisition #HO-Requisition-3 | hjghj','',0.00,0.00,'HO-Requisition-3',102,'completed','16000114'),(121,58,1,'2026-09-30 10:07:31','HO','OTH','3','HO-OTH-3',NULL,'Mouse','','789789789hjgh97','2026-09-30','HO','678678','Sys Computer','1','2','Md. Bayezid Hasan Siam','18003835','Assistant Officer','HR & Administration','IT','HO','In Stock','Auto-received from Requisition #HO-Requisition-3 | hjghj','',0.00,0.00,'HO-Requisition-3',102,'completed','18003835'),(122,58,1,'2026-09-30 10:07:31','HO','OTH','4','HO-OTH-4',NULL,'Mouse','','789789789','2026-09-30','HO','678678','Sys Computer','12','3434','Md. Abu Hena Mostafa Kamal','12000130','Manager','HR & Administration','IT','HO','In Stock','Auto-received from Requisition #HO-Requisition-3 | hjghj','',0.00,0.00,'HO-Requisition-3',102,'completed','12000130'),(124,47,1,'2026-10-01 07:14:57','HO','LP','4','HO-LP-4',NULL,'Laptop','Core i3, 10th','45798678','2026-10-01','HO','11qqaazz','Ryans','5','5','Md. Al-Amin','17011223','Assistant Officer','HR & Administration','IT','HO','In Stock','Auto-received from Requisition #HO-Requisition-8','',3000.00,3000.00,'HO-Requisition-8',107,'completed','17011223'),(125,59,1,'2026-10-01 07:14:57','HO','PNTR','1','HO-PNTR-1',NULL,'Printer','100/100','11qqwweerr','2026-10-01','HO','11qqaazz','Ryans','','','Nusrat Jahan Marjana','17009464','Sr. Officer','HR & Administration','IT','HO','In Stock','Auto-received from Requisition #HO-Requisition-8','',2000.00,2000.00,'HO-Requisition-8',108,'completed','17009464'),(126,47,1,'2026-10-01 08:32:44','HO','LP','112233','112233',NULL,'Laptop','core i5, 10th gen','112233','2026-10-01','HO','102030','Ryans','2','3','Omar Faruk','11004250','Supervisor','Marketing','Despatch','HO','In Stock','Auto-received from Requisition #HO-Requisition-9','112233',70.00,70.00,'HO-Requisition-9',109,'completed','11004250'),(128,59,1,'2026-10-04 09:04:08','HO','PNTR','2','HO-PNTR-2',NULL,'Printer','ewrwer','5456567567','2026-10-04','HO','55443','Global','2','2','Nusrat Jahan Marjana','17009464','Sr. Officer','HR & Administration','IT','HO','In Stock','Auto-received from Requisition #HO-Requisition-10','',45000.00,45000.00,'HO-Requisition-10',117,'completed','17009464'),(129,63,1,'2026-10-04 09:30:24','HO','GEN',NULL,'mmmmm',NULL,'Mobile','erer','mmmmm','2026-10-04','HO','qaz123','Requisition #HO-Requisition-10','','','Nusrat Jahan Marjana','17009464','Sr. Officer','HR & Administration','IT','HO','In Stock','Auto-received from Requisition #HO-Requisition-10','mmmmm',5000.00,5000.00,'HO-Requisition-10',116,'completed','17009464'),(131,60,1,'2026-10-04 09:48:17','HO','OTH','5','HO-OTH-5',NULL,'Keyboard','eweqw','gwerfvwge','2026-10-04','HO','121212','Ryans','','','Nusrat Jahan Marjana','17009464','Sr. Officer','HR & Administration','IT','HO','In Stock','Auto-received from Requisition #HO-Requisition-10 | ergf','',0.00,0.00,'HO-Requisition-10',120,'completed','17009464'),(132,60,1,'2026-10-04 09:48:17','HO','OTH','6','HO-OTH-6',NULL,'Keyboard','eweqw','sdfvsfb','2026-10-04','HO','121212','Ryans','','','Md. Bayezid Hasan Siam','18003835','Assistant Officer','HR & Administration','IT','HO','In Stock','Auto-received from Requisition #HO-Requisition-10 | ergf','',0.00,0.00,'HO-Requisition-10',120,'completed','18003835'),(133,60,1,'2026-10-04 09:48:17','HO','OTH','7','HO-OTH-7',NULL,'Keyboard','eweqw','sdfbvwefb','2026-10-04','HO','121212','Ryans','','','A. K. M. Noman','16000114','Asst. Manager','HR & Administration','IT','HO','In Stock','Auto-received from Requisition #HO-Requisition-10 | ergf','',0.00,0.00,'HO-Requisition-10',120,'completed','16000114'),(134,60,1,'2026-10-04 09:48:17','HO','OTH','8','HO-OTH-8',NULL,'Keyboard','eweqw','sdfbs','2026-10-04','HO','121212','Ryans','','','Afifa Hossain Anika','12004853','Asst. Officer','Finance & Accounts','Accounts','HO','In Stock','Auto-received from Requisition #HO-Requisition-10 | ergf','',0.00,0.00,'HO-Requisition-10',120,'completed','12004853'),(135,60,1,'2026-10-04 09:48:17','HO','OTH','9','HO-OTH-9',NULL,'Keyboard','eweqw','sdfbw','2026-10-04','HO','121212','Ryans','','','Abu Nafis Md. Shiam','18003601','Assistant Officer','Procurement','Apparel','HO','In Stock','Auto-received from Requisition #HO-Requisition-10 | ergf','',0.00,0.00,'HO-Requisition-10',120,'completed','18003601');
/*!40000 ALTER TABLE `stock_in` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `stock_in_documents` DISABLE KEYS */;
INSERT INTO `stock_in_documents` VALUES (57,118,'Payment Slip','Program_1000000002','payslip_HORequisition1_20260930_090807_65e9ce6dd9c4.pdf','pdf','application/pdf',12771658,'uploads/requisition_docs/payslip_HORequisition1_20260930_090807_65e9ce6dd9c4.pdf','18003835','active','Payment slip / invoice document uploaded during Requisition #HO-Requisition-1 receipt.','2026-09-30 07:08:07'),(58,119,'Payment Slip','Knitting_Inspection_3000000001 (1)','payslip_HORequisition1_20260930_102237_129ae037f1e1.pdf','pdf','application/pdf',12771658,'uploads/requisition_docs/payslip_HORequisition1_20260930_102237_129ae037f1e1.pdf','18003835','active','Payment slip / invoice document uploaded during Requisition #HO-Requisition-1 receipt.','2026-09-30 08:22:37'),(59,120,'Payment Slip','Purbani_Group_FortiGate_SOW_(v1)','payslip_HORequisition3_20260930_120731_264080296dc5.pdf','pdf','application/pdf',180145,'uploads/requisition_docs/payslip_HORequisition3_20260930_120731_264080296dc5.pdf','17009464','active','Payment slip / invoice document uploaded during Requisition #HO-Requisition-3 receipt.','2026-09-30 10:07:31'),(60,121,'Payment Slip','Purbani_Group_FortiGate_SOW_(v1)','payslip_HORequisition3_20260930_120731_264080296dc5.pdf','pdf','application/pdf',180145,'uploads/requisition_docs/payslip_HORequisition3_20260930_120731_264080296dc5.pdf','17009464','active','Payment slip / invoice document uploaded during Requisition #HO-Requisition-3 receipt.','2026-09-30 10:07:31'),(61,122,'Payment Slip','Purbani_Group_FortiGate_SOW_(v1)','payslip_HORequisition3_20260930_120731_264080296dc5.pdf','pdf','application/pdf',180145,'uploads/requisition_docs/payslip_HORequisition3_20260930_120731_264080296dc5.pdf','17009464','active','Payment slip / invoice document uploaded during Requisition #HO-Requisition-3 receipt.','2026-09-30 10:07:31'),(63,124,'Payment Slip','Program_1000000002','payslip_HORequisition8_20261001_131457_111133b1587b.pdf','pdf','application/pdf',12771658,'uploads/requisition_docs/payslip_HORequisition8_20261001_131457_111133b1587b.pdf','18003835','active','Payment slip / invoice document uploaded during Requisition #HO-Requisition-8 receipt.','2026-10-01 07:14:57'),(64,125,'Payment Slip','Program_1000000002','payslip_HORequisition8_20261001_131457_111133b1587b.pdf','pdf','application/pdf',12771658,'uploads/requisition_docs/payslip_HORequisition8_20261001_131457_111133b1587b.pdf','18003835','active','Payment slip / invoice document uploaded during Requisition #HO-Requisition-8 receipt.','2026-10-01 07:14:57'),(65,126,'Payment Slip','Program_1000000002-1','payslip_HORequisition9_20261001_143244_a97f62312065.pdf','pdf','application/pdf',12771658,'uploads/requisition_docs/payslip_HORequisition9_20261001_143244_a97f62312065.pdf','18003835','active','Payment slip / invoice document uploaded during Requisition #HO-Requisition-9 receipt.','2026-10-01 08:32:44'),(67,129,'Payment Slip','Program_1000000002-1','payslip_HORequisition10_20261004_153024_d785d71819dc.pdf','pdf','application/pdf',12771658,'uploads/requisition_docs/payslip_HORequisition10_20261004_153024_d785d71819dc.pdf','18003835','active','Payment slip / invoice document uploaded during Requisition #HO-Requisition-10 receipt.','2026-10-04 09:30:24'),(69,131,'Payment Slip','Knitting_Inspection_3000000001 (1)','payslip_HORequisition10_20261004_154817_b862d574e764.pdf','pdf','application/pdf',12771658,'uploads/requisition_docs/payslip_HORequisition10_20261004_154817_b862d574e764.pdf','18003835','active','Payment slip / invoice document uploaded during Requisition #HO-Requisition-10 receipt.','2026-10-04 09:48:17'),(70,132,'Payment Slip','Knitting_Inspection_3000000001 (1)','payslip_HORequisition10_20261004_154817_b862d574e764.pdf','pdf','application/pdf',12771658,'uploads/requisition_docs/payslip_HORequisition10_20261004_154817_b862d574e764.pdf','18003835','active','Payment slip / invoice document uploaded during Requisition #HO-Requisition-10 receipt.','2026-10-04 09:48:17'),(71,133,'Payment Slip','Knitting_Inspection_3000000001 (1)','payslip_HORequisition10_20261004_154817_b862d574e764.pdf','pdf','application/pdf',12771658,'uploads/requisition_docs/payslip_HORequisition10_20261004_154817_b862d574e764.pdf','18003835','active','Payment slip / invoice document uploaded during Requisition #HO-Requisition-10 receipt.','2026-10-04 09:48:17'),(72,134,'Payment Slip','Knitting_Inspection_3000000001 (1)','payslip_HORequisition10_20261004_154817_b862d574e764.pdf','pdf','application/pdf',12771658,'uploads/requisition_docs/payslip_HORequisition10_20261004_154817_b862d574e764.pdf','18003835','active','Payment slip / invoice document uploaded during Requisition #HO-Requisition-10 receipt.','2026-10-04 09:48:17'),(73,135,'Payment Slip','Knitting_Inspection_3000000001 (1)','payslip_HORequisition10_20261004_154817_b862d574e764.pdf','pdf','application/pdf',12771658,'uploads/requisition_docs/payslip_HORequisition10_20261004_154817_b862d574e764.pdf','18003835','active','Payment slip / invoice document uploaded during Requisition #HO-Requisition-10 receipt.','2026-10-04 09:48:17');
/*!40000 ALTER TABLE `stock_in_documents` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `stock_out` DISABLE KEYS */;
INSERT INTO `stock_out` VALUES (27,38,1,'2026-09-20','18003835','Assigned via Laptop entry (Brand: Asus Tuf Gaming F-15 | S/N: 123qwedsa543 | User: Md. Bayezid Hasan Siam | Dept: HR & Administration)','2026-09-20 08:11:10','HO'),(26,28,1,'2026-09-20','18003835','Assigned via Printer entry (Brand: Canon MG2570S | S/N: 5156623258 | User: Md. Bayezid Hasan Siam | Dept: HR & Administration)','2026-09-20 08:06:35','STML'),(25,37,1,'2026-09-17','N/A','Assigned via Switch entry (Brand: IFYJUGJ | S/N: N/A)','2026-09-17 07:42:32','STML'),(24,36,1,'2026-09-17','N/A','Assigned via Photocopier entry (Brand: TUTKI | S/N: N/A)','2026-09-17 07:42:06','STML'),(23,35,1,'2026-09-17','N/A','Assigned via Dvr nvr entry (Brand: SFREG | S/N: N/A)','2026-09-17 07:41:37','STML'),(21,33,1,'2026-09-17','N/A','Assigned via Projector entry (Brand: SFGJ | S/N: N/A)','2026-09-17 07:39:22','STML'),(22,34,1,'2026-09-17','N/A','Assigned via Pabx entry (Brand: Clone | S/N: N/A)','2026-09-17 07:39:49','STML'),(19,31,1,'2026-09-17','N/A','Assigned via Attendance device entry (Brand: SFGJ | S/N: N/A)','2026-09-17 07:35:32','STML'),(20,32,1,'2026-09-17','N/A','Assigned via Cctv entry (Brand: DAHUA | S/N: N/A)','2026-09-17 07:36:15','STML'),(18,30,1,'2026-09-17','N/A','Assigned via Accessories and others entry (Brand: Team Delta | S/N: N/A | User: Md.S)','2026-09-17 07:31:42','STML'),(17,29,1,'2026-09-17','17101270','Assigned via Desktop pc entry (Brand: Clone | S/N: N/A | User: Md.S | Dept: HR & Administration)','2026-09-17 07:24:21','STML'),(28,31,1,'2026-09-21','N/A','Assigned via Router and ap entry (Brand: Tenda | S/N: 141589KTL)','2026-09-21 04:43:08','KTL'),(29,28,1,'2026-09-21','N/A','Assigned via Printer entry (Brand: Canon | S/N: 14588766795KTL | User: IT Support)','2026-09-21 04:46:51','KTL'),(30,39,1,'2026-09-21','12000129','Assigned via Scanner entry (Brand: lenovo Thinkpad | S/N: 181710111161KTL | User: Md. Shakhawat Hossain | Dept: HR & Administration)','2026-09-21 04:48:16','KTL'),(31,29,1,'2026-09-21','1920212223','Assigned via Desktop pc entry (Brand: HP Elitebook 840 G6 | S/N: 15161718KTL | User: Mr.KTL | Dept: Marketing)','2026-09-21 04:51:50','KTL'),(32,29,1,'2026-09-21','1920212223','Assigned via Desktop pc entry (Brand: Clone | S/N: ktl14151679578 | User: Md. Abu Hena Mostafa Kamal | Dept: Marketing)','2026-09-21 04:55:13','KTL'),(33,40,1,'2026-09-21','N/A','Assigned via Firewall entry (Brand: FortiGate 120G | S/N: 183562900)','2026-09-21 06:36:20','HO'),(34,32,1,'2026-09-21','N/A','Assigned via Cctv entry (S/N: 679679679)','2026-09-21 06:53:00','HO'),(35,44,1,'2026-09-21','17009464','Assigned via Laptop entry (Brand: HP Paviliom | S/N: 678678567 | User: Nusrat Jahan Marjana | Dept: HR & Administration)','2026-09-21 06:56:21','HO'),(36,46,1,'2026-09-22','18004400','Assigned via Laptop entry (Brand: ASUS Zenbook 14 OLED | S/N: W4N0CX0081314B | User: Shah Md. Amanat Ullah | Dept: Marketing)','2026-09-22 10:49:17','HO'),(37,38,1,'2026-09-23','N/A','Assigned via Laptop entry','2026-09-23 08:55:55','HO'),(38,38,1,'2026-09-23','N/A','Assigned via Laptop entry','2026-09-23 08:56:12','HO'),(39,49,1,'2026-09-24','17101270','Assigned via Printer entry (S/N: 15423366A | User: Md.S | Dept: HR & Administration)','2026-09-24 04:47:22','STML'),(40,53,1,'2026-09-24','N/A','Assigned via Dvr nvr entry (Brand: Tenda TN3116 16 Channel NVR | S/N: 15423366NVR)','2026-09-24 05:29:25','KSML'),(41,47,1,'2026-09-28','20441892','Assigned via Laptop entry (Brand: Laptop | S/N: 57948 | User: Nodi | Dept: HR and Administration)','2026-09-28 04:08:45','KSML'),(42,58,1,'2026-09-29','N/A','Assigned via Accessories and others entry (S/N: 1233321 | User: Null)','2026-09-29 05:40:11','HO'),(43,47,1,'2026-09-30','11000109','Assigned via Laptop entry (Brand: Laptop | S/N: 774411 | User: Md. Shohidul  Islam | Dept: Finance & Accounts)','2026-09-30 07:03:15','HO'),(44,58,1,'2026-09-30','N/A','Assigned via Accessories and others entry (Brand: Mouse | S/N: 78978978 | User: Md. Shakhawat Hossain)','2026-09-30 10:12:33','HO'),(45,47,1,'2026-10-03','11006805','Assigned via Laptop entry (Brand: Laptop | S/N: 112234 | User: Md. Sakib Rayhan | Dept: Internal Audit)','2026-10-03 04:36:34','HO'),(46,47,1,'2026-10-04','17009464','Assigned via Laptop entry (Brand: Laptop | S/N: 246810 | User: Nusrat Jahan Marjana | Dept: HR & Administration)','2026-10-04 09:54:26','HO');
/*!40000 ALTER TABLE `stock_out` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `system_info` DISABLE KEYS */;
/*!40000 ALTER TABLE `system_info` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `transfer_history` DISABLE KEYS */;
INSERT INTO `transfer_history` VALUES (88,'2026-09-17 09:05:24','HO','STML','attendance_device','HO-ATT-1',1,18003835,'2026-09-17 15:05:24'),(89,'2026-09-19 05:24:12','HO','PRSL','laptop','HO-LP-1',1,18003835,'2026-09-19 11:24:12'),(90,'2026-09-20 08:29:51','HO','KSML','laptop','HO-LP-126',126,17009464,'2026-09-20 14:29:51'),(91,'2026-09-20 08:31:30','HO','KSML','laptop','HO-LP-2',2,17009464,'2026-09-20 14:31:30'),(92,'2026-09-22 11:08:22','STML','HO','pabx','STML-PBX-105',105,17009464,'2026-09-22 17:08:22'),(93,'2026-09-22 11:23:10','HO','KTL','laptop','HO-LP-1',1,17009464,'2026-09-22 17:23:10'),(94,'2026-09-24 05:31:24','KSML','KTL','laptop','KSML-LP-126',126,20441892,'2026-09-24 11:31:24');
/*!40000 ALTER TABLE `transfer_history` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `upload_history` DISABLE KEYS */;
INSERT INTO `upload_history` VALUES (78,'[HO] Printer.xlsx','Admin User (2026)','2026-08-02 09:56:47','printer',78,78,0,0),(79,'[HO] Printer.xlsx','Admin User (2026)','2026-08-02 10:07:21','printer',78,78,0,0),(80,'[HO] Printer.xlsx','Admin User (2026)','2026-08-02 10:21:36','printer',78,78,0,0),(81,'[HO] DesktopHO.xlsx','Admin User (2026)','2026-08-02 10:53:39','desktop_pc',119,119,0,0),(82,'[HO] Sccaner.xlsx','Admin User (2026)','2026-08-02 10:54:34','scanner',76,76,0,0),(83,'[HO] Photocopios.xlsx','Admin User (2026)','2026-08-02 10:56:13','photocopier',4,4,0,0),(84,'[HO] switch.xlsx','Admin User (2026)','2026-08-02 11:01:09','switch',34,34,0,0),(85,'[HO] Router&AP.xlsx','Admin User (2026)','2026-08-02 11:02:41','router_and_ap',76,74,2,2),(86,'[HO] Router&AP.xlsx','Admin User (2026)','2026-08-02 11:10:07','router_and_ap',76,76,0,0),(87,'[HO] nvr.xlsx','Admin User (2026)','2026-08-02 11:16:57','dvr_nvr',86,7,79,79),(88,'[HO] Book4.xlsx','Admin User (2026)','2026-08-02 11:20:40','cctv',31,31,0,0),(89,'[HO] Book4.xlsx','Admin User (2026)','2026-08-02 11:21:53','projector',31,31,0,0),(90,'[HO] PABX.xlsx','Admin User (2026)','2026-08-04 05:07:28','pabx',23,23,0,0),(91,'[HO] ATTANDANCE.xlsx','Admin User (2026)','2026-08-04 05:09:00','attendance_device',9,9,0,0),(92,'[HO] Laptop.xlsx','Admin User (2026)','2026-08-04 06:59:47','laptop',140,140,0,0),(93,'[HO] Router&AP.xlsx','Admin User (2026)','2026-08-04 07:54:23','router_and_ap',76,76,0,0),(94,'[HO] Book4.xlsx','Admin User (2026)','2026-08-04 08:16:01','accessories_and_others',31,31,0,0),(95,'[HO] DVD-NVR.xlsx','Admin User (2026)','2026-08-04 08:52:50','dvr_nvr',86,7,79,79),(96,'[HO] Server.xlsx','Admin User (2026)','2026-08-04 09:41:09','server',17,8,9,9),(97,'[HO] Server.xlsx','Admin User (2026)','2026-08-04 09:44:30','server',17,17,0,0),(98,'[HO] Laptop.xlsx','Admin User (2026)','2026-08-04 09:46:12','laptop',140,140,0,0),(99,'[HO] DesktopHO.xlsx','Admin User (2026)','2026-08-04 09:47:17','desktop_pc',119,119,0,0),(100,'[HO] PrinterHO.xlsx','Admin User (2026)','2026-08-04 09:47:47','printer',56,56,0,0),(101,'[HO] Sccaner.xlsx','Admin User (2026)','2026-08-04 09:48:18','scanner',76,76,0,0),(102,'[HO] Router&AP.xlsx','Admin User (2026)','2026-08-04 09:52:51','router_and_ap',76,76,0,0),(103,'[HO] switch.xlsx','Admin User (2026)','2026-08-04 09:54:08','switch',34,34,0,0),(104,'[HO] Photocopios.xlsx','Admin User (2026)','2026-08-04 09:54:47','photocopier',4,4,0,0),(105,'[HO] PABX.xlsx','Admin User (2026)','2026-08-04 09:55:47','pabx',23,23,0,0),(106,'[HO] ATTANDANCE.xlsx','Admin User (2026)','2026-08-04 09:56:10','attendance_device',9,9,0,0),(107,'[HO] BOOK8.xlsx','Admin User (2026)','2026-08-04 09:56:59','accessories_and_others',244,194,50,50),(108,'[HO] BOOK8.xlsx','Admin User (2026)','2026-08-04 10:00:02','accessories_and_others',244,194,50,50),(109,'[HO] DesktopHO.xlsx','Admin User (2026)','2026-08-09 10:01:11','desktop_pc',119,119,0,0),(110,'[HO] Server.xlsx','Admin User (2026)','2026-08-09 10:58:07','server',17,17,0,0),(111,'[HO] Sccaner.xlsx','Admin User (2026)','2026-08-11 06:57:00','scanner',76,76,0,0),(112,'[HO] Laptop.xlsx','Admin User (2026)','2026-09-02 04:20:38','laptop',140,0,140,140),(113,'[HO] Laptop.xlsx','Admin User (2026)','2026-09-02 04:51:14','laptop',140,0,140,140),(114,'[HO] Laptop.xlsx','Admin User (2026)','2026-09-02 04:56:37','laptop',140,140,0,0),(115,'[HO] DVD-NVR.xlsx','Admin User (2026)','2026-09-02 05:28:58','dvr_nvr',86,86,0,0),(116,'00 IT-Products-Ledger-HO.xlsx','Admin User (2026)','2026-09-16 06:50:03','Master Ledger (All)',420,420,0,0),(117,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','Master Ledger (17 Sheets)',798,754,44,0),(118,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','Server',10,10,0,0),(119,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','Laptop',134,134,0,0),(120,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','Desktop-PC',104,104,0,0),(121,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','Switch',34,34,0,0),(122,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','Printer',58,58,0,0),(123,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','Scanner',17,17,0,0),(124,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','Router and AP',29,27,2,0),(125,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','Photocopier',5,5,0,0),(126,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','DVR-NVR',4,4,0,0),(127,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','CCTV Camera',53,53,0,0),(128,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','Projector',3,3,0,0),(129,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','PABX',4,4,0,0),(130,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','Attendance Device',9,9,0,0),(131,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','Accessories and Others',267,229,38,0),(132,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','SCRAP',20,20,0,0),(133,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','SCRAP',28,28,0,0),(134,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 07:50:44','SCRAP',19,15,4,0),(135,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','Master Ledger (17 Sheets)',798,691,40,67),(136,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','Server',10,10,0,0),(137,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','Laptop',134,134,0,0),(138,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','Desktop-PC',104,104,0,0),(139,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','Switch',34,34,0,0),(140,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','Printer',58,58,0,0),(141,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','Scanner',17,17,0,0),(142,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','Router and AP',29,27,2,0),(143,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','Photocopier',5,5,0,0),(144,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','DVR-NVR',4,4,0,0),(145,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','CCTV Camera',53,53,0,0),(146,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','Projector',3,3,0,0),(147,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','PABX',4,4,0,0),(148,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','Attendance Device',9,9,0,0),(149,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','Accessories and Others',267,229,38,0),(150,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','SCRAP',20,0,0,20),(151,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','SCRAP',28,0,0,28),(152,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-16 09:22:29','SCRAP',19,0,0,19),(153,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','Master Ledger (17 Sheets)',798,691,40,67),(154,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','Server',10,10,0,0),(155,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','Laptop',134,134,0,0),(156,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','Desktop-PC',104,104,0,0),(157,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','Switch',34,34,0,0),(158,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','Printer',58,58,0,0),(159,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','Scanner',17,17,0,0),(160,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','Router and AP',29,27,2,0),(161,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','Photocopier',5,5,0,0),(162,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','DVR-NVR',4,4,0,0),(163,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','CCTV Camera',53,53,0,0),(164,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','Projector',3,3,0,0),(165,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','PABX',4,4,0,0),(166,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','Attendance Device',9,9,0,0),(167,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','Accessories and Others',267,229,38,0),(168,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','SCRAP',20,0,0,20),(169,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','SCRAP',28,0,0,28),(170,'00 IT-Products-Ledger-HO.xlsx','Md. Bayezid Hasan Siam (18003835)','2026-09-17 05:22:47','SCRAP',19,0,0,19);
/*!40000 ALTER TABLE `upload_history` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `user_history` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_history` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `user_logs` DISABLE KEYS */;
INSERT INTO `user_logs` VALUES (53,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-03 09:56:58'),(54,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-03 10:04:02'),(55,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-03 10:09:18'),(56,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-03 10:29:37'),(57,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-03 10:31:13'),(58,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-03 10:34:04'),(59,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-03 10:34:49'),(60,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-03 10:38:00'),(61,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-03 10:44:24'),(62,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-03 10:44:54'),(63,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-03 10:53:40'),(64,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-03 10:57:35'),(65,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-03 11:06:21'),(66,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-05 05:10:32'),(67,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-05 05:27:41'),(68,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-05 05:58:15'),(69,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-05 06:10:51'),(70,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-05 06:13:58'),(71,'18003835','Md. Bayezid Hasan Siam','Company Moderator','HO','Login','Moderator signed in to HO','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-05 06:50:45'),(72,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-05 06:52:08'),(73,'18003835','Md. Bayezid Hasan Siam','Company Moderator','HO','Login','Moderator signed in to HO','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-05 06:52:50'),(74,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-05 07:37:31'),(75,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-06 04:13:59'),(76,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-06 05:02:30'),(77,'2026','Admin User','Super Admin','STML','Assign Moderator','Assigned Siam (ID: 2010004) as moderator for STML','127.0.0.1',NULL,'2026-09-06 05:03:11'),(78,'2010004','Siam','Company Moderator','STML','Login','Moderator signed in to STML','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-06 05:03:31'),(79,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-06 05:05:21'),(80,'17009464','Nusrat','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36','2026-09-06 07:27:45'),(81,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','','2026-09-06 10:57:15'),(82,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','','2026-09-06 10:57:36'),(83,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-07 06:38:10'),(84,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-07 06:50:06'),(85,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-08 03:52:04'),(86,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-08 04:20:46'),(87,'2026','Admin User','Super Admin','KTL','Assign Moderator','Assigned Nusrat Jahan Marjana (ID: 18003610) as moderator for KTL','192.168.123.42',NULL,'2026-09-08 04:22:02'),(88,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 04:36:33'),(89,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 04:36:57'),(90,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 04:47:37'),(91,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 04:48:51'),(92,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 05:02:08'),(93,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 05:43:07'),(94,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 05:46:06'),(95,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 06:16:15'),(96,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 06:41:09'),(97,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 06:47:06'),(98,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 06:50:46'),(99,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 07:01:00'),(100,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 07:09:46'),(101,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 07:15:43'),(102,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 07:19:58'),(103,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 08:12:23'),(104,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 08:18:02'),(105,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 08:19:33'),(106,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 08:23:25'),(107,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 08:24:48'),(108,'17009464','Nusrat','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36','2026-09-08 08:26:44'),(109,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-08 08:56:48'),(110,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-08 09:21:03'),(111,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-08 09:43:31'),(112,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-08 10:29:52'),(113,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-09 04:03:01'),(114,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 04:16:39'),(115,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 04:18:57'),(116,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 04:19:18'),(117,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 04:33:18'),(118,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 04:50:36'),(119,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 05:05:02'),(120,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 05:05:38'),(121,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 05:07:12'),(122,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 05:08:51'),(123,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 05:13:37'),(124,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 05:14:55'),(125,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 05:15:11'),(126,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 05:28:48'),(127,'18003610','Nusrat Jahan Marjana','Company Moderator','KTL','Login','Moderator signed in to KTL','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 06:13:12'),(128,'18003610','Nusrat Jahan Marjana','Company Moderator','KTL','Login','Moderator signed in to KTL','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 06:14:53'),(129,'18003610','Nusrat Jahan Marjana','Company Moderator','KTL','Login','Moderator signed in to KTL','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 06:16:03'),(130,'18003610','Nusrat Jahan Marjana','Company Moderator','KTL','Login','Moderator signed in to KTL','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 06:17:44'),(131,'18003610','Nusrat Jahan Marjana','Company Moderator','KTL','Login','Moderator signed in to KTL','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 06:18:36'),(132,'18003610','Nusrat Jahan Marjana','Company Moderator','KTL','Login','Moderator signed in to KTL','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 06:19:37'),(133,'18003835','Md. Bayezid Hasan Siam','Company Moderator','HO','Login','Moderator signed in to HO','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 06:20:13'),(134,'18003610','Nusrat Jahan Marjana','Company Moderator','KTL','Login','Moderator signed in to KTL','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 06:28:25'),(135,'999901','HO Staff User','Company Moderator','HO','Login','Moderator signed in to HO','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 06:29:01'),(136,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 06:29:36'),(137,'2010004','Siam','Company Moderator','STML','Login','Moderator signed in to STML','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 06:30:11'),(138,'17009464','Nusrat','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/151.0.0.0 Safari/537.36','2026-09-09 06:31:38'),(139,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 07:08:28'),(140,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 07:56:54'),(141,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 08:18:31'),(142,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 08:19:53'),(143,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 08:20:15'),(144,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 08:22:21'),(145,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 08:56:52'),(146,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 09:06:42'),(147,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-09 09:08:02'),(148,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-10 04:22:35'),(149,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-10 04:35:14'),(150,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-10 04:35:51'),(151,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-10 04:36:18'),(152,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-10 04:41:55'),(153,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-10 04:45:54'),(154,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-10 04:47:09'),(155,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-10 04:49:52'),(156,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-10 04:53:18'),(157,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-10 04:55:45'),(158,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-10 05:08:29'),(159,'17009464','Nusrat','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-10 05:39:07'),(160,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-12 04:16:25'),(161,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-13 04:30:00'),(162,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-13 06:58:19'),(163,'18003835','Admin User','Super Admin','STML','Assign Moderator','Assigned Cat (ID: 100) as moderator for STML','127.0.0.1',NULL,'2026-09-13 07:20:39'),(164,'100','Cat','Company Moderator','STML','Login','Moderator signed in to STML','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-13 07:20:58'),(165,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-13 08:07:03'),(166,'100','Cat','Company Moderator','STML','Login','Moderator signed in to STML','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-13 10:03:01'),(167,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-13 10:51:20'),(168,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-13 11:06:13'),(169,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-13 11:11:44'),(170,'2026','Admin User','Super Admin','KTL','Assign User','Assigned Mr.D (ID: 15082001) as Company Moderator for KTL','192.168.123.42',NULL,'2026-09-13 11:16:26'),(171,'15082001','Mr.D','Company Moderator','KTL','Login','Moderator signed in to KTL','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-13 11:18:01'),(172,'100','Cat','Company Moderator','STML','Login','Moderator signed in to STML','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-13 11:21:56'),(173,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-13 11:22:20'),(174,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-14 04:00:07'),(175,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-14 04:04:15'),(176,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-14 04:08:35'),(177,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-14 04:29:27'),(178,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-14 04:29:27'),(179,'18003835','Admin User','Super Admin','KSML','Assign User','Assigned Md. Bayezid Hasan Siam (ID: 18003835) as Company Moderator for KSML','192.168.123.42',NULL,'2026-09-14 04:39:14'),(180,'18003835','Admin User','Super Admin','KSML','Assign User','Assigned Md. Abu Hena Mostafa Kamal (ID: 12000130) as Company Moderator for KSML','192.168.123.42',NULL,'2026-09-14 04:40:32'),(181,'18003835','Admin User','Super Admin','KSML','Assign User','Assigned Md. Abu Hena Mostafa Kamal (ID: 12000130) as Company Admin for KSML','192.168.123.42',NULL,'2026-09-14 04:41:04'),(182,'18003835','Admin User','Super Admin','PFL','Assign User','Assigned Md. Abu Hena Mostafa Kamal (ID: 12000130) as Company Admin for PFL','192.168.123.42',NULL,'2026-09-14 04:42:58'),(183,'18003835','Admin User','Super Admin','PYDL','Assign User','Assigned Md. Abu Hena Mostafa Kamal (ID: 12000130) as Company Moderator for PYDL','192.168.123.42',NULL,'2026-09-14 04:43:36'),(184,'18003835','Admin User','Super Admin','PYDL','Assign User','Assigned Md. Abu Hena Mostafa Kamal (ID: 12000130) as Company Moderator for PYDL','192.168.123.42',NULL,'2026-09-14 04:44:18'),(185,'18003835','Admin User','Super Admin','HO','Assign User','Assigned Md. Abu Hena Mostafa Kamal (ID: 12000130) as Company Admin for HO','192.168.123.42',NULL,'2026-09-14 04:44:55'),(186,'12000130','Md. Abu Hena Mostafa Kamal','Company Admin','HO','Login','Company Admin signed in to HO','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-14 04:45:36'),(187,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-14 05:25:46'),(188,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-14 05:29:24'),(189,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-14 05:30:36'),(190,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-14 05:30:59'),(191,'12000130','Abu Hena ','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-14 05:32:34'),(192,'18003835','Md. Bayezid Hasan Siam','Admin / User','KSML','Password Reset','Password reset successfully completed','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/153.0.0.0 Safari/537.36 Edg/153.0.0.0','2026-09-14 05:55:08'),(193,'2026','Admin User','Admin','HO','Password Reset','Password reset successfully completed','::1','curl/8.21.0','2026-09-14 05:56:16'),(194,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','curl/8.21.0','2026-09-14 06:20:46'),(195,'12000130','Abu Hena ','Admin / Company Admin','HO','Password Reset','Password reset successfully completed','::1','curl/8.21.0','2026-09-14 06:21:11'),(196,'18003835','Md. Bayezid Hasan Siam','Admin / User','KSML','Password Reset','Password reset successfully completed','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-14 06:23:38'),(197,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-14 06:23:56'),(198,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/153.0.0.0 Safari/537.36 Edg/153.0.0.0','2026-09-14 06:37:51'),(199,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/153.0.0.0 Safari/537.36 Edg/153.0.0.0','2026-09-14 06:39:16'),(200,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/153.0.0.0 Safari/537.36 Edg/153.0.0.0','2026-09-14 07:37:49'),(201,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/153.0.0.0 Safari/537.36 Edg/153.0.0.0','2026-09-14 07:39:13'),(202,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/153.0.0.0 Safari/537.36 Edg/153.0.0.0','2026-09-14 07:52:59'),(203,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/153.0.0.0 Safari/537.36 Edg/153.0.0.0','2026-09-14 08:01:55'),(204,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/153.0.0.0 Safari/537.36 Edg/153.0.0.0','2026-09-14 08:11:09'),(205,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-14 09:39:09'),(206,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-14 09:46:52'),(207,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-14 09:58:57'),(208,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-14 10:03:46'),(209,'2026','Admin User','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-14 10:05:16'),(210,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-15 04:13:14'),(211,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-15 04:13:14'),(212,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-15 05:12:28'),(213,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-15 05:33:44'),(214,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-15 07:13:57'),(215,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-15 07:21:42'),(216,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-15 07:23:46'),(217,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-15 08:26:57'),(218,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.117.72','Mozilla/5.0 (iPhone; CPU iPhone OS 26_6_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/153.0.8010.24 Mobile/15E148 Safari/604.1','2026-09-15 09:27:12'),(219,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-15 09:55:46'),(220,'18003835','Admin User','Super Admin','KSML','Remove User','Removed user Md. Bayezid Hasan Siam (ID: 18003835) from KSML','192.168.123.43',NULL,'2026-09-15 10:04:12'),(221,'18003835','Admin User','Super Admin','HO','Remove User','Removed user HO Staff User (ID: ) from HO','127.0.0.1',NULL,'2026-09-15 10:20:14'),(222,'18003835','Admin User','Super Admin','HO','Remove User','Removed user Md. Abu Hena Mostafa Kamal (ID: ) from HO','127.0.0.1',NULL,'2026-09-15 10:20:17'),(223,'18003835','Admin User','Super Admin','HO','Remove User','Removed user Playwright Test User (ID: ) from HO','127.0.0.1',NULL,'2026-09-15 10:20:22'),(224,'18003835','Admin User','Super Admin','STML','Remove User','Removed user Cat (ID: ) from STML','127.0.0.1',NULL,'2026-09-15 10:20:25'),(225,'18003835','Admin User','Super Admin','STML','Remove User','Removed user Siam (ID: ) from STML','127.0.0.1',NULL,'2026-09-15 10:20:27'),(226,'18003835','Admin User','Super Admin','STML','Remove User','Removed user Siam (ID: ) from STML','127.0.0.1',NULL,'2026-09-15 10:20:29'),(227,'18003835','Admin User','Super Admin','KTL','Remove User','Removed user Mr.D (ID: ) from KTL','127.0.0.1',NULL,'2026-09-15 10:20:41'),(228,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-15 11:14:41'),(229,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-15 11:16:04'),(230,'18003835','Admin User','Super Admin','KTL','Remove User','Removed user Nusrat Jahan Marjana (ID: ) from KTL','192.168.123.42',NULL,'2026-09-15 11:16:20'),(231,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-16 03:58:30'),(232,'18003835','Admin User','Super Admin','STML','Assign User','Assigned Siam (ID: 1000) as Company Admin for STML','127.0.0.1',NULL,'2026-09-16 09:44:29'),(233,'1000','Siam','Company Admin','STML','Login','Company Admin signed in to STML','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-16 09:44:50'),(234,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-17 04:25:15'),(235,'1000','Siam','Company Admin','STML','Login','Company Admin signed in to STML','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-17 04:25:49'),(236,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36','2026-09-17 05:16:49'),(237,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-17 05:20:30'),(238,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-19 04:18:02'),(239,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-19 04:54:34'),(240,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-19 05:15:38'),(241,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-19 05:18:33'),(242,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-19 05:21:49'),(243,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-19 05:44:43'),(244,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-19 07:19:20'),(245,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-20 05:00:12'),(246,'18003835','Admin User','Super Admin','STML','Assign User','Assigned Abc (ID: 200) as Company Admin for STML','127.0.0.1',NULL,'2026-09-20 05:29:27'),(247,'200','Abc','Company Admin','STML','Login','Company Admin signed in to STML','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36 Edg/153.0.0.0','2026-09-20 05:29:45'),(248,'200','Abc','Company Admin','STML','Login','Company Admin signed in to STML','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36 Edg/153.0.0.0','2026-09-20 05:30:14'),(249,'18003835','Admin User','Super Admin','STML','Assign User','Assigned asd (ID: 500) as Company Moderator for STML','127.0.0.1',NULL,'2026-09-20 05:31:05'),(250,'500','asd','Company Moderator','STML','Login','Moderator signed in to STML','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36 Edg/153.0.0.0','2026-09-20 05:31:27'),(251,'18003835','Admin User','Super Admin','HO','Assign User','Assigned Nusrat Jahan Marjana (ID: 17009464) as Company Admin for HO','127.0.0.1',NULL,'2026-09-20 08:13:32'),(252,'17009464','Nusrat Jahan Marjana','Company Admin','HO','Login','Company Admin signed in to HO','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-20 08:13:37'),(253,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-20 08:15:43'),(254,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-20 08:16:10'),(255,'17009464','Nusrat Jahan Marjana','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-20 08:17:32'),(256,'17009464','Nusrat Jahan Marjana','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-20 08:23:36'),(257,'17009464','Nusrat Jahan Marjana','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-20 08:24:50'),(258,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-20 11:13:09'),(259,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-20 11:14:06'),(260,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-20 11:16:38'),(261,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-20 11:17:20'),(262,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-09-20 11:20:08'),(263,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-21 03:57:00'),(264,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-21 04:07:19'),(265,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-21 04:26:16'),(266,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-21 04:48:10'),(267,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-21 05:34:43'),(268,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-22 03:59:19'),(269,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-22 04:03:51'),(270,'17009464','Nusrat Jahan Marjana','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-22 04:09:59'),(271,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-22 07:34:22'),(272,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-22 09:04:41'),(273,'17009464','Nusrat Jahan Marjana','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-22 09:30:17'),(274,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-23 04:21:54'),(275,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT; Windows NT 10.0; en-US) WindowsPowerShell/5.1.26100.9444','2026-09-23 08:25:25'),(276,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','curl/8.21.0','2026-09-23 08:54:54'),(277,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','curl/8.21.0','2026-09-23 09:18:16'),(278,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-24 04:30:33'),(279,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-24 04:31:32'),(280,'18003835','Admin User','Super Admin','HO','Assign User','Assigned Nodi (ID: 20441962) as Company Moderator for HO','127.0.0.1',NULL,'2026-09-24 04:45:03'),(281,'20441962','Nodi','Company Moderator','HO','Login','Moderator signed in to HO','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-24 04:45:59'),(282,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-24 05:02:32'),(283,'18003835','Admin User','Super Admin','KSML','Assign User','Assigned Nodi (ID: 20441892) as Company Moderator for KSML','192.168.123.42',NULL,'2026-09-24 05:06:14'),(284,'20441892','Nodi','Company Moderator','KSML','Login','Moderator signed in to KSML','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-24 05:07:21'),(285,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-24 06:14:46'),(286,'20441962','Nodi','Company Moderator','HO','Login','Moderator signed in to HO','192.168.123.42','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-24 06:15:13'),(287,'17009464','Nusrat Jahan Marjana','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-28 03:54:45'),(288,'17009464','Nusrat Jahan Marjana','Company Admin','HO','Login','Company Admin signed in to HO','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-28 04:20:23'),(289,'17009464','Nusrat Jahan Marjana','Company Admin','HO','Login','Company Admin signed in to HO','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-28 04:21:09'),(290,'500','asd','Company Moderator','HO','Login','Moderator signed in to HO','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36','2026-09-28 04:22:08'),(291,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-28 04:56:02'),(292,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-29 04:18:06'),(293,'500','asd','Company Moderator','HO','Login','Moderator signed in to HO','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-29 04:18:49'),(294,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36','2026-09-29 04:20:40'),(295,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-29 05:29:49'),(296,'200','Abc','Company Admin','STML','Login','Company Admin signed in to STML','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-29 05:30:11'),(297,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-29 05:30:32'),(298,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','','2026-09-29 08:12:40'),(299,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','curl/8.21.0','2026-09-29 10:13:53'),(300,'200','Abc','Company Admin','STML','Login','Company Admin signed in to STML','::1','curl/8.21.0','2026-09-29 10:14:46'),(301,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','::1','curl/8.21.0','2026-09-29 10:26:22'),(302,'200','Abc','Company Admin','STML','Login','Company Admin signed in to STML','::1','curl/8.21.0','2026-09-29 10:27:17'),(303,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:156.0) Gecko/20100101 Firefox/156.0','2026-09-30 04:03:24'),(304,'17009464','Nusrat Jahan Marjana','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36','2026-09-30 09:41:09'),(305,'17009464','Nusrat Jahan Marjana','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:155.0) Gecko/20100101 Firefox/155.0','2026-09-30 10:05:06'),(306,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','127.0.0.1','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:157.0) Gecko/20100101 Firefox/157.0','2026-10-01 04:31:43'),(307,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36','2026-10-03 04:32:51'),(308,'17009464','Nusrat Jahan Marjana','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36','2026-10-04 07:00:16'),(309,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36','2026-10-04 07:12:12'),(310,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36 Edg/154.0.0.0','2026-10-04 07:14:13'),(311,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:157.0) Gecko/20100101 Firefox/157.0','2026-10-04 07:15:40'),(312,'17009464','Nusrat Jahan Marjana','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:157.0) Gecko/20100101 Firefox/157.0','2026-10-04 07:17:27'),(313,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36','2026-10-04 07:43:14'),(314,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.52','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36','2026-10-04 07:50:07'),(315,'17009464','Nusrat Jahan Marjana','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36 Edg/154.0.0.0','2026-10-04 07:53:20'),(316,'17009464','Nusrat Jahan Marjana','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.250','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36','2026-10-04 07:54:04'),(317,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36','2026-10-04 09:15:58'),(318,'18003835','Md. Bayezid Hasan Siam','Super Admin','HO','Login','Super Admin signed in to system','192.168.123.43','Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:157.0) Gecko/20100101 Firefox/157.0','2026-10-04 09:21:15'),(319,'12000130','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-10-05 07:10:47'),(320,'12000130','Admin User','Super Admin','HO','Login','Super Admin signed in to system','::1','Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/151.0.7922.34 Safari/537.36','2026-10-05 07:12:00');
/*!40000 ALTER TABLE `user_logs` ENABLE KEYS */;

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

/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (105,NULL,'Md. Bayezid Hasan Siam','Assistant Officer','IT','123456','moderator','HO','2026-08-04 10:44:59','2026-08-04 10:44:59'),(131,NULL,'Siam','Assistant Officer','IT','Asdf_1234','admin','STML','2026-09-16 09:44:29','2026-09-16 09:44:29'),(132,200,'Abc','Def','Ijk','123','admin','STML','2026-09-20 05:29:27','2026-09-20 05:29:27'),(133,500,'asd','qwe','rty','123','moderator','HO','2026-09-20 05:31:05','2026-09-20 05:31:05'),(134,17009464,'Nusrat Jahan Marjana','Sr. Officer','HR & Administration','111','admin','HO','2026-09-20 08:13:32','2026-09-20 08:13:32'),(135,20441962,'Nodi','Intern','IT','123','moderator','HO','2026-09-24 04:45:03','2026-09-24 04:45:03'),(136,20441892,'Nodi','intern','HR and Administration','456','moderator','KSML','2026-09-24 05:06:14','2026-09-24 05:06:14');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;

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

SET FOREIGN_KEY_CHECKS = 1;
