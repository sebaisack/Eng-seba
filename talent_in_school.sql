-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 26, 2026 at 03:32 PM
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
-- Database: `talent_in_school`
--

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

CREATE TABLE `announcements` (
  `id` int(11) NOT NULL COMMENT 'Internal auto-increment ID',
  `title` varchar(255) NOT NULL COMMENT 'Announcement title (5-255 chars)',
  `description` text DEFAULT NULL COMMENT 'Brief overview of the event (optional, max ~1000 chars)',
  `talent_category` enum('Music','Dance','Theater/Drama','Visual Arts','Literary Arts','Sports','Culinary Arts','Technology','Academic') NOT NULL COMMENT 'Category of talent/competition',
  `venue` varchar(255) NOT NULL COMMENT 'Event location (max 255 chars)',
  `requirements` text DEFAULT NULL COMMENT 'Additional notes/requirements for participants (optional, max ~500 chars)',
  `start_datetime` datetime NOT NULL COMMENT 'Event start: YYYY-MM-DD HH:MM:SS',
  `end_datetime` datetime NOT NULL COMMENT 'Event end: YYYY-MM-DD HH:MM:SS',
  `status` enum('upcoming','ongoing','past') NOT NULL DEFAULT 'upcoming' COMMENT 'Event lifecycle status',
  `region` varchar(100) NOT NULL COMMENT 'Administrative region (e.g., Dar es Salaam)',
  `district` varchar(100) NOT NULL COMMENT 'District within region (e.g., Ilala)',
  `created_by` varchar(150) NOT NULL COMMENT 'Name of District Manager who created this',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Record creation time',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last modification time'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `clubs`
--

CREATE TABLE `clubs` (
  `id` int(11) NOT NULL COMMENT 'Internal auto-increment ID',
  `school_id` varchar(50) NOT NULL COMMENT 'References schools.school_id',
  `club_name` varchar(100) NOT NULL COMMENT 'Club name from approved whitelist (max 100 chars)',
  `focus_area` varchar(150) NOT NULL COMMENT 'Primary focus/activity area (e.g., Singing, Football)',
  `activities` text DEFAULT NULL COMMENT 'Detailed description of club activities (max 500 chars)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Club registration time',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last modification time'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `clubs`
--

INSERT INTO `clubs` (`id`, `school_id`, `club_name`, `focus_area`, `activities`, `created_at`, `updated_at`) VALUES
(1, 'SCH-0001', 'Rumanyika Club', 'samples', 'samples', '2026-05-17 12:11:56', '2026-05-24 18:26:37'),
(2, 'SCH-0001', 'Mikumi club', 'playing', 'singing and playing', '2026-05-17 12:13:20', '2026-05-24 18:26:29'),
(3, 'SCH-0001', 'Serengeti  Club', 'playing football,netball,basket ball', 'playing football,netball,basket ball', '2026-05-17 14:33:53', '2026-05-24 18:27:35'),
(4, 'SCH-0003', 'Rumanyika Club', 'football', 'asdfghjk', '2026-05-17 17:07:10', '2026-05-17 17:07:10'),
(5, 'SCH-0003', 'Serengeti  Club', 'football', 'sd', '2026-05-17 17:07:30', '2026-05-17 17:07:30'),
(6, 'SCH-0004', 'Rumanyika Club', 'singing', 'fdg', '2026-05-20 13:02:07', '2026-05-20 13:02:07'),
(7, 'SCH-0004', 'Ibanda Club', 'singing', 'fdg', '2026-05-20 13:03:02', '2026-05-20 13:03:02'),
(8, 'SCH-0004', 'Serengeti  Club', 'singing', 'ddyi', '2026-05-20 13:03:32', '2026-05-20 13:03:32'),
(9, 'SCH-0002', 'Rumanyika Club', 'fghjkl', 'dfghj', '2026-05-24 11:18:27', '2026-05-24 11:18:27');

-- --------------------------------------------------------

--
-- Table structure for table `district_managers`
--

CREATE TABLE `district_managers` (
  `id` int(11) NOT NULL,
  `district_manager_id` varchar(20) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `surname` varchar(100) NOT NULL,
  `gender` enum('Male','Female','Other') NOT NULL,
  `email` varchar(255) NOT NULL,
  `username` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `region` varchar(100) NOT NULL,
  `district` varchar(100) NOT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `district_managers`
--

INSERT INTO `district_managers` (`id`, `district_manager_id`, `first_name`, `middle_name`, `surname`, `gender`, `email`, `username`, `password`, `region`, `district`, `profile_image`, `created_at`) VALUES
(10, 'DM-00001', 'penina', 'julias', 'pelina', 'Female', 'pelina5@gmail.com', 'dm_pelina', '$2y$10$6mFmkviFoEE2GNrq8mjz4.6ZBreMqXfJWIYO8pPsWfIVb1D8MNSuK', 'Dar es Salaam', 'Ubungo', 'dm_1779798646_bf6941a3.jpg', '2026-05-24 18:23:04');

-- --------------------------------------------------------

--
-- Table structure for table `district_result`
--

CREATE TABLE `district_result` (
  `result_id` int(11) NOT NULL COMMENT 'Internal auto-increment ID for district-level result records',
  `student_id` int(11) NOT NULL COMMENT 'References students.id (the student being assessed)',
  `talent_name` varchar(100) NOT NULL COMMENT 'Normalized talent name (e.g., "soccer", "choir singing")',
  `total_score` decimal(5,2) DEFAULT NULL COMMENT 'Marks entered by Sport Teacher (0.00 - 100.00)',
  `grade` varchar(3) DEFAULT NULL COMMENT 'Letter grade: A+, A, B+, B, C, D, E, F',
  `grade_point` decimal(3,1) DEFAULT NULL COMMENT 'Numeric grade point: 1.0, 1.5, 2.0, ... 4.5',
  `status` enum('Pending','Not Pending') DEFAULT 'Not Pending' COMMENT 'Pending (≥50%) / Not Pending (<50%)',
  `remarks` varchar(255) DEFAULT NULL COMMENT 'Teacher-entered remarks (max 255 chars)',
  `uploaded_by` varchar(100) NOT NULL COMMENT 'Sport Teacher ID/name who uploaded this result',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'First time result was recorded',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last modification time',
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'When result was uploaded to district view',
  `id` int(11) DEFAULT NULL,
  `club_id` int(11) DEFAULT NULL,
  `competition_number` tinyint(3) UNSIGNED NOT NULL COMMENT '1-4',
  `competition_year` year(4) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `head_teachers`
--

CREATE TABLE `head_teachers` (
  `id` int(11) NOT NULL,
  `teacher_id` varchar(20) NOT NULL COMMENT 'Auto-generated: HT-0001, HT-0002, etc.',
  `username` varchar(100) NOT NULL COMMENT 'Auto-generated login: ht_johndoe',
  `full_name` varchar(150) NOT NULL COMMENT 'Full name as entered during registration',
  `email` varchar(255) NOT NULL COMMENT 'Official email address',
  `phone` varchar(15) NOT NULL COMMENT '10-digit phone number (validated)',
  `profile_image` varchar(255) DEFAULT NULL COMMENT 'Filename of uploaded photo',
  `school_id` varchar(50) NOT NULL COMMENT 'References schools.school_id',
  `school_name` varchar(255) NOT NULL COMMENT 'Denormalized school name for quick display',
  `password` varchar(255) NOT NULL COMMENT 'Hashed password (PASSWORD_DEFAULT/bcrypt)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `results`
--

CREATE TABLE `results` (
  `result_id` int(11) NOT NULL COMMENT 'Internal auto-increment ID for result records',
  `student_id` int(11) NOT NULL COMMENT 'References students.id (the student being assessed)',
  `talent_name` varchar(100) NOT NULL COMMENT 'Normalized talent name (lowercase, trimmed) - e.g., "soccer", "choir singing"',
  `total_score` decimal(5,2) DEFAULT NULL COMMENT 'Marks entered by teacher (0.00 - 100.00)',
  `grade` varchar(3) DEFAULT NULL COMMENT 'Letter grade: A+, A, B+, B, C, D, E, F',
  `grade_point` decimal(3,1) DEFAULT NULL COMMENT 'Numeric grade point: 1.0, 1.5, 2.0, ... 4.5',
  `status` varchar(20) DEFAULT 'Not Set' COMMENT 'Pending / Not Pending / Not Set (based on marks >= 50)',
  `remarks` varchar(255) DEFAULT NULL COMMENT 'Teacher-entered remarks (max 255 chars)',
  `auto_remarks` varchar(255) DEFAULT NULL COMMENT 'System-generated remarks based on score (Excellent, Good, etc.)',
  `uploaded_by` varchar(100) NOT NULL COMMENT 'Sport Teacher ID/name who uploaded this result',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'First time result was recorded',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last time result was modified',
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT '✅ THE MISSING COLUMN - Used in your SELECT query',
  `club_id` int(11) DEFAULT NULL,
  `competition_number` tinyint(3) UNSIGNED NOT NULL COMMENT '1-4',
  `competition_year` year(4) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `schools`
--

CREATE TABLE `schools` (
  `id` int(11) NOT NULL,
  `school_id` varchar(20) NOT NULL,
  `school_name` varchar(255) NOT NULL,
  `address` varchar(255) NOT NULL,
  `region` varchar(100) NOT NULL,
  `district` varchar(100) NOT NULL,
  `ward` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `schools`
--

INSERT INTO `schools` (`id`, `school_id`, `school_name`, `address`, `region`, `district`, `ward`, `phone`, `created_at`) VALUES
(17, 'SCH-0001', 'sahara secondary school', 'mikocheni', 'Dar es Salaam', 'Ubungo', 'Ubungo', '0752122502', '2026-05-24 18:20:32');

-- --------------------------------------------------------

--
-- Table structure for table `sport_teachers`
--

CREATE TABLE `sport_teachers` (
  `id` int(11) NOT NULL COMMENT 'Internal auto-increment ID for ordering/queries',
  `teacher_id` varchar(20) NOT NULL COMMENT 'Auto-generated: SPT-0001, SPT-0002, etc.',
  `username` varchar(100) NOT NULL COMMENT 'Auto-generated login: spt_johndoe, spt_johndoe1, etc.',
  `full_name` varchar(150) NOT NULL COMMENT 'Full name of sport teacher',
  `gender` enum('Male','Female') NOT NULL COMMENT 'Gender selection',
  `phone` varchar(15) NOT NULL COMMENT '10-digit phone number (validated: /^[0-9]{10}$/)',
  `email` varchar(255) NOT NULL COMMENT 'Official email address (must be unique)',
  `profile_image` varchar(255) DEFAULT NULL COMMENT 'Filename of uploaded profile photo',
  `school_id` varchar(50) NOT NULL COMMENT 'References schools.school_id',
  `school_name` varchar(255) NOT NULL COMMENT 'Denormalized school name for quick display',
  `region` varchar(100) NOT NULL COMMENT 'Administrative region',
  `district` varchar(100) NOT NULL COMMENT 'District within region',
  `ward` varchar(100) NOT NULL COMMENT 'Ward within district',
  `password` varchar(255) NOT NULL COMMENT 'Hashed password using PASSWORD_DEFAULT (bcrypt)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Record creation time',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last update time'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `sport_teachers`
--

INSERT INTO `sport_teachers` (`id`, `teacher_id`, `username`, `full_name`, `gender`, `phone`, `email`, `profile_image`, `school_id`, `school_name`, `region`, `district`, `ward`, `password`, `created_at`, `updated_at`) VALUES
(16, 'SPT-0001', 'spt_pelina', 'pelina', 'Male', '0752122502', 'pelina3@gmail.com', NULL, 'SCH-0001', 'sahara secondary school', 'Dar es Salaam', 'Ubungo', 'Ubungo', '$2y$10$f1F.YaZVUamoRYbYDOXI7uE67CEYFevtjc3RovqHZVJPwbfj64nvK', '2026-05-24 18:21:14', '2026-05-26 12:11:30');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `id` int(11) NOT NULL COMMENT 'Internal auto-increment ID',
  `username` varchar(50) NOT NULL COMMENT 'Auto-generated login: johndoe, johndoe1, etc. (max 30 chars + counter)',
  `password` varchar(255) NOT NULL COMMENT 'Hashed password using PASSWORD_DEFAULT (bcrypt)',
  `student_name` varchar(100) NOT NULL COMMENT 'Full name of student (max 100 chars)',
  `age` tinyint(3) UNSIGNED DEFAULT NULL COMMENT 'Age in years (validated: 4-25, nullable)',
  `standard` varchar(50) NOT NULL COMMENT 'Class/Grade level (e.g., Form 2, Standard 5)',
  `email` varchar(120) NOT NULL COMMENT 'Student email address (must be unique across system)',
  `phone` varchar(15) DEFAULT NULL COMMENT '10-digit phone number (optional, validated: /^[0-9]{10}$/)',
  `school_id` varchar(50) NOT NULL COMMENT 'References schools.school_id',
  `club` varchar(100) NOT NULL COMMENT 'Club name from registered clubs (references clubs.club_name)',
  `talent` varchar(100) NOT NULL COMMENT 'Selected talent from categorized list (Music, Dance, Sports, etc.)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Registration time',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last modification time',
  `club_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `super_admins`
--

CREATE TABLE `super_admins` (
  `id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `username` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `gender` enum('Male','Female') DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `super_admins`
--

INSERT INTO `super_admins` (`id`, `name`, `username`, `email`, `phone`, `gender`, `password`, `created_at`, `updated_at`) VALUES
(1, 'Super Administrator', 'admin', 'admin@gmail.com', NULL, NULL, '$2y$10$BlHzlRIyp1ayYe8XcGBDnOS7u1UomZy7kKIdhsHJ6zvDrft98vypi', '2026-05-17 11:14:50', '2026-05-17 19:14:10');

-- --------------------------------------------------------

--
-- Table structure for table `wards_managers`
--

CREATE TABLE `wards_managers` (
  `id` int(11) NOT NULL COMMENT 'Internal auto-increment ID',
  `ward_manager_id` varchar(20) NOT NULL COMMENT 'Auto-generated: WM-00001, WM-00002, etc.',
  `username` varchar(100) NOT NULL COMMENT 'Auto-generated login: wm_surname, wm_surname1, etc.',
  `first_name` varchar(100) NOT NULL COMMENT 'First name of ward manager',
  `middle_name` varchar(100) DEFAULT NULL COMMENT 'Middle name (optional)',
  `surname` varchar(100) NOT NULL COMMENT 'Surname/last name',
  `gender` enum('Male','Female','Other') NOT NULL COMMENT 'Gender selection',
  `email` varchar(255) NOT NULL COMMENT 'Official email address (must be unique)',
  `password` varchar(255) NOT NULL COMMENT 'Hashed password using PASSWORD_DEFAULT (bcrypt)',
  `profile_image` varchar(255) DEFAULT NULL COMMENT 'Filename of uploaded profile photo',
  `region` varchar(100) NOT NULL COMMENT 'Administrative region (e.g., Dar es Salaam)',
  `district` varchar(100) NOT NULL COMMENT 'District within region (e.g., Ilala)',
  `ward` varchar(100) NOT NULL COMMENT 'Ward within district (e.g., Buguruni)',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Record creation time',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT 'Last update time'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `wards_managers`
--

INSERT INTO `wards_managers` (`id`, `ward_manager_id`, `username`, `first_name`, `middle_name`, `surname`, `gender`, `email`, `password`, `profile_image`, `region`, `district`, `ward`, `created_at`, `updated_at`) VALUES
(5, 'WM-00001', 'wm_halima', 'mwanaidi', 'haliam', 'halima', 'Female', 'mwanaidi@gmail.com', '$2y$10$Bts.ldrYjNFfh0jCMgSaN.EhR1lTTfr0faXQvJMLF5qddCr6gvTay', NULL, 'Dar es Salaam', 'Ubungo', 'Ubungo', '2026-05-24 18:24:15', '2026-05-26 11:58:22');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `clubs`
--
ALTER TABLE `clubs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `district_managers`
--
ALTER TABLE `district_managers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `district_manager_id` (`district_manager_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `username` (`username`),
  ADD KEY `idx_email` (`email`),
  ADD KEY `idx_region_district` (`region`,`district`),
  ADD KEY `idx_search` (`first_name`,`surname`,`district_manager_id`);

--
-- Indexes for table `district_result`
--
ALTER TABLE `district_result`
  ADD PRIMARY KEY (`result_id`),
  ADD UNIQUE KEY `unique_student_talent_competition` (`student_id`,`talent_name`,`competition_number`,`competition_year`);

--
-- Indexes for table `head_teachers`
--
ALTER TABLE `head_teachers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `teacher_id` (`teacher_id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `results`
--
ALTER TABLE `results`
  ADD PRIMARY KEY (`result_id`),
  ADD UNIQUE KEY `unique_student_talent_competition` (`student_id`,`talent_name`,`competition_number`,`competition_year`);

--
-- Indexes for table `schools`
--
ALTER TABLE `schools`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `school_id` (`school_id`),
  ADD UNIQUE KEY `school_name` (`school_name`);

--
-- Indexes for table `sport_teachers`
--
ALTER TABLE `sport_teachers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `teacher_id` (`teacher_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `super_admins`
--
ALTER TABLE `super_admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `wards_managers`
--
ALTER TABLE `wards_managers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `ward_manager_id` (`ward_manager_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `announcements`
--
ALTER TABLE `announcements`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Internal auto-increment ID', AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `clubs`
--
ALTER TABLE `clubs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Internal auto-increment ID', AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `district_managers`
--
ALTER TABLE `district_managers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `district_result`
--
ALTER TABLE `district_result`
  MODIFY `result_id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Internal auto-increment ID for district-level result records', AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `head_teachers`
--
ALTER TABLE `head_teachers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `results`
--
ALTER TABLE `results`
  MODIFY `result_id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Internal auto-increment ID for result records', AUTO_INCREMENT=35;

--
-- AUTO_INCREMENT for table `schools`
--
ALTER TABLE `schools`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `sport_teachers`
--
ALTER TABLE `sport_teachers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Internal auto-increment ID for ordering/queries', AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Internal auto-increment ID', AUTO_INCREMENT=28;

--
-- AUTO_INCREMENT for table `super_admins`
--
ALTER TABLE `super_admins`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `wards_managers`
--
ALTER TABLE `wards_managers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'Internal auto-increment ID', AUTO_INCREMENT=6;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `results`
--
ALTER TABLE `results`
  ADD CONSTRAINT `fk_results_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
