-- Clean production seed for marketplace installations.
-- Adds application reference data only; it creates no users, courses, or media.

INSERT IGNORE INTO roles (slug, name) VALUES
  ('admin', 'Administrator'),
  ('instructor', 'Instructor'),
  ('student', 'Student');

INSERT IGNORE INTO permissions (slug, description) VALUES
  ('users.manage', 'Manage instructors and students'),
  ('instructors.approve', 'Approve instructor accounts'),
  ('courses.manage_all', 'Manage every course'),
  ('courses.manage_own', 'Manage own courses'),
  ('courses.approve', 'Approve and publish courses'),
  ('lessons.manage', 'Manage lessons'),
  ('questions.manage', 'Manage questions'),
  ('plans.manage', 'Manage subscription plans'),
  ('payments.view', 'View payments'),
  ('reports.view', 'View reports'),
  ('settings.manage', 'Change settings');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.slug = 'admin';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.slug IN ('courses.manage_own', 'lessons.manage', 'questions.manage', 'reports.view')
WHERE r.slug = 'instructor';

INSERT IGNORE INTO question_types (slug, name) VALUES
  ('text_options', 'Text with Options'),
  ('image_text_options', 'Image with Text Options'),
  ('image_options', 'Image Options'),
  ('text_image_options', 'Text and Image Options'),
  ('hotspot', 'Hotspot'),
  ('puzzle', 'Puzzle'),
  ('draw', 'Draw');

INSERT IGNORE INTO course_categories (name, slug, description) VALUES
  ('Technology', 'technology', 'Programming, data and IT'),
  ('Business', 'business', 'Management and finance'),
  ('Science', 'science', 'Natural sciences');

INSERT IGNORE INTO lesson_categories (name, slug) VALUES
  ('General', 'general'),
  ('Tutorial', 'tutorial');

INSERT IGNORE INTO question_categories (name, slug) VALUES
  ('General Knowledge', 'general-knowledge'),
  ('Concept Check', 'concept-check');

INSERT IGNORE INTO admin_settings (setting_key, setting_value) VALUES
  ('site_name', 'Video LMS'),
  ('currency', 'INR'),
  ('instructor_courses_need_approval', '1'),
  ('instructor_questions_need_approval', '0'),
  ('instructor_lessons_need_approval', '0'),
  ('allow_instructor_paid_courses', '1'),
  ('allowed_video_providers', 'youtube,vimeo,mp4'),
  ('contact_email', 'support@example.com'),
  ('support_phone', '');

INSERT IGNORE INTO subscription_plans
  (name, slug, description, price, billing_period, duration_days, course_access_type,
   allow_premium_courses, allow_free_courses, allow_certificates, is_featured, status,
   course_access_limit)
VALUES
  ('Basic', 'basic', 'Access a limited set of paid courses for 30 days.', 499.00, 'monthly', 30, 'limited', 1, 1, 1, 0, 'active', 3),
  ('Pro', 'pro', 'Unlimited access to all published courses for 30 days.', 999.00, 'monthly', 30, 'unlimited', 1, 1, 1, 1, 'active', NULL),
  ('Annual Pro', 'annual-pro', 'Full access for a year.', 9999.00, 'yearly', 365, 'unlimited', 1, 1, 1, 0, 'active', NULL);

INSERT INTO subscription_features (plan_id, feature_text, sort_order)
SELECT p.id, f.feature_text, f.sort_order
FROM subscription_plans p
JOIN (
  SELECT 'basic' AS slug, 'Up to 3 paid courses' AS feature_text, 0 AS sort_order
  UNION ALL SELECT 'basic', 'Certificates included', 1
  UNION ALL SELECT 'pro', 'Unlimited paid courses', 0
  UNION ALL SELECT 'pro', 'Priority support', 1
  UNION ALL SELECT 'annual-pro', 'Everything in Pro', 0
  UNION ALL SELECT 'annual-pro', 'Best value yearly billing', 1
) f ON f.slug = p.slug
WHERE NOT EXISTS (
  SELECT 1 FROM subscription_features existing
  WHERE existing.plan_id = p.id AND existing.feature_text = f.feature_text
);
