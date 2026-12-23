-- 관리자
CREATE TABLE IF NOT EXISTS `admins` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `fail_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 등록된 PHP 버전 (확장 목록은 등록 시점 스냅샷)
CREATE TABLE IF NOT EXISTS `php_versions` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(50) NOT NULL,
    `version` VARCHAR(20) NOT NULL,
    `path` VARCHAR(255) NOT NULL,
    `extensions` TEXT NOT NULL,
    `loaded` TEXT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `path` (`path`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- PHP 프로필
CREATE TABLE IF NOT EXISTS `profiles` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(50) NOT NULL,
    `description` VARCHAR(255) NOT NULL DEFAULT '',
    `php_version_id` INT UNSIGNED NOT NULL,
    `display_errors` TINYINT(1) NOT NULL DEFAULT 0,
    `opcache` TINYINT(1) NOT NULL DEFAULT 1,
    `open_basedir` VARCHAR(1000) NOT NULL DEFAULT '',
    `extensions` TEXT NOT NULL,
    `fpm` TEXT NOT NULL,
    `ini` TEXT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 웹 서비스 (vhost), ssl 0: 사용 안 함, 1: Let's Encrypt, 2: 인증서 직접 지정
CREATE TABLE IF NOT EXISTS `vhosts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(50) NOT NULL,
    `description` VARCHAR(255) NOT NULL DEFAULT '',
    `account` VARCHAR(32) NOT NULL DEFAULT '',
    `domains` VARCHAR(1000) NOT NULL,
    `docroot` VARCHAR(255) NOT NULL,
    `profile_id` INT UNSIGNED NOT NULL,
    `enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `ssl` TINYINT(1) NOT NULL DEFAULT 0,
    `ssl_ready` TINYINT(1) NOT NULL DEFAULT 0,
    `ssl_cert` TEXT NOT NULL,
    `ssl_key` TEXT NOT NULL,
    `ssl_chain` TEXT NOT NULL,
    `connect_timeout` INT UNSIGNED NOT NULL DEFAULT 300,
    `send_timeout` INT UNSIGNED NOT NULL DEFAULT 300,
    `read_timeout` INT UNSIGNED NOT NULL DEFAULT 300,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;