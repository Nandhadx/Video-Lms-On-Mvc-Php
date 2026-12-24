-- Answer review: run once on existing databases.
USE video_lms;
ALTER TABLE student_question_attempts
  ADD COLUMN course_id INT UNSIGNED NULL AFTER lesson_question_id,
  ADD COLUMN reviewed_by INT UNSIGNED NULL,
  ADD COLUMN reviewed_at DATETIME NULL,
  ADD COLUMN review_feedback VARCHAR(400) NULL,
  ADD INDEX idx_sqa_review (needs_review, attempted_at),
  ADD INDEX idx_sqa_course (course_id);

-- Old attempts did not record a course. Fill it only where exactly one of the
-- student's enrolled courses contains the lesson; ambiguous rows stay NULL (admin-only).
UPDATE student_question_attempts a
JOIN (
  SELECT a2.id, MIN(cl.course_id) AS course_id
  FROM student_question_attempts a2
  JOIN lesson_questions lq ON lq.id = a2.lesson_question_id
  JOIN course_lessons cl ON cl.lesson_id = lq.lesson_id
  JOIN course_enrollments e ON e.course_id = cl.course_id AND e.student_id = a2.student_id
  GROUP BY a2.id
  HAVING COUNT(DISTINCT cl.course_id) = 1
) m ON m.id = a.id
SET a.course_id = m.course_id, a.attempted_at = a.attempted_at;
