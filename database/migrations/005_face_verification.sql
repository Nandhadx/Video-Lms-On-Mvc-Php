-- Face verification & anti-cheat. Run once on existing databases:
--   mysql -u root -p video_lms < database/migrations/005_face_verification.sql
-- Additive only: no existing table is altered. A course with no row in
-- course_face_settings (or enabled = 0) behaves exactly as before.
USE video_lms;

-- One reference face per student (reusable across courses ONLY where a matching
-- consent row exists in student_face_consents). The descriptor is AES-256-GCM
-- encrypted by the application; the raw 128-d vector is never stored in clear.
CREATE TABLE IF NOT EXISTS student_face_profiles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  encrypted_face_descriptor TEXT NOT NULL,
  model_version VARCHAR(40) NOT NULL,
  reference_image_path VARCHAR(255) NULL,          -- optional; only stored if admin enables it
  consent_status ENUM('granted','withdrawn') NOT NULL DEFAULT 'granted',
  consent_text_version VARCHAR(20) NOT NULL,
  consented_at DATETIME NOT NULL,
  retention_until DATETIME NULL,                   -- NULL = keep until student deletes or account is removed
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sfp_student (student_id),
  INDEX idx_sfp_retention (retention_until),
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Append-only consent history. course_id NULL = consent to hold a reference face;
-- course_id set = consent to use it for that course's verification.
CREATE TABLE IF NOT EXISTS student_face_consents (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NULL,
  action ENUM('granted','withdrawn') NOT NULL,
  text_version VARCHAR(20) NOT NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_sfc (student_id, course_id, created_at),
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS course_face_settings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id INT UNSIGNED NOT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 0,
  verify_before_start TINYINT(1) NOT NULL DEFAULT 1,
  require_reference TINYINT(1) NOT NULL DEFAULT 1,
  verify_before_lesson TINYINT(1) NOT NULL DEFAULT 0,
  verify_on_resume TINYINT(1) NOT NULL DEFAULT 0,
  periodic_verification TINYINT(1) NOT NULL DEFAULT 0,
  verification_interval_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  detect_multiple_faces TINYINT(1) NOT NULL DEFAULT 1,
  absence_detection TINYINT(1) NOT NULL DEFAULT 0,
  absence_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 20,
  verify_after_suspicious TINYINT(1) NOT NULL DEFAULT 0,
  match_threshold DECIMAL(4,3) NULL,               -- max Euclidean distance; NULL = inherit global default
  max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 3,
  fail_pause_video TINYINT(1) NOT NULL DEFAULT 1,
  fail_show_popup TINYINT(1) NOT NULL DEFAULT 1,
  fail_allow_retry TINYINT(1) NOT NULL DEFAULT 1,
  fail_lock_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,   -- 0 = no temporary lock
  fail_record_suspicious TINYINT(1) NOT NULL DEFAULT 1,
  fail_require_review TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cfs_course (course_id),
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Server-issued verification sessions. The browser only holds an opaque token;
-- the server decides pass/fail by matching the submitted descriptor itself.
CREATE TABLE IF NOT EXISTS face_verification_sessions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  token_hash CHAR(64) NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NOT NULL,
  lesson_id INT UNSIGNED NULL,
  verification_type ENUM('start','lesson','resume','periodic','suspicious','registration') NOT NULL,
  status ENUM('pending','passed','failed','locked','expired') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  liveness_challenge VARCHAR(40) NULL,             -- reserved for optional liveness checks
  ip_address VARCHAR(45) NULL,
  expires_at DATETIME NOT NULL,                    -- pending sessions expire quickly
  passed_at DATETIME NULL,
  valid_until DATETIME NULL,                       -- grant lifetime after a pass
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_fvs_token (token_hash),
  INDEX idx_fvs_lookup (student_id, course_id, status, valid_until),
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS face_verification_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id BIGINT UNSIGNED NULL,
  student_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NOT NULL,
  lesson_id INT UNSIGNED NULL,
  verification_type VARCHAR(20) NOT NULL,
  verification_status ENUM('success','failed','uncertain','error') NOT NULL,
  match_distance DECIMAL(5,4) NULL,
  confidence_score DECIMAL(5,2) NULL,              -- 0-100, derived from distance vs threshold
  failure_reason VARCHAR(60) NULL,                 -- mismatch, no_face, multiple_faces, camera_error, ...
  attempt_no TINYINT UNSIGNED NOT NULL DEFAULT 1,
  event_metadata JSON NULL,
  review_status ENUM('none','pending','approved','rejected') NOT NULL DEFAULT 'none',
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  review_note VARCHAR(500) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_fvl_course (course_id, created_at),
  INDEX idx_fvl_student (student_id, created_at),
  INDEX idx_fvl_status (verification_status, review_status),
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE SET NULL,
  FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Browser/camera signals. These are indicators for human review, not proof of cheating.
CREATE TABLE IF NOT EXISTS face_suspicious_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NOT NULL,
  lesson_id INT UNSIGNED NULL,
  event_type VARCHAR(40) NOT NULL,
  severity ENUM('info','warning','high') NOT NULL DEFAULT 'info',
  event_metadata JSON NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_fse_course (course_id, created_at),
  INDEX idx_fse_student (student_id, created_at),
  INDEX idx_fse_type (event_type, created_at),
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Global defaults live in admin_settings (keys prefixed face_). Seeded OFF so that
-- installing this migration changes nothing until an admin opts in.
INSERT IGNORE INTO admin_settings (setting_key, setting_value) VALUES
  ('face_global_enabled', '0'),
  ('face_camera_enabled', '1'),
  ('face_matching_enabled', '1'),
  ('face_periodic_enabled', '1'),
  ('face_default_interval_minutes', '10'),
  ('face_match_threshold', '0.50'),
  ('face_max_attempts', '3'),
  ('face_session_ttl_minutes', '10'),
  ('face_store_snapshots', '0'),
  ('face_retention_days', '365'),
  ('face_log_retention_days', '180'),
  ('face_manual_review_contact', '');
