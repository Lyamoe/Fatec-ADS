SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "-03:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

CREATE DATABASE IF NOT EXISTS `if0_43255295_gelogest` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `if0_43255295_gelogest`;

-- --------------------------------------------------------
-- 1. Table structure `companies`
-- --------------------------------------------------------
CREATE TABLE `companies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_name` varchar(128) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `company_name` (`company_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- 2. Table structure `containers`
-- --------------------------------------------------------
CREATE TABLE `containers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_id` int(11) NOT NULL,
  `container_name` varchar(128) NOT NULL,
  `container_code` varchar(10) DEFAULT NULL,
  `tare_weight_grams` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `company_id` (`company_id`,`container_code`),
  CONSTRAINT `containers_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- 3. Table structure `flavors`
-- --------------------------------------------------------
CREATE TABLE `flavors` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_id` int(11) NOT NULL,
  `flavor_name` varchar(128) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `company_id` (`company_id`),
  CONSTRAINT `flavors_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- 4. Table structure `users_login`
-- --------------------------------------------------------
CREATE TABLE `users_login` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_id` int(11) NOT NULL,
  `user_name` varchar(255) NOT NULL,
  `user_password` varchar(255) NOT NULL,
  `user_email` varchar(255) NOT NULL,
  `user_type` enum('admin','owner','user') NOT NULL DEFAULT 'user',
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_name` (`user_name`),
  UNIQUE KEY `user_email` (`user_email`),
  KEY `company_id` (`company_id`),
  CONSTRAINT `users_login_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- 5. Table structure `stock_items`
-- --------------------------------------------------------
CREATE TABLE `stock_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_id` int(11) NOT NULL,
  `flavor_id` int(11) NOT NULL,
  `container_id` int(11) NOT NULL,
  `arrival_date` date NOT NULL,
  `best_before_date` date NOT NULL,
  `status` enum('in_stock','display','finished','discarded') NOT NULL DEFAULT 'in_stock',
  `current_gross_weight_grams` int(11) NOT NULL,
  `current_net_weight_grams` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `company_id` (`company_id`),
  KEY `flavor_id` (`flavor_id`),
  KEY `container_id` (`container_id`),
  CONSTRAINT `stock_items_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `stock_items_ibfk_2` FOREIGN KEY (`flavor_id`) REFERENCES `flavors` (`id`) ON DELETE CASCADE,
  CONSTRAINT `stock_items_ibfk_3` FOREIGN KEY (`container_id`) REFERENCES `containers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- 6. Table structure `daily_stock_logs`
-- --------------------------------------------------------
CREATE TABLE `daily_stock_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `stock_item_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `log_date` date NOT NULL,
  `previous_status` enum('in_stock','display','finished','discarded') DEFAULT NULL,
  `new_status` enum('in_stock','display','finished','discarded') NOT NULL,
  `gross_weight_grams` int(11) NOT NULL,
  `net_weight_grams` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `stock_item_id` (`stock_item_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `daily_stock_logs_ibfk_1` FOREIGN KEY (`stock_item_id`) REFERENCES `stock_items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `daily_stock_logs_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users_login` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- DATA SEEDS
-- --------------------------------------------------------

INSERT INTO `companies` (`company_name`) VALUES
('Test_Company'),
('Miatto Gelateria');

INSERT INTO `containers` (`company_id`, `container_name`, `container_code`, `tare_weight_grams`) VALUES
(2, 'Grande Rasa', 'g-r', 277),
(2, 'Grande Funda', 'g-f', 341),
(2, 'Pequena Rasa', 'p-r', 379),
(2, 'Pequena Funda', 'p-f', 372),
(2, 'Mini Quadrada', 'm-q', 204);

INSERT INTO `flavors` (`company_id`, `flavor_name`) VALUES
(2, '3 Leites'),
(2, 'Abacaxi c/ cocada'),
(2, 'Amarena'),
(2, 'Belga'),
(2, 'Cheesecake'),
(2, 'Chiclete'),
(2, 'Chocobianco'),
(2, 'Chocoblack'),
(2, 'Chocomiatto'),
(2, 'Doce de Leite'),
(2, 'Flor de leite'),
(2, 'Iogurte c/ maracujá'),
(2, 'Kinder'),
(2, 'Manga maracujá'),
(2, 'Menta'),
(2, 'Morango'),
(2, 'Mousse Maracuja'),
(2, 'Ninho com brigadeiro'),
(2, 'Palha italiana'),
(2, 'Pé de moleque'),
(2, 'Pistache'),
(2, 'Rafaello'),
(2, 'Reeses'),
(2, 'Torta de limão');

INSERT INTO `users_login` (`company_id`, `user_name`, `user_password`, `user_email`, `user_type`) VALUES
(1, 'TestAdmin', '$2a$12$hOYl4/jxixQp0ArbL5Rr5uyjui5E7k.xQ2KXQVSCsTxyQurDIB0Fq', 'a@a.a', 'admin'),
(1, 'TestUser', '$2a$12$hOYl4/jxixQp0ArbL5Rr5uyjui5E7k.xQ2KXQVSCsTxyQurDIB0Fq', 'b@b.b', 'user'),
(2, 'Juliana Molina', '$2a$12$hOYl4/jxixQp0ArbL5Rr5uyjui5E7k.xQ2KXQVSCsTxyQurDIB0Fq', 'c@c.c', 'admin'),
(2, 'Karine Peres', '$2a$12$hOYl4/jxixQp0ArbL5Rr5uyjui5E7k.xQ2KXQVSCsTxyQurDIB0Fq', 'd@d.d', 'user');

-- =========================================================================
-- 1. STOCK_ITEMS SEED (34 items: 10 display, 14 in_stock, 6 finished, 4 discarded)
-- =========================================================================
INSERT INTO `stock_items` (
    `company_id`, `flavor_id`, `container_id`, `arrival_date`, `best_before_date`,
    `status`, `current_gross_weight_grams`, `current_net_weight_grams`
) VALUES
-- 10 items currently ON DISPLAY ('display')
(2,  1, 1, '2026-11-18', '2026-12-18', 'display',  2177, 1900), --  1: 3 Leites
(2, 21, 2, '2026-11-20', '2026-12-20', 'display',  2541, 2200), --  2: Pistache
(2, 16, 4, '2026-11-22', '2026-12-22', 'display',  1822, 1450), --  3: Morango
(2,  4, 1, '2026-11-19', '2026-12-19', 'display',  2377, 2100), --  4: Belga
(2, 10, 2, '2026-11-21', '2026-12-21', 'display',  2741, 2400), --  5: Doce de Leite
(2, 18, 3, '2026-11-23', '2026-12-23', 'display',  1979, 1600), --  6: Ninho com brigadeiro
(2, 13, 4, '2026-11-24', '2026-12-24', 'display',  1722, 1350), --  7: Kinder
(2, 22, 5, '2026-11-25', '2026-12-25', 'display',  1204, 1000), --  8: Rafaello
(2, 24, 3, '2026-11-26', '2026-12-26', 'display',  1679, 1300), --  9: Torta de limão
(2, 17, 4, '2026-11-27', '2026-12-27', 'display',  1572, 1200), -- 10: Mousse Maracuja

-- 14 items currently IN STOCK ('in_stock')
(2,  1, 2, '2026-11-28', '2026-12-28', 'in_stock', 4541, 4200), -- 11: 3 Leites
(2, 21, 1, '2026-11-29', '2026-12-29', 'in_stock', 4077, 3800), -- 12: Pistache
(2, 16, 2, '2026-11-27', '2026-12-27', 'in_stock', 3841, 3500), -- 13: Morango
(2,  4, 2, '2026-11-26', '2026-12-26', 'in_stock', 4341, 4000), -- 14: Belga
(2, 10, 1, '2026-11-28', '2026-12-28', 'in_stock', 4177, 3900), -- 15: Doce de Leite
(2, 18, 2, '2026-11-29', '2026-12-29', 'in_stock', 3641, 3300), -- 16: Ninho com brigadeiro
(2, 13, 1, '2026-11-30', '2026-12-30', 'in_stock', 3277, 3000), -- 17: Kinder
(2, 22, 2, '2026-11-25', '2026-12-25', 'in_stock', 2941, 2600), -- 18: Rafaello
(2, 24, 2, '2026-11-24', '2026-12-24', 'in_stock', 3141, 2800), -- 19: Torta de limão
(2, 17, 1, '2026-11-23', '2026-12-23', 'in_stock', 2777, 2500), -- 20: Mousse Maracuja
(2,  2, 3, '2026-11-22', '2026-12-22', 'in_stock', 2579, 2200), -- 21: Abacaxi c/ cocada
(2,  7, 4, '2026-11-21', '2026-12-21', 'in_stock', 2472, 2100), -- 22: Chocobianco
(2, 19, 5, '2026-11-20', '2026-12-20', 'in_stock', 2104, 1900), -- 23: Palha italiana
(2, 15, 3, '2026-11-19', '2026-12-19', 'in_stock', 2279, 1900), -- 24: Menta

-- 6 items FINISHED ('finished')
(2,  3, 4, '2026-09-20', '2026-10-20', 'finished',  372, 0),    -- 25: Amarena
(2,  5, 3, '2026-09-25', '2026-10-25', 'finished',  379, 0),    -- 26: Cheesecake
(2,  6, 5, '2026-10-01', '2026-10-31', 'finished',  204, 0),    -- 27: Chiclete
(2,  8, 1, '2026-10-05', '2026-11-04', 'finished',  277, 0),    -- 28: Chocoblack
(2,  9, 2, '2026-10-10', '2026-11-09', 'finished',  341, 0),    -- 29: Chocomiatto
(2, 11, 4, '2026-10-15', '2026-11-14', 'finished',  372, 0),    -- 30: Flor de leite

-- 4 items DISCARDED ('discarded')
(2, 12, 3, '2026-09-15', '2026-10-15', 'discarded', 379, 0),    -- 31: Iogurte c/ maracujá
(2, 14, 4, '2026-09-18', '2026-10-18', 'discarded', 372, 0),    -- 32: Manga maracujá
(2, 20, 5, '2026-09-22', '2026-10-22', 'discarded', 204, 0),    -- 33: Pé de moleque
(2, 23, 1, '2026-09-28', '2026-10-28', 'discarded', 277, 0);    -- 34: Reeses

-- =========================================================================
-- 2. DAILY_STOCK_LOGS SEED (Historical + Last 2 Months + Dec 1 & Dec 2, 2026)
-- =========================================================================

-- Earlier batches (items 25..34) showing depletion to finished / discarded
INSERT INTO `daily_stock_logs` (`stock_item_id`, `user_id`, `log_date`, `previous_status`, `new_status`, `gross_weight_grams`, `net_weight_grams`, `created_at`) VALUES
(25, 2, '2026-09-20', NULL,       'in_stock',  4372, 4000, '2026-09-20 09:00:00'),
(25, 2, '2026-09-25', 'in_stock', 'display',   3172, 2800, '2026-09-25 08:30:00'),
(25, 2, '2026-10-02', 'display',  'display',   1672, 1300, '2026-10-02 18:00:00'),
(25, 2, '2026-10-08', 'display',  'finished',   372,    0, '2026-10-08 19:15:00'),

(26, 2, '2026-09-25', NULL,       'in_stock',  4379, 4000, '2026-09-25 09:10:00'),
(26, 2, '2026-10-01', 'in_stock', 'display',   2879, 2500, '2026-10-01 08:40:00'),
(26, 2, '2026-10-10', 'display',  'finished',   379,    0, '2026-10-10 18:45:00'),

(27, 2, '2026-10-01', NULL,       'in_stock',  2704, 2500, '2026-10-01 10:00:00'),
(27, 2, '2026-10-06', 'in_stock', 'display',   1704, 1500, '2026-10-06 09:00:00'),
(27, 2, '2026-10-14', 'display',  'finished',   204,    0, '2026-10-14 19:00:00'),

(28, 2, '2026-10-05', NULL,       'in_stock',  4777, 4500, '2026-10-05 08:15:00'),
(28, 2, '2026-10-12', 'in_stock', 'display',   2877, 2600, '2026-10-12 08:20:00'),
(28, 2, '2026-10-20', 'display',  'finished',   277,    0, '2026-10-20 18:30:00'),

(29, 2, '2026-10-10', NULL,       'in_stock',  4341, 4000, '2026-10-10 11:00:00'),
(29, 2, '2026-10-18', 'in_stock', 'display',   2541, 2200, '2026-10-18 09:00:00'),
(29, 2, '2026-10-27', 'display',  'finished',   341,    0, '2026-10-27 18:20:00'),

(30, 2, '2026-10-15', NULL,       'in_stock',  3872, 3500, '2026-10-15 10:15:00'),
(30, 2, '2026-10-22', 'in_stock', 'display',   2172, 1800, '2026-10-22 08:45:00'),
(30, 2, '2026-11-01', 'display',  'finished',   372,    0, '2026-11-01 19:10:00'),

(31, 2, '2026-09-15', NULL,       'in_stock',  3379, 3000, '2026-09-15 09:00:00'),
(31, 2, '2026-09-22', 'in_stock', 'display',   1879, 1500, '2026-09-22 09:00:00'),
(31, 2, '2026-10-16', 'display',  'discarded',  379,    0, '2026-10-16 17:00:00'),

(32, 2, '2026-09-18', NULL,       'in_stock',  3872, 3500, '2026-09-18 09:30:00'),
(32, 2, '2026-09-26', 'in_stock', 'display',   2072, 1700, '2026-09-26 09:00:00'),
(32, 2, '2026-10-19', 'display',  'discarded',  372,    0, '2026-10-19 17:30:00'),

(33, 2, '2026-09-22', NULL,       'in_stock',  2704, 2500, '2026-09-22 10:00:00'),
(33, 2, '2026-09-29', 'in_stock', 'display',   1404, 1200, '2026-09-29 09:00:00'),
(33, 2, '2026-10-23', 'display',  'discarded',  204,    0, '2026-10-23 18:00:00'),

(34, 2, '2026-09-28', NULL,       'in_stock',  4277, 4000, '2026-09-28 08:50:00'),
(34, 2, '2026-10-05', 'in_stock', 'display',   2477, 2200, '2026-10-05 09:00:00'),
(34, 2, '2026-10-29', 'display',  'discarded',  277,    0, '2026-10-29 18:10:00');

-- Active DISPLAY items (1..10) with multi-day history, Nov week/month sales, Dec 1 & Dec 2 logs
INSERT INTO `daily_stock_logs` (`stock_item_id`, `user_id`, `log_date`, `previous_status`, `new_status`, `gross_weight_grams`, `net_weight_grams`, `created_at`) VALUES
-- Item 1: 3 Leites (display, tare 277 -> current net 1900g)
( 1, 2, '2026-11-18', NULL,       'in_stock',  4777, 4500, '2026-11-18 09:00:00'),
( 1, 2, '2026-11-20', 'in_stock', 'display',   4277, 4000, '2026-11-20 08:30:00'),
( 1, 2, '2026-11-23', 'display',  'display',   3677, 3400, '2026-11-23 19:00:00'),
( 1, 2, '2026-11-26', 'display',  'display',   3177, 2900, '2026-11-26 19:00:00'),
( 1, 2, '2026-11-29', 'display',  'display',   2777, 2500, '2026-11-29 19:00:00'),
( 1, 2, '2026-12-01', 'display',  'display',   2477, 2200, '2026-12-01 19:30:00'),
( 1, 2, '2026-12-02', 'display',  'display',   2177, 1900, '2026-12-02 15:00:00'),

-- Item 2: Pistache (display, tare 341 -> current net 2200g)
( 2, 2, '2026-11-20', NULL,       'in_stock',  5341, 5000, '2026-11-20 09:15:00'),
( 2, 2, '2026-11-22', 'in_stock', 'display',   4741, 4400, '2026-11-22 08:30:00'),
( 2, 2, '2026-11-25', 'display',  'display',   4041, 3700, '2026-11-25 19:00:00'),
( 2, 2, '2026-11-28', 'display',  'display',   3441, 3100, '2026-11-28 19:00:00'),
( 2, 2, '2026-12-01', 'display',  'display',   2941, 2600, '2026-12-01 19:30:00'),
( 2, 2, '2026-12-02', 'display',  'display',   2541, 2200, '2026-12-02 15:10:00'),

-- Item 3: Morango (display, tare 372 -> current net 1450g)
( 3, 2, '2026-11-22', NULL,       'in_stock',  4372, 4000, '2026-11-22 10:00:00'),
( 3, 2, '2026-11-24', 'in_stock', 'display',   3772, 3400, '2026-11-24 08:30:00'),
( 3, 2, '2026-11-27', 'display',  'display',   3072, 2700, '2026-11-27 19:00:00'),
( 3, 2, '2026-11-30', 'display',  'display',   2472, 2100, '2026-11-30 19:00:00'),
( 3, 2, '2026-12-01', 'display',  'display',   2122, 1750, '2026-12-01 19:30:00'),
( 3, 2, '2026-12-02', 'display',  'display',   1822, 1450, '2026-12-02 15:15:00'),

-- Item 4: Belga (display, tare 277 -> current net 2100g)
( 4, 2, '2026-11-19', NULL,       'in_stock',  4777, 4500, '2026-11-19 09:00:00'),
( 4, 2, '2026-11-21', 'in_stock', 'display',   4177, 3900, '2026-11-21 08:30:00'),
( 4, 2, '2026-11-25', 'display',  'display',   3477, 3200, '2026-11-25 19:00:00'),
( 4, 2, '2026-11-29', 'display',  'display',   2877, 2600, '2026-11-29 19:00:00'),
( 4, 2, '2026-12-01', 'display',  'display',   2527, 2250, '2026-12-01 19:30:00'),
( 4, 2, '2026-12-02', 'display',  'display',   2377, 2100, '2026-12-02 15:20:00'),

-- Item 5: Doce de Leite (display, tare 341 -> current net 2400g)
( 5, 2, '2026-11-21', NULL,       'in_stock',  5341, 5000, '2026-11-21 09:30:00'),
( 5, 2, '2026-11-23', 'in_stock', 'display',   4641, 4300, '2026-11-23 08:30:00'),
( 5, 2, '2026-11-27', 'display',  'display',   3841, 3500, '2026-11-27 19:00:00'),
( 5, 2, '2026-11-30', 'display',  'display',   3241, 2900, '2026-11-30 19:00:00'),
( 5, 2, '2026-12-01', 'display',  'display',   2991, 2650, '2026-12-01 19:30:00'),
( 5, 2, '2026-12-02', 'display',  'display',   2741, 2400, '2026-12-02 15:25:00'),

-- Item 6: Ninho com brigadeiro (display, tare 379 -> current net 1600g)
( 6, 2, '2026-11-23', NULL,       'in_stock',  4379, 4000, '2026-11-23 10:00:00'),
( 6, 2, '2026-11-25', 'in_stock', 'display',   3679, 3300, '2026-11-25 08:30:00'),
( 6, 2, '2026-11-28', 'display',  'display',   2979, 2600, '2026-11-28 19:00:00'),
( 6, 2, '2026-12-01', 'display',  'display',   2379, 2000, '2026-12-01 19:30:00'),
( 6, 2, '2026-12-02', 'display',  'display',   1979, 1600, '2026-12-02 15:30:00'),

-- Item 7: Kinder (display, tare 372 -> current net 1350g)
( 7, 2, '2026-11-24', NULL,       'in_stock',  3872, 3500, '2026-11-24 09:00:00'),
( 7, 2, '2026-11-26', 'in_stock', 'display',   3172, 2800, '2026-11-26 08:30:00'),
( 7, 2, '2026-11-29', 'display',  'display',   2572, 2200, '2026-11-29 19:00:00'),
( 7, 2, '2026-12-01', 'display',  'display',   2072, 1700, '2026-12-01 19:30:00'),
( 7, 2, '2026-12-02', 'display',  'display',   1722, 1350, '2026-12-02 15:35:00'),

-- Item 8: Rafaello (display, tare 204 -> current net 1000g)
( 8, 2, '2026-11-25', NULL,       'in_stock',  2704, 2500, '2026-11-25 09:20:00'),
( 8, 2, '2026-11-27', 'in_stock', 'display',   2204, 2000, '2026-11-27 08:30:00'),
( 8, 2, '2026-11-30', 'display',  'display',   1704, 1500, '2026-11-30 19:00:00'),
( 8, 2, '2026-12-01', 'display',  'display',   1454, 1250, '2026-12-01 19:30:00'),
( 8, 2, '2026-12-02', 'display',  'display',   1204, 1000, '2026-12-02 15:40:00'),

-- Item 9: Torta de limão (display, tare 379 -> current net 1300g)
( 9, 2, '2026-11-26', NULL,       'in_stock',  3379, 3000, '2026-11-26 09:40:00'),
( 9, 2, '2026-11-28', 'in_stock', 'display',   2779, 2400, '2026-11-28 08:30:00'),
( 9, 2, '2026-12-01', 'display',  'display',   2179, 1800, '2026-12-01 19:30:00'),
( 9, 2, '2026-12-02', 'display',  'display',   1679, 1300, '2026-12-02 15:45:00'),

-- Item 10: Mousse Maracuja (display, tare 372 -> current net 1200g)
(10, 2, '2026-11-27', NULL,       'in_stock',  3372, 3000, '2026-11-27 10:00:00'),
(10, 2, '2026-11-29', 'in_stock', 'display',   2772, 2400, '2026-11-29 08:30:00'),
(10, 2, '2026-12-01', 'display',  'display',   2172, 1800, '2026-12-01 19:30:00'),
(10, 2, '2026-12-02', 'display',  'display',   1572, 1200, '2026-12-02 15:50:00'),

-- Active IN_STOCK items (11..24) initial & recent movement logs
(11, 2, '2026-11-28', NULL,       'in_stock',  4841, 4500, '2026-11-28 11:00:00'),
(11, 2, '2026-12-01', 'in_stock', 'in_stock',  4541, 4200, '2026-12-01 18:00:00'),
(12, 2, '2026-11-29', NULL,       'in_stock',  4277, 4000, '2026-11-29 11:00:00'),
(12, 2, '2026-12-01', 'in_stock', 'in_stock',  4077, 3800, '2026-12-01 18:00:00'),
(13, 2, '2026-11-27', NULL,       'in_stock',  4341, 4000, '2026-11-27 11:00:00'),
(13, 2, '2026-12-01', 'in_stock', 'in_stock',  3841, 3500, '2026-12-01 18:00:00'),
(14, 2, '2026-11-26', NULL,       'in_stock',  4841, 4500, '2026-11-26 11:00:00'),
(14, 2, '2026-12-01', 'in_stock', 'in_stock',  4341, 4000, '2026-12-01 18:00:00'),
(15, 2, '2026-11-28', NULL,       'in_stock',  4477, 4200, '2026-11-28 11:15:00'),
(15, 2, '2026-12-01', 'in_stock', 'in_stock',  4177, 3900, '2026-12-01 18:00:00'),
(16, 2, '2026-11-29', NULL,       'in_stock',  3841, 3500, '2026-11-29 11:15:00'),
(16, 2, '2026-12-01', 'in_stock', 'in_stock',  3641, 3300, '2026-12-01 18:00:00'),
(17, 2, '2026-11-30', NULL,       'in_stock',  3477, 3200, '2026-11-30 11:15:00'),
(17, 2, '2026-12-01', 'in_stock', 'in_stock',  3277, 3000, '2026-12-01 18:00:00'),
(18, 2, '2026-11-25', NULL,       'in_stock',  3341, 3000, '2026-11-25 11:15:00'),
(18, 2, '2026-12-01', 'in_stock', 'in_stock',  2941, 2600, '2026-12-01 18:00:00'),
(19, 2, '2026-11-24', NULL,       'in_stock',  3541, 3200, '2026-11-24 11:15:00'),
(19, 2, '2026-12-01', 'in_stock', 'in_stock',  3141, 2800, '2026-12-01 18:00:00'),
(20, 2, '2026-11-23', NULL,       'in_stock',  3277, 3000, '2026-11-23 11:15:00'),
(20, 2, '2026-12-01', 'in_stock', 'in_stock',  2777, 2500, '2026-12-01 18:00:00'),
(21, 2, '2026-11-22', NULL,       'in_stock',  2879, 2500, '2026-11-22 11:15:00'),
(21, 2, '2026-12-01', 'in_stock', 'in_stock',  2579, 2200, '2026-12-01 18:00:00'),
(22, 2, '2026-11-21', NULL,       'in_stock',  2772, 2400, '2026-11-21 11:15:00'),
(22, 2, '2026-12-01', 'in_stock', 'in_stock',  2472, 2100, '2026-12-01 18:00:00'),
(23, 2, '2026-11-20', NULL,       'in_stock',  2404, 2200, '2026-11-20 11:15:00'),
(23, 2, '2026-12-01', 'in_stock', 'in_stock',  2104, 1900, '2026-12-01 18:00:00'),
(24, 2, '2026-11-19', NULL,       'in_stock',  2579, 2200, '2026-11-19 11:15:00'),
(24, 2, '2026-12-01', 'in_stock', 'in_stock',  2279, 1900, '2026-12-01 18:00:00');

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;