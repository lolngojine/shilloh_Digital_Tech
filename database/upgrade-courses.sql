-- Run once on a site that was installed before self-paced course content was added.
-- New sites do not need it. Running it twice does no harm.

-- A training's self-paced content is split into modules, and each module into lessons.
-- position sets the order. Students may still open lessons in any order.
CREATE TABLE IF NOT EXISTS course_modules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  training_id INT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  summary VARCHAR(300) NULL,
  position SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (training_id, position),
  FOREIGN KEY (training_id) REFERENCES trainings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- kind: reading = text in body; video = a YouTube, Vimeo or Google Drive link, or an uploaded video;
-- file = a document to open or download; link = an activity on another site, such as an
-- IBM SkillsBuild or Huawei Talent course; quiz = questions written in body.
CREATE TABLE IF NOT EXISTS lessons (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  module_id INT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  kind ENUM('reading','video','file','link','quiz') NOT NULL,
  body MEDIUMTEXT NULL,
  url VARCHAR(500) NULL,
  file VARCHAR(40) NULL, -- stored name in uploads/lessons
  file_name VARCHAR(190) NULL, -- the name it was uploaded with, used when downloading
  minutes SMALLINT UNSIGNED NULL, -- about how long it takes
  position SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (module_id, position),
  FOREIGN KEY (module_id) REFERENCES course_modules(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per student per lesson they have opened. completed_at NULL = started, not finished.
-- For a quiz, score is the best result in per cent.
CREATE TABLE IF NOT EXISTS lesson_progress (
  lesson_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  score TINYINT UNSIGNED NULL,
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  completed_at DATETIME NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (lesson_id, student_id),
  KEY (student_id, updated_at),
  FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
