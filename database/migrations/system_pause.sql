CREATE TABLE IF NOT EXISTS system_pause_state (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    is_paused TINYINT(1) NOT NULL DEFAULT 0,
    public_message VARCHAR(500) NOT NULL DEFAULT 'The system is temporarily paused for maintenance. Please try again shortly.',
    internal_reason VARCHAR(500) NOT NULL DEFAULT '',
    expected_resume_at DATETIME NULL,
    paused_by VARCHAR(100) NULL,
    paused_by_name VARCHAR(255) NULL,
    paused_at DATETIME NULL,
    resumed_by VARCHAR(100) NULL,
    resumed_by_name VARCHAR(255) NULL,
    resumed_at DATETIME NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS system_pause_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    action VARCHAR(16) NOT NULL,
    actor_emp_id VARCHAR(100) NOT NULL,
    actor_name VARCHAR(255) NOT NULL DEFAULT '',
    public_message VARCHAR(500) NOT NULL DEFAULT '',
    internal_reason VARCHAR(500) NOT NULL DEFAULT '',
    expected_resume_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    KEY idx_system_pause_logs_created (created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
