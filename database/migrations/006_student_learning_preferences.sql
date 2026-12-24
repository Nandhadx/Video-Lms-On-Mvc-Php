-- Student accessibility preferences for local question narration and popup sounds.
-- Existing databases: run once with the application's database selected.
CREATE TABLE IF NOT EXISTS student_learning_preferences (
  student_id INT UNSIGNED PRIMARY KEY,
  read_questions_aloud TINYINT(1) NOT NULL DEFAULT 0,
  question_popup_sound TINYINT(1) NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
