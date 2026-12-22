CREATE TABLE IF NOT EXISTS employee_org_options (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    option_type ENUM('department', 'designation', 'section') NOT NULL,
    option_name VARCHAR(150) NOT NULL,
    created_by VARCHAR(100) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_org_type_name (option_type, option_name),
    KEY idx_org_type (option_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
