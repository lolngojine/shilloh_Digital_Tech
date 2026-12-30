-- Shilloh Digital Tech database. install.php runs this file for you.

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role ENUM('owner','admin','instructor','trainer','mentor','investor','class_rep','student') NOT NULL DEFAULT 'student',
  status ENUM('active','suspended') NOT NULL DEFAULT 'active',
  name VARCHAR(190) NOT NULL, -- the full name, joined from the parts below
  first_name VARCHAR(60) NOT NULL DEFAULT '',
  middle_name VARCHAR(60) NULL,
  last_name VARCHAR(60) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(30) NULL,
  verified_phone VARCHAR(15) NULL UNIQUE, -- confirmed by SMS code, e.g. 254712345678; can sign in with a code
  reg_number VARCHAR(60) NULL,
  id_number VARCHAR(40) NULL, -- national ID or passport, to check certificates against
  institution VARCHAR(120) NULL,
  course VARCHAR(120) NULL,
  photo VARCHAR(40) NULL, -- file name in uploads/photos
  password_hash VARCHAR(255) NULL,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One-time codes emailed to new people and for password resets. A new code replaces the old one.
CREATE TABLE IF NOT EXISTS login_codes (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  code_hash VARCHAR(255) NOT NULL,
  tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expires_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Opens the "Choose a password" page after a correct one-time code.
CREATE TABLE IF NOT EXISTS user_tokens (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Codes texted to a phone: to confirm the number when registering, or to sign in.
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

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (email, created_at),
  KEY (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A training is a whole course. Its classes are rows in class_sessions.
-- capacity NULL = no limit. fee_kes NULL = not shown, 0 = free.
CREATE TABLE IF NOT EXISTS trainings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(160) NOT NULL,
  pathway VARCHAR(60) NOT NULL,
  summary VARCHAR(300) NOT NULL,
  description TEXT NULL,
  mode VARCHAR(30) NOT NULL,
  schedule_note VARCHAR(120) NULL,
  starts_on DATE NULL,
  ends_on DATE NULL,
  capacity INT UNSIGNED NULL,
  fee_kes INT UNSIGNED NULL,
  status ENUM('draft','open','closed') NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS enrolments (
  training_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  status ENUM('pending','approved') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (training_id, student_id),
  FOREIGN KEY (training_id) REFERENCES trainings(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Instructors, trainers and mentors working on a training
CREATE TABLE IF NOT EXISTS training_staff (
  training_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (training_id, user_id),
  FOREIGN KEY (training_id) REFERENCES trainings(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- training_id NULL = a stand-alone session any student can book a seat in
CREATE TABLE IF NOT EXISTS class_sessions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  training_id INT UNSIGNED NULL,
  title VARCHAR(160) NOT NULL,
  code VARCHAR(40) NULL,
  starts_at DATETIME NOT NULL,
  minutes SMALLINT UNSIGNED NOT NULL,
  mode VARCHAR(30) NOT NULL,
  location VARCHAR(160) NULL,
  meeting_url VARCHAR(300) NULL,
  capacity INT UNSIGNED NULL,
  notes TEXT NULL,
  status ENUM('scheduled','cancelled') NOT NULL DEFAULT 'scheduled',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (starts_at),
  FOREIGN KEY (training_id) REFERENCES trainings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS session_bookings (
  session_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (session_id, student_id),
  FOREIGN KEY (session_id) REFERENCES class_sessions(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS attendance (
  session_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  present TINYINT(1) NOT NULL,
  PRIMARY KEY (session_id, student_id),
  FOREIGN KEY (session_id) REFERENCES class_sessions(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Notices that instructors and trainers post to everyone in a training
CREATE TABLE IF NOT EXISTS announcements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  training_id INT UNSIGNED NOT NULL,
  author_id INT UNSIGNED NULL,
  title VARCHAR(160) NOT NULL,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (training_id, created_at),
  FOREIGN KEY (training_id) REFERENCES trainings(id) ON DELETE CASCADE,
  FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Work set for a training. max_score NULL = given feedback only, no marks.
CREATE TABLE IF NOT EXISTS assignments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  training_id INT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  instructions TEXT NOT NULL,
  due_at DATETIME NOT NULL,
  max_score SMALLINT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (training_id, due_at),
  FOREIGN KEY (training_id) REFERENCES trainings(id) ON DELETE CASCADE,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One per student per assignment. They can send it again until it is marked.
CREATE TABLE IF NOT EXISTS submissions (
  assignment_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  answer TEXT NULL,
  link VARCHAR(300) NULL,
  submitted_at DATETIME NOT NULL,
  score SMALLINT UNSIGNED NULL,
  feedback TEXT NULL,
  marked_by INT UNSIGNED NULL,
  marked_at DATETIME NULL,
  PRIMARY KEY (assignment_id, student_id),
  FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (marked_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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

-- Times the trainer is free for one-to-one appointments
CREATE TABLE IF NOT EXISTS slots (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  starts_at DATETIME NOT NULL UNIQUE,
  minutes SMALLINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- slot_id is UNIQUE, so two students can never hold the same slot.
-- Cancelling sets it to NULL, which frees the slot and keeps the history.
CREATE TABLE IF NOT EXISTS appointments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slot_id INT UNSIGNED NULL UNIQUE,
  student_id INT UNSIGNED NOT NULL,
  starts_at DATETIME NOT NULL,
  minutes SMALLINT UNSIGNED NOT NULL,
  topic VARCHAR(80) NOT NULL,
  notes TEXT NULL,
  status ENUM('pending','confirmed','completed','declined','cancelled') NOT NULL DEFAULT 'pending',
  reply VARCHAR(500) NULL,
  meeting_url VARCHAR(300) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (status, starts_at),
  FOREIGN KEY (slot_id) REFERENCES slots(id) ON DELETE SET NULL,
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(30) NULL,
  type VARCHAR(60) NOT NULL,
  message TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_name VARCHAR(120) NOT NULL,
  action VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
