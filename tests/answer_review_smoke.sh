#!/usr/bin/env bash
# Answer review: scoping, grading, retry behaviour.
source "$(dirname "$0")/_common.sh"
HASH=$(php -r 'echo password_hash("StudPass123", PASSWORD_DEFAULT);')
q(){ mysql -uroot -N video_lms -e "$1"; }
I1ID=$(q "SELECT id FROM users WHERE email='i1@example.com'"); I2ID=$(q "SELECT id FROM users WHERE email='i2@example.com'")
q "INSERT IGNORE INTO user_profiles (user_id,first_name,last_name) VALUES ($I1ID,'Ina','One'),($I2ID,'Ivo','Two');"
q "INSERT INTO users (id,role_id,email,password_hash,approval_status) SELECT 50,id,'s@example.com','$HASH','approved' FROM roles WHERE slug='student';
INSERT INTO user_profiles (user_id,first_name,last_name) VALUES (50,'Sam','Stu');
INSERT INTO courses (id,instructor_id,title,slug,publish_status,approval_status) VALUES (90,$I1ID,'Art One','art-one','published','approved'),(91,$I2ID,'Art Two','art-two','published','approved');
INSERT INTO lessons (id,created_by,title,slug,video_provider,video_url,video_duration_seconds,status) VALUES (90,$I1ID,'Sketching','sketching','mp4','/x.mp4',100,'published');
INSERT INTO course_lessons (course_id,lesson_id) VALUES (90,90),(91,90);
INSERT INTO course_enrollments (course_id,student_id,status) VALUES (90,50,'active');
INSERT INTO questions (id,created_by,type_id,title,status) SELECT 90,$I1ID,id,'Draw a cat','published' FROM question_types WHERE slug='draw';
INSERT INTO lesson_questions (id,lesson_id,question_id,timestamp_seconds,max_attempts) VALUES (90,90,90,10,2);"
S=/tmp/js; login $S s@example.com StudPass123
T=$(curl -s -c $S -b $S $B/student/learn/art-one/sketching | grep -o 'name="csrf-token" content="[^"]*"' | sed 's/.*content="//;s/"//')
draw(){ curl -s -c $S -b $S -H "X-CSRF-TOKEN: $T" -H 'Content-Type: application/json' -d "{\"lesson_question_id\":90,\"response\":{\"drawing_data_url\":\"data:image/png;base64,$(base64 -w0 /tmp/t.png)\"}}" $B/student/learn/art-one/sketching/answer; }
code(){ curl -s -o /dev/null -w '%{http_code}' -c $1 -b $1 "$B/$2"; }
grade(){ local t=$(csrf $1 "$2/submissions/$3"); [ -z "$t" ] && t=$(csrf $1 "$2/profile"); curl -s -o /dev/null -w '%{http_code}' -c $1 -b $1 -d "_csrf=$t&decision=$4&feedback=Nice+try" "$B/$2/submissions/$3/review"; }

echo "== submit"
has "pending message" "$(draw)" 'Submitted for review'
ID=$(q "SELECT MAX(id) FROM student_question_attempts")
ok "course recorded" "$(q "SELECT course_id FROM student_question_attempts WHERE id=$ID")" 90
echo "== access"
has "admin queue" "$(curl -s -b $A $B/admin/submissions)" 'Draw a cat'
has "owner queue" "$(curl -s -b $I1 $B/instructor/submissions)" 'Draw a cat'
has "detail shows drawing" "$(curl -s -b $I1 $B/instructor/submissions/$ID)" 'alt="Student drawing"'
nohas "other instructor queue" "$(curl -s -b $I2 $B/instructor/submissions)" 'Draw a cat'
ok "other instructor detail" "$(code $I2 instructor/submissions/$ID)" 404
ok "student blocked" "$(code $S admin/submissions)" 403
grade $I2 instructor $ID correct >/dev/null
ok "other instructor cannot grade" "$(q "SELECT needs_review FROM student_question_attempts WHERE id=$ID")" 1
echo "== grade incorrect, then retry"
grade $I1 instructor $ID incorrect >/dev/null
ok "graded" "$(q "SELECT CONCAT(needs_review,is_correct,reviewed_by) FROM student_question_attempts WHERE id=$ID")" "00$I1ID"
ok "student notified" "$(q "SELECT COUNT(*) FROM notifications WHERE user_id=50 AND type='answer_reviewed'")" 1
grade $A admin $ID correct >/dev/null
ok "no regrade" "$(q "SELECT is_correct FROM student_question_attempts WHERE id=$ID")" 0
has "question reopens" "$(curl -s -b $S $B/student/learn/art-one/sketching)" '"passed":false'
draw >/dev/null
ID2=$(q "SELECT MAX(id) FROM student_question_attempts")
grade $A admin $ID2 incorrect >/dev/null
has "no retries left: not stuck" "$(curl -s -b $S $B/student/learn/art-one/sketching)" '"passed":true'
finish
