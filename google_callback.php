<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

function gs_google_fail(string $message): never
{
    flash('error', $message);
    redirect(BASE_URL . '/login.php');
}

function gs_google_http(string $url, array $headers, ?string $postFields = null): ?array
{
    if (!function_exists('curl_init')) return null;
    $ch = curl_init($url);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_USERAGENT      => 'GamerShop-OAuth/1.0',
    ];
    if ($postFields !== null) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = $postFields;
    }
    curl_setopt_array($ch, $options);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($raw === false || $code < 200 || $code >= 300) return null;
    $data = json_decode((string) $raw, true);
    return is_array($data) ? $data : null;
}

if (!google_oauth_enabled()) {
    http_response_code(503);
    exit('Google Login ยังไม่ได้ตั้งค่า Client ID/Secret ของร้าน');
}

$oauth = $_SESSION['google_oauth'] ?? null;
unset($_SESSION['google_oauth']);
if (!is_array($oauth) || !isset($oauth['state'], $oauth['verifier'], $oauth['created'])) {
    gs_google_fail('การเข้าสู่ระบบด้วย Google หมดอายุ กรุณาลองใหม่');
}
if (time() - (int) $oauth['created'] > 600) {
    gs_google_fail('การเข้าสู่ระบบด้วย Google หมดอายุ กรุณาลองใหม่');
}
$state = (string) ($_GET['state'] ?? '');
if (!hash_equals((string) $oauth['state'], $state)) {
    gs_google_fail('คำขอเข้าสู่ระบบด้วย Google ไม่ถูกต้อง กรุณาลองใหม่');
}
if (!empty($_GET['error'])) {
    gs_google_fail('ยกเลิกการเข้าสู่ระบบด้วย Google แล้ว');
}
$code = (string) ($_GET['code'] ?? '');
if ($code === '') {
    gs_google_fail('ไม่พบรหัสยืนยันจาก Google กรุณาลองใหม่');
}

$token = gs_google_http('https://oauth2.googleapis.com/token',
    ['Content-Type: application/x-www-form-urlencoded'],
    http_build_query([
        'client_id'     => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'code'          => $code,
        'code_verifier' => (string) $oauth['verifier'],
        'grant_type'    => 'authorization_code',
        'redirect_uri'  => google_oauth_redirect_uri(),
    ], '', '&', PHP_QUERY_RFC3986)
);
$accessToken = is_array($token) ? (string) ($token['access_token'] ?? '') : '';
if ($accessToken === '') {
    gs_google_fail('เชื่อมต่อ Google ไม่สำเร็จ กรุณาลองใหม่ในภายหลัง');
}

$profile = gs_google_http('https://openidconnect.googleapis.com/v1/userinfo',
    ['Authorization: Bearer ' . $accessToken, 'Accept: application/json']
);
$subject = is_array($profile) ? trim((string) ($profile['sub'] ?? '')) : '';
$email = is_array($profile) ? strtolower(trim((string) ($profile['email'] ?? ''))) : '';
$verified = is_array($profile) && !empty($profile['email_verified']);
if ($subject === '' || strlen($subject) > 190 || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$verified) {
    gs_google_fail('บัญชี Google ไม่มีอีเมลที่ยืนยันแล้ว กรุณาลองใหม่');
}

$mode = (string) ($oauth['mode'] ?? 'login') === 'link' ? 'link' : 'login';
$current = customer_user();
$pdo = db();
try {
    $pdo->beginTransaction();
    $oauthSt = $pdo->prepare('SELECT account_id FROM customer_oauth_accounts
                              WHERE provider="google" AND provider_subject=? LIMIT 1');
    $oauthSt->execute([$subject]);
    $linkedAccountId = (int) ($oauthSt->fetchColumn() ?: 0);

    $emailSt = $pdo->prepare('SELECT id, status FROM customer_accounts WHERE email=? LIMIT 1');
    $emailSt->execute([$email]);
    $byEmail = $emailSt->fetch();

    if ($linkedAccountId > 0) {
        if ($mode === 'link' && (!$current || (int) $current['id'] !== $linkedAccountId)) {
            $pdo->rollBack();
            gs_google_fail('บัญชี Google นี้เชื่อมกับสมาชิกอื่นแล้ว');
        }
        $accountId = $linkedAccountId;
        $isNew = false;
    } elseif ($byEmail) {
        if ($mode !== 'link' || !$current || (int) $current['id'] !== (int) $byEmail['id']) {
            $pdo->rollBack();
            gs_google_fail('มีบัญชีด้วยอีเมลนี้แล้ว กรุณาเข้าสู่ระบบด้วยรหัสผ่านก่อน แล้วจึงเชื่อม Google ในหน้าความปลอดภัย');
        }
        $accountId = (int) $byEmail['id'];
        $isNew = false;
    } else {
        $base = 'g' . substr(preg_replace('/[^a-z0-9]/', '', strtolower($subject)) ?: 'user', 0, 12);
        $username = $base;
        $suffix = 1;
        $check = $pdo->prepare('SELECT 1 FROM customer_accounts WHERE username=? LIMIT 1');
        while (true) {
            $check->execute([$username]);
            if (!$check->fetchColumn()) break;
            $username = $base . $suffix++;
        }
        $displayName = trim((string) ($profile['name'] ?? ($profile['given_name'] ?? 'Google User')));
        if ($displayName === '') $displayName = 'Google User';
        $insert = $pdo->prepare('INSERT INTO customer_accounts
            (username, display_name, phone, email, password_hash, status, created_at, updated_at)
            VALUES (?, ?, NULL, ?, ?, "active", NOW(), NOW())');
        $insert->execute([
            mb_substr($username, 0, 30),
            mb_substr($displayName, 0, 120),
            $email,
            password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        ]);
        $accountId = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO customer_preferences (account_id) VALUES (?)')->execute([$accountId]);
        customer_activity_log($accountId, 'register_google', 'สมัครสมาชิกด้วย Google');
        $isNew = true;
    }

    if (!$linkedAccountId) {
        $pdo->prepare('INSERT INTO customer_oauth_accounts
            (account_id, provider, provider_subject, email, created_at)
            VALUES (?, "google", ?, ?, NOW())')->execute([$accountId, $subject, $email]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Google OAuth link failed: ' . $e->getMessage());
    gs_google_fail('เชื่อมบัญชี Google ไม่สำเร็จ กรุณาลองใหม่');
}

$accountSt = $pdo->prepare('SELECT id, username, display_name, phone, email, status, created_at FROM customer_accounts WHERE id=? LIMIT 1');
$accountSt->execute([$accountId]);
$account = $accountSt->fetch();
if (!$account || (string) $account['status'] !== 'active') {
    gs_google_fail('บัญชีนี้ถูกระงับการใช้งาน กรุณาติดต่อเจ้าหน้าที่');
}

if ($mode === 'link') {
    flash('success', 'เชื่อมบัญชี Google แล้ว');
    redirect(BASE_URL . '/portal.php?tab=security');
}

customer_login($account, true);
flash('success', $isNew ? 'สร้างบัญชีด้วย Google เรียบร้อย' : 'เข้าสู่ระบบด้วย Google เรียบร้อย');
redirect(BASE_URL . '/portal.php');
