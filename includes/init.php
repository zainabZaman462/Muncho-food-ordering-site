<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/modules.php';
require_once __DIR__ . '/mail.php';

ensure_final_modules_schema($pdo);
refresh_session_security();
