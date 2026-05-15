USE muncho_db;

CREATE TABLE IF NOT EXISTS password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    account_type ENUM('customer', 'seller', 'admin') NOT NULL,
    account_id INT NOT NULL,
    email VARCHAR(150) NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_password_resets_lookup (token_hash, used_at, expires_at),
    INDEX idx_password_resets_account (account_type, account_id)
) ENGINE=InnoDB;
