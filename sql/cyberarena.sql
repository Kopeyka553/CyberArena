-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Хост: localhost
-- Время создания: Дек 01 2026 г., 13:42
-- Версия сервера: 13.1.2-MariaDB
-- Версия PHP: 8.5.13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- База данных: `cyberarena`
--

CREATE DATABASE IF NOT EXISTS `cyberarena` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `cyberarena`;

-- --------------------------------------------------------

--
-- Структура таблицы `bookings`
--

CREATE TABLE `bookings` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `zone_id` int(11) NOT NULL,
  `pc_number` int(11) NOT NULL,
  `booking_date` date NOT NULL,
  `start_time` time NOT NULL,
  `hours` int(11) NOT NULL,
  `total_price` decimal(10,2) NOT NULL,
  `status` enum('active','completed','canceled') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `bookings`
--

INSERT INTO `bookings` (`id`, `user_id`, `zone_id`, `pc_number`, `booking_date`, `start_time`, `hours`, `total_price`, `status`, `created_at`) VALUES
(1, 2, 2, 1, '2026-11-26', '16:00:00', 2, 360.00, 'completed', '2026-11-26 15:46:33'),
(2, 2, 2, 17, '2026-11-29', '18:00:00', 5, 900.00, 'canceled', '2026-11-29 17:32:33'),
(3, 2, 1, 3, '2026-12-02', '10:00:00', 1, 120.00, 'completed', '2026-12-01 13:04:50'),
(4, 2, 1, 3, '2026-12-02', '18:00:00', 1, 120.00, 'completed', '2026-12-01 13:05:01');

-- --------------------------------------------------------

--
-- Структура таблицы `enrollments`
--

CREATE TABLE `enrollments` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `tournament_id` varchar(50) NOT NULL,
  `tournament_title` varchar(150) NOT NULL,
  `team_name` varchar(100) NOT NULL,
  `contact` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `enrollments`
--

INSERT INTO `enrollments` (`id`, `user_id`, `tournament_id`, `tournament_title`, `team_name`, `contact`, `created_at`) VALUES
(1, 2, '1', 'CyberArena Winter Cup (CS2)', 'Kopeyka', '79998887766', '2026-12-01 13:01:55');

-- --------------------------------------------------------

--
-- Структура таблицы `news`
--

CREATE TABLE `news` (
  `id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `content` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `news`
--

INSERT INTO `news` (`id`, `title`, `content`, `created_at`) VALUES
(1, 'Клуб открыт', 'Идите играйте', '2026-11-26 16:34:51');

-- --------------------------------------------------------

--
-- Структура таблицы `orders`
--

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `pc_number` varchar(20) NOT NULL,
  `comment` text NOT NULL,
  `total_price` decimal(10,2) NOT NULL,
  `status` enum('new','completed') NOT NULL DEFAULT 'new',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `orders`
--

INSERT INTO `orders` (`id`, `user_id`, `pc_number`, `comment`, `total_price`, `status`, `created_at`) VALUES
(1, 2, '15', '', 16340.00, 'new', '2026-11-26 16:08:32'),
(2, 2, '20', 'Неси быстрее', 14880.00, 'new', '2026-11-26 16:33:19'),
(3, 2, '67', '', 5680.00, 'new', '2026-11-29 17:33:13'),
(4, 2, '12', '', 605.88, 'new', '2026-12-01 13:08:58');

-- --------------------------------------------------------

--
-- Структура таблицы `order_items`
--

CREATE TABLE `order_items` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `price` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `order_items`
--

INSERT INTO `order_items` (`id`, `order_id`, `product_id`, `quantity`, `price`) VALUES
(1, 1, 1, 6, 2490.00),
(2, 1, 2, 7, 200.00),
(3, 2, 2, 47, 200.00),
(4, 2, 3, 1, 2990.00),
(5, 2, 1, 1, 2490.00),
(6, 3, 1, 1, 2490.00),
(7, 3, 2, 1, 200.00),
(8, 3, 3, 1, 2990.00),
(9, 4, 4, 6, 100.98);

-- --------------------------------------------------------

--
-- Структура таблицы `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `category` enum('merch','peripherals','snacks') NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `image` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `products`
--

INSERT INTO `products` (`id`, `name`, `category`, `price`, `image`) VALUES
(1, 'Худи CyberArena', 'merch', 2490.00, 'assets/img/hudi.jpg'),
(2, 'Энергетик REDBULL', 'snacks', 200.00, 'assets/img/redbull.jpg'),
(3, 'Игровая мышь CyberArena', 'peripherals', 2990.00, 'assets/img/mouse.jpg'),
(4, 'Чипсы Лейс Краб', 'snacks', 100.98, '');

-- --------------------------------------------------------

--
-- Структура таблицы `promo_uses`
--

CREATE TABLE `promo_uses` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `promo_code` varchar(50) NOT NULL,
  `used_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Структура таблицы `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `login` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `balance` decimal(10,2) NOT NULL DEFAULT 0.00,
  `role` enum('user','editor','admin') NOT NULL DEFAULT 'user',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `users`
--

INSERT INTO `users` (`id`, `login`, `email`, `phone`, `password_hash`, `balance`, `role`, `created_at`) VALUES
(2, 'Kopeyka', 'kopeyka@gmail.com', '79998887766', '$2y$12$E1wz1wc2/Q97/Lqnn5FBX.yJBq4JRzvsvOtstXmigRG53zQm/XIqW', 111794.12, 'admin', '2026-11-26 15:39:15'),
(3, 'user', 'user@gmail.com', '78889996677', '$2y$12$dvWe10k14nVIX3SEop3V7OPZbx.iHMbvF2DoIv6NetXXEDtsu.tLC', 500.00, 'user', '2026-12-01 13:39:41'),
(4, 'admin', 'admin@gmail.com', '79998886677', '$2y$12$UVe0I0l32c/yulzPxv3jX.xtW66IJ.s6D3ZLMqHjBmQGznzNkfI96', 500.00, 'admin', '2026-12-01 13:41:20');

-- --------------------------------------------------------

--
-- Структура таблицы `zones`
--

CREATE TABLE `zones` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `specs` varchar(255) NOT NULL,
  `price_per_hour` decimal(10,2) NOT NULL,
  `pc_count` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `zones`
--

INSERT INTO `zones` (`id`, `name`, `specs`, `price_per_hour`, `pc_count`) VALUES
(1, 'STANDARD', 'RTX 5060, 144Hz', 120.00, 30),
(2, 'VIP', 'RTX 5070, 240Hz', 180.00, 25),
(3, 'BOOTCAMP', 'RTX 5070Ti, 360Hz', 250.00, 15);

--
-- Индексы сохранённых таблиц
--

--
-- Индексы таблицы `bookings`
--
ALTER TABLE `bookings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `zone_id` (`zone_id`);

--
-- Индексы таблицы `enrollments`
--
ALTER TABLE `enrollments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_user_tour` (`user_id`,`tournament_id`);

--
-- Индексы таблицы `news`
--
ALTER TABLE `news`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Индексы таблицы `order_items`
--
ALTER TABLE `order_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `product_id` (`product_id`);

--
-- Индексы таблицы `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `promo_uses`
--
ALTER TABLE `promo_uses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_user_promo` (`user_id`,`promo_code`);

--
-- Индексы таблицы `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `login` (`login`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Индексы таблицы `zones`
--
ALTER TABLE `zones`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT для сохранённых таблиц
--

--
-- AUTO_INCREMENT для таблицы `bookings`
--
ALTER TABLE `bookings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT для таблицы `enrollments`
--
ALTER TABLE `enrollments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT для таблицы `news`
--
ALTER TABLE `news`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT для таблицы `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT для таблицы `order_items`
--
ALTER TABLE `order_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT для таблицы `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT для таблицы `promo_uses`
--
ALTER TABLE `promo_uses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT для таблицы `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT для таблицы `zones`
--
ALTER TABLE `zones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Ограничения внешнего ключа сохраненных таблиц
--

--
-- Ограничения внешнего ключа таблицы `bookings`
--
ALTER TABLE `bookings`
  ADD CONSTRAINT `fk_bookings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_bookings_zone` FOREIGN KEY (`zone_id`) REFERENCES `zones` (`id`);

--
-- Ограничения внешнего ключа таблицы `enrollments`
--
ALTER TABLE `enrollments`
  ADD CONSTRAINT `fk_enrollments_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Ограничения внешнего ключа таблицы `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Ограничения внешнего ключа таблицы `order_items`
--
ALTER TABLE `order_items`
  ADD CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_order_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`);

--
-- Ограничения внешнего ключа таблицы `promo_uses`
--
ALTER TABLE `promo_uses`
  ADD CONSTRAINT `fk_promo_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
