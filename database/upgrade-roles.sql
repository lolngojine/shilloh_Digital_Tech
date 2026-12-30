-- Run once on a site that was installed before roles and one-time codes were added.
-- New sites do not need it. Running it twice does no harm.

ALTER TABLE users MODIFY role ENUM('owner','admin','instructor','trainer','mentor','investor','class_rep','student') NOT NULL DEFAULT 'student';

CREATE TABLE IF NOT EXISTS login_codes (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  code_hash VARCHAR(255) NOT NULL,
  tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expires_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS training_staff (
  training_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (training_id, user_id),
  FOREIGN KEY (training_id) REFERENCES trainings(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
