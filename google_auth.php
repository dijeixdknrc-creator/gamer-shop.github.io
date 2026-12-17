<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

// ส่งต่อจุดเข้า Google Login เดิมไปยังระบบ Social Login กลาง (ป้องกันระบบทับซ้อน)
$mode = strtolower(trim((string) ($_GET['mode'] ?? 'login')));
if (!in_array($mode, ['login', 'register', 'link'], true)) {
    $mode = 'login';
}
redirect(BASE_URL . '/social_login.php?provider=google&mode=' . rawurlencode($mode));
