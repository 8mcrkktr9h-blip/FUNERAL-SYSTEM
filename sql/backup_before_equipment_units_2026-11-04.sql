-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: fis_main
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
-- Table structure for table `inventory_equipment_units`
--

DROP TABLE IF EXISTS `inventory_equipment_units`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inventory_equipment_units` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `inventory_item_id` int(11) NOT NULL,
  `control_number` varchar(40) NOT NULL,
  `unit_status` enum('available','checked_out','damaged','missing','maintenance') NOT NULL DEFAULT 'available',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inventory_unit_control` (`control_number`),
  KEY `idx_inventory_unit_item` (`inventory_item_id`)
) ENGINE=InnoDB AUTO_INCREMENT=151 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_equipment_units`
--

LOCK TABLES `inventory_equipment_units` WRITE;
/*!40000 ALTER TABLE `inventory_equipment_units` DISABLE KEYS */;
INSERT INTO `inventory_equipment_units` VALUES (1,64,'VL-001','available','2026-10-20 17:22:18'),(2,64,'VL-011','available','2026-10-20 17:22:18'),(3,64,'VL-021','available','2026-10-20 17:22:18'),(4,64,'VL-002','available','2026-10-20 17:22:18'),(5,64,'VL-012','available','2026-10-20 17:22:18'),(6,64,'VL-022','available','2026-10-20 17:22:18'),(7,64,'VL-003','available','2026-10-20 17:22:18'),(8,64,'VL-013','available','2026-10-20 17:22:18'),(9,64,'VL-023','available','2026-10-20 17:22:18'),(10,64,'VL-004','available','2026-10-20 17:22:18'),(11,64,'VL-014','available','2026-10-20 17:22:18'),(12,64,'VL-024','available','2026-10-20 17:22:18'),(13,64,'VL-005','available','2026-10-20 17:22:18'),(14,64,'VL-015','available','2026-10-20 17:22:18'),(15,64,'VL-025','available','2026-10-20 17:22:18'),(16,64,'VL-006','available','2026-10-20 17:22:18'),(17,64,'VL-016','available','2026-10-20 17:22:18'),(18,64,'VL-026','available','2026-10-20 17:22:18'),(19,64,'VL-007','available','2026-10-20 17:22:18'),(20,64,'VL-017','available','2026-10-20 17:22:18'),(21,64,'VL-027','available','2026-10-20 17:22:18'),(22,64,'VL-008','available','2026-10-20 17:22:18'),(23,64,'VL-018','available','2026-10-20 17:22:18'),(24,64,'VL-028','available','2026-10-20 17:22:18'),(25,64,'VL-009','available','2026-10-20 17:22:18'),(26,64,'VL-019','available','2026-10-20 17:22:18'),(27,64,'VL-029','available','2026-10-20 17:22:18'),(28,64,'VL-010','available','2026-10-20 17:22:18'),(29,64,'VL-020','available','2026-10-20 17:22:18'),(30,64,'VL-030','available','2026-10-20 17:22:18'),(31,65,'VC-001','available','2026-10-20 17:22:18'),(32,65,'VC-011','available','2026-10-20 17:22:18'),(33,65,'VC-021','available','2026-10-20 17:22:18'),(34,65,'VC-002','available','2026-10-20 17:22:18'),(35,65,'VC-012','available','2026-10-20 17:22:18'),(36,65,'VC-022','available','2026-10-20 17:22:18'),(37,65,'VC-003','available','2026-10-20 17:22:18'),(38,65,'VC-013','available','2026-10-20 17:22:18'),(39,65,'VC-023','available','2026-10-20 17:22:18'),(40,65,'VC-004','available','2026-10-20 17:22:18'),(41,65,'VC-014','available','2026-10-20 17:22:18'),(42,65,'VC-024','available','2026-10-20 17:22:18'),(43,65,'VC-005','available','2026-10-20 17:22:18'),(44,65,'VC-015','available','2026-10-20 17:22:18'),(45,65,'VC-025','available','2026-10-20 17:22:18'),(46,65,'VC-006','available','2026-10-20 17:22:18'),(47,65,'VC-016','available','2026-10-20 17:22:18'),(48,65,'VC-026','available','2026-10-20 17:22:18'),(49,65,'VC-007','available','2026-10-20 17:22:18'),(50,65,'VC-017','available','2026-10-20 17:22:18'),(51,65,'VC-027','available','2026-10-20 17:22:18'),(52,65,'VC-008','available','2026-10-20 17:22:18'),(53,65,'VC-018','available','2026-10-20 17:22:18'),(54,65,'VC-028','available','2026-10-20 17:22:18'),(55,65,'VC-009','available','2026-10-20 17:22:18'),(56,65,'VC-019','available','2026-10-20 17:22:18'),(57,65,'VC-029','available','2026-10-20 17:22:18'),(58,65,'VC-010','available','2026-10-20 17:22:18'),(59,65,'VC-020','available','2026-10-20 17:22:18'),(60,65,'VC-030','available','2026-10-20 17:22:18'),(61,66,'VCR-001','available','2026-10-20 17:22:18'),(62,66,'VCR-011','available','2026-10-20 17:22:18'),(63,66,'VCR-021','available','2026-10-20 17:22:18'),(64,66,'VCR-002','available','2026-10-20 17:22:18'),(65,66,'VCR-012','available','2026-10-20 17:22:18'),(66,66,'VCR-022','available','2026-10-20 17:22:18'),(67,66,'VCR-003','available','2026-10-20 17:22:18'),(68,66,'VCR-013','available','2026-10-20 17:22:18'),(69,66,'VCR-023','available','2026-10-20 17:22:18'),(70,66,'VCR-004','available','2026-10-20 17:22:18'),(71,66,'VCR-014','available','2026-10-20 17:22:18'),(72,66,'VCR-024','available','2026-10-20 17:22:18'),(73,66,'VCR-005','available','2026-10-20 17:22:18'),(74,66,'VCR-015','available','2026-10-20 17:22:18'),(75,66,'VCR-025','available','2026-10-20 17:22:18'),(76,66,'VCR-006','available','2026-10-20 17:22:18'),(77,66,'VCR-016','available','2026-10-20 17:22:18'),(78,66,'VCR-026','available','2026-10-20 17:22:18'),(79,66,'VCR-007','available','2026-10-20 17:22:18'),(80,66,'VCR-017','available','2026-10-20 17:22:18'),(81,66,'VCR-027','available','2026-10-20 17:22:18'),(82,66,'VCR-008','available','2026-10-20 17:22:18'),(83,66,'VCR-018','available','2026-10-20 17:22:18'),(84,66,'VCR-028','available','2026-10-20 17:22:18'),(85,66,'VCR-009','available','2026-10-20 17:22:18'),(86,66,'VCR-019','available','2026-10-20 17:22:18'),(87,66,'VCR-029','available','2026-10-20 17:22:18'),(88,66,'VCR-010','available','2026-10-20 17:22:18'),(89,66,'VCR-020','available','2026-10-20 17:22:18'),(90,66,'VCR-030','available','2026-10-20 17:22:18'),(91,67,'CS-001','available','2026-10-20 17:22:18'),(92,67,'CS-011','available','2026-10-20 17:22:18'),(93,67,'CS-021','available','2026-10-20 17:22:18'),(94,67,'CS-002','available','2026-10-20 17:22:18'),(95,67,'CS-012','available','2026-10-20 17:22:18'),(96,67,'CS-022','available','2026-10-20 17:22:18'),(97,67,'CS-003','available','2026-10-20 17:22:18'),(98,67,'CS-013','available','2026-10-20 17:22:18'),(99,67,'CS-023','available','2026-10-20 17:22:18'),(100,67,'CS-004','available','2026-10-20 17:22:18'),(101,67,'CS-014','available','2026-10-20 17:22:18'),(102,67,'CS-024','available','2026-10-20 17:22:18'),(103,67,'CS-005','available','2026-10-20 17:22:18'),(104,67,'CS-015','available','2026-10-20 17:22:18'),(105,67,'CS-025','available','2026-10-20 17:22:18'),(106,67,'CS-006','available','2026-10-20 17:22:18'),(107,67,'CS-016','available','2026-10-20 17:22:18'),(108,67,'CS-026','available','2026-10-20 17:22:18'),(109,67,'CS-007','available','2026-10-20 17:22:18'),(110,67,'CS-017','available','2026-10-20 17:22:18'),(111,67,'CS-027','available','2026-10-20 17:22:18'),(112,67,'CS-008','available','2026-10-20 17:22:18'),(113,67,'CS-018','available','2026-10-20 17:22:18'),(114,67,'CS-028','available','2026-10-20 17:22:18'),(115,67,'CS-009','available','2026-10-20 17:22:18'),(116,67,'CS-019','available','2026-10-20 17:22:18'),(117,67,'CS-029','available','2026-10-20 17:22:18'),(118,67,'CS-010','available','2026-10-20 17:22:18'),(119,67,'CS-020','available','2026-10-20 17:22:18'),(120,67,'CS-030','available','2026-10-20 17:22:18'),(121,68,'GS-001','available','2026-10-20 17:22:18'),(122,68,'GS-011','available','2026-10-20 17:22:18'),(123,68,'GS-021','available','2026-10-20 17:22:18'),(124,68,'GS-002','available','2026-10-20 17:22:18'),(125,68,'GS-012','available','2026-10-20 17:22:18'),(126,68,'GS-022','available','2026-10-20 17:22:18'),(127,68,'GS-003','available','2026-10-20 17:22:18'),(128,68,'GS-013','available','2026-10-20 17:22:18'),(129,68,'GS-023','available','2026-10-20 17:22:18'),(130,68,'GS-004','available','2026-10-20 17:22:18'),(131,68,'GS-014','available','2026-10-20 17:22:18'),(132,68,'GS-024','available','2026-10-20 17:22:18'),(133,68,'GS-005','available','2026-10-20 17:22:18'),(134,68,'GS-015','available','2026-10-20 17:22:18'),(135,68,'GS-025','available','2026-10-20 17:22:18'),(136,68,'GS-006','available','2026-10-20 17:22:18'),(137,68,'GS-016','available','2026-10-20 17:22:18'),(138,68,'GS-026','available','2026-10-20 17:22:18'),(139,68,'GS-007','available','2026-10-20 17:22:18'),(140,68,'GS-017','available','2026-10-20 17:22:18'),(141,68,'GS-027','available','2026-10-20 17:22:18'),(142,68,'GS-008','available','2026-10-20 17:22:18'),(143,68,'GS-018','available','2026-10-20 17:22:18'),(144,68,'GS-028','available','2026-10-20 17:22:18'),(145,68,'GS-009','available','2026-10-20 17:22:18'),(146,68,'GS-019','available','2026-10-20 17:22:18'),(147,68,'GS-029','available','2026-10-20 17:22:18'),(148,68,'GS-010','available','2026-10-20 17:22:18'),(149,68,'GS-020','available','2026-10-20 17:22:18'),(150,68,'GS-030','available','2026-10-20 17:22:18');
/*!40000 ALTER TABLE `inventory_equipment_units` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `equipment_movements`
--

DROP TABLE IF EXISTS `equipment_movements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `equipment_movements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `inventory_id` int(11) NOT NULL,
  `direction` enum('out','in') NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `service_scope` varchar(20) DEFAULT NULL,
  `destination` text DEFAULT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `reservation_id` int(11) DEFAULT NULL,
  `package_id` int(11) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `moved_at` datetime NOT NULL DEFAULT current_timestamp(),
  `deceased_registry_id` int(11) DEFAULT NULL,
  `service_package_id` int(11) DEFAULT NULL,
  `status` enum('reserved','released','in_use','for_return','returned') NOT NULL DEFAULT 'reserved',
  `borrowed_by` int(11) DEFAULT NULL,
  `returned_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `returned_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_eqmv_item` (`inventory_id`),
  KEY `idx_eqmv_reservation` (`reservation_id`)
) ENGINE=InnoDB AUTO_INCREMENT=87 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipment_movements`
--

LOCK TABLES `equipment_movements` WRITE;
/*!40000 ALTER TABLE `equipment_movements` DISABLE KEYS */;
INSERT INTO `equipment_movements` VALUES (1,51,'in',1,NULL,NULL,38,NULL,NULL,NULL,'2026-09-23 00:05:57',NULL,NULL,'returned',38,NULL,'2026-09-23 00:05:57','2026-09-23 00:05:57'),(2,51,'out',1,NULL,NULL,38,NULL,NULL,NULL,'2026-09-23 00:06:04',NULL,NULL,'in_use',38,NULL,'2026-09-23 00:06:04',NULL),(3,51,'in',10,NULL,NULL,38,NULL,NULL,NULL,'2026-09-28 11:16:04',NULL,NULL,'returned',38,NULL,'2026-09-28 11:16:04','2026-09-28 11:16:04'),(4,51,'out',1,NULL,NULL,1,NULL,NULL,NULL,'2026-09-30 11:23:30',NULL,NULL,'in_use',1,NULL,'2026-09-30 11:23:30',NULL),(5,51,'out',4,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-10 19:00:26',19,8,'in_use',1,NULL,'2026-10-10 19:00:26',NULL),(6,52,'out',3,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-10 19:00:26',19,8,'in_use',1,NULL,'2026-10-10 19:00:26',NULL),(7,61,'out',1,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-10 19:00:26',19,8,'in_use',1,NULL,'2026-10-10 19:00:26',NULL),(8,62,'out',1,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-10 19:00:26',19,8,'in_use',1,NULL,'2026-10-10 19:00:26',NULL),(9,51,'out',4,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-10 19:13:03',20,8,'returned',1,1,'2026-10-10 19:13:03','2026-10-11 09:29:27'),(10,52,'out',3,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-10 19:13:03',20,8,'returned',1,1,'2026-10-10 19:13:03','2026-10-11 09:29:27'),(11,61,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-10 19:13:03',20,8,'returned',1,1,'2026-10-10 19:13:03','2026-10-11 09:29:27'),(12,62,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-10 19:13:03',20,8,'returned',1,1,'2026-10-10 19:13:03','2026-10-11 09:29:27'),(13,51,'out',4,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:28:31',21,8,'reserved',1,NULL,'2026-10-11 15:28:31',NULL),(14,52,'out',3,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:28:31',21,8,'reserved',1,NULL,'2026-10-11 15:28:31',NULL),(15,61,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:28:31',21,8,'reserved',1,NULL,'2026-10-11 15:28:31',NULL),(16,62,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:28:31',21,8,'reserved',1,NULL,'2026-10-11 15:28:31',NULL),(17,51,'out',4,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:36:56',22,8,'reserved',1,NULL,'2026-10-11 15:36:56',NULL),(18,52,'out',3,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:36:56',22,8,'reserved',1,NULL,'2026-10-11 15:36:56',NULL),(19,61,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:36:56',22,8,'reserved',1,NULL,'2026-10-11 15:36:56',NULL),(20,62,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:36:56',22,8,'reserved',1,NULL,'2026-10-11 15:36:56',NULL),(21,51,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 21:36:42',24,1,'reserved',1,NULL,'2026-10-11 21:36:42',NULL),(22,52,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 21:36:42',24,1,'reserved',1,NULL,'2026-10-11 21:36:42',NULL),(23,61,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 21:36:42',24,1,'reserved',1,NULL,'2026-10-11 21:36:42',NULL),(24,51,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 21:54:17',25,1,'reserved',1,NULL,'2026-10-11 21:54:17',NULL),(25,52,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 21:54:17',25,1,'reserved',1,NULL,'2026-10-11 21:54:17',NULL),(26,61,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 21:54:17',25,1,'reserved',1,NULL,'2026-10-11 21:54:17',NULL),(27,64,'out',2,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-21 04:28:17',26,13,'released',1,NULL,'2026-10-21 04:28:17',NULL),(28,65,'out',1,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-21 04:28:17',26,13,'released',1,NULL,'2026-10-21 04:28:17',NULL),(29,66,'out',2,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-21 04:28:17',26,13,'released',1,NULL,'2026-10-21 04:28:17',NULL),(30,67,'out',2,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-21 04:28:17',26,13,'released',1,NULL,'2026-10-21 04:28:17',NULL),(31,68,'out',1,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-21 04:28:17',26,13,'released',1,NULL,'2026-10-21 04:28:17',NULL),(32,64,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-22 04:50:49',27,12,'reserved',1,NULL,'2026-10-22 04:50:49',NULL),(33,65,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-22 04:50:49',27,12,'reserved',1,NULL,'2026-10-22 04:50:49',NULL),(34,66,'out',2,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-22 04:50:49',27,12,'reserved',1,NULL,'2026-10-22 04:50:49',NULL),(35,67,'out',2,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-22 04:50:49',27,12,'reserved',1,NULL,'2026-10-22 04:50:49',NULL),(36,68,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-22 04:50:49',27,12,'reserved',1,NULL,'2026-10-22 04:50:49',NULL),(37,64,'out',2,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-26 17:45:19',29,10,'for_return',1,NULL,'2026-10-26 17:45:19',NULL),(38,65,'out',1,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-26 17:45:19',29,10,'for_return',1,NULL,'2026-10-26 17:45:19',NULL),(39,66,'out',2,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-26 17:45:19',29,10,'for_return',1,NULL,'2026-10-26 17:45:19',NULL),(40,67,'out',2,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-26 17:45:19',29,10,'for_return',1,NULL,'2026-10-26 17:45:19',NULL),(41,68,'out',1,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-26 17:45:19',29,10,'for_return',1,NULL,'2026-10-26 17:45:19',NULL),(42,64,'out',2,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-23 09:55:08',53,11,'reserved',1,NULL,'2026-10-23 09:55:08',NULL),(43,65,'out',1,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-23 09:55:08',53,11,'reserved',1,NULL,'2026-10-23 09:55:08',NULL),(44,66,'out',2,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-23 09:55:08',53,11,'reserved',1,NULL,'2026-10-23 09:55:08',NULL),(45,67,'out',2,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-23 09:55:08',53,11,'reserved',1,NULL,'2026-10-23 09:55:08',NULL),(46,68,'out',1,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-23 09:55:08',53,11,'reserved',1,NULL,'2026-10-23 09:55:08',NULL),(47,64,'out',2,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-23 11:00:59',54,11,'reserved',1,NULL,'2026-10-23 11:00:59',NULL),(48,65,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-23 11:00:59',54,11,'reserved',1,NULL,'2026-10-23 11:00:59',NULL),(49,66,'out',2,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-23 11:00:59',54,11,'reserved',1,NULL,'2026-10-23 11:00:59',NULL),(50,67,'out',2,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-23 11:00:59',54,11,'reserved',1,NULL,'2026-10-23 11:00:59',NULL),(51,68,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-23 11:00:59',54,11,'reserved',1,NULL,'2026-10-23 11:00:59',NULL),(57,64,'out',1,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-23 13:27:53',56,12,'reserved',1,NULL,'2026-10-23 13:27:53',NULL),(58,65,'out',1,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-23 13:27:53',56,12,'reserved',1,NULL,'2026-10-23 13:27:53',NULL),(59,66,'out',2,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-23 13:27:53',56,12,'reserved',1,NULL,'2026-10-23 13:27:53',NULL),(60,67,'out',2,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-23 13:27:53',56,12,'reserved',1,NULL,'2026-10-23 13:27:53',NULL),(61,68,'out',1,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-23 13:27:53',56,12,'reserved',1,NULL,'2026-10-23 13:27:53',NULL),(62,64,'out',2,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-23 14:57:46',58,11,'reserved',1,NULL,'2026-10-23 14:57:46',NULL),(63,65,'out',1,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-23 14:57:46',58,11,'reserved',1,NULL,'2026-10-23 14:57:46',NULL),(64,66,'out',2,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-23 14:57:46',58,11,'reserved',1,NULL,'2026-10-23 14:57:46',NULL),(65,67,'out',2,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-23 14:57:46',58,11,'reserved',1,NULL,'2026-10-23 14:57:46',NULL),(66,68,'out',1,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-23 14:57:46',58,11,'reserved',1,NULL,'2026-10-23 14:57:46',NULL),(67,64,'out',2,'chapel','Room E',NULL,NULL,NULL,NULL,'2026-10-23 15:02:13',59,20,'reserved',1,NULL,'2026-10-23 15:02:13',NULL),(68,65,'out',1,'chapel','Room E',NULL,NULL,NULL,NULL,'2026-10-23 15:02:13',59,20,'reserved',1,NULL,'2026-10-23 15:02:13',NULL),(69,66,'out',2,'chapel','Room E',NULL,NULL,NULL,NULL,'2026-10-23 15:02:13',59,20,'reserved',1,NULL,'2026-10-23 15:02:13',NULL),(70,67,'out',2,'chapel','Room E',NULL,NULL,NULL,NULL,'2026-10-23 15:02:13',59,20,'reserved',1,NULL,'2026-10-23 15:02:13',NULL),(71,68,'out',1,'chapel','Room E',NULL,NULL,NULL,NULL,'2026-10-23 15:02:13',59,20,'reserved',1,NULL,'2026-10-23 15:02:13',NULL),(72,64,'out',2,'chapel','Room G',NULL,NULL,NULL,NULL,'2026-10-23 15:24:36',63,10,'reserved',1,NULL,'2026-10-23 15:24:36',NULL),(73,65,'out',1,'chapel','Room G',NULL,NULL,NULL,NULL,'2026-10-23 15:24:36',63,10,'reserved',1,NULL,'2026-10-23 15:24:36',NULL),(74,66,'out',2,'chapel','Room G',NULL,NULL,NULL,NULL,'2026-10-23 15:24:36',63,10,'reserved',1,NULL,'2026-10-23 15:24:36',NULL),(75,67,'out',2,'chapel','Room G',NULL,NULL,NULL,NULL,'2026-10-23 15:24:36',63,10,'reserved',1,NULL,'2026-10-23 15:24:36',NULL),(76,68,'out',1,'chapel','Room G',NULL,NULL,NULL,NULL,'2026-10-23 15:24:36',63,10,'reserved',1,NULL,'2026-10-23 15:24:36',NULL),(77,64,'out',2,'chapel','Room F',NULL,NULL,NULL,NULL,'2026-10-23 15:26:25',64,20,'reserved',1,NULL,'2026-10-23 15:26:25',NULL),(78,65,'out',1,'chapel','Room F',NULL,NULL,NULL,NULL,'2026-10-23 15:26:25',64,20,'reserved',1,NULL,'2026-10-23 15:26:25',NULL),(79,66,'out',2,'chapel','Room F',NULL,NULL,NULL,NULL,'2026-10-23 15:26:25',64,20,'reserved',1,NULL,'2026-10-23 15:26:25',NULL),(80,67,'out',2,'chapel','Room F',NULL,NULL,NULL,NULL,'2026-10-23 15:26:25',64,20,'reserved',1,NULL,'2026-10-23 15:26:25',NULL),(81,68,'out',1,'chapel','Room F',NULL,NULL,NULL,NULL,'2026-10-23 15:26:25',64,20,'reserved',1,NULL,'2026-10-23 15:26:25',NULL),(82,64,'out',2,'chapel','Room B',NULL,NULL,NULL,NULL,'2026-10-23 16:12:42',65,11,'returned',1,1,'2026-10-23 16:12:42','2026-11-02 23:56:34'),(83,65,'out',1,'chapel','Room B',NULL,NULL,NULL,NULL,'2026-10-23 16:12:42',65,11,'returned',1,1,'2026-10-23 16:12:42','2026-11-02 23:56:34'),(84,66,'out',2,'chapel','Room B',NULL,NULL,NULL,NULL,'2026-10-23 16:12:42',65,11,'returned',1,1,'2026-10-23 16:12:42','2026-11-02 23:56:34'),(85,67,'out',2,'chapel','Room B',NULL,NULL,NULL,NULL,'2026-10-23 16:12:42',65,11,'returned',1,1,'2026-10-23 16:12:42','2026-11-02 23:56:34'),(86,68,'out',1,'chapel','Room B',NULL,NULL,NULL,NULL,'2026-10-23 16:12:42',65,11,'returned',1,1,'2026-10-23 16:12:42','2026-11-02 23:56:34');
/*!40000 ALTER TABLE `equipment_movements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_items`
--

DROP TABLE IF EXISTS `inventory_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inventory_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_name` varchar(255) DEFAULT NULL,
  `sku` varchar(50) DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `casket_type` enum('Wood','Metal') DEFAULT NULL,
  `item_type` enum('consumable','equipment','casket','other') NOT NULL DEFAULT 'consumable',
  `unit_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `quantity` int(11) DEFAULT NULL,
  `minimum_stock` int(11) DEFAULT NULL,
  `last_restocked` date DEFAULT NULL,
  `supplier` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=84 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_items`
--

LOCK TABLES `inventory_items` WRITE;
/*!40000 ALTER TABLE `inventory_items` DISABLE KEYS */;
INSERT INTO `inventory_items` VALUES (53,'Disposable Gloves (box 100)',NULL,'Hygiene & Sanitation',NULL,'consumable',0.00,20,10,'2026-03-12',NULL,'2026-09-29 01:04:44'),(54,'Protective Gowns (pack 10)',NULL,'Hygiene & Sanitation',NULL,'consumable',0.00,15,8,'2026-03-10',NULL,'2026-09-29 01:04:44'),(55,'Face Masks (box 50)',NULL,'Hygiene & Sanitation',NULL,'consumable',0.00,25,10,'2026-03-10',NULL,'2026-09-29 01:04:44'),(56,'Disinfectant Spray (1L)',NULL,'Hygiene & Sanitation',NULL,'consumable',0.00,18,8,'2026-03-08',NULL,'2026-09-29 01:04:44'),(57,'Formaldehyde Neutralizer',NULL,'Hygiene & Sanitation',NULL,'consumable',0.00,10,5,'2026-02-20',NULL,'2026-09-29 01:04:44'),(58,'Biohazard Waste Bags (pk20)',NULL,'Hygiene & Sanitation',NULL,'consumable',0.00,22,20,'2026-10-10','Huror','2026-10-09 19:55:44'),(64,'Viewing Lights','VE-LIGHTS-001','Viewing Equipment',NULL,'equipment',0.00,12,0,'2026-10-21',NULL,'2026-11-02 15:56:34'),(65,'Viewing Carpet','VE-CARPET-001','Viewing Equipment',NULL,'equipment',0.00,20,0,'2026-10-21',NULL,'2026-11-02 15:56:34'),(66,'Viewing Curtain','VE-CURTAIN-001','Viewing Equipment',NULL,'equipment',0.00,10,0,'2026-10-21',NULL,'2026-11-02 15:56:34'),(67,'Candle Stands','VE-CANDLE-001','Viewing Equipment',NULL,'equipment',0.00,10,0,'2026-10-21',NULL,'2026-11-02 15:56:34'),(68,'Guest Stands','VE-GUEST-001','Viewing Equipment',NULL,'equipment',0.00,20,0,'2026-10-21',NULL,'2026-11-02 15:56:34'),(74,'ORDINARY',NULL,'Casket','Wood','consumable',0.00,10,5,'2026-10-21','dali','2026-10-20 19:51:58'),(75,'SPECIAL FLAT',NULL,'Casket','Wood','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:56:34'),(76,'OMB/OGOY',NULL,'Casket','Wood','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:56:22'),(77,'JUNIOR PLAIN',NULL,'Casket','Wood','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:56:06'),(78,'ST. HYACINTH',NULL,'Casket','Wood','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:57:40'),(79,'ST. DOROTHY',NULL,'Casket','Wood','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:57:19'),(80,'ST. GREGORY',NULL,'Casket','Metal','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:57:28'),(81,'ST. CLAIRE',NULL,'Casket','Metal','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:57:08'),(82,'ST. BERNADETTE',NULL,'Casket','Metal','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:56:58'),(83,'ST. ANNE',NULL,'Casket','Metal','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:56:45');
/*!40000 ALTER TABLE `inventory_items` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-04  0:25:51
