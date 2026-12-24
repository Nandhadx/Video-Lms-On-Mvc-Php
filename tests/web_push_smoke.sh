#!/usr/bin/env bash
# Web push: routes, subscription rules, VAPID signature, outbox claiming.
source "$(dirname "$0")/_common.sh"
q(){ mysql -uroot -N video_lms -e "$1"; }
T=$(csrf $A admin/profile)
code(){ curl -s -o /dev/null -w '%{http_code}' -b $A -H "X-CSRF-Token: $T" -H 'Accept: application/json' "$@"; }
KEY=$(php -r 'echo rtrim(strtr(base64_encode("\x04".str_repeat("a",64)),"+/","-_"),"=");'); AUTH=AAAAAAAAAAAAAAAAAAAAAA
sub(){ code -d "endpoint=$1&p256dh=$KEY&auth=$AUTH" $B/api/push/subscribe; }
has "worker" "$(curl -sD - $B/sw.js)" 'text/javascript'
has "manifest" "$(curl -s $B/manifest.webmanifest)" 'standalone'
has "public key" "$(curl -s -b $A $B/api/push/key)" '"key":"B'
ok "rejects other hosts" "$(sub https://127.0.0.1/x)" 422
ok "rejects lookalike host" "$(sub https://evilfcm.googleapis.com.example.org/x)" 422
ok "rejects missing CSRF" "$(curl -s -o /dev/null -w '%{http_code}' -b $A -d x=1 $B/api/push/subscribe)" 419
ok "accepts push service" "$(sub https://fcm.googleapis.com/fcm/send/test)" 200
ok "VAPID signature verifies" "$(php -r 'require "core/bootstrap.php"; $h=App\Services\WebPushService::vapidHeader("https://fcm.googleapis.com/x");
preg_match("/t=([^.]+\.[^.]+)\.([^,]+)/",$h,$m); $sig=App\Services\WebPushService::unb64($m[2]);
$int=function($v){$v=ltrim($v,"\0"); if(ord($v[0])>127)$v="\0".$v; return "\x02".chr(strlen($v)).$v;}; $b=$int(substr($sig,0,32)).$int(substr($sig,32));
$k=openssl_pkey_get_details(openssl_pkey_get_private(App\Services\WebPushService::keys()["private"]))["key"];
echo openssl_verify($m[1],"\x30".chr(strlen($b)).$b,$k,OPENSSL_ALGO_SHA256);' 2>/dev/null)" 1
q "INSERT INTO notifications (user_id,type,title) SELECT id,'t','Hello' FROM users WHERE email='admin@example.com'"
code -X POST $B/api/notifications/read-all >/dev/null; sleep 7
ok "outbox claims it" "$(q "SELECT pushed_at IS NOT NULL FROM notifications WHERE type='t'")" 1
ok "unsubscribe" "$(code -d endpoint=https://fcm.googleapis.com/fcm/send/test $B/api/push/unsubscribe)$(q 'SELECT COUNT(*) FROM push_subscriptions')" 2000
finish
