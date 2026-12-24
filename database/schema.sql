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
