<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/social_auth.php';

$provider = strtolower(trim((string) ($_GET['provider'] ?? '')));
$saved    = $_SESSION['social_oauth_state'] ?? null;
unset($_SESSION['social_oauth_state']);

$mode = is_array($saved) ? (string) ($saved['mode'] ?? 'login') : 'login';
$fallbackUrl = $mode === 'link'
    ? (BASE_URL . '/portal.php?tab=profile')
    : ($mode === 'register' ? (BASE_URL . '/register.php') : (BASE_URL . '/login.php'));

if (!empty($_GET['error'])) {
    $desc = trim((string) ($_GET['error_description'] ?? $_GET['error']));
    flash('err', 'ยกเลิกการเข้าสู่ระบบหรือไม่ได้รับอนุญาตจากผู้ให้บริการ (' . mb_substr($desc, 0, 120) . ')');
    redirect($fallbackUrl);
}

$state = (string) ($_GET['state'] ?? '');
$code  = (string) ($_GET['code'] ?? '');
if (
    !is_array($saved)
    || empty($saved['state'])
    || !hash_equals((string) $saved['state'], $state)
    || (string) ($saved['provider'] ?? '') !== $provider
    || (time() - (int) ($saved['ts'] ?? 0)) > 600
    || $code === ''
) {
    flash('err', 'เซสชันการยืนยันตัวตนหมดอายุหรือไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง');
    redirect($fallbackUrl);
}

$ex = social_auth_exchange_and_fetch($provider, $code);
if (empty($ex['ok']) || empty($ex['profile'])) {
    flash('err', (string) ($ex['error'] ?? 'ไม่สามารถยืนยันตัวตนกับผู้ให้บริการได้'));
    redirect($fallbackUrl);
}

$pdo = db();
$currentUser = customer_user();
$linkToId = ($mode === 'link' && $currentUser) ? (int) $currentUser['id'] : null;

$res = social_auth_find_or_create_account($pdo, $provider, $ex['profile'], $linkToId);
if (empty($res['ok']) || empty($res['account'])) {
    flash('err', (string) ($res['error'] ?? 'ไม่สามารถเข้าสู่ระบบด้วยบัญชีโซเชียลนี้ได้'));
    redirect($fallbackUrl);
}

$acc = $res['account'];
if ($mode === 'link') {
    customer_activity_log((int) $acc['id'], 'social_link', 'เชื่อมต่อบัญชี ' . ucfirst($provider));
    flash('ok', 'เชื่อมต่อบัญชี ' . ucfirst($provider) . ' เรียบร้อยแล้ว');
    redirect(BASE_URL . '/portal.php?tab=profile');
}

customer_login($acc, true);
$actType = ($res['mode'] ?? '') === 'registered' ? 'social_register' : 'social_login';
customer_activity_log((int) $acc['id'], $actType, 'เข้าสู่ระบบด้วย ' . ucfirst($provider));
if ($actType === 'social_register') {
    customer_notify($pdo, (int) $acc['id'], 'welcome', 'ยินดีต้อนรับสู่ ' . site_name(), 'สร้างบัญชีสมาชิกด้วย ' . ucfirst($provider) . ' สำเร็จแล้ว');
    flash('ok', 'สมัครสมาชิกและเข้าสู่ระบบด้วย ' . ucfirst($provider) . ' เรียบร้อยแล้ว');
} else {
    flash('ok', 'เข้าสู่ระบบด้วย ' . ucfirst($provider) . ' สำเร็จ');
}
redirect(BASE_URL . '/portal.php');
