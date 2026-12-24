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
