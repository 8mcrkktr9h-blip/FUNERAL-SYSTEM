-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Sep 29, 2026 at 08:23 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";
DROP TABLE IF EXISTS `vehicles`;


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `fis_main`
--

-- --------------------------------------------------------

--
-- Table structure for table `activities`
--

CREATE TABLE `activities` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `activity_type` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `activities`
--

INSERT INTO `activities` (`id`, `user_id`, `staff_id`, `activity_type`, `description`, `created_at`, `updated_at`) VALUES
(1, 1, 1, 'reservation', 'Created new reservation for Johnson Family', '2026-01-20 10:05:00', NULL),
(2, 1, 1, 'reservation', 'Updated reservation status for Dignidad Family to confirmed', '2026-01-18 10:00:00', NULL),
(3, 2, 2, 'reservation', 'Created new reservation for Montefalco Family', '2026-01-19 14:30:00', NULL),
(4, 1, 1, 'inventory', 'Updated inventory quantity for White Rose Arrangement', '2026-01-20 11:00:00', NULL),
(5, 1, 1, 'reservation', 'Completed service for Santos Family', '2026-01-24 18:30:00', NULL),
(6, 1, 1, 'login', 'User logged in', NULL, NULL),
(7, 1, 1, 'logout', 'User logged out', NULL, NULL),
(8, 2, 2, 'login', 'User logged in', NULL, NULL),
(9, 1, 1, 'login', 'User logged in', NULL, NULL),
(10, 1, 1, 'login', 'User logged in', NULL, NULL),
(11, 1, 1, 'login', 'User logged in', NULL, NULL),
(12, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-03-18 20:17:37', NULL),
(13, NULL, 1, 'logout', 'Juan Dela Cruz (admin) logged out', '2026-03-18 20:38:16', NULL),
(14, NULL, 2, 'login', 'Maria Santos (embalmer) logged in', '2026-03-18 20:38:32', NULL),
(15, NULL, 2, 'logout', 'Maria Santos (embalmer) logged out', '2026-03-18 21:54:53', NULL),
(16, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-03-18 21:55:00', NULL),
(17, NULL, 1, 'staff', 'Juan Dela Cruz created staff account: Caryl Bigcas (employee)', '2026-03-18 22:02:19', NULL),
(18, NULL, 1, 'logout', 'Juan Dela Cruz (admin) logged out', '2026-03-18 22:04:30', NULL),
(19, NULL, 6, 'login', 'Caryl Bigcas (employee) logged in', '2026-03-18 22:04:39', NULL),
(20, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-03-18 22:06:53', NULL),
(21, NULL, 6, 'logout', 'Caryl Bigcas (employee) logged out', '2026-03-18 22:07:33', NULL),
(22, NULL, 1, 'logout', 'Juan Dela Cruz (admin) logged out', '2026-03-18 22:07:56', NULL),
(23, NULL, 6, 'login', 'Caryl Bigcas (employee) logged in', '2026-03-18 22:08:10', NULL),
(24, NULL, 2, 'login', 'Maria Santos (embalmer) logged in', '2026-03-18 22:09:17', NULL),
(25, NULL, 2, 'logout', 'Maria Santos (embalmer) logged out', '2026-03-18 22:09:32', NULL),
(26, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-03-18 22:09:39', NULL),
(27, NULL, 1, 'logout', 'Juan Dela Cruz (admin) logged out', '2026-03-18 22:17:18', NULL),
(28, NULL, 6, 'login', 'Caryl Bigcas (employee) logged in', '2026-03-18 22:17:25', NULL),
(29, NULL, 6, 'logout', 'Caryl Bigcas (employee) logged out', '2026-03-18 22:28:04', NULL),
(30, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-03-18 22:28:14', NULL),
(31, NULL, 1, 'staff', 'Juan Dela Cruz created staff account: Renz Rosales (driver)', '2026-03-18 23:06:49', NULL),
(32, NULL, 1, 'staff', 'Juan Dela Cruz created staff account: Claire Merto (embalmer)', '2026-03-18 23:32:48', NULL),
(33, NULL, 1, 'schedule', 'Created new schedule for Guevarra Family â€” Chapel A (Main) on Mar 20, 2026', '2026-03-19 00:53:30', NULL),
(34, NULL, 1, 'reservation', 'Created new reservation for Kemparahas Family â€” Full Package Service on Mar 20, 2026', '2026-03-19 00:55:23', NULL),
(35, NULL, 1, 'schedule', 'Created new schedule for Alcantara Family â€” Chapel B (Garden View) on Mar 19, 2026', '2026-03-19 11:20:11', NULL),
(36, NULL, 1, 'logout', 'Juan Dela Cruz (admin) logged out', '2026-03-19 14:11:38', NULL),
(37, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-03-19 14:13:05', NULL),
(38, NULL, 1, 'inventory', 'Juan Dela Cruz added inventory item: dubdsub', '2026-03-19 15:54:56', NULL),
(39, NULL, 1, 'inventory', 'Juan Dela Cruz updated inventory item: kabuang', '2026-03-19 15:56:20', NULL),
(40, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-07-01 23:55:13', NULL),
(41, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-07-01 23:59:45', NULL),
(42, NULL, 1, 'logout', 'Juan Dela Cruz (admin) logged out', '2026-07-02 00:03:50', NULL),
(43, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-07-02 00:04:56', NULL),
(44, NULL, 1, 'staff', 'Juan Dela Cruz created staff account: employee_2 (employee)', '2026-07-02 00:05:33', NULL),
(45, NULL, 1, 'logout', 'Juan Dela Cruz (admin) logged out', '2026-07-02 00:05:51', NULL),
(46, NULL, 29, 'login', 'employee_2 (employee) logged in', '2026-07-02 00:06:02', NULL),
(47, NULL, 29, 'logout', 'employee_2 (employee) logged out', '2026-07-07 10:45:51', NULL),
(48, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-07-07 13:04:16', NULL),
(49, NULL, 1, 'logout', 'Juan Dela Cruz (admin) logged out', '2026-07-07 13:04:21', NULL),
(50, NULL, 29, 'login', 'employee_2 (employee) logged in', '2026-07-07 13:04:29', NULL),
(51, NULL, 29, 'logout', 'employee_2 (employee) logged out', '2026-07-07 13:04:47', NULL),
(52, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-07-07 13:15:26', NULL),
(53, NULL, 1, 'logout', 'Juan Dela Cruz (admin) logged out', '2026-07-07 13:26:43', NULL),
(54, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-07-07 13:53:05', NULL),
(55, NULL, 1, 'reservation', 'Created new reservation for Rauto — Memorial Service on Jul 7, 2026', '2026-07-07 13:58:16', NULL),
(56, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-07-07 14:01:17', NULL),
(57, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-07-07 14:01:35', NULL),
(58, NULL, 1, 'schedule', 'Created new schedule for Rauto — Chapel B (Garden View) on Jul 7, 2026', '2026-07-07 14:02:17', NULL),
(59, NULL, 1, 'schedule', 'Created new schedule for Gatmaitan Family — Chapel A (Main) on Jun 1, 2026', '2026-07-07 14:02:57', NULL),
(60, NULL, 1, 'inventory', 'Juan Dela Cruz added inventory item: St Gregory', '2026-07-07 14:05:22', NULL),
(61, NULL, 1, 'logout', 'Juan Dela Cruz (admin) logged out', '2026-08-02 19:59:13', NULL),
(62, NULL, 29, 'login', 'employee_2 (employee) logged in', '2026-08-02 20:00:32', NULL),
(63, NULL, 29, 'logout', 'employee_2 (employee) logged out', '2026-08-02 20:54:43', NULL),
(64, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-08-02 20:54:49', NULL),
(65, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-08-16 10:37:34', NULL),
(66, NULL, 1, 'reservation', 'Created new reservation for fkomg — Graveside Service on Aug 8, 2026', '2026-08-16 13:48:22', NULL),
(67, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-08-16 13:51:50', NULL),
(68, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-08-20 10:21:09', NULL),
(69, NULL, 1, 'logout', 'Juan Dela Cruz (admin) logged out', '2026-08-27 23:17:40', NULL),
(70, NULL, 29, 'login', 'employee_2 (employee) logged in', '2026-08-27 23:17:59', NULL),
(71, NULL, 29, 'logout', 'employee_2 (employee) logged out', '2026-08-27 23:19:40', NULL),
(72, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-08-27 23:19:48', NULL),
(73, NULL, 1, 'logout', 'Juan Dela Cruz (admin) logged out', '2026-08-29 09:11:27', NULL),
(74, NULL, 29, 'login', 'employee_2 (employee) logged in', '2026-08-29 09:11:37', NULL),
(75, NULL, 29, 'reservation', 'Created new reservation for few — Memorial Service on May 8, 2003', '2026-08-29 09:13:18', NULL),
(76, NULL, 29, 'reservation', 'Created new reservation for dwdq — Graveside Service on Mar 8, 2026', '2026-08-30 23:52:00', NULL),
(77, NULL, 29, 'reservation', 'Requested a update on reservation #256 — pending Admin approval (30-minute lockout)', '2026-08-31 00:48:27', NULL),
(78, NULL, 1, 'reservation', 'Approved reservation change request #1 (reservation #256)', '2026-08-31 00:49:19', NULL),
(79, NULL, 29, 'logout', 'employee_2 (employee) logged out', '2026-09-01 00:27:53', NULL),
(80, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-09-01 00:28:03', NULL),
(81, NULL, 1, 'staff', 'Juan Dela Cruz created staff account: Roman (helper)', '2026-09-01 00:36:56', NULL),
(82, NULL, 1, 'schedule', 'Created new schedule for dwdq — Chapel A (Main) on Sep 1, 2026', '2026-09-01 00:53:30', NULL),
(83, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #11', '2026-09-01 00:53:43', NULL),
(84, NULL, 1, 'schedule', 'Marked extended status for schedule #11', '2026-09-01 00:53:49', NULL),
(85, NULL, 1, 'schedule', 'Checked out chapel usage for schedule #11', '2026-09-01 00:54:18', NULL),
(86, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-09-01 09:44:20', NULL),
(87, NULL, 1, 'reservation', 'Updated reservation #254 for fkomg (Admin override within 30-minute lockout window)', '2026-09-01 11:45:26', NULL),
(88, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #11', '2026-09-01 11:46:43', NULL),
(89, NULL, 1, 'schedule', 'Set chapel #1 status to Fully Booked', '2026-09-01 11:46:44', NULL),
(90, NULL, 1, 'schedule', 'Set chapel #1 status to Available', '2026-09-01 11:46:45', NULL),
(91, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-01 12:53:58', NULL),
(92, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #11', '2026-09-01 13:15:43', NULL),
(93, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #11', '2026-09-01 13:15:45', NULL),
(94, NULL, 1, 'schedule', 'Created new schedule for few — Chapel C (Small Intimate) on May 8, 2003', '2026-09-01 13:16:28', NULL),
(95, NULL, 1, 'schedule', 'Updated schedule #12 (status: confirmed)', '2026-09-01 13:16:38', NULL),
(96, NULL, 1, 'schedule', 'Updated schedule #12 (status: confirmed)', '2026-09-01 13:16:59', NULL),
(97, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:10', NULL),
(98, NULL, 1, 'schedule', 'Checked out chapel usage for schedule #12', '2026-09-01 13:17:10', NULL),
(99, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:10', NULL),
(100, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:11', NULL),
(101, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:12', NULL),
(102, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:12', NULL),
(103, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:13', NULL),
(104, NULL, 1, 'schedule', 'Set chapel #3 status to Fully Booked', '2026-09-01 13:17:14', NULL),
(105, NULL, 1, 'schedule', 'Set chapel #3 status to Available', '2026-09-01 13:17:15', NULL),
(106, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:16', NULL),
(107, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:17', NULL),
(108, NULL, 1, 'schedule', 'Set chapel #3 status to Maintenance', '2026-09-01 13:17:19', NULL),
(109, NULL, 1, 'schedule', 'Set chapel #3 status to Available', '2026-09-01 13:17:20', NULL),
(110, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:21', NULL),
(111, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:22', NULL),
(112, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:22', NULL),
(113, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:22', NULL),
(114, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:22', NULL),
(115, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:22', NULL),
(116, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:23', NULL),
(117, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:23', NULL),
(118, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:24', NULL),
(119, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:25', NULL),
(120, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #12', '2026-09-01 13:17:25', NULL),
(121, NULL, 1, 'schedule', 'Set chapel #3 status to Fully Booked', '2026-09-01 13:17:34', NULL),
(122, NULL, 1, 'schedule', 'Set chapel #3 status to Available', '2026-09-01 13:17:35', NULL),
(123, NULL, 1, 'schedule', 'Updated schedule #12 (status: confirmed)', '2026-09-01 13:17:45', NULL),
(124, NULL, 1, 'schedule', 'Created new schedule for fkomg — Chapel D (Memorial Hall) on Sep 1, 2026', '2026-09-01 13:20:46', NULL),
(125, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #13', '2026-09-01 13:20:49', NULL),
(126, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-01 13:27:19', NULL),
(127, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-01 13:33:21', NULL),
(128, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-01 13:34:57', NULL),
(129, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-01 13:41:43', NULL),
(130, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-01 13:41:47', NULL),
(131, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-01 13:41:55', NULL),
(132, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-01 13:43:35', NULL),
(133, NULL, 1, 'billing', 'Generated SOA generated successfully: SOA-000002 for Marites', '2026-09-01 13:46:31', NULL),
(134, NULL, 1, 'reservation', 'Created new reservation for Chemy Sanchez — Pick-up: Home — Cogon on Sep 1, 2026', '2026-09-01 14:07:29', NULL),
(135, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-01 14:10:57', NULL),
(136, NULL, 1, 'schedule', 'Updated schedule #11 (status: confirmed) — Admin override after the 30-minute editing window', '2026-09-01 14:11:19', NULL),
(137, NULL, 1, 'schedule', 'Created new schedule for Chemy Sanchez — Chapel A (Main) on Sep 1, 2026', '2026-09-01 14:12:06', NULL),
(138, NULL, 1, 'schedule', 'Checked out chapel usage for schedule #13', '2026-09-01 14:12:16', NULL),
(139, NULL, 1, 'schedule', 'Set chapel #4 status to Fully Booked', '2026-09-01 14:12:27', NULL),
(140, NULL, 1, 'schedule', 'Set chapel #4 status to Available', '2026-09-01 14:12:29', NULL),
(141, NULL, 1, 'schedule', 'Updated schedule #11 (status: completed) — Admin override after the 30-minute editing window', '2026-09-01 14:12:40', NULL),
(142, NULL, 1, 'schedule', 'Updated schedule #12 (status: completed)', '2026-09-01 14:13:38', NULL),
(143, NULL, 1, 'schedule', 'Updated schedule #13 (status: completed)', '2026-09-01 14:13:54', NULL),
(144, NULL, 1, 'reservation', 'Created new reservation for rennr — Pick-up: Home — Carinugan Balulang on Sep 1, 2026', '2026-09-01 14:23:08', NULL),
(145, NULL, 1, 'staff', 'Juan Dela Cruz created staff account: lemchi (helper)', '2026-09-01 14:23:39', NULL),
(146, NULL, 1, 'reservation', 'Updated reservation #258 for rennr (Admin override within 30-minute lockout window)', '2026-09-01 14:24:26', NULL),
(147, NULL, 1, 'reservation', 'Updated reservation #258 for rennr (Admin override within 30-minute lockout window)', '2026-09-01 14:25:18', NULL),
(148, NULL, 1, 'reservation', 'Updated reservation #258 for rennr (Admin override within 30-minute lockout window)', '2026-09-01 14:25:30', NULL),
(149, NULL, 1, 'schedule', 'Set chapel #1 status to Fully Booked', '2026-09-01 14:25:51', NULL),
(150, NULL, 1, 'schedule', 'Set chapel #1 status to Available', '2026-09-01 14:25:53', NULL),
(151, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #14', '2026-09-01 14:25:57', NULL),
(152, NULL, 1, 'schedule', 'Checked out chapel usage for schedule #14', '2026-09-01 14:26:08', NULL),
(153, NULL, 1, 'schedule', 'Set chapel #2 status to Fully Booked', '2026-09-01 14:26:19', NULL),
(154, NULL, 1, 'schedule', 'Set chapel #2 status to Available', '2026-09-01 14:26:20', NULL),
(155, NULL, 1, 'schedule', 'Set chapel #1 status to Fully Booked', '2026-09-01 14:26:24', NULL),
(156, NULL, 1, 'schedule', 'Set chapel #1 status to Available', '2026-09-01 14:26:25', NULL),
(157, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #14', '2026-09-01 14:26:25', NULL),
(158, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #14', '2026-09-01 14:26:26', NULL),
(159, NULL, 1, 'schedule', 'Set chapel #1 status to Fully Booked', '2026-09-01 14:26:27', NULL),
(160, NULL, 1, 'schedule', 'Set chapel #1 status to Available', '2026-09-01 14:26:28', NULL),
(161, NULL, 1, 'staff', 'Juan Dela Cruz updated staff account ID: 30', '2026-09-01 14:36:36', NULL),
(162, NULL, 1, 'reservation', 'Updated reservation #1 for Santos', '2026-09-01 14:40:10', NULL),
(163, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-09-01 15:02:08', NULL),
(164, NULL, 1, 'reservation', 'Created new reservation for junjun — Pick-up: Home — Carinugan, Balulang on Sep 1, 2026', '2026-09-01 15:05:44', NULL),
(165, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-01 15:09:02', NULL),
(166, NULL, 1, 'schedule', 'Created new schedule for junjun — Chapel B (Garden View) on Sep 1, 2026', '2026-09-01 15:09:45', NULL),
(167, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #15', '2026-09-01 15:10:03', NULL),
(168, NULL, 1, 'schedule', 'Marked extended status for schedule #15', '2026-09-01 15:10:16', NULL),
(169, NULL, 1, 'schedule', 'Checked out chapel usage for schedule #15', '2026-09-01 15:10:29', NULL),
(170, NULL, 1, 'billing', 'Generated SOA generated successfully: SOA-000003 for Junjun', '2026-09-01 15:12:25', NULL),
(171, NULL, 1, 'billing', 'Recorded a Cash payment of ₱5,000.00 on SOA-000003', '2026-09-01 15:13:05', NULL),
(172, NULL, 1, 'billing', 'Generated SOA generated successfully: SOA-000004 for Junjun', '2026-09-01 15:13:06', NULL),
(173, NULL, 1, 'inventory', 'Juan Dela Cruz added inventory item: light bulb', '2026-09-01 15:16:09', NULL),
(174, NULL, 1, 'reservation', 'Created new reservation for Chemy Sanchez — Pick-up: Hospital — Madonna on Sep 21, 2026', '2026-09-21 20:44:42', NULL),
(175, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-21 20:46:59', NULL),
(176, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-21 20:57:47', NULL),
(177, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-21 20:58:10', NULL),
(178, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-21 20:58:42', NULL),
(179, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-21 21:04:52', NULL),
(180, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-21 21:05:22', NULL),
(181, NULL, 1, 'schedule', 'Created new schedule for Chemy Sanchez — Chapel A (Main) on Sep 21, 2026', '2026-09-21 21:21:47', NULL),
(182, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #16', '2026-09-21 21:21:53', NULL),
(183, NULL, 1, 'schedule', 'Checked out chapel usage for schedule #16', '2026-09-21 21:25:34', NULL),
(184, NULL, 1, 'schedule', 'Set chapel #1 status to Maintenance', '2026-09-21 21:26:34', NULL),
(185, NULL, 1, 'schedule', 'Set chapel #1 status to Available', '2026-09-21 21:26:36', NULL),
(186, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #16', '2026-09-21 21:27:02', NULL),
(187, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #16', '2026-09-21 21:27:03', NULL),
(188, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #16', '2026-09-21 21:27:04', NULL),
(189, NULL, 1, 'schedule', 'Set chapel #2 status to Fully Booked', '2026-09-21 21:27:12', NULL),
(190, NULL, 1, 'schedule', 'Set chapel #2 status to Available', '2026-09-21 21:27:13', NULL),
(191, NULL, 1, 'schedule', 'Set chapel #1 status to Fully Booked', '2026-09-21 21:27:15', NULL),
(192, NULL, 1, 'schedule', 'Set chapel #1 status to Available', '2026-09-21 21:27:18', NULL),
(193, NULL, 1, 'schedule', 'Created new schedule for Santos — Chapel B (Garden View) on Sep 1, 2026', '2026-09-21 21:30:53', NULL),
(194, NULL, 1, 'schedule', 'Updated schedule #16 (status: pending)', '2026-09-21 21:31:11', NULL),
(195, NULL, 1, 'schedule', 'Set chapel #2 status to Fully Booked', '2026-09-21 21:31:24', NULL),
(196, NULL, 1, 'schedule', 'Set chapel #2 status to Available', '2026-09-21 21:31:25', NULL),
(197, NULL, 1, 'schedule', 'Set chapel #2 status to Maintenance', '2026-09-21 21:31:26', NULL),
(198, NULL, 1, 'schedule', 'Set chapel #2 status to Available', '2026-09-21 21:31:28', NULL),
(199, NULL, 1, 'schedule', 'Updated schedule #16 (status: confirmed)', '2026-09-21 21:31:39', NULL),
(200, NULL, 1, 'billing', 'Recorded a Cash payment of ₱3,000.00 on SOA-000002', '2026-09-21 21:55:52', NULL),
(201, NULL, 1, 'billing', 'Updated payment account Payment account updated: SOA-000005 for Marites', '2026-09-21 22:54:28', NULL),
(202, NULL, 1, 'logout', 'Juan Dela Cruz (admin) logged out', '2026-09-22 18:05:31', NULL),
(203, NULL, 38, 'login', 'Head Manager (head_manager) logged in', '2026-09-22 18:05:49', NULL),
(204, NULL, 38, 'logout', 'Head Manager (head_manager) logged out', '2026-09-22 18:06:19', NULL),
(205, NULL, 39, 'login', 'Administrative Staff (administrative_staff) logged in', '2026-09-22 18:06:34', NULL),
(206, NULL, 39, 'logout', 'Administrative Staff (administrative_staff) logged out', '2026-09-22 18:15:36', NULL),
(207, NULL, 38, 'login', 'Head Manager (head_manager) logged in', '2026-09-22 18:15:55', NULL),
(208, NULL, 38, 'login', 'Head Manager (head_manager) logged in', '2026-09-22 18:17:27', NULL),
(209, NULL, 38, 'logout', 'Head Manager (head_manager) logged out', '2026-09-22 18:17:35', NULL),
(210, NULL, 39, 'login', 'Administrative Staff (administrative_staff) logged in', '2026-09-22 18:18:14', NULL),
(211, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-09-22 18:54:27', NULL),
(212, NULL, 1, 'inventory', 'Juan Dela Cruz deleted inventory item: kabuang', '2026-09-22 19:01:58', NULL),
(213, NULL, 39, 'billing', 'Recorded a Cash payment of ₱3,000.00 on SOA-000005', '2026-09-22 20:26:54', NULL),
(214, NULL, 38, 'reservation', 'Created new reservation for Ronie Sia — Pick-up: Home — Macasandig on Sep 22, 2026', '2026-09-22 20:39:45', NULL),
(215, NULL, 38, 'registry', 'Head Manager updated deceased registry records', '2026-09-22 20:52:39', NULL),
(216, NULL, 38, 'reservation', 'Created new reservation for Chi Na — Pick-up: Hospital — Madonna and Child Hospital on Sep 22, 2026', '2026-09-22 21:07:00', NULL),
(217, NULL, 38, 'registry', 'Head Manager updated deceased registry records', '2026-09-22 21:10:32', NULL),
(218, NULL, 39, 'billing', 'Updated payment account Payment account updated: SOA-000006 for Chi Na', '2026-09-22 21:23:28', NULL),
(219, NULL, 39, 'billing', 'Updated payment account Payment account updated: SOA-000006 for Chi Na', '2026-09-22 21:27:32', NULL),
(220, NULL, 39, 'billing', 'Recorded a Cash payment of ₱15,000.00 on SOA-000006', '2026-09-22 21:39:18', NULL),
(221, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-09-22 22:56:09', NULL),
(222, NULL, 38, 'inventory', 'Checked in 1 unit(s) of PA System / Speaker Set', '2026-09-23 00:05:57', NULL),
(223, NULL, 38, 'inventory', 'Checked out 1 unit(s) of PA System / Speaker Set', '2026-09-23 00:06:04', NULL),
(224, NULL, 1, 'logout', 'Juan Dela Cruz (admin) logged out', '2026-09-23 22:31:20', NULL),
(225, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-09-23 22:33:31', NULL),
(226, NULL, 38, 'logout', 'Head Manager (head_manager) logged out', '2026-09-28 09:30:20', NULL),
(227, NULL, 39, 'logout', 'Administrative Staff (administrative_staff) logged out', '2026-09-28 09:53:46', NULL),
(228, NULL, 38, 'login', 'Head Manager (head_manager) logged in', '2026-09-28 10:00:20', NULL),
(229, NULL, 38, 'logout', 'Head Manager (head_manager) logged out', '2026-09-28 10:41:12', NULL),
(230, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-09-28 10:41:20', NULL),
(231, NULL, 38, 'login', 'Head Manager (head_manager) logged in', '2026-09-28 10:42:09', NULL),
(232, NULL, 38, 'logout', 'Head Manager (head_manager) logged out', '2026-09-28 10:55:54', NULL),
(233, NULL, 1, 'logout', 'Juan Dela Cruz (admin) logged out', '2026-09-28 10:56:14', NULL),
(234, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-09-28 10:56:36', NULL),
(235, NULL, 38, 'login', 'Head Manager (head_manager) logged in', '2026-09-28 11:15:08', NULL),
(236, NULL, 38, 'inventory', 'Checked in 10 unit(s) of PA System / Speaker Set', '2026-09-28 11:16:04', NULL),
(237, NULL, 1, 'staff', 'Juan Dela Cruz updated staff account ID: 1', '2026-09-28 16:35:10', NULL),
(238, NULL, 38, 'login', 'Head Manager (head_manager) logged in', '2026-09-28 16:43:36', NULL),
(239, NULL, 38, 'reservation', 'Created new reservation for Huro Nism — Pick-up: Hospital — CUMC on Sep 28, 2026', '2026-09-28 16:47:36', NULL),
(240, NULL, 39, 'login', 'Administrative Staff (administrative_staff) logged in', '2026-09-28 16:53:09', NULL),
(241, NULL, 39, 'reservation', 'Requested a update on reservation #263 — pending Admin approval (30-minute lockout)', '2026-09-28 16:54:42', NULL),
(242, NULL, 1, 'reservation', 'Approved reservation change request #2 (reservation #263)', '2026-09-28 16:55:29', NULL),
(243, NULL, 1, 'schedule', 'Created new schedule for Huroko Nism — Chapel B (Garden View) on Sep 28, 2026', '2026-09-28 16:56:29', NULL),
(244, NULL, 39, 'reservation', 'Requested a update on reservation #263 — pending Admin approval (30-minute lockout)', '2026-09-28 16:57:43', NULL),
(245, NULL, 39, 'reservation', 'Requested a update on reservation #263 — pending Admin approval (30-minute lockout)', '2026-09-28 16:57:57', NULL),
(246, NULL, 1, 'schedule', 'Checked in chapel usage for schedule #18', '2026-09-28 17:14:03', NULL),
(247, NULL, 1, 'schedule', 'Checked out chapel usage for schedule #18', '2026-09-28 17:16:06', NULL),
(248, NULL, 39, 'billing', 'Recorded a Cash payment of ₱22,000.00 on SOA-000005', '2026-09-28 17:20:55', NULL),
(249, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-09-29 08:01:14', NULL),
(250, NULL, 1, 'inventory', 'Restocked 10 unit(s) of item #51', '2026-09-29 09:05:50', NULL),
(251, NULL, 1, 'inventory', 'Damaged adjustment of -1 on item #58', '2026-09-29 09:22:03', NULL),
(252, NULL, 1, 'inventory', 'Found adjustment of 1 on item #58', '2026-09-29 09:22:15', NULL),
(253, NULL, 1, 'inventory', 'Released 1 unit(s) of item #58', '2026-09-29 09:23:12', NULL),
(254, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-29 09:39:27', NULL),
(255, NULL, 1, 'inventory', 'Juan Dela Cruz updated reorder level for item #58 to 20', '2026-09-29 09:57:28', NULL),
(256, NULL, 1, 'inventory', 'Released 11 unit(s) of item #58 for reservation #2', '2026-09-29 10:03:03', NULL),
(257, NULL, 1, 'inventory', 'Restocked 1 unit(s) of item #58', '2026-09-29 10:03:28', NULL),
(258, NULL, 1, 'billing', 'Recorded a Cash payment of ₱9,500.00 on SOA-000003', '2026-09-29 10:16:41', NULL),
(259, NULL, 1, 'inventory', 'Restocked 20 unit(s) of item #58', '2026-09-29 10:35:26', NULL),
(260, NULL, 1, 'registry', 'Juan Dela Cruz updated deceased registry records', '2026-09-29 13:21:33', NULL),
(261, NULL, 1, 'billing', 'Updated payment account Payment account updated: SOA-000010 for Manding', '2026-09-29 13:27:14', NULL),
(262, NULL, 1, 'billing', 'Recorded a Cash payment of ₱50,000.00 on SOA-000010', '2026-09-29 13:28:12', NULL),
(263, NULL, 1, 'billing', 'Updated payment account Payment account updated: SOA-000010 for Manding', '2026-09-29 13:28:14', NULL),
(264, NULL, 1, 'billing', 'Recorded a Cash payment of ₱1,000.00 on SOA-000010', '2026-09-29 13:28:42', NULL),
(265, NULL, 1, 'billing', 'Updated payment account Payment account updated: SOA-000010 for Manding', '2026-09-29 13:28:43', NULL),
(266, NULL, 1, 'billing', 'Recorded a Cash payment of ₱49,000.00 on SOA-000010', '2026-09-29 13:29:56', NULL),
(267, NULL, 1, 'billing', 'Updated payment account Payment account updated: SOA-000010 for Manding', '2026-09-29 13:29:57', NULL),
(268, NULL, 1, 'login', 'Juan Dela Cruz (admin) logged in', '2026-09-29 14:15:46', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `billing_payments`
--

CREATE TABLE `billing_payments` (
  `id` int(11) NOT NULL,
  `billing_transaction_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_method` varchar(30) NOT NULL DEFAULT 'Cash',
  `reference_number` varchar(100) DEFAULT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `paid_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `billing_payments`
--

INSERT INTO `billing_payments` (`id`, `billing_transaction_id`, `amount`, `payment_method`, `reference_number`, `staff_id`, `notes`, `paid_at`) VALUES
(2, 1, 32700.00, 'Cash', '978967856', 1, NULL, '2026-07-28 14:58:57'),
(3, 2, 25000.00, 'Cash', '79641126578', 1, 'Initial payment at SOA creation', '2026-09-01 13:46:31'),
(4, 3, 10000.00, 'Downpayment', '059753852156', 1, 'Initial payment at SOA creation', '2026-09-01 15:12:25'),
(5, 3, 5000.00, 'Cash', '753852951', 1, NULL, '2026-09-01 15:13:05'),
(6, 4, 10000.00, 'Downpayment', '059753852156', 1, 'Initial payment at SOA creation', '2026-09-01 15:13:06'),
(7, 2, 3000.00, 'Cash', '951753852456', 1, NULL, '2026-09-21 21:55:52'),
(8, 5, 3000.00, 'Cash', NULL, 39, NULL, '2026-09-22 20:26:54'),
(9, 6, 15000.00, 'Cash', NULL, 39, NULL, '2026-09-22 21:39:18'),
(10, 5, 22000.00, 'Cash', NULL, 39, NULL, '2026-09-28 17:20:55'),
(11, 3, 9500.00, 'Cash', NULL, 1, NULL, '2026-09-29 10:16:41'),
(12, 10, 50000.00, 'Cash', NULL, 1, NULL, '2026-09-29 13:28:12'),
(13, 10, 1000.00, 'Cash', NULL, 1, NULL, '2026-09-29 13:28:42'),
(14, 10, 49000.00, 'Cash', NULL, 1, NULL, '2026-09-29 13:29:56');

--
-- Triggers `billing_payments`
--
DELIMITER $$
CREATE TRIGGER `trg_billing_payment_after_delete` AFTER DELETE ON `billing_payments` FOR EACH ROW BEGIN
  UPDATE `billing_transactions`
    SET `amount_paid` = (SELECT COALESCE(SUM(`amount`), 0) FROM `billing_payments` WHERE `billing_transaction_id` = OLD.billing_transaction_id)
    WHERE `id` = OLD.billing_transaction_id;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_billing_payment_after_insert` AFTER INSERT ON `billing_payments` FOR EACH ROW BEGIN
  UPDATE `billing_transactions`
    SET `amount_paid` = (SELECT COALESCE(SUM(`amount`), 0) FROM `billing_payments` WHERE `billing_transaction_id` = NEW.billing_transaction_id)
    WHERE `id` = NEW.billing_transaction_id;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_billing_payment_after_update` AFTER UPDATE ON `billing_payments` FOR EACH ROW BEGIN
  UPDATE `billing_transactions`
    SET `amount_paid` = (SELECT COALESCE(SUM(`amount`), 0) FROM `billing_payments` WHERE `billing_transaction_id` = NEW.billing_transaction_id)
    WHERE `id` = NEW.billing_transaction_id;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `billing_transactions`
--

CREATE TABLE `billing_transactions` (
  `id` int(11) NOT NULL,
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
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `billing_transactions`
--

INSERT INTO `billing_transactions` (`id`, `reservation_id`, `payor_name`, `payor_tin`, `total_amount`, `discount_amount`, `discount_reason`, `amount_paid`, `balance`, `payment_method`, `payment_status`, `reference_number`, `processed_by`, `notes`, `created_at`, `updated_at`) VALUES
(1, NULL, 'lemchi', '91725251282', 32700.00, 0.00, NULL, 32700.00, 0.00, 'Cash', 'Paid', '978967856', 1, NULL, '2026-07-28 14:58:57', '2026-07-28 14:58:57'),
(2, 256, 'Marites', '7845165185', 35000.00, 1000.00, 'Senior', 28000.00, 6000.00, 'Cash', 'Partial', '79641126578', 1, '', '2026-09-01 13:46:31', '2026-09-21 21:55:52'),
(3, 259, 'Junjun', '752315985245', 25500.00, 1000.00, 'Senior', 24500.00, 0.00, 'Downpayment', 'Paid', '059753852156', 1, '', '2026-09-01 15:12:25', '2026-09-29 10:16:41'),
(4, 259, 'Junjun', '752315985245', 25500.00, 1000.00, 'Senior', 10000.00, 14500.00, 'Downpayment', 'Partial', '059753852156', 1, '', '2026-09-01 15:13:06', '2026-09-01 15:13:06'),
(5, 260, 'Marites', NULL, 25000.00, 0.00, '', 25000.00, 0.00, 'Cash', 'Paid', '', 1, '', '2026-09-21 22:54:28', '2026-09-28 17:20:55'),
(6, 262, 'Chi Na', '7845165185', 77000.00, 0.00, '', 15000.00, 62000.00, 'Cash', 'Partial', '', 39, '', '2026-09-22 21:23:28', '2026-09-22 21:39:18'),
(7, 1, 'Santos', NULL, 0.00, 0.00, NULL, 0.00, 0.00, 'Cash', 'Pending', NULL, 1, 'Auto-created during backfill for reservation 1', '2026-09-29 12:53:27', '2026-09-29 12:53:27'),
(8, 254, 'fkomg', NULL, 0.00, 0.00, NULL, 0.00, 0.00, 'Cash', 'Pending', NULL, 1, 'Auto-created during backfill for reservation 254', '2026-09-29 12:53:27', '2026-09-29 12:53:27'),
(9, 255, 'few', NULL, 0.00, 0.00, NULL, 0.00, 0.00, 'Cash', 'Pending', NULL, 29, 'Auto-created during backfill for reservation 255', '2026-09-29 12:53:27', '2026-09-29 12:53:27'),
(10, 257, 'Manding', '9517853852456', 100000.00, 0.00, '', 100000.00, 0.00, 'Cash', 'Paid', NULL, 1, '', '2026-09-29 12:53:27', '2026-09-29 13:29:56'),
(11, 258, 'rennr', NULL, 0.00, 0.00, NULL, 0.00, 0.00, 'Cash', 'Pending', NULL, 1, 'Auto-created during backfill for reservation 258', '2026-09-29 12:53:27', '2026-09-29 12:53:27'),
(12, 263, 'Huroko Nism', NULL, 0.00, 0.00, NULL, 0.00, 0.00, 'Cash', 'Pending', NULL, 38, 'Auto-created during backfill for reservation 263', '2026-09-29 12:53:27', '2026-09-29 12:53:27');

--
-- Triggers `billing_transactions`
--
DELIMITER $$
CREATE TRIGGER `trg_billing_before_insert` BEFORE INSERT ON `billing_transactions` FOR EACH ROW BEGIN
  SET NEW.balance = NEW.total_amount - NEW.discount_amount - NEW.amount_paid;
  SET NEW.payment_status = CASE
    WHEN NEW.amount_paid <= 0 THEN 'Pending'
    WHEN NEW.amount_paid < (NEW.total_amount - NEW.discount_amount) THEN 'Partial'
    ELSE 'Paid'
  END;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_billing_before_update` BEFORE UPDATE ON `billing_transactions` FOR EACH ROW BEGIN
  SET NEW.balance = NEW.total_amount - NEW.discount_amount - NEW.amount_paid;
  SET NEW.payment_status = CASE
    WHEN NEW.amount_paid <= 0 THEN 'Pending'
    WHEN NEW.amount_paid < (NEW.total_amount - NEW.discount_amount) THEN 'Partial'
    ELSE 'Paid'
  END;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `billing_transaction_items`
--

CREATE TABLE `billing_transaction_items` (
  `id` int(11) NOT NULL,
  `billing_transaction_id` int(11) NOT NULL,
  `inventory_item_id` int(11) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `unit_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `subtotal` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `billing_transaction_items`
--

INSERT INTO `billing_transaction_items` (`id`, `billing_transaction_id`, `inventory_item_id`, `description`, `quantity`, `unit_price`, `subtotal`, `created_at`) VALUES
(1, 1, NULL, 'Metal Casket', 1, 25000.00, 25000.00, '2026-07-28 14:58:57'),
(2, 1, NULL, 'Chapel Viewing (3 Days)', 1, 7000.00, 7000.00, '2026-07-28 14:58:57'),
(3, 1, NULL, NULL, 1, 700.00, 700.00, '2026-07-28 14:58:57'),
(4, 2, NULL, 'Service Package: Cremation Package', 1, 35000.00, 35000.00, '2026-09-01 13:46:31'),
(5, 3, NULL, 'Service Package: Basic Funeral Package', 1, 25000.00, 25000.00, '2026-09-01 15:12:25'),
(6, 3, NULL, 'tribute', 1, 500.00, 500.00, '2026-09-01 15:12:25'),
(7, 4, NULL, 'Service Package: Basic Funeral Package', 1, 25000.00, 25000.00, '2026-09-01 15:13:06'),
(8, 4, NULL, 'tribute', 1, 500.00, 500.00, '2026-09-01 15:13:06'),
(9, 5, NULL, 'Service Package: Basic Funeral Package', 1, 25000.00, 25000.00, '2026-09-21 22:54:28'),
(10, 6, NULL, 'Service Package: Standard Funeral Package', 1, 45000.00, 45000.00, '2026-09-22 21:23:28'),
(11, 6, NULL, 'Metal Casket', 1, 25000.00, 25000.00, '2026-09-22 21:23:28'),
(12, 6, NULL, 'Chapel Viewing (3 Days)', 1, 7000.00, 7000.00, '2026-09-22 21:23:28'),
(13, 6, 51, NULL, 1, 0.00, 0.00, '2026-09-22 21:23:28'),
(14, 6, 51, NULL, 1, 0.00, 0.00, '2026-09-22 21:27:32'),
(15, 10, NULL, 'Service Package: Premium Funeral Package', 1, 75000.00, 75000.00, '2026-09-29 13:27:14'),
(16, 10, NULL, 'Metal Casket', 1, 25000.00, 25000.00, '2026-09-29 13:27:14');

--
-- Triggers `billing_transaction_items`
--
DELIMITER $$
CREATE TRIGGER `trg_item_after_delete` AFTER DELETE ON `billing_transaction_items` FOR EACH ROW BEGIN
  IF OLD.inventory_item_id IS NOT NULL THEN
    UPDATE `inventory_items`
      SET `quantity` = `quantity` + OLD.quantity
      WHERE `id` = OLD.inventory_item_id;

    INSERT INTO `inventory_log` (`inventory_id`, `action`, `quantity_change`, `staff_id`, `notes`, `created_at`)
      VALUES (
        OLD.inventory_item_id,
        'adjustment',
        OLD.quantity,
        NULL,
        CONCAT('Stock restored — line item removed from Billing Transaction #', OLD.billing_transaction_id),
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
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_item_after_insert` AFTER INSERT ON `billing_transaction_items` FOR EACH ROW BEGIN
  IF NEW.inventory_item_id IS NOT NULL THEN
    UPDATE `inventory_items`
      SET `quantity` = `quantity` - NEW.quantity
      WHERE `id` = NEW.inventory_item_id;

    INSERT INTO `inventory_log` (`inventory_id`, `action`, `quantity_change`, `staff_id`, `notes`, `created_at`)
      VALUES (
        NEW.inventory_item_id,
        'order',
        -NEW.quantity,
        (SELECT `processed_by` FROM `billing_transactions` WHERE `id` = NEW.billing_transaction_id),
        CONCAT('Auto-deducted for Billing Transaction #', NEW.billing_transaction_id),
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
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_item_after_update` AFTER UPDATE ON `billing_transaction_items` FOR EACH ROW BEGIN
  IF OLD.inventory_item_id IS NOT NULL AND NEW.inventory_item_id = OLD.inventory_item_id THEN
    UPDATE `inventory_items`
      SET `quantity` = `quantity` + (OLD.quantity - NEW.quantity)
      WHERE `id` = NEW.inventory_item_id;

    INSERT INTO `inventory_log` (`inventory_id`, `action`, `quantity_change`, `staff_id`, `notes`, `created_at`)
      VALUES (
        NEW.inventory_item_id,
        'adjustment',
        (OLD.quantity - NEW.quantity),
        (SELECT `processed_by` FROM `billing_transactions` WHERE `id` = NEW.billing_transaction_id),
        CONCAT('Quantity adjusted on Billing Transaction #', NEW.billing_transaction_id),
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
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_item_before_insert` BEFORE INSERT ON `billing_transaction_items` FOR EACH ROW BEGIN
  IF NEW.inventory_item_id IS NOT NULL AND NEW.unit_price = 0 THEN
    SET NEW.unit_price = (SELECT `unit_price` FROM `inventory_items` WHERE `id` = NEW.inventory_item_id);
  END IF;
  SET NEW.subtotal = NEW.quantity * NEW.unit_price;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_item_before_update` BEFORE UPDATE ON `billing_transaction_items` FOR EACH ROW BEGIN
  SET NEW.subtotal = NEW.quantity * NEW.unit_price;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `chapels`
--

CREATE TABLE `chapels` (
  `id` int(11) NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `capacity` int(11) DEFAULT NULL,
  `items_allocated` int(11) DEFAULT NULL,
  `status` varchar(50) DEFAULT NULL,
  `manual_override` varchar(30) DEFAULT NULL,
  `next_service` varchar(255) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `features` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `chapels`
--

INSERT INTO `chapels` (`id`, `name`, `capacity`, `items_allocated`, `status`, `manual_override`, `next_service`, `note`, `features`, `created_at`, `updated_at`) VALUES
(1, 'Chapel A (Main)', 120, 6, 'booked', NULL, '3:00 PM Today', '', NULL, NULL, NULL),
(2, 'Chapel B (Garden View)', 80, 6, 'booked', NULL, 'Service in progress: Johnson Family', '', NULL, NULL, NULL),
(3, 'Chapel C (Small Intimate)', 40, 6, 'available', NULL, 'Reserved for: Tomorrow 10:00 AM', '', NULL, NULL, NULL),
(4, 'Chapel D (Memorial Hall)', 150, 6, 'booked', NULL, 'Next service: 6:00 PM Today', '', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `chapel_time_records`
--

CREATE TABLE `chapel_time_records` (
  `time_record_id` int(11) NOT NULL,
  `reservation_id` int(11) DEFAULT NULL,
  `user_type` enum('client','family','visitor','staff','other') NOT NULL DEFAULT 'visitor',
  `user_name` varchar(100) DEFAULT NULL,
  `time_in` datetime NOT NULL,
  `time_out` datetime DEFAULT NULL,
  `purpose` varchar(200) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `deceased_registry`
--

CREATE TABLE `deceased_registry` (
  `id` int(11) NOT NULL,
  `reservation_id` int(11) DEFAULT NULL,
  `service_package_id` int(11) DEFAULT NULL,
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
  `date_of_death` date NOT NULL,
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
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `deceased_registry`
--

INSERT INTO `deceased_registry` (`id`, `reservation_id`, `service_package_id`, `arrangement_type`, `casket_type`, `contract_number`, `contract_price`, `lgu_type`, `upgrade_to`, `requirements_checklist`, `splpi_lpa_number`, `plan_holder_name`, `plan_holder_dob`, `plan_type`, `first_name`, `middle_name`, `last_name`, `age`, `suffix`, `gender`, `date_of_birth`, `date_of_death`, `time_of_death`, `place_of_death`, `cause_of_death`, `spouse_name`, `father_name`, `mother_maiden_name`, `civil_status`, `nationality`, `religion`, `occupation`, `address`, `notes`, `created_by`, `created_at`, `updated_at`) VALUES
(3, 254, 1, 'At-Need', 'golf', '', NULL, '', '', NULL, '', '', NULL, '', 'fftjnjn', 'jjn', 'nin', NULL, '', 'Male', '2002-02-08', '2026-08-08', NULL, 'madona', 'Lung Cancer', NULL, NULL, NULL, 'Single', 'Filipino', 'Roman Catholic', NULL, 'iponan', '', 1, '2026-08-16 13:51:50', '2026-09-01 07:27:19'),
(4, 256, 1, 'At-Need', '', '', NULL, '', '', NULL, '', '', NULL, '', 'efhjsfbsfb', 'bjfbjdb', 'jkbcdjcbj', NULL, '', 'Male', '1998-10-08', '2026-01-09', NULL, 'MAdonna', 'lung cancer', NULL, NULL, NULL, 'Single', 'Filipino', 'Born Again', NULL, 'horror', '', 1, '2026-09-01 12:53:58', '2026-09-01 12:53:58'),
(5, 256, 4, 'At-Need', '', '', NULL, '', '', NULL, '', '', NULL, '', 'nonoy', 'roman', 'pedro', NULL, '', 'Male', '2004-01-09', '2026-01-09', NULL, 'CDOC', 'Cancer', NULL, NULL, NULL, 'Single', 'Filipino', 'Catholic', NULL, 'balulang', '', 1, '2026-09-01 13:33:21', '2026-09-01 07:43:35'),
(6, 257, 3, 'At-Need', 'Premium', '', NULL, '', '', NULL, '', '', NULL, '', 'Mary', 'Andoc', 'Sanchez', NULL, '', 'Female', '2004-12-08', '2026-09-01', NULL, 'Provincial', 'Dengue', NULL, NULL, NULL, 'Single', 'Filipino', 'Roman Catholic', NULL, 'Cogon', '', 1, '2026-09-01 14:10:57', '2026-09-01 14:10:57'),
(7, 259, 1, 'At-Need', 'silver', '', NULL, '', '', NULL, '', '', NULL, '', 'Junjun', 'jan', 'jun', NULL, '', 'Male', '2004-02-05', '2026-09-01', NULL, 'Madonna', 'Lung Cancer', NULL, NULL, NULL, 'Single', 'Filipino', 'Roman Catholic', NULL, 'Carinugan, Balulang', '', 1, '2026-09-01 15:09:02', '2026-09-01 15:09:02'),
(8, 260, 1, 'At-Need', 'Silver', '5478952', 5500.00, 'Carnen', '', '[\"BHERT\",\"Death Cert\",\"Valid ID\"]', '', '', NULL, '', 'Koziak', 'Lino', 'Sanchez', 21, '', 'Male', '2004-02-08', '2026-09-21', '20:57:00', 'Provincial', 'Dengue', 'None', 'Ron Sanchez', 'Chemy Lino', 'Single', 'Filipino', 'Roman Catholic', 'Student', 'Patag CDOC', '', 1, '2026-09-21 20:46:59', '2026-09-21 15:05:22'),
(9, NULL, 3, 'At-Need', 'Metallic', '951753852', 6500.00, '', '', NULL, '', '', NULL, '', 'Indo', 'Ne', 'Sia', 21, '', 'Male', '2004-08-15', '2026-09-22', '20:14:00', 'Macasandig', 'Heart Attack', 'None', 'Rus Sia', 'Hen De', 'Single', 'Filipino', 'Roman Catholic', 'Student', 'Macasandig, CDOC', '', 38, '2026-09-22 20:52:39', '2026-09-22 20:52:39'),
(10, 262, 2, 'At-Need', 'Silver', '951753852456', 4500.00, '', '', NULL, '', '', NULL, '', 'Wa', 'La', 'Na', 21, '', 'Male', '2004-05-26', '2026-09-22', '20:57:00', 'Madonna & Child Hospital', 'Heart Attack Gibulagan', 'None', 'Hindi Na', 'La La', 'Single', 'Chinese Geng Geng', 'Was Knows', 'None', 'Barangay 1', '', 38, '2026-09-22 21:10:32', '2026-09-22 21:10:32'),
(11, 263, 6, 'At-Need', 'Silver', '951753852456', 4500.00, '', '', NULL, '', '', NULL, '', 'Ror', 'Nism', 'Chaks', 21, '', '', '2004-05-26', '2026-09-22', NULL, 'Madonna & Child Hospital', 'Heart Attack Gibulagan', 'None', 'Hindi Na', 'La La', 'Single', 'Chinese Geng Geng', 'Was Knows', 'None', 'Barangay 1', '', 1, '2026-09-29 09:39:27', '2026-09-29 07:21:33');

-- --------------------------------------------------------

-- --------------------------------------------------------

--
-- Table structure for table `inventory_items`
--

CREATE TABLE `inventory_items` (
  `id` int(11) NOT NULL,
  `item_name` varchar(255) DEFAULT NULL,
  `sku` varchar(50) DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `item_type` enum('consumable','equipment','casket','other') NOT NULL DEFAULT 'consumable',
  `unit_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `quantity` int(11) DEFAULT NULL,
  `minimum_stock` int(11) DEFAULT NULL,
  `last_restocked` date DEFAULT NULL,
  `supplier` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `inventory_items`
--

INSERT INTO `inventory_items` (`id`, `item_name`, `sku`, `category`, `item_type`, `unit_price`, `quantity`, `minimum_stock`, `last_restocked`, `supplier`, `updated_at`) VALUES
(51, 'PA System / Speaker Set', NULL, 'Chapel Equipment', 'equipment', 0.00, 10, 1, '2026-09-29', NULL, '2026-09-28 19:05:50'),
(52, 'LED Memorial Candles (box)', NULL, 'Chapel Equipment', 'equipment', 0.00, 30, 10, '2026-03-10', NULL, '2026-09-29 01:04:44'),
(53, 'Disposable Gloves (box 100)', NULL, 'Hygiene & Sanitation', 'consumable', 0.00, 20, 10, '2026-03-12', NULL, '2026-09-29 01:04:44'),
(54, 'Protective Gowns (pack 10)', NULL, 'Hygiene & Sanitation', 'consumable', 0.00, 15, 8, '2026-03-10', NULL, '2026-09-29 01:04:44'),
(55, 'Face Masks (box 50)', NULL, 'Hygiene & Sanitation', 'consumable', 0.00, 25, 10, '2026-03-10', NULL, '2026-09-29 01:04:44'),
(56, 'Disinfectant Spray (1L)', NULL, 'Hygiene & Sanitation', 'consumable', 0.00, 18, 8, '2026-03-08', NULL, '2026-09-29 01:04:44'),
(57, 'Formaldehyde Neutralizer', NULL, 'Hygiene & Sanitation', 'consumable', 0.00, 10, 5, '2026-02-20', NULL, '2026-09-29 01:04:44'),
(58, 'Biohazard Waste Bags (pk20)', NULL, 'Hygiene & Sanitation', 'consumable', 0.00, 21, 20, '2026-09-29', NULL, '2026-09-28 20:35:26'),
(60, 'St Gregory', NULL, 'Metal Casket', 'casket', 0.00, 20, 10, '2026-02-07', 'Lira', '2026-09-29 01:04:44'),
(61, 'light bulb', NULL, 'lights', 'equipment', 0.00, 10, 5, '2026-09-01', 'Lira', '2026-09-29 01:04:44');

-- --------------------------------------------------------

--
-- Table structure for table `inventory_log`
--

CREATE TABLE `inventory_log` (
  `id` int(11) NOT NULL,
  `inventory_id` int(11) NOT NULL,
  `action` varchar(30) NOT NULL DEFAULT 'adjustment',
  `quantity_change` int(11) NOT NULL,
  `staff_id` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `reference_type` varchar(30) DEFAULT NULL,
  `reference_id` int(11) DEFAULT NULL,
  `balance_after` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `inventory_log`
--

INSERT INTO `inventory_log` (`id`, `inventory_id`, `action`, `quantity_change`, `staff_id`, `notes`, `reference_type`, `reference_id`, `balance_after`, `created_at`) VALUES
(1, 11, 'order', -1, 1, 'Auto-deducted for Billing Transaction #1', NULL, NULL, NULL, '2026-07-28 06:58:57'),
(2, 61, 'create', 10, 1, 'Added new item: light bulb', NULL, NULL, 10, '2026-09-01 07:16:09'),
(3, 59, 'delete', -2, 1, 'Deleted item: kabuang', NULL, NULL, 0, '2026-09-22 11:01:58'),
(4, 51, 'order', -1, 39, 'Auto-deducted for Billing Transaction #6', NULL, NULL, NULL, '2026-09-22 13:23:28'),
(5, 51, 'order', -1, 39, 'Auto-deducted for Billing Transaction #6', NULL, NULL, NULL, '2026-09-22 13:27:32'),
(6, 51, 'stock_in', 10, 1, 'Stocked in 10 unit(s)', NULL, NULL, 10, '2026-09-29 01:05:50'),
(7, 58, 'damaged', -1, 1, 'Damaged adjustment', NULL, NULL, 11, '2026-09-29 01:22:03'),
(8, 58, 'found', 1, 1, 'Found adjustment', NULL, NULL, 12, '2026-09-29 01:22:15'),
(9, 58, 'stock_out', -1, 1, 'Released 1 unit(s) for service use', 'reservation', NULL, 11, '2026-09-29 01:23:12'),
(10, 58, 'reorder_level_update', 0, 1, 'Updated reorder level to 20 for Biohazard Waste Bags (pk20)', NULL, NULL, 11, '2026-09-29 01:57:28'),
(11, 58, 'stock_out', -11, 1, 'Released 11 unit(s) for service use', 'reservation', 2, 0, '2026-09-29 02:03:03'),
(12, 58, 'stock_in', 1, 1, 'Stocked in 1 unit(s)', NULL, NULL, 1, '2026-09-29 02:03:28'),
(13, 58, 'stock_in', 20, 1, 'Stocked in 20 unit(s)', NULL, NULL, 21, '2026-09-29 02:35:26');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `type` varchar(40) NOT NULL DEFAULT 'reservation',
  `title` varchar(255) NOT NULL,
  `message` text DEFAULT NULL,
  `reservation_id` int(11) DEFAULT NULL,
  `target_staff_id` int(11) DEFAULT NULL COMMENT 'NULL = broadcast to all staff with notify_reservations=1',
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `type`, `title`, `message`, `reservation_id`, `target_staff_id`, `is_read`, `created_at`) VALUES
(1, 'reservation', 'New reservation: few', 'Created new reservation for few — Memorial Service on May 8, 2003', 255, NULL, 0, '2026-08-29 09:13:18'),
(2, 'reservation', 'New reservation: dwdq', 'Created new reservation for dwdq — Graveside Service on Mar 8, 2026', 256, NULL, 0, '2026-08-30 23:52:00'),
(3, 'approval', 'Reservation change needs approval', 'A update request for dwdq\'s reservation needs Admin approval.', 256, NULL, 0, '2026-08-31 00:48:27'),
(4, 'reservation', 'Change request approved', 'Your update request for reservation #256 was approved by an Admin.', 256, 29, 0, '2026-08-31 00:49:19'),
(5, 'reservation', 'Reservation updated: fkomg', 'Reservation details for fkomg were updated.', 254, NULL, 0, '2026-09-01 11:45:26'),
(6, 'reservation', 'New reservation: Chemy Sanchez', 'Created new reservation for Chemy Sanchez — Pick-up: Home — Cogon on Sep 1, 2026', 257, NULL, 0, '2026-09-01 14:07:29'),
(7, 'reservation', 'New reservation: rennr', 'Created new reservation for rennr — Pick-up: Home — Carinugan Balulang on Sep 1, 2026', 258, NULL, 0, '2026-09-01 14:23:08'),
(8, 'reservation', 'Reservation updated: rennr', 'Reservation details for rennr were updated.', 258, NULL, 0, '2026-09-01 14:24:26'),
(9, 'reservation', 'Reservation updated: rennr', 'Reservation details for rennr were updated.', 258, NULL, 0, '2026-09-01 14:25:18'),
(10, 'reservation', 'Reservation updated: rennr', 'Reservation details for rennr were updated.', 258, NULL, 0, '2026-09-01 14:25:30'),
(11, 'reservation', 'Reservation updated: Santos', 'Reservation details for Santos were updated.', 1, NULL, 0, '2026-09-01 14:40:10'),
(12, 'reservation', 'New reservation: junjun', 'Created new reservation for junjun — Pick-up: Home — Carinugan, Balulang on Sep 1, 2026', 259, NULL, 0, '2026-09-01 15:05:44'),
(13, 'reservation', 'New reservation: Chemy Sanchez', 'Created new reservation for Chemy Sanchez — Pick-up: Hospital — Madonna on Sep 21, 2026', 260, NULL, 0, '2026-09-21 20:44:42'),
(14, 'reservation', 'New reservation: Ronie Sia', 'Created new reservation for Ronie Sia — Pick-up: Home — Macasandig on Sep 22, 2026', 261, NULL, 0, '2026-09-22 20:39:45'),
(15, 'reservation', 'New reservation: Chi Na', 'Created new reservation for Chi Na — Pick-up: Hospital — Madonna and Child Hospital on Sep 22, 2026', 262, NULL, 0, '2026-09-22 21:07:00'),
(16, 'reservation', 'New reservation: Huro Nism', 'Created new reservation for Huro Nism — Pick-up: Hospital — CUMC on Sep 28, 2026', 263, NULL, 0, '2026-09-28 16:47:36'),
(17, 'approval', 'Reservation change needs approval', 'A update request for Huro Nism\'s reservation needs Admin approval.', 263, NULL, 0, '2026-09-28 16:54:42'),
(18, 'reservation', 'Change request approved', 'Your update request for reservation #263 was approved by an Admin.', 263, 39, 0, '2026-09-28 16:55:29'),
(19, 'approval', 'Reservation change needs approval', 'A update request for Huroko Nism\'s reservation needs Admin approval.', 263, NULL, 0, '2026-09-28 16:57:43'),
(20, 'approval', 'Reservation change needs approval', 'A update request for Huroko Nism\'s reservation needs Admin approval.', 263, NULL, 0, '2026-09-28 16:57:57'),
(21, 'billing', 'Fully paid: Koziak Lino Sanchez', 'SOA-000005 has been fully settled.', NULL, NULL, 0, '2026-09-28 17:20:55'),
(22, 'inventory', 'Low stock alert: Biohazard Waste Bags (pk20)', 'Biohazard Waste Bags (pk20) has 11 unit(s) left (minimum 20).', NULL, NULL, 0, '2026-09-29 09:57:28'),
(23, 'inventory', 'Out of stock: Biohazard Waste Bags (pk20)', 'Biohazard Waste Bags (pk20) (Hygiene & Sanitation) is now out of stock.', NULL, NULL, 0, '2026-09-29 10:03:03'),
(24, 'billing', 'Fully paid: junjun', 'SOA-000003 has been fully settled.', NULL, NULL, 0, '2026-09-29 10:16:41'),
(25, 'billing', 'Fully paid: Mary Sanchez', 'SOA-000010 has been fully settled.', NULL, NULL, 0, '2026-09-29 13:29:56');

-- --------------------------------------------------------

--
-- Table structure for table `notification_reads`
--

CREATE TABLE `notification_reads` (
  `notification_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `read_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notification_reads`
--

INSERT INTO `notification_reads` (`notification_id`, `staff_id`, `read_at`) VALUES
(1, 1, '2026-09-01 14:41:29'),
(1, 38, '2026-09-28 10:02:30'),
(2, 1, '2026-09-01 14:41:29'),
(2, 38, '2026-09-28 10:02:30'),
(3, 1, '2026-08-31 00:49:01'),
(3, 38, '2026-09-28 10:02:30'),
(3, 39, '2026-09-28 16:53:48'),
(5, 1, '2026-09-01 14:41:29'),
(5, 38, '2026-09-28 10:02:30'),
(6, 1, '2026-09-01 14:41:29'),
(6, 38, '2026-09-28 10:02:30'),
(7, 1, '2026-09-01 14:41:29'),
(7, 38, '2026-09-28 10:02:30'),
(8, 1, '2026-09-01 14:41:29'),
(8, 38, '2026-09-28 10:02:30'),
(9, 1, '2026-09-01 14:41:29'),
(9, 38, '2026-09-28 10:02:30'),
(9, 39, '2026-09-28 16:53:32'),
(10, 1, '2026-09-01 14:41:29'),
(10, 38, '2026-09-28 10:02:30'),
(11, 1, '2026-09-01 14:41:29'),
(11, 38, '2026-09-28 10:02:30'),
(12, 1, '2026-09-17 14:01:09'),
(12, 38, '2026-09-28 10:02:30'),
(13, 1, '2026-09-28 11:42:43'),
(13, 38, '2026-09-28 10:02:30'),
(14, 1, '2026-09-28 11:42:42'),
(14, 38, '2026-09-28 10:02:30'),
(15, 1, '2026-09-28 11:08:39'),
(15, 38, '2026-09-28 10:02:30'),
(16, 1, '2026-09-28 16:51:58'),
(16, 39, '2026-09-28 16:53:23'),
(17, 1, '2026-09-28 18:38:15'),
(19, 1, '2026-09-28 18:38:12'),
(20, 1, '2026-09-28 17:06:14'),
(21, 1, '2026-09-28 18:38:09'),
(21, 39, '2026-09-28 17:23:08'),
(24, 1, '2026-09-29 11:33:50'),
(25, 1, '2026-09-29 14:11:16');

-- --------------------------------------------------------

--
-- Table structure for table `package_addons`
--

CREATE TABLE `package_addons` (
  `id` int(11) NOT NULL,
  `package_id` int(11) NOT NULL,
  `addon_name` varchar(150) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `display_order` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `package_custom_items`
--

CREATE TABLE `package_custom_items` (
  `id` int(11) NOT NULL,
  `package_id` int(11) NOT NULL,
  `item_name` varchar(150) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `quantity` int(11) DEFAULT 1,
  `unit` varchar(20) DEFAULT 'pcs',
  `price` decimal(12,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `package_services`
--

CREATE TABLE `package_services` (
  `id` int(11) NOT NULL,
  `package_id` int(11) NOT NULL,
  `service_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `package_services`
--

INSERT INTO `package_services` (`id`, `package_id`, `service_id`) VALUES
(1, 4, 2),
(2, 4, 4),
(3, 4, 8),
(7, 5, 2),
(8, 5, 5),
(9, 5, 8),
(4, 6, 2),
(5, 6, 5),
(6, 6, 8);

-- --------------------------------------------------------

--
-- Table structure for table `reservations`
--

CREATE TABLE `reservations` (
  `id` int(11) NOT NULL,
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
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `reservations`
--

INSERT INTO `reservations` (`id`, `reservation_method`, `family_name`, `informant_relationship`, `informant_address`, `pickup_location`, `pickup_address`, `phone_number`, `contact_number_2`, `email`, `deceased_name`, `deceased_first_name`, `deceased_middle_name`, `deceased_family_name`, `reservation_date`, `reservation_time`, `service_type_id`, `driver_id`, `helper_id`, `arrangement_type`, `casket_type`, `contract_number`, `contract_price`, `lgu_type`, `upgrade_to`, `requirements_checklist`, `splpi_lpa_number`, `plan_holder_name`, `plan_holder_dob`, `plan_type`, `additional_notes`, `status`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'Walk-in', 'Santos', 'Son', 'Cagayan de Oro City', 'Hospital', 'Northern Mindanao Medical Center, Cagayan de Oro City', '09171234567', '09281234567', 'juan.santos@gmail.com', 'Juan Santos Jr.', NULL, NULL, NULL, '2026-09-01', '10:00:00', NULL, 19, 33, 'At-Need', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Pick-up requested from hospital.', 'confirmed', 1, '2026-09-01 14:34:36', '2026-09-21 21:30:53'),
(254, 'Walk-in', 'fkomg', 'son', 'kmkm', NULL, NULL, '09057536542', '', 'roswell@gmail.com', 'rara', NULL, NULL, NULL, '2026-08-08', '12:56:00', 4, NULL, NULL, 'At-Need', 'silver', '1649412`', 5000.00, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '', 'completed', 1, NULL, '2026-09-01 13:20:46'),
(255, '', 'few', 'fewffwe', 'wfefe', NULL, NULL, '09051978454', '09123951753', 'ekodn@gmai.com', 'fw', NULL, NULL, NULL, '2003-05-08', '13:39:00', 2, NULL, NULL, 'At-Need', 'wlcmql', '19445', 454.00, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '', 'completed', 29, NULL, '2026-09-01 13:16:28'),
(256, 'Walk-in', 'dwdq', 'bff', 'jfdbahdbfhv', NULL, NULL, '09123456789', '09876543210', 'rar.hor@gmail.com', 'jndfjb', NULL, NULL, NULL, '2026-08-31', '00:48:00', 4, 23, NULL, 'At-Need', 'affees', '3453535', 5000.00, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '', 'completed', 29, NULL, '2026-09-01 00:53:30'),
(257, 'Walk-in', 'Chemy Sanchez', 'Mother', 'Cogon, CDOC', 'Home', 'Cogon', '09456987539', '09852674591', 'chemy@gmail.com', 'Mary Sanchez', NULL, NULL, NULL, '2026-09-01', '08:07:29', NULL, 3, 30, 'At-Need', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '', 'confirmed', 1, NULL, '2026-09-01 14:12:06'),
(258, 'Walk-in', 'rennr', 'bff', 'Carinugan Balulang', 'Home', 'Carinugan Balulang', '09067948099', '', 'jaudian.lemchiclaire@gmail.com', 'rnenrnre', NULL, NULL, NULL, '2026-09-01', '08:23:08', NULL, 26, NULL, 'At-Need', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '', 'pending', 1, NULL, '2026-09-01 08:25:30'),
(259, 'Walk-in', 'junjun', 'bff', 'Carinugan, Balulang', 'Home', 'Carinugan, Balulang', '09054563158', '09054563158', 'junjun@gmail.com', 'junjun', NULL, NULL, NULL, '2026-09-01', '09:05:44', NULL, 23, 35, 'At-Need', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '', 'confirmed', 1, NULL, '2026-09-01 15:09:45'),
(260, 'Call', 'Chemy Sanchez', 'Mother', 'Puntod CDOC', 'Hospital', 'Madonna', '09057896458', '09063598642', 'chemy@gmail.com', 'Koziak Lino Sanchez', 'Koziak', 'Lino', 'Sanchez', '2026-09-21', '14:44:42', NULL, 27, 35, 'At-Need', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '', 'confirmed', 1, NULL, '2026-09-21 21:21:47'),
(262, 'Call', 'Chi Na', 'Son', 'Barangay 1 CdOC', 'Hospital', 'Madonna and Child Hospital', '09456259856', '09356842591', 'china@gmail.com', 'Wa La Na', 'Wa', 'La', 'Na', '2026-09-22', '15:07:00', NULL, 23, 35, 'At-Need', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '', 'pending', 38, NULL, NULL),
(263, 'Call', 'Huroko Nism', 'Cousin', 'Baragay 1 CDOC', 'Hospital', 'CUMC', '09456789654', '09053259681', 'huro@gmail.com', 'Ror Nism Chaks', 'Ror', 'Nism', 'Chaks', '2026-09-28', '10:47:36', NULL, 24, 30, 'At-Need', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '', 'confirmed', 38, NULL, '2026-09-29 13:21:33');

-- --------------------------------------------------------

--
-- Table structure for table `reservation_acknowledgments`
--

CREATE TABLE `reservation_acknowledgments` (
  `reservation_id` int(11) NOT NULL,
  `staff_id` int(11) NOT NULL,
  `acknowledged_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `reservation_acknowledgments`
--

INSERT INTO `reservation_acknowledgments` (`reservation_id`, `staff_id`, `acknowledged_at`) VALUES
(1, 1, '2026-09-01 14:39:51'),
(254, 1, '2026-08-20 10:23:26'),
(254, 29, '2026-08-27 23:18:08'),
(255, 29, '2026-08-29 09:13:21'),
(256, 1, '2026-09-01 13:51:24'),
(256, 29, '2026-08-30 23:52:04'),
(258, 1, '2026-09-01 14:24:18'),
(259, 1, '2026-09-22 11:52:36'),
(260, 1, '2026-09-21 20:47:22'),
(262, 1, '2026-09-29 11:29:11'),
(262, 39, '2026-09-28 16:54:01'),
(263, 1, '2026-09-28 17:06:32'),
(263, 38, '2026-09-28 16:59:26'),
(263, 39, '2026-09-28 16:54:11');

-- --------------------------------------------------------

--
-- Table structure for table `reservation_change_requests`
--

CREATE TABLE `reservation_change_requests` (
  `id` int(11) NOT NULL,
  `reservation_id` int(11) NOT NULL,
  `requested_by` int(11) DEFAULT NULL,
  `request_type` enum('update','cancel') NOT NULL DEFAULT 'update',
  `changes_json` text DEFAULT NULL COMMENT 'Proposed field changes (JSON) for update requests',
  `reason` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `reservation_change_requests`
--

INSERT INTO `reservation_change_requests` (`id`, `reservation_id`, `requested_by`, `request_type`, `changes_json`, `reason`, `status`, `reviewed_by`, `reviewed_at`, `created_at`) VALUES
(1, 256, 29, 'update', '{\"family_name\":\"dwdq\",\"phone_number\":\"09123456789\",\"email\":\"rar.hor@gmail.com\",\"deceased_name\":\"jndfjb\",\"reservation_date\":\"2026-08-31\",\"reservation_time\":\"00:48:00\",\"service_type_id\":\"4\",\"additional_notes\":\"\",\"status\":\"pending\",\"reservation_method\":\"Walk-in\",\"informant_relationship\":\"bff\",\"informant_address\":\"jfdbahdbfhv\",\"contact_number_2\":\"09876543210\",\"arrangement_type\":\"At-Need\",\"casket_type\":\"affees\",\"contract_number\":\"3453535\",\"contract_price\":5000,\"lgu_type\":null,\"upgrade_to\":null,\"requirements_checklist\":null,\"splpi_lpa_number\":null,\"plan_holder_name\":null,\"plan_holder_dob\":null,\"plan_type\":null,\"driver_id\":23,\"helper_id\":null}', 'Requested within the 30-minute schedule lockout window', 'approved', 1, '2026-08-31 00:49:19', '2026-08-31 00:48:27'),
(2, 263, 39, 'update', '{\"family_name\":\"Huroko Nism\",\"phone_number\":\"09456789654\",\"email\":\"huro@gmail.com\",\"deceased_name\":\"Ror Nism Chaks\",\"deceased_first_name\":\"Ror\",\"deceased_middle_name\":\"Nism\",\"deceased_family_name\":\"Chaks\",\"reservation_date\":\"2026-09-28\",\"reservation_time\":\"10:47:36\",\"service_type_id\":null,\"additional_notes\":\"\",\"status\":\"pending\",\"reservation_method\":\"Call\",\"informant_relationship\":\"Cousin\",\"informant_address\":\"Baragay 1 CDOC\",\"contact_number_2\":\"09053259681\",\"pickup_location\":\"Hospital\",\"pickup_address\":\"CUMC\",\"arrangement_type\":\"At-Need\",\"casket_type\":null,\"contract_number\":null,\"contract_price\":null,\"lgu_type\":null,\"upgrade_to\":null,\"requirements_checklist\":null,\"splpi_lpa_number\":null,\"plan_holder_name\":null,\"plan_holder_dob\":null,\"plan_type\":null,\"driver_id\":24,\"helper_id\":30}', 'Requested within the 30-minute schedule lockout window', 'approved', 1, '2026-09-28 16:55:29', '2026-09-28 16:54:42'),
(3, 263, 39, 'update', '{\"family_name\":\"Huro Nism\",\"phone_number\":\"09456789654\",\"email\":\"huro@gmail.com\",\"deceased_name\":\"Ror Nism Chaks\",\"deceased_first_name\":\"Ror\",\"deceased_middle_name\":\"Nism\",\"deceased_family_name\":\"Chaks\",\"reservation_date\":\"2026-09-28\",\"reservation_time\":\"10:47:36\",\"service_type_id\":null,\"additional_notes\":\"\",\"status\":\"confirmed\",\"reservation_method\":\"Call\",\"informant_relationship\":\"Cousin\",\"informant_address\":\"Baragay 1 CDOC\",\"contact_number_2\":\"09053259681\",\"pickup_location\":\"Hospital\",\"pickup_address\":\"CUMC\",\"arrangement_type\":\"At-Need\",\"casket_type\":null,\"contract_number\":null,\"contract_price\":null,\"lgu_type\":null,\"upgrade_to\":null,\"requirements_checklist\":null,\"splpi_lpa_number\":null,\"plan_holder_name\":null,\"plan_holder_dob\":null,\"plan_type\":null,\"driver_id\":24,\"helper_id\":30}', 'Requested within the 30-minute schedule lockout window', 'pending', NULL, NULL, '2026-09-28 16:57:43'),
(4, 263, 39, 'update', '{\"family_name\":\"Hurokomi Nism\",\"phone_number\":\"09456789654\",\"email\":\"huro@gmail.com\",\"deceased_name\":\"Ror Nism Chaks\",\"deceased_first_name\":\"Ror\",\"deceased_middle_name\":\"Nism\",\"deceased_family_name\":\"Chaks\",\"reservation_date\":\"2026-09-28\",\"reservation_time\":\"10:47:36\",\"service_type_id\":null,\"additional_notes\":\"\",\"status\":\"confirmed\",\"reservation_method\":\"Call\",\"informant_relationship\":\"Cousin\",\"informant_address\":\"Baragay 1 CDOC\",\"contact_number_2\":\"09053259681\",\"pickup_location\":\"Hospital\",\"pickup_address\":\"CUMC\",\"arrangement_type\":\"At-Need\",\"casket_type\":null,\"contract_number\":null,\"contract_price\":null,\"lgu_type\":null,\"upgrade_to\":null,\"requirements_checklist\":null,\"splpi_lpa_number\":null,\"plan_holder_name\":null,\"plan_holder_dob\":null,\"plan_type\":null,\"driver_id\":24,\"helper_id\":30}', 'Requested within the 30-minute schedule lockout window', 'pending', NULL, NULL, '2026-09-28 16:57:57');

-- --------------------------------------------------------

--
-- Table structure for table `reservation_history`
--

CREATE TABLE `reservation_history` (
  `id` int(11) NOT NULL,
  `reservation_id` int(11) NOT NULL,
  `field_name` varchar(100) NOT NULL,
  `old_value` text DEFAULT NULL,
  `new_value` text DEFAULT NULL,
  `changed_by` int(11) DEFAULT NULL,
  `change_note` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `reservation_history`
--

INSERT INTO `reservation_history` (`id`, `reservation_id`, `field_name`, `old_value`, `new_value`, `changed_by`, `change_note`, `created_at`) VALUES
(1, 256, 'reservation_date', '2026-03-08', '2026-08-31', 1, 'Approved via change request #1', '2026-08-31 00:49:19'),
(2, 256, 'reservation_time', '23:51:00', '00:48:00', 1, 'Approved via change request #1', '2026-08-31 00:49:19'),
(3, 256, 'contract_price', '5000.00', '5000', 1, 'Approved via change request #1', '2026-08-31 00:49:19'),
(4, 254, 'contract_price', '5000.00', '5000', 1, 'Admin override within 30-minute lockout window', '2026-09-01 11:45:26'),
(5, 258, 'status', 'pending', 'confirmed', 1, 'Admin override within 30-minute lockout window', '2026-09-01 14:24:26'),
(6, 258, 'status', 'confirmed', 'pending', 1, 'Admin override within 30-minute lockout window', '2026-09-01 14:25:18'),
(7, 1, 'driver_id', '3', '19', 1, NULL, '2026-09-01 14:40:10'),
(8, 1, 'helper_id', '20', '33', 1, NULL, '2026-09-01 14:40:10'),
(9, 263, 'family_name', 'Huro Nism', 'Huroko Nism', 1, 'Approved via change request #2', '2026-09-28 16:55:29');

-- --------------------------------------------------------

--
-- Table structure for table `revenue_records`
--

CREATE TABLE `revenue_records` (
  `id` int(11) NOT NULL,
  `reservation_id` int(11) DEFAULT NULL,
  `amount` decimal(10,2) DEFAULT NULL,
  `payment_date` date DEFAULT NULL,
  `payment_method` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `revenue_records`
--

INSERT INTO `revenue_records` (`id`, `reservation_id`, `amount`, `payment_date`, `payment_method`) VALUES
(1, 5, 25000.00, '2026-01-24', 'Cash'),
(2, 3, 25000.00, '2026-01-25', 'Cash'),
(3, 4, 15000.00, '2026-01-25', 'Credit Card');

-- --------------------------------------------------------

--
-- Table structure for table `schedules`
--

CREATE TABLE `schedules` (
  `id` int(11) NOT NULL,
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
  `time_out` datetime DEFAULT NULL,
  `is_extended` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `schedules`
--

INSERT INTO `schedules` (`id`, `user_id`, `reservation_id`, `chapel_id`, `role`, `date`, `client_name`, `embalmer_id`, `driver_id`, `status`, `time_in`, `time_out`, `is_extended`, `created_at`, `updated_at`) VALUES
(5, 1, 251, 1, '', '2026-03-18', 'Roswell Family', 2, 7, 'completed', NULL, NULL, 0, '2026-03-18 23:08:35', NULL),
(6, 1, 250, 2, '', '2026-03-18', 'Merto Family', 2, 3, 'completed', NULL, NULL, 0, '2026-03-18 23:08:59', NULL),
(7, 1, 220, 1, '', '2026-03-20', 'Guevarra Family', 2, 7, 'cancelled', NULL, NULL, 0, '2026-03-19 00:53:30', NULL),
(8, 1, 221, 2, '', '2026-03-19', 'Alcantara Family', 12, 20, 'completed', NULL, NULL, 0, '2026-03-19 11:20:11', NULL),
(9, 1, 253, 2, '', '2026-07-07', 'Rauto', 2, 3, 'confirmed', NULL, NULL, 0, '2026-07-07 14:02:17', NULL),
(10, 1, 249, 1, '', '2026-06-01', 'Gatmaitan Family', 11, 20, 'confirmed', NULL, NULL, 0, '2026-07-07 14:02:57', NULL),
(11, 1, 256, 4, '', '2026-09-01', 'dwdq', 10, 19, 'completed', '2026-09-01 13:15:45', '2026-09-01 00:54:18', 0, '2026-09-01 00:53:30', NULL),
(12, 1, 255, 3, '', '2026-09-01', 'few', 9, 19, 'completed', '2026-09-01 13:17:25', '2026-09-01 13:17:10', 0, '2026-09-01 13:16:28', NULL),
(13, 1, 254, 4, '', '2026-09-01', 'fkomg', 12, 25, 'completed', '2026-09-01 13:20:49', '2026-09-01 14:12:16', 0, '2026-09-01 13:20:46', NULL),
(14, 1, 257, 1, '', '2026-09-01', 'Chemy Sanchez', 11, 19, 'confirmed', '2026-09-01 14:26:26', '2026-09-01 14:26:08', 0, '2026-09-01 14:12:06', NULL),
(15, 1, 259, 2, '', '2026-09-01', 'junjun', 12, 20, 'confirmed', '2026-09-01 15:10:03', '2026-09-01 15:10:29', 0, '2026-09-01 15:09:45', NULL),
(16, 1, 260, 1, '', '2026-09-21', 'Chemy Sanchez', 2, 32, 'confirmed', '2026-09-21 21:27:04', '2026-09-21 21:25:34', 0, '2026-09-21 21:21:47', NULL),
(17, 1, 1, 2, '', '2026-09-01', 'Santos', 9, 36, 'confirmed', NULL, NULL, 0, '2026-09-21 21:30:53', NULL),
(18, 1, 263, 4, '', '2026-09-28', 'Huroko Nism', 10, 28, 'confirmed', '2026-09-28 17:14:03', '2026-09-28 17:16:06', 0, '2026-09-28 16:56:29', '2026-09-29 13:21:33');

-- --------------------------------------------------------

--
-- Table structure for table `schedule_change_requests`
--

CREATE TABLE `schedule_change_requests` (
  `id` int(11) NOT NULL,
  `schedule_id` int(11) NOT NULL,
  `requested_by` int(11) DEFAULT NULL,
  `request_type` enum('update','cancel') NOT NULL DEFAULT 'update',
  `changes_json` text DEFAULT NULL COMMENT 'Proposed field changes (JSON)',
  `reason` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `services`
--

CREATE TABLE `services` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `code` varchar(20) NOT NULL,
  `description` text DEFAULT NULL,
  `category` enum('embalming','chapel','casket','urn','flowers','transport','memorial','other') NOT NULL DEFAULT 'other',
  `price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `unit` varchar(20) NOT NULL DEFAULT 'service',
  `duration_hours` int(11) DEFAULT 0,
  `display_order` int(11) DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `is_customizable` tinyint(1) NOT NULL DEFAULT 0,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `services`
--

INSERT INTO `services` (`id`, `name`, `code`, `description`, `category`, `price`, `unit`, `duration_hours`, `display_order`, `is_active`, `is_customizable`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'Standard Embalming', 'EMB-001', 'Standard embalming procedure with basic chemicals', 'embalming', 5000.00, 'service', 2, 0, 1, 0, NULL, '2026-07-28 14:44:37', '2026-07-28 14:44:37'),
(2, 'Premium Embalming', 'EMB-002', 'Premium embalming with high-grade chemicals', 'embalming', 10000.00, 'service', 3, 0, 1, 0, NULL, '2026-07-28 14:44:37', '2026-09-29 08:18:26'),
(3, 'Chapel Viewing (1 Day)', 'CHP-001', 'One day chapel viewing with basic setup', 'chapel', 3000.00, 'day', 8, 0, 1, 1, NULL, '2026-07-28 14:44:37', '2026-07-28 14:44:37'),
(4, 'Chapel Viewing (2 Days)', 'CHP-002', 'Two days chapel viewing with basic setup', 'chapel', 5000.00, 'days', 16, 0, 1, 1, NULL, '2026-07-28 14:44:37', '2026-07-28 14:44:37'),
(5, 'Chapel Viewing (3 Days)', 'CHP-003', 'Three days chapel viewing with basic setup', 'chapel', 7000.00, 'days', 24, 0, 1, 1, NULL, '2026-07-28 14:44:37', '2026-07-28 14:44:37'),
(6, 'Wooden Casket - Basic', 'CSK-001', 'Standard wooden casket', 'casket', 8000.00, 'pcs', 0, 0, 1, 1, NULL, '2026-07-28 14:44:37', '2026-07-28 14:44:37'),
(7, 'Wooden Casket - Premium', 'CSK-002', 'Premium wooden casket with design', 'casket', 15000.00, 'pcs', 0, 0, 1, 1, NULL, '2026-07-28 14:44:37', '2026-07-28 14:44:37'),
(8, 'Metal Casket', 'CSK-003', 'High-quality metal casket', 'casket', 25000.00, 'pcs', 0, 0, 1, 1, NULL, '2026-07-28 14:44:37', '2026-07-28 14:44:37');

-- --------------------------------------------------------

--
-- Table structure for table `service_packages`
--

CREATE TABLE `service_packages` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `code` varchar(20) NOT NULL,
  `description` text DEFAULT NULL,
  `category` enum('basic','standard','premium','deluxe','custom') NOT NULL DEFAULT 'standard',
  `base_price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `default_chapel_id` int(11) DEFAULT NULL,
  `min_duration_hours` int(11) DEFAULT 0,
  `max_duration_hours` int(11) DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `is_customizable` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `service_packages`
--

INSERT INTO `service_packages` (`id`, `name`, `code`, `description`, `category`, `base_price`, `default_chapel_id`, `min_duration_hours`, `max_duration_hours`, `is_active`, `is_customizable`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'Basic Funeral Package', 'BASIC-001', 'Essential funeral services for budget-conscious families', 'basic', 25000.00, NULL, 0, 0, 1, 1, NULL, '2026-07-28 14:44:37', '2026-07-28 14:44:37'),
(2, 'Standard Funeral Package', 'STD-001', 'Complete funeral service with all standard amenities', 'standard', 45000.00, NULL, 0, 0, 1, 1, NULL, '2026-07-28 14:44:37', '2026-07-28 14:44:37'),
(3, 'Premium Funeral Package', 'PRE-001', 'Premium funeral services with high-end amenities', 'premium', 75000.00, NULL, 0, 0, 1, 1, NULL, '2026-07-28 14:44:37', '2026-07-28 14:44:37'),
(4, 'Cremation Package', 'CRM-001', 'Complete cremation service package', 'standard', 35000.00, NULL, 0, 0, 1, 1, NULL, '2026-07-28 14:44:37', '2026-07-28 14:44:37'),
(5, 'Memorial Service Package', 'MEM-001', 'Memorial service without body present', 'basic', 20000.00, NULL, 0, 0, 1, 1, NULL, '2026-07-28 14:44:37', '2026-07-28 14:44:37'),
(6, 'golden', 'gold1', 'easy life plan', 'deluxe', 60000.00, 4, 10, 70, 1, 1, 1, '2026-09-01 15:21:01', '2026-09-01 15:21:01');

-- --------------------------------------------------------

--
-- Table structure for table `service_types`
--

CREATE TABLE `service_types` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `base_price` decimal(10,2) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `service_types`
--

INSERT INTO `service_types` (`id`, `name`, `description`, `base_price`) VALUES
(1, 'Traditional Service', 'Full traditional funeral service with viewing, ceremony, and burial', 25000.00),
(2, 'Memorial Service', 'Memorial service without the body present', 15000.00),
(3, 'Cremation Service', 'Direct cremation service with memorial options', 18000.00),
(4, 'Graveside Service', 'Simple graveside ceremony', 8000.00),
(5, 'Celebration of Life', 'Personalized celebration of life ceremony', 12000.00),
(6, 'Green Burial', 'Environmentally friendly burial service', 20000.00),
(7, 'Military Service', 'Funeral service with military honors', 22000.00),
(8, 'Direct Burial', 'Simple direct burial without ceremony', 10000.00),
(9, 'Viewing Service', 'Viewing service only', 5000.00),
(10, 'Full Package Service', 'Complete funeral service package with all amenities', 35000.00);

-- --------------------------------------------------------

--
-- Table structure for table `staff`
--

CREATE TABLE `staff` (
  `id` int(11) NOT NULL,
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
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `staff`
--

INSERT INTO `staff` (`id`, `full_name`, `username`, `email`, `password`, `remember_token`, `role`, `can_manage_reservations`, `notify_reservations`, `status`, `created_at`, `updated_at`) VALUES
(1, 'Juan Dela Cruz', 'Admin', 'juan@eternalbookings.com', '$2y$10$Eqr4yvfBsHJ6VBSZ3iTC5OQZdmX6nI4vqXBEbGMImn.NIWEB7C4nm', NULL, 'admin', 1, 1, 'active', '2026-01-01 00:00:00', '2026-09-28 16:35:10'),
(2, 'Maria Santos', 'msantos', 'maria@eternalbookings.com', '$2y$10$1SwvpZa9QGwP1Xjq4qmAJOCrlrKeXb58gWVqcqD1nftBcCgFDlLQe', NULL, 'embalmer', 0, 0, 'active', '2026-01-01 00:00:00', '2026-08-16 21:53:58'),
(3, 'Roberto Reyes', 'rreyes', 'roberto@eternalbookings.c', '$2y$10$1SwvpZa9QGwP1Xjq4qmAJOCrlrKeXb58gWVqcqD1nftBcCgFDlLQe', NULL, 'driver', 0, 0, 'active', '2026-01-01 00:00:00', '2026-08-16 21:53:58'),
(4, 'Ana Lim', 'alim', 'ana@eternalbookings.com', '$2y$10$1SwvpZa9QGwP1Xjq4qmAJOCrlrKeXb58gWVqcqD1nftBcCgFDlLQe', NULL, 'employee', 1, 1, 'active', '2026-01-01 00:00:00', '2026-03-18 19:34:33'),
(5, 'Carlo Mendoza', 'cmendoza', 'carlo@eternalbookings.com', '$2y$10$1SwvpZa9QGwP1Xjq4qmAJOCrlrKeXb58gWVqcqD1nftBcCgFDlLQe', NULL, 'employee', 1, 1, 'active', '2026-01-01 00:00:00', '2026-03-18 19:34:33'),
(6, 'Caryl Bigcas', 'Caryl Bigcas', 'caryl@gmail.com', '$2y$10$4KaJ530QOxTDFyBtpqvS0O8V88Lu0XFBp7EZfBTJjUZ6ffdfFw/T2', NULL, 'employee', 1, 1, 'active', '2026-03-18 22:02:19', '2026-03-18 22:02:19'),
(7, 'Renz Rosales', 'Renz Rosales', 'rosales@gmail.com', '$2y$10$XUd5kN4f1m0gLh8j7YbP8OhCZhiUtVbmHHehgcyTJlynm2fhf2Cum', NULL, 'driver', 0, 0, 'active', '2026-03-18 23:06:49', '2026-08-16 21:53:58'),
(8, 'Claire Merto', 'Claire Merto', 'clairejaudian@gmail.com', '$2y$10$w.caJ9sLguUwwRXoJ.8IIurI5A31fgZAPcj1aZNA8ilF53.4A4r8y', NULL, 'embalmer', 0, 0, 'active', '2026-03-18 23:32:48', '2026-08-16 21:53:58'),
(9, 'Ramon Dela Cruz', 'rdelacruz', 'rdelacruz@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'embalmer', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(10, 'Lourdes Bautista', 'lbautista', 'lbautista@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'embalmer', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(11, 'Eduardo Reyes', 'ereyes_emb', 'ereyes@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'embalmer', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(12, 'Natividad Santos', 'nsantos_emb', 'nsantos_emb@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'embalmer', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(13, 'Bernardo Garcia', 'bgarcia', 'bgarcia@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'embalmer', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(14, 'Corazon Villanueva', 'cvillanueva', 'cvillanueva@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'embalmer', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(15, 'Arturo Mendoza', 'amendoza', 'amendoza@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'embalmer', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(16, 'Felicitas Torres', 'ftorres', 'ftorres@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'embalmer', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(17, 'Virgilio Ramos', 'vramos', 'vramos@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'embalmer', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(18, 'Josefina Castillo', 'jcastillo', 'jcastillo@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'embalmer', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(19, 'Miguel Santos', 'msantos_drv', 'msantos_drv@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'driver', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(20, 'Jose Ramirez', 'jramirez', 'jramirez@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'driver', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(21, 'Carlos Dela Cruz', 'cdelacruz', 'cdelacruz@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'driver', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(22, 'Roberto Flores', 'rflores', 'rflores@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'driver', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(23, 'Ernesto Lim', 'elim', 'elim@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'driver', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(24, 'Antonio Navarro', 'anavarro', 'anavarro@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'driver', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(25, 'Domingo Aquino', 'daquino', 'daquino@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'driver', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(26, 'Francisco Cruz', 'fcruz', 'fcruz@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'driver', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(27, 'Renato Pascual', 'rpascual', 'rpascual@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'driver', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(28, 'Isidro Ocampo', 'iocampo', 'iocampo@fis.com', '$2y$10$0A3Zp/zWy4jtdhUXyfiZIeykdvhVep7nDI3ZtTWbh/mmJwTXffvQC', NULL, 'driver', 0, 0, 'active', '2026-03-19 11:15:47', '2026-08-16 21:53:58'),
(29, 'employee_2', 'employee_2', 'employee_2@gmail.com', '$2y$10$/nCjZSNXLwXZ.NNClmP15eG6m/S1SwWccrTCLdq0ZIJadCXnE0yiO', NULL, 'employee', 1, 1, 'active', '2026-07-02 00:05:33', '2026-07-02 00:05:33'),
(30, 'Roman', 'Roman', 'romanch@gmail.com', '$2y$10$vkoTXOJXwCxokWIoAndwQ.k2pgjZiafVfeSrEeW.V6gsixJB5Xbce', NULL, 'helper', 1, 1, 'active', '2026-09-01 00:36:56', '2026-09-01 14:36:36'),
(31, 'lemchi', 'lemchi', 'jaudian.lemchiclaire@gmai', '$2y$10$b5dn3mYrj3JG7rYuWU32kuxh61PR3qzRxwgT6/PXsoSsSBYnm73Oe', NULL, 'helper', 1, 1, 'active', '2026-09-01 14:23:39', '2026-09-01 14:23:39'),
(32, 'Juan Dela Cruz', 'juan.delacruz', 'juan@gmail.com', '$2y$10$abcdefghijklmnopqrstuv1234567890abcdefghijklmnop', NULL, 'driver', 0, 1, 'active', '2026-09-01 14:39:42', '2026-09-01 14:39:42'),
(33, 'Mark Anthony Reyes', 'mark.reyes', 'mark@gmail.com', '$2y$10$abcdefghijklmnopqrstuv1234567890abcdefghijklmnop', NULL, 'helper', 0, 1, 'active', '2026-09-01 14:39:42', '2026-09-01 14:39:42'),
(34, 'Joshua Santos', 'joshua.santos', 'joshua@gmail.com', '$2y$10$abcdefghijklmnopqrstuv1234567890abcdefghijklmnop', NULL, 'driver', 0, 1, 'active', '2026-09-01 14:39:42', '2026-09-01 14:39:42'),
(35, 'Daniel Cruz', 'daniel.cruz', 'daniel@gmail.com', '$2y$10$abcdefghijklmnopqrstuv1234567890abcdefghijklmnop', NULL, 'helper', 0, 1, 'active', '2026-09-01 14:39:42', '2026-09-01 14:39:42'),
(36, 'Kevin Ramirez', 'kevin.ramirez', 'kevin@gmail.com', '$2y$10$abcdefghijklmnopqrstuv1234567890abcdefghijklmnop', NULL, 'driver', 0, 1, 'active', '2026-09-01 14:39:42', '2026-09-01 14:39:42'),
(37, 'Patrick Garcia', 'patrick.garcia', 'patrick@gmail.com', '$2y$10$abcdefghijklmnopqrstuv1234567890abcdefghijklmnop', NULL, 'helper', 0, 1, 'active', '2026-09-01 14:39:42', '2026-09-01 14:39:42'),
(38, 'Head Manager', 'headmanager', 'headmanager@fis.local', '$2y$10$IRby..EOMRPQpxclXcBgIetRf/qoDAMcjDY2O0m8FSoMFTCIyy1DG', NULL, 'head_manager', 1, 1, 'active', '2026-09-22 13:07:40', '2026-09-22 18:17:35'),
(39, 'Administrative Staff', 'adminstaff', 'adminstaff@fis.local', '$2y$10$uFD21BPuhtil2GGFez0C3OulZLu/jJmiT2yEnFXjtBD2tBYnDwHi2', NULL, 'administrative_staff', 1, 1, 'active', '2026-09-22 13:07:40', '2026-09-22 13:07:40');

UPDATE `staff`
SET `username` = NULL, `email` = NULL, `password` = NULL, `remember_token` = NULL
WHERE `role` IN ('driver', 'helper', 'embalmer');

-- --------------------------------------------------------

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activities`
--
ALTER TABLE `activities`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_staff` (`staff_id`);

--
-- Indexes for table `billing_payments`
--
ALTER TABLE `billing_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_bp_transaction` (`billing_transaction_id`);

--
-- Indexes for table `billing_transactions`
--
ALTER TABLE `billing_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_billing_reservation` (`reservation_id`),
  ADD KEY `fk_billing_processed_by` (`processed_by`);

--
-- Indexes for table `billing_transaction_items`
--
ALTER TABLE `billing_transaction_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_item_billing` (`billing_transaction_id`),
  ADD KEY `fk_item_inventory` (`inventory_item_id`);

--
-- Indexes for table `chapels`
--
ALTER TABLE `chapels`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `chapel_time_records`
--
ALTER TABLE `chapel_time_records`
  ADD PRIMARY KEY (`time_record_id`),
  ADD KEY `fk_ctr_reservation` (`reservation_id`),
  ADD KEY `fk_ctr_recorded_by` (`recorded_by`);

--
-- Indexes for table `deceased_registry`
--
ALTER TABLE `deceased_registry`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_registry_reservation` (`reservation_id`),
  ADD KEY `idx_registry_last_name` (`last_name`),
  ADD KEY `idx_registry_date_of_death` (`date_of_death`),
  ADD KEY `idx_registry_created_by` (`created_by`);

--
-- Indexes for table `inventory_items`
--
ALTER TABLE `inventory_items`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `inventory_log`
--
ALTER TABLE `inventory_log`
  ADD PRIMARY KEY (`id`),
  ADD KEY `inventory_id` (`inventory_id`),
  ADD KEY `staff_id` (`staff_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notif_target` (`target_staff_id`),
  ADD KEY `idx_notif_reservation` (`reservation_id`);

--
-- Indexes for table `notification_reads`
--
ALTER TABLE `notification_reads`
  ADD PRIMARY KEY (`notification_id`,`staff_id`);

--
-- Indexes for table `package_addons`
--
ALTER TABLE `package_addons`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_addon_package` (`package_id`);

--
-- Indexes for table `package_custom_items`
--
ALTER TABLE `package_custom_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_pci_package` (`package_id`);

--
-- Indexes for table `package_services`
--
ALTER TABLE `package_services`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_package_service` (`package_id`,`service_id`),
  ADD KEY `fk_ps_service` (`service_id`);

--
-- Indexes for table `reservations`
--
ALTER TABLE `reservations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `service_type_id` (`service_type_id`),
  ADD KEY `fk_res_created_by_staff` (`created_by`),
  ADD KEY `idx_res_driver` (`driver_id`),
  ADD KEY `idx_res_helper` (`helper_id`);

--
-- Indexes for table `reservation_acknowledgments`
--
ALTER TABLE `reservation_acknowledgments`
  ADD PRIMARY KEY (`reservation_id`,`staff_id`);

--
-- Indexes for table `reservation_change_requests`
--
ALTER TABLE `reservation_change_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_crq_reservation` (`reservation_id`),
  ADD KEY `idx_crq_status` (`status`);

--
-- Indexes for table `reservation_history`
--
ALTER TABLE `reservation_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_resv_history` (`reservation_id`);

--
-- Indexes for table `revenue_records`
--
ALTER TABLE `revenue_records`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `schedules`
--
ALTER TABLE `schedules`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `chapel_id` (`chapel_id`);

--
-- Indexes for table `schedule_change_requests`
--
ALTER TABLE `schedule_change_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_scrq_schedule` (`schedule_id`),
  ADD KEY `idx_scrq_status` (`status`);

--
-- Indexes for table `services`
--
ALTER TABLE `services`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`),
  ADD KEY `fk_service_created_by` (`created_by`);

--
-- Indexes for table `service_packages`
--
ALTER TABLE `service_packages`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`),
  ADD KEY `fk_pkg_chapel` (`default_chapel_id`),
  ADD KEY `fk_pkg_created_by` (`created_by`);

--
-- Indexes for table `service_types`
--
ALTER TABLE `service_types`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `staff`
--
ALTER TABLE `staff`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activities`
--
ALTER TABLE `activities`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=269;

--
-- AUTO_INCREMENT for table `billing_payments`
--
ALTER TABLE `billing_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `billing_transactions`
--
ALTER TABLE `billing_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `billing_transaction_items`
--
ALTER TABLE `billing_transaction_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `chapels`
--
ALTER TABLE `chapels`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `chapel_time_records`
--
ALTER TABLE `chapel_time_records`
  MODIFY `time_record_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `deceased_registry`
--
ALTER TABLE `deceased_registry`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `inventory_items`
--
ALTER TABLE `inventory_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=62;

--
-- AUTO_INCREMENT for table `inventory_log`
--
ALTER TABLE `inventory_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `package_addons`
--
ALTER TABLE `package_addons`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `package_custom_items`
--
ALTER TABLE `package_custom_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `package_services`
--
ALTER TABLE `package_services`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `reservations`
--
ALTER TABLE `reservations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=264;

--
-- AUTO_INCREMENT for table `reservation_change_requests`
--
ALTER TABLE `reservation_change_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `reservation_history`
--
ALTER TABLE `reservation_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `revenue_records`
--
ALTER TABLE `revenue_records`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `schedules`
--
ALTER TABLE `schedules`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `schedule_change_requests`
--
ALTER TABLE `schedule_change_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `services`
--
ALTER TABLE `services`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `service_packages`
--
ALTER TABLE `service_packages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `service_types`
--
ALTER TABLE `service_types`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `staff`
--
ALTER TABLE `staff`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=40;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activities`
--
ALTER TABLE `activities`
  ADD CONSTRAINT `fk_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`);

--
-- Constraints for table `billing_transactions`
--
ALTER TABLE `billing_transactions`
  ADD CONSTRAINT `fk_billing_processed_by` FOREIGN KEY (`processed_by`) REFERENCES `staff` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_billing_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `billing_transaction_items`
--
ALTER TABLE `billing_transaction_items`
  ADD CONSTRAINT `fk_item_billing` FOREIGN KEY (`billing_transaction_id`) REFERENCES `billing_transactions` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_item_inventory` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `chapel_time_records`
--
ALTER TABLE `chapel_time_records`
  ADD CONSTRAINT `fk_ctr_recorded_by` FOREIGN KEY (`recorded_by`) REFERENCES `staff` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_ctr_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `deceased_registry`
--
ALTER TABLE `deceased_registry`
  ADD CONSTRAINT `fk_registry_created_by` FOREIGN KEY (`created_by`) REFERENCES `staff` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_registry_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `package_addons`
--
ALTER TABLE `package_addons`
  ADD CONSTRAINT `fk_addon_package` FOREIGN KEY (`package_id`) REFERENCES `service_packages` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `package_custom_items`
--
ALTER TABLE `package_custom_items`
  ADD CONSTRAINT `fk_pci_package` FOREIGN KEY (`package_id`) REFERENCES `service_packages` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `package_services`
--
ALTER TABLE `package_services`
  ADD CONSTRAINT `fk_ps_package` FOREIGN KEY (`package_id`) REFERENCES `service_packages` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_ps_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `reservations`
--
ALTER TABLE `reservations`
  ADD CONSTRAINT `fk_res_created_by_staff` FOREIGN KEY (`created_by`) REFERENCES `staff` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `reservations_ibfk_1` FOREIGN KEY (`service_type_id`) REFERENCES `service_types` (`id`);

--
-- Constraints for table `services`
--
ALTER TABLE `services`
  ADD CONSTRAINT `fk_service_created_by` FOREIGN KEY (`created_by`) REFERENCES `staff` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `service_packages`
--
ALTER TABLE `service_packages`
  ADD CONSTRAINT `fk_pkg_chapel` FOREIGN KEY (`default_chapel_id`) REFERENCES `chapels` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_pkg_created_by` FOREIGN KEY (`created_by`) REFERENCES `staff` (`id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
