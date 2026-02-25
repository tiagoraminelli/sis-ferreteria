-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1
-- Tiempo de generación: 25-02-2026 a las 20:25:31
-- Versión del servidor: 10.4.32-MariaDB
-- Versión de PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `ferreteria_db`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `pedidos`
--

CREATE TABLE `pedidos` (
  `id` int(11) NOT NULL,
  `nombre` varchar(150) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `codigo` varchar(100) DEFAULT NULL,
  `cantidad` int(11) NOT NULL DEFAULT 1,
  `categoria_id` int(11) DEFAULT NULL,
  `proveedor` varchar(150) DEFAULT NULL,
  `estado` enum('pendiente','comprado') DEFAULT 'pendiente',
  `visible` tinyint(1) DEFAULT 1,
  `observaciones` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `pedidos`
--

INSERT INTO `pedidos` (`id`, `nombre`, `descripcion`, `codigo`, `cantidad`, `categoria_id`, `proveedor`, `estado`, `visible`, `observaciones`, `created_at`, `updated_at`) VALUES
(1, 'Martillo carpintero', 'Mango de fibra, 500g', 'PED-001', 10, 1, 'Distribuidora Centro', 'pendiente', 1, 'Reposición de stock', '2026-02-25 14:19:01', NULL),
(2, 'Taladro inalámbrico 18V', 'Incluye 2 baterías', 'PED-002', 3, 2, 'Bosch Mayorista', 'pendiente', 1, NULL, '2026-02-25 14:19:01', NULL),
(3, 'Cable taller 2x4', 'Rollo de 100 metros', 'PED-003', 5, 3, 'Electro Norte', 'comprado', 1, 'Urgente', '2026-02-25 14:19:01', NULL),
(4, 'Grifería monocomando', 'Para cocina, acero inoxidable', 'PED-004', 4, 4, 'Sanitarios Sur', 'pendiente', 1, NULL, '2026-02-25 14:19:01', NULL),
(5, 'Pintura látex blanco 20L', 'Interior premium', 'PED-005', 6, 5, 'Pinturería ColorMix', 'comprado', 1, NULL, '2026-02-25 14:19:01', NULL),
(6, 'Discos de corte 115mm', 'Para amoladora', 'PED-006', 50, 13, 'Abrasivos del Litoral', 'pendiente', 1, 'Alta rotación', '2026-02-25 14:19:01', NULL),
(7, 'Reflector LED 50W', 'Luz fría exterior', 'PED-007', 8, 14, 'Iluminar SRL', 'pendiente', 1, NULL, '2026-02-25 14:19:01', NULL),
(9, 'Escalera aluminio 6 escalones', 'Reforzada', 'PED-009', 3, NULL, 'Proveedor Varios', 'pendiente', 1, 'Categoría futura', '2026-02-25 14:19:01', '2026-02-25 15:54:59'),
(10, 'Kit energía solar básico', 'Panel + controlador + batería', 'PED-010', 1, NULL, 'Energía Verde SA', 'comprado', 1, 'Producto nuevo línea sustentable', '2026-02-25 14:19:01', '2026-02-25 14:44:46'),
(11, 'ACOPLE RÁPIDO', 'ACA VA UNA DESCIPCION', 'PGDF2', 1, 11, 'AULAR SA', 'comprado', 1, 'HOLAAAA', '2026-02-25 14:38:52', '2026-02-25 14:52:26'),
(14, 'algo de ayer', 'Muchas cosas malas', 'a1239', 1, 11, 'Proveedor Varios', 'pendiente', 1, NULL, '2026-02-25 15:55:13', '2026-02-25 19:22:15');

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `pedidos`
--
ALTER TABLE `pedidos`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `pedidos`
--
ALTER TABLE `pedidos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
