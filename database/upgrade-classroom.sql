-- Run once on a site that was installed before the online classroom was added.
-- New sites do not need it. Running it twice does no harm.

-- Who went into an online classroom, so the register can be checked against it.
-- room: s12 = class session 12, a5 = appointment 5
CREATE TABLE IF NOT EXISTS classroom_visits (
  room VARCHAR(20) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  first_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  visits SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (room, user_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
