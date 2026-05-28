-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Apr 26, 2026 at 08:03 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `attendancev2`
--

-- --------------------------------------------------------

--
-- Table structure for table `attendance_logs`
--

CREATE TABLE `attendance_logs` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `schedule_id` int(11) NOT NULL,
  `rfid_uid` varchar(30) NOT NULL,
  `scan_time` datetime NOT NULL,
  `scan_date` date NOT NULL,
  `status` enum('present','late','absent','excused') NOT NULL DEFAULT 'present',
  `marked_by` enum('rfid','manual','auto') NOT NULL DEFAULT 'rfid',
  `device_ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `role` enum('admin','faculty','student') NOT NULL,
  `action` varchar(100) NOT NULL,
  `table_name` varchar(50) DEFAULT NULL,
  `record_id` int(11) DEFAULT NULL,
  `old_value` text DEFAULT NULL,
  `new_value` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `code` varchar(20) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`id`, `name`, `code`, `created_at`) VALUES
(1, 'College of Information Technology', 'CIT', '2026-04-18 20:57:36'),
(2, 'College of Engineering', 'COE', '2026-04-18 20:57:36'),
(3, 'College of Business', 'COB', '2026-04-18 20:57:36');

-- --------------------------------------------------------

--
-- Table structure for table `enrollments`
--

CREATE TABLE `enrollments` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `schedule_id` int(11) NOT NULL,
  `enrolled_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `excuse_requests`
--

CREATE TABLE `excuse_requests` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `schedule_id` int(11) NOT NULL,
  `request_date` date NOT NULL,
  `reason_type` enum('sick','emergency','family','school_event','other') NOT NULL DEFAULT 'other',
  `reason_text` text NOT NULL,
  `evidence_file` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewer_role` enum('faculty','admin') DEFAULT NULL,
  `review_comment` text DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `faculty`
--

CREATE TABLE `faculty` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `employee_id` varchar(30) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `middle_name` varchar(50) DEFAULT NULL,
  `position` varchar(80) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `faculty`
--

INSERT INTO `faculty` (`id`, `user_id`, `employee_id`, `first_name`, `last_name`, `middle_name`, `position`, `created_at`) VALUES
(6, 31, 'EMP_001', 'Harim', 'Garcia', 'M', 'Professor', '2026-04-27 01:47:53'),
(7, 32, 'EMP-002', 'Darwin', 'Bare', 'S', 'Professor', '2026-04-27 01:50:34');

-- --------------------------------------------------------

--
-- Table structure for table `faculty_attendance_logs`
--

CREATE TABLE `faculty_attendance_logs` (
  `id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `schedule_id` int(11) DEFAULT NULL,
  `rfid_uid` varchar(30) NOT NULL,
  `scan_time` datetime NOT NULL,
  `scan_date` date NOT NULL,
  `status` enum('on_schedule','off_schedule') NOT NULL DEFAULT 'off_schedule',
  `device_ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `faculty_schedule_reminders`
--

CREATE TABLE `faculty_schedule_reminders` (
  `id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `schedule_id` int(11) NOT NULL,
  `class_date` date NOT NULL,
  `reminder_bucket` varchar(20) NOT NULL,
  `sent_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `faculty_subjects`
--

CREATE TABLE `faculty_subjects` (
  `faculty_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `faculty_unavailability`
--

CREATE TABLE `faculty_unavailability` (
  `id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `start_at` datetime NOT NULL,
  `end_at` datetime NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `status` enum('active','cancelled') NOT NULL DEFAULT 'active',
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `guardian_contacts`
--

CREATE TABLE `guardian_contacts` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `relationship` varchar(50) DEFAULT 'Parent',
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `attempt_time` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `login_attempts`
--

INSERT INTO `login_attempts` (`id`, `username`, `ip_address`, `attempt_time`) VALUES
(1, '2025-0001', '::1', '2026-04-18 22:21:29'),
(2, '2025-0004', '::1', '2026-04-18 22:25:20'),
(5, '2025-0003', '::1', '2026-04-20 21:04:36'),
(6, 'ericgrande98@gmail.com', '::1', '2026-04-22 23:54:26'),
(8, 'EMP-002', '::1', '2026-04-27 01:35:48'),
(9, '2026-0002', '::1', '2026-04-27 01:36:19'),
(10, '2026-0002', '::1', '2026-04-27 01:36:22'),
(11, '2026-0002', '::1', '2026-04-27 01:36:41'),
(12, '2026-0007', '::1', '2026-04-27 01:38:44'),
(13, '2026-0007', '::1', '2026-04-27 01:38:47'),
(14, '2026-0007', '::1', '2026-04-27 01:38:52'),
(15, '2025-0014', '::1', '2026-04-27 01:39:01'),
(17, '2026-0007', '::1', '2026-04-27 01:40:17'),
(18, '2026-0007', '::1', '2026-04-27 01:41:43'),
(19, 'garcia_harim@spcc.edu.ph', '::1', '2026-04-27 01:43:52'),
(20, 'garcia_harim@spcc.edu.ph', '::1', '2026-04-27 01:44:03'),
(21, 'EMP-001', '::1', '2026-04-27 01:44:13'),
(22, 'EMP-001', '::1', '2026-04-27 01:44:16'),
(23, 'garcia_harim@spcc.edu.ph', '::1', '2026-04-27 01:44:53'),
(24, 'garcia_harim@spcc.edu.ph', '::1', '2026-04-27 01:45:49'),
(25, 'garcia_harim@spcc.edu.ph', '::1', '2026-04-27 01:45:56');

-- --------------------------------------------------------

--
-- Table structure for table `makeup_requests`
--

CREATE TABLE `makeup_requests` (
  `id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `schedule_id` int(11) NOT NULL,
  `proposed_date` date NOT NULL,
  `proposed_start` time NOT NULL,
  `proposed_end` time NOT NULL,
  `room` varchar(50) DEFAULT NULL,
  `reason` text NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `review_note` text DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `makeup_schedules`
--

CREATE TABLE `makeup_schedules` (
  `id` int(11) NOT NULL,
  `makeup_request_id` int(11) DEFAULT NULL,
  `schedule_id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `makeup_date` date NOT NULL,
  `time_start` time NOT NULL,
  `time_end` time NOT NULL,
  `room` varchar(50) DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `make_up_class_requests`
--

CREATE TABLE `make_up_class_requests` (
  `id` int(11) NOT NULL,
  `schedule_id` int(11) NOT NULL,
  `created_schedule_id` int(11) DEFAULT NULL,
  `class_date` date NOT NULL,
  `class_time_start` time NOT NULL,
  `class_time_end` time NOT NULL,
  `room` varchar(30) DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  `requested_by` int(11) DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `admin_note` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `approved_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notification_logs`
--

CREATE TABLE `notification_logs` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `type` enum('email','sms') NOT NULL,
  `recipient` varchar(100) NOT NULL,
  `subject` varchar(255) DEFAULT NULL,
  `body` text NOT NULL,
  `status` enum('sent','failed','pending') NOT NULL DEFAULT 'pending',
  `sent_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notification_logs`
--

INSERT INTO `notification_logs` (`id`, `student_id`, `type`, `recipient`, `subject`, `body`, `status`, `sent_at`, `created_at`) VALUES
(17, 12, 'email', 'gdrfgdfgr@gmail.com', 'Attendance Confirmation - CAPSTONE1', '<!DOCTYPE html>\n<html>\n<head><meta charset=\'UTF-8\'></head>\n<body style=\'font-family:Arial,sans-serif;background:#f5f5f5;margin:0;padding:20px;\'>\n<div style=\'max-width:600px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 2px 10px rgba(0,0,0,0.1);\'>\n  <div style=\'background:#1e3a5f;padding:30px 40px;text-align:center;\'>\n    <h1 style=\'color:#fff;margin:0;font-size:22px;\'>Attendance Confirmation</h1>\n    <p style=\'color:#93c5fd;margin:5px 0 0;\'>Your School Name</p>\n  </div>\n  <div style=\'padding:40px;\'>\n    <p style=\'color:#374151;font-size:15px;\'>Dear <strong>Aljames Enobay</strong>,</p>\n    <p style=\'color:#374151;\'>Attendance has been recorded with the following details:</p>\n    <div style=\'background:#f8fafc;border-left:4px solid #22c55e;padding:20px;border-radius:6px;margin:20px 0;\'>\n      <table style=\'width:100%;border-collapse:collapse;\'>\n        <tr><td style=\'padding:8px 0;color:#6b7280;width:40%;\'>Student</td>\n            <td style=\'padding:8px 0;color:#111827;font-weight:bold;\'>Aljames Enobay</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Subject</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Capstone Project 1 (CAPSTONE1)</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Faculty</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Eric Garcia</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Time</td>\n            <td style=\'padding:8px 0;color:#111827;\'>12:02 AM</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Status</td>\n            <td style=\'padding:8px 0;\'>\n              <span style=\'background:#22c55e;color:#fff;padding:3px 12px;border-radius:20px;font-size:13px;font-weight:bold;\'>\n                Present\n              </span>\n            </td></tr>\n      </table>\n    </div>\n    <p style=\'color:#6b7280;font-size:13px;\'>This is an automated message. Please do not reply.</p>\n  </div>\n  <div style=\'background:#f8fafc;padding:20px 40px;text-align:center;border-top:1px solid #e5e7eb;\'>\n    <p style=\'color:#9ca3af;font-size:12px;margin:0;\'>\n      &copy; 2026 Your School Name - RFID Attendance System\n    </p>\n  </div>\n</div>\n</body></html>', 'sent', '2026-04-20 00:02:37', '2026-04-20 00:02:37'),
(18, 12, 'email', 'enobay_aljames@spcc.edu.ph', 'Attendance Confirmation - CAPSTONE1', '<!DOCTYPE html>\n<html>\n<head><meta charset=\'UTF-8\'></head>\n<body style=\'font-family:Arial,sans-serif;background:#f5f5f5;margin:0;padding:20px;\'>\n<div style=\'max-width:600px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 2px 10px rgba(0,0,0,0.1);\'>\n  <div style=\'background:#1e3a5f;padding:30px 40px;text-align:center;\'>\n    <h1 style=\'color:#fff;margin:0;font-size:22px;\'>Attendance Confirmation</h1>\n    <p style=\'color:#93c5fd;margin:5px 0 0;\'>Your School Name</p>\n  </div>\n  <div style=\'padding:40px;\'>\n    <p style=\'color:#374151;font-size:15px;\'>Dear <strong>Parent/Guardian of Aljames Enobay</strong>,</p>\n    <p style=\'color:#374151;\'>Attendance has been recorded with the following details:</p>\n    <div style=\'background:#f8fafc;border-left:4px solid #22c55e;padding:20px;border-radius:6px;margin:20px 0;\'>\n      <table style=\'width:100%;border-collapse:collapse;\'>\n        <tr><td style=\'padding:8px 0;color:#6b7280;width:40%;\'>Student</td>\n            <td style=\'padding:8px 0;color:#111827;font-weight:bold;\'>Aljames Enobay</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Subject</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Capstone Project 1 (CAPSTONE1)</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Faculty</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Eric Garcia</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Time</td>\n            <td style=\'padding:8px 0;color:#111827;\'>12:02 AM</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Status</td>\n            <td style=\'padding:8px 0;\'>\n              <span style=\'background:#22c55e;color:#fff;padding:3px 12px;border-radius:20px;font-size:13px;font-weight:bold;\'>\n                Present\n              </span>\n            </td></tr>\n      </table>\n    </div>\n    <p style=\'color:#6b7280;font-size:13px;\'>This is an automated message. Please do not reply.</p>\n  </div>\n  <div style=\'background:#f8fafc;padding:20px 40px;text-align:center;border-top:1px solid #e5e7eb;\'>\n    <p style=\'color:#9ca3af;font-size:12px;margin:0;\'>\n      &copy; 2026 Your School Name - RFID Attendance System\n    </p>\n  </div>\n</div>\n</body></html>', 'sent', '2026-04-20 00:02:41', '2026-04-20 00:02:41'),
(19, 13, 'email', 'Claiza@gmail.com', 'Attendance Confirmation - PROGLAN', '<!DOCTYPE html>\n<html>\n<head><meta charset=\'UTF-8\'></head>\n<body style=\'font-family:Arial,sans-serif;background:#f5f5f5;margin:0;padding:20px;\'>\n<div style=\'max-width:600px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 2px 10px rgba(0,0,0,0.1);\'>\n  <div style=\'background:#1e3a5f;padding:30px 40px;text-align:center;\'>\n    <h1 style=\'color:#fff;margin:0;font-size:22px;\'>Attendance Confirmation</h1>\n    <p style=\'color:#93c5fd;margin:5px 0 0;\'>Your School Name</p>\n  </div>\n  <div style=\'padding:40px;\'>\n    <p style=\'color:#374151;font-size:15px;\'>Dear <strong>Claiza Carit</strong>,</p>\n    <p style=\'color:#374151;\'>Attendance has been recorded with the following details:</p>\n    <div style=\'background:#f8fafc;border-left:4px solid #22c55e;padding:20px;border-radius:6px;margin:20px 0;\'>\n      <table style=\'width:100%;border-collapse:collapse;\'>\n        <tr><td style=\'padding:8px 0;color:#6b7280;width:40%;\'>Student</td>\n            <td style=\'padding:8px 0;color:#111827;font-weight:bold;\'>Claiza Carit</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Subject</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Programming Languages (PROGLAN)</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Faculty</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Danica Quirante</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Time</td>\n            <td style=\'padding:8px 0;color:#111827;\'>12:11 AM</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Status</td>\n            <td style=\'padding:8px 0;\'>\n              <span style=\'background:#22c55e;color:#fff;padding:3px 12px;border-radius:20px;font-size:13px;font-weight:bold;\'>\n                Present\n              </span>\n            </td></tr>\n      </table>\n    </div>\n    <p style=\'color:#6b7280;font-size:13px;\'>This is an automated message. Please do not reply.</p>\n  </div>\n  <div style=\'background:#f8fafc;padding:20px 40px;text-align:center;border-top:1px solid #e5e7eb;\'>\n    <p style=\'color:#9ca3af;font-size:12px;margin:0;\'>\n      &copy; 2026 Your School Name - RFID Attendance System\n    </p>\n  </div>\n</div>\n</body></html>', 'sent', '2026-04-20 00:11:09', '2026-04-20 00:11:09'),
(20, 13, 'email', 'caritglaiza@gmail.com', 'Attendance Confirmation - PROGLAN', '<!DOCTYPE html>\n<html>\n<head><meta charset=\'UTF-8\'></head>\n<body style=\'font-family:Arial,sans-serif;background:#f5f5f5;margin:0;padding:20px;\'>\n<div style=\'max-width:600px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 2px 10px rgba(0,0,0,0.1);\'>\n  <div style=\'background:#1e3a5f;padding:30px 40px;text-align:center;\'>\n    <h1 style=\'color:#fff;margin:0;font-size:22px;\'>Attendance Confirmation</h1>\n    <p style=\'color:#93c5fd;margin:5px 0 0;\'>Your School Name</p>\n  </div>\n  <div style=\'padding:40px;\'>\n    <p style=\'color:#374151;font-size:15px;\'>Dear <strong>Parent/Guardian of Claiza Carit</strong>,</p>\n    <p style=\'color:#374151;\'>Attendance has been recorded with the following details:</p>\n    <div style=\'background:#f8fafc;border-left:4px solid #22c55e;padding:20px;border-radius:6px;margin:20px 0;\'>\n      <table style=\'width:100%;border-collapse:collapse;\'>\n        <tr><td style=\'padding:8px 0;color:#6b7280;width:40%;\'>Student</td>\n            <td style=\'padding:8px 0;color:#111827;font-weight:bold;\'>Claiza Carit</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Subject</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Programming Languages (PROGLAN)</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Faculty</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Danica Quirante</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Time</td>\n            <td style=\'padding:8px 0;color:#111827;\'>12:11 AM</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Status</td>\n            <td style=\'padding:8px 0;\'>\n              <span style=\'background:#22c55e;color:#fff;padding:3px 12px;border-radius:20px;font-size:13px;font-weight:bold;\'>\n                Present\n              </span>\n            </td></tr>\n      </table>\n    </div>\n    <p style=\'color:#6b7280;font-size:13px;\'>This is an automated message. Please do not reply.</p>\n  </div>\n  <div style=\'background:#f8fafc;padding:20px 40px;text-align:center;border-top:1px solid #e5e7eb;\'>\n    <p style=\'color:#9ca3af;font-size:12px;margin:0;\'>\n      &copy; 2026 Your School Name - RFID Attendance System\n    </p>\n  </div>\n</div>\n</body></html>', 'sent', '2026-04-20 00:11:14', '2026-04-20 00:11:14'),
(21, 15, 'email', 'fyufyfytdfy@gmail.com', 'Attendance Confirmation - PROGLAN', '<!DOCTYPE html>\n<html>\n<head><meta charset=\'UTF-8\'></head>\n<body style=\'font-family:Arial,sans-serif;background:#f5f5f5;margin:0;padding:20px;\'>\n<div style=\'max-width:600px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 2px 10px rgba(0,0,0,0.1);\'>\n  <div style=\'background:#1e3a5f;padding:30px 40px;text-align:center;\'>\n    <h1 style=\'color:#fff;margin:0;font-size:22px;\'>Attendance Confirmation</h1>\n    <p style=\'color:#93c5fd;margin:5px 0 0;\'>Your School Name</p>\n  </div>\n  <div style=\'padding:40px;\'>\n    <p style=\'color:#374151;font-size:15px;\'>Dear <strong>Rain Bueta</strong>,</p>\n    <p style=\'color:#374151;\'>Attendance has been recorded with the following details:</p>\n    <div style=\'background:#f8fafc;border-left:4px solid #22c55e;padding:20px;border-radius:6px;margin:20px 0;\'>\n      <table style=\'width:100%;border-collapse:collapse;\'>\n        <tr><td style=\'padding:8px 0;color:#6b7280;width:40%;\'>Student</td>\n            <td style=\'padding:8px 0;color:#111827;font-weight:bold;\'>Rain Bueta</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Subject</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Programming Languages (PROGLAN)</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Faculty</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Danica Quirante</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Time</td>\n            <td style=\'padding:8px 0;color:#111827;\'>12:19 AM</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Status</td>\n            <td style=\'padding:8px 0;\'>\n              <span style=\'background:#22c55e;color:#fff;padding:3px 12px;border-radius:20px;font-size:13px;font-weight:bold;\'>\n                Present\n              </span>\n            </td></tr>\n      </table>\n    </div>\n    <p style=\'color:#6b7280;font-size:13px;\'>This is an automated message. Please do not reply.</p>\n  </div>\n  <div style=\'background:#f8fafc;padding:20px 40px;text-align:center;border-top:1px solid #e5e7eb;\'>\n    <p style=\'color:#9ca3af;font-size:12px;margin:0;\'>\n      &copy; 2026 Your School Name - RFID Attendance System\n    </p>\n  </div>\n</div>\n</body></html>', 'sent', '2026-04-20 00:19:48', '2026-04-20 00:19:48'),
(22, 15, 'email', 'bueta_rain@spcc.edu.ph', 'Attendance Confirmation - PROGLAN', '<!DOCTYPE html>\n<html>\n<head><meta charset=\'UTF-8\'></head>\n<body style=\'font-family:Arial,sans-serif;background:#f5f5f5;margin:0;padding:20px;\'>\n<div style=\'max-width:600px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 2px 10px rgba(0,0,0,0.1);\'>\n  <div style=\'background:#1e3a5f;padding:30px 40px;text-align:center;\'>\n    <h1 style=\'color:#fff;margin:0;font-size:22px;\'>Attendance Confirmation</h1>\n    <p style=\'color:#93c5fd;margin:5px 0 0;\'>Your School Name</p>\n  </div>\n  <div style=\'padding:40px;\'>\n    <p style=\'color:#374151;font-size:15px;\'>Dear <strong>Parent/Guardian of Rain Bueta</strong>,</p>\n    <p style=\'color:#374151;\'>Attendance has been recorded with the following details:</p>\n    <div style=\'background:#f8fafc;border-left:4px solid #22c55e;padding:20px;border-radius:6px;margin:20px 0;\'>\n      <table style=\'width:100%;border-collapse:collapse;\'>\n        <tr><td style=\'padding:8px 0;color:#6b7280;width:40%;\'>Student</td>\n            <td style=\'padding:8px 0;color:#111827;font-weight:bold;\'>Rain Bueta</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Subject</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Programming Languages (PROGLAN)</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Faculty</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Danica Quirante</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Time</td>\n            <td style=\'padding:8px 0;color:#111827;\'>12:19 AM</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Status</td>\n            <td style=\'padding:8px 0;\'>\n              <span style=\'background:#22c55e;color:#fff;padding:3px 12px;border-radius:20px;font-size:13px;font-weight:bold;\'>\n                Present\n              </span>\n            </td></tr>\n      </table>\n    </div>\n    <p style=\'color:#6b7280;font-size:13px;\'>This is an automated message. Please do not reply.</p>\n  </div>\n  <div style=\'background:#f8fafc;padding:20px 40px;text-align:center;border-top:1px solid #e5e7eb;\'>\n    <p style=\'color:#9ca3af;font-size:12px;margin:0;\'>\n      &copy; 2026 Your School Name - RFID Attendance System\n    </p>\n  </div>\n</div>\n</body></html>', 'sent', '2026-04-20 00:19:52', '2026-04-20 00:19:52'),
(23, 14, 'email', 'Claiza3434@gmail.com', 'Attendance Confirmation - CAPSTONE1', '<!DOCTYPE html>\n<html>\n<head><meta charset=\'UTF-8\'></head>\n<body style=\'font-family:Arial,sans-serif;background:#f5f5f5;margin:0;padding:20px;\'>\n<div style=\'max-width:600px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 2px 10px rgba(0,0,0,0.1);\'>\n  <div style=\'background:#1e3a5f;padding:30px 40px;text-align:center;\'>\n    <h1 style=\'color:#fff;margin:0;font-size:22px;\'>Attendance Confirmation</h1>\n    <p style=\'color:#93c5fd;margin:5px 0 0;\'>Your School Name</p>\n  </div>\n  <div style=\'padding:40px;\'>\n    <p style=\'color:#374151;font-size:15px;\'>Dear <strong>Christine Espinosa</strong>,</p>\n    <p style=\'color:#374151;\'>Attendance has been recorded with the following details:</p>\n    <div style=\'background:#f8fafc;border-left:4px solid #22c55e;padding:20px;border-radius:6px;margin:20px 0;\'>\n      <table style=\'width:100%;border-collapse:collapse;\'>\n        <tr><td style=\'padding:8px 0;color:#6b7280;width:40%;\'>Student</td>\n            <td style=\'padding:8px 0;color:#111827;font-weight:bold;\'>Christine Espinosa</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Subject</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Capstone Project 1 (CAPSTONE1)</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Faculty</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Eric Garcia</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Time</td>\n            <td style=\'padding:8px 0;color:#111827;\'>12:33 AM</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Status</td>\n            <td style=\'padding:8px 0;\'>\n              <span style=\'background:#22c55e;color:#fff;padding:3px 12px;border-radius:20px;font-size:13px;font-weight:bold;\'>\n                Present\n              </span>\n            </td></tr>\n      </table>\n    </div>\n    <p style=\'color:#6b7280;font-size:13px;\'>This is an automated message. Please do not reply.</p>\n  </div>\n  <div style=\'background:#f8fafc;padding:20px 40px;text-align:center;border-top:1px solid #e5e7eb;\'>\n    <p style=\'color:#9ca3af;font-size:12px;margin:0;\'>\n      &copy; 2026 Your School Name - RFID Attendance System\n    </p>\n  </div>\n</div>\n</body></html>', 'sent', '2026-04-20 00:33:34', '2026-04-20 00:33:34'),
(24, 14, 'email', 'caritglaizasesres@gmail.com', 'Attendance Confirmation - CAPSTONE1', '<!DOCTYPE html>\n<html>\n<head><meta charset=\'UTF-8\'></head>\n<body style=\'font-family:Arial,sans-serif;background:#f5f5f5;margin:0;padding:20px;\'>\n<div style=\'max-width:600px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 2px 10px rgba(0,0,0,0.1);\'>\n  <div style=\'background:#1e3a5f;padding:30px 40px;text-align:center;\'>\n    <h1 style=\'color:#fff;margin:0;font-size:22px;\'>Attendance Confirmation</h1>\n    <p style=\'color:#93c5fd;margin:5px 0 0;\'>Your School Name</p>\n  </div>\n  <div style=\'padding:40px;\'>\n    <p style=\'color:#374151;font-size:15px;\'>Dear <strong>Parent/Guardian of Christine Espinosa</strong>,</p>\n    <p style=\'color:#374151;\'>Attendance has been recorded with the following details:</p>\n    <div style=\'background:#f8fafc;border-left:4px solid #22c55e;padding:20px;border-radius:6px;margin:20px 0;\'>\n      <table style=\'width:100%;border-collapse:collapse;\'>\n        <tr><td style=\'padding:8px 0;color:#6b7280;width:40%;\'>Student</td>\n            <td style=\'padding:8px 0;color:#111827;font-weight:bold;\'>Christine Espinosa</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Subject</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Capstone Project 1 (CAPSTONE1)</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Faculty</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Eric Garcia</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Time</td>\n            <td style=\'padding:8px 0;color:#111827;\'>12:33 AM</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Status</td>\n            <td style=\'padding:8px 0;\'>\n              <span style=\'background:#22c55e;color:#fff;padding:3px 12px;border-radius:20px;font-size:13px;font-weight:bold;\'>\n                Present\n              </span>\n            </td></tr>\n      </table>\n    </div>\n    <p style=\'color:#6b7280;font-size:13px;\'>This is an automated message. Please do not reply.</p>\n  </div>\n  <div style=\'background:#f8fafc;padding:20px 40px;text-align:center;border-top:1px solid #e5e7eb;\'>\n    <p style=\'color:#9ca3af;font-size:12px;margin:0;\'>\n      &copy; 2026 Your School Name - RFID Attendance System\n    </p>\n  </div>\n</div>\n</body></html>', 'sent', '2026-04-20 00:33:39', '2026-04-20 00:33:39'),
(25, 13, 'email', 'Claiza@gmail.com', 'Attendance Confirmation - CAPSTONE1', '<!DOCTYPE html>\n<html>\n<head><meta charset=\'UTF-8\'></head>\n<body style=\'font-family:Arial,sans-serif;background:#f5f5f5;margin:0;padding:20px;\'>\n<div style=\'max-width:600px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 2px 10px rgba(0,0,0,0.1);\'>\n  <div style=\'background:#1e3a5f;padding:30px 40px;text-align:center;\'>\n    <h1 style=\'color:#fff;margin:0;font-size:22px;\'>Attendance Confirmation</h1>\n    <p style=\'color:#93c5fd;margin:5px 0 0;\'>Your School Name</p>\n  </div>\n  <div style=\'padding:40px;\'>\n    <p style=\'color:#374151;font-size:15px;\'>Dear <strong>Claiza Carit</strong>,</p>\n    <p style=\'color:#374151;\'>Attendance has been recorded with the following details:</p>\n    <div style=\'background:#f8fafc;border-left:4px solid #22c55e;padding:20px;border-radius:6px;margin:20px 0;\'>\n      <table style=\'width:100%;border-collapse:collapse;\'>\n        <tr><td style=\'padding:8px 0;color:#6b7280;width:40%;\'>Student</td>\n            <td style=\'padding:8px 0;color:#111827;font-weight:bold;\'>Claiza Carit</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Subject</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Capstone Project 1 (CAPSTONE1)</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Faculty</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Eric Garcia</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Time</td>\n            <td style=\'padding:8px 0;color:#111827;\'>12:36 AM</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Status</td>\n            <td style=\'padding:8px 0;\'>\n              <span style=\'background:#22c55e;color:#fff;padding:3px 12px;border-radius:20px;font-size:13px;font-weight:bold;\'>\n                Present\n              </span>\n            </td></tr>\n      </table>\n    </div>\n    <p style=\'color:#6b7280;font-size:13px;\'>This is an automated message. Please do not reply.</p>\n  </div>\n  <div style=\'background:#f8fafc;padding:20px 40px;text-align:center;border-top:1px solid #e5e7eb;\'>\n    <p style=\'color:#9ca3af;font-size:12px;margin:0;\'>\n      &copy; 2026 Your School Name - RFID Attendance System\n    </p>\n  </div>\n</div>\n</body></html>', 'sent', '2026-04-20 00:36:08', '2026-04-20 00:36:08'),
(26, 13, 'email', 'caritglaiza@gmail.com', 'Attendance Confirmation - CAPSTONE1', '<!DOCTYPE html>\n<html>\n<head><meta charset=\'UTF-8\'></head>\n<body style=\'font-family:Arial,sans-serif;background:#f5f5f5;margin:0;padding:20px;\'>\n<div style=\'max-width:600px;margin:0 auto;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 2px 10px rgba(0,0,0,0.1);\'>\n  <div style=\'background:#1e3a5f;padding:30px 40px;text-align:center;\'>\n    <h1 style=\'color:#fff;margin:0;font-size:22px;\'>Attendance Confirmation</h1>\n    <p style=\'color:#93c5fd;margin:5px 0 0;\'>Your School Name</p>\n  </div>\n  <div style=\'padding:40px;\'>\n    <p style=\'color:#374151;font-size:15px;\'>Dear <strong>Parent/Guardian of Claiza Carit</strong>,</p>\n    <p style=\'color:#374151;\'>Attendance has been recorded with the following details:</p>\n    <div style=\'background:#f8fafc;border-left:4px solid #22c55e;padding:20px;border-radius:6px;margin:20px 0;\'>\n      <table style=\'width:100%;border-collapse:collapse;\'>\n        <tr><td style=\'padding:8px 0;color:#6b7280;width:40%;\'>Student</td>\n            <td style=\'padding:8px 0;color:#111827;font-weight:bold;\'>Claiza Carit</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Subject</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Capstone Project 1 (CAPSTONE1)</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Faculty</td>\n            <td style=\'padding:8px 0;color:#111827;\'>Eric Garcia</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Time</td>\n            <td style=\'padding:8px 0;color:#111827;\'>12:36 AM</td></tr>\n        <tr><td style=\'padding:8px 0;color:#6b7280;\'>Status</td>\n            <td style=\'padding:8px 0;\'>\n              <span style=\'background:#22c55e;color:#fff;padding:3px 12px;border-radius:20px;font-size:13px;font-weight:bold;\'>\n                Present\n              </span>\n            </td></tr>\n      </table>\n    </div>\n    <p style=\'color:#6b7280;font-size:13px;\'>This is an automated message. Please do not reply.</p>\n  </div>\n  <div style=\'background:#f8fafc;padding:20px 40px;text-align:center;border-top:1px solid #e5e7eb;\'>\n    <p style=\'color:#9ca3af;font-size:12px;margin:0;\'>\n      &copy; 2026 Your School Name - RFID Attendance System\n    </p>\n  </div>\n</div>\n</body></html>', 'sent', '2026-04-20 00:36:13', '2026-04-20 00:36:13');

-- --------------------------------------------------------

--
-- Table structure for table `notification_queue`
--

CREATE TABLE `notification_queue` (
  `id` int(11) NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `faculty_id` int(11) DEFAULT NULL,
  `type` enum('email','sms') NOT NULL,
  `recipient` varchar(100) NOT NULL,
  `subject` varchar(255) DEFAULT NULL,
  `body` text NOT NULL,
  `status` enum('pending','sent','failed') NOT NULL DEFAULT 'pending',
  `retry_count` tinyint(4) NOT NULL DEFAULT 0,
  `sent_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `professor_attendance`
--

CREATE TABLE `professor_attendance` (
  `id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `schedule_id` int(11) DEFAULT NULL,
  `rfid_uid` varchar(30) NOT NULL,
  `scan_time` datetime NOT NULL,
  `scan_date` date NOT NULL,
  `room` varchar(50) DEFAULT NULL,
  `is_scheduled` tinyint(1) NOT NULL DEFAULT 0,
  `is_flagged` tinyint(1) NOT NULL DEFAULT 0,
  `flag_reason` varchar(255) DEFAULT NULL,
  `marked_by` enum('rfid','manual') NOT NULL DEFAULT 'rfid',
  `device_ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `remarks`
--

CREATE TABLE `remarks` (
  `id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `schedule_id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `remark_date` date NOT NULL,
  `remark_text` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rfid_cards`
--

CREATE TABLE `rfid_cards` (
  `id` int(11) NOT NULL,
  `uid` varchar(30) NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `issued_at` datetime NOT NULL DEFAULT current_timestamp(),
  `faculty_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `rfid_cards`
--

INSERT INTO `rfid_cards` (`id`, `uid`, `student_id`, `is_active`, `issued_at`, `faculty_id`) VALUES
(2, 'BB:86:A1:B7', NULL, 1, '2026-04-18 22:17:54', 3),
(7, '73:46:4E:05', 15, 0, '2026-04-19 14:24:49', 4),
(17, 'CE:BA:4D:05', 12, 1, '2026-04-19 23:45:46', NULL),
(18, '39:35:4D:05', 13, 1, '2026-04-19 23:52:47', NULL),
(19, '32:D4:4D:05', 14, 1, '2026-04-19 23:54:02', NULL),
(24, 'A3:B4:C2:D1', NULL, 0, '2026-04-20 00:21:58', 4),
(25, '4B:AA:B0:A9', NULL, 1, '2026-04-20 00:24:07', 4),
(26, 'A2:V2:E2:D2', NULL, 1, '2026-04-27 01:38:28', NULL),
(27, 'ADMIN', NULL, 1, '2026-04-27 01:41:30', 7),
(29, '123434', NULL, 1, '2026-04-27 01:47:53', 6);

-- --------------------------------------------------------

--
-- Table structure for table `rfid_scan_logs`
--

CREATE TABLE `rfid_scan_logs` (
  `id` int(11) NOT NULL,
  `uid` varchar(30) NOT NULL,
  `scanned_at` datetime NOT NULL DEFAULT current_timestamp(),
  `result` enum('success','already_logged','not_registered','no_schedule','error') NOT NULL,
  `device_ip` varchar(45) DEFAULT NULL,
  `message` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `rfid_scan_logs`
--

INSERT INTO `rfid_scan_logs` (`id`, `uid`, `scanned_at`, `result`, `device_ip`, `message`) VALUES
(1, '73:46:4E:05', '2026-04-18 22:16:31', 'no_schedule', '192.168.1.4', 'No active schedule found'),
(2, 'A6:1E:98:AA', '2026-04-18 22:16:32', 'not_registered', '192.168.1.4', 'Card not in database'),
(3, '73:46:4E:05', '2026-04-18 22:16:40', 'no_schedule', '192.168.1.4', 'No active schedule found'),
(4, 'BB:86:A1:B7', '2026-04-18 22:18:57', 'success', '192.168.1.4', 'Faculty RFID recognized'),
(5, '73:46:4E:05', '2026-04-18 22:20:04', 'success', '192.168.1.4', 'Recorded: present'),
(6, 'BB:86:A1:B7', '2026-04-18 22:20:46', 'success', '192.168.1.4', 'Faculty RFID recognized'),
(7, '39:35:4D:05', '2026-04-18 22:30:49', 'not_registered', '192.168.1.4', 'Card not in database'),
(8, 'BB:86:A1:B7', '2026-04-18 22:30:54', 'success', '192.168.1.4', 'Faculty RFID recognized'),
(9, '39:35:4D:05', '2026-04-19 14:12:42', 'not_registered', '192.168.2.182', 'Card not in database'),
(10, 'F2:D2:0B:01', '2026-04-19 14:15:36', 'no_schedule', '192.168.2.182', 'No active schedule found'),
(11, 'F2:D2:0B:01', '2026-04-19 14:17:10', 'no_schedule', '192.168.2.182', 'No active schedule found'),
(12, 'F2:D2:0B:01', '2026-04-19 14:17:28', 'no_schedule', '192.168.2.182', 'No active schedule found'),
(13, 'F2:D2:0B:01', '2026-04-19 14:18:11', 'no_schedule', '192.168.2.182', 'No active schedule found'),
(14, 'F2:D2:0B:01', '2026-04-19 14:18:18', 'no_schedule', '192.168.2.182', 'No active schedule found'),
(15, 'F2:D2:0B:01', '2026-04-19 14:18:51', 'no_schedule', '192.168.2.182', 'No active schedule found'),
(16, 'F2:D2:0B:01', '2026-04-19 14:20:11', 'no_schedule', '192.168.2.182', 'No active schedule found'),
(17, 'F2:D2:0B:01', '2026-04-19 14:21:45', 'no_schedule', '192.168.2.182', 'No active schedule found'),
(18, 'F2:D2:0B:01', '2026-04-19 14:23:27', 'success', '192.168.2.182', 'Recorded: present'),
(19, '73:46:4E:05', '2026-04-19 14:24:53', 'success', '192.168.2.182', 'Faculty RFID recognized'),
(20, '32:D4:4D:05', '2026-04-19 14:27:35', 'not_registered', '192.168.2.182', 'Card not in database'),
(21, '32:D4:4D:05', '2026-04-19 14:27:40', 'not_registered', '192.168.2.182', 'Card not in database'),
(22, '32:D4:4D:05', '2026-04-19 14:28:56', 'no_schedule', '192.168.2.182', 'No active schedule found'),
(23, '32:D4:4D:05', '2026-04-19 14:30:15', 'no_schedule', '192.168.2.182', 'No active schedule found'),
(24, '32:D4:4D:05', '2026-04-19 14:32:31', 'success', '192.168.2.182', 'Recorded: present'),
(25, '73:46:4E:05', '2026-04-19 14:32:52', 'success', '192.168.2.182', 'Faculty RFID recognized'),
(26, '73:46:4E:05', '2026-04-19 14:32:57', 'success', '192.168.2.182', 'Faculty RFID recognized'),
(27, '39:35:4D:05', '2026-04-19 14:39:43', 'success', '192.168.2.182', 'Recorded: late'),
(28, '39:35:4D:05', '2026-04-19 14:41:42', 'already_logged', '192.168.2.182', 'Already recorded today'),
(29, '39:35:4D:05', '2026-04-19 14:42:14', 'already_logged', '192.168.2.182', 'Already recorded today'),
(30, 'A6:1E:98:AA', '2026-04-19 14:42:47', 'success', '192.168.2.182', 'Recorded: late'),
(31, '32:D4:4D:05', '2026-04-19 15:48:45', 'success', '192.168.2.182', 'Recorded: present'),
(32, '39:35:4D:05', '2026-04-19 15:50:48', 'success', '192.168.2.182', 'Recorded: present'),
(33, '73:46:4E:05', '2026-04-19 15:56:03', 'success', '192.168.2.182', 'Faculty RFID recognized'),
(34, 'A6:1E:98:AA', '2026-04-19 15:58:57', 'no_schedule', '192.168.2.182', 'No active schedule found'),
(35, 'A6:1E:98:AA', '2026-04-19 16:00:31', 'no_schedule', '192.168.2.182', 'No active schedule found'),
(36, 'A6:1E:98:AA', '2026-04-19 16:00:47', 'no_schedule', '192.168.2.182', 'No active schedule found'),
(37, 'A6:1E:98:AA', '2026-04-19 16:01:52', 'no_schedule', '192.168.2.182', 'No active schedule found'),
(38, 'A6:1E:98:AA', '2026-04-19 16:02:32', 'success', '192.168.2.182', 'Recorded: present'),
(39, 'BB:86:A1:B7', '2026-04-19 23:03:58', 'success', '192.168.1.5', 'Faculty RFID recognized'),
(40, 'CE:BA:4D:05', '2026-04-19 23:43:51', 'not_registered', '192.168.1.5', 'Card not in database'),
(41, 'CE:BA:4D:05', '2026-04-19 23:48:01', 'no_schedule', '192.168.1.5', 'No active schedule found'),
(42, 'CE:BA:4D:05', '2026-04-19 23:48:54', 'no_schedule', '192.168.1.5', 'No active schedule found'),
(43, 'CE:BA:4D:05', '2026-04-19 23:49:46', 'no_schedule', '192.168.1.5', 'No active schedule found'),
(44, '39:35:4D:05', '2026-04-19 23:55:11', 'no_schedule', '192.168.1.5', 'No active schedule found'),
(45, '32:D4:4D:05', '2026-04-19 23:55:22', 'no_schedule', '192.168.1.5', 'No active schedule found'),
(46, '32:D4:4D:05', '2026-04-19 23:55:56', 'no_schedule', '192.168.1.5', 'No active schedule found'),
(47, '39:35:4D:05', '2026-04-19 23:56:01', 'no_schedule', '192.168.1.5', 'No active schedule found'),
(48, 'CE:BA:4D:05', '2026-04-20 00:00:37', 'no_schedule', '192.168.1.5', 'No active schedule found'),
(49, 'CE:BA:4D:05', '2026-04-20 00:00:41', 'no_schedule', '192.168.1.5', 'No active schedule found'),
(50, 'CE:BA:4D:05', '2026-04-20 00:02:32', 'success', '192.168.1.5', 'Recorded: present'),
(51, 'BB:86:A1:B7', '2026-04-20 00:03:25', 'success', '192.168.1.5', 'Faculty RFID recognized'),
(52, '39:35:4D:05', '2026-04-20 00:10:00', 'no_schedule', '192.168.1.5', 'No active schedule found'),
(53, '39:35:4D:05', '2026-04-20 00:11:04', 'success', '192.168.1.5', 'Recorded: present'),
(54, '73:46:4E:05', '2026-04-20 00:19:43', 'success', '192.168.1.5', 'Recorded: present'),
(55, 'BB:86:A1:B7', '2026-04-20 00:20:17', 'success', '192.168.1.5', 'Faculty RFID recognized'),
(56, '4B:AA:B0:A9', '2026-04-20 00:22:02', 'not_registered', '192.168.1.5', 'Card not in database'),
(57, '4B:AA:B0:A9', '2026-04-20 00:22:09', 'not_registered', '192.168.1.5', 'Card not in database'),
(58, '4B:AA:B0:A9', '2026-04-20 00:23:44', 'not_registered', '192.168.1.5', 'Card not in database'),
(59, '4B:AA:B0:A9', '2026-04-20 00:24:11', 'success', '192.168.1.5', 'Faculty RFID recognized'),
(60, '39:35:4D:05', '2026-04-20 00:30:39', 'no_schedule', '192.168.1.5', 'No active schedule found'),
(61, 'A6:1E:98:AA', '2026-04-20 00:30:44', 'not_registered', '192.168.1.5', 'Card not in database'),
(62, '39:35:4D:05', '2026-04-20 00:32:08', 'no_schedule', '192.168.1.5', 'No active schedule found'),
(63, '32:D4:4D:05', '2026-04-20 00:33:30', 'success', '192.168.1.5', 'Recorded: present'),
(64, '39:35:4D:05', '2026-04-20 00:36:03', 'success', '192.168.1.5', 'Recorded: present'),
(65, 'CE:BA:4D:05', '2026-04-20 00:36:07', 'no_schedule', '192.168.1.5', 'No active schedule found'),
(66, 'BB:86:A1:B7', '2026-04-20 00:37:16', 'success', '192.168.1.5', 'Faculty RFID recognized'),
(67, '73:46:4E:05', '2026-04-20 00:37:22', 'not_registered', '192.168.1.5', 'Card not in database'),
(68, 'BB:86:A1:B7', '2026-04-20 00:49:12', 'success', '192.168.1.5', 'Faculty RFID recognized'),
(69, 'BB:86:A1:B7', '2026-04-20 00:50:36', 'success', '192.168.1.5', 'Faculty RFID recognized'),
(70, 'BB:86:A1:B7', '2026-04-20 00:52:05', 'success', '192.168.1.5', 'Faculty RFID recognized'),
(71, 'BB:86:A1:B7', '2026-04-20 00:56:29', 'success', '192.168.1.5', 'Faculty RFID recognized'),
(72, 'BB:86:A1:B7', '2026-04-20 00:58:35', 'success', '192.168.1.5', 'Faculty RFID recognized');

-- --------------------------------------------------------

--
-- Table structure for table `rooms`
--

CREATE TABLE `rooms` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `rooms`
--

INSERT INTO `rooms` (`id`, `name`, `is_active`, `created_at`) VALUES
(1, 'LAB_1', 1, '2026-04-27 01:01:26');

-- --------------------------------------------------------

--
-- Table structure for table `room_assignments`
--

CREATE TABLE `room_assignments` (
  `id` int(11) NOT NULL,
  `device_id` varchar(50) NOT NULL,
  `device_ip` varchar(45) NOT NULL,
  `room_name` varchar(50) NOT NULL,
  `building` varchar(50) DEFAULT NULL,
  `floor` varchar(20) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_seen` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `schedules`
--

CREATE TABLE `schedules` (
  `id` int(11) NOT NULL,
  `school_year_id` int(11) NOT NULL,
  `semester` enum('1st','2nd','Summer') NOT NULL DEFAULT '1st',
  `subject_id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `year_level` tinyint(4) NOT NULL,
  `section` varchar(30) NOT NULL,
  `room` varchar(30) DEFAULT NULL,
  `day_of_week` set('Mon','Tue','Wed','Thu','Fri','Sat','Sun') NOT NULL,
  `time_start` time NOT NULL,
  `time_end` time NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `attendance_open` tinyint(1) NOT NULL DEFAULT 1,
  `late_grace_minutes` int(11) NOT NULL DEFAULT 5,
  `semester_start_date` date DEFAULT NULL,
  `semester_end_date` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `schedules`
--

INSERT INTO `schedules` (`id`, `school_year_id`, `semester`, `subject_id`, `faculty_id`, `year_level`, `section`, `room`, `day_of_week`, `time_start`, `time_end`, `is_active`, `created_at`, `attendance_open`, `late_grace_minutes`, `semester_start_date`, `semester_end_date`) VALUES
(25, 1, '1st', 5, 7, 1, 'BIST A1', 'LAB_1', 'Thu', '02:00:00', '03:01:00', 1, '2026-04-27 02:00:55', 1, 5, '2026-04-27', '2026-07-09');

-- --------------------------------------------------------

--
-- Table structure for table `schedule_substitutions`
--

CREATE TABLE `schedule_substitutions` (
  `id` int(11) NOT NULL,
  `schedule_id` int(11) NOT NULL,
  `class_date` date NOT NULL,
  `original_faculty_id` int(11) NOT NULL,
  `substitute_faculty_id` int(11) NOT NULL,
  `status` enum('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  `reason` varchar(255) DEFAULT NULL,
  `requested_by` int(11) DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `approved_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `schedule_swap_requests`
--

CREATE TABLE `schedule_swap_requests` (
  `id` int(11) NOT NULL,
  `requester_id` int(11) NOT NULL,
  `schedule_id_from` int(11) NOT NULL,
  `schedule_id_to` int(11) NOT NULL,
  `swap_date` date NOT NULL,
  `reason` text NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `review_note` text DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `schedule_teachers`
--

CREATE TABLE `schedule_teachers` (
  `schedule_id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `schedule_teachers`
--

INSERT INTO `schedule_teachers` (`schedule_id`, `faculty_id`, `is_primary`, `created_at`) VALUES
(25, 7, 1, '2026-04-27 02:00:55');

-- --------------------------------------------------------

--
-- Table structure for table `school_years`
--

CREATE TABLE `school_years` (
  `id` int(11) NOT NULL,
  `year_label` varchar(20) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `school_years`
--

INSERT INTO `school_years` (`id`, `year_label`, `is_active`, `created_at`) VALUES
(1, '2025-2026', 1, '2026-04-18 20:57:36');

-- --------------------------------------------------------

--
-- Table structure for table `sections`
--

CREATE TABLE `sections` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `semester_periods`
--

CREATE TABLE `semester_periods` (
  `id` int(11) NOT NULL,
  `school_year_id` int(11) NOT NULL,
  `semester` enum('1st','2nd','Summer') NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `semester_periods`
--

INSERT INTO `semester_periods` (`id`, `school_year_id`, `semester`, `start_date`, `end_date`, `is_active`, `created_at`) VALUES
(1, 1, '1st', '2025-08-01', '2025-12-20', 1, '2026-04-18 20:58:29'),
(2, 1, '2nd', '2026-01-05', '2026-05-31', 0, '2026-04-18 20:58:29');

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `id` int(11) NOT NULL,
  `setting_key` varchar(80) NOT NULL,
  `value` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`id`, `setting_key`, `value`) VALUES
(1, 'school_name', 'ATTENDSYS'),
(2, 'school_email', 'school@email.com'),
(3, 'smtp_host', 'smtp.gmail.com'),
(4, 'smtp_port', '587'),
(5, 'smtp_username', 'ericgrande98@gmail.com'),
(6, 'smtp_password', 'juaw ttzk mrfu ogxd'),
(7, 'smtp_from_name', 'RFID Attendance'),
(8, 'api_key', 'rfid2024secretkey'),
(9, 'email_notify', '1'),
(10, 'sms_notify', '1'),
(11, 'sms_api_key', '2709|M8rkoqveVxk5RizplMmc3jAqVfKmziBLq6kCZ5Hy5f325a52'),
(12, 'sms_api_url', 'https://dashboard.philsms.com/api/v3/sms/send'),
(13, 'sms_sender', 'PhilSMS'),
(14, 'morning_late_grace_minutes', '15'),
(15, 'morning_absent_after_minutes', '45'),
(16, 'faculty_upcoming_notify_email', '1');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `student_id` varchar(30) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `middle_name` varchar(50) DEFAULT NULL,
  `year_level` tinyint(4) NOT NULL DEFAULT 1,
  `section` varchar(30) NOT NULL,
  `course` varchar(80) DEFAULT NULL,
  `student_type` enum('regular','irregular') NOT NULL DEFAULT 'regular',
  `parent_email` varchar(100) DEFAULT NULL,
  `parent_phone` varchar(20) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`id`, `user_id`, `student_id`, `first_name`, `last_name`, `middle_name`, `year_level`, `section`, `course`, `student_type`, `parent_email`, `parent_phone`, `created_at`) VALUES
(12, 21, '2026-0003', 'Aljames', 'Enobay', 'S', 1, 'BSIT B2', 'BSIT', 'regular', 'enobay_aljames@spcc.edu.ph', '09353847671', '2026-04-19 23:45:46'),
(13, 22, '2026-0002', 'Claiza', 'Carit', 'M', 1, 'BSIT A1', 'BSIT', 'regular', 'caritglaiza@gmail.com', '09353847671', '2026-04-19 23:52:47'),
(14, 24, '2026-0001', 'Christine', 'Espinosa', 'J', 1, 'BSIT A1', 'BSIT', 'regular', 'caritglaizasesres@gmail.com', '09353847671', '2026-04-19 23:54:02'),
(15, 26, '2026-0004', 'Rain', 'Bueta', 'F', 1, 'BSIT A1', 'BSIT', 'regular', 'bueta_rain@spcc.edu.ph', '09353847671', '2026-04-20 00:07:11'),
(17, 29, '2026-0007', 'Darwin', 'Bare', 'S', 1, 'BSIT A1', 'BIST', 'regular', 'danicaquirante321@gmail.com', '09353847671', '2026-04-27 01:41:30');

-- --------------------------------------------------------

--
-- Table structure for table `subjects`
--

CREATE TABLE `subjects` (
  `id` int(11) NOT NULL,
  `code` varchar(20) NOT NULL,
  `name` varchar(100) NOT NULL,
  `units` tinyint(4) NOT NULL DEFAULT 3,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `subjects`
--

INSERT INTO `subjects` (`id`, `code`, `name`, `units`, `created_at`) VALUES
(1, 'WEBPROG', 'Web Programming', 3, '2026-04-18 20:57:36'),
(2, 'DBSYS', 'Database Systems', 3, '2026-04-18 20:57:36'),
(3, 'NETFUND', 'Networking Fundamentals', 3, '2026-04-18 20:57:36'),
(4, 'PROGLAN', 'Programming Languages', 3, '2026-04-18 20:57:36'),
(5, 'CAPSTONE1', 'Capstone Project 1', 3, '2026-04-18 20:57:36'),
(6, 'MATHENG', 'Mathematics for Engineers', 3, '2026-04-18 20:57:36'),
(7, 'FIL01', 'FILIPINO', 3, '2026-04-27 01:02:37');

-- --------------------------------------------------------

--
-- Table structure for table `substitutes`
--

CREATE TABLE `substitutes` (
  `id` int(11) NOT NULL,
  `schedule_id` int(11) NOT NULL,
  `substitute_faculty_id` int(11) NOT NULL,
  `substitute_date` date NOT NULL,
  `reason` text DEFAULT NULL,
  `assigned_by` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `role` enum('admin','faculty','student') NOT NULL DEFAULT 'student',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `last_login` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `photo_path` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `email`, `phone`, `role`, `is_active`, `last_login`, `created_at`, `photo_path`) VALUES
(1, 'admin', '$2y$10$hmmH8IAa1GPeDSzjtuT4d.afehpSDgFwOEQuPAFzJ/6skW6hvaOay', 'admin@school.edu.ph', NULL, 'admin', 1, '2026-04-27 02:02:49', '2026-04-18 20:57:36', NULL),
(21, '2026-0003', '$2y$10$yvu6CQIrNq2TxBibD31rTussHu9cozqQFlIXurqSD.4az02zhFKgO', 'gdrfgdfgr@gmail.com', '09353847671', 'student', 1, NULL, '2026-04-19 23:45:46', NULL),
(22, '2026-0002', '$2y$10$dJHwVlIT.AbTb2QbnWp/rOYuNFiUk4fShaH4p7pNs4659IYsXen8e', 'Claiza@gmail.com', '09353847671', 'student', 1, '2026-04-20 21:05:57', '2026-04-19 23:52:47', NULL),
(24, '2026-0001', '$2y$10$xOsSOKVocy4yXskK0E7lXOjaz3ey473rPmpEBDQeCpctGZWieRII.', 'Claiza3434@gmail.com', '09353847671', 'student', 1, NULL, '2026-04-19 23:54:02', NULL),
(26, '2026-0004', '$2y$10$TTviyWrhVEOZ8ZDR1N3VqO..9KnBSaNr577d4LKgiwg8J0uaiJC1K', 'fyufyfytdfy@gmail.com', '09353847671', 'student', 1, NULL, '2026-04-20 00:07:11', NULL),
(29, '2026-0007', '$2y$10$tyZ/HDOkj9IUJeYf85bnKesDdTWMBQdbHoFlDdJZ9STGej84GzynW', 'bare_darwin@spcc.edu.ph', '09353847671', 'student', 1, '2026-04-27 01:42:35', '2026-04-27 01:41:30', NULL),
(31, 'EMP_001', '$2y$10$HJad7e/9DnWGdc3RoF4DguCCM4QOW7VFo6IRB7Rk3HwsVuzvSEJdm', 'garcia_harim@spcc.edu.ph', '09353847671', 'faculty', 1, NULL, '2026-04-27 01:47:53', NULL),
(32, 'EMP-002', '$2y$10$hR.PpON847XzlH4eJAq23uZ2Gv3c3H7fjp1PVV8ODPzOqZ27rfCZ2', 'bare_darwin_2@spcc.edu.ph', '09353847671', 'faculty', 1, '2026-04-27 01:50:57', '2026-04-27 01:50:34', NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `attendance_logs`
--
ALTER TABLE `attendance_logs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_daily` (`student_id`,`schedule_id`,`scan_date`),
  ADD KEY `schedule_id` (`schedule_id`),
  ADD KEY `idx_att_logs_date_status` (`scan_date`,`status`,`schedule_id`);

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_enrollment` (`student_id`,`schedule_id`),
  ADD KEY `schedule_id` (`schedule_id`);

--
-- Indexes for table `excuse_requests`
--
ALTER TABLE `excuse_requests`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_request` (`student_id`,`schedule_id`,`request_date`),
  ADD KEY `schedule_id` (`schedule_id`),
  ADD KEY `idx_excuse_status_date` (`status`,`request_date`,`student_id`);

--
-- Indexes for table `faculty`
--
ALTER TABLE `faculty`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `employee_id` (`employee_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `faculty_attendance_logs`
--
ALTER TABLE `faculty_attendance_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `faculty_id` (`faculty_id`),
  ADD KEY `schedule_id` (`schedule_id`);

--
-- Indexes for table `faculty_schedule_reminders`
--
ALTER TABLE `faculty_schedule_reminders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_reminder` (`faculty_id`,`schedule_id`,`class_date`,`reminder_bucket`),
  ADD KEY `schedule_id` (`schedule_id`);

--
-- Indexes for table `faculty_subjects`
--
ALTER TABLE `faculty_subjects`
  ADD PRIMARY KEY (`faculty_id`,`subject_id`),
  ADD KEY `subject_id` (`subject_id`);

--
-- Indexes for table `faculty_unavailability`
--
ALTER TABLE `faculty_unavailability`
  ADD PRIMARY KEY (`id`),
  ADD KEY `faculty_id` (`faculty_id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `guardian_contacts`
--
ALTER TABLE `guardian_contacts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_login_attempts` (`username`,`attempt_time`);

--
-- Indexes for table `makeup_requests`
--
ALTER TABLE `makeup_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `faculty_id` (`faculty_id`),
  ADD KEY `schedule_id` (`schedule_id`);

--
-- Indexes for table `makeup_schedules`
--
ALTER TABLE `makeup_schedules`
  ADD PRIMARY KEY (`id`),
  ADD KEY `schedule_id` (`schedule_id`),
  ADD KEY `faculty_id` (`faculty_id`);

--
-- Indexes for table `make_up_class_requests`
--
ALTER TABLE `make_up_class_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `schedule_id` (`schedule_id`),
  ADD KEY `requested_by` (`requested_by`),
  ADD KEY `approved_by` (`approved_by`);

--
-- Indexes for table `notification_logs`
--
ALTER TABLE `notification_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`);

--
-- Indexes for table `notification_queue`
--
ALTER TABLE `notification_queue`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `professor_attendance`
--
ALTER TABLE `professor_attendance`
  ADD PRIMARY KEY (`id`),
  ADD KEY `faculty_id` (`faculty_id`);

--
-- Indexes for table `remarks`
--
ALTER TABLE `remarks`
  ADD PRIMARY KEY (`id`),
  ADD KEY `student_id` (`student_id`),
  ADD KEY `schedule_id` (`schedule_id`),
  ADD KEY `faculty_id` (`faculty_id`);

--
-- Indexes for table `rfid_cards`
--
ALTER TABLE `rfid_cards`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uid` (`uid`),
  ADD KEY `student_id` (`student_id`);

--
-- Indexes for table `rfid_scan_logs`
--
ALTER TABLE `rfid_scan_logs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `rooms`
--
ALTER TABLE `rooms`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_rooms_name` (`name`);

--
-- Indexes for table `room_assignments`
--
ALTER TABLE `room_assignments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `device_id` (`device_id`);

--
-- Indexes for table `schedules`
--
ALTER TABLE `schedules`
  ADD PRIMARY KEY (`id`),
  ADD KEY `school_year_id` (`school_year_id`),
  ADD KEY `subject_id` (`subject_id`),
  ADD KEY `faculty_id` (`faculty_id`);

--
-- Indexes for table `schedule_substitutions`
--
ALTER TABLE `schedule_substitutions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_substitution` (`schedule_id`,`class_date`),
  ADD KEY `original_faculty_id` (`original_faculty_id`),
  ADD KEY `substitute_faculty_id` (`substitute_faculty_id`),
  ADD KEY `requested_by` (`requested_by`),
  ADD KEY `approved_by` (`approved_by`);

--
-- Indexes for table `schedule_swap_requests`
--
ALTER TABLE `schedule_swap_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `requester_id` (`requester_id`),
  ADD KEY `schedule_id_from` (`schedule_id_from`),
  ADD KEY `schedule_id_to` (`schedule_id_to`);

--
-- Indexes for table `schedule_teachers`
--
ALTER TABLE `schedule_teachers`
  ADD PRIMARY KEY (`schedule_id`,`faculty_id`),
  ADD KEY `faculty_id` (`faculty_id`);

--
-- Indexes for table `school_years`
--
ALTER TABLE `school_years`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `year_label` (`year_label`);

--
-- Indexes for table `sections`
--
ALTER TABLE `sections`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_sections_name` (`name`);

--
-- Indexes for table `semester_periods`
--
ALTER TABLE `semester_periods`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_semester` (`school_year_id`,`semester`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `student_id` (`student_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `subjects`
--
ALTER TABLE `subjects`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `substitutes`
--
ALTER TABLE `substitutes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_substitute` (`schedule_id`,`substitute_date`),
  ADD KEY `substitute_faculty_id` (`substitute_faculty_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `attendance_logs`
--
ALTER TABLE `attendance_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `enrollments`
--
ALTER TABLE `enrollments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=28;

--
-- AUTO_INCREMENT for table `excuse_requests`
--
ALTER TABLE `excuse_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `faculty`
--
ALTER TABLE `faculty`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `faculty_attendance_logs`
--
ALTER TABLE `faculty_attendance_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `faculty_schedule_reminders`
--
ALTER TABLE `faculty_schedule_reminders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `faculty_unavailability`
--
ALTER TABLE `faculty_unavailability`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `guardian_contacts`
--
ALTER TABLE `guardian_contacts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `makeup_requests`
--
ALTER TABLE `makeup_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `makeup_schedules`
--
ALTER TABLE `makeup_schedules`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `make_up_class_requests`
--
ALTER TABLE `make_up_class_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `notification_logs`
--
ALTER TABLE `notification_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=61;

--
-- AUTO_INCREMENT for table `notification_queue`
--
ALTER TABLE `notification_queue`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `professor_attendance`
--
ALTER TABLE `professor_attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `remarks`
--
ALTER TABLE `remarks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rfid_cards`
--
ALTER TABLE `rfid_cards`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=31;

--
-- AUTO_INCREMENT for table `rfid_scan_logs`
--
ALTER TABLE `rfid_scan_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=73;

--
-- AUTO_INCREMENT for table `rooms`
--
ALTER TABLE `rooms`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `room_assignments`
--
ALTER TABLE `room_assignments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `schedules`
--
ALTER TABLE `schedules`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `schedule_substitutions`
--
ALTER TABLE `schedule_substitutions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `schedule_swap_requests`
--
ALTER TABLE `schedule_swap_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `school_years`
--
ALTER TABLE `school_years`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `sections`
--
ALTER TABLE `sections`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `semester_periods`
--
ALTER TABLE `semester_periods`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `settings`
--
ALTER TABLE `settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `subjects`
--
ALTER TABLE `subjects`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `substitutes`
--
ALTER TABLE `substitutes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=33;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `attendance_logs`
--
ALTER TABLE `attendance_logs`
  ADD CONSTRAINT `attendance_logs_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  ADD CONSTRAINT `attendance_logs_ibfk_2` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`);

--
-- Constraints for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD CONSTRAINT `enrollments_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `enrollments_ibfk_2` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `excuse_requests`
--
ALTER TABLE `excuse_requests`
  ADD CONSTRAINT `excuse_requests_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `excuse_requests_ibfk_2` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `faculty`
--
ALTER TABLE `faculty`
  ADD CONSTRAINT `faculty_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `faculty_attendance_logs`
--
ALTER TABLE `faculty_attendance_logs`
  ADD CONSTRAINT `faculty_attendance_logs_ibfk_1` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `faculty_attendance_logs_ibfk_2` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `faculty_schedule_reminders`
--
ALTER TABLE `faculty_schedule_reminders`
  ADD CONSTRAINT `faculty_schedule_reminders_ibfk_1` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `faculty_schedule_reminders_ibfk_2` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `faculty_subjects`
--
ALTER TABLE `faculty_subjects`
  ADD CONSTRAINT `faculty_subjects_ibfk_1` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `faculty_subjects_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `faculty_unavailability`
--
ALTER TABLE `faculty_unavailability`
  ADD CONSTRAINT `faculty_unavailability_ibfk_1` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `faculty_unavailability_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `guardian_contacts`
--
ALTER TABLE `guardian_contacts`
  ADD CONSTRAINT `guardian_contacts_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `makeup_requests`
--
ALTER TABLE `makeup_requests`
  ADD CONSTRAINT `makeup_requests_ibfk_1` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `makeup_requests_ibfk_2` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `makeup_schedules`
--
ALTER TABLE `makeup_schedules`
  ADD CONSTRAINT `makeup_schedules_ibfk_1` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `makeup_schedules_ibfk_2` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `make_up_class_requests`
--
ALTER TABLE `make_up_class_requests`
  ADD CONSTRAINT `make_up_class_requests_ibfk_1` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `make_up_class_requests_ibfk_2` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `make_up_class_requests_ibfk_3` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `notification_logs`
--
ALTER TABLE `notification_logs`
  ADD CONSTRAINT `notification_logs_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`);

--
-- Constraints for table `professor_attendance`
--
ALTER TABLE `professor_attendance`
  ADD CONSTRAINT `professor_attendance_ibfk_1` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `remarks`
--
ALTER TABLE `remarks`
  ADD CONSTRAINT `remarks_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  ADD CONSTRAINT `remarks_ibfk_2` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`),
  ADD CONSTRAINT `remarks_ibfk_3` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`id`);

--
-- Constraints for table `rfid_cards`
--
ALTER TABLE `rfid_cards`
  ADD CONSTRAINT `rfid_cards_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `schedules`
--
ALTER TABLE `schedules`
  ADD CONSTRAINT `schedules_ibfk_1` FOREIGN KEY (`school_year_id`) REFERENCES `school_years` (`id`),
  ADD CONSTRAINT `schedules_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`),
  ADD CONSTRAINT `schedules_ibfk_3` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`id`);

--
-- Constraints for table `schedule_substitutions`
--
ALTER TABLE `schedule_substitutions`
  ADD CONSTRAINT `schedule_substitutions_ibfk_1` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `schedule_substitutions_ibfk_2` FOREIGN KEY (`original_faculty_id`) REFERENCES `faculty` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `schedule_substitutions_ibfk_3` FOREIGN KEY (`substitute_faculty_id`) REFERENCES `faculty` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `schedule_substitutions_ibfk_4` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `schedule_substitutions_ibfk_5` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `schedule_swap_requests`
--
ALTER TABLE `schedule_swap_requests`
  ADD CONSTRAINT `schedule_swap_requests_ibfk_1` FOREIGN KEY (`requester_id`) REFERENCES `faculty` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `schedule_swap_requests_ibfk_2` FOREIGN KEY (`schedule_id_from`) REFERENCES `schedules` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `schedule_swap_requests_ibfk_3` FOREIGN KEY (`schedule_id_to`) REFERENCES `schedules` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `schedule_teachers`
--
ALTER TABLE `schedule_teachers`
  ADD CONSTRAINT `schedule_teachers_ibfk_1` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `schedule_teachers_ibfk_2` FOREIGN KEY (`faculty_id`) REFERENCES `faculty` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `semester_periods`
--
ALTER TABLE `semester_periods`
  ADD CONSTRAINT `semester_periods_ibfk_1` FOREIGN KEY (`school_year_id`) REFERENCES `school_years` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `students`
--
ALTER TABLE `students`
  ADD CONSTRAINT `students_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `substitutes`
--
ALTER TABLE `substitutes`
  ADD CONSTRAINT `substitutes_ibfk_1` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `substitutes_ibfk_2` FOREIGN KEY (`substitute_faculty_id`) REFERENCES `faculty` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
