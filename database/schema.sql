-- ============================================================
--  网站框架数据库结构（MySQL / MariaDB，字符集 utf8mb4）
--  安装向导 install.php 会自动执行本文件；也可手动导入。
--  所有建表语句均使用 IF NOT EXISTS，可重复执行（幂等）。
-- ============================================================

CREATE TABLE IF NOT EXISTS `users` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username`   VARCHAR(50)  NOT NULL,
    `email`      VARCHAR(100) NOT NULL,
    `password`   VARCHAR(255) NOT NULL COMMENT 'bcrypt 哈希',
    `nickname`   VARCHAR(50)  DEFAULT NULL,
    `avatar`     VARCHAR(255) DEFAULT NULL COMMENT '头像相对路径',
    `bio`        VARCHAR(500) DEFAULT NULL COMMENT '个人介绍',
    `role`       ENUM('admin','creator','user') NOT NULL DEFAULT 'user',
    `status`     TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '1=启用 0=禁用/封禁',
    `ban_until`  DATETIME     DEFAULT NULL COMMENT '临时封禁到期时间，NULL 表示未封禁或永久封禁',
    `ban_reason` VARCHAR(500) DEFAULT NULL COMMENT '封禁原因',
    `cancelled_at` DATETIME   DEFAULT NULL COMMENT '账号注销时间；非空表示已注销、只读模式',
    `recovery_requested_at` DATETIME DEFAULT NULL COMMENT '恢复申请提交时间',
    `recovery_reason` VARCHAR(500) DEFAULT NULL COMMENT '恢复申请说明',
    `recovery_reviewed_at` DATETIME DEFAULT NULL COMMENT '恢复申请审核时间',
    `recovery_reviewed_by` INT UNSIGNED DEFAULT NULL COMMENT '恢复申请审核管理员',
    `recovery_admin_note` VARCHAR(500) DEFAULT NULL COMMENT '恢复申请审核备注',
    `created_at` DATETIME     NOT NULL,
    `updated_at` DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_users_username` (`username`),
    UNIQUE KEY `uk_users_email` (`email`),
    KEY `idx_users_cancelled_at` (`cancelled_at`),
    KEY `idx_users_ban_until` (`ban_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username`     VARCHAR(50)  NOT NULL,
    `ip`           VARCHAR(45)  NOT NULL,
    `attempts`     INT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until` DATETIME     DEFAULT NULL,
    `updated_at`   DATETIME     NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_attempts_user_ip` (`username`, `ip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 注册 IP 记录：用于限制同一 IP 在时间窗口内的注册次数（防批量注册）
CREATE TABLE IF NOT EXISTS `register_log` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ip`         VARCHAR(45)  NOT NULL,
    `username`   VARCHAR(50)  NOT NULL DEFAULT '',
    `created_at` DATETIME     NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_register_ip_time` (`ip`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 站点运行时设置（后台可改，如注册模式 register_mode）
CREATE TABLE IF NOT EXISTS `settings` (
    `key`   VARCHAR(64) NOT NULL,
    `value` TEXT,
    PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 邀请码：每个码仅可使用一次（used_by 为空表示未使用）
CREATE TABLE IF NOT EXISTS `invite_codes` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code`       VARCHAR(32)  NOT NULL,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `used_by`    INT UNSIGNED DEFAULT NULL,
    `used_at`    DATETIME     DEFAULT NULL,
    `created_at` DATETIME     NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_invite_code` (`code`),
    KEY `idx_invite_used` (`used_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 外部下载仓库：本站只登记基础地址，文件由仓库域名提供
CREATE TABLE IF NOT EXISTS `download_repositories` (
    `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`           VARCHAR(100) NOT NULL,
    `base_url`       VARCHAR(500) NOT NULL,
    `enabled`        TINYINT(1)   NOT NULL DEFAULT 1,
    `sort_order`     INT          NOT NULL DEFAULT 0,
    `download_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `created_by`     INT UNSIGNED DEFAULT NULL,
    `last_synced_at` DATETIME     DEFAULT NULL,
    `last_sync_error` VARCHAR(500) DEFAULT NULL,
    `created_at`     DATETIME     NOT NULL,
    `updated_at`     DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_download_repositories_enabled` (`enabled`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 可下载程序入口
CREATE TABLE IF NOT EXISTS `programs` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug`         VARCHAR(80)  NOT NULL,
    `name`         VARCHAR(100) NOT NULL,
    `description`  TEXT,
    `language`     VARCHAR(60)  DEFAULT NULL,
    `sort_order`   INT          NOT NULL DEFAULT 0,
    `is_published` TINYINT(1)   NOT NULL DEFAULT 1,
    `created_by`   INT UNSIGNED DEFAULT NULL,
    `source_repository_id` INT UNSIGNED DEFAULT NULL,
    `created_at`   DATETIME     NOT NULL,
    `updated_at`   DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_programs_slug` (`slug`),
    KEY `idx_programs_created_by` (`created_by`),
    KEY `idx_programs_source_repository` (`source_repository_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 程序版本
CREATE TABLE IF NOT EXISTS `program_versions` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `program_id`   INT UNSIGNED NOT NULL,
    `version`      VARCHAR(80)  NOT NULL,
    `title`        VARCHAR(150) DEFAULT NULL,
    `notes`        TEXT,
    `channel`      VARCHAR(20)  NOT NULL DEFAULT 'stable',
    `is_published` TINYINT(1)   NOT NULL DEFAULT 1,
    `released_at`  DATE         DEFAULT NULL,
    `created_at`   DATETIME     NOT NULL,
    `updated_at`   DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_program_version` (`program_id`, `version`),
    KEY `idx_program_versions_published` (`program_id`, `is_published`, `released_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 版本下载项（关联外部下载仓库）
CREATE TABLE IF NOT EXISTS `program_assets` (
    `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `version_id`     INT UNSIGNED NOT NULL,
    `platform`       VARCHAR(30)  NOT NULL,
    `label`          VARCHAR(100) DEFAULT NULL,
    `repository_id`  INT UNSIGNED NOT NULL,
    `relative_path`  VARCHAR(500) NOT NULL,
    `file_name`      VARCHAR(255) DEFAULT NULL,
    `file_size`      BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `sha256`         CHAR(64)     DEFAULT NULL,
    `is_published`   TINYINT(1)   NOT NULL DEFAULT 1,
    `download_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at`     DATETIME     NOT NULL,
    `updated_at`     DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_version_platform` (`version_id`, `platform`),
    KEY `idx_program_assets_repository` (`repository_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 创作者申请：普通用户申请成为创作者，管理员审核通过后自动升级角色
CREATE TABLE IF NOT EXISTS `creator_applications` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`       INT UNSIGNED NOT NULL,
    `reason`        TEXT         NOT NULL,
    `portfolio_url` VARCHAR(255) DEFAULT NULL,
    `status`        ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    `admin_note`    VARCHAR(500) DEFAULT NULL,
    `reviewed_by`   INT UNSIGNED DEFAULT NULL,
    `reviewed_at`   DATETIME     DEFAULT NULL,
    `created_at`    DATETIME     NOT NULL,
    `updated_at`    DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_creator_applications_user` (`user_id`),
    KEY `idx_creator_applications_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 创作者 API Key：每个创作者最多一条记录（一人一码），由管理员签发
CREATE TABLE IF NOT EXISTS `creator_api_keys` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`       INT UNSIGNED NOT NULL,
    `api_key`       CHAR(48)     DEFAULT NULL,
    `status`        ENUM('pending','active','rejected','revoked') NOT NULL DEFAULT 'pending',
    `reason`        VARCHAR(500) DEFAULT NULL,
    `admin_note`    VARCHAR(500) DEFAULT NULL,
    `reviewed_by`   INT UNSIGNED DEFAULT NULL,
    `reviewed_at`   DATETIME     DEFAULT NULL,
    `last_used_at`  DATETIME     DEFAULT NULL,
    `created_at`    DATETIME     NOT NULL,
    `updated_at`    DATETIME     DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_creator_api_keys_user` (`user_id`),
    UNIQUE KEY `uk_creator_api_keys_key` (`api_key`),
    KEY `idx_creator_api_keys_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
