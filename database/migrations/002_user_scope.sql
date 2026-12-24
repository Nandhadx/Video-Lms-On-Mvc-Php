-- For databases created before Phase 3a
USE video_lms;
ALTER TABLE users ADD COLUMN created_by INT UNSIGNED NULL AFTER approved_at;
CREATE TABLE IF NOT EXISTS instructor_students (
  instructor_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (instructor_id, student_id),
  FOREIGN KEY (instructor_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
