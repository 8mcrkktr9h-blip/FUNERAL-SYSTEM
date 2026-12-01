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
-- Table structure for table `activities`
--

DROP TABLE IF EXISTS `activities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `activities` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `activity_type` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_staff` (`staff_id`),
  CONSTRAINT `fk_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=549 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `activities`
--

LOCK TABLES `activities` WRITE;
/*!40000 ALTER TABLE `activities` DISABLE KEYS */;
INSERT INTO `activities` VALUES (1,1,1,'reservation','Created new reservation for Johnson Family','2026-01-20 10:05:00',NULL),(2,1,1,'reservation','Updated reservation status for Dignidad Family to confirmed','2026-01-18 10:00:00',NULL),(3,2,2,'reservation','Created new reservation for Montefalco Family','2026-01-19 14:30:00',NULL),(4,1,1,'inventory','Updated inventory quantity for White Rose Arrangement','2026-01-20 11:00:00',NULL),(5,1,1,'reservation','Completed service for Santos Family','2026-01-24 18:30:00',NULL),(6,1,1,'login','User logged in',NULL,NULL),(7,1,1,'logout','User logged out',NULL,NULL),(8,2,2,'login','User logged in',NULL,NULL),(9,1,1,'login','User logged in',NULL,NULL),(10,1,1,'login','User logged in',NULL,NULL),(11,1,1,'login','User logged in',NULL,NULL),(12,1,1,'login','Juan Dela Cruz (admin) logged in','2026-03-18 20:17:37',NULL),(13,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-03-18 20:38:16',NULL),(14,2,2,'login','Maria Santos (embalmer) logged in','2026-03-18 20:38:32',NULL),(15,2,2,'logout','Maria Santos (embalmer) logged out','2026-03-18 21:54:53',NULL),(16,1,1,'login','Juan Dela Cruz (admin) logged in','2026-03-18 21:55:00',NULL),(17,1,1,'staff','Juan Dela Cruz created staff account: Caryl Bigcas (employee)','2026-03-18 22:02:19',NULL),(18,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-03-18 22:04:30',NULL),(19,6,6,'login','Caryl Bigcas (employee) logged in','2026-03-18 22:04:39',NULL),(20,1,1,'login','Juan Dela Cruz (admin) logged in','2026-03-18 22:06:53',NULL),(21,6,6,'logout','Caryl Bigcas (employee) logged out','2026-03-18 22:07:33',NULL),(22,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-03-18 22:07:56',NULL),(23,6,6,'login','Caryl Bigcas (employee) logged in','2026-03-18 22:08:10',NULL),(24,2,2,'login','Maria Santos (embalmer) logged in','2026-03-18 22:09:17',NULL),(25,2,2,'logout','Maria Santos (embalmer) logged out','2026-03-18 22:09:32',NULL),(26,1,1,'login','Juan Dela Cruz (admin) logged in','2026-03-18 22:09:39',NULL),(27,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-03-18 22:17:18',NULL),(28,6,6,'login','Caryl Bigcas (employee) logged in','2026-03-18 22:17:25',NULL),(29,6,6,'logout','Caryl Bigcas (employee) logged out','2026-03-18 22:28:04',NULL),(30,1,1,'login','Juan Dela Cruz (admin) logged in','2026-03-18 22:28:14',NULL),(31,1,1,'staff','Juan Dela Cruz created staff account: Renz Rosales (driver)','2026-03-18 23:06:49',NULL),(32,1,1,'staff','Juan Dela Cruz created staff account: Claire Merto (embalmer)','2026-03-18 23:32:48',NULL),(33,1,1,'schedule','Created new schedule for Guevarra Family â€” Chapel A (Main) on Mar 20, 2026','2026-03-19 00:53:30',NULL),(34,1,1,'reservation','Created new reservation for Kemparahas Family â€” Full Package Service on Mar 20, 2026','2026-03-19 00:55:23',NULL),(35,1,1,'schedule','Created new schedule for Alcantara Family â€” Chapel B (Garden View) on Mar 19, 2026','2026-03-19 11:20:11',NULL),(36,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-03-19 14:11:38',NULL),(37,1,1,'login','Juan Dela Cruz (admin) logged in','2026-03-19 14:13:05',NULL),(38,1,1,'inventory','Juan Dela Cruz added inventory item: dubdsub','2026-03-19 15:54:56',NULL),(39,1,1,'inventory','Juan Dela Cruz updated inventory item: kabuang','2026-03-19 15:56:20',NULL),(40,1,1,'login','Juan Dela Cruz (admin) logged in','2026-07-01 23:55:13',NULL),(41,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-07-01 23:59:45',NULL),(42,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-07-02 00:03:50',NULL),(43,1,1,'login','Juan Dela Cruz (admin) logged in','2026-07-02 00:04:56',NULL),(44,1,1,'staff','Juan Dela Cruz created staff account: employee_2 (employee)','2026-07-02 00:05:33',NULL),(45,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-07-02 00:05:51',NULL),(46,29,29,'login','employee_2 (employee) logged in','2026-07-02 00:06:02',NULL),(47,29,29,'logout','employee_2 (employee) logged out','2026-07-07 10:45:51',NULL),(48,1,1,'login','Juan Dela Cruz (admin) logged in','2026-07-07 13:04:16',NULL),(49,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-07-07 13:04:21',NULL),(50,29,29,'login','employee_2 (employee) logged in','2026-07-07 13:04:29',NULL),(51,29,29,'logout','employee_2 (employee) logged out','2026-07-07 13:04:47',NULL),(52,1,1,'login','Juan Dela Cruz (admin) logged in','2026-07-07 13:15:26',NULL),(53,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-07-07 13:26:43',NULL),(54,1,1,'login','Juan Dela Cruz (admin) logged in','2026-07-07 13:53:05',NULL),(55,1,1,'reservation','Created new reservation for Rauto — Memorial Service on Jul 7, 2026','2026-07-07 13:58:16',NULL),(56,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-07-07 14:01:17',NULL),(57,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-07-07 14:01:35',NULL),(58,1,1,'schedule','Created new schedule for Rauto — Chapel B (Garden View) on Jul 7, 2026','2026-07-07 14:02:17',NULL),(59,1,1,'schedule','Created new schedule for Gatmaitan Family — Chapel A (Main) on Jun 1, 2026','2026-07-07 14:02:57',NULL),(60,1,1,'inventory','Juan Dela Cruz added inventory item: St Gregory','2026-07-07 14:05:22',NULL),(61,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-08-02 19:59:13',NULL),(62,29,29,'login','employee_2 (employee) logged in','2026-08-02 20:00:32',NULL),(63,29,29,'logout','employee_2 (employee) logged out','2026-08-02 20:54:43',NULL),(64,1,1,'login','Juan Dela Cruz (admin) logged in','2026-08-02 20:54:49',NULL),(65,1,1,'login','Juan Dela Cruz (admin) logged in','2026-08-16 10:37:34',NULL),(66,1,1,'reservation','Created new reservation for fkomg — Graveside Service on Aug 8, 2026','2026-08-16 13:48:22',NULL),(67,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-08-16 13:51:50',NULL),(68,1,1,'login','Juan Dela Cruz (admin) logged in','2026-08-20 10:21:09',NULL),(69,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-08-27 23:17:40',NULL),(70,29,29,'login','employee_2 (employee) logged in','2026-08-27 23:17:59',NULL),(71,29,29,'logout','employee_2 (employee) logged out','2026-08-27 23:19:40',NULL),(72,1,1,'login','Juan Dela Cruz (admin) logged in','2026-08-27 23:19:48',NULL),(73,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-08-29 09:11:27',NULL),(74,29,29,'login','employee_2 (employee) logged in','2026-08-29 09:11:37',NULL),(75,29,29,'reservation','Created new reservation for few — Memorial Service on May 8, 2003','2026-08-29 09:13:18',NULL),(76,29,29,'reservation','Created new reservation for dwdq — Graveside Service on Mar 8, 2026','2026-08-30 23:52:00',NULL),(77,29,29,'reservation','Requested a update on reservation #256 — pending Admin approval (30-minute lockout)','2026-08-31 00:48:27',NULL),(78,1,1,'reservation','Approved reservation change request #1 (reservation #256)','2026-08-31 00:49:19',NULL),(79,29,29,'logout','employee_2 (employee) logged out','2026-09-01 00:27:53',NULL),(80,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-01 00:28:03',NULL),(81,1,1,'staff','Juan Dela Cruz created staff account: Roman (helper)','2026-09-01 00:36:56',NULL),(82,1,1,'schedule','Created new schedule for dwdq — Chapel A (Main) on Sep 1, 2026','2026-09-01 00:53:30',NULL),(83,1,1,'schedule','Checked in chapel usage for schedule #11','2026-09-01 00:53:43',NULL),(84,1,1,'schedule','Marked extended status for schedule #11','2026-09-01 00:53:49',NULL),(85,1,1,'schedule','Checked out chapel usage for schedule #11','2026-09-01 00:54:18',NULL),(86,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-01 09:44:20',NULL),(87,1,1,'reservation','Updated reservation #254 for fkomg (Admin override within 30-minute lockout window)','2026-09-01 11:45:26',NULL),(88,1,1,'schedule','Checked in chapel usage for schedule #11','2026-09-01 11:46:43',NULL),(89,1,1,'schedule','Set chapel #1 status to Fully Booked','2026-09-01 11:46:44',NULL),(90,1,1,'schedule','Set chapel #1 status to Available','2026-09-01 11:46:45',NULL),(91,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-01 12:53:58',NULL),(92,1,1,'schedule','Checked in chapel usage for schedule #11','2026-09-01 13:15:43',NULL),(93,1,1,'schedule','Checked in chapel usage for schedule #11','2026-09-01 13:15:45',NULL),(94,1,1,'schedule','Created new schedule for few — Chapel C (Small Intimate) on May 8, 2003','2026-09-01 13:16:28',NULL),(95,1,1,'schedule','Updated schedule #12 (status: confirmed)','2026-09-01 13:16:38',NULL),(96,1,1,'schedule','Updated schedule #12 (status: confirmed)','2026-09-01 13:16:59',NULL),(97,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:10',NULL),(98,1,1,'schedule','Checked out chapel usage for schedule #12','2026-09-01 13:17:10',NULL),(99,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:10',NULL),(100,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:11',NULL),(101,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:12',NULL),(102,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:12',NULL),(103,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:13',NULL),(104,1,1,'schedule','Set chapel #3 status to Fully Booked','2026-09-01 13:17:14',NULL),(105,1,1,'schedule','Set chapel #3 status to Available','2026-09-01 13:17:15',NULL),(106,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:16',NULL),(107,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:17',NULL),(108,1,1,'schedule','Set chapel #3 status to Maintenance','2026-09-01 13:17:19',NULL),(109,1,1,'schedule','Set chapel #3 status to Available','2026-09-01 13:17:20',NULL),(110,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:21',NULL),(111,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:22',NULL),(112,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:22',NULL),(113,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:22',NULL),(114,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:22',NULL),(115,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:22',NULL),(116,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:23',NULL),(117,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:23',NULL),(118,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:24',NULL),(119,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:25',NULL),(120,1,1,'schedule','Checked in chapel usage for schedule #12','2026-09-01 13:17:25',NULL),(121,1,1,'schedule','Set chapel #3 status to Fully Booked','2026-09-01 13:17:34',NULL),(122,1,1,'schedule','Set chapel #3 status to Available','2026-09-01 13:17:35',NULL),(123,1,1,'schedule','Updated schedule #12 (status: confirmed)','2026-09-01 13:17:45',NULL),(124,1,1,'schedule','Created new schedule for fkomg — Chapel D (Memorial Hall) on Sep 1, 2026','2026-09-01 13:20:46',NULL),(125,1,1,'schedule','Checked in chapel usage for schedule #13','2026-09-01 13:20:49',NULL),(126,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-01 13:27:19',NULL),(127,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-01 13:33:21',NULL),(128,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-01 13:34:57',NULL),(129,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-01 13:41:43',NULL),(130,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-01 13:41:47',NULL),(131,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-01 13:41:55',NULL),(132,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-01 13:43:35',NULL),(133,1,1,'billing','Generated SOA generated successfully: SOA-000002 for Marites','2026-09-01 13:46:31',NULL),(134,1,1,'reservation','Created new reservation for Chemy Sanchez — Pick-up: Home — Cogon on Sep 1, 2026','2026-09-01 14:07:29',NULL),(135,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-01 14:10:57',NULL),(136,1,1,'schedule','Updated schedule #11 (status: confirmed) — Admin override after the 30-minute editing window','2026-09-01 14:11:19',NULL),(137,1,1,'schedule','Created new schedule for Chemy Sanchez — Chapel A (Main) on Sep 1, 2026','2026-09-01 14:12:06',NULL),(138,1,1,'schedule','Checked out chapel usage for schedule #13','2026-09-01 14:12:16',NULL),(139,1,1,'schedule','Set chapel #4 status to Fully Booked','2026-09-01 14:12:27',NULL),(140,1,1,'schedule','Set chapel #4 status to Available','2026-09-01 14:12:29',NULL),(141,1,1,'schedule','Updated schedule #11 (status: completed) — Admin override after the 30-minute editing window','2026-09-01 14:12:40',NULL),(142,1,1,'schedule','Updated schedule #12 (status: completed)','2026-09-01 14:13:38',NULL),(143,1,1,'schedule','Updated schedule #13 (status: completed)','2026-09-01 14:13:54',NULL),(144,1,1,'reservation','Created new reservation for rennr — Pick-up: Home — Carinugan Balulang on Sep 1, 2026','2026-09-01 14:23:08',NULL),(145,1,1,'staff','Juan Dela Cruz created staff account: lemchi (helper)','2026-09-01 14:23:39',NULL),(146,1,1,'reservation','Updated reservation #258 for rennr (Admin override within 30-minute lockout window)','2026-09-01 14:24:26',NULL),(147,1,1,'reservation','Updated reservation #258 for rennr (Admin override within 30-minute lockout window)','2026-09-01 14:25:18',NULL),(148,1,1,'reservation','Updated reservation #258 for rennr (Admin override within 30-minute lockout window)','2026-09-01 14:25:30',NULL),(149,1,1,'schedule','Set chapel #1 status to Fully Booked','2026-09-01 14:25:51',NULL),(150,1,1,'schedule','Set chapel #1 status to Available','2026-09-01 14:25:53',NULL),(151,1,1,'schedule','Checked in chapel usage for schedule #14','2026-09-01 14:25:57',NULL),(152,1,1,'schedule','Checked out chapel usage for schedule #14','2026-09-01 14:26:08',NULL),(153,1,1,'schedule','Set chapel #2 status to Fully Booked','2026-09-01 14:26:19',NULL),(154,1,1,'schedule','Set chapel #2 status to Available','2026-09-01 14:26:20',NULL),(155,1,1,'schedule','Set chapel #1 status to Fully Booked','2026-09-01 14:26:24',NULL),(156,1,1,'schedule','Set chapel #1 status to Available','2026-09-01 14:26:25',NULL),(157,1,1,'schedule','Checked in chapel usage for schedule #14','2026-09-01 14:26:25',NULL),(158,1,1,'schedule','Checked in chapel usage for schedule #14','2026-09-01 14:26:26',NULL),(159,1,1,'schedule','Set chapel #1 status to Fully Booked','2026-09-01 14:26:27',NULL),(160,1,1,'schedule','Set chapel #1 status to Available','2026-09-01 14:26:28',NULL),(161,1,1,'staff','Juan Dela Cruz updated staff account ID: 30','2026-09-01 14:36:36',NULL),(162,1,1,'reservation','Updated reservation #1 for Santos','2026-09-01 14:40:10',NULL),(163,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-01 15:02:08',NULL),(164,1,1,'reservation','Created new reservation for junjun — Pick-up: Home — Carinugan, Balulang on Sep 1, 2026','2026-09-01 15:05:44',NULL),(165,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-01 15:09:02',NULL),(166,1,1,'schedule','Created new schedule for junjun — Chapel B (Garden View) on Sep 1, 2026','2026-09-01 15:09:45',NULL),(167,1,1,'schedule','Checked in chapel usage for schedule #15','2026-09-01 15:10:03',NULL),(168,1,1,'schedule','Marked extended status for schedule #15','2026-09-01 15:10:16',NULL),(169,1,1,'schedule','Checked out chapel usage for schedule #15','2026-09-01 15:10:29',NULL),(170,1,1,'billing','Generated SOA generated successfully: SOA-000003 for Junjun','2026-09-01 15:12:25',NULL),(171,1,1,'billing','Recorded a Cash payment of ₱5,000.00 on SOA-000003','2026-09-01 15:13:05',NULL),(172,1,1,'billing','Generated SOA generated successfully: SOA-000004 for Junjun','2026-09-01 15:13:06',NULL),(173,1,1,'inventory','Juan Dela Cruz added inventory item: light bulb','2026-09-01 15:16:09',NULL),(174,1,1,'reservation','Created new reservation for Chemy Sanchez — Pick-up: Hospital — Madonna on Sep 21, 2026','2026-09-21 20:44:42',NULL),(175,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-21 20:46:59',NULL),(176,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-21 20:57:47',NULL),(177,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-21 20:58:10',NULL),(178,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-21 20:58:42',NULL),(179,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-21 21:04:52',NULL),(180,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-21 21:05:22',NULL),(181,1,1,'schedule','Created new schedule for Chemy Sanchez — Chapel A (Main) on Sep 21, 2026','2026-09-21 21:21:47',NULL),(182,1,1,'schedule','Checked in chapel usage for schedule #16','2026-09-21 21:21:53',NULL),(183,1,1,'schedule','Checked out chapel usage for schedule #16','2026-09-21 21:25:34',NULL),(184,1,1,'schedule','Set chapel #1 status to Maintenance','2026-09-21 21:26:34',NULL),(185,1,1,'schedule','Set chapel #1 status to Available','2026-09-21 21:26:36',NULL),(186,1,1,'schedule','Checked in chapel usage for schedule #16','2026-09-21 21:27:02',NULL),(187,1,1,'schedule','Checked in chapel usage for schedule #16','2026-09-21 21:27:03',NULL),(188,1,1,'schedule','Checked in chapel usage for schedule #16','2026-09-21 21:27:04',NULL),(189,1,1,'schedule','Set chapel #2 status to Fully Booked','2026-09-21 21:27:12',NULL),(190,1,1,'schedule','Set chapel #2 status to Available','2026-09-21 21:27:13',NULL),(191,1,1,'schedule','Set chapel #1 status to Fully Booked','2026-09-21 21:27:15',NULL),(192,1,1,'schedule','Set chapel #1 status to Available','2026-09-21 21:27:18',NULL),(193,1,1,'schedule','Created new schedule for Santos — Chapel B (Garden View) on Sep 1, 2026','2026-09-21 21:30:53',NULL),(194,1,1,'schedule','Updated schedule #16 (status: pending)','2026-09-21 21:31:11',NULL),(195,1,1,'schedule','Set chapel #2 status to Fully Booked','2026-09-21 21:31:24',NULL),(196,1,1,'schedule','Set chapel #2 status to Available','2026-09-21 21:31:25',NULL),(197,1,1,'schedule','Set chapel #2 status to Maintenance','2026-09-21 21:31:26',NULL),(198,1,1,'schedule','Set chapel #2 status to Available','2026-09-21 21:31:28',NULL),(199,1,1,'schedule','Updated schedule #16 (status: confirmed)','2026-09-21 21:31:39',NULL),(200,1,1,'billing','Recorded a Cash payment of ₱3,000.00 on SOA-000002','2026-09-21 21:55:52',NULL),(201,1,1,'billing','Updated payment account Payment account updated: SOA-000005 for Marites','2026-09-21 22:54:28',NULL),(202,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-09-22 18:05:31',NULL),(203,38,38,'login','Head Manager (head_manager) logged in','2026-09-22 18:05:49',NULL),(204,38,38,'logout','Head Manager (head_manager) logged out','2026-09-22 18:06:19',NULL),(205,39,39,'login','Administrative Staff (administrative_staff) logged in','2026-09-22 18:06:34',NULL),(206,39,39,'logout','Administrative Staff (administrative_staff) logged out','2026-09-22 18:15:36',NULL),(207,38,38,'login','Head Manager (head_manager) logged in','2026-09-22 18:15:55',NULL),(208,38,38,'login','Head Manager (head_manager) logged in','2026-09-22 18:17:27',NULL),(209,38,38,'logout','Head Manager (head_manager) logged out','2026-09-22 18:17:35',NULL),(210,39,39,'login','Administrative Staff (administrative_staff) logged in','2026-09-22 18:18:14',NULL),(211,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-22 18:54:27',NULL),(212,1,1,'inventory','Juan Dela Cruz deleted inventory item: kabuang','2026-09-22 19:01:58',NULL),(213,39,39,'billing','Recorded a Cash payment of ₱3,000.00 on SOA-000005','2026-09-22 20:26:54',NULL),(214,38,38,'reservation','Created new reservation for Ronie Sia — Pick-up: Home — Macasandig on Sep 22, 2026','2026-09-22 20:39:45',NULL),(215,38,38,'registry','Head Manager updated deceased registry records','2026-09-22 20:52:39',NULL),(216,38,38,'reservation','Created new reservation for Chi Na — Pick-up: Hospital — Madonna and Child Hospital on Sep 22, 2026','2026-09-22 21:07:00',NULL),(217,38,38,'registry','Head Manager updated deceased registry records','2026-09-22 21:10:32',NULL),(218,39,39,'billing','Updated payment account Payment account updated: SOA-000006 for Chi Na','2026-09-22 21:23:28',NULL),(219,39,39,'billing','Updated payment account Payment account updated: SOA-000006 for Chi Na','2026-09-22 21:27:32',NULL),(220,39,39,'billing','Recorded a Cash payment of ₱15,000.00 on SOA-000006','2026-09-22 21:39:18',NULL),(221,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-22 22:56:09',NULL),(222,38,38,'inventory','Checked in 1 unit(s) of PA System / Speaker Set','2026-09-23 00:05:57',NULL),(223,38,38,'inventory','Checked out 1 unit(s) of PA System / Speaker Set','2026-09-23 00:06:04',NULL),(224,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-09-23 22:31:20',NULL),(225,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-23 22:33:31',NULL),(226,38,38,'logout','Head Manager (head_manager) logged out','2026-09-28 09:30:20',NULL),(227,39,39,'logout','Administrative Staff (administrative_staff) logged out','2026-09-28 09:53:46',NULL),(228,38,38,'login','Head Manager (head_manager) logged in','2026-09-28 10:00:20',NULL),(229,38,38,'logout','Head Manager (head_manager) logged out','2026-09-28 10:41:12',NULL),(230,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-28 10:41:20',NULL),(231,38,38,'login','Head Manager (head_manager) logged in','2026-09-28 10:42:09',NULL),(232,38,38,'logout','Head Manager (head_manager) logged out','2026-09-28 10:55:54',NULL),(233,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-09-28 10:56:14',NULL),(234,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-28 10:56:36',NULL),(235,38,38,'login','Head Manager (head_manager) logged in','2026-09-28 11:15:08',NULL),(236,38,38,'inventory','Checked in 10 unit(s) of PA System / Speaker Set','2026-09-28 11:16:04',NULL),(237,1,1,'staff','Juan Dela Cruz updated staff account ID: 1','2026-09-28 16:35:10',NULL),(238,38,38,'login','Head Manager (head_manager) logged in','2026-09-28 16:43:36',NULL),(239,38,38,'reservation','Created new reservation for Huro Nism — Pick-up: Hospital — CUMC on Sep 28, 2026','2026-09-28 16:47:36',NULL),(240,39,39,'login','Administrative Staff (administrative_staff) logged in','2026-09-28 16:53:09',NULL),(241,39,39,'reservation','Requested a update on reservation #263 — pending Admin approval (30-minute lockout)','2026-09-28 16:54:42',NULL),(242,1,1,'reservation','Approved reservation change request #2 (reservation #263)','2026-09-28 16:55:29',NULL),(243,1,1,'schedule','Created new schedule for Huroko Nism — Chapel B (Garden View) on Sep 28, 2026','2026-09-28 16:56:29',NULL),(244,39,39,'reservation','Requested a update on reservation #263 — pending Admin approval (30-minute lockout)','2026-09-28 16:57:43',NULL),(245,39,39,'reservation','Requested a update on reservation #263 — pending Admin approval (30-minute lockout)','2026-09-28 16:57:57',NULL),(246,1,1,'schedule','Checked in chapel usage for schedule #18','2026-09-28 17:14:03',NULL),(247,1,1,'schedule','Checked out chapel usage for schedule #18','2026-09-28 17:16:06',NULL),(248,39,39,'billing','Recorded a Cash payment of ₱22,000.00 on SOA-000005','2026-09-28 17:20:55',NULL),(249,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-29 08:01:14',NULL),(250,1,1,'inventory','Restocked 10 unit(s) of item #51','2026-09-29 09:05:50',NULL),(251,1,1,'inventory','Damaged adjustment of -1 on item #58','2026-09-29 09:22:03',NULL),(252,1,1,'inventory','Found adjustment of 1 on item #58','2026-09-29 09:22:15',NULL),(253,1,1,'inventory','Released 1 unit(s) of item #58','2026-09-29 09:23:12',NULL),(254,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-29 09:39:27',NULL),(255,1,1,'inventory','Juan Dela Cruz updated reorder level for item #58 to 20','2026-09-29 09:57:28',NULL),(256,1,1,'inventory','Released 11 unit(s) of item #58 for reservation #2','2026-09-29 10:03:03',NULL),(257,1,1,'inventory','Restocked 1 unit(s) of item #58','2026-09-29 10:03:28',NULL),(258,1,1,'billing','Recorded a Cash payment of ₱9,500.00 on SOA-000003','2026-09-29 10:16:41',NULL),(259,1,1,'inventory','Restocked 20 unit(s) of item #58','2026-09-29 10:35:26',NULL),(260,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-29 13:21:33',NULL),(261,1,1,'billing','Updated payment account Payment account updated: SOA-000010 for Manding','2026-09-29 13:27:14',NULL),(262,1,1,'billing','Recorded a Cash payment of ₱50,000.00 on SOA-000010','2026-09-29 13:28:12',NULL),(263,1,1,'billing','Updated payment account Payment account updated: SOA-000010 for Manding','2026-09-29 13:28:14',NULL),(264,1,1,'billing','Recorded a Cash payment of ₱1,000.00 on SOA-000010','2026-09-29 13:28:42',NULL),(265,1,1,'billing','Updated payment account Payment account updated: SOA-000010 for Manding','2026-09-29 13:28:43',NULL),(266,1,1,'billing','Recorded a Cash payment of ₱49,000.00 on SOA-000010','2026-09-29 13:29:56',NULL),(267,1,1,'billing','Updated payment account Payment account updated: SOA-000010 for Manding','2026-09-29 13:29:57',NULL),(268,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-29 14:15:46',NULL),(269,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-29 14:32:35',NULL),(270,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-29 20:37:53',NULL),(271,38,38,'login','Head Manager (head_manager) logged in','2026-09-29 22:23:22',NULL),(272,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-30 09:55:39',NULL),(273,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-30 10:14:35',NULL),(274,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-30 10:31:04',NULL),(275,1,1,'inventory','Restocked 1 unit(s) of item #58','2026-09-30 10:32:07',NULL),(276,1,1,'inventory','Restocked 5 unit(s) of item #58','2026-09-30 10:32:26',NULL),(277,1,1,'billing','Updated payment account Payment account updated: SOA-000012 for asdfghj','2026-09-30 10:35:19',NULL),(278,1,1,'login','Juan Dela Cruz (admin) logged in','2026-09-30 11:19:35',NULL),(279,1,1,'inventory','Checked out 1 unit(s) of PA System / Speaker Set','2026-09-30 11:23:30',NULL),(280,1,1,'schedule','Set chapel #2 status to Maintenance','2026-09-30 11:24:12',NULL),(281,1,1,'schedule','Set chapel #2 status to Available','2026-09-30 11:24:14',NULL),(282,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-30 11:34:02',NULL),(283,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-30 11:38:46',NULL),(284,1,1,'schedule','Created new schedule for Chi Na — Chapel A (Main) on Sep 22, 2026','2026-09-30 11:39:24',NULL),(285,1,1,'schedule','Updated schedule #19 (status: confirmed)','2026-09-30 11:40:10',NULL),(286,1,1,'schedule','Checked in chapel usage for schedule #19','2026-09-30 11:40:29',NULL),(287,1,1,'schedule','Checked out chapel usage for schedule #19','2026-09-30 11:40:56',NULL),(288,1,1,'schedule','Updated schedule #19 (status: pending)','2026-09-30 11:41:39',NULL),(289,1,1,'schedule','Updated schedule #19 (status: confirmed)','2026-09-30 11:41:50',NULL),(290,1,1,'reservation','Created new reservation for Coco — Pick-up: Home — Balulang on Sep 30, 2026','2026-09-30 12:35:25',NULL),(291,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-30 12:37:10',NULL),(292,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-30 12:37:26',NULL),(293,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-30 12:40:42',NULL),(294,1,1,'registry','Juan Dela Cruz updated deceased registry records','2026-09-30 12:41:02',NULL),(295,1,1,'reservation','Created new reservation for Angel Keme — Pick-up: Home — opolnism on Oct 6, 2026','2026-10-06 19:31:04',NULL),(296,1,1,'registry','Juan Dela Cruz created a deceased registry record','2026-10-06 20:04:56',NULL),(297,1,1,'schedule','Created new schedule for Angel Keme — Chapel B (Garden View) on Oct 6, 2026','2026-10-06 20:27:34',NULL),(298,1,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-06 20:57:08',NULL),(299,1,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-06 20:59:26',NULL),(300,1,1,'schedule','Checked in chapel usage for schedule #21','2026-10-06 21:02:05',NULL),(301,1,1,'schedule','Created new schedule for rnenrnre — Chapel B (Garden View) on Sep 1, 2026','2026-10-06 21:04:03',NULL),(302,1,1,'schedule','Checked out room usage for schedule #21','2026-10-06 22:36:52',NULL),(303,1,1,'reservation','Created new reservation for Mama Cita — Pick-up: Home — Pagatpat CDOC on Oct 9, 2026','2026-10-09 15:28:23',NULL),(304,1,1,'login','Juan Dela Cruz (admin) logged in','2026-10-09 15:41:07',NULL),(305,1,1,'registry','Juan Dela Cruz created a deceased registry record','2026-10-09 15:46:26',NULL),(306,1,1,'schedule','Created new schedule for Mama Cita — Room A on Oct 9, 2026','2026-10-09 15:49:31',NULL),(307,1,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-09 15:52:03',NULL),(308,1,1,'login','Juan Dela Cruz (admin) logged in','2026-10-10 09:28:59',NULL),(309,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-10-10 09:35:23',NULL),(310,38,38,'login','Head Manager (head_manager) logged in','2026-10-10 09:35:37',NULL),(311,38,38,'logout','Head Manager (head_manager) logged out','2026-10-10 09:36:03',NULL),(312,39,39,'login','Administrative Staff (administrative_staff) logged in','2026-10-10 09:36:26',NULL),(313,39,39,'logout','Administrative Staff (administrative_staff) logged out','2026-10-10 09:38:53',NULL),(314,1,1,'login','Juan Dela Cruz (admin) logged in','2026-10-10 09:39:01',NULL),(315,1,1,'reservation','Created new reservation for Sun burn — Pick-up: Home — Bulua on Oct 10, 2026','2026-10-10 09:52:05',NULL),(316,1,1,'inventory','Restocked 5 unit(s) of item #58 from Huror','2026-10-10 09:55:44',NULL),(317,1,1,'registry','Juan Dela Cruz created a deceased registry record','2026-10-10 09:57:41',NULL),(318,1,1,'inventory','Restocked 10 unit(s) of item #52 from hilo','2026-10-10 10:02:30',NULL),(319,1,1,'inventory','Restocked 10 unit(s) of item #51 from hilo','2026-10-10 10:02:43',NULL),(320,1,1,'inventory','Restocked 10 unit(s) of item #61 from Lira','2026-10-10 10:02:54',NULL),(321,1,1,'logout','Juan Dela Cruz (admin) logged out','2026-10-10 10:39:39',NULL),(322,1,1,'login','Juan Dela Cruz (admin) logged in','2026-10-10 10:39:48',NULL),(323,1,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-10 10:45:13',NULL),(324,1,1,'login','Juan Dela Cruz (admin) logged in','2026-10-10 13:48:57',NULL),(325,1,1,'login','Juan Dela Cruz (admin) logged in','2026-10-10 16:19:49',NULL),(326,1,1,'inventory','Juan Dela Cruz added inventory item: jane','2026-10-10 17:25:56',NULL),(327,1,1,'inventory','Restocked 21 unit(s) of item #62 from kaikai','2026-10-10 17:34:55',NULL),(328,1,1,'reservation','Created new reservation for kneme — Pick-up: Home — iponan on Oct 10, 2026','2026-10-10 18:54:17',NULL),(329,1,1,'registry','Juan Dela Cruz created a deceased registry record','2026-10-10 18:55:28',NULL),(330,1,1,'registry','Juan Dela Cruz deleted a deceased registry record','2026-10-10 18:56:00',NULL),(331,1,1,'reservation','Created new reservation for Juan Carlos Santos — Pick-up: Home — James L. Gordon Memorial Hospital, Olongapo City on Oct 10, 2026','2026-10-10 18:58:40',NULL),(332,1,1,'registry','Juan Dela Cruz created a deceased registry record','2026-10-10 19:00:26',NULL),(333,1,1,'schedule','Created new schedule for Juan Carlos Santos — Room D on Oct 10, 2026','2026-10-10 19:01:12',NULL),(334,1,1,'reservation','Created new reservation for kkk — Pick-up: Home — iponan on Oct 10, 2026','2026-10-10 19:11:04',NULL),(335,1,1,'registry','Juan Dela Cruz created a deceased registry record','2026-10-10 19:13:03',NULL),(336,1,1,'inventory','Juan Dela Cruz added inventory item: caryl','2026-10-10 19:14:10',NULL),(337,1,1,'inventory','Restocked 12 unit(s) of item #63 from kaikai','2026-10-10 19:15:01',NULL),(338,1,1,'schedule','Checked in chapel usage for schedule #24','2026-10-10 20:37:23',NULL),(339,1,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-10 20:50:16',NULL),(340,1,1,'billing','Updated payment account Payment account updated: SOA-000013 for Manding','2026-10-10 20:53:01',NULL),(341,1,1,'billing','Recorded a Cash payment of ₱50,000.00 on SOA-000013','2026-10-10 20:54:10',NULL),(342,1,1,'schedule','Checked out chapel usage for schedule #24','2026-10-11 09:34:38',NULL),(343,1,1,'billing','Recorded a Installment payment of ₱30,000.00 on SOA-000012','2026-10-11 13:23:08',NULL),(344,NULL,1,'reservation','Created new reservation for Limbo Agiman — Pick-up: Hospital — Polymedic Plaza on Oct 11, 2026','2026-10-11 15:08:34',NULL),(345,NULL,1,'registry','Juan Dela Cruz created a deceased registry record','2026-10-11 15:28:31',NULL),(346,NULL,1,'schedule','Created new schedule for Limbo Agiman — Room A on Oct 11, 2026','2026-10-11 15:30:17',NULL),(347,NULL,1,'schedule','Checked in chapel usage for schedule #25','2026-10-11 15:34:23',NULL),(348,NULL,1,'schedule','Checked out chapel usage for schedule #25','2026-10-11 15:34:27',NULL),(349,NULL,1,'reservation','Created new reservation for Limbo Agiman — Pick-up: Hospital — Polymedic Plaza on Oct 11, 2026','2026-10-11 15:35:50',NULL),(350,NULL,1,'registry','Juan Dela Cruz created a deceased registry record','2026-10-11 15:36:56',NULL),(351,NULL,1,'schedule','Set chapel #1 status to Fully Booked','2026-10-11 15:39:35',NULL),(352,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-11 15:43:57',NULL),(353,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-11 15:47:26',NULL),(354,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-11 15:47:32',NULL),(355,NULL,1,'schedule','Set chapel #1 status to Available','2026-10-11 15:47:40',NULL),(356,NULL,1,'reservation','Updated reservation #271 status to cancelled (Admin override within 30-minute lockout window)','2026-10-11 15:55:44',NULL),(357,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-11 16:18:08',NULL),(358,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-11 16:20:44',NULL),(359,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-11 17:27:08',NULL),(360,NULL,38,'login','Head Manager (head_manager) logged in','2026-10-11 17:34:58',NULL),(361,NULL,38,'schedule','Created new schedule for Limbo Agiman — Room A on Oct 11, 2026','2026-10-11 18:11:27',NULL),(362,NULL,38,'schedule','Checked in chapel usage for schedule #26','2026-10-11 18:17:01',NULL),(363,NULL,38,'schedule','Marked extended status for schedule #26','2026-10-11 18:20:28',NULL),(364,NULL,38,'schedule','Cleared extended status for schedule #26','2026-10-11 18:20:36',NULL),(365,NULL,38,'schedule','Checked out chapel usage for schedule #26','2026-10-11 18:20:49',NULL),(366,NULL,38,'reservation','Created new reservation for You Are — Pick-up: Hospital — Polymedic Plaza on Oct 11, 2026','2026-10-11 18:32:07',NULL),(367,NULL,38,'reservation','Created new reservation for What I Am — Pick-up: Home — Singapore, Balulang, CDOC on Oct 11, 2026','2026-10-11 18:53:18',NULL),(368,NULL,38,'reservation','Created new reservation for To Everyone — Pick-up: Hospital — Polymedic Plaza on Oct 11, 2026','2026-10-11 19:00:28',NULL),(369,NULL,38,'logout','Head Manager (head_manager) logged out','2026-10-11 19:01:15',NULL),(370,NULL,39,'login','Administrative Staff (administrative_staff) logged in','2026-10-11 19:01:31',NULL),(371,NULL,39,'registry','Administrative Staff requested approval to update a deceased registry record','2026-10-11 19:20:12',NULL),(372,NULL,39,'registry','Administrative Staff requested approval to update a deceased registry record','2026-10-11 19:20:27',NULL),(373,NULL,39,'logout','Administrative Staff (administrative_staff) logged out','2026-10-11 19:20:36',NULL),(374,NULL,1,'login','Juan Dela Cruz (admin) logged in','2026-10-11 19:20:43',NULL),(375,NULL,1,'reservation','Approved reservation change request #3 (reservation #263)','2026-10-11 19:21:23',NULL),(376,NULL,1,'reservation','Approved reservation change request #4 (reservation #263)','2026-10-11 19:21:28',NULL),(377,NULL,1,'approval','Approved deceased_registry update request #2','2026-10-11 19:22:54',NULL),(378,NULL,1,'staff','Juan Dela Cruz added staff member: Daniel Rose (helper)','2026-10-11 20:12:01',NULL),(379,NULL,1,'reservation','Created new reservation for Please Po — Pick-up: Hospital — Provincial Hospital on Oct 11, 2026','2026-10-11 20:34:50',NULL),(380,NULL,1,'registry','Juan Dela Cruz created a deceased registry record','2026-10-11 21:19:29',NULL),(381,NULL,1,'registry','Juan Dela Cruz created a deceased registry record','2026-10-11 21:36:42',NULL),(382,NULL,1,'registry','Juan Dela Cruz created a deceased registry record','2026-10-11 21:54:17',NULL),(383,NULL,1,'reservation','Updated reservation #268 status to cancelled (Admin override within 30-minute lockout window)','2026-10-11 22:01:14',NULL),(384,NULL,1,'logout','Juan Dela Cruz (admin) logged out','2026-10-11 22:03:45',NULL),(385,NULL,39,'login','Administrative Staff (administrative_staff) logged in','2026-10-11 22:03:59',NULL),(386,NULL,39,'logout','Administrative Staff (administrative_staff) logged out','2026-10-11 22:04:04',NULL),(387,NULL,38,'login','Head Manager (head_manager) logged in','2026-10-11 22:04:11',NULL),(388,NULL,38,'logout','Head Manager (head_manager) logged out','2026-10-11 22:04:24',NULL),(389,NULL,1,'login','Juan Dela Cruz (admin) logged in','2026-10-11 22:04:32',NULL),(390,NULL,1,'logout','Juan Dela Cruz (admin) logged out','2026-10-11 22:04:43',NULL),(391,NULL,1,'login','Juan Dela Cruz (admin) logged in','2026-10-11 22:25:47',NULL),(392,NULL,1,'logout','Juan Dela Cruz (admin) logged out','2026-10-11 22:25:59',NULL),(393,NULL,1,'login','Juan Dela Cruz (admin) logged in','2026-10-17 21:55:25',NULL),(394,NULL,1,'login','Juan Dela Cruz (admin) logged in','2026-10-19 17:38:52',NULL),(395,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-20 14:52:23',NULL),(396,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-20 14:52:38',NULL),(397,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-20 15:04:25',NULL),(398,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-20 15:04:39',NULL),(399,NULL,1,'logout','Juan Dela Cruz (admin) logged out','2026-10-20 15:07:57',NULL),(400,NULL,39,'login','Administrative Staff (administrative_staff) logged in','2026-10-20 15:09:07',NULL),(401,NULL,39,'logout','Administrative Staff (administrative_staff) logged out','2026-10-20 15:09:23',NULL),(402,NULL,1,'login','Juan Dela Cruz (admin) logged in','2026-10-20 15:16:06',NULL),(403,NULL,1,'inventory','Juan Dela Cruz deleted inventory item: LED Memorial Candles (box)','2026-10-21 01:22:49',NULL),(404,NULL,1,'inventory','Juan Dela Cruz deleted inventory item: PA System / Speaker Set','2026-10-21 01:22:56',NULL),(405,NULL,1,'inventory','Juan Dela Cruz deleted inventory item: caryl','2026-10-21 01:23:00',NULL),(406,NULL,1,'inventory','Juan Dela Cruz deleted inventory item: jane','2026-10-21 01:23:04',NULL),(407,NULL,1,'inventory','Juan Dela Cruz deleted inventory item: light bulb','2026-10-21 01:23:08',NULL),(408,NULL,1,'inventory','Juan Dela Cruz deleted inventory item: St Gregory','2026-10-21 01:34:14',NULL),(409,NULL,1,'reservation','Created new reservation for daniel — Pick-up: Hospital — polymedic plaza (kausawagan) on Oct 21, 2026','2026-10-21 02:37:16',NULL),(410,NULL,1,'reservation','Updated reservation #277 for daniel (Admin override within 30-minute lockout window)','2026-10-21 02:49:45',NULL),(411,NULL,1,'inventory','Juan Dela Cruz added inventory item: ORDINARY','2026-10-21 03:24:40',NULL),(412,NULL,1,'inventory','Juan Dela Cruz deleted inventory item: ORDINARY','2026-10-21 03:24:57',NULL),(413,NULL,1,'inventory','Juan Dela Cruz added inventory item: ORDINARY','2026-10-21 03:25:08',NULL),(414,NULL,1,'inventory','Juan Dela Cruz deleted inventory item: ORDINARY','2026-10-21 03:29:20',NULL),(415,NULL,1,'inventory','Juan Dela Cruz added inventory item: ORDINARY','2026-10-21 03:33:22',NULL),(416,NULL,1,'inventory','Restocked 10 unit(s) of item #73 from kaikai','2026-10-21 03:33:39',NULL),(417,NULL,1,'inventory','Restocked 15 unit(s) of item #73 from kakai','2026-10-21 03:33:57',NULL),(418,NULL,1,'inventory','Juan Dela Cruz deleted inventory item: ORDINARY','2026-10-21 03:49:37',NULL),(419,NULL,1,'inventory','Juan Dela Cruz added inventory item: ORDINARY','2026-10-21 03:51:36',NULL),(420,NULL,1,'inventory','Restocked 10 unit(s) of item #74 from dali','2026-10-21 03:51:58',NULL),(421,NULL,1,'inventory','Juan Dela Cruz added inventory item: SPECIAL FLAT','2026-10-21 03:52:21',NULL),(422,NULL,1,'inventory','Juan Dela Cruz added inventory item: OMB/OGOY','2026-10-21 03:52:39',NULL),(423,NULL,1,'inventory','Juan Dela Cruz added inventory item: JUNIOR PLAIN','2026-10-21 03:53:01',NULL),(424,NULL,1,'inventory','Juan Dela Cruz added inventory item: ST. HYACINTH','2026-10-21 03:53:37',NULL),(425,NULL,1,'inventory','Juan Dela Cruz added inventory item: ST. DOROTHY','2026-10-21 03:54:12',NULL),(426,NULL,1,'inventory','Juan Dela Cruz added inventory item: ST. GREGORY','2026-10-21 03:54:37',NULL),(427,NULL,1,'inventory','Juan Dela Cruz added inventory item: ST. CLAIRE','2026-10-21 03:54:57',NULL),(428,NULL,1,'inventory','Juan Dela Cruz added inventory item: ST. BERNADETTE','2026-10-21 03:55:32',NULL),(429,NULL,1,'inventory','Juan Dela Cruz added inventory item: ST. ANNE','2026-10-21 03:55:53',NULL),(430,NULL,1,'inventory','Restocked 10 unit(s) of item #77 from kakai','2026-10-21 03:56:06',NULL),(431,NULL,1,'inventory','Restocked 10 unit(s) of item #76 from kakai','2026-10-21 03:56:22',NULL),(432,NULL,1,'inventory','Restocked 10 unit(s) of item #75 from kakai','2026-10-21 03:56:34',NULL),(433,NULL,1,'inventory','Restocked 10 unit(s) of item #83 from kakai','2026-10-21 03:56:45',NULL),(434,NULL,1,'inventory','Restocked 10 unit(s) of item #82 from kakai','2026-10-21 03:56:58',NULL),(435,NULL,1,'inventory','Restocked 10 unit(s) of item #81 from kakai','2026-10-21 03:57:08',NULL),(436,NULL,1,'inventory','Restocked 10 unit(s) of item #79 from kakai','2026-10-21 03:57:19',NULL),(437,NULL,1,'inventory','Restocked 10 unit(s) of item #80 from kakai','2026-10-21 03:57:28',NULL),(438,NULL,1,'inventory','Restocked 10 unit(s) of item #78 from kakai','2026-10-21 03:57:40',NULL),(439,NULL,1,'registry','Juan Dela Cruz created a deceased registry record','2026-10-21 04:28:17',NULL),(440,NULL,1,'schedule','Set chapel #3 status to Fully Booked','2026-10-21 04:37:51',NULL),(441,NULL,1,'schedule','Set chapel #3 status to Available','2026-10-21 04:37:54',NULL),(442,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-21 04:39:01',NULL),(443,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-21 04:39:42',NULL),(444,NULL,1,'schedule','Created new schedule for daniel — Room C on Oct 20, 2026','2026-10-21 04:49:40',NULL),(445,NULL,1,'schedule','Updated schedule #27 (status: confirmed)','2026-10-21 04:49:56',NULL),(446,NULL,1,'login','Juan Dela Cruz (admin) logged in','2026-10-21 09:01:01',NULL),(447,NULL,1,'login','Juan Dela Cruz (admin) logged in','2026-10-21 09:52:58',NULL),(448,NULL,1,'schedule','Checked in chapel usage for schedule #27','2026-10-21 09:53:29',NULL),(449,NULL,1,'schedule','Checked in chapel usage for schedule #27','2026-10-21 09:53:29',NULL),(450,NULL,1,'schedule','Marked extended status for schedule #27','2026-10-21 09:53:34',NULL),(451,NULL,1,'login','Juan Dela Cruz (admin) logged in','2026-10-22 02:39:18',NULL),(452,NULL,9,'schedule','Updated schedule #101 (status: confirmed) — Approved extension: Approved test request','2026-10-22 03:13:57',NULL),(453,NULL,9,'schedule','Updated schedule #101 (status: confirmed) — Approved extension: Approved test request','2026-10-22 03:14:12',NULL),(454,NULL,9,'schedule','Updated schedule #101 (status: confirmed) — Approved extension: Approved test request','2026-10-22 03:15:18',NULL),(455,NULL,9,'schedule','Updated schedule #101 (status: confirmed) — Approved extension: Approved test request','2026-10-22 03:25:16',NULL),(456,NULL,1,'login','Juan Dela Cruz (admin) logged in','2026-10-22 03:27:04',NULL),(457,NULL,1,'schedule','Created new schedule for To Everyone — Room A on Oct 22, 2026','2026-10-22 03:28:35',NULL),(458,NULL,1,'schedule','Set chapel #1 status to Fully Booked','2026-10-22 03:30:14',NULL),(459,NULL,1,'schedule','Set chapel #1 status to Available','2026-10-22 03:30:17',NULL),(460,NULL,9,'schedule','Updated schedule #101 (status: confirmed) — Approved extension: Approved test request','2026-10-22 03:39:09',NULL),(461,NULL,9,'schedule','Updated schedule #101 (status: confirmed) — Approved extension: Approved test request','2026-10-22 03:43:07',NULL),(462,NULL,1,'reservation','Created new reservation for adan — Pick-up: Home — igpit on Oct 22, 2026','2026-10-22 04:27:25',NULL),(463,NULL,1,'reservation','Updated reservation #278 for adan (Admin override within 30-minute lockout window)','2026-10-22 04:27:45',NULL),(464,NULL,9,'schedule','Updated schedule #101 (status: confirmed) — Approved extension: Approved test request','2026-10-22 04:47:20',NULL),(465,NULL,1,'registry','Juan Dela Cruz created a deceased registry record','2026-10-22 04:50:49',NULL),(466,NULL,1,'schedule','Created new schedule for adan — Room A on Oct 22, 2026','2026-10-22 04:51:12',NULL),(467,NULL,1,'schedule','Created new schedule for hello — Room F on Oct 26, 2026','2026-10-26 08:43:22',NULL),(468,NULL,1,'schedule','Updated schedule #30 (status: confirmed) — Admin override after the 30-minute editing window','2026-10-26 09:39:08',NULL),(469,NULL,1,'schedule','Updated schedule #30 (status: completed) — Admin override after the 30-minute editing window','2026-10-26 09:39:17',NULL),(470,NULL,1,'login','Juan Dela Cruz (admin) logged in','2026-10-26 16:37:06',NULL),(471,NULL,1,'reservation','Created new reservation for client1test — Pick-up: Home — iponan on Oct 26, 2026','2026-10-26 16:59:39',NULL),(472,NULL,1,'reservation','Marked test one tester (reservation #279) as picked up','2026-10-26 17:03:27',NULL),(473,NULL,1,'reservation','Continued reservation #279 (test one tester) to services — retrieval fee waived, registry #28 created','2026-10-26 17:11:50',NULL),(474,NULL,1,'reservation','Created new reservation for hello — Pick-up: Home — iponan on Oct 26, 2026','2026-10-26 17:18:56',NULL),(475,NULL,1,'reservation','Marked test1 daddyroy (reservation #280) as picked up','2026-10-26 17:32:23',NULL),(476,NULL,1,'reservation','Cancelled reservation #280 (test1 daddyroy) after pick-up — retrieval fee ₱ 5,000.00 billed (SOA-000014)','2026-10-26 17:32:56',NULL),(477,NULL,1,'reservation','Created new reservation for client2test — Pick-up: Home — iponan on Oct 26, 2026','2026-10-26 17:35:04',NULL),(478,NULL,1,'reservation','Marked test2 tester (reservation #281) as picked up','2026-10-26 17:35:50',NULL),(479,NULL,1,'reservation','Continued reservation #281 (test2 tester) to services — retrieval fee waived, registry #29 created','2026-10-26 17:36:04',NULL),(480,NULL,1,'reservation','Created new reservation for client1test — Pick-up: Home — iponan on Oct 26, 2026','2026-10-26 17:41:39',NULL),(481,NULL,1,'reservation','Marked test3 one tester (reservation #282) as picked up','2026-10-26 17:41:44',NULL),(482,NULL,1,'reservation','Continued reservation #282 (test3 one tester) to services — retrieval fee waived, registry #30 created','2026-10-26 17:41:51',NULL),(483,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-26 17:45:19',NULL),(484,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-26 18:00:21',NULL),(485,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-26 18:01:24',NULL),(486,NULL,1,'schedule','Updated schedule #31 — Updated from Deceased Registry','2026-10-26 18:16:26',NULL),(487,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-26 18:16:26',NULL),(488,NULL,1,'registry','Juan Dela Cruz created a deceased registry record','2026-11-02 19:32:12',NULL),(490,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-11-02 19:37:01',NULL),(491,NULL,1,'schedule','Checked in chapel usage for schedule #41','2026-11-02 19:41:35',NULL),(492,NULL,1,'schedule','Checked in chapel usage for schedule #31','2026-11-02 19:41:48',NULL),(493,NULL,1,'schedule','Checked in chapel usage for schedule #29','2026-11-02 19:42:06',NULL),(494,NULL,1,'schedule','Checked out chapel usage for schedule #29 — Ended early: 1 of 5 days used. Flagged for an Admin decision (no automatic refund).','2026-11-02 19:42:32',NULL),(495,NULL,1,'schedule','Checked out chapel usage for schedule #31 — Ended early: 1 of 4 days used. Flagged for an Admin decision (no automatic refund).','2026-11-02 19:42:34',NULL),(496,NULL,1,'schedule','Checked out chapel usage for schedule #41','2026-11-02 19:42:38',NULL),(497,NULL,1,'registry','Juan Dela Cruz deleted a deceased registry record','2026-11-02 19:44:23',NULL),(498,NULL,1,'registry','Juan Dela Cruz deleted a deceased registry record','2026-11-02 19:47:37',NULL),(499,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-11-02 19:49:39',NULL),(500,NULL,1,'settings','Updated pick-up contract settings (retrieval fee ₱ 5,000.00)','2026-10-22 21:04:01',NULL),(506,NULL,1,'login','Juan Dela Cruz (admin) logged in','2026-10-22 21:34:21',NULL),(507,NULL,1,'settings','Updated pick-up contract settings (flat fee ₱ 3,500.00 for the first 25 km, ₱ 200.00/km after, minimum ₱ 3,500.00)','2026-10-22 21:59:12',NULL),(508,NULL,1,'reservation','Created new reservation for family1 — Pick-up: Home — iponan on Oct 22, 2026','2026-10-22 22:03:39',NULL),(509,NULL,1,'reservation','Marked client1 tester (reservation #295) as picked up','2026-10-22 22:03:51',NULL),(510,NULL,1,'reservation','Cancelled reservation #295 (client1 tester) after pick-up — retrieval fee ₱ 7,100.00 billed (SOA-000034)','2026-10-22 22:04:23',NULL),(511,NULL,1,'reservation','Created new reservation for daniel — Pick-up: Home — iponan on Oct 22, 2026','2026-10-22 22:08:20',NULL),(512,NULL,1,'reservation','Marked Kate Nida Nuñez (reservation #296) as picked up','2026-10-22 22:08:29',NULL),(513,NULL,1,'reservation','Cancelled reservation #296 (Kate Nida Nuñez) after pick-up — retrieval fee ₱ 3,500.00 billed (SOA-000035)','2026-10-22 22:08:40',NULL),(514,NULL,1,'reservation','Created new reservation for adan — Pick-up: Home — Zone 1c kinasanghan on Oct 22, 2026','2026-10-22 22:09:35',NULL),(515,NULL,1,'reservation','Marked Kate Nida Nuñez (reservation #297) as picked up','2026-10-22 22:09:40',NULL),(516,NULL,1,'reservation','Cancelled reservation #297 (Kate Nida Nuñez) after pick-up — retrieval fee ₱ 3,500.00 billed (SOA-000036)','2026-10-22 22:13:04',NULL),(517,NULL,1,'billing','Recorded a Cash payment of ₱2,000.00 on SOA-000036','2026-10-22 22:32:11',NULL),(518,NULL,1,'billing','Recorded a Cash payment of ₱899.00 on SOA-000036','2026-10-22 22:32:52',NULL),(519,NULL,1,'billing','Recorded a Cash payment of ₱601.00 on SOA-000036','2026-10-22 22:33:20',NULL),(520,NULL,1,'service','Added service category Equipment for Chapel Only','2026-10-22 23:09:04',NULL),(521,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-22 23:43:20',NULL),(522,NULL,1,'reservation','Created new reservation for daniel — Pick-up: Home — Zone 1c kinasanghan on Oct 23, 2026','2026-10-23 00:09:22',NULL),(523,NULL,1,'reservation','Marked Kate Nida Nuñez (reservation #298) as picked up','2026-10-23 00:09:48',NULL),(524,NULL,1,'reservation','Cancelled reservation #298 (Kate Nida Nuñez) after pick-up — retrieval fee ₱ 3,500.00 billed (SOA-000037)','2026-10-23 00:10:07',NULL),(525,NULL,1,'login','Juan Dela Cruz (admin) logged in','2026-10-23 00:49:33',NULL),(526,NULL,1,'login','Juan Dela Cruz (admin) logged in','2026-10-23 09:17:02',NULL),(527,NULL,1,'reservation','Created new reservation for test 2 — Pick-up: Home — Balulang  on Oct 23, 2026','2026-10-23 09:28:20',NULL),(528,NULL,1,'reservation','Marked dummy test hello (reservation #317) as picked up','2026-10-23 09:29:22',NULL),(529,NULL,1,'reservation','Cancelled reservation #317 (dummy test hello) after pick-up — retrieval fee ₱ 3,500.00 billed (SOA-000038)','2026-10-23 09:29:40',NULL),(530,NULL,1,'billing','Recorded a Cash payment of ₱500.00 on SOA-000038','2026-10-23 09:30:38',NULL),(531,NULL,1,'billing','Voided a line on account #38: ilisan nako','2026-10-23 09:32:05',NULL),(532,NULL,1,'reservation','Created new reservation for please — Pick-up: Hospital — Madonna & Child Hospital on Oct 23, 2026','2026-10-23 09:34:52',NULL),(533,NULL,1,'reservation','Marked please sana final na (reservation #318) as picked up','2026-10-23 09:37:57',NULL),(534,NULL,1,'reservation','Continued reservation #318 (please sana final na) to services — retrieval fee waived, registry #52 created','2026-10-23 09:38:05',NULL),(535,NULL,1,'reservation','Created new reservation for tester5 — Pick-up: Hospital — carmen on Oct 23, 2026','2026-10-23 09:46:46',NULL),(536,NULL,1,'reservation','Marked please papasara mi maaaaaamserrrrr (reservation #319) as picked up','2026-10-23 09:47:08',NULL),(537,NULL,1,'reservation','Continued reservation #319 (please papasara mi maaaaaamserrrrr) to services — retrieval fee waived, registry #53 created','2026-10-23 09:47:13',NULL),(538,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-23 09:55:08',NULL),(539,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-23 09:55:32',NULL),(540,NULL,1,'schedule','Updated schedule #60 — Updated from Deceased Registry','2026-10-23 10:04:09',NULL),(541,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-23 10:04:09',NULL),(542,NULL,1,'reservation','Created new reservation for adan — Pick-up: Home — carmen on Oct 23, 2026','2026-10-23 10:57:31',NULL),(543,NULL,1,'reservation','Marked please help us (reservation #320) as picked up','2026-10-23 10:57:41',NULL),(544,NULL,1,'reservation','Continued reservation #320 (please help us) to services — retrieval fee waived, registry #54 created','2026-10-23 10:57:49',NULL),(545,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-23 11:00:59',NULL),(546,NULL,1,'registry','Juan Dela Cruz updated a deceased registry record','2026-10-23 11:09:34',NULL),(547,NULL,1,'schedule','Checked in chapel usage for schedule #61','2026-10-23 11:12:33',NULL),(548,NULL,1,'login','Juan Dela Cruz (admin) logged in','2026-10-23 12:06:39',NULL);
/*!40000 ALTER TABLE `activities` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `app_settings`
--

DROP TABLE IF EXISTS `app_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `app_settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `app_settings`
--

LOCK TABLES `app_settings` WRITE;
/*!40000 ALTER TABLE `app_settings` DISABLE KEYS */;
INSERT INTO `app_settings` VALUES ('ai_assistant_api_key','AQ.Ab8RN6Lrz8VJsJHRzBa8gLTCF-27GwzhsuMFwubgrr49RTdW2A',1,'2026-10-23 00:24:21'),('ai_assistant_enabled','0',1,'2026-10-23 09:17:32'),('ai_assistant_roles','',1,'2026-10-23 09:17:32'),('billing_due_notices_date','2026-10-23',NULL,'2026-10-23 02:19:39'),('chapel_demo_room_backup','{\"chapel_id\":7,\"manual_override\":null,\"note\":null}',1,'2026-10-23 02:13:24'),('chapel_grace_minutes','0',1,'2026-10-22 21:04:01'),('pickup_contract_terms','PICK-UP AND RETRIEVAL AGREEMENT\r\n\r\n1. San Guillermo Funeral Services  will retrieve the remains of the deceased from the location stated in this contract.\r\n\r\n2. RETRIEVAL FEE. A retrieval fee of {fee} covers the vehicle, personnel and handling required for the pick-up.\r\n\r\n3. IF SERVICES ARE CANCELLED after the remains have been picked up, the informant agrees to pay the retrieval fee only. No other charges apply.\r\n\r\n4. IF SERVICES ARE CONTINUED with the Company, the retrieval fee is waived (PHP 0.00) and all charges are billed under the selected service package.\r\n\r\n5. If the reservation is cancelled before the pick-up takes place, no fee is charged.\r\n\r\n6. The informant confirms that they are authorized to arrange the retrieval of the deceased and that the information given is true and correct.',1,'2026-10-22 21:04:01'),('pickup_included_km','25.00',1,'2026-10-22 21:59:12'),('pickup_min_charge','3500.00',1,'2026-10-22 21:59:12'),('pickup_rate_per_km','200.00',1,'2026-10-22 21:59:12'),('pickup_retrieval_fee','3500.00',1,'2026-10-22 21:59:12'),('pickup_retrieval_fee_amount','3500.00',1,'2026-10-22 21:59:12'),('pickup_round_trip_default','0',1,'2026-10-22 21:59:12');
/*!40000 ALTER TABLE `app_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `billing_audit_log`
--

DROP TABLE IF EXISTS `billing_audit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `billing_audit_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `billing_transaction_id` int(11) NOT NULL,
  `item_id` int(11) DEFAULT NULL,
  `payment_id` int(11) DEFAULT NULL,
  `action` varchar(40) NOT NULL,
  `old_values` text DEFAULT NULL,
  `new_values` text DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_billing_audit_account` (`billing_transaction_id`,`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=100 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `billing_audit_log`
--

LOCK TABLES `billing_audit_log` WRITE;
/*!40000 ALTER TABLE `billing_audit_log` DISABLE KEYS */;
INSERT INTO `billing_audit_log` VALUES (54,31,NULL,NULL,'account_created',NULL,'{\"account_no\":\"SG-2026-R00033\"}',NULL,1,'2026-11-02 19:32:12'),(55,31,46,NULL,'item_added',NULL,'{\"description\":\"Chapel Room A \\u2014 2 \\u00d7 24h discounted\",\"quantity\":2,\"unit_price\":1500,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":0,\"status\":\"active\",\"source\":\"registry\",\"itemType\":\"chapel_days\"}',NULL,1,'2026-11-02 19:32:12'),(56,31,47,NULL,'item_added',NULL,'{\"description\":\"Chapel Room D \\u2014 2 \\u00d7 24h excess, regular rate (Nov 2 7:30 PM \\u2192 Nov 4 7:30 PM)\",\"quantity\":2,\"unit_price\":7000,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":0,\"status\":\"active\",\"source\":\"registry\",\"itemType\":\"chapel_excess\"}',NULL,1,'2026-11-02 19:37:01'),(57,31,46,NULL,'item_voided','{\"status\":\"active\",\"amount\":\"3000.00\"}','{\"status\":\"voided\"}','No longer part of the registry record',1,'2026-11-02 19:37:01'),(58,32,NULL,NULL,'account_created',NULL,'{\"account_no\":\"SG-2026-00278\"}',NULL,1,'2026-11-02 19:42:32'),(59,32,NULL,NULL,'flagged_for_review',NULL,NULL,'Ended early: 1 of 5 booked 24h blocks used (schedule #29). No automatic refund — decide manually.',1,'2026-11-02 19:42:32'),(60,33,NULL,NULL,'account_created',NULL,'{\"account_no\":\"SG-2026-00281\"}',NULL,1,'2026-11-02 19:42:34'),(61,33,NULL,NULL,'flagged_for_review',NULL,NULL,'Ended early: 1 of 4 booked 24h blocks used (schedule #31). No automatic refund — decide manually.',1,'2026-11-02 19:42:34'),(62,31,47,NULL,'item_voided','{\"status\":\"active\",\"amount\":\"14000.00\"}','{\"status\":\"voided\"}','Registry record deleted',1,'2026-11-02 19:44:23'),(63,33,48,NULL,'item_added',NULL,'{\"description\":\"Service package: SPECIAL FLAT\",\"quantity\":1,\"unit_price\":25000,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":0,\"status\":\"active\",\"source\":\"registry\",\"itemType\":\"service_package\"}',NULL,1,'2026-11-02 19:49:39'),(64,33,49,NULL,'item_added',NULL,'{\"description\":\"Chapel Room C \\u2014 4 \\u00d7 24h discounted (Oct 28 9:00 AM \\u2192 Nov 1 9:00 AM)\",\"quantity\":4,\"unit_price\":1000,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":0,\"status\":\"active\",\"source\":\"registry\",\"itemType\":\"chapel_days\"}',NULL,1,'2026-11-02 19:49:39'),(65,34,NULL,NULL,'account_created',NULL,'{\"account_no\":\"SG-2026-00295\"}',NULL,1,'2026-10-22 22:03:39'),(66,34,50,NULL,'item_added',NULL,'{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":7100,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\",\"source\":\"pickup\",\"itemType\":\"retrieval_fee\"}',NULL,1,'2026-10-22 22:03:39'),(67,34,50,NULL,'item_updated','{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":\"7100.00\",\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\"}','{\"description\":\"Retrieval fee \\u2014 cancelled after pick-up\",\"quantity\":1,\"unit_price\":7100,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":0,\"status\":\"active\"}',NULL,1,'2026-10-22 22:04:23'),(68,35,NULL,NULL,'account_created',NULL,'{\"account_no\":\"SG-2026-00296\"}',NULL,1,'2026-10-22 22:08:20'),(69,35,51,NULL,'item_added',NULL,'{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":3500,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\",\"source\":\"pickup\",\"itemType\":\"retrieval_fee\"}',NULL,1,'2026-10-22 22:08:20'),(70,35,51,NULL,'item_updated','{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":\"3500.00\",\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\"}','{\"description\":\"Retrieval fee \\u2014 cancelled after pick-up\",\"quantity\":1,\"unit_price\":3500,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":0,\"status\":\"active\"}',NULL,1,'2026-10-22 22:08:40'),(71,36,NULL,NULL,'account_created',NULL,'{\"account_no\":\"SG-2026-00297\"}',NULL,1,'2026-10-22 22:09:35'),(72,36,52,NULL,'item_added',NULL,'{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":3500,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\",\"source\":\"pickup\",\"itemType\":\"retrieval_fee\"}',NULL,1,'2026-10-22 22:09:35'),(74,36,52,NULL,'item_updated','{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":\"3500.00\",\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\"}','{\"description\":\"Retrieval fee \\u2014 cancelled after pick-up\",\"quantity\":1,\"unit_price\":3500,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":0,\"status\":\"active\"}',NULL,1,'2026-10-22 22:13:04'),(75,36,NULL,21,'payment_added',NULL,'{\"amount\":2000,\"method\":\"Cash\",\"reference_no\":null,\"or_number\":null}',NULL,1,'2026-10-22 22:32:11'),(76,36,NULL,22,'payment_added',NULL,'{\"amount\":899,\"method\":\"Cash\",\"reference_no\":null,\"or_number\":null}',NULL,1,'2026-10-22 22:32:52'),(77,36,NULL,23,'payment_added',NULL,'{\"amount\":601,\"method\":\"Cash\",\"reference_no\":null,\"or_number\":null}',NULL,1,'2026-10-22 22:33:20'),(78,37,NULL,NULL,'account_created',NULL,'{\"account_no\":\"SG-2026-00298\"}',NULL,1,'2026-10-23 00:09:22'),(79,37,53,NULL,'item_added',NULL,'{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":3500,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\",\"source\":\"pickup\",\"itemType\":\"retrieval_fee\"}',NULL,1,'2026-10-23 00:09:22'),(80,37,53,NULL,'item_updated','{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":\"3500.00\",\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\"}','{\"description\":\"Retrieval fee \\u2014 cancelled after pick-up\",\"quantity\":1,\"unit_price\":3500,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":0,\"status\":\"active\"}',NULL,1,'2026-10-23 00:10:07'),(81,38,NULL,NULL,'account_created',NULL,'{\"account_no\":\"SG-2026-00317\"}',NULL,1,'2026-10-23 09:28:20'),(82,38,54,NULL,'item_added',NULL,'{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":3500,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\",\"source\":\"pickup\",\"itemType\":\"retrieval_fee\"}',NULL,1,'2026-10-23 09:28:20'),(83,38,54,NULL,'item_updated','{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":\"3500.00\",\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\"}','{\"description\":\"Retrieval fee \\u2014 cancelled after pick-up\",\"quantity\":1,\"unit_price\":3500,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":0,\"status\":\"active\"}',NULL,1,'2026-10-23 09:29:40'),(84,38,NULL,24,'payment_added',NULL,'{\"amount\":500,\"method\":\"Cash\",\"reference_no\":null,\"or_number\":null}',NULL,1,'2026-10-23 09:30:38'),(85,38,54,NULL,'item_voided','{\"status\":\"active\",\"amount\":\"3500.00\"}','{\"status\":\"voided\"}','ilisan nako',1,'2026-10-23 09:32:05'),(86,39,NULL,NULL,'account_created',NULL,'{\"account_no\":\"SG-2026-00318\"}',NULL,1,'2026-10-23 09:34:52'),(87,39,55,NULL,'item_added',NULL,'{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":8500,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\",\"source\":\"pickup\",\"itemType\":\"retrieval_fee\"}',NULL,1,'2026-10-23 09:34:52'),(88,39,55,NULL,'item_updated','{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":\"8500.00\",\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\"}','{\"description\":\"Retrieval fee\",\"quantity\":1,\"unit_price\":8500,\"is_waived\":1,\"waived_reason\":\"Waived \\u2013 continued with services\",\"is_pending\":0,\"status\":\"active\"}',NULL,1,'2026-10-23 09:38:05'),(89,40,NULL,NULL,'account_created',NULL,'{\"account_no\":\"SG-2026-00319\"}',NULL,1,'2026-10-23 09:46:46'),(90,40,56,NULL,'item_added',NULL,'{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":8500,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\",\"source\":\"pickup\",\"itemType\":\"retrieval_fee\"}',NULL,1,'2026-10-23 09:46:46'),(91,40,56,NULL,'item_updated','{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":\"8500.00\",\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\"}','{\"description\":\"Retrieval fee\",\"quantity\":1,\"unit_price\":8500,\"is_waived\":1,\"waived_reason\":\"Waived \\u2013 continued with services\",\"is_pending\":0,\"status\":\"active\"}',NULL,1,'2026-10-23 09:47:13'),(92,40,57,NULL,'item_added',NULL,'{\"description\":\"Service package: OMB\\/OGOY\",\"quantity\":1,\"unit_price\":35000,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":0,\"status\":\"active\",\"source\":\"registry\",\"itemType\":\"service_package\"}',NULL,1,'2026-10-23 09:55:08'),(93,40,58,NULL,'item_added',NULL,'{\"description\":\"Chapel Room D \\u2014 1 \\u00d7 24h excess, regular rate (Oct 24 12:00 AM \\u2192 Oct 25 12:00 AM)\",\"quantity\":1,\"unit_price\":7000,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":0,\"status\":\"active\",\"source\":\"registry\",\"itemType\":\"chapel_excess\"}',NULL,1,'2026-10-23 09:55:08'),(94,40,58,NULL,'item_updated','{\"description\":\"Chapel Room D \\u2014 1 \\u00d7 24h excess, regular rate (Oct 24 12:00 AM \\u2192 Oct 25 12:00 AM)\",\"quantity\":1,\"unit_price\":\"7000.00\",\"is_waived\":0,\"waived_reason\":null,\"is_pending\":0,\"status\":\"active\"}','{\"description\":\"Chapel Room D \\u2014 3 \\u00d7 24h excess, regular rate (Oct 24 12:00 AM \\u2192 Oct 27 12:00 AM)\",\"quantity\":3,\"unit_price\":7000,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":0,\"status\":\"active\"}',NULL,1,'2026-10-23 10:04:09'),(95,41,NULL,NULL,'account_created',NULL,'{\"account_no\":\"SG-2026-00320\"}',NULL,1,'2026-10-23 10:57:31'),(96,41,59,NULL,'item_added',NULL,'{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":8500,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\",\"source\":\"pickup\",\"itemType\":\"retrieval_fee\"}',NULL,1,'2026-10-23 10:57:31'),(97,41,59,NULL,'item_updated','{\"description\":\"Retrieval fee (pending \\u2014 charged only if cancelled after pick-up)\",\"quantity\":1,\"unit_price\":\"8500.00\",\"is_waived\":0,\"waived_reason\":null,\"is_pending\":1,\"status\":\"active\"}','{\"description\":\"Retrieval fee\",\"quantity\":1,\"unit_price\":8500,\"is_waived\":1,\"waived_reason\":\"Waived \\u2013 continued with services\",\"is_pending\":0,\"status\":\"active\"}',NULL,1,'2026-10-23 10:57:49'),(98,41,60,NULL,'item_added',NULL,'{\"description\":\"Service package: OMB\\/OGOY\",\"quantity\":1,\"unit_price\":35000,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":0,\"status\":\"active\",\"source\":\"registry\",\"itemType\":\"service_package\"}',NULL,1,'2026-10-23 11:00:59'),(99,41,61,NULL,'item_added',NULL,'{\"description\":\"Chapel Room A \\u2014 3 \\u00d7 24h discounted (Oct 23 12:00 PM \\u2192 Oct 26 12:00 PM)\",\"quantity\":3,\"unit_price\":1500,\"is_waived\":0,\"waived_reason\":null,\"is_pending\":0,\"status\":\"active\",\"source\":\"registry\",\"itemType\":\"chapel_days\"}',NULL,1,'2026-10-23 11:00:59');
/*!40000 ALTER TABLE `billing_audit_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `billing_payment_signatures`
--

DROP TABLE IF EXISTS `billing_payment_signatures`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `billing_payment_signatures` (
  `billing_payment_id` int(11) NOT NULL,
  `customer_signature_data` mediumtext DEFAULT NULL,
  `customer_signer_name` varchar(150) DEFAULT NULL,
  `customer_signed_at` datetime DEFAULT NULL,
  `authorized_signature_data` mediumtext DEFAULT NULL,
  `authorized_signer_name` varchar(150) DEFAULT NULL,
  `authorized_staff_id` int(11) DEFAULT NULL,
  `authorized_signed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`billing_payment_id`),
  CONSTRAINT `fk_billing_payment_signature_payment` FOREIGN KEY (`billing_payment_id`) REFERENCES `billing_payments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `billing_payment_signatures`
--

LOCK TABLES `billing_payment_signatures` WRITE;
/*!40000 ALTER TABLE `billing_payment_signatures` DISABLE KEYS */;
INSERT INTO `billing_payment_signatures` VALUES (15,'data:image/png;base64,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','Manding','2026-10-11 13:35:45','data:image/png;base64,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','Juan Dela Cruz',1,'2026-10-11 13:36:03','2026-10-11 13:35:45','2026-10-11 13:36:03'),(24,'data:image/png;base64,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','test 2','2026-10-23 09:30:53','data:image/png;base64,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gfUJtGufQNguee0SIECAAAECBAgQIECgzQICYVsmQKMECBAgQIAAAQIECBBov4BA2P450IOyCxgfAQIECBAgQIAAgYIKCIQFnRjdIkCgMwX0mgABAgQIECDQSQICYSfNlr4SIECAQJEE9IUAAQIECHS8gEDY8VNoAAQIECBAgEDzBbRAgACBcgoIhOWcV6MiQIAAAQIECBAYq4DzCFRIQCCs0GQbKgECBAgQIECAAAEC/QWq/ksgrPr/AoyfAAECBAgQIECAAIHKClQsEFZ2ng2cAAECBAgQIECAAAECgwQEwkEkNpRGwEAIECBAgAABAgQIEFivgEC4Xh47CRDoFAH9JECAAAECBAgQGL2AQDh6M2cQIECAQHsFtE6AAAECBAg0SEAgbBCkaggQIECAAIFmCKiTAAECBJopIBA2U1fdBAgQIECAAAECIxdwJAECLRcQCFtOrkECBAgQIECAAAECBAgUQ0AgLMY86AUBAgQIECBAgAABAgRaLtCiQNjycWmQAAECBAgQIECAAAECBDYgIBBuAMjuMQg4hQABAgQIECBAgACBjhAQCDtimnSSQHEF9IwAAQIECBAgQKBzBQTCzp07PSdAgECrBbRHgAABAgQIlExAICzZhBoOAQIECBBojIBaCBAgQKAKAgJhFWbZGAkQIECAAAEC6xOwjwCBygoIhJWdegMnQIAAAQIECBCoooAxE6gXEAjrNZQJECBAgAABAgQIECBQHoENjkQg3CCRAwgQIECAAAECBAgQIFBOAYGwTPNqLAQIECBAgAABAgQIEBiFgEA4CiyHEiiSgL4QIECAAAECBAgQGK+AQDheQecTIECg+QJaIECAAAECBAg0RUAgbAqrSgkQIECAwFgFnEeAAAECBFonIBC2zlpLBAgQIECAAIH+An4RIECgzQICYZsnQPMECBAgQIAAAQLVEDBKAkUU+P8AAAD//47XG/0AAAAGSURBVAMAs1H+icqAOSoAAAAASUVORK5CYII=','Juan Dela Cruz',1,'2026-10-23 09:30:59','2026-10-23 09:30:53','2026-10-23 09:30:59');
/*!40000 ALTER TABLE `billing_payment_signatures` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `billing_payments`
--

DROP TABLE IF EXISTS `billing_payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `billing_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `billing_transaction_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_method` varchar(30) NOT NULL DEFAULT 'Cash',
  `reference_number` varchar(100) DEFAULT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `paid_at` datetime NOT NULL DEFAULT current_timestamp(),
  `or_number` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bp_transaction` (`billing_transaction_id`)
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `billing_payments`
--

LOCK TABLES `billing_payments` WRITE;
/*!40000 ALTER TABLE `billing_payments` DISABLE KEYS */;
INSERT INTO `billing_payments` VALUES (2,1,32700.00,'Cash','978967856',1,NULL,'2026-07-28 14:58:57',NULL),(3,2,25000.00,'Cash','79641126578',1,'Initial payment at SOA creation','2026-09-01 13:46:31',NULL),(4,3,10000.00,'Downpayment','059753852156',1,'Initial payment at SOA creation','2026-09-01 15:12:25',NULL),(5,3,5000.00,'Cash','753852951',1,NULL,'2026-09-01 15:13:05',NULL),(6,4,10000.00,'Downpayment','059753852156',1,'Initial payment at SOA creation','2026-09-01 15:13:06',NULL),(7,2,3000.00,'Cash','951753852456',1,NULL,'2026-09-21 21:55:52',NULL),(8,5,3000.00,'Cash',NULL,39,NULL,'2026-09-22 20:26:54',NULL),(9,6,15000.00,'Cash',NULL,39,NULL,'2026-09-22 21:39:18',NULL),(10,5,22000.00,'Cash',NULL,39,NULL,'2026-09-28 17:20:55',NULL),(11,3,9500.00,'Cash',NULL,1,NULL,'2026-09-29 10:16:41',NULL),(12,10,50000.00,'Cash',NULL,1,NULL,'2026-09-29 13:28:12',NULL),(13,10,1000.00,'Cash',NULL,1,NULL,'2026-09-29 13:28:42',NULL),(14,10,49000.00,'Cash',NULL,1,NULL,'2026-09-29 13:29:56',NULL),(15,13,50000.00,'Cash',NULL,1,NULL,'2026-10-10 20:54:10',NULL),(16,12,30000.00,'Installment',NULL,1,NULL,'2026-10-11 13:23:08',NULL),(21,36,2000.00,'Cash',NULL,1,NULL,'2026-10-22 22:32:11',NULL),(22,36,899.00,'Cash',NULL,1,NULL,'2026-10-22 22:32:52',NULL),(23,36,601.00,'Cash',NULL,1,NULL,'2026-10-22 22:33:20',NULL),(24,38,500.00,'Cash',NULL,1,NULL,'2026-10-23 09:30:38',NULL);
/*!40000 ALTER TABLE `billing_payments` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_billing_payment_after_insert` AFTER INSERT ON `billing_payments` FOR EACH ROW BEGIN
  UPDATE `billing_transactions`
    SET `amount_paid` = (SELECT COALESCE(SUM(`amount`), 0) FROM `billing_payments` WHERE `billing_transaction_id` = NEW.billing_transaction_id)
    WHERE `id` = NEW.billing_transaction_id;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_billing_payment_after_update` AFTER UPDATE ON `billing_payments` FOR EACH ROW BEGIN
  UPDATE `billing_transactions`
    SET `amount_paid` = (SELECT COALESCE(SUM(`amount`), 0) FROM `billing_payments` WHERE `billing_transaction_id` = NEW.billing_transaction_id)
    WHERE `id` = NEW.billing_transaction_id;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_billing_payment_after_delete` AFTER DELETE ON `billing_payments` FOR EACH ROW BEGIN
  UPDATE `billing_transactions`
    SET `amount_paid` = (SELECT COALESCE(SUM(`amount`), 0) FROM `billing_payments` WHERE `billing_transaction_id` = OLD.billing_transaction_id)
    WHERE `id` = OLD.billing_transaction_id;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `billing_transaction_items`
--

DROP TABLE IF EXISTS `billing_transaction_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `billing_transaction_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `billing_transaction_id` int(11) NOT NULL,
  `inventory_item_id` int(11) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `unit_price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `subtotal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime DEFAULT current_timestamp(),
  `source` enum('pickup','registry','schedule','manual','holding') DEFAULT NULL,
  `source_ref_id` int(11) DEFAULT NULL,
  `item_type` enum('retrieval_fee','service_package','chapel_days','chapel_excess','chapel_extension','equipment','custom_item','discount','adjustment','holding_room') DEFAULT NULL,
  `line_key` varchar(64) NOT NULL DEFAULT '',
  `is_waived` tinyint(1) NOT NULL DEFAULT 0,
  `waived_reason` varchar(255) DEFAULT NULL,
  `is_pending` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('active','voided') NOT NULL DEFAULT 'active',
  `void_reason` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_billing_item_source` (`billing_transaction_id`,`source`,`source_ref_id`,`item_type`,`line_key`),
  KEY `fk_item_billing` (`billing_transaction_id`),
  KEY `fk_item_inventory` (`inventory_item_id`),
  CONSTRAINT `fk_item_billing` FOREIGN KEY (`billing_transaction_id`) REFERENCES `billing_transactions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_item_inventory` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=62 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `billing_transaction_items`
--

LOCK TABLES `billing_transaction_items` WRITE;
/*!40000 ALTER TABLE `billing_transaction_items` DISABLE KEYS */;
INSERT INTO `billing_transaction_items` VALUES (1,1,NULL,'Metal Casket',1,25000.00,25000.00,'2026-07-28 14:58:57',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(2,1,NULL,'Chapel Viewing (3 Days)',1,7000.00,7000.00,'2026-07-28 14:58:57',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(3,1,NULL,NULL,1,700.00,700.00,'2026-07-28 14:58:57',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(4,2,NULL,'Service Package: Cremation Package',1,35000.00,35000.00,'2026-09-01 13:46:31',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(5,3,NULL,'Service Package: Basic Funeral Package',1,25000.00,25000.00,'2026-09-01 15:12:25',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(6,3,NULL,'tribute',1,500.00,500.00,'2026-09-01 15:12:25',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(7,4,NULL,'Service Package: Basic Funeral Package',1,25000.00,25000.00,'2026-09-01 15:13:06',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(8,4,NULL,'tribute',1,500.00,500.00,'2026-09-01 15:13:06',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(9,5,NULL,'Service Package: Basic Funeral Package',1,25000.00,25000.00,'2026-09-21 22:54:28',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(10,6,NULL,'Service Package: Standard Funeral Package',1,45000.00,45000.00,'2026-09-22 21:23:28',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(11,6,NULL,'Metal Casket',1,25000.00,25000.00,'2026-09-22 21:23:28',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(12,6,NULL,'Chapel Viewing (3 Days)',1,7000.00,7000.00,'2026-09-22 21:23:28',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(13,6,NULL,NULL,1,0.00,0.00,'2026-09-22 21:23:28',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(14,6,NULL,NULL,1,0.00,0.00,'2026-09-22 21:27:32',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(15,10,NULL,'Service Package: Premium Funeral Package',1,75000.00,75000.00,'2026-09-29 13:27:14',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(16,10,NULL,'Metal Casket',1,25000.00,25000.00,'2026-09-29 13:27:14',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(17,12,NULL,'Service Package: golden',1,60000.00,60000.00,'2026-09-30 10:35:19',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(18,12,58,NULL,10,0.00,0.00,'2026-09-30 10:35:19',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(19,13,NULL,'Service Package: premium so much',1,35000.00,35000.00,'2026-10-10 20:53:01',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(20,13,NULL,'Room / Chapel: Room D',1,21000.00,21000.00,'2026-10-10 20:53:01',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(21,14,NULL,'Retrieval Fee',1,5000.00,5000.00,'2026-10-26 17:32:56',NULL,NULL,NULL,'',0,NULL,0,'active',NULL,NULL,NULL),(46,31,NULL,'Chapel Room A — 2 × 24h discounted',2,1500.00,0.00,'2026-11-02 19:32:12','registry',33,'chapel_days','',0,NULL,0,'voided','No longer part of the registry record',1,'2026-11-02 19:37:01'),(47,31,NULL,'Chapel Room D — 2 × 24h excess, regular rate (Nov 2 7:30 PM → Nov 4 7:30 PM)',2,7000.00,0.00,'2026-11-02 19:37:01','registry',33,'chapel_excess','',0,NULL,0,'voided','Registry record deleted',1,'2026-11-02 19:44:23'),(48,33,NULL,'Service package: SPECIAL FLAT',1,25000.00,25000.00,'2026-11-02 19:49:39','registry',29,'service_package','',0,NULL,0,'active',NULL,1,NULL),(49,33,NULL,'Chapel Room C — 4 × 24h discounted (Oct 28 9:00 AM → Nov 1 9:00 AM)',4,1000.00,4000.00,'2026-11-02 19:49:39','registry',29,'chapel_days','',0,NULL,0,'active',NULL,1,NULL),(50,34,NULL,'Retrieval fee — cancelled after pick-up',1,7100.00,7100.00,'2026-10-22 22:03:39','pickup',11,'retrieval_fee','',0,NULL,0,'active',NULL,1,'2026-10-22 22:04:23'),(51,35,NULL,'Retrieval fee — cancelled after pick-up',1,3500.00,3500.00,'2026-10-22 22:08:20','pickup',12,'retrieval_fee','',0,NULL,0,'active',NULL,1,'2026-10-22 22:08:40'),(52,36,NULL,'Retrieval fee — cancelled after pick-up',1,3500.00,3500.00,'2026-10-22 22:09:35','pickup',13,'retrieval_fee','',0,NULL,0,'active',NULL,1,'2026-10-22 22:13:04'),(53,37,NULL,'Retrieval fee — cancelled after pick-up',1,3500.00,3500.00,'2026-10-23 00:09:22','pickup',14,'retrieval_fee','',0,NULL,0,'active',NULL,1,'2026-10-23 00:10:07'),(54,38,NULL,'Retrieval fee — cancelled after pick-up',1,3500.00,0.00,'2026-10-23 09:28:20','pickup',15,'retrieval_fee','',0,NULL,0,'voided','ilisan nako',1,'2026-10-23 09:32:05'),(55,39,NULL,'Retrieval fee',1,8500.00,0.00,'2026-10-23 09:34:52','pickup',16,'retrieval_fee','',1,'Waived – continued with services',0,'active',NULL,1,'2026-10-23 09:38:05'),(56,40,NULL,'Retrieval fee',1,8500.00,0.00,'2026-10-23 09:46:46','pickup',17,'retrieval_fee','',1,'Waived – continued with services',0,'active',NULL,1,'2026-10-23 09:47:13'),(57,40,NULL,'Service package: OMB/OGOY',1,35000.00,35000.00,'2026-10-23 09:55:08','registry',53,'service_package','',0,NULL,0,'active',NULL,1,NULL),(58,40,NULL,'Chapel Room D — 3 × 24h excess, regular rate (Oct 24 12:00 AM → Oct 27 12:00 AM)',3,7000.00,21000.00,'2026-10-23 09:55:08','registry',53,'chapel_excess','',0,NULL,0,'active',NULL,1,'2026-10-23 10:04:09'),(59,41,NULL,'Retrieval fee',1,8500.00,0.00,'2026-10-23 10:57:31','pickup',18,'retrieval_fee','',1,'Waived – continued with services',0,'active',NULL,1,'2026-10-23 10:57:49'),(60,41,NULL,'Service package: OMB/OGOY',1,35000.00,35000.00,'2026-10-23 11:00:59','registry',54,'service_package','',0,NULL,0,'active',NULL,1,NULL),(61,41,NULL,'Chapel Room A — 3 × 24h discounted (Oct 23 12:00 PM → Oct 26 12:00 PM)',3,1500.00,4500.00,'2026-10-23 11:00:59','registry',54,'chapel_days','',0,NULL,0,'active',NULL,1,NULL);
/*!40000 ALTER TABLE `billing_transaction_items` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_item_before_insert BEFORE INSERT ON billing_transaction_items FOR EACH ROW BEGIN
            /* counted-subtotal */
            IF NEW.inventory_item_id IS NOT NULL AND NEW.unit_price = 0 THEN
                SET NEW.unit_price = (SELECT unit_price FROM inventory_items WHERE id = NEW.inventory_item_id);
            END IF;
            SET NEW.subtotal = CASE WHEN NEW.status = 'active' AND NEW.is_waived = 0 AND NEW.is_pending = 0
                                    THEN NEW.quantity * NEW.unit_price ELSE 0 END;
        END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_item_after_insert AFTER INSERT ON billing_transaction_items FOR EACH ROW
BEGIN
  IF NEW.inventory_item_id IS NOT NULL THEN
    UPDATE `inventory_items`
      SET `quantity` = `quantity` - NEW.quantity
      WHERE `id` = NEW.inventory_item_id;

    INSERT INTO `inventory_log` (`inventory_id`, `action`, `quantity_change`, `staff_id`, `notes`, `reference_type`, `reference_id`, `created_at`)
      VALUES (
        NEW.inventory_item_id,
        'order',
        -NEW.quantity,
        (SELECT `processed_by` FROM `billing_transactions` WHERE `id` = NEW.billing_transaction_id),
        CONCAT('Auto-deducted for Billing Transaction #', NEW.billing_transaction_id),
        'billing_transaction',
        NEW.billing_transaction_id,
        NOW()
      );
  END IF;

  UPDATE `billing_transactions`
    SET `total_amount` = (
      SELECT COALESCE(SUM(`subtotal`), 0)
      FROM `billing_transaction_items`
      WHERE `billing_transaction_id` = NEW.billing_transaction_id
    )
    WHERE `id` = NEW.billing_transaction_id;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_item_before_update BEFORE UPDATE ON billing_transaction_items FOR EACH ROW BEGIN
            /* counted-subtotal */
            SET NEW.subtotal = CASE WHEN NEW.status = 'active' AND NEW.is_waived = 0 AND NEW.is_pending = 0
                                    THEN NEW.quantity * NEW.unit_price ELSE 0 END;
        END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_item_after_update AFTER UPDATE ON billing_transaction_items FOR EACH ROW
BEGIN
  IF OLD.inventory_item_id IS NOT NULL AND NEW.inventory_item_id = OLD.inventory_item_id THEN
    UPDATE `inventory_items`
      SET `quantity` = `quantity` + (OLD.quantity - NEW.quantity)
      WHERE `id` = NEW.inventory_item_id;

    INSERT INTO `inventory_log` (`inventory_id`, `action`, `quantity_change`, `staff_id`, `notes`, `reference_type`, `reference_id`, `created_at`)
      VALUES (
        NEW.inventory_item_id,
        'adjustment',
        (OLD.quantity - NEW.quantity),
        (SELECT `processed_by` FROM `billing_transactions` WHERE `id` = NEW.billing_transaction_id),
        CONCAT('Quantity adjusted on Billing Transaction #', NEW.billing_transaction_id),
        'billing_transaction',
        NEW.billing_transaction_id,
        NOW()
      );
  END IF;

  UPDATE `billing_transactions`
    SET `total_amount` = (
      SELECT COALESCE(SUM(`subtotal`), 0)
      FROM `billing_transaction_items`
      WHERE `billing_transaction_id` = NEW.billing_transaction_id
    )
    WHERE `id` = NEW.billing_transaction_id;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_item_after_delete AFTER DELETE ON billing_transaction_items FOR EACH ROW
BEGIN
  IF OLD.inventory_item_id IS NOT NULL THEN
    UPDATE `inventory_items`
      SET `quantity` = `quantity` + OLD.quantity
      WHERE `id` = OLD.inventory_item_id;

    INSERT INTO `inventory_log` (`inventory_id`, `action`, `quantity_change`, `staff_id`, `notes`, `reference_type`, `reference_id`, `created_at`)
      VALUES (
        OLD.inventory_item_id,
        'adjustment',
        OLD.quantity,
        NULL,
        CONCAT('Stock restored — line item removed from Billing Transaction #', OLD.billing_transaction_id),
        'billing_transaction',
        OLD.billing_transaction_id,
        NOW()
      );
  END IF;

  UPDATE `billing_transactions`
    SET `total_amount` = (
      SELECT COALESCE(SUM(`subtotal`), 0)
      FROM `billing_transaction_items`
      WHERE `billing_transaction_id` = OLD.billing_transaction_id
    )
    WHERE `id` = OLD.billing_transaction_id;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `billing_transactions`
--

DROP TABLE IF EXISTS `billing_transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `billing_transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reservation_id` int(11) DEFAULT NULL,
  `payor_name` varchar(255) NOT NULL,
  `payor_tin` varchar(20) DEFAULT NULL,
  `total_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `discount_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `discount_reason` varchar(255) DEFAULT NULL,
  `amount_paid` decimal(10,2) NOT NULL DEFAULT 0.00,
  `balance` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_method` varchar(30) NOT NULL DEFAULT 'Cash',
  `payment_status` enum('Pending','Partial','Paid') NOT NULL DEFAULT 'Pending',
  `reference_number` varchar(100) DEFAULT NULL,
  `processed_by` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `account_no` varchar(30) DEFAULT NULL,
  `deceased_registry_id` int(11) DEFAULT NULL,
  `account_status` enum('open','partially_paid','paid','cancelled','void') NOT NULL DEFAULT 'open',
  `needs_review` tinyint(1) NOT NULL DEFAULT 0,
  `review_reason` varchar(255) DEFAULT NULL,
  `due_date` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_billing_account_no` (`account_no`),
  UNIQUE KEY `uq_billing_reservation` (`reservation_id`),
  KEY `fk_billing_reservation` (`reservation_id`),
  KEY `fk_billing_processed_by` (`processed_by`),
  CONSTRAINT `fk_billing_processed_by` FOREIGN KEY (`processed_by`) REFERENCES `staff` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_billing_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=42 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `billing_transactions`
--

LOCK TABLES `billing_transactions` WRITE;
/*!40000 ALTER TABLE `billing_transactions` DISABLE KEYS */;
INSERT INTO `billing_transactions` VALUES (1,NULL,'lemchi','91725251282',32700.00,0.00,NULL,32700.00,0.00,'Cash','Paid','978967856',1,NULL,'2026-07-28 14:58:57','2026-07-28 14:58:57',NULL,NULL,'open',0,NULL,NULL),(2,NULL,'Marites','7845165185',35000.00,1000.00,'Senior',28000.00,6000.00,'Cash','Partial','79641126578',1,'','2026-09-01 13:46:31','2026-09-21 21:55:52',NULL,NULL,'open',0,NULL,NULL),(3,NULL,'Junjun','752315985245',25500.00,1000.00,'Senior',24500.00,0.00,'Downpayment','Paid','059753852156',1,'','2026-09-01 15:12:25','2026-09-29 10:16:41',NULL,NULL,'open',0,NULL,NULL),(4,NULL,'Junjun','752315985245',25500.00,1000.00,'Senior',10000.00,14500.00,'Downpayment','Partial','059753852156',1,'','2026-09-01 15:13:06','2026-09-01 15:13:06',NULL,NULL,'open',0,NULL,NULL),(5,NULL,'Marites',NULL,25000.00,0.00,'',25000.00,0.00,'Cash','Paid','',1,'','2026-09-21 22:54:28','2026-09-28 17:20:55',NULL,NULL,'open',0,NULL,NULL),(6,NULL,'Chi Na','7845165185',77000.00,0.00,'',15000.00,62000.00,'Cash','Partial','',39,'','2026-09-22 21:23:28','2026-09-22 21:39:18',NULL,NULL,'open',0,NULL,NULL),(7,NULL,'Santos',NULL,0.00,0.00,NULL,0.00,0.00,'Cash','Pending',NULL,1,'Auto-created during backfill for reservation 1','2026-09-29 12:53:27','2026-09-29 12:53:27',NULL,NULL,'open',0,NULL,NULL),(8,NULL,'fkomg',NULL,0.00,0.00,NULL,0.00,0.00,'Cash','Pending',NULL,1,'Auto-created during backfill for reservation 254','2026-09-29 12:53:27','2026-09-29 12:53:27',NULL,NULL,'open',0,NULL,NULL),(9,NULL,'few',NULL,0.00,0.00,NULL,0.00,0.00,'Cash','Pending',NULL,29,'Auto-created during backfill for reservation 255','2026-09-29 12:53:27','2026-09-29 12:53:27',NULL,NULL,'open',0,NULL,NULL),(10,NULL,'Manding','9517853852456',100000.00,0.00,'',100000.00,0.00,'Cash','Paid',NULL,1,'','2026-09-29 12:53:27','2026-09-29 13:29:56',NULL,NULL,'open',0,NULL,NULL),(11,NULL,'rennr',NULL,0.00,0.00,NULL,0.00,0.00,'Cash','Pending',NULL,1,'Auto-created during backfill for reservation 258','2026-09-29 12:53:27','2026-09-29 12:53:27',NULL,NULL,'open',0,NULL,NULL),(12,NULL,'asdfghj',NULL,60000.00,0.00,'',30000.00,30000.00,'Cash','Partial',NULL,38,'','2026-09-29 12:53:27','2026-10-11 13:23:08',NULL,NULL,'open',0,NULL,NULL),(13,NULL,'Manding','75239555185',56000.00,0.00,'',50000.00,6000.00,'Cash','Partial','',1,'','2026-10-10 20:53:01','2026-10-10 20:54:10',NULL,NULL,'open',0,NULL,NULL),(14,280,'hello',NULL,5000.00,0.00,NULL,0.00,5000.00,'Cash','Pending',NULL,1,'Retrieval Fee','2026-10-26 17:32:56','2026-10-26 17:32:56',NULL,NULL,'open',0,NULL,NULL),(31,NULL,'hello',NULL,0.00,0.00,NULL,0.00,0.00,'Cash','Pending',NULL,1,'Case billing account','2026-11-02 19:32:12','2026-11-02 19:44:23','SG-2026-R00033',33,'open',0,NULL,NULL),(32,278,'adan',NULL,0.00,0.00,NULL,0.00,0.00,'Cash','Pending',NULL,1,'Case billing account','2026-11-02 19:42:32','2026-11-02 19:42:32','SG-2026-00278',NULL,'open',1,'Ended early: 1 of 5 booked 24h blocks used (schedule #29). No automatic refund — decide manually.',NULL),(33,281,'client2test',NULL,29000.00,0.00,NULL,0.00,29000.00,'Cash','Pending',NULL,1,'Case billing account','2026-11-02 19:42:34','2026-11-02 19:49:39','SG-2026-00281',29,'open',1,'Ended early: 1 of 4 booked 24h blocks used (schedule #31). No automatic refund — decide manually.',NULL),(34,295,'family1',NULL,7100.00,0.00,NULL,0.00,7100.00,'Cash','Pending',NULL,1,'Case billing account','2026-10-22 22:03:39','2026-10-22 22:04:23','SG-2026-00295',NULL,'open',0,NULL,NULL),(35,296,'daniel',NULL,3500.00,0.00,NULL,0.00,3500.00,'Cash','Pending',NULL,1,'Case billing account','2026-10-22 22:08:20','2026-10-22 22:08:40','SG-2026-00296',NULL,'open',0,NULL,NULL),(36,297,'adan',NULL,3500.00,0.00,NULL,3500.00,0.00,'Cash','Paid',NULL,1,'Case billing account','2026-10-22 22:09:35','2026-10-22 22:33:20','SG-2026-00297',NULL,'paid',0,NULL,NULL),(37,298,'daniel',NULL,3500.00,0.00,NULL,0.00,3500.00,'Cash','Pending',NULL,1,'Case billing account','2026-10-23 00:09:22','2026-10-23 00:10:07','SG-2026-00298',NULL,'open',0,NULL,NULL),(38,317,'test 2',NULL,0.00,0.00,NULL,500.00,-500.00,'Cash','Paid',NULL,1,'Case billing account','2026-10-23 09:28:20','2026-10-23 09:32:05','SG-2026-00317',NULL,'partially_paid',0,NULL,NULL),(39,318,'please',NULL,0.00,0.00,NULL,0.00,0.00,'Cash','Pending',NULL,1,'Case billing account','2026-10-23 09:34:52','2026-10-23 09:38:05','SG-2026-00318',52,'open',0,NULL,NULL),(40,319,'tester5',NULL,56000.00,0.00,NULL,0.00,56000.00,'Cash','Pending',NULL,1,'Case billing account','2026-10-23 09:46:46','2026-10-23 10:04:09','SG-2026-00319',53,'open',0,NULL,NULL),(41,320,'adan',NULL,39500.00,0.00,NULL,0.00,39500.00,'Cash','Pending',NULL,1,'Case billing account','2026-10-23 10:57:31','2026-10-23 11:00:59','SG-2026-00320',54,'open',0,NULL,NULL);
/*!40000 ALTER TABLE `billing_transactions` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_billing_before_insert` BEFORE INSERT ON `billing_transactions` FOR EACH ROW BEGIN
  SET NEW.balance = NEW.total_amount - NEW.discount_amount - NEW.amount_paid;
  SET NEW.payment_status = CASE
    WHEN NEW.amount_paid <= 0 THEN 'Pending'
    WHEN NEW.amount_paid < (NEW.total_amount - NEW.discount_amount) THEN 'Partial'
    ELSE 'Paid'
  END;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_billing_before_update` BEFORE UPDATE ON `billing_transactions` FOR EACH ROW BEGIN
  SET NEW.balance = NEW.total_amount - NEW.discount_amount - NEW.amount_paid;
  SET NEW.payment_status = CASE
    WHEN NEW.amount_paid <= 0 THEN 'Pending'
    WHEN NEW.amount_paid < (NEW.total_amount - NEW.discount_amount) THEN 'Partial'
    ELSE 'Paid'
  END;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `change_approval_requests`
--

DROP TABLE IF EXISTS `change_approval_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `change_approval_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `module` varchar(50) NOT NULL,
  `action` varchar(20) NOT NULL,
  `record_id` int(11) NOT NULL,
  `request_data` longtext NOT NULL,
  `requested_by` int(11) NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `requested_at` datetime NOT NULL DEFAULT current_timestamp(),
  `reviewed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `change_approval_status` (`status`,`requested_at`),
  KEY `change_approval_requester` (`requested_by`),
  KEY `change_approval_record` (`module`,`record_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `change_approval_requests`
--

LOCK TABLES `change_approval_requests` WRITE;
/*!40000 ALTER TABLE `change_approval_requests` DISABLE KEYS */;
INSERT INTO `change_approval_requests` VALUES (1,'deceased_registry','update',22,'{\"record\":{\"service_scope\":\"chapel\",\"reservation_id\":\"272\",\"service_package_id\":8,\"room_id\":null,\"room_days\":null,\"room_rate\":null,\"room_subtotal\":null,\"chapel_id\":1,\"chapel_other_name\":\"\",\"chapel_days\":1,\"chapel_rate\":2500,\"chapel_subtotal\":2500,\"travel_location\":\"\",\"interment_location\":\"\",\"interment_date\":null,\"interment_time\":null,\"arrangement_type\":\"At-Need\",\"casket_type\":\"Wood\",\"contract_number\":\"951753852456\",\"contract_price\":5000,\"lgu_type\":\"\",\"upgrade_to\":\"\",\"requirements_checklist\":\"[\\\"Death Certificate\\\",\\\"Barangay Clearance\\\"]\",\"splpi_lpa_number\":\"\",\"plan_holder_name\":\"\",\"plan_holder_dob\":\"\",\"plan_type\":\"\",\"first_name\":\"Joel\",\"middle_name\":\"Santos\",\"last_name\":\"Agiman\",\"suffix\":\"\",\"age\":21,\"gender\":\"Male\",\"civil_status\":\"Single\",\"nationality\":\"Filipino\",\"religion\":\"Roman Catholic\",\"occupation\":\"Student\",\"address\":\"Canitoan, CDOC\",\"date_of_birth\":\"2005-05-02\",\"date_of_death\":\"2026-10-11\",\"time_of_death\":\"15:36:00\",\"place_of_death\":\"Madonna & Child Hospital\",\"cause_of_death\":\"Heart Attack Gibulagan\",\"spouse_name\":\"None\",\"father_name\":\"Mon Loy\",\"mother_maiden_name\":\"Cola\",\"notes\":\"\"},\"custom_items\":[],\"equipment\":[{\"inventory_id\":62,\"quantity\":1},{\"inventory_id\":52,\"quantity\":3},{\"inventory_id\":61,\"quantity\":1},{\"inventory_id\":51,\"quantity\":4}]}',39,'pending',NULL,'2026-10-11 19:20:12',NULL),(2,'deceased_registry','update',22,'{\"record\":{\"service_scope\":\"chapel\",\"reservation_id\":\"272\",\"service_package_id\":8,\"room_id\":null,\"room_days\":null,\"room_rate\":null,\"room_subtotal\":null,\"chapel_id\":1,\"chapel_other_name\":\"\",\"chapel_days\":1,\"chapel_rate\":2500,\"chapel_subtotal\":2500,\"travel_location\":\"\",\"interment_location\":\"\",\"interment_date\":null,\"interment_time\":null,\"arrangement_type\":\"At-Need\",\"casket_type\":\"Wood\",\"contract_number\":\"951753852456\",\"contract_price\":5000,\"lgu_type\":\"\",\"upgrade_to\":\"\",\"requirements_checklist\":\"[\\\"Death Certificate\\\",\\\"Mayor\'s Permit\\\",\\\"Downpayment Receipt\\\"]\",\"splpi_lpa_number\":\"\",\"plan_holder_name\":\"\",\"plan_holder_dob\":\"\",\"plan_type\":\"\",\"first_name\":\"Joel\",\"middle_name\":\"Santos\",\"last_name\":\"Agiman\",\"suffix\":\"\",\"age\":21,\"gender\":\"Male\",\"civil_status\":\"Single\",\"nationality\":\"Filipino\",\"religion\":\"Roman Catholic\",\"occupation\":\"Student\",\"address\":\"Canitoan, CDOC\",\"date_of_birth\":\"2005-05-02\",\"date_of_death\":\"2026-10-11\",\"time_of_death\":\"15:36:00\",\"place_of_death\":\"Madonna & Child Hospital\",\"cause_of_death\":\"Heart Attack Gibulagan\",\"spouse_name\":\"None\",\"father_name\":\"Mon Loy\",\"mother_maiden_name\":\"Cola\",\"notes\":\"\"},\"custom_items\":[],\"equipment\":[{\"inventory_id\":62,\"quantity\":1},{\"inventory_id\":52,\"quantity\":3},{\"inventory_id\":61,\"quantity\":1},{\"inventory_id\":51,\"quantity\":4}]}',39,'approved',1,'2026-10-11 19:20:27','2026-10-11 19:22:54');
/*!40000 ALTER TABLE `change_approval_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `chapel_schedule_extensions`
--

DROP TABLE IF EXISTS `chapel_schedule_extensions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `chapel_schedule_extensions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `schedule_id` int(11) NOT NULL,
  `previous_end` datetime NOT NULL,
  `extended_end` datetime NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `extended_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `is_override` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_chapel_extension_schedule` (`schedule_id`,`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `chapel_schedule_extensions`
--

LOCK TABLES `chapel_schedule_extensions` WRITE;
/*!40000 ALTER TABLE `chapel_schedule_extensions` DISABLE KEYS */;
/*!40000 ALTER TABLE `chapel_schedule_extensions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `chapel_time_records`
--

DROP TABLE IF EXISTS `chapel_time_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `chapel_time_records` (
  `time_record_id` int(11) NOT NULL AUTO_INCREMENT,
  `reservation_id` int(11) DEFAULT NULL,
  `user_type` enum('client','family','visitor','staff','other') NOT NULL DEFAULT 'visitor',
  `user_name` varchar(100) DEFAULT NULL,
  `time_in` datetime NOT NULL,
  `time_out` datetime DEFAULT NULL,
  `purpose` varchar(200) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`time_record_id`),
  KEY `fk_ctr_reservation` (`reservation_id`),
  KEY `fk_ctr_recorded_by` (`recorded_by`),
  CONSTRAINT `fk_ctr_recorded_by` FOREIGN KEY (`recorded_by`) REFERENCES `staff` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ctr_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `chapel_time_records`
--

LOCK TABLES `chapel_time_records` WRITE;
/*!40000 ALTER TABLE `chapel_time_records` DISABLE KEYS */;
INSERT INTO `chapel_time_records` VALUES (8,308,'family','Marites Dela Cruz Uy','2026-10-21 08:00:00',NULL,'Wake / viewing check-in','[DEMO] Family arrival for the wake',1,'2026-10-23 02:13:24','2026-10-23 02:13:24'),(9,309,'family','Corazon Ramos','2026-10-22 09:30:00',NULL,'Wake / viewing check-in','[DEMO] Family arrival for the wake',1,'2026-10-23 02:13:24','2026-10-23 02:13:24'),(10,311,'family','Rosalinda Aquino Tan','2026-10-21 00:00:00',NULL,'Wake / viewing check-in','[DEMO] Family arrival for the wake',1,'2026-10-23 02:13:24','2026-10-23 02:13:24'),(11,312,'family','Gilbert Navarro','2026-10-21 00:30:00',NULL,'Wake / viewing check-in','[DEMO] Family arrival for the wake',1,'2026-10-23 02:13:24','2026-10-23 02:13:24'),(12,313,'family','Evangeline Torres','2026-10-20 08:00:00',NULL,'Wake / viewing check-in','[DEMO] Family arrival for the wake',1,'2026-10-23 02:13:24','2026-10-23 02:13:24'),(13,314,'family','Ramil Gonzales','2026-10-23 02:08:24',NULL,'Wake / viewing check-in','[DEMO] Family arrival for the wake',1,'2026-10-23 02:13:24','2026-10-23 02:13:24'),(14,316,'family','Brgy. Kapitan Josefina Salazar','2026-10-23 02:08:24',NULL,'Wake / viewing check-in','[DEMO] Family arrival for the wake',1,'2026-10-23 02:13:24','2026-10-23 02:13:24');
/*!40000 ALTER TABLE `chapel_time_records` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `chapels`
--

DROP TABLE IF EXISTS `chapels`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `chapels` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) DEFAULT NULL,
  `capacity` int(11) DEFAULT NULL,
  `aircon_type` varchar(20) DEFAULT NULL,
  `items_allocated` int(11) DEFAULT NULL,
  `status` varchar(50) DEFAULT NULL,
  `manual_override` varchar(30) DEFAULT NULL,
  `next_service` varchar(255) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `features` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `daily_rate` decimal(10,2) NOT NULL DEFAULT 0.00,
  `room_code` varchar(30) DEFAULT NULL,
  `room_description` text DEFAULT NULL,
  `discounted_rate` decimal(12,2) NOT NULL DEFAULT 0.00,
  `regular_rate` decimal(12,2) NOT NULL DEFAULT 0.00,
  `senior_rate` decimal(12,2) NOT NULL DEFAULT 0.00,
  `room_status` varchar(20) NOT NULL DEFAULT 'Active',
  `discount_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `discount_type` varchar(20) NOT NULL DEFAULT 'fixed',
  `discount_value` decimal(12,2) NOT NULL DEFAULT 0.00,
  `discount_duration_days` int(10) unsigned NOT NULL DEFAULT 4,
  `senior_rate_mode` varchar(20) NOT NULL DEFAULT 'manual',
  `room_type` enum('chapel','holding') NOT NULL DEFAULT 'chapel',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_chapels_room_code` (`room_code`),
  UNIQUE KEY `uq_chapels_room_name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `chapels`
--

LOCK TABLES `chapels` WRITE;
/*!40000 ALTER TABLE `chapels` DISABLE KEYS */;
INSERT INTO `chapels` VALUES (1,'Room A',20,'Non-Aircon',6,'booked',NULL,'3:00 PM Today','',NULL,NULL,NULL,8000.00,'CHP-001',NULL,1500.00,8000.00,5715.00,'Active',1,'fixed',6500.00,4,'manual','chapel'),(2,'Room B',30,'Non-Aircon',6,'booked',NULL,'Service in progress: Johnson Family','',NULL,NULL,NULL,6000.00,'CHP-002',NULL,1000.00,6000.00,4286.00,'Active',1,'fixed',5000.00,4,'manual','chapel'),(3,'Room C',40,'Non-Aircon',6,'booked',NULL,'Reserved for: Tomorrow 10:00 AM','',NULL,NULL,NULL,6000.00,'CHP-003',NULL,1000.00,6000.00,4286.00,'Active',1,'fixed',5000.00,4,'manual','chapel'),(4,'Room D',50,'Aircon',6,'booked',NULL,'Next service: 6:00 PM Today','',NULL,NULL,NULL,7000.00,'CHP-004',NULL,7000.00,7000.00,7000.00,'Active',0,'fixed',0.00,4,'manual','chapel'),(5,'Room E',65,'Aircon',0,'available',NULL,NULL,NULL,NULL,NULL,NULL,9000.00,'CHP-005',NULL,9000.00,9000.00,9000.00,'Active',0,'fixed',0.00,4,'manual','chapel'),(6,'Room F',80,'Aircon',0,'available',NULL,NULL,NULL,NULL,NULL,NULL,12000.00,'CHP-006',NULL,12000.00,12000.00,12000.00,'Active',0,'fixed',0.00,4,'manual','chapel'),(7,'Room G',100,'Aircon',0,'available','maintenance',NULL,'Aircon repair',NULL,NULL,NULL,15000.00,'CHP-007',NULL,15000.00,15000.00,15000.00,'Active',0,'fixed',0.00,4,'manual','chapel'),(8,'Extension Left',NULL,NULL,0,'available',NULL,NULL,NULL,NULL,NULL,NULL,10000.00,'CHP-008','Left extension viewing area',2000.00,10000.00,7143.00,'Active',1,'fixed',8000.00,4,'manual','chapel'),(9,'Extension Right',NULL,NULL,0,'available',NULL,NULL,NULL,NULL,NULL,NULL,10000.00,'CHP-009','Right extension viewing area',2000.00,10000.00,7143.00,'Active',1,'fixed',8000.00,4,'manual','chapel'),(10,'Common Viewing Area',NULL,NULL,0,'available',NULL,NULL,NULL,NULL,NULL,NULL,1500.00,'CHP-010','Common viewing area',500.00,1500.00,1071.00,'Active',1,'fixed',1000.00,4,'manual','chapel');
/*!40000 ALTER TABLE `chapels` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `deceased_custom_items`
--

DROP TABLE IF EXISTS `deceased_custom_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `deceased_custom_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `deceased_registry_id` int(11) NOT NULL,
  `item_name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `quantity` int(10) unsigned NOT NULL DEFAULT 1,
  `unit` varchar(50) NOT NULL DEFAULT 'pcs',
  `price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `deceased_custom_items_registry` (`deceased_registry_id`),
  CONSTRAINT `fk_deceased_custom_items_registry` FOREIGN KEY (`deceased_registry_id`) REFERENCES `deceased_registry` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `deceased_custom_items`
--

LOCK TABLES `deceased_custom_items` WRITE;
/*!40000 ALTER TABLE `deceased_custom_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `deceased_custom_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `deceased_registry`
--

DROP TABLE IF EXISTS `deceased_registry`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `deceased_registry` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reservation_id` int(11) DEFAULT NULL,
  `service_package_id` int(11) DEFAULT NULL,
  `service_scope` varchar(20) DEFAULT NULL,
  `registration_type` varchar(20) NOT NULL DEFAULT 'full_service',
  `arrangement_type` varchar(30) DEFAULT NULL,
  `casket_type` varchar(150) DEFAULT NULL,
  `contract_number` varchar(100) DEFAULT NULL,
  `contract_price` decimal(12,2) DEFAULT NULL,
  `lgu_type` varchar(150) DEFAULT NULL,
  `upgrade_to` varchar(150) DEFAULT NULL,
  `requirements_checklist` text DEFAULT NULL,
  `splpi_lpa_number` varchar(100) DEFAULT NULL,
  `plan_holder_name` varchar(150) DEFAULT NULL,
  `plan_holder_dob` date DEFAULT NULL,
  `plan_type` varchar(100) DEFAULT NULL,
  `first_name` varchar(120) NOT NULL,
  `middle_name` varchar(120) DEFAULT NULL,
  `last_name` varchar(120) NOT NULL,
  `age` int(3) DEFAULT NULL,
  `suffix` varchar(20) DEFAULT NULL,
  `gender` varchar(20) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `date_of_death` date DEFAULT NULL,
  `time_of_death` time DEFAULT NULL,
  `place_of_death` varchar(255) DEFAULT NULL,
  `cause_of_death` varchar(255) DEFAULT NULL,
  `spouse_name` varchar(150) DEFAULT NULL,
  `father_name` varchar(150) DEFAULT NULL,
  `mother_maiden_name` varchar(150) DEFAULT NULL,
  `civil_status` varchar(60) DEFAULT NULL,
  `nationality` varchar(60) DEFAULT NULL,
  `religion` varchar(60) DEFAULT NULL,
  `occupation` varchar(120) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `room_id` int(11) DEFAULT NULL,
  `room_days` int(10) unsigned DEFAULT NULL,
  `room_rate` decimal(10,2) DEFAULT NULL,
  `room_subtotal` decimal(12,2) DEFAULT NULL,
  `chapel_id` int(11) DEFAULT NULL,
  `chapel_days` int(11) DEFAULT NULL,
  `chapel_rate` decimal(12,2) DEFAULT NULL,
  `room_rate_type` varchar(20) NOT NULL DEFAULT 'standard',
  `chapel_subtotal` decimal(12,2) DEFAULT NULL,
  `chapel_other_name` varchar(255) DEFAULT NULL,
  `travel_location` text DEFAULT NULL,
  `interment_location` text DEFAULT NULL,
  `interment_date` date DEFAULT NULL,
  `interment_time` time DEFAULT NULL,
  `wake_start` datetime DEFAULT NULL,
  `wake_end` datetime DEFAULT NULL,
  `informant_name` varchar(150) DEFAULT NULL,
  `informant_relationship` varchar(30) DEFAULT NULL,
  `informant_contact` varchar(50) DEFAULT NULL,
  `informant_address` text DEFAULT NULL,
  `burial_place` varchar(255) DEFAULT NULL,
  `burial_datetime` datetime DEFAULT NULL,
  `registry_status` varchar(20) NOT NULL DEFAULT 'complete',
  `pickup_datetime` datetime DEFAULT NULL,
  `pickup_location` varchar(255) DEFAULT NULL,
  `chapel_start` datetime DEFAULT NULL,
  `equipment_package_id` int(11) DEFAULT NULL,
  `equipment_opt_out` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_registry_reservation` (`reservation_id`),
  KEY `idx_registry_last_name` (`last_name`),
  KEY `idx_registry_date_of_death` (`date_of_death`),
  KEY `idx_registry_created_by` (`created_by`),
  CONSTRAINT `fk_registry_created_by` FOREIGN KEY (`created_by`) REFERENCES `staff` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_registry_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=55 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `deceased_registry`
--

LOCK TABLES `deceased_registry` WRITE;
/*!40000 ALTER TABLE `deceased_registry` DISABLE KEYS */;
INSERT INTO `deceased_registry` VALUES (54,320,11,'chapel','full_service','At-Need','Wood','',39500.00,'','','[\"BHERT\",\"Valid ID\",\"Endo Letter\",\"Indigency Certificate\",\"Death Cert\",\"Cash Deposit\",\"Cash Refund\",\"Guarantee Letter\",\"Embalming Consent\"]','','',NULL,'','please','help','us',22,'','Male','2004-06-08','2026-10-23','10:50:00','polymedic','sobraan ug hilak','','adan','eve','Single','Filipino','Roman Catholic','retired soldier','carmen','',1,'2026-10-23 10:57:49','2026-10-23 11:09:34',NULL,NULL,NULL,NULL,1,3,1500.00,'standard',4500.00,'','','',NULL,NULL,NULL,NULL,'','','','','',NULL,'complete','2026-10-23 11:00:00','Home — carmen','2026-10-23 12:00:00',NULL,0);
/*!40000 ALTER TABLE `deceased_registry` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `deceased_service_equipment`
--

DROP TABLE IF EXISTS `deceased_service_equipment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `deceased_service_equipment` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `deceased_registry_id` int(11) NOT NULL,
  `service_package_id` int(11) DEFAULT NULL,
  `inventory_id` int(11) NOT NULL,
  `quantity` int(10) unsigned NOT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `deceased_service_equipment_item` (`deceased_registry_id`,`inventory_id`),
  KEY `deceased_service_equipment_package` (`service_package_id`),
  KEY `deceased_service_equipment_inventory` (`inventory_id`),
  CONSTRAINT `fk_deceased_service_equipment_registry` FOREIGN KEY (`deceased_registry_id`) REFERENCES `deceased_registry` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=145 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `deceased_service_equipment`
--

LOCK TABLES `deceased_service_equipment` WRITE;
/*!40000 ALTER TABLE `deceased_service_equipment` DISABLE KEYS */;
INSERT INTO `deceased_service_equipment` VALUES (140,54,11,67,2,0.00,'2026-10-23 11:09:34'),(141,54,11,68,1,0.00,'2026-10-23 11:09:34'),(142,54,11,65,1,0.00,'2026-10-23 11:09:34'),(143,54,11,66,2,0.00,'2026-10-23 11:09:34'),(144,54,11,64,2,0.00,'2026-10-23 11:09:34');
/*!40000 ALTER TABLE `deceased_service_equipment` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `equipment`
--

DROP TABLE IF EXISTS `equipment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `equipment` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `category` varchar(100) DEFAULT 'General',
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `unit` varchar(50) DEFAULT 'pcs',
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipment`
--

LOCK TABLES `equipment` WRITE;
/*!40000 ALTER TABLE `equipment` DISABLE KEYS */;
INSERT INTO `equipment` VALUES (1,'Plastic Chairs',NULL,'seating',0.00,'pcs',1,'2026-10-10 07:25:02','2026-10-10 07:25:02'),(2,'Tables',NULL,'furniture',0.00,'pcs',1,'2026-10-10 07:25:02','2026-10-10 07:25:02'),(3,'Candle Stand',NULL,'stands',0.00,'pcs',1,'2026-10-10 07:25:02','2026-10-10 07:25:02'),(4,'Flower Stand',NULL,'stands',0.00,'pcs',1,'2026-10-10 07:25:02','2026-10-10 07:25:02'),(5,'Tent/Canopy',NULL,'shelter',0.00,'set',1,'2026-10-10 07:25:02','2026-10-10 07:25:02'),(6,'Tarpaulin Stand',NULL,'stands',0.00,'pcs',1,'2026-10-10 07:25:02','2026-10-10 07:25:02'),(7,'Pedestal Fan',NULL,'ventilation',0.00,'pcs',1,'2026-10-10 07:25:02','2026-10-10 07:25:02'),(8,'Sound System',NULL,'audio',0.00,'set',1,'2026-10-10 07:25:02','2026-10-10 07:25:02');
/*!40000 ALTER TABLE `equipment` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `equipment_condition_recoveries`
--

DROP TABLE IF EXISTS `equipment_condition_recoveries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `equipment_condition_recoveries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `inspection_id` int(11) NOT NULL,
  `recovered_quantity` int(10) unsigned NOT NULL,
  `recovery_condition` enum('good','damaged','not_working') NOT NULL,
  `remarks` text DEFAULT NULL,
  `resolved_by` int(11) DEFAULT NULL,
  `resolved_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `equipment_condition_recovery_inspection` (`inspection_id`),
  KEY `equipment_condition_recovery_staff` (`resolved_by`),
  KEY `equipment_condition_recovery_time` (`resolved_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipment_condition_recoveries`
--

LOCK TABLES `equipment_condition_recoveries` WRITE;
/*!40000 ALTER TABLE `equipment_condition_recoveries` DISABLE KEYS */;
/*!40000 ALTER TABLE `equipment_condition_recoveries` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `equipment_group_items`
--

DROP TABLE IF EXISTS `equipment_group_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `equipment_group_items` (
  `id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `inventory_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipment_group_items`
--

LOCK TABLES `equipment_group_items` WRITE;
/*!40000 ALTER TABLE `equipment_group_items` DISABLE KEYS */;
INSERT INTO `equipment_group_items` VALUES (1,1,52,1),(2,1,51,1),(3,1,63,1),(4,1,61,1),(5,1,62,1),(9,3,52,1),(10,3,51,1),(11,3,63,1),(12,3,61,1),(13,2,52,1),(14,2,51,1),(15,2,63,1),(1,1,52,1),(2,1,51,1),(3,1,63,1),(4,1,61,1),(5,1,62,1),(9,3,52,1),(10,3,51,1),(11,3,63,1),(12,3,61,1),(13,2,52,1),(14,2,51,1),(15,2,63,1),(1,1,52,1),(2,1,51,1),(3,1,63,1),(4,1,61,1),(5,1,62,1),(9,3,52,1),(10,3,51,1),(11,3,63,1),(12,3,61,1),(13,2,52,1),(14,2,51,1),(15,2,63,1),(1,1,52,1),(2,1,51,1),(3,1,63,1),(4,1,61,1),(5,1,62,1),(9,3,52,1),(10,3,51,1),(11,3,63,1),(12,3,61,1),(13,2,52,1),(14,2,51,1),(15,2,63,1);
/*!40000 ALTER TABLE `equipment_group_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `equipment_groups`
--

DROP TABLE IF EXISTS `equipment_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `equipment_groups` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `total_sets` int(11) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipment_groups`
--

LOCK TABLES `equipment_groups` WRITE;
/*!40000 ALTER TABLE `equipment_groups` DISABLE KEYS */;
INSERT INTO `equipment_groups` VALUES (1,'premium equipment package',NULL,1,1,'2026-10-04 18:08:34',NULL),(2,'iro',NULL,23,1,'2026-10-04 19:05:04','2026-10-06 00:33:32'),(3,'standard',NULL,1,1,'2026-10-04 21:34:35',NULL),(1,'premium equipment package',NULL,1,1,'2026-10-04 18:08:34',NULL),(2,'iro',NULL,23,1,'2026-10-04 19:05:04','2026-10-06 00:33:32'),(3,'standard',NULL,1,1,'2026-10-04 21:34:35',NULL),(1,'premium equipment package',NULL,1,1,'2026-10-04 18:08:34',NULL),(2,'iro',NULL,23,1,'2026-10-04 19:05:04','2026-10-06 00:33:32'),(3,'standard',NULL,1,1,'2026-10-04 21:34:35',NULL),(1,'premium equipment package',NULL,1,1,'2026-10-04 18:08:34',NULL),(2,'iro',NULL,23,1,'2026-10-04 19:05:04','2026-10-06 00:33:32'),(3,'standard',NULL,1,1,'2026-10-04 21:34:35',NULL);
/*!40000 ALTER TABLE `equipment_groups` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `equipment_movement_package_events`
--

DROP TABLE IF EXISTS `equipment_movement_package_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `equipment_movement_package_events` (
  `id` int(11) NOT NULL,
  `package_id` int(11) NOT NULL,
  `event_type` enum('prepared','picked_up','delivered','returned') NOT NULL,
  `location` varchar(255) DEFAULT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `occurred_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipment_movement_package_events`
--

LOCK TABLES `equipment_movement_package_events` WRITE;
/*!40000 ALTER TABLE `equipment_movement_package_events` DISABLE KEYS */;
INSERT INTO `equipment_movement_package_events` VALUES (1,1,'prepared','Equipment Storage',1,'Equipment package created','2026-10-04 21:30:51'),(2,1,'prepared',NULL,1,NULL,'2026-10-04 21:33:27'),(3,2,'prepared','Equipment Storage',1,'Equipment package created','2026-10-04 21:35:21'),(4,2,'prepared',NULL,1,NULL,'2026-10-04 21:35:39'),(5,3,'prepared','Equipment Storage',1,'Equipment package created','2026-10-04 22:55:49'),(6,4,'prepared','Equipment Storage',1,'Equipment package created','2026-10-05 12:55:15'),(7,4,'prepared',NULL,1,NULL,'2026-10-05 12:55:32'),(8,4,'picked_up',NULL,1,NULL,'2026-10-05 12:55:38'),(9,1,'picked_up',NULL,1,NULL,'2026-10-05 23:19:27'),(10,1,'delivered',NULL,1,NULL,'2026-10-05 23:19:46'),(11,1,'delivered',NULL,1,NULL,'2026-10-05 23:19:49'),(12,1,'delivered',NULL,1,NULL,'2026-10-05 23:19:53'),(13,1,'picked_up',NULL,1,NULL,'2026-10-05 23:19:57'),(14,1,'returned',NULL,1,NULL,'2026-10-05 23:20:00'),(15,2,'picked_up',NULL,1,NULL,'2026-10-05 23:32:49'),(16,4,'delivered',NULL,1,NULL,'2026-10-06 01:35:20'),(17,3,'prepared',NULL,1,'Driver: dsds | Helper: dsds','2026-10-06 01:35:25'),(18,2,'delivered',NULL,1,NULL,'2026-10-06 01:35:31'),(19,3,'delivered','ddsds',1,'Delivery Driver: dsds | Delivery Helper: dsds | Auto-delivered upon assignment','2026-10-06 02:03:40'),(1,1,'prepared','Equipment Storage',1,'Equipment package created','2026-10-04 21:30:51'),(2,1,'prepared',NULL,1,NULL,'2026-10-04 21:33:27'),(3,2,'prepared','Equipment Storage',1,'Equipment package created','2026-10-04 21:35:21'),(4,2,'prepared',NULL,1,NULL,'2026-10-04 21:35:39'),(5,3,'prepared','Equipment Storage',1,'Equipment package created','2026-10-04 22:55:49'),(6,4,'prepared','Equipment Storage',1,'Equipment package created','2026-10-05 12:55:15'),(7,4,'prepared',NULL,1,NULL,'2026-10-05 12:55:32'),(8,4,'picked_up',NULL,1,NULL,'2026-10-05 12:55:38'),(9,1,'picked_up',NULL,1,NULL,'2026-10-05 23:19:27'),(10,1,'delivered',NULL,1,NULL,'2026-10-05 23:19:46'),(11,1,'delivered',NULL,1,NULL,'2026-10-05 23:19:49'),(12,1,'delivered',NULL,1,NULL,'2026-10-05 23:19:53'),(13,1,'picked_up',NULL,1,NULL,'2026-10-05 23:19:57'),(14,1,'returned',NULL,1,NULL,'2026-10-05 23:20:00'),(15,2,'picked_up',NULL,1,NULL,'2026-10-05 23:32:49'),(16,4,'delivered',NULL,1,NULL,'2026-10-06 01:35:20'),(17,3,'prepared',NULL,1,'Driver: dsds | Helper: dsds','2026-10-06 01:35:25'),(18,2,'delivered',NULL,1,NULL,'2026-10-06 01:35:31'),(19,3,'delivered','ddsds',1,'Delivery Driver: dsds | Delivery Helper: dsds | Auto-delivered upon assignment','2026-10-06 02:03:40'),(1,1,'prepared','Equipment Storage',1,'Equipment package created','2026-10-04 21:30:51'),(2,1,'prepared',NULL,1,NULL,'2026-10-04 21:33:27'),(3,2,'prepared','Equipment Storage',1,'Equipment package created','2026-10-04 21:35:21'),(4,2,'prepared',NULL,1,NULL,'2026-10-04 21:35:39'),(5,3,'prepared','Equipment Storage',1,'Equipment package created','2026-10-04 22:55:49'),(6,4,'prepared','Equipment Storage',1,'Equipment package created','2026-10-05 12:55:15'),(7,4,'prepared',NULL,1,NULL,'2026-10-05 12:55:32'),(8,4,'picked_up',NULL,1,NULL,'2026-10-05 12:55:38'),(9,1,'picked_up',NULL,1,NULL,'2026-10-05 23:19:27'),(10,1,'delivered',NULL,1,NULL,'2026-10-05 23:19:46'),(11,1,'delivered',NULL,1,NULL,'2026-10-05 23:19:49'),(12,1,'delivered',NULL,1,NULL,'2026-10-05 23:19:53'),(13,1,'picked_up',NULL,1,NULL,'2026-10-05 23:19:57'),(14,1,'returned',NULL,1,NULL,'2026-10-05 23:20:00'),(15,2,'picked_up',NULL,1,NULL,'2026-10-05 23:32:49'),(16,4,'delivered',NULL,1,NULL,'2026-10-06 01:35:20'),(17,3,'prepared',NULL,1,'Driver: dsds | Helper: dsds','2026-10-06 01:35:25'),(18,2,'delivered',NULL,1,NULL,'2026-10-06 01:35:31'),(19,3,'delivered','ddsds',1,'Delivery Driver: dsds | Delivery Helper: dsds | Auto-delivered upon assignment','2026-10-06 02:03:40'),(1,1,'prepared','Equipment Storage',1,'Equipment package created','2026-10-04 21:30:51'),(2,1,'prepared',NULL,1,NULL,'2026-10-04 21:33:27'),(3,2,'prepared','Equipment Storage',1,'Equipment package created','2026-10-04 21:35:21'),(4,2,'prepared',NULL,1,NULL,'2026-10-04 21:35:39'),(5,3,'prepared','Equipment Storage',1,'Equipment package created','2026-10-04 22:55:49'),(6,4,'prepared','Equipment Storage',1,'Equipment package created','2026-10-05 12:55:15'),(7,4,'prepared',NULL,1,NULL,'2026-10-05 12:55:32'),(8,4,'picked_up',NULL,1,NULL,'2026-10-05 12:55:38'),(9,1,'picked_up',NULL,1,NULL,'2026-10-05 23:19:27'),(10,1,'delivered',NULL,1,NULL,'2026-10-05 23:19:46'),(11,1,'delivered',NULL,1,NULL,'2026-10-05 23:19:49'),(12,1,'delivered',NULL,1,NULL,'2026-10-05 23:19:53'),(13,1,'picked_up',NULL,1,NULL,'2026-10-05 23:19:57'),(14,1,'returned',NULL,1,NULL,'2026-10-05 23:20:00'),(15,2,'picked_up',NULL,1,NULL,'2026-10-05 23:32:49'),(16,4,'delivered',NULL,1,NULL,'2026-10-06 01:35:20'),(17,3,'prepared',NULL,1,'Driver: dsds | Helper: dsds','2026-10-06 01:35:25'),(18,2,'delivered',NULL,1,NULL,'2026-10-06 01:35:31'),(19,3,'delivered','ddsds',1,'Delivery Driver: dsds | Delivery Helper: dsds | Auto-delivered upon assignment','2026-10-06 02:03:40');
/*!40000 ALTER TABLE `equipment_movement_package_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `equipment_movement_package_items`
--

DROP TABLE IF EXISTS `equipment_movement_package_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `equipment_movement_package_items` (
  `id` int(11) NOT NULL,
  `package_id` int(11) NOT NULL,
  `inventory_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipment_movement_package_items`
--

LOCK TABLES `equipment_movement_package_items` WRITE;
/*!40000 ALTER TABLE `equipment_movement_package_items` DISABLE KEYS */;
INSERT INTO `equipment_movement_package_items` VALUES (1,1,51,1),(2,1,52,1),(3,1,63,1),(4,2,51,1),(5,2,52,1),(6,2,63,1),(7,3,51,1),(8,3,52,1),(9,3,63,1),(10,4,51,1),(11,4,52,1),(12,4,61,1),(13,4,62,1),(14,4,63,1),(1,1,51,1),(2,1,52,1),(3,1,63,1),(4,2,51,1),(5,2,52,1),(6,2,63,1),(7,3,51,1),(8,3,52,1),(9,3,63,1),(10,4,51,1),(11,4,52,1),(12,4,61,1),(13,4,62,1),(14,4,63,1);
/*!40000 ALTER TABLE `equipment_movement_package_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `equipment_movement_packages`
--

DROP TABLE IF EXISTS `equipment_movement_packages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `equipment_movement_packages` (
  `id` int(11) NOT NULL,
  `deceased_registry_id` int(11) NOT NULL,
  `reservation_id` int(11) DEFAULT NULL,
  `group_id` int(11) DEFAULT NULL,
  `group_name` varchar(150) DEFAULT NULL,
  `pickup_location` varchar(255) NOT NULL,
  `delivery_location` varchar(255) NOT NULL,
  `status` enum('requested','for_delivery','in_transit','delivered','in_use','for_pickup','picked_up','returned','overdue','cancelled') NOT NULL DEFAULT 'requested',
  `driver_name` varchar(255) DEFAULT NULL,
  `helper_name` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `picked_up_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `returned_at` datetime DEFAULT NULL,
  `interment_start` datetime DEFAULT NULL,
  `interment_end` datetime DEFAULT NULL,
  `pickup_driver_name` varchar(255) DEFAULT NULL,
  `pickup_helper_name` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipment_movement_packages`
--

LOCK TABLES `equipment_movement_packages` WRITE;
/*!40000 ALTER TABLE `equipment_movement_packages` DISABLE KEYS */;
INSERT INTO `equipment_movement_packages` VALUES (1,19,263,NULL,NULL,'Equipment Storage','cscs','returned',NULL,NULL,1,'2026-10-04 21:30:51','2026-10-05 23:19:57','2026-10-05 23:19:46','2026-10-05 23:20:00','2026-10-05 21:30:00','2026-10-14 21:30:00',NULL,NULL),(2,11,263,NULL,NULL,'Equipment Storage','bhbhb','delivered',NULL,NULL,1,'2026-10-04 21:35:21',NULL,'2026-10-06 01:35:31',NULL,'2026-10-04 21:35:00','2026-10-13 21:35:00',NULL,NULL),(3,21,1,NULL,NULL,'Equipment Storage','ddsds','delivered','dsds','dsds',1,'2026-10-04 22:55:48',NULL,'2026-10-06 02:03:40',NULL,'2026-10-04 22:55:00','2026-10-14 22:55:00',NULL,NULL),(4,22,265,NULL,NULL,'Equipment Storage','barra','delivered',NULL,NULL,1,'2026-10-05 12:55:15',NULL,'2026-10-06 01:35:20',NULL,'2026-10-05 13:54:00','2026-10-10 13:55:00',NULL,NULL),(1,19,263,NULL,NULL,'Equipment Storage','cscs','returned',NULL,NULL,1,'2026-10-04 21:30:51','2026-10-05 23:19:57','2026-10-05 23:19:46','2026-10-05 23:20:00','2026-10-05 21:30:00','2026-10-14 21:30:00',NULL,NULL),(2,11,263,NULL,NULL,'Equipment Storage','bhbhb','delivered',NULL,NULL,1,'2026-10-04 21:35:21',NULL,'2026-10-06 01:35:31',NULL,'2026-10-04 21:35:00','2026-10-13 21:35:00',NULL,NULL),(3,21,1,NULL,NULL,'Equipment Storage','ddsds','delivered','dsds','dsds',1,'2026-10-04 22:55:48',NULL,'2026-10-06 02:03:40',NULL,'2026-10-04 22:55:00','2026-10-14 22:55:00',NULL,NULL),(4,22,265,NULL,NULL,'Equipment Storage','barra','delivered',NULL,NULL,1,'2026-10-05 12:55:15',NULL,'2026-10-06 01:35:20',NULL,'2026-10-05 13:54:00','2026-10-10 13:55:00',NULL,NULL),(1,19,263,NULL,NULL,'Equipment Storage','cscs','returned',NULL,NULL,1,'2026-10-04 21:30:51','2026-10-05 23:19:57','2026-10-05 23:19:46','2026-10-05 23:20:00','2026-10-05 21:30:00','2026-10-14 21:30:00',NULL,NULL),(2,11,263,NULL,NULL,'Equipment Storage','bhbhb','delivered',NULL,NULL,1,'2026-10-04 21:35:21',NULL,'2026-10-06 01:35:31',NULL,'2026-10-04 21:35:00','2026-10-13 21:35:00',NULL,NULL),(3,21,1,NULL,NULL,'Equipment Storage','ddsds','delivered','dsds','dsds',1,'2026-10-04 22:55:48',NULL,'2026-10-06 02:03:40',NULL,'2026-10-04 22:55:00','2026-10-14 22:55:00',NULL,NULL),(4,22,265,NULL,NULL,'Equipment Storage','barra','delivered',NULL,NULL,1,'2026-10-05 12:55:15',NULL,'2026-10-06 01:35:20',NULL,'2026-10-05 13:54:00','2026-10-10 13:55:00',NULL,NULL),(1,19,263,NULL,NULL,'Equipment Storage','cscs','returned',NULL,NULL,1,'2026-10-04 21:30:51','2026-10-05 23:19:57','2026-10-05 23:19:46','2026-10-05 23:20:00','2026-10-05 21:30:00','2026-10-14 21:30:00',NULL,NULL),(2,11,263,NULL,NULL,'Equipment Storage','bhbhb','delivered',NULL,NULL,1,'2026-10-04 21:35:21',NULL,'2026-10-06 01:35:31',NULL,'2026-10-04 21:35:00','2026-10-13 21:35:00',NULL,NULL),(3,21,1,NULL,NULL,'Equipment Storage','ddsds','delivered','dsds','dsds',1,'2026-10-04 22:55:48',NULL,'2026-10-06 02:03:40',NULL,'2026-10-04 22:55:00','2026-10-14 22:55:00',NULL,NULL),(4,22,265,NULL,NULL,'Equipment Storage','barra','delivered',NULL,NULL,1,'2026-10-05 12:55:15',NULL,'2026-10-06 01:35:20',NULL,'2026-10-05 13:54:00','2026-10-10 13:55:00',NULL,NULL);
/*!40000 ALTER TABLE `equipment_movement_packages` ENABLE KEYS */;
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
) ENGINE=InnoDB AUTO_INCREMENT=52 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipment_movements`
--

LOCK TABLES `equipment_movements` WRITE;
/*!40000 ALTER TABLE `equipment_movements` DISABLE KEYS */;
INSERT INTO `equipment_movements` VALUES (1,51,'in',1,NULL,NULL,38,NULL,NULL,NULL,'2026-09-23 00:05:57',NULL,NULL,'returned',38,NULL,'2026-09-23 00:05:57','2026-09-23 00:05:57'),(2,51,'out',1,NULL,NULL,38,NULL,NULL,NULL,'2026-09-23 00:06:04',NULL,NULL,'in_use',38,NULL,'2026-09-23 00:06:04',NULL),(3,51,'in',10,NULL,NULL,38,NULL,NULL,NULL,'2026-09-28 11:16:04',NULL,NULL,'returned',38,NULL,'2026-09-28 11:16:04','2026-09-28 11:16:04'),(4,51,'out',1,NULL,NULL,1,NULL,NULL,NULL,'2026-09-30 11:23:30',NULL,NULL,'in_use',1,NULL,'2026-09-30 11:23:30',NULL),(5,51,'out',4,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-10 19:00:26',19,8,'in_use',1,NULL,'2026-10-10 19:00:26',NULL),(6,52,'out',3,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-10 19:00:26',19,8,'in_use',1,NULL,'2026-10-10 19:00:26',NULL),(7,61,'out',1,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-10 19:00:26',19,8,'in_use',1,NULL,'2026-10-10 19:00:26',NULL),(8,62,'out',1,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-10 19:00:26',19,8,'in_use',1,NULL,'2026-10-10 19:00:26',NULL),(9,51,'out',4,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-10 19:13:03',20,8,'returned',1,1,'2026-10-10 19:13:03','2026-10-11 09:29:27'),(10,52,'out',3,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-10 19:13:03',20,8,'returned',1,1,'2026-10-10 19:13:03','2026-10-11 09:29:27'),(11,61,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-10 19:13:03',20,8,'returned',1,1,'2026-10-10 19:13:03','2026-10-11 09:29:27'),(12,62,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-10 19:13:03',20,8,'returned',1,1,'2026-10-10 19:13:03','2026-10-11 09:29:27'),(13,51,'out',4,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:28:31',21,8,'reserved',1,NULL,'2026-10-11 15:28:31',NULL),(14,52,'out',3,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:28:31',21,8,'reserved',1,NULL,'2026-10-11 15:28:31',NULL),(15,61,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:28:31',21,8,'reserved',1,NULL,'2026-10-11 15:28:31',NULL),(16,62,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:28:31',21,8,'reserved',1,NULL,'2026-10-11 15:28:31',NULL),(17,51,'out',4,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:36:56',22,8,'reserved',1,NULL,'2026-10-11 15:36:56',NULL),(18,52,'out',3,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:36:56',22,8,'reserved',1,NULL,'2026-10-11 15:36:56',NULL),(19,61,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:36:56',22,8,'reserved',1,NULL,'2026-10-11 15:36:56',NULL),(20,62,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 15:36:56',22,8,'reserved',1,NULL,'2026-10-11 15:36:56',NULL),(21,51,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 21:36:42',24,1,'reserved',1,NULL,'2026-10-11 21:36:42',NULL),(22,52,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 21:36:42',24,1,'reserved',1,NULL,'2026-10-11 21:36:42',NULL),(23,61,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 21:36:42',24,1,'reserved',1,NULL,'2026-10-11 21:36:42',NULL),(24,51,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 21:54:17',25,1,'reserved',1,NULL,'2026-10-11 21:54:17',NULL),(25,52,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 21:54:17',25,1,'reserved',1,NULL,'2026-10-11 21:54:17',NULL),(26,61,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-11 21:54:17',25,1,'reserved',1,NULL,'2026-10-11 21:54:17',NULL),(27,64,'out',2,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-21 04:28:17',26,13,'released',1,NULL,'2026-10-21 04:28:17',NULL),(28,65,'out',1,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-21 04:28:17',26,13,'released',1,NULL,'2026-10-21 04:28:17',NULL),(29,66,'out',2,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-21 04:28:17',26,13,'released',1,NULL,'2026-10-21 04:28:17',NULL),(30,67,'out',2,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-21 04:28:17',26,13,'released',1,NULL,'2026-10-21 04:28:17',NULL),(31,68,'out',1,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-21 04:28:17',26,13,'released',1,NULL,'2026-10-21 04:28:17',NULL),(32,64,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-22 04:50:49',27,12,'reserved',1,NULL,'2026-10-22 04:50:49',NULL),(33,65,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-22 04:50:49',27,12,'reserved',1,NULL,'2026-10-22 04:50:49',NULL),(34,66,'out',2,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-22 04:50:49',27,12,'reserved',1,NULL,'2026-10-22 04:50:49',NULL),(35,67,'out',2,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-22 04:50:49',27,12,'reserved',1,NULL,'2026-10-22 04:50:49',NULL),(36,68,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-22 04:50:49',27,12,'reserved',1,NULL,'2026-10-22 04:50:49',NULL),(37,64,'out',2,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-26 17:45:19',29,10,'for_return',1,NULL,'2026-10-26 17:45:19',NULL),(38,65,'out',1,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-26 17:45:19',29,10,'for_return',1,NULL,'2026-10-26 17:45:19',NULL),(39,66,'out',2,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-26 17:45:19',29,10,'for_return',1,NULL,'2026-10-26 17:45:19',NULL),(40,67,'out',2,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-26 17:45:19',29,10,'for_return',1,NULL,'2026-10-26 17:45:19',NULL),(41,68,'out',1,'chapel','Room C',NULL,NULL,NULL,NULL,'2026-10-26 17:45:19',29,10,'for_return',1,NULL,'2026-10-26 17:45:19',NULL),(42,64,'out',2,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-23 09:55:08',53,11,'reserved',1,NULL,'2026-10-23 09:55:08',NULL),(43,65,'out',1,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-23 09:55:08',53,11,'reserved',1,NULL,'2026-10-23 09:55:08',NULL),(44,66,'out',2,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-23 09:55:08',53,11,'reserved',1,NULL,'2026-10-23 09:55:08',NULL),(45,67,'out',2,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-23 09:55:08',53,11,'reserved',1,NULL,'2026-10-23 09:55:08',NULL),(46,68,'out',1,'chapel','Room D',NULL,NULL,NULL,NULL,'2026-10-23 09:55:08',53,11,'reserved',1,NULL,'2026-10-23 09:55:08',NULL),(47,64,'out',2,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-23 11:00:59',54,11,'reserved',1,NULL,'2026-10-23 11:00:59',NULL),(48,65,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-23 11:00:59',54,11,'reserved',1,NULL,'2026-10-23 11:00:59',NULL),(49,66,'out',2,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-23 11:00:59',54,11,'reserved',1,NULL,'2026-10-23 11:00:59',NULL),(50,67,'out',2,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-23 11:00:59',54,11,'reserved',1,NULL,'2026-10-23 11:00:59',NULL),(51,68,'out',1,'chapel','Room A',NULL,NULL,NULL,NULL,'2026-10-23 11:00:59',54,11,'reserved',1,NULL,'2026-10-23 11:00:59',NULL);
/*!40000 ALTER TABLE `equipment_movements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `equipment_pickup_assignments`
--

DROP TABLE IF EXISTS `equipment_pickup_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `equipment_pickup_assignments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `deceased_registry_id` int(11) NOT NULL,
  `driver_id` int(11) NOT NULL,
  `helper_id` int(11) NOT NULL,
  `assigned_by` int(11) DEFAULT NULL,
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `equipment_pickup_assignment_registry` (`deceased_registry_id`),
  KEY `equipment_pickup_assignment_driver` (`driver_id`),
  KEY `equipment_pickup_assignment_helper` (`helper_id`),
  KEY `equipment_pickup_assignment_staff` (`assigned_by`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipment_pickup_assignments`
--

LOCK TABLES `equipment_pickup_assignments` WRITE;
/*!40000 ALTER TABLE `equipment_pickup_assignments` DISABLE KEYS */;
INSERT INTO `equipment_pickup_assignments` VALUES (1,26,20,31,1,'2026-10-21 07:34:09'),(2,29,19,31,1,'2026-10-22 22:51:28');
/*!40000 ALTER TABLE `equipment_pickup_assignments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `equipment_return_inspections`
--

DROP TABLE IF EXISTS `equipment_return_inspections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `equipment_return_inspections` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `movement_id` int(11) NOT NULL,
  `returned_quantity` int(10) unsigned NOT NULL,
  `condition_status` enum('good','damaged','not_working','missing') NOT NULL,
  `remarks` text DEFAULT NULL,
  `inspected_by` int(11) DEFAULT NULL,
  `inspected_at` datetime NOT NULL DEFAULT current_timestamp(),
  `batch_token` char(32) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `equipment_return_inspection_batch` (`movement_id`,`batch_token`,`condition_status`),
  KEY `equipment_return_inspection_staff` (`inspected_by`),
  KEY `equipment_return_inspection_time` (`inspected_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipment_return_inspections`
--

LOCK TABLES `equipment_return_inspections` WRITE;
/*!40000 ALTER TABLE `equipment_return_inspections` DISABLE KEYS */;
/*!40000 ALTER TABLE `equipment_return_inspections` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `equipment_return_pickup_assignments`
--

DROP TABLE IF EXISTS `equipment_return_pickup_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `equipment_return_pickup_assignments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `deceased_registry_id` int(11) NOT NULL,
  `driver_id` int(11) NOT NULL,
  `helper_id` int(11) NOT NULL,
  `return_due_at` datetime DEFAULT NULL,
  `assigned_by` int(11) DEFAULT NULL,
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `equipment_return_pickup_assignment_registry` (`deceased_registry_id`),
  KEY `equipment_return_pickup_assignment_driver` (`driver_id`),
  KEY `equipment_return_pickup_assignment_helper` (`helper_id`),
  KEY `equipment_return_pickup_assignment_staff` (`assigned_by`),
  KEY `equipment_return_pickup_assignment_due` (`return_due_at`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipment_return_pickup_assignments`
--

LOCK TABLES `equipment_return_pickup_assignments` WRITE;
/*!40000 ALTER TABLE `equipment_return_pickup_assignments` DISABLE KEYS */;
INSERT INTO `equipment_return_pickup_assignments` VALUES (1,29,27,35,NULL,1,'2026-10-22 22:51:49');
/*!40000 ALTER TABLE `equipment_return_pickup_assignments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `fleet_settings`
--

DROP TABLE IF EXISTS `fleet_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fleet_settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` varchar(255) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `fleet_settings`
--

LOCK TABLES `fleet_settings` WRITE;
/*!40000 ALTER TABLE `fleet_settings` DISABLE KEYS */;
INSERT INTO `fleet_settings` VALUES ('fleet_auto_pickup_trip','1',NULL,'2026-10-22 21:23:14'),('fleet_buffer_minutes','30',NULL,'2026-10-22 21:23:14'),('fleet_day_end','22:00',NULL,'2026-10-22 21:23:14'),('fleet_day_start','05:00',NULL,'2026-10-22 21:23:14'),('fleet_duration_burial','240',NULL,'2026-10-22 21:23:14'),('fleet_duration_cremation','180',NULL,'2026-10-22 21:23:14'),('fleet_duration_other','90',NULL,'2026-10-22 21:23:14'),('fleet_duration_pickup','120',NULL,'2026-10-22 21:23:14'),('fleet_duration_transfer','90',NULL,'2026-10-22 21:23:14'),('fleet_hearse_fee','3500.00',NULL,'2026-10-22 21:23:14'),('fleet_night_lane','1',NULL,'2026-10-22 21:23:14');
/*!40000 ALTER TABLE `fleet_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `fleet_trip_crew`
--

DROP TABLE IF EXISTS `fleet_trip_crew`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fleet_trip_crew` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `trip_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `crew_role` enum('driver','helper','embalmer','pallbearer') NOT NULL DEFAULT 'helper',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fleet_crew` (`trip_id`,`staff_id`),
  KEY `idx_fleet_crew_staff` (`staff_id`),
  CONSTRAINT `fk_fleet_crew_trip` FOREIGN KEY (`trip_id`) REFERENCES `fleet_trips` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `fleet_trip_crew`
--

LOCK TABLES `fleet_trip_crew` WRITE;
/*!40000 ALTER TABLE `fleet_trip_crew` DISABLE KEYS */;
/*!40000 ALTER TABLE `fleet_trip_crew` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `fleet_trip_stops`
--

DROP TABLE IF EXISTS `fleet_trip_stops`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fleet_trip_stops` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `trip_id` int(11) NOT NULL,
  `stop_order` tinyint(3) unsigned NOT NULL,
  `stop_type` enum('chapel','church','cemetery','residence','hospital','crematory') NOT NULL,
  `location` varchar(255) NOT NULL,
  `planned_time` datetime DEFAULT NULL,
  `actual_time` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_fleet_stop_trip` (`trip_id`,`stop_order`),
  CONSTRAINT `fk_fleet_stop_trip` FOREIGN KEY (`trip_id`) REFERENCES `fleet_trips` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `fleet_trip_stops`
--

LOCK TABLES `fleet_trip_stops` WRITE;
/*!40000 ALTER TABLE `fleet_trip_stops` DISABLE KEYS */;
/*!40000 ALTER TABLE `fleet_trip_stops` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `fleet_trips`
--

DROP TABLE IF EXISTS `fleet_trips`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fleet_trips` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `trip_code` varchar(20) NOT NULL,
  `trip_type` enum('pickup','burial','transfer','cremation','other') NOT NULL,
  `reservation_id` int(11) DEFAULT NULL,
  `deceased_id` int(11) DEFAULT NULL,
  `pickup_contract_id` int(11) DEFAULT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `driver_id` int(11) DEFAULT NULL,
  `chapel_id` int(11) DEFAULT NULL,
  `origin` varchar(255) DEFAULT NULL,
  `destination` varchar(255) DEFAULT NULL,
  `cemetery_name` varchar(150) DEFAULT NULL,
  `scheduled_start` datetime NOT NULL,
  `scheduled_end` datetime NOT NULL,
  `actual_departure` datetime DEFAULT NULL,
  `actual_arrival` datetime DEFAULT NULL,
  `actual_return` datetime DEFAULT NULL,
  `odometer_start` int(10) unsigned DEFAULT NULL,
  `odometer_end` int(10) unsigned DEFAULT NULL,
  `status` enum('scheduled','dispatched','en_route','arrived','completed','cancelled') NOT NULL DEFAULT 'scheduled',
  `cancel_reason` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `source_datetime` datetime DEFAULT NULL,
  `needs_reschedule` tinyint(1) NOT NULL DEFAULT 0,
  `reschedule_reason` varchar(255) DEFAULT NULL,
  `hearse_included` tinyint(1) DEFAULT NULL,
  `hearse_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `reminder_sent_at` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fleet_trip_code` (`trip_code`),
  KEY `idx_fleet_trip_vehicle_start` (`vehicle_id`,`scheduled_start`),
  KEY `idx_fleet_trip_driver_start` (`driver_id`,`scheduled_start`),
  KEY `idx_fleet_trip_status` (`status`),
  KEY `idx_fleet_trip_reservation` (`reservation_id`),
  KEY `idx_fleet_trip_deceased` (`deceased_id`),
  KEY `idx_fleet_trip_contract` (`pickup_contract_id`),
  CONSTRAINT `fk_fleet_trip_contract` FOREIGN KEY (`pickup_contract_id`) REFERENCES `pickup_contracts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_fleet_trip_deceased` FOREIGN KEY (`deceased_id`) REFERENCES `deceased_registry` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_fleet_trip_driver` FOREIGN KEY (`driver_id`) REFERENCES `staff` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_fleet_trip_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_fleet_trip_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `fleet_trips`
--

LOCK TABLES `fleet_trips` WRITE;
/*!40000 ALTER TABLE `fleet_trips` DISABLE KEYS */;
/*!40000 ALTER TABLE `fleet_trips` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `holding_assignments`
--

DROP TABLE IF EXISTS `holding_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `holding_assignments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `registry_id` int(11) NOT NULL,
  `reservation_id` int(11) DEFAULT NULL,
  `holding_room_id` int(11) NOT NULL,
  `preferred_chapel_id` int(11) DEFAULT NULL,
  `target_chapel_id` int(11) DEFAULT NULL,
  `reason` enum('all_full','preferred_occupied') NOT NULL,
  `blocking_schedule_id` int(11) DEFAULT NULL,
  `hold_start` datetime NOT NULL,
  `expected_transfer_at` datetime DEFAULT NULL,
  `duration_minutes` int(11) NOT NULL,
  `status` enum('holding','confirmed','transferred','cancelled') NOT NULL DEFAULT 'holding',
  `target_schedule_id` int(11) DEFAULT NULL,
  `transferred_at` datetime DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `cancel_reason` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_holding_status` (`status`),
  KEY `idx_holding_preferred` (`preferred_chapel_id`,`status`),
  KEY `idx_holding_blocking` (`blocking_schedule_id`,`status`),
  KEY `idx_holding_registry` (`registry_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `holding_assignments`
--

LOCK TABLES `holding_assignments` WRITE;
/*!40000 ALTER TABLE `holding_assignments` DISABLE KEYS */;
/*!40000 ALTER TABLE `holding_assignments` ENABLE KEYS */;
UNLOCK TABLES;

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
INSERT INTO `inventory_items` VALUES (53,'Disposable Gloves (box 100)',NULL,'Hygiene & Sanitation',NULL,'consumable',0.00,20,10,'2026-03-12',NULL,'2026-09-29 01:04:44'),(54,'Protective Gowns (pack 10)',NULL,'Hygiene & Sanitation',NULL,'consumable',0.00,15,8,'2026-03-10',NULL,'2026-09-29 01:04:44'),(55,'Face Masks (box 50)',NULL,'Hygiene & Sanitation',NULL,'consumable',0.00,25,10,'2026-03-10',NULL,'2026-09-29 01:04:44'),(56,'Disinfectant Spray (1L)',NULL,'Hygiene & Sanitation',NULL,'consumable',0.00,18,8,'2026-03-08',NULL,'2026-09-29 01:04:44'),(57,'Formaldehyde Neutralizer',NULL,'Hygiene & Sanitation',NULL,'consumable',0.00,10,5,'2026-02-20',NULL,'2026-09-29 01:04:44'),(58,'Biohazard Waste Bags (pk20)',NULL,'Hygiene & Sanitation',NULL,'consumable',0.00,22,20,'2026-10-10','Huror','2026-10-09 19:55:44'),(64,'Viewing Lights','VE-LIGHTS-001','Viewing Equipment',NULL,'equipment',0.00,21,0,'2026-10-21',NULL,'2026-10-23 03:00:59'),(65,'Viewing Carpet','VE-CARPET-001','Viewing Equipment',NULL,'equipment',0.00,25,0,'2026-10-21',NULL,'2026-10-23 03:00:59'),(66,'Viewing Curtain','VE-CURTAIN-001','Viewing Equipment',NULL,'equipment',0.00,20,0,'2026-10-21',NULL,'2026-10-23 03:00:59'),(67,'Candle Stands','VE-CANDLE-001','Viewing Equipment',NULL,'equipment',0.00,20,0,'2026-10-21',NULL,'2026-10-23 03:00:59'),(68,'Guest Stands','VE-GUEST-001','Viewing Equipment',NULL,'equipment',0.00,25,0,'2026-10-21',NULL,'2026-10-23 03:00:59'),(74,'ORDINARY',NULL,'Casket','Wood','consumable',0.00,10,5,'2026-10-21','dali','2026-10-20 19:51:58'),(75,'SPECIAL FLAT',NULL,'Casket','Wood','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:56:34'),(76,'OMB/OGOY',NULL,'Casket','Wood','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:56:22'),(77,'JUNIOR PLAIN',NULL,'Casket','Wood','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:56:06'),(78,'ST. HYACINTH',NULL,'Casket','Wood','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:57:40'),(79,'ST. DOROTHY',NULL,'Casket','Wood','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:57:19'),(80,'ST. GREGORY',NULL,'Casket','Metal','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:57:28'),(81,'ST. CLAIRE',NULL,'Casket','Metal','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:57:08'),(82,'ST. BERNADETTE',NULL,'Casket','Metal','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:56:58'),(83,'ST. ANNE',NULL,'Casket','Metal','consumable',0.00,10,5,'2026-10-21','kakai','2026-10-20 19:56:45');
/*!40000 ALTER TABLE `inventory_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_log`
--

DROP TABLE IF EXISTS `inventory_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inventory_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `inventory_id` int(11) NOT NULL,
  `action` varchar(30) NOT NULL DEFAULT 'adjustment',
  `quantity_change` int(11) NOT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `reference_type` varchar(30) DEFAULT NULL,
  `reference_id` int(11) DEFAULT NULL,
  `balance_after` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `inventory_id` (`inventory_id`),
  KEY `staff_id` (`staff_id`)
) ENGINE=InnoDB AUTO_INCREMENT=130 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_log`
--

LOCK TABLES `inventory_log` WRITE;
/*!40000 ALTER TABLE `inventory_log` DISABLE KEYS */;
INSERT INTO `inventory_log` VALUES (1,11,'order',-1,1,'Auto-deducted for Billing Transaction #1','billing_transaction',1,NULL,'2026-07-28 06:58:57'),(2,61,'create',10,1,'Added new item: light bulb',NULL,NULL,10,'2026-09-01 07:16:09'),(3,59,'delete',-2,1,'Deleted item: kabuang',NULL,NULL,0,'2026-09-22 11:01:58'),(4,51,'order',-1,39,'Auto-deducted for Billing Transaction #6','billing_transaction',6,NULL,'2026-09-22 13:23:28'),(5,51,'order',-1,39,'Auto-deducted for Billing Transaction #6','billing_transaction',6,NULL,'2026-09-22 13:27:32'),(6,51,'stock_in',10,1,'Stocked in 10 unit(s)',NULL,NULL,10,'2026-09-29 01:05:50'),(7,58,'damaged',-1,1,'Damaged adjustment',NULL,NULL,11,'2026-09-29 01:22:03'),(8,58,'found',1,1,'Found adjustment',NULL,NULL,12,'2026-09-29 01:22:15'),(9,58,'stock_out',-1,1,'Released 1 unit(s) for service use','reservation',NULL,11,'2026-09-29 01:23:12'),(10,58,'reorder_level_update',0,1,'Updated reorder level to 20 for Biohazard Waste Bags (pk20)',NULL,NULL,11,'2026-09-29 01:57:28'),(11,58,'stock_out',-11,1,'Released 11 unit(s) for service use','reservation',2,0,'2026-09-29 02:03:03'),(12,58,'stock_in',1,1,'Stocked in 1 unit(s)',NULL,NULL,1,'2026-09-29 02:03:28'),(13,58,'stock_in',20,1,'Stocked in 20 unit(s)',NULL,NULL,21,'2026-09-29 02:35:26'),(14,58,'stock_in',1,1,'Stocked in 1 unit(s)',NULL,NULL,22,'2026-09-30 02:32:07'),(15,58,'stock_metadata_update',0,1,'Updated stock metadata for Biohazard Waste Bags (pk20)',NULL,NULL,22,'2026-09-30 02:32:07'),(16,58,'stock_in',5,1,'Stocked in 5 unit(s)',NULL,NULL,27,'2026-09-30 02:32:26'),(17,58,'stock_metadata_update',0,1,'Updated stock metadata for Biohazard Waste Bags (pk20)',NULL,NULL,27,'2026-09-30 02:32:26'),(18,58,'order',-10,38,'Auto-deducted for Billing Transaction #12','billing_transaction',12,NULL,'2026-09-30 02:35:19'),(19,58,'stock_in',5,1,'Supplier: Huror',NULL,NULL,22,'2026-10-10 01:55:44'),(20,58,'stock_metadata_update',0,1,'Updated stock metadata for Biohazard Waste Bags (pk20)',NULL,NULL,22,'2026-10-10 01:55:44'),(21,52,'stock_in',10,1,'Supplier: hilo',NULL,NULL,40,'2026-10-10 02:02:30'),(22,52,'stock_metadata_update',0,1,'Updated stock metadata for LED Memorial Candles (box)',NULL,NULL,40,'2026-10-10 02:02:30'),(23,51,'stock_in',10,1,'Supplier: hilo',NULL,NULL,20,'2026-10-10 02:02:43'),(24,51,'stock_metadata_update',0,1,'Updated stock metadata for PA System / Speaker Set',NULL,NULL,20,'2026-10-10 02:02:43'),(25,61,'stock_in',10,1,'Supplier: Lira',NULL,NULL,20,'2026-10-10 02:02:54'),(26,61,'stock_metadata_update',0,1,'Updated stock metadata for light bulb',NULL,NULL,20,'2026-10-10 02:02:54'),(27,62,'create',0,1,'Added new item: jane',NULL,NULL,0,'2026-10-10 09:25:56'),(28,62,'stock_in',21,1,'Supplier: kaikai',NULL,NULL,21,'2026-10-10 09:34:55'),(29,62,'stock_metadata_update',0,1,'Updated stock metadata for jane',NULL,NULL,21,'2026-10-10 09:34:55'),(30,51,'release',-4,1,'Service package equipment assignment for deceased record #19','deceased_service',19,16,'2026-10-10 11:00:26'),(31,52,'release',-3,1,'Service package equipment assignment for deceased record #19','deceased_service',19,37,'2026-10-10 11:00:26'),(32,61,'release',-1,1,'Service package equipment assignment for deceased record #19','deceased_service',19,19,'2026-10-10 11:00:26'),(33,62,'release',-1,1,'Service package equipment assignment for deceased record #19','deceased_service',19,20,'2026-10-10 11:00:26'),(34,51,'release',-4,1,'Service package equipment assignment for deceased record #20','deceased_service',20,12,'2026-10-10 11:13:03'),(35,52,'release',-3,1,'Service package equipment assignment for deceased record #20','deceased_service',20,34,'2026-10-10 11:13:03'),(36,61,'release',-1,1,'Service package equipment assignment for deceased record #20','deceased_service',20,18,'2026-10-10 11:13:03'),(37,62,'release',-1,1,'Service package equipment assignment for deceased record #20','deceased_service',20,19,'2026-10-10 11:13:03'),(38,63,'create',0,1,'Added new item: caryl',NULL,NULL,0,'2026-10-10 11:14:10'),(39,63,'stock_in',12,1,'Supplier: kaikai',NULL,NULL,12,'2026-10-10 11:15:01'),(40,63,'stock_metadata_update',0,1,'Updated stock metadata for caryl',NULL,NULL,12,'2026-10-10 11:15:01'),(41,51,'stock_in',4,1,'Equipment returned from movement #9','equipment_movement',9,16,'2026-10-11 01:29:27'),(42,52,'stock_in',3,1,'Equipment returned from movement #10','equipment_movement',10,37,'2026-10-11 01:29:27'),(43,61,'stock_in',1,1,'Equipment returned from movement #11','equipment_movement',11,19,'2026-10-11 01:29:27'),(44,62,'stock_in',1,1,'Equipment returned from movement #12','equipment_movement',12,20,'2026-10-11 01:29:27'),(45,51,'release',-4,1,'Service package equipment assignment for deceased record #21','deceased_service',21,12,'2026-10-11 07:28:31'),(46,52,'release',-3,1,'Service package equipment assignment for deceased record #21','deceased_service',21,34,'2026-10-11 07:28:31'),(47,61,'release',-1,1,'Service package equipment assignment for deceased record #21','deceased_service',21,18,'2026-10-11 07:28:31'),(48,62,'release',-1,1,'Service package equipment assignment for deceased record #21','deceased_service',21,19,'2026-10-11 07:28:31'),(49,51,'release',-4,1,'Service package equipment assignment for deceased record #22','deceased_service',22,8,'2026-10-11 07:36:56'),(50,52,'release',-3,1,'Service package equipment assignment for deceased record #22','deceased_service',22,31,'2026-10-11 07:36:56'),(51,61,'release',-1,1,'Service package equipment assignment for deceased record #22','deceased_service',22,17,'2026-10-11 07:36:56'),(52,62,'release',-1,1,'Service package equipment assignment for deceased record #22','deceased_service',22,18,'2026-10-11 07:36:56'),(53,51,'release',-1,1,'Service package equipment assignment for deceased record #24','deceased_service',24,7,'2026-10-11 13:36:42'),(54,52,'release',-1,1,'Service package equipment assignment for deceased record #24','deceased_service',24,30,'2026-10-11 13:36:42'),(55,61,'release',-1,1,'Service package equipment assignment for deceased record #24','deceased_service',24,16,'2026-10-11 13:36:42'),(56,51,'release',-1,1,'Service package equipment assignment for deceased record #25','deceased_service',25,6,'2026-10-11 13:54:17'),(57,52,'release',-1,1,'Service package equipment assignment for deceased record #25','deceased_service',25,29,'2026-10-11 13:54:17'),(58,61,'release',-1,1,'Service package equipment assignment for deceased record #25','deceased_service',25,15,'2026-10-11 13:54:17'),(59,52,'delete',-29,1,'Deleted item: LED Memorial Candles (box)',NULL,NULL,0,'2026-10-20 17:22:49'),(60,51,'delete',-6,1,'Deleted item: PA System / Speaker Set',NULL,NULL,0,'2026-10-20 17:22:56'),(61,63,'delete',-12,1,'Deleted item: caryl',NULL,NULL,0,'2026-10-20 17:23:00'),(62,62,'delete',-18,1,'Deleted item: jane',NULL,NULL,0,'2026-10-20 17:23:04'),(63,61,'delete',-15,1,'Deleted item: light bulb',NULL,NULL,0,'2026-10-20 17:23:08'),(64,60,'delete',-20,1,'Deleted item: St Gregory',NULL,NULL,0,'2026-10-20 17:34:14'),(65,71,'create',0,1,'Added new item: ORDINARY',NULL,NULL,0,'2026-10-20 19:24:40'),(66,71,'delete',0,1,'Deleted item: ORDINARY',NULL,NULL,0,'2026-10-20 19:24:57'),(67,72,'create',0,1,'Added new item: ORDINARY',NULL,NULL,0,'2026-10-20 19:25:08'),(68,72,'delete',0,1,'Deleted item: ORDINARY',NULL,NULL,0,'2026-10-20 19:29:20'),(69,73,'create',0,1,'Added new item: ORDINARY',NULL,NULL,0,'2026-10-20 19:33:22'),(70,73,'stock_in',10,1,'Supplier: kaikai',NULL,NULL,10,'2026-10-20 19:33:39'),(71,73,'stock_metadata_update',0,1,'Updated stock metadata for ORDINARY',NULL,NULL,10,'2026-10-20 19:33:39'),(72,73,'stock_in',15,1,'Supplier: kakai',NULL,NULL,25,'2026-10-20 19:33:57'),(73,73,'stock_metadata_update',0,1,'Updated stock metadata for ORDINARY',NULL,NULL,25,'2026-10-20 19:33:57'),(74,73,'delete',-25,1,'Deleted item: ORDINARY',NULL,NULL,0,'2026-10-20 19:49:37'),(75,74,'create',0,1,'Added new item: ORDINARY',NULL,NULL,0,'2026-10-20 19:51:36'),(76,74,'stock_in',10,1,'Supplier: dali',NULL,NULL,10,'2026-10-20 19:51:58'),(77,74,'stock_metadata_update',0,1,'Updated stock metadata for ORDINARY',NULL,NULL,10,'2026-10-20 19:51:58'),(78,75,'create',0,1,'Added new item: SPECIAL FLAT',NULL,NULL,0,'2026-10-20 19:52:21'),(79,76,'create',0,1,'Added new item: OMB/OGOY',NULL,NULL,0,'2026-10-20 19:52:39'),(80,77,'create',0,1,'Added new item: JUNIOR PLAIN',NULL,NULL,0,'2026-10-20 19:53:01'),(81,78,'create',0,1,'Added new item: ST. HYACINTH',NULL,NULL,0,'2026-10-20 19:53:37'),(82,79,'create',0,1,'Added new item: ST. DOROTHY',NULL,NULL,0,'2026-10-20 19:54:12'),(83,80,'create',0,1,'Added new item: ST. GREGORY',NULL,NULL,0,'2026-10-20 19:54:37'),(84,81,'create',0,1,'Added new item: ST. CLAIRE',NULL,NULL,0,'2026-10-20 19:54:57'),(85,82,'create',0,1,'Added new item: ST. BERNADETTE',NULL,NULL,0,'2026-10-20 19:55:32'),(86,83,'create',0,1,'Added new item: ST. ANNE',NULL,NULL,0,'2026-10-20 19:55:53'),(87,77,'stock_in',10,1,'Supplier: kakai',NULL,NULL,10,'2026-10-20 19:56:06'),(88,77,'stock_metadata_update',0,1,'Updated stock metadata for JUNIOR PLAIN',NULL,NULL,10,'2026-10-20 19:56:06'),(89,76,'stock_in',10,1,'Supplier: kakai',NULL,NULL,10,'2026-10-20 19:56:22'),(90,76,'stock_metadata_update',0,1,'Updated stock metadata for OMB/OGOY',NULL,NULL,10,'2026-10-20 19:56:22'),(91,75,'stock_in',10,1,'Supplier: kakai',NULL,NULL,10,'2026-10-20 19:56:34'),(92,75,'stock_metadata_update',0,1,'Updated stock metadata for SPECIAL FLAT',NULL,NULL,10,'2026-10-20 19:56:34'),(93,83,'stock_in',10,1,'Supplier: kakai',NULL,NULL,10,'2026-10-20 19:56:45'),(94,83,'stock_metadata_update',0,1,'Updated stock metadata for ST. ANNE',NULL,NULL,10,'2026-10-20 19:56:45'),(95,82,'stock_in',10,1,'Supplier: kakai',NULL,NULL,10,'2026-10-20 19:56:58'),(96,82,'stock_metadata_update',0,1,'Updated stock metadata for ST. BERNADETTE',NULL,NULL,10,'2026-10-20 19:56:58'),(97,81,'stock_in',10,1,'Supplier: kakai',NULL,NULL,10,'2026-10-20 19:57:08'),(98,81,'stock_metadata_update',0,1,'Updated stock metadata for ST. CLAIRE',NULL,NULL,10,'2026-10-20 19:57:08'),(99,79,'stock_in',10,1,'Supplier: kakai',NULL,NULL,10,'2026-10-20 19:57:19'),(100,79,'stock_metadata_update',0,1,'Updated stock metadata for ST. DOROTHY',NULL,NULL,10,'2026-10-20 19:57:19'),(101,80,'stock_in',10,1,'Supplier: kakai',NULL,NULL,10,'2026-10-20 19:57:28'),(102,80,'stock_metadata_update',0,1,'Updated stock metadata for ST. GREGORY',NULL,NULL,10,'2026-10-20 19:57:28'),(103,78,'stock_in',10,1,'Supplier: kakai',NULL,NULL,10,'2026-10-20 19:57:40'),(104,78,'stock_metadata_update',0,1,'Updated stock metadata for ST. HYACINTH',NULL,NULL,10,'2026-10-20 19:57:40'),(105,64,'release',-2,1,'Service package equipment assignment for deceased record #26','deceased_service',26,28,'2026-10-20 20:28:17'),(106,65,'release',-1,1,'Service package equipment assignment for deceased record #26','deceased_service',26,29,'2026-10-20 20:28:17'),(107,66,'release',-2,1,'Service package equipment assignment for deceased record #26','deceased_service',26,28,'2026-10-20 20:28:17'),(108,67,'release',-2,1,'Service package equipment assignment for deceased record #26','deceased_service',26,28,'2026-10-20 20:28:17'),(109,68,'release',-1,1,'Service package equipment assignment for deceased record #26','deceased_service',26,29,'2026-10-20 20:28:17'),(110,64,'release',-1,1,'Service package equipment assignment for deceased record #27','deceased_service',27,27,'2026-10-21 20:50:49'),(111,65,'release',-1,1,'Service package equipment assignment for deceased record #27','deceased_service',27,28,'2026-10-21 20:50:49'),(112,66,'release',-2,1,'Service package equipment assignment for deceased record #27','deceased_service',27,26,'2026-10-21 20:50:49'),(113,67,'release',-2,1,'Service package equipment assignment for deceased record #27','deceased_service',27,26,'2026-10-21 20:50:49'),(114,68,'release',-1,1,'Service package equipment assignment for deceased record #27','deceased_service',27,28,'2026-10-21 20:50:49'),(115,64,'release',-2,1,'Service package equipment assignment for deceased record #29','deceased_service',29,25,'2026-10-26 09:45:19'),(116,65,'release',-1,1,'Service package equipment assignment for deceased record #29','deceased_service',29,27,'2026-10-26 09:45:19'),(117,66,'release',-2,1,'Service package equipment assignment for deceased record #29','deceased_service',29,24,'2026-10-26 09:45:19'),(118,67,'release',-2,1,'Service package equipment assignment for deceased record #29','deceased_service',29,24,'2026-10-26 09:45:19'),(119,68,'release',-1,1,'Service package equipment assignment for deceased record #29','deceased_service',29,27,'2026-10-26 09:45:19'),(120,64,'release',-2,1,'Service package equipment assignment for deceased record #53','deceased_service',53,23,'2026-10-23 01:55:08'),(121,65,'release',-1,1,'Service package equipment assignment for deceased record #53','deceased_service',53,26,'2026-10-23 01:55:08'),(122,66,'release',-2,1,'Service package equipment assignment for deceased record #53','deceased_service',53,22,'2026-10-23 01:55:08'),(123,67,'release',-2,1,'Service package equipment assignment for deceased record #53','deceased_service',53,22,'2026-10-23 01:55:08'),(124,68,'release',-1,1,'Service package equipment assignment for deceased record #53','deceased_service',53,26,'2026-10-23 01:55:08'),(125,64,'release',-2,1,'Service package equipment assignment for deceased record #54','deceased_service',54,21,'2026-10-23 03:00:59'),(126,65,'release',-1,1,'Service package equipment assignment for deceased record #54','deceased_service',54,25,'2026-10-23 03:00:59'),(127,66,'release',-2,1,'Service package equipment assignment for deceased record #54','deceased_service',54,20,'2026-10-23 03:00:59'),(128,67,'release',-2,1,'Service package equipment assignment for deceased record #54','deceased_service',54,20,'2026-10-23 03:00:59'),(129,68,'release',-1,1,'Service package equipment assignment for deceased record #54','deceased_service',54,25,'2026-10-23 03:00:59');
/*!40000 ALTER TABLE `inventory_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notification_reads`
--

DROP TABLE IF EXISTS `notification_reads`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notification_reads` (
  `notification_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `read_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`notification_id`,`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notification_reads`
--

LOCK TABLES `notification_reads` WRITE;
/*!40000 ALTER TABLE `notification_reads` DISABLE KEYS */;
INSERT INTO `notification_reads` VALUES (1,1,'2026-09-01 14:41:29'),(1,38,'2026-09-28 10:02:30'),(2,1,'2026-09-01 14:41:29'),(2,38,'2026-09-28 10:02:30'),(3,1,'2026-08-31 00:49:01'),(3,38,'2026-09-28 10:02:30'),(3,39,'2026-09-28 16:53:48'),(5,1,'2026-09-01 14:41:29'),(5,38,'2026-09-28 10:02:30'),(6,1,'2026-09-01 14:41:29'),(6,38,'2026-09-28 10:02:30'),(7,1,'2026-09-01 14:41:29'),(7,38,'2026-09-28 10:02:30'),(8,1,'2026-09-01 14:41:29'),(8,38,'2026-09-28 10:02:30'),(9,1,'2026-09-01 14:41:29'),(9,38,'2026-09-28 10:02:30'),(9,39,'2026-09-28 16:53:32'),(10,1,'2026-09-01 14:41:29'),(10,38,'2026-09-28 10:02:30'),(11,1,'2026-09-01 14:41:29'),(11,38,'2026-09-28 10:02:30'),(12,1,'2026-09-17 14:01:09'),(12,38,'2026-09-28 10:02:30'),(13,1,'2026-09-28 11:42:43'),(13,38,'2026-09-28 10:02:30'),(14,1,'2026-09-28 11:42:42'),(14,38,'2026-09-28 10:02:30'),(15,1,'2026-09-28 11:08:39'),(15,38,'2026-09-28 10:02:30'),(16,1,'2026-09-28 16:51:58'),(16,39,'2026-09-28 16:53:23'),(17,1,'2026-09-28 18:38:15'),(19,1,'2026-09-28 18:38:12'),(20,1,'2026-09-28 17:06:14'),(21,1,'2026-09-28 18:38:09'),(21,39,'2026-09-28 17:23:08'),(22,1,'2026-10-22 03:20:15'),(23,1,'2026-10-22 03:20:15'),(24,1,'2026-09-29 11:33:50'),(25,1,'2026-09-29 14:11:16'),(26,1,'2026-10-22 03:20:15'),(27,1,'2026-10-06 20:27:03'),(28,1,'2026-10-22 03:20:15'),(29,1,'2026-10-22 03:20:15'),(30,1,'2026-10-22 03:20:15'),(31,1,'2026-10-22 03:20:15'),(32,1,'2026-10-22 03:20:15'),(33,1,'2026-10-22 03:20:15'),(34,1,'2026-10-22 03:20:15'),(35,1,'2026-10-22 03:20:15'),(36,1,'2026-10-22 03:20:15'),(37,1,'2026-10-22 03:20:15'),(38,1,'2026-10-22 03:20:15'),(39,1,'2026-10-22 03:20:15'),(40,1,'2026-10-22 03:20:15'),(41,1,'2026-10-22 03:20:15'),(42,1,'2026-10-22 03:20:15'),(43,1,'2026-10-22 03:20:15'),(44,1,'2026-10-22 03:20:15'),(45,1,'2026-10-22 03:20:15'),(46,1,'2026-10-22 03:20:15'),(47,1,'2026-10-22 03:20:15'),(48,1,'2026-10-22 03:20:15'),(49,1,'2026-10-22 03:20:15'),(50,1,'2026-10-22 03:20:15'),(51,1,'2026-10-22 03:20:15'),(52,1,'2026-10-22 03:20:15'),(53,1,'2026-10-22 03:20:15'),(54,1,'2026-10-22 03:20:15'),(55,1,'2026-10-22 03:20:15'),(56,1,'2026-10-22 03:20:16'),(57,1,'2026-10-22 03:20:16'),(58,1,'2026-10-22 03:20:16'),(59,1,'2026-10-22 03:20:16'),(60,1,'2026-10-22 03:20:16'),(61,1,'2026-10-22 03:20:16'),(62,1,'2026-10-22 03:20:16'),(63,1,'2026-10-22 03:20:16'),(64,1,'2026-10-22 03:20:16'),(65,1,'2026-10-22 03:20:16'),(66,1,'2026-10-22 03:20:16'),(67,1,'2026-10-22 03:20:16'),(68,1,'2026-10-22 03:20:16'),(69,1,'2026-10-22 03:20:16'),(70,1,'2026-10-22 03:20:16'),(71,1,'2026-10-22 03:20:16'),(72,1,'2026-10-22 03:20:16'),(73,1,'2026-10-22 03:20:16'),(74,1,'2026-10-22 03:20:16'),(75,1,'2026-10-22 03:20:16'),(76,1,'2026-10-22 03:20:16'),(77,1,'2026-10-22 03:20:16'),(78,1,'2026-10-22 03:20:16'),(79,1,'2026-10-22 03:20:16'),(80,1,'2026-10-22 03:20:16'),(81,1,'2026-10-22 03:20:16'),(82,1,'2026-10-22 03:20:16'),(83,1,'2026-10-22 03:20:16'),(84,1,'2026-10-22 03:20:16'),(85,1,'2026-10-22 03:20:16'),(86,1,'2026-10-22 03:20:16'),(87,1,'2026-10-22 03:20:16'),(88,1,'2026-10-22 03:20:16'),(89,1,'2026-10-22 03:20:16'),(90,1,'2026-10-22 03:20:16'),(91,1,'2026-10-22 03:20:16'),(92,1,'2026-10-22 03:20:16'),(94,1,'2026-10-22 03:20:16'),(96,1,'2026-10-22 03:20:16'),(98,1,'2026-10-22 03:20:16'),(99,1,'2026-10-22 03:20:16'),(100,1,'2026-10-22 03:20:16'),(101,1,'2026-10-22 03:20:16'),(102,1,'2026-10-22 03:20:16'),(103,1,'2026-10-22 03:20:16'),(104,1,'2026-10-22 03:20:16'),(105,1,'2026-10-22 03:20:16'),(106,1,'2026-10-22 03:20:16'),(107,1,'2026-10-22 03:20:16'),(108,1,'2026-10-22 03:20:16'),(109,1,'2026-10-22 03:20:16'),(110,1,'2026-10-22 03:20:16'),(111,1,'2026-10-22 03:20:16'),(112,1,'2026-10-22 03:20:16'),(113,1,'2026-10-22 03:20:16'),(114,1,'2026-10-22 03:20:16'),(115,1,'2026-10-22 03:20:16'),(116,1,'2026-10-22 03:20:16'),(117,1,'2026-10-22 03:20:16'),(118,1,'2026-10-22 03:20:16'),(119,1,'2026-10-22 03:20:16'),(120,1,'2026-10-22 03:20:16'),(121,1,'2026-10-22 03:20:16'),(122,1,'2026-10-22 03:20:16'),(123,1,'2026-10-22 03:20:16'),(124,1,'2026-10-22 03:20:16'),(125,1,'2026-10-22 03:20:16'),(126,1,'2026-10-22 03:20:16'),(127,1,'2026-10-22 03:20:16'),(128,1,'2026-10-22 03:20:16'),(129,1,'2026-10-22 03:20:16'),(130,1,'2026-10-22 03:20:16'),(131,1,'2026-10-22 03:20:16'),(132,1,'2026-10-22 03:20:16'),(133,1,'2026-10-22 03:20:16'),(134,1,'2026-10-22 03:20:16'),(135,1,'2026-10-22 03:20:16'),(136,1,'2026-10-22 03:20:16'),(137,1,'2026-10-22 03:20:16'),(138,1,'2026-10-22 03:20:16'),(139,1,'2026-10-22 03:20:16'),(140,1,'2026-10-22 03:20:16'),(141,1,'2026-10-22 03:20:16'),(142,1,'2026-10-22 03:20:16'),(143,1,'2026-10-22 03:20:16'),(144,1,'2026-10-22 03:20:16'),(145,1,'2026-10-22 03:20:16'),(146,1,'2026-10-22 03:20:16'),(147,1,'2026-10-22 03:20:16'),(148,1,'2026-10-22 03:20:16'),(149,1,'2026-10-22 03:20:16'),(150,1,'2026-10-22 03:20:16'),(151,1,'2026-10-22 03:20:16'),(152,1,'2026-10-22 03:20:16'),(153,1,'2026-10-22 03:20:16'),(154,1,'2026-10-22 03:20:16'),(155,1,'2026-10-22 03:20:16'),(156,1,'2026-10-22 03:20:16'),(157,1,'2026-10-22 03:20:16'),(158,1,'2026-10-22 03:20:16'),(159,1,'2026-10-22 03:20:16'),(160,1,'2026-10-22 03:20:16'),(161,1,'2026-10-22 03:20:16'),(162,1,'2026-10-22 03:20:16'),(163,1,'2026-10-22 03:20:16'),(164,1,'2026-10-22 03:20:16'),(165,1,'2026-10-22 03:20:16'),(166,1,'2026-10-22 03:20:16'),(167,1,'2026-10-22 03:20:16'),(168,1,'2026-10-22 03:20:16'),(169,1,'2026-10-22 03:20:16'),(200,1,'2026-10-28 18:18:01'),(213,1,'2026-10-22 22:08:45');
/*!40000 ALTER TABLE `notification_reads` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` varchar(40) NOT NULL DEFAULT 'reservation',
  `title` varchar(255) NOT NULL,
  `message` text DEFAULT NULL,
  `reservation_id` int(11) DEFAULT NULL,
  `target_staff_id` int(11) DEFAULT NULL COMMENT 'NULL = broadcast to all staff with notify_reservations=1',
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_notif_target` (`target_staff_id`),
  KEY `idx_notif_reservation` (`reservation_id`)
) ENGINE=InnoDB AUTO_INCREMENT=287 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
INSERT INTO `notifications` VALUES (1,'reservation','New reservation: few','Created new reservation for few — Memorial Service on May 8, 2003',255,NULL,0,'2026-08-29 09:13:18'),(2,'reservation','New reservation: dwdq','Created new reservation for dwdq — Graveside Service on Mar 8, 2026',256,NULL,0,'2026-08-30 23:52:00'),(3,'approval','Reservation change needs approval','A update request for dwdq\'s reservation needs Admin approval.',256,NULL,0,'2026-08-31 00:48:27'),(4,'reservation','Change request approved','Your update request for reservation #256 was approved by an Admin.',256,29,0,'2026-08-31 00:49:19'),(5,'reservation','Reservation updated: fkomg','Reservation details for fkomg were updated.',254,NULL,0,'2026-09-01 11:45:26'),(6,'reservation','New reservation: Chemy Sanchez','Created new reservation for Chemy Sanchez — Pick-up: Home — Cogon on Sep 1, 2026',257,NULL,0,'2026-09-01 14:07:29'),(7,'reservation','New reservation: rennr','Created new reservation for rennr — Pick-up: Home — Carinugan Balulang on Sep 1, 2026',258,NULL,0,'2026-09-01 14:23:08'),(8,'reservation','Reservation updated: rennr','Reservation details for rennr were updated.',258,NULL,0,'2026-09-01 14:24:26'),(9,'reservation','Reservation updated: rennr','Reservation details for rennr were updated.',258,NULL,0,'2026-09-01 14:25:18'),(10,'reservation','Reservation updated: rennr','Reservation details for rennr were updated.',258,NULL,0,'2026-09-01 14:25:30'),(11,'reservation','Reservation updated: Santos','Reservation details for Santos were updated.',1,NULL,0,'2026-09-01 14:40:10'),(12,'reservation','New reservation: junjun','Created new reservation for junjun — Pick-up: Home — Carinugan, Balulang on Sep 1, 2026',259,NULL,0,'2026-09-01 15:05:44'),(13,'reservation','New reservation: Chemy Sanchez','Created new reservation for Chemy Sanchez — Pick-up: Hospital — Madonna on Sep 21, 2026',260,NULL,0,'2026-09-21 20:44:42'),(14,'reservation','New reservation: Ronie Sia','Created new reservation for Ronie Sia — Pick-up: Home — Macasandig on Sep 22, 2026',261,NULL,0,'2026-09-22 20:39:45'),(15,'reservation','New reservation: Chi Na','Created new reservation for Chi Na — Pick-up: Hospital — Madonna and Child Hospital on Sep 22, 2026',262,NULL,0,'2026-09-22 21:07:00'),(16,'reservation','New reservation: Huro Nism','Created new reservation for Huro Nism — Pick-up: Hospital — CUMC on Sep 28, 2026',263,NULL,0,'2026-09-28 16:47:36'),(17,'approval','Reservation change needs approval','A update request for Huro Nism\'s reservation needs Admin approval.',263,NULL,0,'2026-09-28 16:54:42'),(18,'reservation','Change request approved','Your update request for reservation #263 was approved by an Admin.',263,39,0,'2026-09-28 16:55:29'),(19,'approval','Reservation change needs approval','A update request for Huroko Nism\'s reservation needs Admin approval.',263,NULL,0,'2026-09-28 16:57:43'),(20,'approval','Reservation change needs approval','A update request for Huroko Nism\'s reservation needs Admin approval.',263,NULL,0,'2026-09-28 16:57:57'),(21,'billing','Fully paid: Koziak Lino Sanchez','SOA-000005 has been fully settled.',NULL,NULL,0,'2026-09-28 17:20:55'),(22,'inventory','Low stock alert: Biohazard Waste Bags (pk20)','Biohazard Waste Bags (pk20) has 11 unit(s) left (minimum 20).',NULL,NULL,0,'2026-09-29 09:57:28'),(23,'inventory','Out of stock: Biohazard Waste Bags (pk20)','Biohazard Waste Bags (pk20) (Hygiene & Sanitation) is now out of stock.',NULL,NULL,0,'2026-09-29 10:03:03'),(24,'billing','Fully paid: junjun','SOA-000003 has been fully settled.',NULL,NULL,0,'2026-09-29 10:16:41'),(25,'billing','Fully paid: Mary Sanchez','SOA-000010 has been fully settled.',NULL,NULL,0,'2026-09-29 13:29:56'),(26,'reservation','New reservation: Coco','Created new reservation for Coco — Pick-up: Home — Balulang on Sep 30, 2026',264,NULL,0,'2026-09-30 12:35:25'),(27,'reservation','New reservation: Angel Keme','Created new reservation for Angel Keme — Pick-up: Home — opolnism on Oct 6, 2026',265,NULL,0,'2026-10-06 19:31:04'),(28,'registry','Registry updated','Juan Dela Cruz created a deceased registry record',NULL,NULL,0,'2026-10-06 20:04:56'),(29,'schedule','Schedule updated','Created new schedule for Angel Keme — Chapel B (Garden View) on Oct 6, 2026',NULL,NULL,0,'2026-10-06 20:27:34'),(30,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-06 20:57:08'),(31,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-06 20:59:26'),(32,'schedule','Schedule updated','Checked in chapel usage for schedule #21',NULL,NULL,0,'2026-10-06 21:02:05'),(33,'schedule','Schedule updated','Created new schedule for rnenrnre — Chapel B (Garden View) on Sep 1, 2026',NULL,NULL,0,'2026-10-06 21:04:03'),(34,'schedule','Schedule updated','Checked out room usage for schedule #21',NULL,NULL,0,'2026-10-06 22:36:52'),(35,'reservation','New reservation: Mama Cita','Created new reservation for Mama Cita — Pick-up: Home — Pagatpat CDOC on Oct 9, 2026',266,NULL,0,'2026-10-09 15:28:23'),(36,'registry','Registry updated','Juan Dela Cruz created a deceased registry record',NULL,NULL,0,'2026-10-09 15:46:26'),(37,'schedule','Schedule updated','Created new schedule for Mama Cita — Room A on Oct 9, 2026',NULL,NULL,0,'2026-10-09 15:49:31'),(38,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-09 15:52:03'),(39,'reservation','New reservation: Sun burn','Created new reservation for Sun burn — Pick-up: Home — Bulua on Oct 10, 2026',267,NULL,0,'2026-10-10 09:52:05'),(40,'inventory','Inventory updated','Restocked 5 unit(s) of item #58 from Huror',NULL,NULL,0,'2026-10-10 09:55:44'),(41,'registry','Registry updated','Juan Dela Cruz created a deceased registry record',NULL,NULL,0,'2026-10-10 09:57:41'),(42,'inventory','Inventory updated','Restocked 10 unit(s) of item #52 from hilo',NULL,NULL,0,'2026-10-10 10:02:30'),(43,'inventory','Inventory updated','Restocked 10 unit(s) of item #51 from hilo',NULL,NULL,0,'2026-10-10 10:02:43'),(44,'inventory','Inventory updated','Restocked 10 unit(s) of item #61 from Lira',NULL,NULL,0,'2026-10-10 10:02:54'),(45,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-10 10:45:13'),(46,'inventory','Out of stock: jane','jane (Chapel Equipment) is now out of stock.',NULL,NULL,0,'2026-10-10 17:25:56'),(47,'inventory','Inventory updated','Juan Dela Cruz added inventory item: jane',NULL,NULL,0,'2026-10-10 17:25:56'),(48,'inventory','Inventory updated','Restocked 21 unit(s) of item #62 from kaikai',NULL,NULL,0,'2026-10-10 17:34:55'),(49,'reservation','New reservation: kneme','Created new reservation for kneme — Pick-up: Home — iponan on Oct 10, 2026',268,NULL,0,'2026-10-10 18:54:17'),(50,'registry','Registry updated','Juan Dela Cruz created a deceased registry record',NULL,NULL,0,'2026-10-10 18:55:28'),(51,'registry','Registry updated','Juan Dela Cruz deleted a deceased registry record',NULL,NULL,0,'2026-10-10 18:56:00'),(52,'reservation','New reservation: Juan Carlos Santos','Created new reservation for Juan Carlos Santos — Pick-up: Home — James L. Gordon Memorial Hospital, Olongapo City on Oct 10, 2026',269,NULL,0,'2026-10-10 18:58:40'),(53,'registry','Registry updated','Juan Dela Cruz created a deceased registry record',NULL,NULL,0,'2026-10-10 19:00:26'),(54,'schedule','Schedule updated','Created new schedule for Juan Carlos Santos — Room D on Oct 10, 2026',NULL,NULL,0,'2026-10-10 19:01:12'),(55,'reservation','New reservation: kkk','Created new reservation for kkk — Pick-up: Home — iponan on Oct 10, 2026',270,NULL,0,'2026-10-10 19:11:04'),(56,'registry','Registry updated','Juan Dela Cruz created a deceased registry record',NULL,NULL,0,'2026-10-10 19:13:03'),(57,'inventory','Out of stock: caryl','caryl (Chapel Equipment) is now out of stock.',NULL,NULL,0,'2026-10-10 19:14:10'),(58,'inventory','Inventory updated','Juan Dela Cruz added inventory item: caryl',NULL,NULL,0,'2026-10-10 19:14:10'),(59,'inventory','Inventory updated','Restocked 12 unit(s) of item #63 from kaikai',NULL,NULL,0,'2026-10-10 19:15:01'),(60,'schedule','Schedule updated','Checked in chapel usage for schedule #24',NULL,NULL,0,'2026-10-10 20:37:23'),(61,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-10 20:50:16'),(62,'billing','Billing updated','Updated payment account Payment account updated: SOA-000013 for Manding',NULL,NULL,0,'2026-10-10 20:53:01'),(63,'billing','Billing updated','Recorded a Cash payment of ₱50,000.00 on SOA-000013',NULL,NULL,0,'2026-10-10 20:54:10'),(64,'schedule','Schedule updated','Checked out chapel usage for schedule #24',NULL,NULL,0,'2026-10-11 09:34:38'),(65,'billing','Billing updated','Recorded a Installment payment of ₱30,000.00 on SOA-000012',NULL,NULL,0,'2026-10-11 13:23:08'),(66,'reservation','New reservation: Limbo Agiman','Created new reservation for Limbo Agiman — Pick-up: Hospital — Polymedic Plaza on Oct 11, 2026',271,NULL,0,'2026-10-11 15:08:34'),(67,'registry','Registry updated','Juan Dela Cruz created a deceased registry record',NULL,NULL,0,'2026-10-11 15:28:31'),(68,'schedule','Schedule updated','Created new schedule for Limbo Agiman — Room A on Oct 11, 2026',NULL,NULL,0,'2026-10-11 15:30:17'),(69,'schedule','Schedule updated','Checked in chapel usage for schedule #25',NULL,NULL,0,'2026-10-11 15:34:23'),(70,'schedule','Schedule updated','Checked out chapel usage for schedule #25',NULL,NULL,0,'2026-10-11 15:34:27'),(71,'reservation','New reservation: Limbo Agiman','Created new reservation for Limbo Agiman — Pick-up: Hospital — Polymedic Plaza on Oct 11, 2026',272,NULL,0,'2026-10-11 15:35:50'),(72,'registry','Registry updated','Juan Dela Cruz created a deceased registry record',NULL,NULL,0,'2026-10-11 15:36:56'),(73,'schedule','Schedule updated','Set chapel #1 status to Fully Booked',NULL,NULL,0,'2026-10-11 15:39:35'),(74,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-11 15:43:57'),(75,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-11 15:47:26'),(76,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-11 15:47:32'),(77,'schedule','Schedule updated','Set chapel #1 status to Available',NULL,NULL,0,'2026-10-11 15:47:40'),(78,'reservation','Reservation updated','Updated reservation #271 status to cancelled (Admin override within 30-minute lockout window)',NULL,NULL,0,'2026-10-11 15:55:44'),(79,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-11 16:18:08'),(80,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-11 16:20:44'),(81,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-11 17:27:08'),(82,'schedule','Schedule updated','Created new schedule for Limbo Agiman — Room A on Oct 11, 2026',NULL,NULL,0,'2026-10-11 18:11:27'),(83,'schedule','Schedule updated','Checked in chapel usage for schedule #26',NULL,NULL,0,'2026-10-11 18:17:01'),(84,'schedule','Schedule updated','Marked extended status for schedule #26',NULL,NULL,0,'2026-10-11 18:20:28'),(85,'schedule','Schedule updated','Cleared extended status for schedule #26',NULL,NULL,0,'2026-10-11 18:20:36'),(86,'schedule','Schedule updated','Checked out chapel usage for schedule #26',NULL,NULL,0,'2026-10-11 18:20:49'),(87,'reservation','New reservation: You Are','Created new reservation for You Are — Pick-up: Hospital — Polymedic Plaza on Oct 11, 2026',273,NULL,0,'2026-10-11 18:32:07'),(88,'reservation','New reservation: What I Am','Created new reservation for What I Am — Pick-up: Home — Singapore, Balulang, CDOC on Oct 11, 2026',274,NULL,0,'2026-10-11 18:53:18'),(89,'reservation','New reservation: To Everyone','Created new reservation for To Everyone — Pick-up: Hospital — Polymedic Plaza on Oct 11, 2026',275,NULL,0,'2026-10-11 19:00:28'),(90,'registry','Registry updated','Administrative Staff requested approval to update a deceased registry record',NULL,NULL,0,'2026-10-11 19:20:12'),(91,'registry','Registry updated','Administrative Staff requested approval to update a deceased registry record',NULL,NULL,0,'2026-10-11 19:20:27'),(92,'reservation','Reservation updated','Approved reservation change request #3 (reservation #263)',NULL,NULL,0,'2026-10-11 19:21:23'),(93,'reservation','Change request approved','Your update request for reservation #263 was approved by an Admin.',263,39,0,'2026-10-11 19:21:23'),(94,'reservation','Reservation updated','Approved reservation change request #4 (reservation #263)',NULL,NULL,0,'2026-10-11 19:21:28'),(95,'reservation','Change request approved','Your update request for reservation #263 was approved by an Admin.',263,39,0,'2026-10-11 19:21:28'),(96,'approval','Approval updated','Approved deceased_registry update request #2',NULL,NULL,0,'2026-10-11 19:22:54'),(97,'approval','Change request approved','Your update request for deceased_registry record #22 was approved and applied.',22,39,0,'2026-10-11 19:22:54'),(98,'reservation','New reservation: Please Po','Created new reservation for Please Po — Pick-up: Hospital — Provincial Hospital on Oct 11, 2026',276,NULL,0,'2026-10-11 20:34:50'),(99,'registry','Registry updated','Juan Dela Cruz created a deceased registry record',NULL,NULL,0,'2026-10-11 21:19:29'),(100,'registry','Registry updated','Juan Dela Cruz created a deceased registry record',NULL,NULL,0,'2026-10-11 21:36:42'),(101,'registry','Registry updated','Juan Dela Cruz created a deceased registry record',NULL,NULL,0,'2026-10-11 21:54:17'),(102,'reservation','Reservation updated','Updated reservation #268 status to cancelled (Admin override within 30-minute lockout window)',NULL,NULL,0,'2026-10-11 22:01:14'),(103,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-20 14:52:23'),(104,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-20 14:52:38'),(105,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-20 15:04:25'),(106,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-20 15:04:39'),(107,'inventory','Inventory updated','Juan Dela Cruz deleted inventory item: LED Memorial Candles (box)',NULL,NULL,0,'2026-10-21 01:22:49'),(108,'inventory','Inventory updated','Juan Dela Cruz deleted inventory item: PA System / Speaker Set',NULL,NULL,0,'2026-10-21 01:22:56'),(109,'inventory','Inventory updated','Juan Dela Cruz deleted inventory item: caryl',NULL,NULL,0,'2026-10-21 01:23:00'),(110,'inventory','Inventory updated','Juan Dela Cruz deleted inventory item: jane',NULL,NULL,0,'2026-10-21 01:23:04'),(111,'inventory','Inventory updated','Juan Dela Cruz deleted inventory item: light bulb',NULL,NULL,0,'2026-10-21 01:23:08'),(112,'inventory','Inventory updated','Juan Dela Cruz deleted inventory item: St Gregory',NULL,NULL,0,'2026-10-21 01:34:14'),(113,'reservation','New reservation: daniel','Created new reservation for daniel — Pick-up: Hospital — polymedic plaza (kausawagan) on Oct 21, 2026',277,NULL,0,'2026-10-21 02:37:16'),(114,'reservation','Reservation updated','Updated reservation #277 for daniel (Admin override within 30-minute lockout window)',NULL,NULL,0,'2026-10-21 02:49:45'),(115,'reservation','Reservation updated: daniel','Reservation details for daniel were updated.',277,NULL,0,'2026-10-21 02:49:45'),(116,'inventory','Out of stock: ORDINARY','ORDINARY (Casket) is now out of stock.',NULL,NULL,0,'2026-10-21 03:24:40'),(117,'inventory','Inventory updated','Juan Dela Cruz added inventory item: ORDINARY',NULL,NULL,0,'2026-10-21 03:24:40'),(118,'inventory','Inventory updated','Juan Dela Cruz deleted inventory item: ORDINARY',NULL,NULL,0,'2026-10-21 03:24:57'),(119,'inventory','Out of stock: ORDINARY','ORDINARY (Casket) is now out of stock.',NULL,NULL,0,'2026-10-21 03:25:08'),(120,'inventory','Inventory updated','Juan Dela Cruz added inventory item: ORDINARY',NULL,NULL,0,'2026-10-21 03:25:08'),(121,'inventory','Inventory updated','Juan Dela Cruz deleted inventory item: ORDINARY',NULL,NULL,0,'2026-10-21 03:29:20'),(122,'inventory','Out of stock: ORDINARY','ORDINARY (Casket) is now out of stock.',NULL,NULL,0,'2026-10-21 03:33:22'),(123,'inventory','Inventory updated','Juan Dela Cruz added inventory item: ORDINARY',NULL,NULL,0,'2026-10-21 03:33:22'),(124,'inventory','Inventory updated','Restocked 10 unit(s) of item #73 from kaikai',NULL,NULL,0,'2026-10-21 03:33:39'),(125,'inventory','Inventory updated','Restocked 15 unit(s) of item #73 from kakai',NULL,NULL,0,'2026-10-21 03:33:57'),(126,'inventory','Inventory updated','Juan Dela Cruz deleted inventory item: ORDINARY',NULL,NULL,0,'2026-10-21 03:49:37'),(127,'inventory','Out of stock: ORDINARY','ORDINARY (Casket) is now out of stock.',NULL,NULL,0,'2026-10-21 03:51:36'),(128,'inventory','Inventory updated','Juan Dela Cruz added inventory item: ORDINARY',NULL,NULL,0,'2026-10-21 03:51:36'),(129,'inventory','Inventory updated','Restocked 10 unit(s) of item #74 from dali',NULL,NULL,0,'2026-10-21 03:51:58'),(130,'inventory','Out of stock: SPECIAL FLAT','SPECIAL FLAT (Casket) is now out of stock.',NULL,NULL,0,'2026-10-21 03:52:21'),(131,'inventory','Inventory updated','Juan Dela Cruz added inventory item: SPECIAL FLAT',NULL,NULL,0,'2026-10-21 03:52:21'),(132,'inventory','Out of stock: OMB/OGOY','OMB/OGOY (Casket) is now out of stock.',NULL,NULL,0,'2026-10-21 03:52:39'),(133,'inventory','Inventory updated','Juan Dela Cruz added inventory item: OMB/OGOY',NULL,NULL,0,'2026-10-21 03:52:39'),(134,'inventory','Out of stock: JUNIOR PLAIN','JUNIOR PLAIN (Casket) is now out of stock.',NULL,NULL,0,'2026-10-21 03:53:01'),(135,'inventory','Inventory updated','Juan Dela Cruz added inventory item: JUNIOR PLAIN',NULL,NULL,0,'2026-10-21 03:53:01'),(136,'inventory','Out of stock: ST. HYACINTH','ST. HYACINTH (Casket) is now out of stock.',NULL,NULL,0,'2026-10-21 03:53:37'),(137,'inventory','Inventory updated','Juan Dela Cruz added inventory item: ST. HYACINTH',NULL,NULL,0,'2026-10-21 03:53:37'),(138,'inventory','Out of stock: ST. DOROTHY','ST. DOROTHY (Casket) is now out of stock.',NULL,NULL,0,'2026-10-21 03:54:12'),(139,'inventory','Inventory updated','Juan Dela Cruz added inventory item: ST. DOROTHY',NULL,NULL,0,'2026-10-21 03:54:12'),(140,'inventory','Out of stock: ST. GREGORY','ST. GREGORY (Casket) is now out of stock.',NULL,NULL,0,'2026-10-21 03:54:37'),(141,'inventory','Inventory updated','Juan Dela Cruz added inventory item: ST. GREGORY',NULL,NULL,0,'2026-10-21 03:54:37'),(142,'inventory','Out of stock: ST. CLAIRE','ST. CLAIRE (Casket) is now out of stock.',NULL,NULL,0,'2026-10-21 03:54:57'),(143,'inventory','Inventory updated','Juan Dela Cruz added inventory item: ST. CLAIRE',NULL,NULL,0,'2026-10-21 03:54:57'),(144,'inventory','Out of stock: ST. BERNADETTE','ST. BERNADETTE (Casket) is now out of stock.',NULL,NULL,0,'2026-10-21 03:55:32'),(145,'inventory','Inventory updated','Juan Dela Cruz added inventory item: ST. BERNADETTE',NULL,NULL,0,'2026-10-21 03:55:32'),(146,'inventory','Out of stock: ST. ANNE','ST. ANNE (Casket) is now out of stock.',NULL,NULL,0,'2026-10-21 03:55:53'),(147,'inventory','Inventory updated','Juan Dela Cruz added inventory item: ST. ANNE',NULL,NULL,0,'2026-10-21 03:55:53'),(148,'inventory','Inventory updated','Restocked 10 unit(s) of item #77 from kakai',NULL,NULL,0,'2026-10-21 03:56:06'),(149,'inventory','Inventory updated','Restocked 10 unit(s) of item #76 from kakai',NULL,NULL,0,'2026-10-21 03:56:22'),(150,'inventory','Inventory updated','Restocked 10 unit(s) of item #75 from kakai',NULL,NULL,0,'2026-10-21 03:56:34'),(151,'inventory','Inventory updated','Restocked 10 unit(s) of item #83 from kakai',NULL,NULL,0,'2026-10-21 03:56:45'),(152,'inventory','Inventory updated','Restocked 10 unit(s) of item #82 from kakai',NULL,NULL,0,'2026-10-21 03:56:58'),(153,'inventory','Inventory updated','Restocked 10 unit(s) of item #81 from kakai',NULL,NULL,0,'2026-10-21 03:57:08'),(154,'inventory','Inventory updated','Restocked 10 unit(s) of item #79 from kakai',NULL,NULL,0,'2026-10-21 03:57:19'),(155,'inventory','Inventory updated','Restocked 10 unit(s) of item #80 from kakai',NULL,NULL,0,'2026-10-21 03:57:28'),(156,'inventory','Inventory updated','Restocked 10 unit(s) of item #78 from kakai',NULL,NULL,0,'2026-10-21 03:57:40'),(157,'registry','Registry updated','Juan Dela Cruz created a deceased registry record',NULL,NULL,0,'2026-10-21 04:28:17'),(158,'schedule','Schedule updated','Set chapel #3 status to Fully Booked',NULL,NULL,0,'2026-10-21 04:37:51'),(159,'schedule','Schedule updated','Set chapel #3 status to Available',NULL,NULL,0,'2026-10-21 04:37:54'),(160,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-21 04:39:01'),(161,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-21 04:39:42'),(162,'schedule','Schedule updated','Created new schedule for daniel — Room C on Oct 20, 2026',NULL,NULL,0,'2026-10-21 04:49:40'),(163,'schedule','Schedule updated','Updated schedule #27 (status: confirmed)',NULL,NULL,0,'2026-10-21 04:49:56'),(164,'schedule','Schedule updated','Checked in chapel usage for schedule #27',NULL,NULL,0,'2026-10-21 09:53:29'),(165,'schedule','Schedule updated','Checked in chapel usage for schedule #27',NULL,NULL,0,'2026-10-21 09:53:29'),(166,'schedule','Schedule updated','Marked extended status for schedule #27',NULL,NULL,0,'2026-10-21 09:53:34'),(167,'schedule','Schedule updated','Updated schedule #101 (status: confirmed) — Approved extension: Approved test request',NULL,NULL,0,'2026-10-22 03:13:57'),(168,'schedule','Schedule updated','Updated schedule #101 (status: confirmed) — Approved extension: Approved test request',NULL,NULL,0,'2026-10-22 03:14:12'),(169,'schedule','Schedule updated','Updated schedule #101 (status: confirmed) — Approved extension: Approved test request',NULL,NULL,0,'2026-10-22 03:15:18'),(170,'schedule','Schedule updated','Updated schedule #101 (status: confirmed) — Approved extension: Approved test request',NULL,NULL,0,'2026-10-22 03:25:16'),(171,'schedule','Schedule updated','Created new schedule for To Everyone — Room A on Oct 22, 2026',NULL,NULL,0,'2026-10-22 03:28:35'),(172,'schedule','Schedule updated','Set chapel #1 status to Fully Booked',NULL,NULL,0,'2026-10-22 03:30:14'),(173,'schedule','Schedule updated','Set chapel #1 status to Available',NULL,NULL,0,'2026-10-22 03:30:17'),(174,'schedule','Schedule updated','Updated schedule #101 (status: confirmed) — Approved extension: Approved test request',NULL,NULL,0,'2026-10-22 03:39:09'),(175,'schedule','Schedule updated','Updated schedule #101 (status: confirmed) — Approved extension: Approved test request',NULL,NULL,0,'2026-10-22 03:43:07'),(176,'reservation','New reservation: adan','Created new reservation for adan — Pick-up: Home — igpit on Oct 22, 2026',278,NULL,0,'2026-10-22 04:27:25'),(177,'reservation','Reservation updated','Updated reservation #278 for adan (Admin override within 30-minute lockout window)',NULL,NULL,0,'2026-10-22 04:27:45'),(178,'reservation','Reservation updated: adan','Reservation details for adan were updated.',278,NULL,0,'2026-10-22 04:27:45'),(179,'schedule','Schedule updated','Updated schedule #101 (status: confirmed) — Approved extension: Approved test request',NULL,NULL,0,'2026-10-22 04:47:20'),(180,'registry','Registry updated','Juan Dela Cruz created a deceased registry record',NULL,NULL,0,'2026-10-22 04:50:49'),(181,'schedule','Schedule updated','Created new schedule for adan — Room A on Oct 22, 2026',NULL,NULL,0,'2026-10-22 04:51:12'),(182,'schedule','Schedule updated','Created new schedule for hello — Room F on Oct 26, 2026',NULL,NULL,0,'2026-10-26 08:43:22'),(183,'schedule','Schedule updated','Updated schedule #30 (status: confirmed) — Admin override after the 30-minute editing window',NULL,NULL,0,'2026-10-26 09:39:08'),(184,'schedule','Schedule updated','Updated schedule #30 (status: completed) — Admin override after the 30-minute editing window',NULL,NULL,0,'2026-10-26 09:39:17'),(185,'reservation','New reservation: client1test','Created new reservation for client1test — Pick-up: Home — iponan on Oct 26, 2026',279,NULL,0,'2026-10-26 16:59:39'),(186,'reservation','Reservation updated','Marked test one tester (reservation #279) as picked up',NULL,NULL,0,'2026-10-26 17:03:27'),(187,'reservation','Reservation updated','Continued reservation #279 (test one tester) to services — retrieval fee waived, registry #28 created',NULL,NULL,0,'2026-10-26 17:11:50'),(188,'reservation','New reservation: hello','Created new reservation for hello — Pick-up: Home — iponan on Oct 26, 2026',280,NULL,0,'2026-10-26 17:18:56'),(189,'reservation','Reservation updated','Marked test1 daddyroy (reservation #280) as picked up',NULL,NULL,0,'2026-10-26 17:32:23'),(190,'reservation','Reservation updated','Cancelled reservation #280 (test1 daddyroy) after pick-up — retrieval fee ₱ 5,000.00 billed (SOA-000014)',NULL,NULL,0,'2026-10-26 17:32:56'),(191,'reservation','New reservation: client2test','Created new reservation for client2test — Pick-up: Home — iponan on Oct 26, 2026',281,NULL,0,'2026-10-26 17:35:04'),(192,'reservation','Reservation updated','Marked test2 tester (reservation #281) as picked up',NULL,NULL,0,'2026-10-26 17:35:50'),(193,'reservation','Reservation updated','Continued reservation #281 (test2 tester) to services — retrieval fee waived, registry #29 created',NULL,NULL,0,'2026-10-26 17:36:04'),(194,'reservation','New reservation: client1test','Created new reservation for client1test — Pick-up: Home — iponan on Oct 26, 2026',282,NULL,0,'2026-10-26 17:41:39'),(195,'reservation','Reservation updated','Marked test3 one tester (reservation #282) as picked up',NULL,NULL,0,'2026-10-26 17:41:44'),(196,'reservation','Reservation updated','Continued reservation #282 (test3 one tester) to services — retrieval fee waived, registry #30 created',NULL,NULL,0,'2026-10-26 17:41:51'),(197,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-26 17:45:19'),(198,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-26 18:00:21'),(199,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-26 18:01:24'),(200,'schedule','Schedule updated','Updated schedule #31 — Updated from Deceased Registry',NULL,NULL,0,'2026-10-26 18:16:26'),(201,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-26 18:16:26'),(202,'registry','Registry updated','Juan Dela Cruz created a deceased registry record',NULL,NULL,0,'2026-11-02 19:32:12'),(204,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-11-02 19:37:01'),(205,'schedule','Schedule updated','Checked in chapel usage for schedule #41',NULL,NULL,0,'2026-11-02 19:41:35'),(206,'schedule','Schedule updated','Checked in chapel usage for schedule #31',NULL,NULL,0,'2026-11-02 19:41:48'),(207,'schedule','Schedule updated','Checked in chapel usage for schedule #29',NULL,NULL,0,'2026-11-02 19:42:06'),(208,'schedule','Schedule updated','Checked out chapel usage for schedule #29 — Ended early: 1 of 5 days used. Flagged for an Admin decision (no automatic refund).',NULL,NULL,0,'2026-11-02 19:42:32'),(209,'schedule','Schedule updated','Checked out chapel usage for schedule #31 — Ended early: 1 of 4 days used. Flagged for an Admin decision (no automatic refund).',NULL,NULL,0,'2026-11-02 19:42:34'),(210,'schedule','Schedule updated','Checked out chapel usage for schedule #41',NULL,NULL,0,'2026-11-02 19:42:38'),(211,'registry','Registry updated','Juan Dela Cruz deleted a deceased registry record',NULL,NULL,0,'2026-11-02 19:44:23'),(212,'registry','Registry updated','Juan Dela Cruz deleted a deceased registry record',NULL,NULL,0,'2026-11-02 19:47:37'),(213,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-11-02 19:49:39'),(214,'settings','Settings updated','Updated pick-up contract settings (retrieval fee ₱ 5,000.00)',NULL,NULL,0,'2026-10-22 21:04:01'),(232,'settings','Settings updated','Updated pick-up contract settings (flat fee ₱ 3,500.00 for the first 25 km, ₱ 200.00/km after, minimum ₱ 3,500.00)',NULL,NULL,0,'2026-10-22 21:59:12'),(233,'reservation','New reservation: family1','Created new reservation for family1 — Pick-up: Home — iponan on Oct 22, 2026',295,NULL,0,'2026-10-22 22:03:39'),(234,'reservation','Reservation updated','Marked client1 tester (reservation #295) as picked up',NULL,NULL,0,'2026-10-22 22:03:51'),(235,'reservation','Reservation updated','Cancelled reservation #295 (client1 tester) after pick-up — retrieval fee ₱ 7,100.00 billed (SOA-000034)',NULL,NULL,0,'2026-10-22 22:04:23'),(236,'reservation','New reservation: daniel','Created new reservation for daniel — Pick-up: Home — iponan on Oct 22, 2026',296,NULL,0,'2026-10-22 22:08:20'),(237,'reservation','Reservation updated','Marked Kate Nida Nuñez (reservation #296) as picked up',NULL,NULL,0,'2026-10-22 22:08:29'),(238,'reservation','Reservation updated','Cancelled reservation #296 (Kate Nida Nuñez) after pick-up — retrieval fee ₱ 3,500.00 billed (SOA-000035)',NULL,NULL,0,'2026-10-22 22:08:40'),(239,'reservation','New reservation: adan','Created new reservation for adan — Pick-up: Home — Zone 1c kinasanghan on Oct 22, 2026',297,NULL,0,'2026-10-22 22:09:35'),(240,'reservation','Reservation updated','Marked Kate Nida Nuñez (reservation #297) as picked up',NULL,NULL,0,'2026-10-22 22:09:40'),(241,'reservation','Reservation updated','Cancelled reservation #297 (Kate Nida Nuñez) after pick-up — retrieval fee ₱ 3,500.00 billed (SOA-000036)',NULL,NULL,0,'2026-10-22 22:13:04'),(242,'billing','Billing updated','Recorded a Cash payment of ₱2,000.00 on SOA-000036',NULL,NULL,0,'2026-10-22 22:32:11'),(243,'billing','Billing updated','Recorded a Cash payment of ₱899.00 on SOA-000036',NULL,NULL,0,'2026-10-22 22:32:52'),(244,'billing','Fully paid: Kate Nida Nuñez','SOA-000036 has been fully settled.',NULL,NULL,0,'2026-10-22 22:33:20'),(245,'billing','Billing updated','Recorded a Cash payment of ₱601.00 on SOA-000036',NULL,NULL,0,'2026-10-22 22:33:20'),(246,'service','Service updated','Added service category Equipment for Chapel Only',NULL,NULL,0,'2026-10-22 23:09:04'),(247,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-22 23:43:20'),(248,'reservation','New reservation: daniel','Created new reservation for daniel — Pick-up: Home — Zone 1c kinasanghan on Oct 23, 2026',298,NULL,0,'2026-10-23 00:09:22'),(249,'reservation','Reservation updated','Marked Kate Nida Nuñez (reservation #298) as picked up',NULL,NULL,0,'2026-10-23 00:09:48'),(250,'reservation','Reservation updated','Cancelled reservation #298 (Kate Nida Nuñez) after pick-up — retrieval fee ₱ 3,500.00 billed (SOA-000037)',NULL,NULL,0,'2026-10-23 00:10:07'),(251,'billing','Billing due','SOA-000002 (Marites) is overdue by 45 days — ₱6,000.00 balance.',NULL,1,0,'2026-10-23 02:19:39'),(252,'billing','Billing due','SOA-000002 (Marites) is overdue by 45 days — ₱6,000.00 balance.',NULL,38,0,'2026-10-23 02:19:39'),(253,'billing','Billing due','SOA-000002 (Marites) is overdue by 45 days — ₱6,000.00 balance.',NULL,39,0,'2026-10-23 02:19:39'),(254,'billing','Billing due','SOA-000004 (Junjun) is overdue by 45 days — ₱14,500.00 balance.',NULL,1,0,'2026-10-23 02:19:39'),(255,'billing','Billing due','SOA-000004 (Junjun) is overdue by 45 days — ₱14,500.00 balance.',NULL,38,0,'2026-10-23 02:19:39'),(256,'billing','Billing due','SOA-000004 (Junjun) is overdue by 45 days — ₱14,500.00 balance.',NULL,39,0,'2026-10-23 02:19:39'),(257,'billing','Billing due','SOA-000006 (Chi Na) is overdue by 24 days — ₱62,000.00 balance.',NULL,1,0,'2026-10-23 02:19:39'),(258,'billing','Billing due','SOA-000006 (Chi Na) is overdue by 24 days — ₱62,000.00 balance.',NULL,38,0,'2026-10-23 02:19:39'),(259,'billing','Billing due','SOA-000006 (Chi Na) is overdue by 24 days — ₱62,000.00 balance.',NULL,39,0,'2026-10-23 02:19:39'),(260,'billing','Billing due','SOA-000012 (asdfghj) is overdue by 17 days — ₱30,000.00 balance.',NULL,1,0,'2026-10-23 02:19:39'),(261,'billing','Billing due','SOA-000012 (asdfghj) is overdue by 17 days — ₱30,000.00 balance.',NULL,38,0,'2026-10-23 02:19:39'),(262,'billing','Billing due','SOA-000012 (asdfghj) is overdue by 17 days — ₱30,000.00 balance.',NULL,39,0,'2026-10-23 02:19:39'),(263,'billing','Billing due','SOA-000013 (Manding) is overdue by 6 days — ₱6,000.00 balance.',NULL,1,0,'2026-10-23 02:19:39'),(264,'billing','Billing due','SOA-000013 (Manding) is overdue by 6 days — ₱6,000.00 balance.',NULL,38,0,'2026-10-23 02:19:39'),(265,'billing','Billing due','SOA-000013 (Manding) is overdue by 6 days — ₱6,000.00 balance.',NULL,39,0,'2026-10-23 02:19:39'),(266,'reservation','New reservation: test 2','Created new reservation for test 2 — Pick-up: Home — Balulang  on Oct 23, 2026',317,NULL,0,'2026-10-23 09:28:20'),(267,'reservation','Reservation updated','Marked dummy test hello (reservation #317) as picked up',NULL,NULL,0,'2026-10-23 09:29:22'),(268,'reservation','Reservation updated','Cancelled reservation #317 (dummy test hello) after pick-up — retrieval fee ₱ 3,500.00 billed (SOA-000038)',NULL,NULL,0,'2026-10-23 09:29:40'),(269,'billing','Billing updated','Recorded a Cash payment of ₱500.00 on SOA-000038',NULL,NULL,0,'2026-10-23 09:30:38'),(270,'billing','Billing updated','Voided a line on account #38: ilisan nako',NULL,NULL,0,'2026-10-23 09:32:05'),(271,'reservation','New reservation: please','Created new reservation for please — Pick-up: Hospital — Madonna & Child Hospital on Oct 23, 2026',318,NULL,0,'2026-10-23 09:34:52'),(272,'reservation','Reservation updated','Marked please sana final na (reservation #318) as picked up',NULL,NULL,0,'2026-10-23 09:37:57'),(273,'reservation','Reservation updated','Continued reservation #318 (please sana final na) to services — retrieval fee waived, registry #52 created',NULL,NULL,0,'2026-10-23 09:38:05'),(274,'reservation','New reservation: tester5','Created new reservation for tester5 — Pick-up: Hospital — carmen on Oct 23, 2026',319,NULL,0,'2026-10-23 09:46:46'),(275,'reservation','Reservation updated','Marked please papasara mi maaaaaamserrrrr (reservation #319) as picked up',NULL,NULL,0,'2026-10-23 09:47:08'),(276,'reservation','Reservation updated','Continued reservation #319 (please papasara mi maaaaaamserrrrr) to services — retrieval fee waived, registry #53 created',NULL,NULL,0,'2026-10-23 09:47:13'),(277,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-23 09:55:08'),(278,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-23 09:55:32'),(279,'schedule','Schedule updated','Updated schedule #60 — Updated from Deceased Registry',NULL,NULL,0,'2026-10-23 10:04:09'),(280,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-23 10:04:09'),(281,'reservation','New reservation: adan','Created new reservation for adan — Pick-up: Home — carmen on Oct 23, 2026',320,NULL,0,'2026-10-23 10:57:31'),(282,'reservation','Reservation updated','Marked please help us (reservation #320) as picked up',NULL,NULL,0,'2026-10-23 10:57:41'),(283,'reservation','Reservation updated','Continued reservation #320 (please help us) to services — retrieval fee waived, registry #54 created',NULL,NULL,0,'2026-10-23 10:57:49'),(284,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-23 11:00:59'),(285,'registry','Registry updated','Juan Dela Cruz updated a deceased registry record',NULL,NULL,0,'2026-10-23 11:09:34'),(286,'schedule','Schedule updated','Checked in chapel usage for schedule #61',NULL,NULL,0,'2026-10-23 11:12:33');
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `package_addons`
--

DROP TABLE IF EXISTS `package_addons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `package_addons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `package_id` int(11) NOT NULL,
  `addon_name` varchar(150) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `display_order` int(11) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `fk_addon_package` (`package_id`),
  CONSTRAINT `fk_addon_package` FOREIGN KEY (`package_id`) REFERENCES `service_packages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `package_addons`
--

LOCK TABLES `package_addons` WRITE;
/*!40000 ALTER TABLE `package_addons` DISABLE KEYS */;
/*!40000 ALTER TABLE `package_addons` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `package_chapel_rules`
--

DROP TABLE IF EXISTS `package_chapel_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `package_chapel_rules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `package_id` int(11) NOT NULL,
  `service_id` int(11) NOT NULL,
  `chapel_id` int(11) NOT NULL,
  `activation_condition` varchar(40) NOT NULL DEFAULT 'chapel_selected',
  `benefit_type` enum('regular','discounted','free') NOT NULL DEFAULT 'regular',
  `benefit_days` int(10) unsigned NOT NULL DEFAULT 0,
  `discounted_daily_rate` decimal(12,2) NOT NULL DEFAULT 0.00,
  `charge_mode` enum('additional','included') NOT NULL DEFAULT 'additional',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_package_service_room` (`package_id`,`service_id`,`chapel_id`),
  KEY `idx_package_room` (`package_id`,`chapel_id`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `package_chapel_rules`
--

LOCK TABLES `package_chapel_rules` WRITE;
/*!40000 ALTER TABLE `package_chapel_rules` DISABLE KEYS */;
INSERT INTO `package_chapel_rules` VALUES (4,13,18,2,'chapel_selected','discounted',4,1000.00,'additional','2026-10-20 20:25:49'),(5,13,18,3,'chapel_selected','discounted',4,1000.00,'additional','2026-10-20 20:25:49'),(7,10,18,10,'chapel_selected','discounted',4,500.00,'additional','2026-10-21 01:14:28'),(8,11,18,2,'chapel_selected','discounted',4,1000.00,'additional','2026-10-21 01:15:39'),(9,11,18,3,'chapel_selected','discounted',4,1000.00,'additional','2026-10-21 01:15:39'),(11,12,18,1,'chapel_selected','discounted',4,1500.00,'additional','2026-10-23 03:06:32'),(12,12,18,9,'chapel_selected','discounted',4,2000.00,'additional','2026-10-23 03:06:32');
/*!40000 ALTER TABLE `package_chapel_rules` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `package_custom_items`
--

DROP TABLE IF EXISTS `package_custom_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `package_custom_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `package_id` int(11) NOT NULL,
  `item_name` varchar(150) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `quantity` int(11) DEFAULT 1,
  `unit` varchar(20) DEFAULT 'pcs',
  `price` decimal(12,2) DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `fk_pci_package` (`package_id`),
  CONSTRAINT `fk_pci_package` FOREIGN KEY (`package_id`) REFERENCES `service_packages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `package_custom_items`
--

LOCK TABLES `package_custom_items` WRITE;
/*!40000 ALTER TABLE `package_custom_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `package_custom_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `package_equipment`
--

DROP TABLE IF EXISTS `package_equipment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `package_equipment` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `package_id` int(11) NOT NULL,
  `inventory_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `package_id` (`package_id`),
  KEY `equipment_id` (`inventory_id`),
  CONSTRAINT `package_equipment_ibfk_1` FOREIGN KEY (`package_id`) REFERENCES `service_packages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=152 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `package_equipment`
--

LOCK TABLES `package_equipment` WRITE;
/*!40000 ALTER TABLE `package_equipment` DISABLE KEYS */;
INSERT INTO `package_equipment` VALUES (55,20,67,2,0.00,'2026-10-20 20:22:10'),(56,20,68,1,0.00,'2026-10-20 20:22:10'),(57,20,65,1,0.00,'2026-10-20 20:22:10'),(58,20,66,2,0.00,'2026-10-20 20:22:10'),(59,20,64,2,0.00,'2026-10-20 20:22:10'),(65,21,67,2,0.00,'2026-10-20 20:22:59'),(66,21,68,1,0.00,'2026-10-20 20:22:59'),(67,21,65,1,0.00,'2026-10-20 20:22:59'),(68,21,66,2,0.00,'2026-10-20 20:22:59'),(69,21,64,2,0.00,'2026-10-20 20:22:59'),(70,9,67,2,0.00,'2026-10-20 20:23:29'),(71,9,68,1,0.00,'2026-10-20 20:23:29'),(72,9,65,1,0.00,'2026-10-20 20:23:29'),(73,9,66,2,0.00,'2026-10-20 20:23:29'),(74,9,64,2,0.00,'2026-10-20 20:23:29'),(85,13,67,2,0.00,'2026-10-20 20:25:49'),(86,13,68,1,0.00,'2026-10-20 20:25:49'),(87,13,65,1,0.00,'2026-10-20 20:25:49'),(88,13,66,2,0.00,'2026-10-20 20:25:49'),(89,13,64,2,0.00,'2026-10-20 20:25:49'),(100,10,67,2,0.00,'2026-10-21 01:14:28'),(101,10,68,1,0.00,'2026-10-21 01:14:28'),(102,10,65,1,0.00,'2026-10-21 01:14:28'),(103,10,66,2,0.00,'2026-10-21 01:14:28'),(104,10,64,2,0.00,'2026-10-21 01:14:28'),(105,11,67,2,0.00,'2026-10-21 01:15:39'),(106,11,68,1,0.00,'2026-10-21 01:15:39'),(107,11,65,1,0.00,'2026-10-21 01:15:39'),(108,11,66,2,0.00,'2026-10-21 01:15:39'),(109,11,64,2,0.00,'2026-10-21 01:15:39'),(130,19,67,2,0.00,'2026-10-21 01:19:35'),(131,19,68,1,0.00,'2026-10-21 01:19:35'),(132,19,65,1,0.00,'2026-10-21 01:19:35'),(133,19,66,2,0.00,'2026-10-21 01:19:35'),(134,19,64,2,0.00,'2026-10-21 01:19:35'),(142,23,67,1,0.00,'2026-10-22 15:11:35'),(143,23,68,1,0.00,'2026-10-22 15:11:35'),(144,23,65,1,0.00,'2026-10-22 15:11:35'),(145,23,66,1,0.00,'2026-10-22 15:11:35'),(146,23,64,1,0.00,'2026-10-22 15:11:35'),(147,12,67,2,0.00,'2026-10-23 03:06:32'),(148,12,68,1,0.00,'2026-10-23 03:06:32'),(149,12,65,1,0.00,'2026-10-23 03:06:32'),(150,12,66,2,0.00,'2026-10-23 03:06:32'),(151,12,64,1,0.00,'2026-10-23 03:06:32');
/*!40000 ALTER TABLE `package_equipment` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `package_services`
--

DROP TABLE IF EXISTS `package_services`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `package_services` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `package_id` int(11) NOT NULL,
  `service_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_package_service` (`package_id`,`service_id`),
  KEY `fk_ps_service` (`service_id`),
  CONSTRAINT `fk_ps_package` FOREIGN KEY (`package_id`) REFERENCES `service_packages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ps_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=149 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `package_services`
--

LOCK TABLES `package_services` WRITE;
/*!40000 ALTER TABLE `package_services` DISABLE KEYS */;
INSERT INTO `package_services` VALUES (91,9,15),(93,9,16),(92,9,17),(112,10,15),(115,10,16),(113,10,17),(114,10,18),(116,11,15),(119,11,16),(117,11,17),(118,11,18),(145,12,15),(148,12,16),(146,12,17),(147,12,18),(101,13,15),(104,13,16),(102,13,17),(103,13,18),(38,14,15),(39,14,16),(37,14,17),(41,15,15),(42,15,16),(40,15,17),(44,16,15),(45,16,16),(43,16,17),(47,17,15),(48,17,16),(46,17,17),(50,18,15),(51,18,16),(49,18,17),(139,19,16),(136,19,17),(137,19,18),(138,19,19),(135,19,20),(82,20,15),(84,20,16),(83,20,17),(88,21,15),(90,21,16),(89,21,17),(144,23,21);
/*!40000 ALTER TABLE `package_services` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pickup_contracts`
--

DROP TABLE IF EXISTS `pickup_contracts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pickup_contracts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reservation_id` int(11) NOT NULL,
  `pickup_datetime` datetime NOT NULL,
  `pickup_location` varchar(255) NOT NULL,
  `retrieval_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `terms_snapshot` text NOT NULL,
  `signature_path` varchar(255) NOT NULL,
  `agreed_at` datetime NOT NULL,
  `witness_staff_id` int(11) DEFAULT NULL,
  `fee_status` enum('pending','charged','waived','none') NOT NULL DEFAULT 'pending',
  `fee_resolved_at` datetime DEFAULT NULL,
  `fee_resolved_by` int(11) DEFAULT NULL,
  `fee_note` varchar(255) DEFAULT NULL,
  `cancel_reason` text DEFAULT NULL,
  `picked_up` tinyint(1) NOT NULL DEFAULT 0,
  `billing_id` int(11) DEFAULT NULL,
  `registry_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `distance_km` decimal(8,2) DEFAULT NULL,
  `round_trip` tinyint(1) DEFAULT NULL,
  `base_fee` decimal(10,2) DEFAULT NULL,
  `rate_per_km` decimal(10,2) DEFAULT NULL,
  `min_charge` decimal(10,2) DEFAULT NULL,
  `computed_fee` decimal(10,2) DEFAULT NULL,
  `fee_overridden` tinyint(1) NOT NULL DEFAULT 0,
  `included_km` decimal(6,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pickup_contract_reservation` (`reservation_id`),
  KEY `idx_pickup_contract_fee` (`fee_status`,`fee_resolved_at`),
  CONSTRAINT `fk_pickup_contract_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=19 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pickup_contracts`
--

LOCK TABLES `pickup_contracts` WRITE;
/*!40000 ALTER TABLE `pickup_contracts` DISABLE KEYS */;
INSERT INTO `pickup_contracts` VALUES (1,279,'2026-10-26 16:59:00','Home — iponan',5000.00,'PICK-UP AND RETRIEVAL AGREEMENT\n\n1. San Guillermo Funeral Services (\"the Company\") will retrieve the remains of the deceased from the location stated in this contract.\n\n2. RETRIEVAL FEE. A retrieval fee of ₱ 5,000.00 covers the vehicle, personnel and handling required for the pick-up.\n\n3. IF SERVICES ARE CANCELLED after the remains have been picked up, the informant agrees to pay the retrieval fee only. No other charges apply.\n\n4. IF SERVICES ARE CONTINUED with the Company, the retrieval fee is waived (PHP 0.00) and all charges are billed under the selected service package.\n\n5. If the reservation is cancelled before the pick-up takes place, no fee is charged.\n\n6. The informant confirms that they are authorized to arrange the retrieval of the deceased and that the information given is true and correct.','uploads/signatures/pickup_279_2970437252943a27.png','2026-10-26 16:59:39',1,'waived','2026-10-26 17:11:50',1,'Waived – continued with services',NULL,1,NULL,28,'2026-10-26 16:59:39','2026-10-26 17:11:50',NULL,NULL,NULL,NULL,NULL,NULL,0,NULL),(2,280,'2026-10-26 17:18:00','Home — iponan',5000.00,'PICK-UP AND RETRIEVAL AGREEMENT\n\n1. San Guillermo Funeral Services (\"the Company\") will retrieve the remains of the deceased from the location stated in this contract.\n\n2. RETRIEVAL FEE. A retrieval fee of ₱ 5,000.00 covers the vehicle, personnel and handling required for the pick-up.\n\n3. IF SERVICES ARE CANCELLED after the remains have been picked up, the informant agrees to pay the retrieval fee only. No other charges apply.\n\n4. IF SERVICES ARE CONTINUED with the Company, the retrieval fee is waived (PHP 0.00) and all charges are billed under the selected service package.\n\n5. If the reservation is cancelled before the pick-up takes place, no fee is charged.\n\n6. The informant confirms that they are authorized to arrange the retrieval of the deceased and that the information given is true and correct.','uploads/signatures/pickup_280_411a8b0d815f9a67.png','2026-10-26 17:18:56',1,'charged','2026-10-26 17:32:56',1,'Charged – cancelled after pick-up','walay chapel',1,14,NULL,'2026-10-26 17:18:56','2026-10-26 17:32:56',NULL,NULL,NULL,NULL,NULL,NULL,0,NULL),(3,281,'2026-10-27 17:34:00','Home — iponan',5000.00,'PICK-UP AND RETRIEVAL AGREEMENT\n\n1. San Guillermo Funeral Services (\"the Company\") will retrieve the remains of the deceased from the location stated in this contract.\n\n2. RETRIEVAL FEE. A retrieval fee of ₱ 5,000.00 covers the vehicle, personnel and handling required for the pick-up.\n\n3. IF SERVICES ARE CANCELLED after the remains have been picked up, the informant agrees to pay the retrieval fee only. No other charges apply.\n\n4. IF SERVICES ARE CONTINUED with the Company, the retrieval fee is waived (PHP 0.00) and all charges are billed under the selected service package.\n\n5. If the reservation is cancelled before the pick-up takes place, no fee is charged.\n\n6. The informant confirms that they are authorized to arrange the retrieval of the deceased and that the information given is true and correct.','uploads/signatures/pickup_281_5e040dbaaf9bdb43.png','2026-10-26 17:35:04',23,'waived','2026-10-26 17:36:04',1,'Waived – continued with services',NULL,1,NULL,29,'2026-10-26 17:35:04','2026-10-26 17:36:04',NULL,NULL,NULL,NULL,NULL,NULL,0,NULL),(4,282,'2026-10-26 18:41:00','Home — iponan',5000.00,'PICK-UP AND RETRIEVAL AGREEMENT\n\n1. San Guillermo Funeral Services (\"the Company\") will retrieve the remains of the deceased from the location stated in this contract.\n\n2. RETRIEVAL FEE. A retrieval fee of ₱ 5,000.00 covers the vehicle, personnel and handling required for the pick-up.\n\n3. IF SERVICES ARE CANCELLED after the remains have been picked up, the informant agrees to pay the retrieval fee only. No other charges apply.\n\n4. IF SERVICES ARE CONTINUED with the Company, the retrieval fee is waived (PHP 0.00) and all charges are billed under the selected service package.\n\n5. If the reservation is cancelled before the pick-up takes place, no fee is charged.\n\n6. The informant confirms that they are authorized to arrange the retrieval of the deceased and that the information given is true and correct.','uploads/signatures/pickup_282_2ed7396bf5516074.png','2026-10-26 17:41:39',25,'waived','2026-10-26 17:41:51',1,'Waived – continued with services',NULL,1,NULL,30,'2026-10-26 17:41:39','2026-10-26 17:41:51',NULL,NULL,NULL,NULL,NULL,NULL,0,NULL),(11,295,'2026-10-22 23:02:00','Home — iponan',7100.00,'PICK-UP AND RETRIEVAL AGREEMENT\r\n\r\n1. San Guillermo Funeral Services  will retrieve the remains of the deceased from the location stated in this contract.\r\n\r\n2. RETRIEVAL FEE. A retrieval fee of ₱ 7,100.00 covers the vehicle, personnel and handling required for the pick-up.\r\n\r\n3. IF SERVICES ARE CANCELLED after the remains have been picked up, the informant agrees to pay the retrieval fee only. No other charges apply.\r\n\r\n4. IF SERVICES ARE CONTINUED with the Company, the retrieval fee is waived (PHP 0.00) and all charges are billed under the selected service package.\r\n\r\n5. If the reservation is cancelled before the pick-up takes place, no fee is charged.\r\n\r\n6. The informant confirms that they are authorized to arrange the retrieval of the deceased and that the information given is true and correct.','uploads/signatures/pickup_295_f8b651c7d35a79d3.png','2026-10-22 22:03:39',1,'charged','2026-10-22 22:04:23',1,'Charged – cancelled after pick-up','change mind',1,34,NULL,'2026-10-22 22:03:39','2026-10-22 22:04:23',43.00,0,3500.00,200.00,3500.00,7100.00,0,25.00),(12,296,'2026-10-22 22:07:00','Home — iponan',3500.00,'PICK-UP AND RETRIEVAL AGREEMENT\r\n\r\n1. San Guillermo Funeral Services  will retrieve the remains of the deceased from the location stated in this contract.\r\n\r\n2. RETRIEVAL FEE. A retrieval fee of ₱ 3,500.00 covers the vehicle, personnel and handling required for the pick-up.\r\n\r\n3. IF SERVICES ARE CANCELLED after the remains have been picked up, the informant agrees to pay the retrieval fee only. No other charges apply.\r\n\r\n4. IF SERVICES ARE CONTINUED with the Company, the retrieval fee is waived (PHP 0.00) and all charges are billed under the selected service package.\r\n\r\n5. If the reservation is cancelled before the pick-up takes place, no fee is charged.\r\n\r\n6. The informant confirms that they are authorized to arrange the retrieval of the deceased and that the information given is true and correct.','uploads/signatures/pickup_296_6123fa305fa77853.png','2026-10-22 22:08:20',1,'charged','2026-10-22 22:08:40',1,'Charged – cancelled after pick-up','change ang utok',1,35,NULL,'2026-10-22 22:08:20','2026-10-22 22:08:40',20.83,0,3500.00,200.00,3500.00,3500.00,0,25.00),(13,297,'2026-10-22 13:09:00','Home — Zone 1c kinasanghan',3500.00,'PICK-UP AND RETRIEVAL AGREEMENT\r\n\r\n1. San Guillermo Funeral Services  will retrieve the remains of the deceased from the location stated in this contract.\r\n\r\n2. RETRIEVAL FEE. A retrieval fee of ₱ 3,500.00 covers the vehicle, personnel and handling required for the pick-up.\r\n\r\n3. IF SERVICES ARE CANCELLED after the remains have been picked up, the informant agrees to pay the retrieval fee only. No other charges apply.\r\n\r\n4. IF SERVICES ARE CONTINUED with the Company, the retrieval fee is waived (PHP 0.00) and all charges are billed under the selected service package.\r\n\r\n5. If the reservation is cancelled before the pick-up takes place, no fee is charged.\r\n\r\n6. The informant confirms that they are authorized to arrange the retrieval of the deceased and that the information given is true and correct.','uploads/signatures/pickup_297_17155a66796f3762.png','2026-10-22 22:09:35',1,'charged','2026-10-22 22:13:04',1,'Charged – cancelled after pick-up','change ang bilat',1,36,NULL,'2026-10-22 22:09:35','2026-10-22 22:13:04',23.00,0,3500.00,200.00,3500.00,3500.00,0,25.00),(14,298,'2026-10-23 01:08:00','Home — Zone 1c kinasanghan',3500.00,'PICK-UP AND RETRIEVAL AGREEMENT\r\n\r\n1. San Guillermo Funeral Services  will retrieve the remains of the deceased from the location stated in this contract.\r\n\r\n2. RETRIEVAL FEE. A retrieval fee of ₱ 3,500.00 covers the vehicle, personnel and handling required for the pick-up.\r\n\r\n3. IF SERVICES ARE CANCELLED after the remains have been picked up, the informant agrees to pay the retrieval fee only. No other charges apply.\r\n\r\n4. IF SERVICES ARE CONTINUED with the Company, the retrieval fee is waived (PHP 0.00) and all charges are billed under the selected service package.\r\n\r\n5. If the reservation is cancelled before the pick-up takes place, no fee is charged.\r\n\r\n6. The informant confirms that they are authorized to arrange the retrieval of the deceased and that the information given is true and correct.','uploads/signatures/pickup_298_e185e4e133608eb8.png','2026-10-23 00:09:22',1,'charged','2026-10-23 00:10:07',1,'Charged – cancelled after pick-up','bjbkjhj',1,37,NULL,'2026-10-23 00:09:22','2026-10-23 00:10:07',0.00,0,3500.00,200.00,3500.00,3500.00,0,25.00),(15,317,'2026-10-23 09:20:00','Home — Balulang ',3500.00,'PICK-UP AND RETRIEVAL AGREEMENT\r\n\r\n1. San Guillermo Funeral Services  will retrieve the remains of the deceased from the location stated in this contract.\r\n\r\n2. RETRIEVAL FEE. A retrieval fee of ₱ 3,500.00 covers the vehicle, personnel and handling required for the pick-up.\r\n\r\n3. IF SERVICES ARE CANCELLED after the remains have been picked up, the informant agrees to pay the retrieval fee only. No other charges apply.\r\n\r\n4. IF SERVICES ARE CONTINUED with the Company, the retrieval fee is waived (PHP 0.00) and all charges are billed under the selected service package.\r\n\r\n5. If the reservation is cancelled before the pick-up takes place, no fee is charged.\r\n\r\n6. The informant confirms that they are authorized to arrange the retrieval of the deceased and that the information given is true and correct.','uploads/signatures/pickup_317_111751ac4cd58d85.png','2026-10-23 09:28:20',1,'charged','2026-10-23 09:29:40',1,'Charged – cancelled after pick-up','dele nalang ko oy!',1,38,NULL,'2026-10-23 09:28:20','2026-10-23 09:29:40',25.00,0,3500.00,200.00,3500.00,3500.00,0,25.00),(16,318,'2026-10-23 10:30:00','Hospital — Madonna & Child Hospital',8500.00,'PICK-UP AND RETRIEVAL AGREEMENT\r\n\r\n1. San Guillermo Funeral Services  will retrieve the remains of the deceased from the location stated in this contract.\r\n\r\n2. RETRIEVAL FEE. A retrieval fee of ₱ 8,500.00 covers the vehicle, personnel and handling required for the pick-up.\r\n\r\n3. IF SERVICES ARE CANCELLED after the remains have been picked up, the informant agrees to pay the retrieval fee only. No other charges apply.\r\n\r\n4. IF SERVICES ARE CONTINUED with the Company, the retrieval fee is waived (PHP 0.00) and all charges are billed under the selected service package.\r\n\r\n5. If the reservation is cancelled before the pick-up takes place, no fee is charged.\r\n\r\n6. The informant confirms that they are authorized to arrange the retrieval of the deceased and that the information given is true and correct.','uploads/signatures/pickup_318_35cca2b5d7445706.png','2026-10-23 09:34:52',1,'waived','2026-10-23 09:38:05',1,'Waived – continued with services',NULL,1,39,52,'2026-10-23 09:34:52','2026-10-23 09:38:05',25.00,1,3500.00,200.00,3500.00,8500.00,0,25.00),(17,319,'2026-10-23 10:00:00','Hospital — carmen',8500.00,'PICK-UP AND RETRIEVAL AGREEMENT\r\n\r\n1. San Guillermo Funeral Services  will retrieve the remains of the deceased from the location stated in this contract.\r\n\r\n2. RETRIEVAL FEE. A retrieval fee of ₱ 8,500.00 covers the vehicle, personnel and handling required for the pick-up.\r\n\r\n3. IF SERVICES ARE CANCELLED after the remains have been picked up, the informant agrees to pay the retrieval fee only. No other charges apply.\r\n\r\n4. IF SERVICES ARE CONTINUED with the Company, the retrieval fee is waived (PHP 0.00) and all charges are billed under the selected service package.\r\n\r\n5. If the reservation is cancelled before the pick-up takes place, no fee is charged.\r\n\r\n6. The informant confirms that they are authorized to arrange the retrieval of the deceased and that the information given is true and correct.','uploads/signatures/pickup_319_7efb1f8fd2dc4b79.png','2026-10-23 09:46:46',1,'waived','2026-10-23 09:47:13',1,'Waived – continued with services',NULL,1,40,53,'2026-10-23 09:46:46','2026-10-23 09:47:13',25.00,1,3500.00,200.00,3500.00,8500.00,0,25.00),(18,320,'2026-10-23 11:00:00','Home — carmen',8500.00,'PICK-UP AND RETRIEVAL AGREEMENT\r\n\r\n1. San Guillermo Funeral Services  will retrieve the remains of the deceased from the location stated in this contract.\r\n\r\n2. RETRIEVAL FEE. A retrieval fee of ₱ 8,500.00 covers the vehicle, personnel and handling required for the pick-up.\r\n\r\n3. IF SERVICES ARE CANCELLED after the remains have been picked up, the informant agrees to pay the retrieval fee only. No other charges apply.\r\n\r\n4. IF SERVICES ARE CONTINUED with the Company, the retrieval fee is waived (PHP 0.00) and all charges are billed under the selected service package.\r\n\r\n5. If the reservation is cancelled before the pick-up takes place, no fee is charged.\r\n\r\n6. The informant confirms that they are authorized to arrange the retrieval of the deceased and that the information given is true and correct.','uploads/signatures/pickup_320_e129d1e47c5ce67b.png','2026-10-23 10:57:31',1,'waived','2026-10-23 10:57:49',1,'Waived – continued with services',NULL,1,41,54,'2026-10-23 10:57:31','2026-10-23 10:57:49',25.00,1,3500.00,200.00,3500.00,8500.00,0,25.00);
/*!40000 ALTER TABLE `pickup_contracts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reservation_acknowledgments`
--

DROP TABLE IF EXISTS `reservation_acknowledgments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reservation_acknowledgments` (
  `reservation_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `acknowledged_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`reservation_id`,`staff_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservation_acknowledgments`
--

LOCK TABLES `reservation_acknowledgments` WRITE;
/*!40000 ALTER TABLE `reservation_acknowledgments` DISABLE KEYS */;
INSERT INTO `reservation_acknowledgments` VALUES (1,1,'2026-09-01 14:39:51'),(254,1,'2026-08-20 10:23:26'),(254,29,'2026-08-27 23:18:08'),(255,29,'2026-08-29 09:13:21'),(256,1,'2026-09-01 13:51:24'),(256,29,'2026-08-30 23:52:04'),(258,1,'2026-09-01 14:24:18'),(259,1,'2026-09-22 11:52:36'),(260,1,'2026-09-21 20:47:22'),(262,1,'2026-09-29 11:29:11'),(262,39,'2026-09-28 16:54:01'),(263,1,'2026-09-28 17:06:32'),(263,38,'2026-09-28 16:59:26'),(263,39,'2026-09-28 16:54:11'),(264,1,'2026-09-30 12:37:55'),(265,1,'2026-10-06 20:06:09'),(268,1,'2026-10-11 22:01:10'),(269,1,'2026-10-11 20:13:10'),(271,1,'2026-10-11 15:55:40'),(272,38,'2026-10-11 18:42:47'),(273,38,'2026-10-11 18:42:33'),(274,38,'2026-10-11 19:00:32'),(275,38,'2026-10-11 19:00:50'),(277,1,'2026-10-21 02:37:33'),(278,1,'2026-10-22 04:27:29'),(281,1,'2026-10-23 10:55:16'),(298,1,'2026-10-23 09:46:53'),(314,1,'2026-10-23 10:29:44'),(317,1,'2026-10-23 09:46:58'),(318,1,'2026-10-23 09:34:59');
/*!40000 ALTER TABLE `reservation_acknowledgments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reservation_change_requests`
--

DROP TABLE IF EXISTS `reservation_change_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reservation_change_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reservation_id` int(11) NOT NULL,
  `requested_by` int(11) DEFAULT NULL,
  `request_type` enum('update','cancel') NOT NULL DEFAULT 'update',
  `changes_json` text DEFAULT NULL COMMENT 'Proposed field changes (JSON) for update requests',
  `reason` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_crq_reservation` (`reservation_id`),
  KEY `idx_crq_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservation_change_requests`
--

LOCK TABLES `reservation_change_requests` WRITE;
/*!40000 ALTER TABLE `reservation_change_requests` DISABLE KEYS */;
INSERT INTO `reservation_change_requests` VALUES (1,256,29,'update','{\"family_name\":\"dwdq\",\"phone_number\":\"09123456789\",\"email\":\"rar.hor@gmail.com\",\"deceased_name\":\"jndfjb\",\"reservation_date\":\"2026-08-31\",\"reservation_time\":\"00:48:00\",\"service_type_id\":\"4\",\"additional_notes\":\"\",\"status\":\"pending\",\"reservation_method\":\"Walk-in\",\"informant_relationship\":\"bff\",\"informant_address\":\"jfdbahdbfhv\",\"contact_number_2\":\"09876543210\",\"arrangement_type\":\"At-Need\",\"casket_type\":\"affees\",\"contract_number\":\"3453535\",\"contract_price\":5000,\"lgu_type\":null,\"upgrade_to\":null,\"requirements_checklist\":null,\"splpi_lpa_number\":null,\"plan_holder_name\":null,\"plan_holder_dob\":null,\"plan_type\":null,\"driver_id\":23,\"helper_id\":null}','Requested within the 30-minute schedule lockout window','approved',1,'2026-08-31 00:49:19','2026-08-31 00:48:27'),(2,263,39,'update','{\"family_name\":\"Huroko Nism\",\"phone_number\":\"09456789654\",\"email\":\"huro@gmail.com\",\"deceased_name\":\"Ror Nism Chaks\",\"deceased_first_name\":\"Ror\",\"deceased_middle_name\":\"Nism\",\"deceased_family_name\":\"Chaks\",\"reservation_date\":\"2026-09-28\",\"reservation_time\":\"10:47:36\",\"service_type_id\":null,\"additional_notes\":\"\",\"status\":\"pending\",\"reservation_method\":\"Call\",\"informant_relationship\":\"Cousin\",\"informant_address\":\"Baragay 1 CDOC\",\"contact_number_2\":\"09053259681\",\"pickup_location\":\"Hospital\",\"pickup_address\":\"CUMC\",\"arrangement_type\":\"At-Need\",\"casket_type\":null,\"contract_number\":null,\"contract_price\":null,\"lgu_type\":null,\"upgrade_to\":null,\"requirements_checklist\":null,\"splpi_lpa_number\":null,\"plan_holder_name\":null,\"plan_holder_dob\":null,\"plan_type\":null,\"driver_id\":24,\"helper_id\":30}','Requested within the 30-minute schedule lockout window','approved',1,'2026-09-28 16:55:29','2026-09-28 16:54:42'),(3,263,39,'update','{\"family_name\":\"Huro Nism\",\"phone_number\":\"09456789654\",\"email\":\"huro@gmail.com\",\"deceased_name\":\"Ror Nism Chaks\",\"deceased_first_name\":\"Ror\",\"deceased_middle_name\":\"Nism\",\"deceased_family_name\":\"Chaks\",\"reservation_date\":\"2026-09-28\",\"reservation_time\":\"10:47:36\",\"service_type_id\":null,\"additional_notes\":\"\",\"status\":\"confirmed\",\"reservation_method\":\"Call\",\"informant_relationship\":\"Cousin\",\"informant_address\":\"Baragay 1 CDOC\",\"contact_number_2\":\"09053259681\",\"pickup_location\":\"Hospital\",\"pickup_address\":\"CUMC\",\"arrangement_type\":\"At-Need\",\"casket_type\":null,\"contract_number\":null,\"contract_price\":null,\"lgu_type\":null,\"upgrade_to\":null,\"requirements_checklist\":null,\"splpi_lpa_number\":null,\"plan_holder_name\":null,\"plan_holder_dob\":null,\"plan_type\":null,\"driver_id\":24,\"helper_id\":30}','Requested within the 30-minute schedule lockout window','approved',1,'2026-10-11 19:21:23','2026-09-28 16:57:43'),(4,263,39,'update','{\"family_name\":\"Hurokomi Nism\",\"phone_number\":\"09456789654\",\"email\":\"huro@gmail.com\",\"deceased_name\":\"Ror Nism Chaks\",\"deceased_first_name\":\"Ror\",\"deceased_middle_name\":\"Nism\",\"deceased_family_name\":\"Chaks\",\"reservation_date\":\"2026-09-28\",\"reservation_time\":\"10:47:36\",\"service_type_id\":null,\"additional_notes\":\"\",\"status\":\"confirmed\",\"reservation_method\":\"Call\",\"informant_relationship\":\"Cousin\",\"informant_address\":\"Baragay 1 CDOC\",\"contact_number_2\":\"09053259681\",\"pickup_location\":\"Hospital\",\"pickup_address\":\"CUMC\",\"arrangement_type\":\"At-Need\",\"casket_type\":null,\"contract_number\":null,\"contract_price\":null,\"lgu_type\":null,\"upgrade_to\":null,\"requirements_checklist\":null,\"splpi_lpa_number\":null,\"plan_holder_name\":null,\"plan_holder_dob\":null,\"plan_type\":null,\"driver_id\":24,\"helper_id\":30}','Requested within the 30-minute schedule lockout window','approved',1,'2026-10-11 19:21:28','2026-09-28 16:57:57');
/*!40000 ALTER TABLE `reservation_change_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reservation_history`
--

DROP TABLE IF EXISTS `reservation_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reservation_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reservation_id` int(11) NOT NULL,
  `field_name` varchar(100) NOT NULL,
  `old_value` text DEFAULT NULL,
  `new_value` text DEFAULT NULL,
  `changed_by` int(11) DEFAULT NULL,
  `change_note` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_resv_history` (`reservation_id`)
) ENGINE=InnoDB AUTO_INCREMENT=41 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservation_history`
--

LOCK TABLES `reservation_history` WRITE;
/*!40000 ALTER TABLE `reservation_history` DISABLE KEYS */;
INSERT INTO `reservation_history` VALUES (1,256,'reservation_date','2026-03-08','2026-08-31',1,'Approved via change request #1','2026-08-31 00:49:19'),(2,256,'reservation_time','23:51:00','00:48:00',1,'Approved via change request #1','2026-08-31 00:49:19'),(3,256,'contract_price','5000.00','5000',1,'Approved via change request #1','2026-08-31 00:49:19'),(4,254,'contract_price','5000.00','5000',1,'Admin override within 30-minute lockout window','2026-09-01 11:45:26'),(5,258,'status','pending','confirmed',1,'Admin override within 30-minute lockout window','2026-09-01 14:24:26'),(6,258,'status','confirmed','pending',1,'Admin override within 30-minute lockout window','2026-09-01 14:25:18'),(7,1,'driver_id','3','19',1,NULL,'2026-09-01 14:40:10'),(8,1,'helper_id','20','33',1,NULL,'2026-09-01 14:40:10'),(9,263,'family_name','Huro Nism','Huroko Nism',1,'Approved via change request #2','2026-09-28 16:55:29'),(10,264,'reservation',NULL,'created',1,NULL,'2026-09-30 12:35:25'),(11,271,'status','confirmed','cancelled',1,'Admin override within 30-minute lockout window','2026-10-11 15:55:44'),(12,263,'family_name','Huroko Nism','Huro Nism',1,'Approved via change request #3','2026-10-11 19:21:23'),(13,263,'family_name','Huro Nism','Hurokomi Nism',1,'Approved via change request #4','2026-10-11 19:21:28'),(14,268,'status','pending','cancelled',1,'Admin override within 30-minute lockout window','2026-10-11 22:01:14'),(15,277,'status','pending','confirmed',1,'Admin override within 30-minute lockout window','2026-10-21 02:49:45'),(16,278,'status','pending','confirmed',1,'Admin override within 30-minute lockout window','2026-10-22 04:27:45'),(17,279,'picked up','No','Yes',1,'Marked as picked up','2026-10-26 17:03:27'),(18,279,'status','pending','completed',1,'Continued with services — retrieval fee waived','2026-10-26 17:11:50'),(19,280,'picked up','No','Yes',1,'Marked as picked up','2026-10-26 17:32:23'),(20,280,'status','pending','cancelled',1,'Cancelled after pick-up — retrieval fee charged','2026-10-26 17:32:56'),(21,281,'picked up','No','Yes',1,'Marked as picked up','2026-10-26 17:35:50'),(22,281,'status','pending','completed',1,'Continued with services — retrieval fee waived','2026-10-26 17:36:04'),(23,282,'picked up','No','Yes',1,'Marked as picked up','2026-10-26 17:41:44'),(24,282,'status','pending','completed',1,'Continued with services — retrieval fee waived','2026-10-26 17:41:51'),(25,295,'picked up','No','Yes',1,'Marked as picked up','2026-10-22 22:03:51'),(26,295,'status','pending','cancelled',1,'Cancelled after pick-up — retrieval fee charged','2026-10-22 22:04:23'),(27,296,'picked up','No','Yes',1,'Marked as picked up','2026-10-22 22:08:29'),(28,296,'status','pending','cancelled',1,'Cancelled after pick-up — retrieval fee charged','2026-10-22 22:08:40'),(29,297,'picked up','No','Yes',1,'Marked as picked up','2026-10-22 22:09:40'),(30,297,'status','pending','cancelled',1,'Cancelled after pick-up — retrieval fee charged','2026-10-22 22:13:04'),(31,298,'picked up','No','Yes',1,'Marked as picked up','2026-10-23 00:09:48'),(32,298,'status','pending','cancelled',1,'Cancelled after pick-up — retrieval fee charged','2026-10-23 00:10:07'),(33,317,'picked up','No','Yes',1,'Marked as picked up','2026-10-23 09:29:22'),(34,317,'status','pending','cancelled',1,'Cancelled after pick-up — retrieval fee charged','2026-10-23 09:29:40'),(35,318,'picked up','No','Yes',1,'Marked as picked up','2026-10-23 09:37:57'),(36,318,'status','pending','completed',1,'Continued with services — retrieval fee waived','2026-10-23 09:38:05'),(37,319,'picked up','No','Yes',1,'Marked as picked up','2026-10-23 09:47:08'),(38,319,'status','pending','completed',1,'Continued with services — retrieval fee waived','2026-10-23 09:47:13'),(39,320,'picked up','No','Yes',1,'Marked as picked up','2026-10-23 10:57:41'),(40,320,'status','pending','completed',1,'Continued with services — retrieval fee waived','2026-10-23 10:57:49');
/*!40000 ALTER TABLE `reservation_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reservations`
--

DROP TABLE IF EXISTS `reservations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reservations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reservation_method` varchar(20) DEFAULT NULL,
  `family_name` varchar(255) DEFAULT NULL,
  `informant_relationship` varchar(120) DEFAULT NULL,
  `informant_address` varchar(255) DEFAULT NULL,
  `pickup_location` enum('Home','Hospital') DEFAULT NULL,
  `pickup_address` varchar(255) DEFAULT NULL,
  `phone_number` varchar(50) DEFAULT NULL,
  `contact_number_2` varchar(50) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `deceased_name` varchar(255) DEFAULT NULL,
  `deceased_first_name` varchar(120) DEFAULT NULL,
  `deceased_middle_name` varchar(120) DEFAULT NULL,
  `deceased_family_name` varchar(120) DEFAULT NULL,
  `reservation_date` date DEFAULT NULL,
  `reservation_time` time DEFAULT NULL,
  `service_type_id` int(11) DEFAULT NULL,
  `driver_id` int(11) DEFAULT NULL,
  `helper_id` int(11) DEFAULT NULL,
  `arrangement_type` enum('Pre-Need','At-Need','LGU') NOT NULL DEFAULT 'At-Need',
  `casket_type` varchar(150) DEFAULT NULL,
  `contract_number` varchar(100) DEFAULT NULL,
  `contract_price` decimal(12,2) DEFAULT NULL,
  `lgu_type` varchar(150) DEFAULT NULL,
  `upgrade_to` varchar(150) DEFAULT NULL,
  `requirements_checklist` text DEFAULT NULL,
  `splpi_lpa_number` varchar(100) DEFAULT NULL,
  `plan_holder_name` varchar(150) DEFAULT NULL,
  `plan_holder_dob` date DEFAULT NULL,
  `plan_type` varchar(100) DEFAULT NULL,
  `additional_notes` text DEFAULT NULL,
  `status` varchar(50) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `service_type_id` (`service_type_id`),
  KEY `fk_res_created_by_staff` (`created_by`),
  KEY `idx_res_driver` (`driver_id`),
  KEY `idx_res_helper` (`helper_id`),
  CONSTRAINT `fk_res_created_by_staff` FOREIGN KEY (`created_by`) REFERENCES `staff` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reservations_ibfk_1` FOREIGN KEY (`service_type_id`) REFERENCES `service_types` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=321 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservations`
--

LOCK TABLES `reservations` WRITE;
/*!40000 ALTER TABLE `reservations` DISABLE KEYS */;
INSERT INTO `reservations` VALUES (278,'Walk-in','adan','father','igpit','Home','igpit','09222222222','','client@example.com','sofia the first','sofia','the','first','2026-10-22','04:27:25',NULL,23,31,'At-Need',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'','confirmed',1,NULL,'2026-10-22 04:27:45'),(279,'Call','client1test','father','iponan','Home','iponan','09927021369','','example@gmail.com','test one tester','test','one','tester','2026-10-26','16:59:39',NULL,34,31,'At-Need',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'','completed',1,NULL,NULL),(280,'Walk-in','hello','father','iponan','Home','iponan','09927021377','','example1@gmail.com','test1 daddyroy','test1','','daddyroy','2026-10-26','17:18:56',NULL,27,35,'At-Need',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'','cancelled',1,NULL,NULL),(281,'Walk-in','client2test','father','iponan','Home','iponan','09927021322','','example2@gmail.com','test2 tester','test2','','tester','2026-10-26','17:35:04',NULL,23,43,'At-Need',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'','completed',1,NULL,NULL),(282,'Walk-in','client1test','father','iponan','Home','iponan','09927021345','','example3@gmail.com','test3 one tester','test3','one','tester','2026-10-26','17:41:39',NULL,27,35,'At-Need',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'','completed',1,NULL,NULL),(295,'Call','family1','mother','address1','Home','iponan','092322323222','','example2@gmail.com','client1 tester','client1','','tester','2026-10-22','22:03:39',NULL,19,35,'At-Need',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'','cancelled',1,NULL,NULL),(296,'Call','daniel','mother','Zone 1c kinasanghan','Home','iponan','09927021341','','2085062@g.cu.edu.ph','Kate Nida Nuñez','Kate','Nida','Nuñez','2026-10-22','22:08:20',NULL,7,43,'At-Need',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'','cancelled',1,NULL,NULL),(297,'Call','adan','father','Zone 1c kinasanghan','Home','Zone 1c kinasanghan','09927021341','','2085062@g.cu.edu.ph','Kate Nida Nuñez','Kate','Nida','Nuñez','2026-10-22','22:09:35',NULL,27,43,'At-Need',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'','cancelled',1,NULL,NULL),(298,'Walk-in','daniel','mother','Zone 1c kinasanghan','Home','Zone 1c kinasanghan','09927021341','','2085062@g.cu.edu.ph','Kate Nida Nuñez','Kate','Nida','Nuñez','2026-10-23','00:09:22',NULL,27,NULL,'At-Need',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'','cancelled',1,NULL,NULL),(308,'Call','Marites Dela Cruz Uy','daughter','45 P. del Rosario St., Cebu City','Hospital','Cebu Doctors\' University Hospital','09171234501',NULL,NULL,'Remedios Santos Dela Cruz','Remedios','Santos','Dela Cruz','2026-10-20','06:15:00',NULL,NULL,NULL,'At-Need',NULL,'DEMO-20261023-01',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'[DEMO] Demo data for the Chapel Status dashboard. Safe to delete.','confirmed',1,'2026-10-23 02:13:24','2026-10-23 02:13:24'),(309,'Walk-in','Corazon Ramos','spouse','12 Gorordo Ave., Lahug, Cebu City','Hospital','Vicente Sotto Memorial Medical Center','09181234502',NULL,NULL,'Eduardo Villanueva Ramos','Eduardo','Villanueva','Ramos','2026-10-21','07:15:00',NULL,NULL,NULL,'At-Need',NULL,'DEMO-20261023-02',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'[DEMO] Demo data for the Chapel Status dashboard. Safe to delete.','confirmed',1,'2026-10-23 02:13:24','2026-10-23 02:13:24'),(310,'Walk-in','Antonio Mendoza','spouse','88 Juana Osmeña St., Cebu City','Hospital','Chong Hua Hospital','09191234503',NULL,NULL,'Lourdes Garcia Mendoza','Lourdes','Garcia','Mendoza','2026-10-22','08:15:00',NULL,NULL,NULL,'At-Need',NULL,'DEMO-20261023-03',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'[DEMO] Demo data for the Chapel Status dashboard. Safe to delete.','confirmed',1,'2026-10-23 02:13:24','2026-10-23 02:13:24'),(311,'Call','Rosalinda Aquino Tan','daughter','230 V. Rama Ave., Guadalupe, Cebu City','Home','230 V. Rama Ave., Guadalupe, Cebu City','09201234504',NULL,NULL,'Teodoro Bautista Aquino','Teodoro','Bautista','Aquino','2026-10-20','09:15:00',NULL,NULL,NULL,'At-Need',NULL,'DEMO-20261023-04',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'[DEMO] Demo data for the Chapel Status dashboard. Safe to delete.','confirmed',1,'2026-10-23 02:13:24','2026-10-23 02:13:24'),(312,'Walk-in','Gilbert Navarro','son','17 Katipunan St., Labangon, Cebu City','Hospital','Perpetual Succour Hospital','09211234505',NULL,NULL,'Purificacion Reyes Navarro','Purificacion','Reyes','Navarro','2026-10-20','10:15:00',NULL,NULL,NULL,'At-Need',NULL,'DEMO-20261023-05',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'[DEMO] Demo data for the Chapel Status dashboard. Safe to delete.','confirmed',1,'2026-10-23 02:13:24','2026-10-23 02:13:24'),(313,'Walk-in','Evangeline Torres','spouse','5 Urgello St., Sambag II, Cebu City','Hospital','Southwestern University Medical Center','09221234506',NULL,NULL,'Florencio Castillo Torres','Florencio','Castillo','Torres','2026-10-20','11:15:00',NULL,NULL,NULL,'At-Need',NULL,'DEMO-20261023-06',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'[DEMO] Demo data for the Chapel Status dashboard. Safe to delete.','confirmed',1,'2026-10-23 02:13:24','2026-10-23 02:13:24'),(314,'Call','Ramil Gonzales','son','61 M.J. Cuenco Ave., Cebu City','Hospital','Cebu City Medical Center','09231234507',NULL,NULL,'Natividad Flores Gonzales','Natividad','Flores','Gonzales','2026-10-22','12:15:00',NULL,NULL,NULL,'At-Need',NULL,'DEMO-20261023-07',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'[DEMO] Demo data for the Chapel Status dashboard. Safe to delete.','confirmed',1,'2026-10-23 02:13:24','2026-10-23 02:13:24'),(315,'Walk-in','Lilia Pascual','spouse','9 Pope John Paul II Ave., Mabolo, Cebu City','Home','9 Pope John Paul II Ave., Mabolo, Cebu City','09241234508',NULL,NULL,'Rogelio Mercado Pascual','Rogelio','Mercado','Pascual','2026-10-22','13:15:00',NULL,NULL,NULL,'At-Need',NULL,'DEMO-20261023-08',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'[DEMO] Demo data for the Chapel Status dashboard. Safe to delete.','confirmed',1,'2026-10-23 02:13:24','2026-10-23 02:13:24'),(316,'Walk-in','Brgy. Kapitan Josefina Salazar','daughter','33 Sanciangko St., Cebu City','Hospital','St. Vincent General Hospital','09251234509',NULL,NULL,'Ignacio Domingo Salazar','Ignacio','Domingo','Salazar','2026-10-21','14:15:00',NULL,NULL,NULL,'At-Need',NULL,'DEMO-20261023-09',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'[DEMO] Demo data for the Chapel Status dashboard. Safe to delete.','confirmed',1,'2026-10-23 02:13:24','2026-10-23 02:13:24'),(317,'Walk-in','test 2','son','calaanan, cdoc','Home','Balulang ','09057685249','','test@gmail.com','dummy test hello','dummy','test','hello','2026-10-23','09:28:20',NULL,36,35,'At-Need',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'','cancelled',1,NULL,NULL),(318,'Walk-in','please','son','macanhan','Hospital','Madonna & Child Hospital','09068651573','','please@gmail.com','please sana final na','please','sana','final na','2026-10-23','09:34:52',NULL,7,35,'At-Need',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'','completed',1,NULL,NULL),(319,'Walk-in','tester5','son','macanhan','Hospital','carmen','09054668537','','tester@gmail.com','please papasara mi maaaaaamserrrrr','please','papasara','mi maaaaaamserrrrr','2026-10-23','09:46:46',NULL,19,43,'At-Need',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'','completed',1,NULL,NULL),(320,'Walk-in','adan','mother','carmen','Home','carmen','09054668537','','adan@gmail.com','please help us','please','help','us','2026-10-23','10:57:31',NULL,32,33,'At-Need',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,'','completed',1,NULL,NULL);
/*!40000 ALTER TABLE `reservations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `revenue_records`
--

DROP TABLE IF EXISTS `revenue_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `revenue_records` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reservation_id` int(11) DEFAULT NULL,
  `amount` decimal(10,2) DEFAULT NULL,
  `payment_date` date DEFAULT NULL,
  `payment_method` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `revenue_records`
--

LOCK TABLES `revenue_records` WRITE;
/*!40000 ALTER TABLE `revenue_records` DISABLE KEYS */;
INSERT INTO `revenue_records` VALUES (1,5,25000.00,'2026-01-24','Cash'),(2,3,25000.00,'2026-01-25','Cash'),(3,4,15000.00,'2026-01-25','Credit Card');
/*!40000 ALTER TABLE `revenue_records` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `schedule_change_requests`
--

DROP TABLE IF EXISTS `schedule_change_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `schedule_change_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `schedule_id` int(11) NOT NULL,
  `requested_by` int(11) DEFAULT NULL,
  `request_type` enum('update','cancel') NOT NULL DEFAULT 'update',
  `changes_json` text DEFAULT NULL COMMENT 'Proposed field changes (JSON)',
  `reason` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_scrq_schedule` (`schedule_id`),
  KEY `idx_scrq_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `schedule_change_requests`
--

LOCK TABLES `schedule_change_requests` WRITE;
/*!40000 ALTER TABLE `schedule_change_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `schedule_change_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `schedules`
--

DROP TABLE IF EXISTS `schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `schedules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `reservation_id` int(11) DEFAULT NULL,
  `chapel_id` int(11) DEFAULT NULL,
  `role` varchar(255) DEFAULT NULL,
  `date` date DEFAULT NULL,
  `client_name` varchar(255) DEFAULT NULL,
  `embalmer_id` int(11) DEFAULT NULL,
  `driver_id` int(11) DEFAULT NULL,
  `status` varchar(50) DEFAULT 'confirmed',
  `time_in` datetime DEFAULT NULL,
  `is_extended` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `scheduled_start` datetime DEFAULT NULL,
  `scheduled_end` datetime DEFAULT NULL,
  `registry_id` int(11) DEFAULT NULL,
  `end_finalized` tinyint(1) NOT NULL DEFAULT 0,
  `end_finalized_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `chapel_id` (`chapel_id`)
) ENGINE=InnoDB AUTO_INCREMENT=62 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `schedules`
--

LOCK TABLES `schedules` WRITE;
/*!40000 ALTER TABLE `schedules` DISABLE KEYS */;
INSERT INTO `schedules` VALUES (61,1,320,1,NULL,'2026-10-23','adan',NULL,NULL,'confirmed','2026-10-23 11:12:33',0,'2026-10-23 11:00:59',NULL,'2026-10-23 12:00:00','2026-10-26 12:00:00',NULL,0,NULL);
/*!40000 ALTER TABLE `schedules` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `service_categories`
--

DROP TABLE IF EXISTS `service_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `service_categories` (
  `slug` varchar(50) NOT NULL,
  `name` varchar(60) NOT NULL,
  `color` char(7) NOT NULL DEFAULT '#6b7280',
  `is_system` tinyint(1) NOT NULL DEFAULT 0,
  `display_order` int(11) NOT NULL DEFAULT 0,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `service_categories`
--

LOCK TABLES `service_categories` WRITE;
/*!40000 ALTER TABLE `service_categories` DISABLE KEYS */;
INSERT INTO `service_categories` VALUES ('casket','Casket','#d97706',1,2,NULL,'2026-10-22 23:08:00'),('chapel','Room','#3b82f6',1,1,NULL,'2026-10-22 23:08:00'),('embalming','Embalming','#ef4444',1,0,NULL,'2026-10-22 23:08:00'),('equipment_for_chapel_only','Equipment for Chapel Only','#db2777',0,100,1,'2026-10-22 23:09:04'),('flowers','Flowers','#22c55e',1,4,NULL,'2026-10-22 23:08:00'),('memorial','Memorial','#a855f7',1,6,NULL,'2026-10-22 23:08:00'),('other','Other','#6b7280',1,7,NULL,'2026-10-22 23:08:00'),('transport','Transport','#6b7280',1,5,NULL,'2026-10-22 23:08:00'),('urn','Urn','#0ea5e9',1,3,NULL,'2026-10-22 23:08:00');
/*!40000 ALTER TABLE `service_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `service_packages`
--

DROP TABLE IF EXISTS `service_packages`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `service_packages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `code` varchar(20) NOT NULL,
  `description` text DEFAULT NULL,
  `category` enum('basic','standard','premium','deluxe','custom') NOT NULL DEFAULT 'standard',
  `base_price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `default_chapel_id` int(11) DEFAULT NULL,
  `default_room_days` int(10) unsigned DEFAULT NULL,
  `min_duration_hours` int(11) DEFAULT 0,
  `max_duration_hours` int(11) DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `is_customizable` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `casket_type` varchar(150) DEFAULT NULL,
  `casket_inventory_id` int(11) DEFAULT NULL,
  `chapel_only_equipment` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `fk_pkg_chapel` (`default_chapel_id`),
  KEY `fk_pkg_created_by` (`created_by`),
  KEY `idx_package_casket_inventory` (`casket_inventory_id`),
  CONSTRAINT `fk_pkg_chapel` FOREIGN KEY (`default_chapel_id`) REFERENCES `chapels` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_pkg_created_by` FOREIGN KEY (`created_by`) REFERENCES `staff` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=24 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `service_packages`
--

LOCK TABLES `service_packages` WRITE;
/*!40000 ALTER TABLE `service_packages` DISABLE KEYS */;
INSERT INTO `service_packages` VALUES (9,'ORDINARY','AT-ORD','9 days embalming; 9 days home viewing; viewing equipment and interment included in package description. HEARSE included in package price; do not bill it again.','basic',0.00,NULL,NULL,0,0,1,1,NULL,'2026-10-21 01:13:30','2026-10-21 04:23:29','Wood',74,0),(10,'SPECIAL FLAT','AT-SPF','9 days embalming and home viewing. 4 discounted chapel days: common viewing area only. HEARSE included in package price; do not bill it again.','standard',25000.00,NULL,NULL,0,0,1,1,NULL,'2026-10-21 01:13:30','2026-10-21 09:14:28','Wood',75,0),(11,'OMB/OGOY','AT-OMB','9 days embalming and home viewing. 4 discounted chapel days: Room B or C; day 5 onward regular rate. HEARSE included in package price; do not bill it again.','standard',35000.00,NULL,NULL,0,0,1,1,NULL,'2026-10-21 01:13:30','2026-10-21 09:15:39','Wood',76,0),(12,'JUNIOR PLAIN','AT-JRP','9 days embalming and home viewing. 4 discounted chapel days: Room A, B or C; day 5 onward regular rate. HEARSE included in package price; do not bill it again.','standard',0.00,NULL,NULL,0,0,1,1,NULL,'2026-10-21 01:13:30','2026-10-23 11:06:32','Wood',77,0),(13,'ST. HYACINTH','AT-HYA','9 days embalming and home viewing. 4 discounted chapel days: Room B or C; day 5 onward regular rate. HEARSE included in package price; do not bill it again.','premium',52000.00,NULL,NULL,0,0,1,1,NULL,'2026-10-21 01:13:30','2026-10-21 04:25:49','Wood',78,0),(14,'ST. DOROTHY','AT-DOR','9 days embalming and home viewing. 4 discounted chapel days: Room B or C; day 5 onward regular rate. HEARSE included in package price; do not bill it again.','premium',95000.00,NULL,NULL,0,0,1,1,NULL,'2026-10-21 01:13:30','2026-10-21 01:13:30',NULL,NULL,0),(15,'ST. GREGORY/METAL CASKET','AT-GRE','9 days embalming and home viewing. 4 FREE chapel days: Room A, B, C, Ext Left or Ext Right; day 5 onward regular rate. HEARSE included in package price; do not bill it again.','deluxe',140000.00,NULL,NULL,0,0,1,1,NULL,'2026-10-21 01:13:30','2026-10-21 01:13:30',NULL,NULL,0),(16,'ST. CLAIRE/METAL CASKET','AT-CLA','9 days embalming and home viewing. 4 FREE chapel days: Room A, B, C, Ext Left or Ext Right; day 5 onward regular rate. HEARSE included in package price; do not bill it again.','deluxe',150000.00,NULL,NULL,0,0,1,1,NULL,'2026-10-21 01:13:30','2026-10-21 01:13:30',NULL,NULL,0),(17,'ST. BERNADETTE/METAL CASKET','AT-BER','9 days embalming and home viewing. 4 FREE chapel days: Room A, B, C, Ext Left or Ext Right; day 5 onward regular rate. HEARSE included in package price; do not bill it again.','deluxe',180000.00,NULL,NULL,0,0,1,1,NULL,'2026-10-21 01:13:30','2026-10-21 01:13:30',NULL,NULL,0),(18,'ST. ANNE/METAL CASKET','AT-ANN','9 days embalming and home viewing. 4 FREE chapel days: Room A, B, C, Ext Left or Ext Right; day 5 onward regular rate. HEARSE included in package price; do not bill it again.','deluxe',230000.00,NULL,NULL,0,0,1,1,NULL,'2026-10-21 01:13:30','2026-10-21 01:13:30',NULL,NULL,0),(19,'CSWD','LG-CSW','LGU: 5 days home viewing; day 6 onward PHP 1,500/day; viewing equipment and interment included in package description. HEARSE included in package price; do not bill it again.','basic',8000.00,NULL,NULL,0,0,1,1,NULL,'2026-10-21 01:13:30','2026-10-21 09:19:35','Wood',74,0),(20,'LGU BRGY. CARMEN','LG-CAR','LGU: 3 days home viewing; day 4 onward PHP 1,500/day; viewing equipment and interment included in package description. HEARSE included in package price; do not bill it again.','basic',0.00,NULL,NULL,0,0,1,1,NULL,'2026-10-21 01:13:30','2026-10-21 04:22:10','Wood',74,0),(21,'LGU OPOL','LG-OPO','LGU: 5 days home viewing; day 6 onward PHP 1,500/day; viewing equipment and interment included in package description. HEARSE included in package price; do not bill it again.','basic',0.00,NULL,NULL,0,0,1,1,NULL,'2026-10-21 01:13:30','2026-10-21 04:22:43','Wood',74,0),(23,'Equipment for Chapel Only','EP-01','','basic',0.00,NULL,NULL,0,0,1,1,1,'2026-10-22 23:11:35','2026-10-22 23:11:35','',NULL,0);
/*!40000 ALTER TABLE `service_packages` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `service_types`
--

DROP TABLE IF EXISTS `service_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `service_types` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `base_price` decimal(10,2) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `service_types`
--

LOCK TABLES `service_types` WRITE;
/*!40000 ALTER TABLE `service_types` DISABLE KEYS */;
INSERT INTO `service_types` VALUES (1,'Traditional Service','Full traditional funeral service with viewing, ceremony, and burial',25000.00),(2,'Memorial Service','Memorial service without the body present',15000.00),(3,'Cremation Service','Direct cremation service with memorial options',18000.00),(4,'Graveside Service','Simple graveside ceremony',8000.00),(5,'Celebration of Life','Personalized celebration of life ceremony',12000.00),(6,'Green Burial','Environmentally friendly burial service',20000.00),(7,'Military Service','Funeral service with military honors',22000.00),(8,'Direct Burial','Simple direct burial without ceremony',10000.00),(9,'Viewing Service','Viewing service only',5000.00),(10,'Full Package Service','Complete funeral service package with all amenities',35000.00);
/*!40000 ALTER TABLE `service_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `services`
--

DROP TABLE IF EXISTS `services`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `services` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `code` varchar(20) NOT NULL,
  `description` text DEFAULT NULL,
  `category` varchar(50) NOT NULL DEFAULT 'other',
  `default_room_id` int(11) DEFAULT NULL,
  `default_room_price` decimal(10,2) DEFAULT NULL,
  `default_room_days` int(10) unsigned DEFAULT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `unit` varchar(20) NOT NULL DEFAULT 'service',
  `duration_hours` int(11) DEFAULT 0,
  `display_order` int(11) DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `is_customizable` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `fk_service_created_by` (`created_by`),
  CONSTRAINT `fk_service_created_by` FOREIGN KEY (`created_by`) REFERENCES `staff` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `services`
--

LOCK TABLES `services` WRITE;
/*!40000 ALTER TABLE `services` DISABLE KEYS */;
INSERT INTO `services` VALUES (15,'9 DAYS EMBALMING','EM-01','','embalming',NULL,NULL,NULL,0.00,'service',0,0,1,0,1,'2026-10-20 23:47:20','2026-10-20 23:50:54'),(16,'9 DAYS HOME VIEWING','HV-01','','other',NULL,NULL,NULL,0.00,'service',0,0,1,0,1,'2026-10-20 23:50:31','2026-10-20 23:50:31'),(17,'HEARSE','H-01','Provides transportation of the deceased from the funeral home or viewing location to the cemetery or designated burial site using a funeral hearse.','transport',NULL,NULL,NULL,0.00,'service',0,0,1,0,1,'2026-10-20 23:55:35','2026-10-20 23:55:35'),(18,'CHAPEL ACCOMODATION','CA-01','Provides a comfortable and designated viewing area for the deceased, allowing family members, relatives, and visitors to gather, pay their respects, and hold memorial services during the wake period.','chapel',1,NULL,NULL,0.00,'service',0,0,1,0,1,'2026-10-20 23:58:06','2026-10-20 23:58:06'),(19,'5DAYS HOME VIEWING','HV-02','','memorial',NULL,NULL,NULL,0.00,'service',0,0,1,0,1,'2026-10-21 09:17:36','2026-10-21 09:17:36'),(20,'5 DAYS EMBALMING','EM-02','','embalming',NULL,NULL,NULL,0.00,'service',0,0,0,0,1,'2026-10-21 09:18:48','2026-10-22 23:04:13'),(21,'Equipment for Chapel Only','EFCO-01','','equipment_for_chapel_only',NULL,NULL,NULL,0.00,'service',0,0,1,0,1,'2026-10-22 23:09:37','2026-10-22 23:09:37');
/*!40000 ALTER TABLE `services` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `staff`
--

DROP TABLE IF EXISTS `staff`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `full_name` varchar(50) NOT NULL,
  `username` varchar(50) DEFAULT NULL,
  `email` varchar(25) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `remember_token` varchar(255) DEFAULT NULL,
  `role` enum('admin','head_manager','administrative_staff','embalmer','driver','employee','helper') NOT NULL DEFAULT 'administrative_staff',
  `can_manage_reservations` tinyint(1) NOT NULL DEFAULT 1,
  `notify_reservations` tinyint(1) NOT NULL DEFAULT 1,
  `status` varchar(50) DEFAULT 'active',
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=44 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `staff`
--

LOCK TABLES `staff` WRITE;
/*!40000 ALTER TABLE `staff` DISABLE KEYS */;
INSERT INTO `staff` VALUES (1,'Juan Dela Cruz','Admin','juan@eternalbookings.com','$2y$10$Eqr4yvfBsHJ6VBSZ3iTC5OQZdmX6nI4vqXBEbGMImn.NIWEB7C4nm',NULL,'admin',1,1,'active','2026-01-01 00:00:00','2026-09-28 16:35:10'),(2,'Maria Santos',NULL,NULL,NULL,NULL,'embalmer',0,0,'active','2026-01-01 00:00:00','2026-10-11 20:06:45'),(3,'Roberto Reyes',NULL,NULL,NULL,NULL,'driver',0,0,'active','2026-01-01 00:00:00','2026-10-11 20:06:45'),(4,'Ana Lim','alim','ana@eternalbookings.com','$2y$10$1SwvpZa9QGwP1Xjq4qmAJOCrlrKeXb58gWVqcqD1nftBcCgFDlLQe',NULL,'employee',1,1,'active','2026-01-01 00:00:00','2026-03-18 19:34:33'),(5,'Carlo Mendoza','cmendoza','carlo@eternalbookings.com','$2y$10$1SwvpZa9QGwP1Xjq4qmAJOCrlrKeXb58gWVqcqD1nftBcCgFDlLQe',NULL,'employee',1,1,'active','2026-01-01 00:00:00','2026-03-18 19:34:33'),(6,'Caryl Bigcas','Caryl Bigcas','caryl@gmail.com','$2y$10$4KaJ530QOxTDFyBtpqvS0O8V88Lu0XFBp7EZfBTJjUZ6ffdfFw/T2',NULL,'employee',1,1,'active','2026-03-18 22:02:19','2026-03-18 22:02:19'),(7,'Renz Rosales',NULL,NULL,NULL,NULL,'driver',0,0,'active','2026-03-18 23:06:49','2026-10-11 20:06:45'),(8,'Claire Merto',NULL,NULL,NULL,NULL,'embalmer',0,0,'active','2026-03-18 23:32:48','2026-10-11 20:06:45'),(9,'Ramon Dela Cruz',NULL,NULL,NULL,NULL,'embalmer',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(10,'Lourdes Bautista',NULL,NULL,NULL,NULL,'embalmer',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(11,'Eduardo Reyes',NULL,NULL,NULL,NULL,'embalmer',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(12,'Natividad Santos',NULL,NULL,NULL,NULL,'embalmer',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(13,'Bernardo Garcia',NULL,NULL,NULL,NULL,'embalmer',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(14,'Corazon Villanueva',NULL,NULL,NULL,NULL,'embalmer',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(15,'Arturo Mendoza',NULL,NULL,NULL,NULL,'embalmer',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(16,'Felicitas Torres',NULL,NULL,NULL,NULL,'embalmer',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(17,'Virgilio Ramos',NULL,NULL,NULL,NULL,'embalmer',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(18,'Josefina Castillo',NULL,NULL,NULL,NULL,'embalmer',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(19,'Miguel Santos',NULL,NULL,NULL,NULL,'driver',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(20,'Jose Ramirez',NULL,NULL,NULL,NULL,'driver',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(21,'Carlos Dela Cruz',NULL,NULL,NULL,NULL,'driver',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(22,'Roberto Flores',NULL,NULL,NULL,NULL,'driver',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(23,'Ernesto Lim',NULL,NULL,NULL,NULL,'driver',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(24,'Antonio Navarro',NULL,NULL,NULL,NULL,'driver',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(25,'Domingo Aquino',NULL,NULL,NULL,NULL,'driver',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(26,'Francisco Cruz',NULL,NULL,NULL,NULL,'driver',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(27,'Renato Pascual',NULL,NULL,NULL,NULL,'driver',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(28,'Isidro Ocampo',NULL,NULL,NULL,NULL,'driver',0,0,'active','2026-03-19 11:15:47','2026-10-11 20:06:45'),(29,'employee_2','employee_2','employee_2@gmail.com','$2y$10$/nCjZSNXLwXZ.NNClmP15eG6m/S1SwWccrTCLdq0ZIJadCXnE0yiO',NULL,'employee',1,1,'active','2026-07-02 00:05:33','2026-07-02 00:05:33'),(30,'Roman',NULL,NULL,NULL,NULL,'helper',1,1,'active','2026-09-01 00:36:56','2026-10-11 20:06:45'),(31,'lemchi',NULL,NULL,NULL,NULL,'helper',1,1,'active','2026-09-01 14:23:39','2026-10-11 20:06:45'),(32,'Juan Dela Cruz',NULL,NULL,NULL,NULL,'driver',0,1,'active','2026-09-01 14:39:42','2026-10-11 20:06:45'),(33,'Mark Anthony Reyes',NULL,NULL,NULL,NULL,'helper',0,1,'active','2026-09-01 14:39:42','2026-10-11 20:06:45'),(34,'Joshua Santos',NULL,NULL,NULL,NULL,'driver',0,1,'active','2026-09-01 14:39:42','2026-10-11 20:06:45'),(35,'Daniel Cruz',NULL,NULL,NULL,NULL,'helper',0,1,'active','2026-09-01 14:39:42','2026-10-11 20:06:45'),(36,'Kevin Ramirez',NULL,NULL,NULL,NULL,'driver',0,1,'active','2026-09-01 14:39:42','2026-10-11 20:06:45'),(37,'Patrick Garcia',NULL,NULL,NULL,NULL,'helper',0,1,'active','2026-09-01 14:39:42','2026-10-11 20:06:45'),(38,'Head Manager','headmanager','headmanager@fis.local','$2y$10$aG8lV2wK5tUf/kF1k.tmfeA5DcrxG6wHfF9LNyg1aguQR7SWJbYYa',NULL,'head_manager',1,1,'active','2026-09-22 13:07:40','2026-10-11 22:03:28'),(39,'Administrative Staff','adminstaff','adminstaff@fis.local','$2y$10$x/6T83wGtMdpgcoxf4D7telGgW/nuCLh2CglJYlhSHR/SwA.xYq6q',NULL,'administrative_staff',1,1,'active','2026-09-22 13:07:40','2026-10-11 22:03:28'),(43,'Daniel Rose',NULL,NULL,NULL,NULL,'helper',1,1,'active','2026-10-11 20:12:01','2026-10-11 20:12:01');
/*!40000 ALTER TABLE `staff` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_permissions`
--

DROP TABLE IF EXISTS `user_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_permissions` (
  `staff_id` int(11) NOT NULL,
  `permission` varchar(80) NOT NULL,
  `action` varchar(20) NOT NULL,
  `allowed` tinyint(1) NOT NULL DEFAULT 0,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`staff_id`,`permission`,`action`),
  CONSTRAINT `fk_user_permissions_action_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_permissions`
--

LOCK TABLES `user_permissions` WRITE;
/*!40000 ALTER TABLE `user_permissions` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_permissions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_permissions_page_backup`
--

DROP TABLE IF EXISTS `user_permissions_page_backup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_permissions_page_backup` (
  `staff_id` int(11) NOT NULL,
  `permission` varchar(80) NOT NULL,
  `allowed` tinyint(1) NOT NULL DEFAULT 0,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`staff_id`,`permission`),
  CONSTRAINT `fk_user_permissions_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_permissions_page_backup`
--

LOCK TABLES `user_permissions_page_backup` WRITE;
/*!40000 ALTER TABLE `user_permissions_page_backup` DISABLE KEYS */;
/*!40000 ALTER TABLE `user_permissions_page_backup` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vehicle_fuel_logs`
--

DROP TABLE IF EXISTS `vehicle_fuel_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_fuel_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `trip_id` int(11) DEFAULT NULL,
  `date` date NOT NULL,
  `liters` decimal(8,2) NOT NULL,
  `cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `odometer` int(10) unsigned DEFAULT NULL,
  `station` varchar(120) DEFAULT NULL,
  `receipt_path` varchar(255) DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_vfuel_vehicle` (`vehicle_id`,`date`),
  KEY `idx_vfuel_trip` (`trip_id`),
  CONSTRAINT `fk_vfuel_trip` FOREIGN KEY (`trip_id`) REFERENCES `fleet_trips` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_vfuel_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vehicle_fuel_logs`
--

LOCK TABLES `vehicle_fuel_logs` WRITE;
/*!40000 ALTER TABLE `vehicle_fuel_logs` DISABLE KEYS */;
/*!40000 ALTER TABLE `vehicle_fuel_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vehicle_inspections`
--

DROP TABLE IF EXISTS `vehicle_inspections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_inspections` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `trip_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `inspection_type` enum('pre_trip','post_trip') NOT NULL DEFAULT 'pre_trip',
  `fuel_level` enum('empty','quarter','half','three_quarter','full') NOT NULL,
  `is_clean` tinyint(1) NOT NULL DEFAULT 0,
  `stretcher_present` tinyint(1) NOT NULL DEFAULT 0,
  `body_bag_supply` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `lights_ok` tinyint(1) NOT NULL DEFAULT 0,
  `tires_ok` tinyint(1) NOT NULL DEFAULT 0,
  `damage_notes` text DEFAULT NULL,
  `inspected_by` int(11) DEFAULT NULL,
  `inspected_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_vinsp_trip` (`trip_id`,`inspection_type`),
  KEY `fk_vinsp_vehicle` (`vehicle_id`),
  CONSTRAINT `fk_vinsp_trip` FOREIGN KEY (`trip_id`) REFERENCES `fleet_trips` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_vinsp_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vehicle_inspections`
--

LOCK TABLES `vehicle_inspections` WRITE;
/*!40000 ALTER TABLE `vehicle_inspections` DISABLE KEYS */;
/*!40000 ALTER TABLE `vehicle_inspections` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vehicle_maintenance`
--

DROP TABLE IF EXISTS `vehicle_maintenance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicle_maintenance` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `maintenance_type` enum('change_oil','tire','repair','inspection','cleaning','registration') NOT NULL,
  `description` text DEFAULT NULL,
  `service_date` date NOT NULL,
  `next_due_date` date DEFAULT NULL,
  `next_due_odometer` int(10) unsigned DEFAULT NULL,
  `cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `shop_name` varchar(120) DEFAULT NULL,
  `status` enum('scheduled','in_progress','completed','cancelled') NOT NULL DEFAULT 'completed',
  `receipt_path` varchar(255) DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_vmaint_vehicle` (`vehicle_id`,`service_date`),
  KEY `idx_vmaint_due` (`next_due_date`),
  CONSTRAINT `fk_vmaint_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vehicle_maintenance`
--

LOCK TABLES `vehicle_maintenance` WRITE;
/*!40000 ALTER TABLE `vehicle_maintenance` DISABLE KEYS */;
/*!40000 ALTER TABLE `vehicle_maintenance` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vehicles`
--

DROP TABLE IF EXISTS `vehicles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vehicles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `plate_number` varchar(20) NOT NULL,
  `vehicle_name` varchar(100) NOT NULL,
  `type` enum('hearse','pickup_van','service_vehicle','family_car') NOT NULL DEFAULT 'pickup_van',
  `brand` varchar(60) DEFAULT NULL,
  `model` varchar(60) DEFAULT NULL,
  `year` smallint(6) DEFAULT NULL,
  `color` varchar(40) DEFAULT NULL,
  `seating_capacity` tinyint(3) unsigned DEFAULT NULL,
  `status` enum('available','in_use','maintenance','out_of_service') NOT NULL DEFAULT 'available',
  `current_odometer` int(10) unsigned NOT NULL DEFAULT 0,
  `fuel_type` varchar(20) DEFAULT NULL,
  `or_cr_number` varchar(60) DEFAULT NULL,
  `registration_expiry` date DEFAULT NULL,
  `insurance_expiry` date DEFAULT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vehicle_plate` (`plate_number`),
  KEY `idx_vehicle_status` (`status`,`type`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vehicles`
--

LOCK TABLES `vehicles` WRITE;
/*!40000 ALTER TABLE `vehicles` DISABLE KEYS */;
INSERT INTO `vehicles` VALUES (1,'SGF 1001','Hearse 1 (Main)','hearse','Toyota','Hiace Commuter',2021,'Black',3,'available',48250,'Diesel',NULL,'2027-03-31','2027-03-31',NULL,'Primary hearse for burial processions.','2026-10-22 21:23:14','2026-10-22 21:23:14'),(2,'SGF 1002','Hearse 2','hearse','Nissan','Urvan NV350',2019,'White',3,'available',91310,'Diesel',NULL,'2026-12-15','2026-12-15',NULL,'Back-up hearse.','2026-10-22 21:23:14','2026-10-22 21:23:14'),(3,'SGF 2001','Pick-up Van 1','pickup_van','Toyota','Hiace',2020,'Gray',4,'available',65400,'Diesel',NULL,'2027-06-30','2027-06-30',NULL,'Retrieval van with stretcher.','2026-10-22 21:23:14','2026-10-22 21:23:14'),(4,'SGF 2002','Pick-up Van 2','pickup_van','Hyundai','Starex',2018,'White',4,'available',120780,'Diesel',NULL,'2027-01-31','2027-01-31',NULL,'Retrieval van with stretcher.','2026-10-22 21:23:14','2026-10-22 21:23:14'),(5,'SGF 3001','Service Vehicle 1','service_vehicle','Mitsubishi','L300',2017,'White',3,'available',143900,'Diesel',NULL,'2027-09-30','2027-09-30',NULL,'Equipment and flower delivery.','2026-10-22 21:23:14','2026-10-22 21:23:14');
/*!40000 ALTER TABLE `vehicles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'fis_main'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-10-23 12:12:00
