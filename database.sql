-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- مضيف: localhost:3306
-- وقت الجيل: 29 سبتمبر 2025 الساعة 08:07
-- إصدار الخادم: 11.4.8-MariaDB-cll-lve-log
-- نسخة PHP: 8.3.25

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- قاعدة بيانات: `shmooped_adaramodat`
--

-- --------------------------------------------------------

--
-- بنية الجدول `dismissed_alerts`
--

CREATE TABLE `dismissed_alerts` (
  `id` int(11) NOT NULL,
  `alert_type` varchar(50) NOT NULL,
  `alert_id` int(11) NOT NULL,
  `dismissed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=MyISAM DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- إرجاع أو استيراد بيانات الجدول `dismissed_alerts`
--

INSERT INTO `dismissed_alerts` (`id`, `alert_type`, `alert_id`, `dismissed_at`) VALUES
(1, 'damaged', 41, '2025-09-11 15:04:25'),
(2, 'damaged', 42, '2025-09-11 15:04:27'),
(3, 'damaged', 33, '2025-09-11 15:04:31'),
(4, 'damaged', 2, '2025-09-11 15:04:34'),
(5, 'late_return', 42, '2025-09-11 15:04:37'),
(6, 'damaged', 29, '2025-09-11 15:04:39'),
(7, 'damaged', 27, '2025-09-11 15:04:40'),
(8, 'damaged', 28, '2025-09-11 15:04:43'),
(9, 'damaged', 12, '2025-09-11 15:04:46'),
(10, 'late_return', 43, '2025-09-11 15:15:12'),
(11, 'late_return', 44, '2025-09-11 15:49:08'),
(12, 'damaged', 44, '2025-09-11 15:49:11'),
(13, 'late_return', 45, '2025-09-14 18:04:07'),
(14, 'damaged', 45, '2025-09-14 18:04:11'),
(15, 'late_return', 46, '2025-09-14 19:17:43'),
(16, 'delayed', 54, '2025-09-21 10:18:36'),
(17, 'late_return', 52, '2025-09-21 10:18:55'),
(18, 'late_return', 51, '2025-09-21 10:18:55'),
(19, 'late_return', 50, '2025-09-21 10:18:56'),
(20, 'late_return', 53, '2025-09-21 10:19:04'),
(21, 'delayed', 60, '2025-09-22 07:48:13'),
(22, 'late_return', 84, '2025-09-23 16:10:22'),
(23, 'late_return', 83, '2025-09-23 16:10:28'),
(24, 'late_return', 82, '2025-09-23 16:10:29'),
(25, 'late_return', 81, '2025-09-23 16:10:29'),
(26, 'late_return', 79, '2025-09-23 16:10:30'),
(27, 'late_return', 80, '2025-09-23 16:10:30'),
(28, 'late_return', 78, '2025-09-23 16:10:31'),
(29, 'late_return', 71, '2025-09-23 16:10:32'),
(30, 'late_return', 73, '2025-09-23 16:10:34'),
(31, 'late_return', 70, '2025-09-23 16:10:35'),
(32, 'damaged', 71, '2025-09-23 16:18:41'),
(33, 'late_return', 76, '2025-09-23 16:18:51'),
(34, 'late_return', 77, '2025-09-23 16:18:51'),
(35, 'late_return', 75, '2025-09-23 16:18:52'),
(36, 'late_return', 72, '2025-09-23 16:18:52'),
(37, 'late_return', 69, '2025-09-23 16:18:55'),
(38, 'late_return', 74, '2025-09-23 16:18:55'),
(39, 'damaged', 84, '2025-09-23 16:18:56'),
(40, 'late_return', 85, '2025-09-24 11:41:31'),
(41, 'late_return', 86, '2025-09-24 11:56:20'),
(42, 'delete_equipment', 15, '2025-09-24 11:56:23'),
(43, 'delete_order', 9, '2025-09-24 11:56:30'),
(44, 'delete_order', 11, '2025-09-24 11:56:30'),
(45, 'delete_order', 13, '2025-09-24 11:56:27'),
(46, 'delete_order', 14, '2025-09-24 11:56:28'),
(47, 'delete_order', 15, '2025-09-24 11:56:28'),
(48, 'delete_order', 16, '2025-09-24 11:56:29'),
(49, 'delete_order', 12, '2025-09-24 11:56:29'),
(50, 'delete_order', 10, '2025-09-24 11:56:33'),
(51, 'late_return', 87, '2025-09-24 12:02:35'),
(52, 'damaged', 90, '2025-09-28 14:40:01'),
(53, 'damaged', 95, '2025-09-28 14:40:02'),
(54, 'delayed', 96, '2025-09-29 11:34:45'),
(55, 'delayed', 98, '2025-09-29 11:58:34'),
(56, 'delayed', 91, '2025-09-29 11:58:35'),
(57, 'delayed', 92, '2025-09-29 11:58:35'),
(58, 'late_return', 99, '2025-09-29 11:58:36'),
(59, 'late_return', 94, '2025-09-29 11:58:40'),
(60, 'late_return', 95, '2025-09-29 11:58:38'),
(61, 'damaged', 94, '2025-09-29 11:58:38'),
(62, 'edit_order', 20, '2025-09-29 11:58:39'),
(63, 'delete_order', 17, '2025-09-29 11:58:39'),
(64, 'late_return', 102, '2025-09-29 11:58:40'),
(65, 'late_return', 101, '2025-09-29 11:58:42'),
(66, 'delayed', 97, '2025-09-29 11:58:42'),
(67, 'late_return', 100, '2025-09-29 11:58:43'),
(68, 'late_return', 93, '2025-09-29 11:58:43');

-- --------------------------------------------------------

--
-- بنية الجدول `equipment`
--

CREATE TABLE `equipment` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `type` enum('كاميرا','عدسة','إضاءة','صوت','إكسسوار') NOT NULL,
  `brand` varchar(255) DEFAULT NULL,
  `serial_number` varchar(255) DEFAULT NULL,
  `status` enum('متوفرة','معارة','تحت الصيانة','تالفة') DEFAULT 'متوفرة',
  `notes` text DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `qr_code` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- بنية الجدول `equipment_delete_requests`
--

CREATE TABLE `equipment_delete_requests` (
  `id` int(11) NOT NULL,
  `equipment_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `request_status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `created_at` datetime DEFAULT current_timestamp(),
  `processed_at` datetime DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- بنية الجدول `equipment_edit_requests`
--

CREATE TABLE `equipment_edit_requests` (
  `id` int(11) NOT NULL,
  `equipment_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `type` varchar(100) NOT NULL,
  `brand` varchar(255) DEFAULT NULL,
  `serial_number` varchar(255) NOT NULL,
  `status` varchar(50) NOT NULL DEFAULT 'متوفرة',
  `notes` text DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `request_type` enum('add','edit') NOT NULL,
  `request_status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `created_at` datetime DEFAULT current_timestamp(),
  `processed_at` datetime DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- بنية الجدول `equipment_history`
--

CREATE TABLE `equipment_history` (
  `id` int(11) NOT NULL,
  `equipment_id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `photographer_id` int(11) DEFAULT NULL,
  `check_out_date` datetime DEFAULT NULL,
  `check_in_date` datetime DEFAULT NULL,
  `status` enum('سليم','ناقص','تالف') DEFAULT 'سليم',
  `notes` text DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `delivery_photo` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- بنية الجدول `orders`
--

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `order_number` varchar(255) DEFAULT NULL,
  `client_name` varchar(255) DEFAULT NULL,
  `start_date` datetime DEFAULT NULL,
  `end_date` datetime DEFAULT NULL,
  `responsible_id` int(11) DEFAULT NULL,
  `photographer_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- بنية الجدول `order_delete_requests`
--

CREATE TABLE `order_delete_requests` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `request_status` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `processed_at` datetime DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- بنية الجدول `order_edit_requests`
--

CREATE TABLE `order_edit_requests` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `order_number` varchar(255) NOT NULL,
  `client_name` varchar(255) NOT NULL,
  `start_date` datetime NOT NULL,
  `end_date` datetime NOT NULL,
  `photographer_id` int(11) NOT NULL,
  `request_status` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `processed_at` datetime DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- بنية الجدول `order_equipment`
--

CREATE TABLE `order_equipment` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `equipment_id` int(11) NOT NULL,
  `check_out_status` enum('سليم','ناقص','تالف') DEFAULT 'سليم',
  `image_return` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- بنية الجدول `photographers`
--

CREATE TABLE `photographers` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `specialization` enum('تصوير الأفراح','تصوير المناسبات','تصوير المنتجات','تصوير الطبيعة','متعدد التخصصات') DEFAULT 'متعدد التخصصات',
  `experience_years` int(11) DEFAULT 0,
  `notes` text DEFAULT NULL,
  `status` enum('نشط','غير نشط') DEFAULT 'نشط',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- بنية الجدول `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','warehouse') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- إرجاع أو استيراد بيانات الجدول `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password`, `role`, `created_at`) VALUES
(1, 'Admin', 'admin@example.com', '$2y$10$Hlyc/b6YMHPJRqoTcvUVmuRPWV1hCkcoSboXBzMoT6mABy.VkrCsi', 'admin', '2025-09-08 15:24:52'),
(11, 'مسؤول مخزن', 'warehouse@example.com', '$2y$10$WanaemUjvqfm2gX0PHHx1.n0WPwquAfAqkTheWX2x5Usq0U/lYhRe', 'warehouse', '2025-09-10 18:26:51');

--
-- Indexes for dumped tables
--

--
-- فهارس للجدول `dismissed_alerts`
--
ALTER TABLE `dismissed_alerts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_alert` (`alert_type`,`alert_id`);

--
-- فهارس للجدول `equipment`
--
ALTER TABLE `equipment`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `serial_number` (`serial_number`);

--
-- فهارس للجدول `equipment_delete_requests`
--
ALTER TABLE `equipment_delete_requests`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_pending_delete` (`equipment_id`,`request_status`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `admin_id` (`admin_id`);

--
-- فهارس للجدول `equipment_edit_requests`
--
ALTER TABLE `equipment_edit_requests`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_pending_request` (`equipment_id`,`request_status`),
  ADD KEY `admin_id` (`admin_id`);

--
-- فهارس للجدول `equipment_history`
--
ALTER TABLE `equipment_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `equipment_id` (`equipment_id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `fk_equipment_history_photographer` (`photographer_id`);

--
-- فهارس للجدول `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `order_number` (`order_number`),
  ADD KEY `responsible_id` (`responsible_id`),
  ADD KEY `photographer_id` (`photographer_id`);

--
-- فهارس للجدول `order_delete_requests`
--
ALTER TABLE `order_delete_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `admin_id` (`admin_id`);

--
-- فهارس للجدول `order_edit_requests`
--
ALTER TABLE `order_edit_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `photographer_id` (`photographer_id`),
  ADD KEY `admin_id` (`admin_id`);

--
-- فهارس للجدول `order_equipment`
--
ALTER TABLE `order_equipment`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `equipment_id` (`equipment_id`);

--
-- فهارس للجدول `photographers`
--
ALTER TABLE `photographers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- فهارس للجدول `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `dismissed_alerts`
--
ALTER TABLE `dismissed_alerts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=69;

--
-- AUTO_INCREMENT for table `equipment`
--
ALTER TABLE `equipment`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=36;

--
-- AUTO_INCREMENT for table `equipment_delete_requests`
--
ALTER TABLE `equipment_delete_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `equipment_edit_requests`
--
ALTER TABLE `equipment_edit_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `equipment_history`
--
ALTER TABLE `equipment_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=103;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=60;

--
-- AUTO_INCREMENT for table `order_delete_requests`
--
ALTER TABLE `order_delete_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `order_edit_requests`
--
ALTER TABLE `order_edit_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT for table `order_equipment`
--
ALTER TABLE `order_equipment`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=92;

--
-- AUTO_INCREMENT for table `photographers`
--
ALTER TABLE `photographers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- القيود المفروضة على الجداول الملقاة
--

--
-- قيود الجداول `equipment_edit_requests`
--
ALTER TABLE `equipment_edit_requests`
  ADD CONSTRAINT `equipment_edit_requests_ibfk_1` FOREIGN KEY (`equipment_id`) REFERENCES `equipment` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `equipment_edit_requests_ibfk_2` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- قيود الجداول `equipment_history`
--
ALTER TABLE `equipment_history`
  ADD CONSTRAINT `equipment_history_ibfk_1` FOREIGN KEY (`equipment_id`) REFERENCES `equipment` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `equipment_history_ibfk_2` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `equipment_history_ibfk_3` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_equipment_history_photographer` FOREIGN KEY (`photographer_id`) REFERENCES `photographers` (`id`) ON DELETE SET NULL;

--
-- قيود الجداول `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`photographer_id`) REFERENCES `photographers` (`id`) ON DELETE SET NULL;

--
-- قيود الجداول `order_equipment`
--
ALTER TABLE `order_equipment`
  ADD CONSTRAINT `order_equipment_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `order_equipment_ibfk_2` FOREIGN KEY (`equipment_id`) REFERENCES `equipment` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
