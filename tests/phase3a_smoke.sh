#!/usr/bin/env bash
source "$(dirname "$0")/_common.sh"
printf '%%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%%%EOF\n' > /tmp/doc.pdf
echo "just text" > /tmp/fake.pdf
printf 'MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xff\xff' > /tmp/evil.pdf
upost(){ # cookie  url-path  args...
  local c=$1 p=$2; shift 2; local t=$(csrf $c "${p%/*}/create" 2>/dev/null); [ -z "$t" ] && t=$(csrf $c "$p")
  curl -s -b $c -c $c -o /dev/null -w "%{http_code}" -F _csrf=$t "$@" $B/$p; }
ctoken(){ csrf $1 $2; }
pw=(-F "password=GoodPass123")

echo "== admin creates instructor (profile, socials, document)"
code=$(upost $A admin/instructors "${pw[@]}" -F first_name=Nia -F last_name=Teach -F email=nia@example.com -F phone="+91 98765 43210" -F date_of_birth=1985-04-02 -F qualification="M.Sc Physics" -F bio="Physics teacher" \
  -F "social[linkedin]=https://linkedin.com/in/nia" -F "social[website]=https://nia.example.com" -F "profile_image=@/tmp/t.png;type=image/png" -F "documents[]=@/tmp/doc.pdf;type=application/pdf" -F "document_titles[]=Degree certificate")
ok "created -> redirect" "$code" 302
NIA=$(cnt "select id from users where email='nia@example.com'")
ok "admin-created instructor is approved by default" "$(cnt "select approval_status from users where id=$NIA")" approved
ok "profile saved" "$(cnt "select concat(first_name,'/',qualification) from user_profiles where user_id=$NIA")" "Nia/M.Sc Physics"
ok "2 social links" "$(cnt "select count(*) from user_social_profiles where user_id=$NIA")" 2
ok "document stored (pdf)" "$(cnt "select concat(title,'/',mime_type) from user_documents where user_id=$NIA")" "Degree certificate/application/pdf"
ok "password hashed" "$(cnt "select password_hash like '\$2y\$%' from users where id=$NIA")" 1
ok "created_by = admin" "$(cnt "select created_by from users where id=$NIA")" 1
NI=/tmp/jnia; login $NI nia@example.com GoodPass123
ok "new instructor can log in" "$(curl -s -b $NI -o /dev/null -w '%{http_code}' $B/instructor/dashboard)" 200

echo "== validation"
n=$(cnt "select count(*) from users")
chk(){ upost $A admin/instructors "$@" >/dev/null; ok "$LBL" "$(cnt "select count(*) from users")" "$n"; }
LBL="duplicate email rejected";  chk "${pw[@]}" -F first_name=A -F last_name=B -F email=nia@example.com
LBL="short password rejected";   chk -F password=abc -F first_name=A -F last_name=B -F email=s@example.com
LBL="missing password rejected"; chk -F first_name=A -F last_name=B -F email=s2@example.com
LBL="invalid email rejected";    chk "${pw[@]}" -F first_name=A -F last_name=B -F email=not-an-email
LBL="future DOB rejected";       chk "${pw[@]}" -F first_name=A -F last_name=B -F email=f@example.com -F date_of_birth=2999-01-01
LBL="javascript: social rejected"; chk "${pw[@]}" -F first_name=A -F last_name=B -F email=j@example.com "-F social[website]=javascript:alert(1)"
LBL="text file as .pdf rejected"; chk "${pw[@]}" -F first_name=A -F last_name=B -F email=d1@example.com "-F documents[]=@/tmp/fake.pdf;type=application/pdf"
LBL="executable as .pdf rejected"; chk "${pw[@]}" -F first_name=A -F last_name=B -F email=d2@example.com "-F documents[]=@/tmp/evil.pdf;type=application/pdf"
LBL="non-image profile photo rejected"; chk "${pw[@]}" -F first_name=A -F last_name=B -F email=d3@example.com "-F profile_image=@/tmp/doc.pdf;type=image/png"
ok "form errors shown" "$(curl -s -b $A $B/admin/instructors/create | grep -c 'must be a JPG')" 1
ok "no orphan files from failed saves" "$(ls uploads/documents | grep -c '^[a-f0-9]\{32\}')" 1

echo "== self-registered instructors: approval workflow"
for who in pat rae; do
  c=/tmp/j_$who; rm -f $c; t=$(csrf $c register/instructor)
  curl -s -b $c -c $c -o /dev/null -d "_csrf=$t&first_name=${who^}&last_name=Self&email=$who@example.com&phone=&password=SelfPass123&password_confirm=SelfPass123" $B/register/instructor
done
PAT=$(cnt "select id from users where email='pat@example.com'"); RAE=$(cnt "select id from users where email='rae@example.com'")
ok "pending state" "$(cnt "select approval_status from users where id=$PAT")" pending
ok "admin notified" "$(cnt "select count(*) from notifications where user_id=1 and type='instructor_pending'")" 2
l=$(curl -s -b $A "$B/admin/instructors?approval=pending"); has "pending filter lists Pat" "$l" "pat@example.com"; nohas "filter hides approved" "$l" "nia@example.com"; has "pending badge shown" "$l" "2 pending approval"
t=$(ctoken $A admin/instructors); curl -s -b $A -c $A -o /dev/null -d "_csrf=$t&decision=approved" $B/admin/instructors/$PAT/review
ok "approved" "$(cnt "select approval_status from users where id=$PAT")" approved
ok "approver recorded" "$(cnt "select approved_by from users where id=$PAT")" 1
ok "user notified" "$(cnt "select count(*) from notifications where user_id=$PAT and type='account_approved'")" 1
login /tmp/jpat pat@example.com SelfPass123; ok "approved instructor logs in" "$(curl -s -b /tmp/jpat -o /dev/null -w '%{http_code}' $B/instructor/dashboard)" 200
t=$(ctoken $A admin/instructors); curl -s -b $A -c $A -o /dev/null -d "_csrf=$t&decision=rejected" $B/admin/instructors/$RAE/review
login /tmp/jrae rae@example.com SelfPass123; ok "rejected instructor can't log in" "$(curl -s -b /tmp/jrae -o /dev/null -w '%{http_code}' $B/instructor/dashboard)" 302
ok "bad decision value rejected" "$(t=$(ctoken $A admin/instructors); curl -s -b $A -o /dev/null -w '%{http_code}' -d "_csrf=$t&decision=hacked" $B/admin/instructors/$PAT/review)" 422
ok "review without CSRF -> 419" "$(curl -s -b $A -o /dev/null -w '%{http_code}' -X POST -d decision=approved $B/admin/instructors/$PAT/review)" 419
ok "instructor can't approve" "$(t=$(ctoken $NI instructor/dashboard); [ -z "$t" ] && t=$(csrf $NI instructor/students/create); curl -s -b $NI -o /dev/null -w '%{http_code}' -d "_csrf=$t&decision=approved" $B/admin/instructors/$RAE/review)" 403

echo "== status management & self protection"
t=$(ctoken $A admin/instructors); curl -s -b $A -c $A -o /dev/null -d "_csrf=$t&status=inactive" $B/admin/instructors/$NIA/status
ok "deactivated" "$(cnt "select status from users where id=$NIA")" inactive
ok "deactivated user's session is dropped" "$(curl -s -b $NI -o /dev/null -w '%{http_code}' $B/instructor/dashboard)" 302
login /tmp/jnia2 nia@example.com GoodPass123; ok "inactive can't log in" "$(curl -s -b /tmp/jnia2 -o /dev/null -w '%{http_code}' $B/instructor/dashboard)" 302
t=$(ctoken $A admin/instructors); curl -s -b $A -c $A -o /dev/null -d "_csrf=$t&status=active" $B/admin/instructors/$NIA/status
ok "reactivated" "$(cnt "select status from users where id=$NIA")" active
ok "invalid status rejected" "$(t=$(ctoken $A admin/instructors); curl -s -b $A -o /dev/null -w '%{http_code}' -d "_csrf=$t&status=banana" $B/admin/instructors/$NIA/status)" 422
mysql -uroot video_lms -e "INSERT INTO users (role_id,email,password_hash) VALUES (1,'admin2@example.com','x'); INSERT INTO user_profiles VALUES (LAST_INSERT_ID(),'A','Two',NULL,NULL,NULL,NULL,NULL,NULL,NOW())" 2>/dev/null
t=$(ctoken $A admin/instructors); curl -s -b $A -c $A -o /dev/null -d "_csrf=$t&status=inactive" $B/admin/instructors/1/status
ok "admin can't deactivate self (wrong role path -> 404)" "$(cnt "select status from users where id=1")" active

echo "== instructor edit + delete rules"
t=$(csrf $A admin/instructors/$NIA/edit); curl -s -b $A -c $A -o /dev/null -F _csrf=$t -F first_name=Nia -F last_name=Renamed -F email=nia@example.com -F qualification="PhD" $B/admin/instructors/$NIA
ok "edit w/ blank password keeps hash" "$(cnt "select concat(last_name,'/',(select count(*) from users where id=$NIA and password_hash like '\$2y\$%')) from user_profiles where user_id=$NIA")" "Renamed/1"
login /tmp/jnia3 nia@example.com GoodPass123; ok "old password still works" "$(curl -s -b /tmp/jnia3 -o /dev/null -w '%{http_code}' $B/instructor/dashboard)" 200
ok "edit removed social links not submitted" "$(cnt "select count(*) from user_social_profiles where user_id=$NIA")" 0
mysql -uroot video_lms -e "INSERT INTO courses (instructor_id,title,slug) VALUES ($NIA,'Phys 101','phys-101')"
t=$(ctoken $A admin/instructors); curl -s -b $A -c $A -o /dev/null -d _csrf=$t $B/admin/instructors/$NIA/delete
ok "instructor with courses can't be deleted" "$(cnt "select deleted_at is null from users where id=$NIA")" 1
d=$(curl -s -b $A $B/admin/instructors/$NIA); has "details show course" "$d" "Phys 101"; has "details show doc link" "$d" "documents/"
mysql -uroot video_lms -e "UPDATE courses SET deleted_at=NOW()"
ok "GET delete has no route" "$(curl -s -b $A -o /dev/null -w '%{http_code}' $B/admin/instructors/$NIA/delete)" 404
t=$(ctoken $A admin/instructors); curl -s -b $A -c $A -o /dev/null -d _csrf=$t $B/admin/instructors/$NIA/delete
ok "soft-deleted" "$(cnt "select deleted_at is not null from users where id=$NIA")" 1
code=$(upost $A admin/instructors "${pw[@]}" -F first_name=Nia -F last_name=Again -F email=nia@example.com); ok "email reusable after delete" "$(cnt "select count(*) from users where email='nia@example.com' and deleted_at is null")" 1
ok "deleted record 404s" "$(curl -s -b $A -o /dev/null -w '%{http_code}' $B/admin/instructors/$NIA)" 404

echo "== students: admin CRUD, listing"
for n in $(seq 1 12); do upost $A admin/students "${pw[@]}" -F first_name=Stu$n -F last_name=Dent -F email=stu$n@example.com -F qualification="Class $((n%3+8))" >/dev/null; done
mysql -uroot video_lms -e "UPDATE users SET status='inactive' WHERE email in ('stu1@example.com','stu2@example.com')"
ok "12 students" "$(cnt "select count(*) from users where role_id=3")" 12
ok "page 1 = 10 rows" "$(curl -s -b $A $B/admin/students | grep -c 'class="row-check"')" 10
ok "page 2 = 2 rows" "$(curl -s -b $A "$B/admin/students?page=2" | grep -c 'class="row-check"')" 2
ok "status filter" "$(curl -s -b $A "$B/admin/students?status=inactive" | grep -c 'class="row-check"')" 2
f=$(curl -s -b $A "$B/admin/students?q=Stu7"); has "search by name" "$f" "stu7@example.com"; nohas "search excludes" "$f" "stu8@example.com"
ok "qualification filter" "$(curl -s -b $A "$B/admin/students?qualification=Class+9" | grep -c 'class="row-check"')" 4
ok "sort asc by email" "$(curl -s -b $A "$B/admin/students?sort=email&dir=asc" | grep -o 'stu[0-9]*@example.com' | head -1)" "stu1@example.com"
ok "sort injection inert" "$(curl -s -b $A -o /dev/null -w '%{http_code}' "$B/admin/students?sort=email;DROP+TABLE+users")" 200
ok "students aren't listed as instructors" "$(curl -s -b $A $B/admin/instructors | grep -c 'stu1@')" 0
t=$(ctoken $A admin/students); curl -s -b $A -c $A -o /dev/null -d "_csrf=$t&action=deactivate&ids[]=$(cnt "select id from users where email='stu3@example.com'")&ids[]=$(cnt "select id from users where email='stu4@example.com'")&ids[]=1" $B/admin/students/bulk
ok "bulk deactivate (skips self-id)" "$(cnt "select count(*) from users where email in ('stu3@example.com','stu4@example.com') and status='inactive'")" 2
ok "admin account untouched by bulk" "$(cnt "select status from users where id=1")" active

echo "== instructor student scope"
P=/tmp/jpat; N=$NI; login $N nia@example.com GoodPass123; NIA2=$(cnt "select id from users where email='nia@example.com' and deleted_at is null")
t=$(csrf $N instructor/students/create)
code=$(curl -s -b $N -c $N -o /dev/null -w "%{http_code}" -F _csrf=$t -F first_name=Mine -F last_name=Student -F email=mine@example.com -F password=GoodPass123 -F status=suspended -F "documents[]=@/tmp/doc.pdf;type=application/pdf" $B/instructor/students)
ok "instructor creates student" "$code" 302
MINE=$(cnt "select id from users where email='mine@example.com'")
ok "created_by + assignment" "$(cnt "select concat(created_by,'/',(select count(*) from instructor_students where instructor_id=$NIA2 and student_id=$MINE)) from users where id=$MINE")" "$NIA2/1"
ok "instructor can't set status (forced active)" "$(cnt "select status from users where id=$MINE")" active
l=$(curl -s -b $N $B/instructor/students); has "sees own student" "$l" "mine@example.com"; nohas "doesn't see admin's students" "$l" "stu5@example.com"
ok "instructor list shows exactly 1" "$(echo "$l" | grep -c 'class="row-check"\|/edit"')" 1
login $P pat@example.com SelfPass123
nohas "other instructor doesn't see it" "$(curl -s -b $P $B/instructor/students)" "mine@example.com"
ok "other instructor view -> 404" "$(curl -s -b $P -o /dev/null -w '%{http_code}' $B/instructor/students/$MINE)" 404
ok "other instructor edit -> 404" "$(curl -s -b $P -o /dev/null -w '%{http_code}' $B/instructor/students/$MINE/edit)" 404
t=$(csrf $P instructor/students/create); ok "other instructor update -> 404" "$(curl -s -b $P -o /dev/null -w '%{http_code}' -F _csrf=$t -F first_name=Hax -F last_name=X -F email=h@example.com $B/instructor/students/$MINE)" 404
S5=$(cnt "select id from users where email='stu5@example.com'")
ok "instructor can't open admin's student" "$(curl -s -b $N -o /dev/null -w '%{http_code}' $B/instructor/students/$S5)" 404
ok "instructor can't reach admin students" "$(curl -s -b $N -o /dev/null -w '%{http_code}' $B/admin/students)" 403
t=$(csrf $N instructor/students/$MINE/edit); curl -s -b $N -c $N -o /dev/null -F _csrf=$t -F first_name=Mine -F last_name=Edited -F email=mine@example.com $B/instructor/students/$MINE
ok "instructor edits own student" "$(cnt "select last_name from user_profiles where user_id=$MINE")" Edited
ok "no delete route for instructors" "$(t=$(csrf $N instructor/students); curl -s -b $N -o /dev/null -w '%{http_code}' -d _csrf=$t $B/instructor/students/$MINE/delete)" 404
ok "instructor can't change status via admin route" "$(t=$(csrf $N instructor/students/create); curl -s -b $N -o /dev/null -w '%{http_code}' -d "_csrf=$t&status=inactive" $B/admin/students/$MINE/status)" 403
ok "...and status unchanged" "$(cnt "select status from users where id=$MINE")" active
# enrolled-in-my-course => visible but read-only
mysql -uroot video_lms -e "INSERT INTO courses (instructor_id,title,slug,publish_status) VALUES ($NIA2,'Phys 201','phys-201','published'); INSERT INTO course_enrollments (student_id,course_id,source) VALUES ($S5,LAST_INSERT_ID(),'free');"
ok "enrolled student becomes visible" "$(curl -s -b $N -o /dev/null -w '%{http_code}' $B/instructor/students/$S5)" 200
ok "...but not editable" "$(curl -s -b $N -o /dev/null -w '%{http_code}' $B/instructor/students/$S5/edit)" 403
has "enrollment history shown" "$(curl -s -b $N $B/instructor/students/$S5)" "Phys 201"
has "admin sees same history" "$(curl -s -b $A $B/admin/students/$S5)" "Phys 201"

echo "== document access control"
DOC=$(cnt "select id from user_documents where user_id=$MINE")
ok "owner-instructor (creator) can download" "$(curl -s -b $N -o /dev/null -w '%{http_code}' $B/documents/$DOC)" 200
ok "admin can download" "$(curl -s -b $A -o /dev/null -w '%{http_code} %{content_type}' $B/documents/$DOC)" "200 application/pdf"
has "forced download header" "$(curl -s -b $A -D - -o /dev/null $B/documents/$DOC)" "attachment"
ok "unrelated instructor -> 404" "$(curl -s -b $P -o /dev/null -w '%{http_code}' $B/documents/$DOC)" 404
ok "anonymous redirected" "$(curl -s -o /dev/null -w '%{http_code}' $B/documents/$DOC)" 302
STU=/tmp/jmine; login $STU mine@example.com GoodPass123
ok "student owner can download" "$(curl -s -b $STU -o /dev/null -w '%{http_code}' $B/documents/$DOC)" 200
login /tmp/jother stu6@example.com GoodPass123; ok "other student -> 404" "$(curl -s -b /tmp/jother -o /dev/null -w '%{http_code}' $B/documents/$DOC)" 404
ok "student can't open admin pages" "$(curl -s -b $STU -o /dev/null -w '%{http_code}' $B/admin/students)" 403
F=$(cnt "select file_path from user_documents where id=$DOC")
t=$(csrf $N instructor/students/$MINE/edit); curl -s -b $N -c $N -o /dev/null -F _csrf=$t -F first_name=Mine -F last_name=Edited -F email=mine@example.com -F "remove_documents[]=$DOC" $B/instructor/students/$MINE
ok "document removed from DB and disk" "$(cnt "select count(*) from user_documents where id=$DOC")$(ls uploads/$F >/dev/null 2>&1 && echo present || echo gone)" "0gone"
ok "cannot remove another user's document" "$(t=$(csrf $A admin/students/$S5/edit); curl -s -b $A -c $A -o /dev/null -F _csrf=$t -F first_name=Stu5 -F last_name=Dent -F email=stu5@example.com -F "remove_documents[]=$(cnt "select id from user_documents limit 1")" $B/admin/students/$S5; cnt "select count(*) from user_documents")" 1
ok "profile image served" "$(curl -s -b $A -o /dev/null -w '%{http_code}' $B/media/$(cnt "select profile_image from user_profiles where user_id=$NIA2 or profile_image is not null limit 1"))" 200
finish
