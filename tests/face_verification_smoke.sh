#!/usr/bin/env bash
# Face verification smoke test (needs mysqld + php like the other smoke tests).
# Matching is done server-side, so synthetic 128-d descriptors exercise the real decision logic.
source "$(dirname "$0")/_common.sh"
q(){ mysql -uroot video_lms -e "$1"; }
ok "face encryption key is available to services" "$(php -r 'require "core/bootstrap.php"; $key=base64_decode((string)config("face","enc_key"),true); echo $key===false?0:strlen($key);')" 32
HASH=$(php -r 'echo password_hash("StudPass123", PASSWORD_DEFAULT);')
I1ID=$(cnt "SELECT id FROM users WHERE email='i1@example.com'")
I2ID=$(cnt "SELECT id FROM users WHERE email='i2@example.com'")
q "INSERT INTO users (id,role_id,email,password_hash,approval_status) SELECT 50,id,'s@example.com','$HASH','approved' FROM roles WHERE slug='student';
   INSERT INTO users (id,role_id,email,password_hash,approval_status) SELECT 51,id,'s2@example.com','$HASH','approved' FROM roles WHERE slug='student';
   INSERT INTO user_profiles (user_id,first_name,last_name) VALUES (50,'Sam','One'),(51,'Sue','Two');
   INSERT INTO courses (id,instructor_id,title,slug,publish_status,approval_status,is_free) VALUES (90,$I1ID,'Face Course','face-course','published','approved',1),(91,$I1ID,'Plain Course','plain-course','published','approved',1),(92,$I2ID,'Other Instructor Face Course','other-face-course','published','approved',1);
   INSERT INTO face_verification_logs (student_id,course_id,verification_type,verification_status) VALUES (50,92,'start','success');
   INSERT INTO lessons (id,created_by,title,slug,video_provider,video_url,video_duration_seconds,status) VALUES (90,$I1ID,'Sketching','sketching','mp4','/x.mp4',100,'published');
   INSERT INTO course_lessons (course_id,lesson_id) VALUES (90,90),(91,90);
   INSERT INTO course_enrollments (course_id,student_id,status) VALUES (90,50,'active'),(91,50,'active');"
S=/tmp/js; login $S s@example.com StudPass123
D=$(python3 -c "import math;print([round(math.sin(i)*0.2,4) for i in range(128)])")
NEAR=$(python3 -c "import math;print([round(math.sin(i)*0.2+0.001,4) for i in range(128)])")
FAR=$(python3 -c "import math;print([round(math.cos(i*1.7)*0.2,4) for i in range(128)])")
T=$(curl -s -b $S -c $S $B/student/privacy/face | grep -o '"csrf":"[^"]*"' | head -1 | sed 's/"csrf":"//;s/"//')
jpost(){ curl -s -b $S -c $S -H "Content-Type: application/json" -H "X-CSRF-TOKEN: $T" -d "$2" "$B/$1"; }
L=$B/student/learn/face-course/sketching; P=$B/student/learn/face-course/sketching/progress; L2=$B/student/learn/plain-course/sketching

echo "== regression: feature OFF (default) =="
ok "plain course page"      "$(curl -s -b $S -o /dev/null -w '%{http_code}' $L2)" 200
has "player rendered (face course, global off)" "$(curl -s -b $S $L)" 'lms-video'
nohas "no face script when off" "$(curl -s -b $S $L)" 'face-verify.js'

echo "== enable global + course 90 only =="
q "UPDATE admin_settings SET setting_value='1' WHERE setting_key='face_global_enabled'; INSERT INTO course_face_settings (course_id,enabled,verify_before_start,max_attempts) VALUES (90,1,1,2);"
PAGE=$(curl -s -b $S $L)
has   "face course locked placeholder" "$PAGE" 'face-locked-placeholder'
nohas "face course: no <video> before verification" "$PAGE" 'id="lms-video"'
has   "progress blocked" "$(curl -s -b $S -H 'Content-Type: application/json' -H "X-CSRF-TOKEN: $T" -d '{"position":1,"delta_spent":5}' $P)" 'face_required'
has   "plain course still plays" "$(curl -s -b $S $L2)" 'lms-video'
nohas "plain course has no face script" "$(curl -s -b $S $L2)" 'face-verify.js'

echo "== registration + verification =="
has "session needs reference" "$(jpost student/face/session '{"course_id":90,"lesson_id":90,"type":"start"}')" 'no_reference'
has "register w/o consent refused" "$(jpost student/face/register "{\"descriptor\":$D,\"consent\":false,\"course_id\":90}")" 'consent'
has "register ok" "$(jpost student/face/register "{\"descriptor\":$D,\"consent\":true,\"course_id\":90}")" '"ok":true'
has "invalid descriptor rejected" "$(jpost student/face/register '{"descriptor":[1,2,3],"consent":true}')" 'not valid'
TOK=$(jpost student/face/session '{"course_id":90,"lesson_id":90,"type":"start"}' | grep -o '"token":"[^"]*"' | sed 's/"token":"//;s/"//')
[ -n "$TOK" ] && ok "session token issued" 1 1 || ok "session token issued" 0 1
has "no face -> retry, not counted" "$(jpost student/face/verify "{\"token\":\"$TOK\",\"descriptor\":null,\"face_count\":0}")" 'no_face'
has "multiple faces refused" "$(jpost student/face/verify "{\"token\":\"$TOK\",\"descriptor\":$NEAR,\"face_count\":2}")" 'multiple_faces'
has "mismatch rejected" "$(jpost student/face/verify "{\"token\":\"$TOK\",\"descriptor\":$FAR,\"face_count\":1}")" 'mismatch'
ok  "only the mismatch counted" "$(cnt "SELECT attempts FROM face_verification_sessions WHERE student_id=50 ORDER BY id DESC LIMIT 1")" 1
has "match passes" "$(jpost student/face/verify "{\"token\":\"$TOK\",\"descriptor\":$NEAR,\"face_count\":1}")" '"status":"passed"'
has "token cannot be reused" "$(jpost student/face/verify "{\"token\":\"$TOK\",\"descriptor\":$NEAR,\"face_count\":1}")" 'session_used'
has "player unlocked after pass" "$(curl -s -b $S $L)" 'id="lms-video"'
nohas "progress no longer blocked" "$(curl -s -b $S -H 'Content-Type: application/json' -H "X-CSRF-TOKEN: $T" -d '{"position":1,"delta_spent":5}' $P)" 'face_required'

echo "== isolation =="
S2=/tmp/js2; login $S2 s2@example.com StudPass123
T2=$(curl -s -b $S2 -c $S2 $B/student/privacy/face | grep -o '"csrf":"[^"]*"' | head -1 | sed 's/"csrf":"//;s/"//')
ok "non-enrolled student cannot open a session" "$(curl -s -o /dev/null -w '%{http_code}' -b $S2 -H 'Content-Type: application/json' -H "X-CSRF-TOKEN: $T2" -d '{"course_id":90,"lesson_id":90,"type":"start"}' $B/student/face/session)" 403
ok "course without face settings refuses sessions" "$(curl -s -o /dev/null -w '%{http_code}' -b $S -H 'Content-Type: application/json' -H "X-CSRF-TOKEN: $T" -d '{"course_id":91,"lesson_id":90,"type":"start"}' $B/student/face/session)" 403
ok "reference is not exposed" "$(curl -s -b $S $B/student/privacy/face | grep -c 'encrypted_face_descriptor')" 0

echo "== lock after repeated mismatches =="
q "UPDATE course_face_settings SET fail_lock_minutes=5, max_attempts=2 WHERE course_id=90; UPDATE face_verification_sessions SET valid_until=NOW() WHERE student_id=50;"
TOK=$(jpost student/face/session '{"course_id":90,"lesson_id":90,"type":"start"}' | grep -o '"token":"[^"]*"' | sed 's/"token":"//;s/"//')
jpost student/face/verify "{\"token\":\"$TOK\",\"descriptor\":$FAR,\"face_count\":1}" >/dev/null
has "second mismatch locks" "$(jpost student/face/verify "{\"token\":\"$TOK\",\"descriptor\":$FAR,\"face_count\":1}")" 'locked_until'
has "new session refused while locked" "$(jpost student/face/session '{"course_id":90,"lesson_id":90,"type":"start"}')" '"code":"locked"'
LOGID=$(cnt "SELECT id FROM face_verification_logs WHERE failure_reason='mismatch' ORDER BY id DESC LIMIT 1")

echo "== admin =="
has "settings page" "$(curl -s -b $A $B/admin/security/face-settings)" 'Security &amp; Face Verification'
has "logs page"     "$(curl -s -b $A $B/admin/security/face-logs)" 'Face Verification Logs'
has "failed tab"    "$(curl -s -b $A "$B/admin/security/face-logs?tab=failed&course=90")" 'mismatch'
has "student history" "$(curl -s -b $A $B/admin/security/face-logs/student/50)" 'Verification history'
ok "instructor cannot open admin security" "$(curl -s -b $I1 -o /dev/null -w '%{http_code}' $B/admin/security/face-logs)" 403
I1LOGS=$(curl -s -b $I1 $B/instructor/security/face-logs)
has "instructor can view own-course face logs" "$I1LOGS" 'Face Course'
nohas "instructor cannot see another instructor course" "$I1LOGS" 'Other Instructor Face Course'
nohas "instructor face logs are read-only" "$I1LOGS" 'js-review'
has "other instructor sees their own-course logs" "$(curl -s -b $I2 $B/instructor/security/face-logs)" 'Other Instructor Face Course'
AT=$(csrf $A admin/security/face-settings)
curl -s -b $A -c $A -o /dev/null -d "_csrf=$AT&decision=approved&note=checked+id&back=admin/security/face-logs" $B/admin/security/face-logs/$LOGID/review
ok "review recorded" "$(cnt "SELECT review_status FROM face_verification_logs WHERE id=$LOGID")" approved
ok "approval lifts the lock" "$(jpost student/face/session '{"course_id":90,"lesson_id":90,"type":"start"}' | grep -c '"ok":true')" 1

echo "== gated video stream =="
mkdir -p storage/protected-videos; head -c 4096 /dev/urandom > storage/protected-videos/e2e.mp4
q "UPDATE lessons SET video_url='assets/videos/e2e.mp4' WHERE id=90"
q "UPDATE face_verification_sessions SET valid_until=NOW() WHERE student_id=50"
ok  "stream blocked without a valid verification" "$(curl -s -o /dev/null -w '%{http_code}' -b $S $B/student/stream/90/90)" 403
q "UPDATE face_verification_sessions SET valid_until=DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE student_id=50 AND status='passed'"
HDR=$(curl -s -D - -o /dev/null -b $S -H 'Range: bytes=0-99' $B/student/stream/90/90)
has "range request -> 206" "$HDR" '206'
has "content-range correct" "$HDR" 'bytes 0-99/4096'
ok  "non-enrolled student cannot stream" "$(curl -s -o /dev/null -w '%{http_code}' -b $S2 $B/student/stream/90/90)" 403
ok  "direct URL no longer public" "$(curl -s -o /dev/null -w '%{http_code}' $B/assets/videos/e2e.mp4)" 404
has "player points at the stream" "$(curl -s -b $S $L)" 'student/stream/90/90'
rm -f storage/protected-videos/e2e.mp4

echo "== delete =="
curl -s -b $S -c $S -o /dev/null -d "_csrf=$T" $B/student/face/delete
ok "reference deleted" "$(cnt "SELECT COUNT(*) FROM student_face_profiles WHERE student_id=50")" 0

echo "== global off restores old behaviour =="
q "UPDATE admin_settings SET setting_value='0' WHERE setting_key='face_global_enabled'"
has "player back without verification" "$(curl -s -b $S $L)" 'id="lms-video"'

echo; echo "passed=$PASS failed=$FAIL"; [ "$FAIL" = 0 ]
