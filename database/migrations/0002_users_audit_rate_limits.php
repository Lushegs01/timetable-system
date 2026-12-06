<?php
declare(strict_types=1);

use App\Database\Migrator;

return [
    'up' => function (Migrator $m): void {
        $m->exec("CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            email VARCHAR(190) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            role ENUM('admin','officer','lecturer','viewer') NOT NULL DEFAULT 'viewer',
            lecturer_id INT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            password_changed_at DATETIME(6) NOT NULL,
            last_login_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_users_email (email),
            KEY idx_users_lecturer (lecturer_id),
            CONSTRAINT fk_users_lecturer FOREIGN KEY (lecturer_id) REFERENCES lecturers(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $m->exec("CREATE TABLE IF NOT EXISTS audit_log (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            action VARCHAR(64) NOT NULL,
            entity_type VARCHAR(40) NULL,
            entity_id INT NULL,
            details TEXT NULL,
            ip_address VARCHAR(45) NULL,
            created_at DATETIME NOT NULL,
            KEY idx_audit_created (created_at),
            KEY idx_audit_entity (entity_type, entity_id),
            KEY idx_audit_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $m->exec("CREATE TABLE IF NOT EXISTS rate_limit_hits (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            key_hash CHAR(64) NOT NULL,
            hit_at DATETIME NOT NULL,
            KEY idx_rate_key_time (key_hash, hit_at),
            KEY idx_rate_time (hit_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=ascii");
    },
    'down' => function (Migrator $m): void {
        $m->exec('DROP TABLE IF EXISTS rate_limit_hits');
        $m->exec('DROP TABLE IF EXISTS audit_log');
        $m->exec('DROP TABLE IF EXISTS users');
    },
];
