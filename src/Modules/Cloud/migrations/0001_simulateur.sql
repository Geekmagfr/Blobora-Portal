CREATE TABLE `cloud_simulator_sessions` (
    `session_id` VARCHAR(68) NOT NULL,
    `owner_id` BIGINT UNSIGNED NOT NULL,
    `revision` INT UNSIGNED NOT NULL DEFAULT 0,
    `state_json` JSON NOT NULL,
    `created_at` DATETIME NOT NULL,
    `last_activity_at` DATETIME NOT NULL,
    `expires_at` DATETIME NOT NULL,
    PRIMARY KEY (`session_id`),
    KEY `ix_cloud_sim_sessions_owner_expiry` (`owner_id`, `expires_at`),
    KEY `ix_cloud_sim_sessions_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cloud_simulator_commands` (
    `session_id` VARCHAR(68) NOT NULL,
    `command_id` CHAR(36) NOT NULL,
    `result_json` JSON NOT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`session_id`, `command_id`),
    KEY `ix_cloud_sim_commands_rate` (`session_id`, `created_at`),
    CONSTRAINT `fk_cloud_sim_commands_session`
        FOREIGN KEY (`session_id`) REFERENCES `cloud_simulator_sessions` (`session_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
