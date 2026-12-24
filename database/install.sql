-- Video LMS schema (MySQL 8+, InnoDB, utf8mb4). All video timestamps are stored in SECONDS.
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
CREATE DATABASE IF NOT EXISTS video_lms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE video_lms;

-- ===================== Users & access =====================
CREATE TABLE roles (
  id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(60) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE permissions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(80) NOT NULL UNIQUE,
  description VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE role_permissions (
  role_id TINYINT UNSIGNED NOT NULL,
  permission_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
  FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role_id TINYINT UNSIGNED NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
  approval_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved',
  approved_by INT UNSIGNED NULL,
  approved_at DATETIME NULL,
  created_by INT UNSIGNED NULL,               -- who created the account (admin/instructor), NULL for self-registration
  email_verified_at DATETIME NULL,
  last_login_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  INDEX idx_users_role_status (role_id, status, approval_status),
  FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB;

CREATE TABLE instructor_students (          -- which students an instructor manages
  instructor_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (instructor_id, student_id),
  FOREIGN KEY (instructor_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE user_profiles (
  user_id INT UNSIGNED PRIMARY KEY,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NOT NULL,
  phone VARCHAR(30) NULL,
  date_of_birth DATE NULL,
  profile_image VARCHAR(255) NULL,
  qualification VARCHAR(150) NULL,
  bio TEXT NULL,
  address VARCHAR(500) NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE student_learning_preferences (
  student_id INT UNSIGNED PRIMARY KEY,
  read_questions_aloud TINYINT(1) NOT NULL DEFAULT 0,
  question_popup_sound TINYINT(1) NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE user_documents (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE user_social_profiles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  platform VARCHAR(40) NOT NULL,
  url VARCHAR(255) NOT NULL,
  UNIQUE KEY uq_user_platform (user_id, platform),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  was_successful TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_la_email (email, attempted_at),
  INDEX idx_la_ip (ip_address, attempted_at)
) ENGINE=InnoDB;

CREATE TABLE password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,           -- store SHA-256 of the emailed token, never the token
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pr_token (token_hash),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ===================== Categories =====================
CREATE TABLE course_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  parent_id INT UNSIGNED NULL,
  name VARCHAR(150) NOT NULL,
  slug VARCHAR(160) NOT NULL UNIQUE,
  description TEXT NULL,
  image VARCHAR(255) NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  FOREIGN KEY (parent_id) REFERENCES course_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE lesson_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  slug VARCHAR(160) NOT NULL UNIQUE,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE question_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  slug VARCHAR(160) NOT NULL UNIQUE,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ===================== Courses =====================
CREATE TABLE courses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  instructor_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NULL,
  title VARCHAR(200) NOT NULL,
  slug VARCHAR(220) NOT NULL UNIQUE,
  short_description VARCHAR(500) NULL,
  description MEDIUMTEXT NULL,
  featured_image VARCHAR(255) NULL,
  thumbnail VARCHAR(255) NULL,
  level ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
  class_qualification VARCHAR(150) NULL,
  is_free TINYINT(1) NOT NULL DEFAULT 0,
  price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  discount_price DECIMAL(10,2) NULL,
  duration_minutes INT UNSIGNED NOT NULL DEFAULT 0,
  language VARCHAR(40) NOT NULL DEFAULT 'English',
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  learning_outcomes TEXT NULL,
  seo_title VARCHAR(200) NULL,
  seo_description VARCHAR(320) NULL,
  approval_status ENUM('draft','pending','approved','rejected','changes_requested') NOT NULL DEFAULT 'draft',
  approval_note VARCHAR(500) NULL,
  publish_status ENUM('unpublished','published') NOT NULL DEFAULT 'unpublished',
  published_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  INDEX idx_courses_listing (publish_status, approval_status, category_id),
  INDEX idx_courses_instructor (instructor_id),
  FULLTEXT KEY ft_courses (title, short_description),
  FOREIGN KEY (instructor_id) REFERENCES users(id),
  FOREIGN KEY (category_id) REFERENCES course_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE course_category_relations (
  course_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (course_id, category_id),
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  FOREIGN KEY (category_id) REFERENCES course_categories(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE course_instructors (          -- co-instructors beyond the owner
  course_id INT UNSIGNED NOT NULL,
  instructor_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (course_id, instructor_id),
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  FOREIGN KEY (instructor_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ===================== Lessons =====================
CREATE TABLE lessons (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  created_by INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NULL,
  title VARCHAR(200) NOT NULL,
  slug VARCHAR(220) NOT NULL UNIQUE,
  short_description VARCHAR(500) NULL,
  description MEDIUMTEXT NULL,
  featured_image VARCHAR(255) NULL,
  video_provider ENUM('youtube','vimeo','mp4') NOT NULL DEFAULT 'mp4',
  video_url VARCHAR(4096) NOT NULL,
  video_external_id VARCHAR(100) NULL,       -- parsed YouTube/Vimeo id
  video_duration_seconds INT UNSIGNED NOT NULL DEFAULT 0,
  level ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
  learning_notes MEDIUMTEXT NULL,
  min_watch_percent TINYINT UNSIGNED NOT NULL DEFAULT 90,   -- completion rule
  status ENUM('draft','published') NOT NULL DEFAULT 'draft',
  is_free_preview TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  INDEX idx_lessons_owner (created_by, status),
  FULLTEXT KEY ft_lessons (title, short_description),
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY (category_id) REFERENCES lesson_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE course_lessons (               -- pivot: lessons are reused, never duplicated
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id INT UNSIGNED NOT NULL,
  lesson_id INT UNSIGNED NOT NULL,
  section_title VARCHAR(150) NULL,
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  is_free_preview TINYINT(1) NOT NULL DEFAULT 0,
  is_required TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_course_lesson (course_id, lesson_id),
  INDEX idx_cl_order (course_id, sort_order),
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE lesson_resources (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lesson_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE lesson_notes (                 -- per-student private notes
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lesson_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  video_position_seconds INT UNSIGNED NULL,
  note TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ===================== Question bank =====================
CREATE TABLE question_types (
  id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(40) NOT NULL UNIQUE,          -- maps to a PHP handler class + JS renderer
  name VARCHAR(80) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE questions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  created_by INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NULL,
  type_id TINYINT UNSIGNED NOT NULL,
  title VARCHAR(500) NOT NULL,
  description TEXT NULL,
  difficulty ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  image VARCHAR(255) NULL,
  explanation TEXT NULL,
  learning_notes TEXT NULL,
  hint VARCHAR(500) NULL,
  success_message VARCHAR(500) NULL,
  failure_message VARCHAR(500) NULL,
  allow_multiple_answers TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('draft','published') NOT NULL DEFAULT 'draft',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  INDEX idx_q_filter (status, type_id, difficulty, category_id),
  FULLTEXT KEY ft_questions (title),
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY (category_id) REFERENCES question_categories(id) ON DELETE SET NULL,
  FOREIGN KEY (type_id) REFERENCES question_types(id)
) ENGINE=InnoDB;

CREATE TABLE question_options (             -- types 1-4 (text / image / both)
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question_id INT UNSIGNED NOT NULL,
  option_text VARCHAR(500) NULL,
  option_image VARCHAR(255) NULL,
  is_correct TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  INDEX idx_qo_question (question_id, sort_order),
  FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE question_hotspots (            -- type 5; coordinates are percentages (0-100) of image size
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question_id INT UNSIGNED NOT NULL,
  label VARCHAR(150) NULL,
  shape ENUM('rect','circle') NOT NULL DEFAULT 'rect',
  x DECIMAL(6,3) NOT NULL, y DECIMAL(6,3) NOT NULL,
  width DECIMAL(6,3) NULL, height DECIMAL(6,3) NULL, radius DECIMAL(6,3) NULL,
  is_correct TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE question_puzzle_pieces (       -- type 6; correct_position is the expected slot (1..n)
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question_id INT UNSIGNED NOT NULL,
  piece_text VARCHAR(300) NULL,
  piece_image VARCHAR(255) NULL,
  correct_position INT UNSIGNED NOT NULL,
  UNIQUE KEY uq_piece_pos (question_id, correct_position),
  FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE question_media (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question_id INT UNSIGNED NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  purpose ENUM('main','option','hotspot_base','puzzle','reference') NOT NULL DEFAULT 'main',
  FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE question_answers (             -- reference answer for types without options (e.g. draw rubric)
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  question_id INT UNSIGNED NOT NULL UNIQUE,
  answer_text TEXT NULL,
  requires_manual_review TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE lesson_questions (             -- THE TIMELINE CONFIG
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lesson_id INT UNSIGNED NOT NULL,
  question_id INT UNSIGNED NOT NULL,
  timestamp_seconds INT UNSIGNED NOT NULL,
  display_mode ENUM('popup','fullscreen','sidebar') NOT NULL DEFAULT 'popup',
  is_mandatory TINYINT(1) NOT NULL DEFAULT 1,
  pause_video TINYINT(1) NOT NULL DEFAULT 1,
  resume_after_answer TINYINT(1) NOT NULL DEFAULT 1,
  show_explanation TINYINT(1) NOT NULL DEFAULT 1,
  show_learning_notes TINYINT(1) NOT NULL DEFAULT 1,
  allow_retry TINYINT(1) NOT NULL DEFAULT 1,
  max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 3,   -- 0 = unlimited
  correct_feedback VARCHAR(500) NULL,
  incorrect_feedback VARCHAR(500) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_lesson_q_time (lesson_id, question_id, timestamp_seconds),
  INDEX idx_lq_timeline (lesson_id, timestamp_seconds),
  FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
  FOREIGN KEY (question_id) REFERENCES questions(id)
) ENGINE=InnoDB;

-- ===================== Plans & payments =====================
CREATE TABLE subscription_plans (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  slug VARCHAR(140) NOT NULL UNIQUE,
  description TEXT NULL,
  price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  billing_period ENUM('monthly','yearly','custom') NOT NULL DEFAULT 'monthly',
  duration_days INT UNSIGNED NOT NULL,
  course_access_type ENUM('unlimited','selected','limited') NOT NULL DEFAULT 'unlimited',
  course_access_limit INT UNSIGNED NULL,
  allow_premium_courses TINYINT(1) NOT NULL DEFAULT 1,
  allow_free_courses TINYINT(1) NOT NULL DEFAULT 1,
  allow_downloads TINYINT(1) NOT NULL DEFAULT 0,
  allow_certificates TINYINT(1) NOT NULL DEFAULT 1,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE subscription_features (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  plan_id INT UNSIGNED NOT NULL,
  feature_text VARCHAR(255) NOT NULL,
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (plan_id) REFERENCES subscription_plans(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE subscription_plan_courses (
  plan_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (plan_id, course_id),
  FOREIGN KEY (plan_id) REFERENCES subscription_plans(id) ON DELETE CASCADE,
  FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  payable_type ENUM('course','plan') NOT NULL,
  course_id INT UNSIGNED NULL,
  plan_id INT UNSIGNED NULL,
  amount DECIMAL(10,2) NOT NULL,              -- always computed server-side
  currency CHAR(3) NOT NULL DEFAULT 'INR',
  gateway VARCHAR(30) NOT NULL DEFAULT 'manual',
  status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  invoice_no VARCHAR(40) NULL UNIQUE,
  paid_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pay_student (student_id, status),
  FOREIGN KEY (student_id) REFERENCES users(id),
  FOREIGN KEY (course_id) REFERENCES courses(id),
  FOREIGN KEY (plan_id) REFERENCES subscription_plans(id)
) ENGINE=InnoDB;

CREATE TABLE payment_transactions (         -- raw gateway events, append-only
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payment_id INT UNSIGNED NOT NULL,
  gateway_reference VARCHAR(120) NULL,
  event VARCHAR(60) NOT NULL,
  status VARCHAR(30) NOT NULL,
  payload MEDIUMTEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_gateway_event (gateway_reference, event),   -- idempotent webhooks
  FOREIGN KEY (payment_id) REFERENCES payments(id)
) ENGINE=InnoDB;

CREATE TABLE student_subscriptions (        -- history is kept; a new row per purchase/renewal
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  plan_id INT UNSIGNED NOT NULL,
  payment_id INT UNSIGNED NULL,
  assigned_by INT UNSIGNED NULL,              -- set when admin assigns manually
  starts_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  status ENUM('active','expired','cancelled','upgraded') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ss_active (student_id, status, expires_at),
  FOREIGN KEY (student_id) REFERENCES users(id),
  FOREIGN KEY (plan_id) REFERENCES subscription_plans(id),
  FOREIGN KEY (payment_id) REFERENCES payments(id)
) ENGINE=InnoDB;

-- ===================== Enrollment & learning =====================
CREATE TABLE course_enrollments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NOT NULL,
  source ENUM('free','purchase','subscription','admin','instructor') NOT NULL,
  payment_id INT UNSIGNED NULL,
  assigned_by INT UNSIGNED NULL,
  status ENUM('active','cancelled','expired') NOT NULL DEFAULT 'active',
  enrolled_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_enrollment (student_id, course_id),         -- prevents duplicates
  INDEX idx_enr_course (course_id),
  FOREIGN KEY (student_id) REFERENCES users(id),
  FOREIGN KEY (course_id) REFERENCES courses(id),
  FOREIGN KEY (payment_id) REFERENCES payments(id)
) ENGINE=InnoDB;

CREATE TABLE course_reviews (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  course_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  review TEXT NULL,
  status ENUM('pending','approved','hidden') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_review (course_id, student_id),
  CONSTRAINT chk_rating CHECK (rating BETWEEN 1 AND 5),
  FOREIGN KEY (course_id) REFERENCES courses(id),
  FOREIGN KEY (student_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE student_lesson_progress (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  lesson_id INT UNSIGNED NOT NULL,
  last_position_seconds INT UNSIGNED NOT NULL DEFAULT 0,
  max_permitted_seconds INT UNSIGNED NOT NULL DEFAULT 0,   -- server-enforced furthest allowed point
  watched_seconds INT UNSIGNED NOT NULL DEFAULT 0,
  time_spent_seconds INT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('not_started','in_progress','completed') NOT NULL DEFAULT 'not_started',
  completed_at DATETIME NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_slp (student_id, lesson_id),
  FOREIGN KEY (student_id) REFERENCES users(id),
  FOREIGN KEY (lesson_id) REFERENCES lessons(id)
) ENGINE=InnoDB;

CREATE TABLE student_course_progress (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NOT NULL,
  completed_lessons INT UNSIGNED NOT NULL DEFAULT 0,
  total_lessons INT UNSIGNED NOT NULL DEFAULT 0,
  progress_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
  status ENUM('not_started','in_progress','completed') NOT NULL DEFAULT 'not_started',
  completed_at DATETIME NULL,
  UNIQUE KEY uq_scp (student_id, course_id),
  FOREIGN KEY (student_id) REFERENCES users(id),
  FOREIGN KEY (course_id) REFERENCES courses(id)
) ENGINE=InnoDB;

CREATE TABLE student_question_attempts (    -- append-only; one row per submission
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  lesson_question_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NULL,                -- course the answer was submitted through
  attempt_no TINYINT UNSIGNED NOT NULL,
  is_correct TINYINT(1) NOT NULL DEFAULT 0,
  needs_review TINYINT(1) NOT NULL DEFAULT 0,
  score DECIMAL(5,2) NULL,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  review_feedback VARCHAR(400) NULL,
  UNIQUE KEY uq_attempt (student_id, lesson_question_id, attempt_no),
  INDEX idx_sqa_review (needs_review, attempted_at),
  INDEX idx_sqa_course (course_id),
  INDEX idx_sqa_lookup (student_id, lesson_question_id, is_correct),
  FOREIGN KEY (student_id) REFERENCES users(id),
  FOREIGN KEY (lesson_question_id) REFERENCES lesson_questions(id)
) ENGINE=InnoDB;

CREATE TABLE student_question_responses (   -- what was actually submitted
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  attempt_id BIGINT UNSIGNED NOT NULL,
  option_id INT UNSIGNED NULL,
  hotspot_id INT UNSIGNED NULL,
  puzzle_order VARCHAR(255) NULL,              -- e.g. "3,1,2"
  drawing_path VARCHAR(255) NULL,
  response_text TEXT NULL,
  FOREIGN KEY (attempt_id) REFERENCES student_question_attempts(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE student_learning_activity (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NULL,
  lesson_id INT UNSIGNED NULL,
  activity ENUM('enrolled','lesson_started','lesson_completed','question_answered','course_completed','certificate_earned') NOT NULL,
  seconds_spent INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_sla (student_id, created_at),
  FOREIGN KEY (student_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE certificates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  certificate_no VARCHAR(40) NOT NULL UNIQUE,
  student_id INT UNSIGNED NOT NULL,
  course_id INT UNSIGNED NOT NULL,
  file_path VARCHAR(255) NULL,
  issued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cert (student_id, course_id),
  FOREIGN KEY (student_id) REFERENCES users(id),
  FOREIGN KEY (course_id) REFERENCES courses(id)
) ENGINE=InnoDB;

CREATE TABLE certificate_verifications (    -- public verification audit
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  certificate_id INT UNSIGNED NOT NULL,
  ip_address VARCHAR(45) NULL,
  verified_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (certificate_id) REFERENCES certificates(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ===================== System =====================
CREATE TABLE notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type VARCHAR(50) NOT NULL,
  title VARCHAR(200) NOT NULL,
  body VARCHAR(500) NULL,
  link VARCHAR(255) NULL,
  read_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  pushed_at DATETIME NULL,
  INDEX idx_notif (user_id, read_at),
  INDEX idx_notif_push (pushed_at, created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE push_subscriptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  endpoint VARCHAR(700) NOT NULL,
  endpoint_hash CHAR(64) NOT NULL UNIQUE,
  p256dh VARCHAR(100) NOT NULL,
  auth VARCHAR(32) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_push_user (user_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE contact_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(30) NULL,
  subject VARCHAR(200) NOT NULL,
  message TEXT NOT NULL,
  status ENUM('new','read','replied') NOT NULL DEFAULT 'new',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE admin_settings (
  setting_key VARCHAR(80) PRIMARY KEY,
  setting_value TEXT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE activity_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(50) NULL,
  entity_id INT UNSIGNED NULL,
  details TEXT NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_al (entity_type, entity_id),
  INDEX idx_al_user (user_id, created_at)
) ENGINE=InnoDB;

-- Face verification & anti-cheat (see migrations/005_face_verification.sql)

-- One reference face per student (reusable across courses ONLY where a matching
-- consent row exists in student_face_consents). The descriptor is AES-256-GCM
-- encrypted by the application; the raw 128-d vector is never stored in clear.
CREATE TABLE student_face_profiles (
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
CREATE TABLE student_face_consents (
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

CREATE TABLE course_face_settings (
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
CREATE TABLE face_verification_sessions (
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

CREATE TABLE face_verification_logs (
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
CREATE TABLE face_suspicious_events (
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

SET FOREIGN_KEY_CHECKS = 1;

-- VIDEO_LMS_SEED_START
USE video_lms;

INSERT IGNORE INTO roles (slug, name) VALUES ('admin','Administrator'),('instructor','Instructor'),('student','Student');

INSERT IGNORE INTO permissions (slug, description) VALUES
 ('users.manage','Manage instructors and students'),('instructors.approve','Approve instructor accounts'),
 ('courses.manage_all','Manage every course'),('courses.manage_own','Manage own courses'),('courses.approve','Approve and publish courses'),
 ('lessons.manage','Manage lessons'),('questions.manage','Manage questions'),
 ('plans.manage','Manage subscription plans'),('payments.view','View payments'),
 ('reports.view','View reports'),('settings.manage','Change settings');

-- admin: everything
INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT 1, id FROM permissions;
-- instructor
INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT 2, id FROM permissions
 WHERE slug IN ('courses.manage_own','lessons.manage','questions.manage','reports.view');

INSERT IGNORE INTO question_types (slug, name) VALUES
 ('text_options','Text with Options'),('image_text_options','Image with Text Options'),
 ('image_options','Image Options'),('text_image_options','Text and Image Options'),
 ('hotspot','Hotspot'),('puzzle','Puzzle'),('draw','Draw');

INSERT IGNORE INTO course_categories (name, slug, description) VALUES
 ('Technology','technology','Programming, data and IT'),('Business','business','Management and finance'),('Science','science','Natural sciences');
INSERT IGNORE INTO lesson_categories (name, slug) VALUES ('General','general'),('Tutorial','tutorial');
INSERT IGNORE INTO question_categories (name, slug) VALUES ('General Knowledge','general-knowledge'),('Concept Check','concept-check');

INSERT IGNORE INTO admin_settings (setting_key, setting_value) VALUES
 ('site_name','Video LMS'),('currency','INR'),
 ('instructor_courses_need_approval','1'),('instructor_questions_need_approval','0'),
 ('allow_instructor_paid_courses','1');

INSERT IGNORE INTO admin_settings (setting_key, setting_value) VALUES
 ('instructor_lessons_need_approval','0'),('allowed_video_providers','youtube,vimeo,mp4');


INSERT IGNORE INTO subscription_plans (name, slug, description, price, billing_period, duration_days, course_access_type, allow_premium_courses, allow_free_courses, allow_certificates, is_featured, status) VALUES
 ('Basic','basic','Access a limited set of paid courses for 30 days.', 499.00, 'monthly', 30, 'limited', 1, 1, 1, 0, 'active'),
 ('Pro','pro','Unlimited access to all published courses for 30 days.', 999.00, 'monthly', 30, 'unlimited', 1, 1, 1, 1, 'active'),
 ('Annual Pro','annual-pro','Full access for a year.', 9999.00, 'yearly', 365, 'unlimited', 1, 1, 1, 0, 'active');

UPDATE subscription_plans SET course_access_limit = 3 WHERE slug = 'basic';

INSERT INTO subscription_features (plan_id, feature_text, sort_order)
 SELECT id, 'Up to 3 paid courses', 0 FROM subscription_plans p WHERE p.slug='basic'
 AND NOT EXISTS (SELECT 1 FROM subscription_features f WHERE f.plan_id=p.id AND f.feature_text='Up to 3 paid courses');
INSERT INTO subscription_features (plan_id, feature_text, sort_order)
 SELECT id, 'Certificates included', 1 FROM subscription_plans p WHERE p.slug='basic'
 AND NOT EXISTS (SELECT 1 FROM subscription_features f WHERE f.plan_id=p.id AND f.feature_text='Certificates included');
INSERT INTO subscription_features (plan_id, feature_text, sort_order)
 SELECT id, 'Unlimited paid courses', 0 FROM subscription_plans p WHERE p.slug='pro'
 AND NOT EXISTS (SELECT 1 FROM subscription_features f WHERE f.plan_id=p.id AND f.feature_text='Unlimited paid courses');
INSERT INTO subscription_features (plan_id, feature_text, sort_order)
 SELECT id, 'Priority support', 1 FROM subscription_plans p WHERE p.slug='pro'
 AND NOT EXISTS (SELECT 1 FROM subscription_features f WHERE f.plan_id=p.id AND f.feature_text='Priority support');
INSERT INTO subscription_features (plan_id, feature_text, sort_order)
 SELECT id, 'Everything in Pro', 0 FROM subscription_plans p WHERE p.slug='annual-pro'
 AND NOT EXISTS (SELECT 1 FROM subscription_features f WHERE f.plan_id=p.id AND f.feature_text='Everything in Pro');
INSERT INTO subscription_features (plan_id, feature_text, sort_order)
 SELECT id, 'Best value yearly billing', 1 FROM subscription_plans p WHERE p.slug='annual-pro'
 AND NOT EXISTS (SELECT 1 FROM subscription_features f WHERE f.plan_id=p.id AND f.feature_text='Best value yearly billing');

INSERT IGNORE INTO admin_settings (setting_key, setting_value) VALUES
 ('contact_email','support@example.com'),('support_phone','');

-- ===================== Demo accounts =====================
-- Demo password for every demo account: Demo@123

INSERT IGNORE INTO users (role_id, email, password_hash, status, approval_status, approved_at)
SELECT r.id, 'admin@demolms.test',
       '$2y$12$JJQfeadE0bmFr/zF4BU.GuPaCrxW5gqP3FeE.sc/VcH7WNciFDWCm',
       'active', 'approved', NOW()
FROM roles r WHERE r.slug='admin';

INSERT IGNORE INTO users (role_id, email, password_hash, status, approval_status, approved_at)
SELECT r.id, 'instructor1@demolms.test',
       '$2y$12$JJQfeadE0bmFr/zF4BU.GuPaCrxW5gqP3FeE.sc/VcH7WNciFDWCm',
       'active', 'approved', NOW()
FROM roles r WHERE r.slug='instructor';

INSERT IGNORE INTO users (role_id, email, password_hash, status, approval_status, approved_at)
SELECT r.id, 'instructor2@demolms.test',
       '$2y$12$JJQfeadE0bmFr/zF4BU.GuPaCrxW5gqP3FeE.sc/VcH7WNciFDWCm',
       'active', 'approved', NOW()
FROM roles r WHERE r.slug='instructor';

INSERT IGNORE INTO users (role_id, email, password_hash, status, approval_status, approved_at)
SELECT r.id, 'student1@demolms.test',
       '$2y$12$JJQfeadE0bmFr/zF4BU.GuPaCrxW5gqP3FeE.sc/VcH7WNciFDWCm',
       'active', 'approved', NOW()
FROM roles r WHERE r.slug='student';

INSERT IGNORE INTO users (role_id, email, password_hash, status, approval_status, approved_at)
SELECT r.id, 'student2@demolms.test',
       '$2y$12$JJQfeadE0bmFr/zF4BU.GuPaCrxW5gqP3FeE.sc/VcH7WNciFDWCm',
       'active', 'approved', NOW()
FROM roles r WHERE r.slug='student';

INSERT IGNORE INTO users (role_id, email, password_hash, status, approval_status, approved_at)
SELECT r.id, 'student3@demolms.test',
       '$2y$12$JJQfeadE0bmFr/zF4BU.GuPaCrxW5gqP3FeE.sc/VcH7WNciFDWCm',
       'active', 'approved', NOW()
FROM roles r WHERE r.slug='student';

INSERT IGNORE INTO user_profiles (user_id, first_name, last_name, phone, qualification, bio)
SELECT id, 'Demo', 'Admin', NULL, NULL, 'Demo administrator account'
FROM users WHERE email='admin@demolms.test';

INSERT IGNORE INTO user_profiles (user_id, first_name, last_name, phone, qualification, bio)
SELECT id, 'Asha', 'Rao', '+91 9000000001', 'M.Tech Computer Science',
       'Technology instructor specializing in web development.'
FROM users WHERE email='instructor1@demolms.test';

INSERT IGNORE INTO user_profiles (user_id, first_name, last_name, phone, qualification, bio)
SELECT id, 'Vikram', 'Nair', '+91 9000000002', 'MBA',
       'Business instructor specializing in entrepreneurship.'
FROM users WHERE email='instructor2@demolms.test';

INSERT IGNORE INTO user_profiles (user_id, first_name, last_name, phone, qualification, bio)
SELECT id, 'Priya', 'Sharma', '+91 9000000011', NULL, 'Demo student'
FROM users WHERE email='student1@demolms.test';

INSERT IGNORE INTO user_profiles (user_id, first_name, last_name, phone, qualification, bio)
SELECT id, 'Rahul', 'Verma', '+91 9000000012', NULL, 'Demo student'
FROM users WHERE email='student2@demolms.test';

INSERT IGNORE INTO user_profiles (user_id, first_name, last_name, phone, qualification, bio)
SELECT id, 'Meera', 'Patel', '+91 9000000013', NULL, 'Demo student'
FROM users WHERE email='student3@demolms.test';

-- ===================== Demo courses =====================
INSERT IGNORE INTO courses (
  instructor_id, category_id, title, slug, short_description, description,
  level, is_free, price, discount_price, duration_minutes, language,
  is_featured, learning_outcomes, approval_status, publish_status, published_at
)
SELECT i.id, c.id,
       'Modern Web Development', 'modern-web-development',
       'Build responsive web applications with HTML, CSS, JavaScript and PHP.',
       'A practical introduction to full-stack web development.',
       'beginner', 0, 2499.00, 1999.00, 180, 'English', 1,
       'HTML and CSS fundamentals; JavaScript basics; PHP form handling',
       'approved', 'published', NOW()
FROM users i
JOIN roles r ON r.id=i.role_id AND r.slug='instructor'
JOIN course_categories c ON c.slug='technology'
WHERE i.email='instructor1@demolms.test';

INSERT IGNORE INTO courses (
  instructor_id, category_id, title, slug, short_description, description,
  level, is_free, price, discount_price, duration_minutes, language,
  is_featured, learning_outcomes, approval_status, publish_status, published_at
)
SELECT i.id, c.id,
       'Business Fundamentals', 'business-fundamentals',
       'Learn core business concepts, finance basics and strategy.',
       'A concise course for new founders and aspiring managers.',
       'beginner', 0, 1499.00, NULL, 120, 'English', 0,
       'Understand business models; read basic financial statements',
       'approved', 'published', NOW()
FROM users i
JOIN roles r ON r.id=i.role_id AND r.slug='instructor'
JOIN course_categories c ON c.slug='business'
WHERE i.email='instructor2@demolms.test';

INSERT IGNORE INTO courses (
  instructor_id, category_id, title, slug, short_description, description,
  level, is_free, price, discount_price, duration_minutes, language,
  is_featured, learning_outcomes, approval_status, publish_status, published_at
)
SELECT i.id, c.id,
       'Science Skills Starter', 'science-skills-starter',
       'Free demonstrations of scientific thinking and measurement.',
       'Explore observation, hypothesis testing and measurement fundamentals.',
       'beginner', 1, 0.00, NULL, 60, 'English', 0,
       'Describe scientific methods; interpret simple measurements',
       'approved', 'published', NOW()
FROM users i
JOIN roles r ON r.id=i.role_id AND r.slug='instructor'
JOIN course_categories c ON c.slug='science'
WHERE i.email='instructor1@demolms.test';

-- ===================== Demo lessons =====================
INSERT IGNORE INTO lessons (
  created_by, category_id, title, slug, short_description, description,
  video_provider, video_url, video_external_id, video_duration_seconds,
  level, learning_notes, status, is_free_preview
)
SELECT i.id, lc.id, 'HTML Structure Essentials', 'html-structure-essentials',
       'Learn semantic HTML and document structure.',
       'An introduction to semantic elements and accessible page structure.',
       'mp4', 'assets/videos/demo-black-screen-10min.mp4', NULL, 600,
       'beginner', 'Practice writing semantic page markup.', 'published', 1
FROM users i JOIN lesson_categories lc ON lc.slug='tutorial'
WHERE i.email='instructor1@demolms.test';

INSERT IGNORE INTO lessons (
  created_by, category_id, title, slug, short_description, description,
  video_provider, video_url, video_external_id, video_duration_seconds,
  level, learning_notes, status, is_free_preview
)
SELECT i.id, lc.id, 'Responsive CSS Layout', 'responsive-css-layout',
       'Create responsive layouts with modern CSS.',
       'Use flexbox and grid for responsive interfaces.',
       'mp4', 'assets/videos/demo-black-screen-10min.mp4', NULL, 600,
       'beginner', 'Build a mobile-first layout.', 'published', 0
FROM users i JOIN lesson_categories lc ON lc.slug='tutorial'
WHERE i.email='instructor1@demolms.test';

INSERT IGNORE INTO lessons (
  created_by, category_id, title, slug, short_description, description,
  video_provider, video_url, video_external_id, video_duration_seconds,
  level, learning_notes, status, is_free_preview
)
SELECT i.id, lc.id, 'Business Models Explained', 'business-models-explained',
       'Understand common business model patterns.',
       'Compare recurring, marketplace and product-led models.',
       'mp4', 'assets/videos/demo-black-screen-10min.mp4', NULL, 600,
       'beginner', 'Identify the main revenue mechanism.', 'published', 1
FROM users i JOIN lesson_categories lc ON lc.slug='general'
WHERE i.email='instructor2@demolms.test';

INSERT IGNORE INTO lessons (
  created_by, category_id, title, slug, short_description, description,
  video_provider, video_url, video_external_id, video_duration_seconds,
  level, learning_notes, status, is_free_preview
)
SELECT i.id, lc.id, 'Reading a Financial Statement', 'reading-a-financial-statement',
       'Interpret the basics of income, expense and cash.',
       'Learn a simple framework for reviewing financial statements.',
       'mp4', 'assets/videos/demo-black-screen-10min.mp4', NULL, 600,
       'intermediate', 'Practice identifying revenue and expenses.', 'published', 0
FROM users i JOIN lesson_categories lc ON lc.slug='general'
WHERE i.email='instructor2@demolms.test';

INSERT IGNORE INTO lessons (
  created_by, category_id, title, slug, short_description, description,
  video_provider, video_url, video_external_id, video_duration_seconds,
  level, learning_notes, status, is_free_preview
)
SELECT i.id, lc.id, 'The Scientific Method', 'the-scientific-method',
       'Observe, hypothesize, test and improve.',
       'A short demonstration of an evidence-based investigation.',
       'mp4', 'assets/videos/demo-black-screen-10min.mp4', NULL, 600,
       'beginner', 'Write a clear testable hypothesis.', 'published', 1
FROM users i JOIN lesson_categories lc ON lc.slug='general'
WHERE i.email='instructor1@demolms.test';

INSERT IGNORE INTO course_lessons (course_id, lesson_id, section_title, sort_order, is_free_preview, is_required)
SELECT c.id, l.id, 'Getting Started', 1, 1, 1
FROM courses c JOIN lessons l ON l.slug='html-structure-essentials'
WHERE c.slug='modern-web-development';

INSERT IGNORE INTO course_lessons (course_id, lesson_id, section_title, sort_order, is_free_preview, is_required)
SELECT c.id, l.id, 'Layouts', 2, 0, 1
FROM courses c JOIN lessons l ON l.slug='responsive-css-layout'
WHERE c.slug='modern-web-development';

INSERT IGNORE INTO course_lessons (course_id, lesson_id, section_title, sort_order, is_free_preview, is_required)
SELECT c.id, l.id, 'Business Models', 1, 1, 1
FROM courses c JOIN lessons l ON l.slug='business-models-explained'
WHERE c.slug='business-fundamentals';

INSERT IGNORE INTO course_lessons (course_id, lesson_id, section_title, sort_order, is_free_preview, is_required)
SELECT c.id, l.id, 'Finance Basics', 2, 0, 1
FROM courses c JOIN lessons l ON l.slug='reading-a-financial-statement'
WHERE c.slug='business-fundamentals';

INSERT IGNORE INTO course_lessons (course_id, lesson_id, section_title, sort_order, is_free_preview, is_required)
SELECT c.id, l.id, 'Core Concepts', 1, 1, 1
FROM courses c JOIN lessons l ON l.slug='the-scientific-method'
WHERE c.slug='science-skills-starter';

-- Keep each demo lesson attached only to its intended course.
DELETE cl
FROM course_lessons cl
JOIN courses c ON c.id=cl.course_id
JOIN lessons l ON l.id=cl.lesson_id
WHERE (c.slug='modern-web-development' AND l.slug='the-scientific-method')
   OR (c.slug='science-skills-starter' AND l.slug<> 'the-scientific-method');

-- ===================== Demo payments and enrollments =====================
INSERT IGNORE INTO payments (
  student_id, payable_type, course_id, plan_id, amount, currency, gateway,
  status, invoice_no, paid_at, created_at
)
SELECT s.id, 'course', c.id, NULL, 1999.00, 'INR', 'manual',
       'paid', 'DEMO-PAY-0001', DATE_SUB(NOW(), INTERVAL 12 DAY),
       DATE_SUB(NOW(), INTERVAL 12 DAY)
FROM users s JOIN courses c ON c.slug='modern-web-development'
WHERE s.email='student1@demolms.test';

INSERT IGNORE INTO payments (
  student_id, payable_type, course_id, plan_id, amount, currency, gateway,
  status, invoice_no, paid_at, created_at
)
SELECT s.id, 'plan', NULL, p.id, 999.00, 'INR', 'manual',
       'paid', 'DEMO-PAY-0002', DATE_SUB(NOW(), INTERVAL 6 DAY),
       DATE_SUB(NOW(), INTERVAL 6 DAY)
FROM users s JOIN subscription_plans p ON p.slug='pro'
WHERE s.email='student2@demolms.test';

INSERT IGNORE INTO course_enrollments (student_id, course_id, source, payment_id, status, enrolled_at)
SELECT s.id, c.id, 'purchase', pay.id, 'active', pay.paid_at
FROM users s
JOIN courses c ON c.slug='modern-web-development'
JOIN payments pay ON pay.invoice_no='DEMO-PAY-0001'
WHERE s.email='student1@demolms.test';

INSERT IGNORE INTO course_enrollments (student_id, course_id, source, payment_id, status, enrolled_at)
SELECT s.id, c.id, 'subscription', pay.id, 'active', pay.paid_at
FROM users s
JOIN courses c ON c.slug='business-fundamentals'
JOIN payments pay ON pay.invoice_no='DEMO-PAY-0002'
WHERE s.email='student2@demolms.test';

INSERT IGNORE INTO course_enrollments (student_id, course_id, source, status, enrolled_at)
SELECT s.id, c.id, 'free', 'active', DATE_SUB(NOW(), INTERVAL 3 DAY)
FROM users s JOIN courses c ON c.slug='science-skills-starter'
WHERE s.email='student3@demolms.test';

INSERT INTO student_subscriptions (
  student_id, plan_id, payment_id, starts_at, expires_at, status, created_at
)
SELECT s.id, p.id, pay.id, pay.paid_at, DATE_ADD(pay.paid_at, INTERVAL p.duration_days DAY),
       'active', pay.paid_at
FROM users s
JOIN subscription_plans p ON p.slug='pro'
JOIN payments pay ON pay.invoice_no='DEMO-PAY-0002'
WHERE s.email='student2@demolms.test'
  AND NOT EXISTS (
    SELECT 1 FROM student_subscriptions ss
    WHERE ss.student_id=s.id AND ss.payment_id=pay.id
  );

-- ===================== Demo progress and reviews =====================
INSERT IGNORE INTO student_lesson_progress (
  student_id, lesson_id, last_position_seconds, max_permitted_seconds,
  watched_seconds, time_spent_seconds, status, completed_at
)
SELECT s.id, l.id, 180, 180, 180, 180, 'completed', DATE_SUB(NOW(), INTERVAL 10 DAY)
FROM users s JOIN lessons l ON l.slug='html-structure-essentials'
WHERE s.email='student1@demolms.test';

INSERT IGNORE INTO student_lesson_progress (
  student_id, lesson_id, last_position_seconds, max_permitted_seconds,
  watched_seconds, time_spent_seconds, status, completed_at
)
SELECT s.id, l.id, 120, 180, 120, 150, 'in_progress', NULL
FROM users s JOIN lessons l ON l.slug='responsive-css-layout'
WHERE s.email='student1@demolms.test';

INSERT IGNORE INTO student_course_progress (
  student_id, course_id, completed_lessons, total_lessons, progress_percent,
  status, completed_at
)
SELECT s.id, c.id, 1, 2, 50.00, 'in_progress', NULL
FROM users s JOIN courses c ON c.slug='modern-web-development'
WHERE s.email='student1@demolms.test';

INSERT IGNORE INTO course_reviews (course_id, student_id, rating, review, status, created_at)
SELECT c.id, s.id, 5, 'Clear examples and practical lessons.', 'approved',
       DATE_SUB(NOW(), INTERVAL 8 DAY)
FROM courses c JOIN users s ON s.email='student1@demolms.test'
WHERE c.slug='modern-web-development';

INSERT IGNORE INTO course_reviews (course_id, student_id, rating, review, status, created_at)
SELECT c.id, s.id, 4, 'Useful introduction to business fundamentals.', 'approved',
       DATE_SUB(NOW(), INTERVAL 4 DAY)
FROM courses c JOIN users s ON s.email='student2@demolms.test'
WHERE c.slug='business-fundamentals';

INSERT IGNORE INTO certificates (certificate_no, student_id, course_id, issued_at)
SELECT 'DEMO-CERT-001', s.id, c.id, DATE_SUB(NOW(), INTERVAL 2 DAY)
FROM users s JOIN courses c ON c.slug='modern-web-development'
WHERE s.email='student1@demolms.test';

INSERT IGNORE INTO contact_messages (name, email, phone, subject, message, status, created_at)
SELECT 'Demo Visitor', 'visitor@example.test', NULL, 'Course information',
       'I would like to know more about the group learning options.',
       'new', DATE_SUB(NOW(), INTERVAL 1 DAY)
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM contact_messages
  WHERE email='visitor@example.test' AND subject='Course information'
);

-- ===================== Demo questions and timeline gates =====================
INSERT INTO questions (
  created_by, category_id, type_id, title, description, difficulty,
  explanation, learning_notes, hint, success_message, failure_message,
  allow_multiple_answers, status
)
SELECT i.id, qc.id, qt.id,
       'Which HTML element represents the main content of a document?',
       'Choose the semantic element intended for the page main content.',
       'low',
       'The main element represents the dominant content of the body.',
       'Use semantic elements before generic div elements.',
       'Look for the element that should contain the central page content.',
       'Correct! main improves document structure.',
       'main is the best fit for the page main content.',
       0, 'published'
FROM users i
JOIN roles r ON r.id=i.role_id AND r.slug='instructor'
JOIN question_categories qc ON qc.slug='concept-check'
JOIN question_types qt ON qt.slug='text_options'
WHERE i.email='instructor1@demolms.test'
  AND NOT EXISTS (
    SELECT 1 FROM questions q WHERE q.title='Which HTML element represents the main content of a document?'
  );

INSERT IGNORE INTO question_options (question_id, option_text, is_correct, sort_order)
SELECT q.id, 'header', 0, 1 FROM questions q
WHERE q.title='Which HTML element represents the main content of a document?'
  AND NOT EXISTS (SELECT 1 FROM question_options o WHERE o.question_id=q.id AND o.option_text='header');
INSERT IGNORE INTO question_options (question_id, option_text, is_correct, sort_order)
SELECT q.id, 'main', 1, 2 FROM questions q
WHERE q.title='Which HTML element represents the main content of a document?'
  AND NOT EXISTS (SELECT 1 FROM question_options o WHERE o.question_id=q.id AND o.option_text='main');
INSERT IGNORE INTO question_options (question_id, option_text, is_correct, sort_order)
SELECT q.id, 'footer', 0, 3 FROM questions q
WHERE q.title='Which HTML element represents the main content of a document?'
  AND NOT EXISTS (SELECT 1 FROM question_options o WHERE o.question_id=q.id AND o.option_text='footer');
INSERT IGNORE INTO question_options (question_id, option_text, is_correct, sort_order)
SELECT q.id, 'aside', 0, 4 FROM questions q
WHERE q.title='Which HTML element represents the main content of a document?'
  AND NOT EXISTS (SELECT 1 FROM question_options o WHERE o.question_id=q.id AND o.option_text='aside');

INSERT INTO questions (
  created_by, category_id, type_id, title, description, difficulty,
  explanation, learning_notes, hint, success_message, failure_message,
  allow_multiple_answers, status
)
SELECT i.id, qc.id, qt.id,
       'Arrange the responsive CSS workflow',
       'Put these responsive workflow steps in a practical order.',
       'medium',
       'A mobile-first implementation starts with small screens, then expands with media queries.',
       'Use clear breakpoints and test real widths.',
       'Start with the smallest layout.',
       'Excellent workflow.',
       'Reorder the pieces to follow a mobile-first workflow.',
       0, 'published'
FROM users i
JOIN roles r ON r.id=i.role_id AND r.slug='instructor'
JOIN question_categories qc ON qc.slug='concept-check'
JOIN question_types qt ON qt.slug='puzzle'
WHERE i.email='instructor1@demolms.test'
  AND NOT EXISTS (
    SELECT 1 FROM questions q WHERE q.title='Arrange the responsive CSS workflow'
  );

INSERT IGNORE INTO question_puzzle_pieces (question_id, piece_text, correct_position)
SELECT q.id, 'Create the mobile layout', 1
FROM questions q WHERE q.title='Arrange the responsive CSS workflow'
  AND NOT EXISTS (SELECT 1 FROM question_puzzle_pieces p WHERE p.question_id=q.id AND p.piece_text='Create the mobile layout');
INSERT IGNORE INTO question_puzzle_pieces (question_id, piece_text, correct_position)
SELECT q.id, 'Test with realistic screen sizes', 2
FROM questions q WHERE q.title='Arrange the responsive CSS workflow'
  AND NOT EXISTS (SELECT 1 FROM question_puzzle_pieces p WHERE p.question_id=q.id AND p.piece_text='Test with realistic screen sizes');
INSERT IGNORE INTO question_puzzle_pieces (question_id, piece_text, correct_position)
SELECT q.id, 'Add media queries for larger screens', 3
FROM questions q WHERE q.title='Arrange the responsive CSS workflow'
  AND NOT EXISTS (SELECT 1 FROM question_puzzle_pieces p WHERE p.question_id=q.id AND p.piece_text='Add media queries for larger screens');
INSERT IGNORE INTO question_puzzle_pieces (question_id, piece_text, correct_position)
SELECT q.id, 'Refine spacing and typography', 4
FROM questions q WHERE q.title='Arrange the responsive CSS workflow'
  AND NOT EXISTS (SELECT 1 FROM question_puzzle_pieces p WHERE p.question_id=q.id AND p.piece_text='Refine spacing and typography');

INSERT INTO questions (
  created_by, category_id, type_id, title, description, difficulty,
  explanation, learning_notes, hint, success_message, failure_message,
  allow_multiple_answers, status
)
SELECT i.id, qc.id, qt.id,
       'What is the main purpose of a business model?',
       'Select the statement that best describes a business model.',
       'low',
       'A business model explains how an organization creates, delivers and captures value.',
       'Separate the business model from the sales plan.',
       'Think about value, customers and revenue together.',
       'Correct! That is the central idea.',
       'A business model covers value creation and revenue, not only advertising.',
       0, 'published'
FROM users i
JOIN roles r ON r.id=i.role_id AND r.slug='instructor'
JOIN question_categories qc ON qc.slug='general-knowledge'
JOIN question_types qt ON qt.slug='text_options'
WHERE i.email='instructor2@demolms.test'
  AND NOT EXISTS (
    SELECT 1 FROM questions q WHERE q.title='What is the main purpose of a business model?'
  );

INSERT IGNORE INTO question_options (question_id, option_text, is_correct, sort_order)
SELECT q.id, 'To create and capture customer value', 1, 1
FROM questions q WHERE q.title='What is the main purpose of a business model?'
  AND NOT EXISTS (SELECT 1 FROM question_options o WHERE o.question_id=q.id AND o.option_text='To create and capture customer value');
INSERT IGNORE INTO question_options (question_id, option_text, is_correct, sort_order)
SELECT q.id, 'To replace all financial planning', 0, 2
FROM questions q WHERE q.title='What is the main purpose of a business model?'
  AND NOT EXISTS (SELECT 1 FROM question_options o WHERE o.question_id=q.id AND o.option_text='To replace all financial planning');
INSERT IGNORE INTO question_options (question_id, option_text, is_correct, sort_order)
SELECT q.id, 'To eliminate customer feedback', 0, 3
FROM questions q WHERE q.title='What is the main purpose of a business model?'
  AND NOT EXISTS (SELECT 1 FROM question_options o WHERE o.question_id=q.id AND o.option_text='To eliminate customer feedback');

INSERT INTO questions (
  created_by, category_id, type_id, title, description, difficulty,
  explanation, learning_notes, hint, success_message, failure_message,
  allow_multiple_answers, status
)
SELECT i.id, qc.id, qt.id,
       'Which item represents revenue?',
       'Choose the financial statement item that represents customer income.',
       'medium',
       'Revenue is income earned from customer sales before expenses.',
       'Read revenue and expenses separately.',
       'It usually appears near the top of an income statement.',
       'Correct!',
       'Try again and look for customer sales income.',
       0, 'published'
FROM users i
JOIN roles r ON r.id=i.role_id AND r.slug='instructor'
JOIN question_categories qc ON qc.slug='concept-check'
JOIN question_types qt ON qt.slug='text_options'
WHERE i.email='instructor2@demolms.test'
  AND NOT EXISTS (
    SELECT 1 FROM questions q WHERE q.title='Which item represents revenue?'
  );

INSERT IGNORE INTO question_options (question_id, option_text, is_correct, sort_order)
SELECT q.id, 'Customer sales', 1, 1
FROM questions q WHERE q.title='Which item represents revenue?'
  AND NOT EXISTS (SELECT 1 FROM question_options o WHERE o.question_id=q.id AND o.option_text='Customer sales');
INSERT IGNORE INTO question_options (question_id, option_text, is_correct, sort_order)
SELECT q.id, 'Office rent', 0, 2
FROM questions q WHERE q.title='Which item represents revenue?'
  AND NOT EXISTS (SELECT 1 FROM question_options o WHERE o.question_id=q.id AND o.option_text='Office rent');
INSERT IGNORE INTO question_options (question_id, option_text, is_correct, sort_order)
SELECT q.id, 'Loan repayment', 0, 3
FROM questions q WHERE q.title='Which item represents revenue?'
  AND NOT EXISTS (SELECT 1 FROM question_options o WHERE o.question_id=q.id AND o.option_text='Loan repayment');

INSERT INTO questions (
  created_by, category_id, type_id, title, description, difficulty,
  explanation, learning_notes, hint, success_message, failure_message,
  allow_multiple_answers, status
)
SELECT i.id, qc.id, qt.id,
       'Sketch the scientific method',
       'Draw a simple four-step flow from observation to conclusion.',
       'medium',
       'A strong response includes observation, hypothesis, testing and conclusion.',
       'Keep labels short and use arrows.',
       'Begin with an observation.',
       'Your response was submitted.',
       'Please add more of the experimental cycle.',
       0, 'published'
FROM users i
JOIN roles r ON r.id=i.role_id AND r.slug='instructor'
JOIN question_categories qc ON qc.slug='concept-check'
JOIN question_types qt ON qt.slug='draw'
WHERE i.email='instructor1@demolms.test'
  AND NOT EXISTS (
    SELECT 1 FROM questions q WHERE q.title='Sketch the scientific method'
  );

INSERT IGNORE INTO question_answers (question_id, answer_text, requires_manual_review)
SELECT q.id,
       '<!--canvas:800,500-->A complete drawing should show observation, hypothesis, test and conclusion.',
       1
FROM questions q WHERE q.title='Sketch the scientific method';

-- Timeline attachments
INSERT IGNORE INTO lesson_questions (
  lesson_id, question_id, timestamp_seconds, display_mode, is_mandatory,
  pause_video, resume_after_answer, show_explanation, show_learning_notes,
  allow_retry, max_attempts, correct_feedback, incorrect_feedback, is_active
)
SELECT l.id, q.id, 60, 'popup', 1, 1, 1, 1, 1, 1, 3,
       'Correct! You identified semantic main content.',
       'Review the semantic meaning of the element.',
       1
FROM lessons l JOIN questions q ON q.title='Which HTML element represents the main content of a document?'
WHERE l.slug='html-structure-essentials';

INSERT IGNORE INTO lesson_questions (
  lesson_id, question_id, timestamp_seconds, display_mode, is_mandatory,
  pause_video, resume_after_answer, show_explanation, show_learning_notes,
  allow_retry, max_attempts, correct_feedback, incorrect_feedback, is_active
)
SELECT l.id, q.id, 120, 'fullscreen', 1, 1, 1, 1, 1, 1, 3,
       'Responsive workflow completed.',
       'Arrange the steps in mobile-first order.',
       1
FROM lessons l JOIN questions q ON q.title='Arrange the responsive CSS workflow'
WHERE l.slug='responsive-css-layout';

INSERT IGNORE INTO lesson_questions (
  lesson_id, question_id, timestamp_seconds, display_mode, is_mandatory,
  pause_video, resume_after_answer, show_explanation, show_learning_notes,
  allow_retry, max_attempts, correct_feedback, incorrect_feedback, is_active
)
SELECT l.id, q.id, 90, 'popup', 1, 1, 1, 1, 1, 1, 3,
       'Correct!',
       'Revisit the definition of a business model.',
       1
FROM lessons l JOIN questions q ON q.title='What is the main purpose of a business model?'
WHERE l.slug='business-models-explained';

INSERT IGNORE INTO lesson_questions (
  lesson_id, question_id, timestamp_seconds, display_mode, is_mandatory,
  pause_video, resume_after_answer, show_explanation, show_learning_notes,
  allow_retry, max_attempts, correct_feedback, incorrect_feedback, is_active
)
SELECT l.id, q.id, 150, 'popup', 1, 1, 1, 1, 1, 1, 3,
       'Correct!',
       'Revenue is customer sales income.',
       1
FROM lessons l JOIN questions q ON q.title='Which item represents revenue?'
WHERE l.slug='reading-a-financial-statement';

INSERT IGNORE INTO lesson_questions (
  lesson_id, question_id, timestamp_seconds, display_mode, is_mandatory,
  pause_video, resume_after_answer, show_explanation, show_learning_notes,
  allow_retry, max_attempts, correct_feedback, incorrect_feedback, is_active
)
SELECT l.id, q.id, 75, 'sidebar', 1, 1, 1, 1, 1, 1, 3,
       'Scientific method drawing submitted.',
       'Include observation, hypothesis, test and conclusion.',
       1
FROM lessons l JOIN questions q ON q.title='Sketch the scientific method'
WHERE l.slug='the-scientific-method';

-- Keep demo timeline links exact after repeated seed imports.
DELETE lq
FROM lesson_questions lq
JOIN lessons l ON l.id=lq.lesson_id
JOIN questions q ON q.id=lq.question_id
WHERE (l.slug='html-structure-essentials' AND q.title<> 'Which HTML element represents the main content of a document?')
   OR (l.slug='responsive-css-layout' AND q.title<> 'Arrange the responsive CSS workflow')
   OR (l.slug='business-models-explained' AND q.title<> 'What is the main purpose of a business model?')
   OR (l.slug='reading-a-financial-statement' AND q.title<> 'Which item represents revenue?')
   OR (l.slug='the-scientific-method' AND q.title<> 'Sketch the scientific method');

DELETE lq
FROM lesson_questions lq
JOIN lessons l ON l.id=lq.lesson_id
JOIN questions q ON q.id=lq.question_id
WHERE NOT EXISTS (SELECT 1 FROM student_question_attempts a WHERE a.lesson_question_id=lq.id)
  AND (
    (l.slug='html-structure-essentials' AND q.title='Which HTML element represents the main content of a document?' AND lq.timestamp_seconds<>60)
    OR (l.slug='responsive-css-layout' AND q.title='Arrange the responsive CSS workflow' AND lq.timestamp_seconds<>120)
    OR (l.slug='business-models-explained' AND q.title='What is the main purpose of a business model?' AND lq.timestamp_seconds<>90)
    OR (l.slug='reading-a-financial-statement' AND q.title='Which item represents revenue?' AND lq.timestamp_seconds<>150)
    OR (l.slug='the-scientific-method' AND q.title='Sketch the scientific method' AND lq.timestamp_seconds<>75)
  );

UPDATE lesson_questions lq
JOIN lessons l ON l.id=lq.lesson_id
JOIN questions q ON q.id=lq.question_id
SET lq.timestamp_seconds=60
WHERE l.slug='html-structure-essentials'
  AND q.title='Which HTML element represents the main content of a document?';

UPDATE lesson_questions lq
JOIN lessons l ON l.id=lq.lesson_id
JOIN questions q ON q.id=lq.question_id
SET lq.timestamp_seconds=120
WHERE l.slug='responsive-css-layout'
  AND q.title='Arrange the responsive CSS workflow';

UPDATE lesson_questions lq
JOIN lessons l ON l.id=lq.lesson_id
JOIN questions q ON q.id=lq.question_id
SET lq.timestamp_seconds=90
WHERE l.slug='business-models-explained'
  AND q.title='What is the main purpose of a business model?';

UPDATE lesson_questions lq
JOIN lessons l ON l.id=lq.lesson_id
JOIN questions q ON q.id=lq.question_id
SET lq.timestamp_seconds=150
WHERE l.slug='reading-a-financial-statement'
  AND q.title='Which item represents revenue?';

UPDATE lesson_questions lq
JOIN lessons l ON l.id=lq.lesson_id
JOIN questions q ON q.id=lq.question_id
SET lq.timestamp_seconds=75
WHERE l.slug='the-scientific-method'
  AND q.title='Sketch the scientific method';

-- ===================== Demo student question attempts =====================
INSERT IGNORE INTO student_question_attempts (
  student_id, lesson_question_id, attempt_no, is_correct, needs_review, score, attempted_at
)
SELECT s.id, lq.id, 1, 1, 0, 100.00, DATE_SUB(NOW(), INTERVAL 10 DAY)
FROM users s
JOIN lessons l ON l.slug='html-structure-essentials'
JOIN lesson_questions lq ON lq.lesson_id=l.id
JOIN questions q ON q.id=lq.question_id
WHERE s.email='student1@demolms.test'
  AND q.title='Which HTML element represents the main content of a document?';

INSERT IGNORE INTO student_question_responses (attempt_id, option_id)
SELECT a.id, qo.id
FROM student_question_attempts a
JOIN student_question_attempts all_a ON all_a.id=a.id
JOIN lessons l ON l.slug='html-structure-essentials'
JOIN lesson_questions lq ON lq.id=a.lesson_question_id AND lq.lesson_id=l.id
JOIN questions q ON q.id=lq.question_id
JOIN question_options qo ON qo.question_id=q.id AND qo.is_correct=1
JOIN users s ON s.id=a.student_id
WHERE s.email='student1@demolms.test'
  AND q.title='Which HTML element represents the main content of a document?'
  AND NOT EXISTS (
    SELECT 1 FROM student_question_responses r
    WHERE r.attempt_id=a.id
  );

INSERT IGNORE INTO student_question_attempts (
  student_id, lesson_question_id, attempt_no, is_correct, needs_review, score, attempted_at
)
SELECT s.id, lq.id, 1, 1, 0, 100.00, DATE_SUB(NOW(), INTERVAL 9 DAY)
FROM users s
JOIN lessons l ON l.slug='responsive-css-layout'
JOIN lesson_questions lq ON lq.lesson_id=l.id
JOIN questions q ON q.id=lq.question_id
WHERE s.email='student1@demolms.test'
  AND q.title='Arrange the responsive CSS workflow';

INSERT IGNORE INTO student_question_responses (attempt_id, puzzle_order)
SELECT a.id,
       CONCAT_WS(',', p1.id, p2.id, p3.id, p4.id)
FROM student_question_attempts a
JOIN lessons l ON l.slug='responsive-css-layout'
JOIN lesson_questions lq ON lq.id=a.lesson_question_id AND lq.lesson_id=l.id
JOIN questions q ON q.id=lq.question_id
JOIN users s ON s.id=a.student_id
JOIN question_puzzle_pieces p1 ON p1.question_id=q.id AND p1.correct_position=1
JOIN question_puzzle_pieces p2 ON p2.question_id=q.id AND p2.correct_position=2
JOIN question_puzzle_pieces p3 ON p3.question_id=q.id AND p3.correct_position=3
JOIN question_puzzle_pieces p4 ON p4.question_id=q.id AND p4.correct_position=4
WHERE s.email='student1@demolms.test'
  AND q.title='Arrange the responsive CSS workflow'
  AND NOT EXISTS (
    SELECT 1 FROM student_question_responses r
    WHERE r.attempt_id=a.id
  );

INSERT IGNORE INTO student_question_attempts (
  student_id, lesson_question_id, attempt_no, is_correct, needs_review, score, attempted_at
)
SELECT s.id, lq.id, 1, 1, 0, 100.00, DATE_SUB(NOW(), INTERVAL 5 DAY)
FROM users s
JOIN lessons l ON l.slug='business-models-explained'
JOIN lesson_questions lq ON lq.lesson_id=l.id
JOIN questions q ON q.id=lq.question_id
WHERE s.email='student2@demolms.test'
  AND q.title='What is the main purpose of a business model?';

INSERT IGNORE INTO student_question_responses (attempt_id, option_id)
SELECT a.id, qo.id
FROM student_question_attempts a
JOIN lessons l ON l.slug='business-models-explained'
JOIN lesson_questions lq ON lq.id=a.lesson_question_id AND lq.lesson_id=l.id
JOIN questions q ON q.id=lq.question_id
JOIN question_options qo ON qo.question_id=q.id AND qo.is_correct=1
JOIN users s ON s.id=a.student_id
WHERE s.email='student2@demolms.test'
  AND q.title='What is the main purpose of a business model?'
  AND NOT EXISTS (
    SELECT 1 FROM student_question_responses r
    WHERE r.attempt_id=a.id
  );

INSERT IGNORE INTO student_question_attempts (
  student_id, lesson_question_id, attempt_no, is_correct, needs_review, score, attempted_at
)
SELECT s.id, lq.id, 1, 1, 0, 100.00, DATE_SUB(NOW(), INTERVAL 3 DAY)
FROM users s
JOIN lessons l ON l.slug='the-scientific-method'
JOIN lesson_questions lq ON lq.lesson_id=l.id
JOIN questions q ON q.id=lq.question_id
WHERE s.email='student3@demolms.test'
  AND q.title='Sketch the scientific method';

-- Student 3 is a draw submission awaiting review, represented consistently as needs_review.
UPDATE student_question_attempts a
JOIN users s ON s.id=a.student_id
JOIN lesson_questions lq ON lq.id=a.lesson_question_id
JOIN lessons l ON l.id=lq.lesson_id
JOIN questions q ON q.id=lq.question_id
SET a.is_correct=0, a.needs_review=1, a.score=NULL
WHERE s.email='student3@demolms.test'
  AND l.slug='the-scientific-method'
  AND q.title='Sketch the scientific method';

INSERT IGNORE INTO student_question_responses (attempt_id, response_text)
SELECT a.id, 'Demo drawing submitted for instructor review: observation, hypothesis, test, conclusion.'
FROM student_question_attempts a
JOIN users s ON s.id=a.student_id
JOIN lesson_questions lq ON lq.id=a.lesson_question_id
JOIN lessons l ON l.id=lq.lesson_id
JOIN questions q ON q.id=lq.question_id
WHERE s.email='student3@demolms.test'
  AND l.slug='the-scientific-method'
  AND q.title='Sketch the scientific method'
  AND NOT EXISTS (
    SELECT 1 FROM student_question_responses r
    WHERE r.attempt_id=a.id
  );

-- ===================== Demo progress linked to lessons and questions =====================
INSERT IGNORE INTO student_lesson_progress (
  student_id, lesson_id, last_position_seconds, max_permitted_seconds,
  watched_seconds, time_spent_seconds, status, completed_at
)
SELECT s.id, l.id, 240, 240, 240, 240, 'completed', DATE_SUB(NOW(), INTERVAL 9 DAY)
FROM users s JOIN lessons l ON l.slug='responsive-css-layout'
WHERE s.email='student1@demolms.test';

INSERT IGNORE INTO student_lesson_progress (
  student_id, lesson_id, last_position_seconds, max_permitted_seconds,
  watched_seconds, time_spent_seconds, status, completed_at
)
SELECT s.id, l.id, 210, 210, 210, 210, 'completed', DATE_SUB(NOW(), INTERVAL 5 DAY)
FROM users s JOIN lessons l ON l.slug='business-models-explained'
WHERE s.email='student2@demolms.test';

UPDATE student_course_progress scp
JOIN users s ON s.id=scp.student_id
JOIN courses c ON c.id=scp.course_id
SET scp.completed_lessons=2, scp.total_lessons=2, scp.progress_percent=100.00,
    scp.status='completed', scp.completed_at=COALESCE(scp.completed_at, DATE_SUB(NOW(), INTERVAL 9 DAY))
WHERE s.email='student1@demolms.test'
  AND c.slug='modern-web-development';

UPDATE student_course_progress scp
JOIN users s ON s.id=scp.student_id
JOIN courses c ON c.id=scp.course_id
SET scp.completed_lessons=1, scp.total_lessons=2, scp.progress_percent=50.00,
    scp.status='in_progress', scp.completed_at=NULL
WHERE s.email='student2@demolms.test'
  AND c.slug='business-fundamentals';

INSERT IGNORE INTO student_course_progress (
  student_id, course_id, completed_lessons, total_lessons, progress_percent, status, completed_at
)
SELECT s.id, c.id, 1, 2, 50.00, 'in_progress', NULL
FROM users s JOIN courses c ON c.slug='business-fundamentals'
WHERE s.email='student2@demolms.test';

INSERT IGNORE INTO student_course_progress (
  student_id, course_id, completed_lessons, total_lessons, progress_percent, status, completed_at
)
SELECT s.id, c.id, 1, 1, 100.00, 'completed', DATE_SUB(NOW(), INTERVAL 2 DAY)
FROM users s JOIN courses c ON c.slug='science-skills-starter'
WHERE s.email='student3@demolms.test';

-- Recalculate every demo course from actual lesson and lesson-progress rows.
UPDATE student_course_progress scp
JOIN courses c ON c.id=scp.course_id
SET scp.total_lessons=(
        SELECT COUNT(*)
        FROM course_lessons cl
        JOIN lessons l ON l.id=cl.lesson_id
        WHERE cl.course_id=c.id AND cl.is_required=1
          AND l.deleted_at IS NULL AND l.status='published'
    ),
    scp.completed_lessons=(
        SELECT COUNT(*)
        FROM course_lessons cl
        JOIN lessons l ON l.id=cl.lesson_id
        JOIN student_lesson_progress slp ON slp.lesson_id=l.id
        WHERE cl.course_id=c.id AND cl.is_required=1
          AND l.deleted_at IS NULL AND l.status='published'
          AND slp.student_id=scp.student_id AND slp.status='completed'
    );

UPDATE student_course_progress scp
SET scp.progress_percent=CASE
        WHEN scp.total_lessons>0 THEN ROUND(100*scp.completed_lessons/scp.total_lessons,2)
        ELSE 0
    END,
    scp.status=CASE
        WHEN scp.completed_lessons<=0 THEN 'not_started'
        WHEN scp.completed_lessons>=scp.total_lessons THEN 'completed'
        ELSE 'in_progress'
    END,
    scp.completed_at=CASE
        WHEN scp.completed_lessons>=scp.total_lessons AND scp.total_lessons>0
        THEN COALESCE(scp.completed_at,NOW())
        ELSE NULL
    END;

INSERT IGNORE INTO student_lesson_progress (
  student_id, lesson_id, last_position_seconds, max_permitted_seconds,
  watched_seconds, time_spent_seconds, status, completed_at
)
SELECT s.id, l.id, 150, 150, 150, 150, 'completed', DATE_SUB(NOW(), INTERVAL 2 DAY)
FROM users s JOIN lessons l ON l.slug='the-scientific-method'
WHERE s.email='student3@demolms.test';

INSERT IGNORE INTO certificates (certificate_no, student_id, course_id, issued_at)
SELECT 'DEMO-CERT-003', s.id, c.id, DATE_SUB(NOW(), INTERVAL 2 DAY)
FROM users s JOIN courses c ON c.slug='science-skills-starter'
WHERE s.email='student3@demolms.test';
