-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 03, 2026 at 02:30 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.1.25

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `adatbazis`
--

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(100) NOT NULL,
  `display_name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `display_name`, `email`, `password`, `role`) VALUES
(1, 'Admin', 'Admin', 'admin@admin.com', '$2y$10$.gst3LBUfumPIEvnFvie1.8xdMR5h1Cf2suRMUW6kZPEeLcpJbr3G', 'teacher'),
(2, 'Diak', 'Diak', 'diak@diak.com', '$2y$10$l2L50bLrPbenxV4MZHZ5ZOauTCxBUhPzEqyl9XPgt21QwMIAFNQde', 'student'),
(3, 'Tami7234', 'Szekeres Tamara', 'szekerestamara@magantanar.hu', '$2y$10$ufFeWej39wn/tmW//cCdhuTBhvB1c18DcEz4WS12lGuD6KIUUODEi', 'student'),
(4, 'hilda52', 'Kiss Hilda', 'kisshilda@magantanar.hu', '$2y$10$PHovdpl5bgQM7KNDSzG.nebZhOw9wtMXB45ICw0nGKGTIFRQwiLN.', 'teacher'),
(5, 'Temes63', 'Temervári Kata', 'temesvarikatalin@magantanar.hu', '$2y$10$27GVyzYgypMO.UUvK99yrO1LLiuv2glA3wCxnkC/kUIEsyeCeRfda', 'student');

--
-- Indexes for dumped tables
--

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
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
