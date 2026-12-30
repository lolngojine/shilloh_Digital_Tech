-- Run once on a site that was installed before SMS codes were added.
-- New sites do not need it.

ALTER TABLE users ADD COLUMN verified_phone VARCHAR(15) NULL UNIQUE AFTER phone;

CREATE TABLE IF NOT EXISTS sms_codes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  phone VARCHAR(15) NOT NULL,
  purpose ENUM('register','login') NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ip VARCHAR(45) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  KEY (phone, created_at),
  KEY (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
