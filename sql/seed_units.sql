-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 01, 2026 at 08:32 AM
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
-- Database: `glamping_db`
--

--
-- Dumping data for table `units`
--

INSERT INTO `units` (`id`, `name`, `category`, `description`, `capacity`, `total_units`, `price_per_night`, `image_url`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'Dome Premium', 'dome', 'Dome dengan kasur king, AC, dan kamar mandi dalam.', 2, 5, 850000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(2, 'Dome Deluxe', 'dome', 'Dome luas dengan sofa santai dan pemanas ruangan.', 2, 4, 950000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(3, 'Dome Family', 'dome', 'Dome besar dengan dua tempat tidur untuk keluarga kecil.', 4, 3, 1100000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(4, 'Dome Garden', 'dome', 'Dome dengan teras menghadap taman bunga.', 2, 5, 800000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(5, 'Dome Sunrise', 'dome', 'Dome dengan jendela besar untuk menikmati matahari terbit.', 2, 4, 900000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(6, 'Dome Lake View', 'dome', 'Dome dengan pemandangan danau dan area duduk di teras.', 2, 3, 1050000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(7, 'Dome Starlight', 'dome', 'Dome dengan atap transparan untuk melihat bintang.', 2, 4, 1000000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(8, 'Dome Couple', 'dome', 'Dome romantis dengan lampu hangat dan bathtub kecil.', 2, 4, 875000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(9, 'Cabin Kayu', 'cabin', 'Cabin hangat dengan teras dan pemanas.', 4, 3, 1200000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(10, 'Cabin Pinus', 'cabin', 'Cabin di antara pohon pinus dengan perapian kecil.', 4, 3, 1250000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(11, 'Cabin Family', 'cabin', 'Cabin dua kamar tidur dengan ruang keluarga.', 6, 2, 1500000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(12, 'Cabin Cozy', 'cabin', 'Cabin mungil yang nyaman untuk pasangan.', 2, 4, 1000000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(13, 'Cabin Hill', 'cabin', 'Cabin di punggung bukit dengan pemandangan lembah.', 4, 3, 1350000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(14, 'Cabin Riverside', 'cabin', 'Cabin dekat aliran sungai dengan suara air yang menenangkan.', 4, 2, 1400000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(15, 'Cabin Forest', 'cabin', 'Cabin dikelilingi hutan dengan area barbekyu.', 4, 3, 1300000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(16, 'Cabin Studio', 'cabin', 'Cabin studio minimalis dengan dapur kecil.', 2, 5, 950000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(17, 'Cabin Grand', 'cabin', 'Cabin terbesar dengan tiga kamar tidur dan ruang makan.', 8, 1, 1800000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(18, 'Treehouse Classic', 'treehouse', 'Rumah pohon dengan pemandangan hutan.', 2, 2, 1500000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(19, 'Treehouse Skyline', 'treehouse', 'Rumah pohon tinggi dengan balkon menghadap cakrawala.', 2, 2, 1750000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(20, 'Treehouse Family', 'treehouse', 'Rumah pohon luas dengan dua area tidur.', 4, 2, 1900000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(21, 'Treehouse Canopy', 'treehouse', 'Rumah pohon di antara kanopi dengan jembatan gantung.', 2, 3, 1600000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(22, 'Treehouse Moon', 'treehouse', 'Rumah pohon dengan jendela bulat dan lampu temaram.', 2, 2, 1650000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(23, 'Treehouse Valley', 'treehouse', 'Rumah pohon dengan pemandangan lembah dan sofa gantung.', 3, 2, 1700000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(24, 'Treehouse Pine', 'treehouse', 'Rumah pohon di antara pinus dengan aroma kayu yang segar.', 2, 3, 1550000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29'),
(25, 'Treehouse Royal', 'treehouse', 'Rumah pohon premium dengan kamar mandi kayu dan ruang santai.', 4, 1, 2200000.00, '', 1, '2026-12-01 06:37:29', '2026-12-01 06:37:29');
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
