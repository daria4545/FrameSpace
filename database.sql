-- База данных проекта FrameSpace (Задание №2)
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `framespace_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `framespace_db`;

-- 1. Пользователи
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `login` VARCHAR(64) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `phone` VARCHAR(32) NOT NULL,
  `email` VARCHAR(120) NOT NULL UNIQUE,
  `role` ENUM('user', 'admin') NOT NULL DEFAULT 'user',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Съёмочные залы
DROP TABLE IF EXISTS `halls`;
CREATE TABLE `halls` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `slug` VARCHAR(64) NOT NULL UNIQUE,
  `title` VARCHAR(120) NOT NULL,
  `description` TEXT NOT NULL,
  `price_per_hour` DECIMAL(10, 2) NOT NULL,
  `weekend_multiplier` DECIMAL(4, 2) NOT NULL DEFAULT 1.15,
  `area_sqm` INT UNSIGNED NOT NULL DEFAULT 50,
  `ceiling_height` DECIMAL(4, 2) NOT NULL DEFAULT 3.50,
  `base_equipment` TEXT NOT NULL,
  `studio_rules` TEXT NOT NULL,
  `image_url` VARCHAR(255) NOT NULL DEFAULT 'images/hall-white.jpg',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Дополнительные услуги и оборудование
DROP TABLE IF EXISTS `services`;
CREATE TABLE `services` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(120) NOT NULL,
  `description` VARCHAR(255) DEFAULT '',
  `price` DECIMAL(10, 2) NOT NULL,
  `is_hourly` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Промокоды и акции
DROP TABLE IF EXISTS `promocodes`;
CREATE TABLE `promocodes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(50) NOT NULL UNIQUE,
  `discount_type` ENUM('percent', 'fixed') NOT NULL DEFAULT 'percent',
  `discount_value` DECIMAL(10, 2) NOT NULL,
  `valid_until` DATE NOT NULL,
  `usage_limit` INT UNSIGNED NOT NULL DEFAULT 100,
  `used_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Бронирования и расписание
DROP TABLE IF EXISTS `bookings`;
CREATE TABLE `bookings` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `hall_id` INT UNSIGNED NOT NULL,
  `booking_date` DATE NOT NULL,
  `start_hour` TINYINT UNSIGNED NOT NULL,
  `duration_hours` TINYINT UNSIGNED NOT NULL,
  `end_hour` TINYINT UNSIGNED NOT NULL,
  `promocode_id` INT UNSIGNED NULL,
  `total_price` DECIMAL(10, 2) NOT NULL,
  `status` ENUM('Новая', 'Съемка назначена', 'Завершено', 'Отменено') NOT NULL DEFAULT 'Новая',
  `comment` TEXT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_bookings_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bookings_hall` FOREIGN KEY (`hall_id`) REFERENCES `halls`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bookings_promo` FOREIGN KEY (`promocode_id`) REFERENCES `promocodes`(`id`) ON DELETE SET NULL,
  INDEX `idx_schedule` (`hall_id`, `booking_date`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Связь бронирований и доп. услуг (многие-ко-многим)
DROP TABLE IF EXISTS `booking_services`;
CREATE TABLE `booking_services` (
  `booking_id` INT UNSIGNED NOT NULL,
  `service_id` INT UNSIGNED NOT NULL,
  `price_at_booking` DECIMAL(10, 2) NOT NULL,
  PRIMARY KEY (`booking_id`, `service_id`),
  CONSTRAINT `fk_bs_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bs_service` FOREIGN KEY (`service_id`) REFERENCES `services`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Платежи
DROP TABLE IF EXISTS `payments`;
CREATE TABLE `payments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `booking_id` INT UNSIGNED NOT NULL UNIQUE,
  `payment_method` ENUM('Очно', 'СБП') NOT NULL DEFAULT 'Очно',
  `amount` DECIMAL(10, 2) NOT NULL,
  `status` ENUM('Ожидает оплаты', 'Оплачено', 'Возврат') NOT NULL DEFAULT 'Ожидает оплаты',
  `paid_at` DATETIME NULL,
  CONSTRAINT `fk_payments_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. Отзывы
DROP TABLE IF EXISTS `reviews`;
CREATE TABLE `reviews` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `hall_id` INT UNSIGNED NOT NULL,
  `booking_id` INT UNSIGNED NULL,
  `rating` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `comment` TEXT NOT NULL,
  `is_approved` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_reviews_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reviews_hall` FOREIGN KEY (`hall_id`) REFERENCES `halls`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9. Внутренние уведомления пользователей
DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(150) NOT NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Начальные данные
-- Пароль для admin: admin1234 | Пароль для client01: client1234
INSERT INTO `users` (`id`, `login`, `password_hash`, `full_name`, `phone`, `email`, `role`) VALUES
(1, 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Администратор FrameSpace', '+7 (900) 000-00-00', 'admin@framespace.ru', 'admin'),
(2, 'client01', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Алина Соколова', '+7 (913) 555-12-34', 'alina@example.ru', 'user');

INSERT INTO `halls` (`id`, `slug`, `title`, `description`, `price_per_hour`, `weekend_multiplier`, `area_sqm`, `ceiling_height`, `base_equipment`, `studio_rules`, `image_url`) VALUES
(1, 'cyclorama', 'Зал «Белый куб»', 'Большая угловая циклорама и естественный свет для каталогов, брендов одежды и портретов.', 2700.00, 1.15, 65, 4.20, 'Угловая циклорама 5x5 м, 2 импульсных моноблока Profoto D2, октобокс 150 см, стрипбокс, синхронизатор.', 'Вход на циклораму строго в сменной обуви или бахилах. Покраска циклорамы после загрязнения оплачивается отдельно.', 'images/hall-white.jpg'),
(2, 'neon', 'Зал «Киберпанк»', 'Полное затемнение, настраиваемые RGB-панели, неоновые акценты и дым-машина для клипов и Reels.', 3200.00, 1.20, 55, 3.80, '4 RGB-трубки Astera, неоновые вывески, 2 постоянных LED-источника 300W, блэкаут шторы.', 'Использование тяжелого дыма и конфетти согласовывается заранее с администратором.', 'images/hall-neon.jpg'),
(3, 'loft', 'Зал «Лофт Арт»', 'Текстурные стены, дизайнерская мебель и мягкие световые схемы для уютных лавстори и интервью.', 2400.00, 1.15, 70, 4.50, 'Дизайнерский диван, винтажные кресла, панорамные окна на солнечную сторону, 2 моноблока Godox QT600.', 'Перестановка крупногабаритной мебели выполняется аккуратно без волочения по полу.', 'images/hall-loft.jpg');

INSERT INTO `services` (`id`, `title`, `description`, `price`, `is_hourly`) VALUES
(1, 'Базовый студийный свет (доп. стойка)', 'Дополнительный импульсный или LED-источник софтбокс', 500.00, 0),
(2, 'Цветные RGB-панели (комплект 2 шт.)', 'Гибкая настройка оттенков и спецэффектов для видео', 800.00, 0),
(3, 'Генератор дыма (хейзер)', 'Безопасный студийный дым на весь период аренды', 900.00, 0),
(4, 'Ассистент по свету', 'Помощь гафера в настройке световых схем (оплата за час)', 1000.00, 1);

INSERT INTO `promocodes` (`id`, `code`, `discount_type`, `discount_value`, `valid_until`, `usage_limit`, `used_count`) VALUES
(1, 'FRAME10', 'percent', 10.00, '2026-12-31', 500, 1),
(2, 'FIRST500', 'fixed', 500.00, '2026-12-31', 200, 0);

INSERT INTO `bookings` (`id`, `user_id`, `hall_id`, `booking_date`, `start_hour`, `duration_hours`, `end_hour`, `promocode_id`, `total_price`, `status`, `comment`) VALUES
(1, 2, 1, DATE_ADD(CURDATE(), INTERVAL 1 DAY), 12, 2, 14, 1, 4860.00, 'Съемка назначена', 'Каталожная съемка новой коллекции'),
(2, 2, 2, DATE_ADD(CURDATE(), INTERVAL 3 DAY), 16, 3, 19, NULL, 10500.00, 'Новая', 'Съемка клипа с дымом'),
(3, 2, 3, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 14, 2, 16, NULL, 4800.00, 'Завершено', 'Портретная фотосессия');

INSERT INTO `booking_services` (`booking_id`, `service_id`, `price_at_booking`) VALUES
(2, 3, 900.00);

INSERT INTO `payments` (`booking_id`, `payment_method`, `amount`, `status`, `paid_at`) VALUES
(1, 'СБП', 4860.00, 'Оплачено', NOW()),
(2, 'Очно', 10500.00, 'Ожидает оплаты', NULL),
(3, 'СБП', 4800.00, 'Оплачено', DATE_SUB(NOW(), INTERVAL 4 DAY));

INSERT INTO `reviews` (`id`, `user_id`, `hall_id`, `booking_id`, `rating`, `comment`, `is_approved`) VALUES
(1, 2, 3, 3, 5, 'Потрясающий мягкий свет в зале Лофт Арт! Очень удобная циклорама и отзывчивый администратор.', 1),
(2, 2, 1, 1, 5, 'Белый куб идеально подошёл для лукбука. Все моноблоки сработали чётко без осечек.', 1);

INSERT INTO `notifications` (`user_id`, `title`, `message`, `is_read`) VALUES
(2, 'Статус заявки обновлён', 'Ваша бронь #1 (Зал «Белый куб») переведена в статус «Съемка назначена».', 0);

SET FOREIGN_KEY_CHECKS = 1;
