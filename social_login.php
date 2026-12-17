<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/social_auth.php';

$provider = strtolower(trim((string) ($_GET['provider'] ?? '')));
$mode     = strtolower(trim((string) ($_GET['mode'] ?? 'login')));
if (!in_array($mode, ['login', 'register', 'link'], true)) {
    $mode = 'login';
}

$fallbackUrl = $mode === 'link'
    ? (BASE_URL . '/portal.php?tab=profile')
    : ($mode === 'register' ? (BASE_URL . '/register.php') : (BASE_URL . '/login.php'));

$cfg = social_auth_get_provider($provider);
if (!$cfg || !$cfg['enabled']) {
    flash('err', 'ช่องทางเข้าสู่ระบบนี้ยังไม่เปิดใช้งาน');
    redirect($fallbackUrl);
}

if ($mode === 'link' && !customer_user()) {
    flash('err', 'กรุณาเข้าสู่ระบบก่อนเชื่อมต่อบัญชีโซเชียล');
    redirect(BASE_URL . '/login.php');
}

if (!$cfg['configured']) {
    flash('err', 'ช่องทางเข้าสู่ระบบด้วย ' . $cfg['name'] . ' ยังไม่ได้ตั้งค่า Client ID / Secret ในหลังร้าน (แอดมินสามารถตั้งค่าได้ที่ หลังร้าน → ตั้งค่า Social Login) — ระหว่างนี้สามารถใช้อีเมล OTP หรือรหัสผ่านได้ทันทีครับ');
    redirect($fallbackUrl);
}

$state = bin2hex(random_bytes(24));
$_SESSION['social_oauth_state'] = [
    'state'    => $state,
    'provider' => $provider,
    'mode'     => $mode,
    'ts'       => time(),
];

$authUrl = social_auth_build_authorize_url($provider, $state);
if (!$authUrl) {
    flash('err', 'ไม่สามารถสร้างลิงก์เชื่อมต่อกับ ' . $cfg['name'] . ' ได้ในขณะนี้');
    redirect($fallbackUrl);
}

header('Location: ' . $authUrl);
exit;
