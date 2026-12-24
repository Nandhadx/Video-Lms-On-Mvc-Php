<?php
return [
    'name'                 => 'Video LMS',
    'debug'                => filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    'session_name'         => 'vlms_session',
    'max_login_attempts'   => 5,
    'lockout_minutes'      => 15,
    'password_min_length'  => 8,
    'instructor_auto_approve_admin_created' => true,
    'upload_max_bytes'     => 5 * 1024 * 1024,
];
