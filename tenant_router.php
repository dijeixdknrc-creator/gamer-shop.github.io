<?php
declare(strict_types=1);
/**
 * Full-Clone Multi-Tenant Front Controller (/shop/s/<slug>/... และรองรับ Subdomain ในอนาคต)
 * 1. เชื่อมฐานข้อมูลศูนย์กลางก่อน load config.php เพื่อ Resolve ร้านเช่าจากฝั่งเซิร์ฟเวอร์เท่านั้น
 * 2. ตรวจสถานะร้าน/วันหมดอายุ (หากหมดอายุ/ระงับ ห้ามลบข้อมูล และให้เจ้าของร้านเข้าหน้าต่ออายุได้)
 * 3. ตั้งค่า $GLOBALS['__GS_TENANT_CTX'] แล้ว Dispatch เข้าสู่โค้ดเต็ม 100% ของ GamerShop
 *    โดยแยก Database (shop_t_<slug>), PHP Session (GS_T_<id>), Cookie Path และ Upload Folder ขาดจากร้านหลักและร้านอื่น
 */

date_default_timezone_set('Asia/Bangkok');
mb_internal_encoding('UTF-8');

/* ---------- 1. อ่านค่าเชื่อมต่อ Central DB (ไม่ใช้ config.php เพื่อยังไม่กำหนด constant ก่อนรู้ tenant) ---------- */
$dbCfg = ['db_host' => '127.0.0.1', 'db_name' => 'shop', 'db_user' => 'root', 'db_pass' => ''];
if (is_file(__DIR__ . '/config.local.php')) {
    $ov = require __DIR__ . '/config.local.php';
    if (is_array($ov)) {
        $dbCfg = array_merge($dbCfg, $ov);
    }
}
if (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server') {
    $envDb = getenv('SHOP_DB_NAME');
    if (is_string($envDb) && preg_match('/^[A-Za-z0-9_]+$/', $envDb)) {
        $dbCfg['db_name'] = $envDb;
    }
}

$centralPdo = new PDO(
    'mysql:host=' . $dbCfg['db_host'] . ';dbname=' . $dbCfg['db_name'] . ';charset=utf8mb4',
    (string) $dbCfg['db_user'],
    (string) $dbCfg['db_pass'],
    [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]
);

$https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
$scheme = $https ? 'https' : 'http';
$httpHost = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$routerScript = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/shop/tenant_router.php'));
$centralPath = rtrim(str_replace('\\', '/', dirname($routerScript)), '/');
if ($centralPath === '.' || $centralPath === '/') {
    $centralPath = '';
}
$centralBaseUrl = $scheme . '://' . $httpHost . $centralPath;

$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

/* ---------- 2. Resolve Tenant จาก Domain / Path Slug ฝั่งเซิร์ฟเวอร์ ---------- */
$pathSlug = strtolower(trim((string) ($_GET['t'] ?? '')));
$pathSlug = trim(preg_replace('/[^a-z0-9-]+/', '-', $pathSlug) ?? '', '-');
$routeRaw = trim((string) ($_GET['r'] ?? ''), '/');

$tenant = null;
$hostNoPort = strtolower(preg_replace('/:\d+$/', '', $httpHost) ?? $httpHost);
if ($hostNoPort !== '' && $hostNoPort !== 'localhost' && $hostNoPort !== '127.0.0.1' && !str_ends_with($hostNoPort, '.trycloudflare.com')) {
    $st = $centralPdo->prepare("SELECT t.* FROM tenants t
                                JOIN tenant_domains d ON d.tenant_id = t.id
                                WHERE d.host_value = ? AND d.domain_type IN ('subdomain','custom_domain') AND d.is_verified = 1
                                LIMIT 1");
    $st->execute([$hostNoPort]);
    $tenant = $st->fetch() ?: null;
}
if (!$tenant && $pathSlug !== '') {
    $st = $centralPdo->prepare('SELECT * FROM tenants WHERE slug = ? LIMIT 1');
    $st->execute([$pathSlug]);
    $tenant = $st->fetch() ?: null;
}

if (!$tenant) {
    http_response_code(404);
    ?><!doctype html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ไม่พบร้านค้า</title>
    <style>body{margin:0;min-height:100vh;display:grid;place-items:center;font-family:system-ui,sans-serif;background:#0b1120;color:#e2e8f0;padding:20px}.box{max-width:460px;background:#111c33;border:1px solid #1e3a8a;border-radius:18px;padding:28px;text-align:center}a{display:inline-block;margin-top:14px;padding:10px 18px;border-radius:10px;background:#2563eb;color:#fff;text-decoration:none;font-weight:700}</style></head>
    <body><div class="box"><h2>ไม่พบเว็บไซต์ร้านค้านี้</h2><p>รหัสร้าน <code><?= $h($pathSlug) ?></code> ยังไม่ได้ลงทะเบียนในระบบศูนย์กลาง</p><a href="<?= $h($centralBaseUrl) ?>/rental.php">ดูแพ็กเกจเช่าเว็บไซต์ →</a></div></body></html><?php
    exit;
}

/* ---------- 3. ตรวจสอบวันหมดอายุอัตโนมัติ (ห้ามลบข้อมูลร้าน/ลูกค้า) ---------- */
if ((string) $tenant['status'] === 'active' && !empty($tenant['expires_at']) && strtotime((string) $tenant['expires_at']) < time()) {
    $centralPdo->prepare("UPDATE tenants SET status = 'expired' WHERE id = ? AND status = 'active'")->execute([(int) $tenant['id']]);
    $centralPdo->prepare("UPDATE tenant_subscriptions SET status = 'expired' WHERE tenant_id = ? AND status = 'active' AND expires_at < NOW()")->execute([(int) $tenant['id']]);
    $tenant['status'] = 'expired';
}

/* ---------- 4. บังคับ Trailing Slash สำหรับ /s/<slug>, /s/<slug>/admin, /s/<slug>/phone-ui ---------- */
$reqUriPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
$reqQuery = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY) ?: '');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && in_array($routeRaw, ['', 'admin', 'ai-admin', 'phone-ui'], true) && !str_ends_with($reqUriPath, '/')) {
    $dest = $centralBaseUrl . '/s/' . rawurlencode((string) $tenant['slug']) . ($routeRaw !== '' ? '/' . $routeRaw : '') . '/';
    if ($reqQuery !== '') {
        $dest .= '?' . $reqQuery;
    }
    header('Location: ' . $dest, true, 302);
    exit;
}

/* ---------- 5. กำหนดเป้าหมายไฟล์ PHP ภายใต้ระบบเต็ม GamerShop (ป้องกันการเข้าไฟล์ศูนย์กลาง/ลับ) ---------- */
$targetRel = $routeRaw;
if ($targetRel === '') {
    $targetRel = 'index.php';
} elseif ($targetRel === 'admin') {
    $targetRel = 'admin/index.php';
} elseif ($targetRel === 'ai-admin') {
    $targetRel = 'ai-admin/dashboard.php';
} elseif ($targetRel === 'phone-ui') {
    $targetRel = 'phone-ui/index.php';
} elseif (in_array($targetRel, ['track', 'account', 'login', 'register', 'cart', 'news', 'support'], true)) {
    $targetRel .= '.php';
}

// บล็อกไฟล์ระบบศูนย์กลางและไฟล์ต้องห้ามไม่ให้ร้านเช่าเรียกใช้ได้เด็ดขาด
$blockedTargets = [
    'config.php', 'config.local.php', 'setup.php', 'rental.php', 'tenant_router.php',
    'admin/rentals.php', 'admin/backup.php',
];
if (
    !preg_match('#^[a-zA-Z0-9_./-]+\.php$#', $targetRel)
    || str_contains($targetRel, '..')
    || str_starts_with($targetRel, 'includes/')
    || str_starts_with($targetRel, 'migrations/')
    || str_starts_with($targetRel, 'tenant/')
    || str_starts_with($targetRel, 'admin/platform_')
    || in_array($targetRel, $blockedTargets, true)
) {
    http_response_code(404);
    exit('Page not found');
}

$targetAbs = realpath(__DIR__ . '/' . $targetRel);
$rootReal = realpath(__DIR__);
if ($targetAbs === false || $rootReal === false || !str_starts_with($targetAbs, $rootReal . DIRECTORY_SEPARATOR) || !is_file($targetAbs)) {
    http_response_code(404);
    exit('Page not found');
}

/* ---------- 6. ตรวจสถานะร้าน (ถ้าหมดอายุ/ระงับ/รออนุมัติ อนุญาตเฉพาะหน้าล็อกอิน+ต่ออายุของเจ้าของร้าน) ---------- */
$allowedWhenInactive = ['admin/login.php', 'admin/logout.php', 'admin/rental_billing.php'];
if ((string) $tenant['status'] !== 'active' || empty($tenant['db_name'])) {
    if (empty($tenant['db_name']) || !in_array($targetRel, $allowedWhenInactive, true)) {
        http_response_code(503);
        $stMap = ['pending' => 'รออนุมัติ', 'expired' => 'หมดอายุ', 'suspended' => 'ถูกระงับ'];
        $stText = $stMap[(string) $tenant['status']] ?? (string) $tenant['status'];
        $reason = (string) ($tenant['suspend_reason'] ?? '');
        if ((string) $tenant['status'] === 'expired') {
            $reason = 'สัญญาเช่าเว็บไซต์หมดอายุเมื่อ ' . (!empty($tenant['expires_at']) ? date('d/m/Y H:i', strtotime((string) $tenant['expires_at'])) : '—') . ' (ข้อมูลร้านและลูกค้ายังถูกเก็บรักษาไว้ครบถ้วน)';
        } elseif ((string) $tenant['status'] === 'pending') {
            $reason = 'ร้านค้านี้อยู่ระหว่างรอการตรวจสอบและอนุมัติจากผู้ดูแลศูนย์กลาง';
        }
        $tenantAdminBilling = $centralBaseUrl . '/s/' . rawurlencode((string) $tenant['slug']) . '/admin/rental_billing.php';
        ?><!doctype html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $h((string) $tenant['shop_name']) ?> — <?= $h($stText) ?></title>
        <style>body{margin:0;min-height:100vh;display:grid;place-items:center;font-family:system-ui,sans-serif;background:radial-gradient(circle at top,#172554,#0b1120);color:#e2e8f0;padding:20px}.box{max-width:500px;background:#111c33;border:1px solid #38bdf866;border-radius:20px;padding:30px;text-align:center;box-shadow:0 18px 50px rgba(0,0,0,.45)}.badge{display:inline-block;padding:4px 12px;border-radius:999px;background:#dc262633;border:1px solid #f87171;color:#fecaca;font-size:.82rem;font-weight:700;margin-bottom:10px}a{display:inline-block;margin:8px 4px 0;padding:10px 16px;border-radius:10px;background:#2563eb;color:#fff;text-decoration:none;font-weight:700;font-size:.9rem}a.sec{background:#1e293b;border:1px solid #475569}</style></head>
        <body><div class="box">
          <div class="badge">สถานะร้าน: <?= $h($stText) ?></div>
          <h2 style="margin:6px 0 8px"><?= $h((string) $tenant['shop_name']) ?></h2>
          <p style="color:#cbd5e1;line-height:1.6"><?= $h($reason ?: 'ร้านค้าปิดให้บริการชั่วคราว') ?></p>
          <div>
            <?php if (!empty($tenant['db_name'])): ?>
              <a href="<?= $h($tenantAdminBilling) ?>">🛠 สำหรับเจ้าของร้าน (ต่ออายุ/ตรวจสอบสถานะ)</a>
            <?php endif; ?>
            <a class="sec" href="<?= $h($centralBaseUrl) ?>/index.php">กลับศูนย์กลางหลัก</a>
          </div>
        </div></body></html><?php
        exit;
    }
}

/* ---------- 7. ตรวจและซิงก์โครงสร้างฐานข้อมูลอัตโนมัติเมื่อเว็บหลักมีการอัปเดตตาราง/คอลัมน์ใหม่ ---------- */
if (!empty($tenant['db_name'])) {
    require_once __DIR__ . '/includes/tenant_sync.php';
    $currentCentralSig = tenant_sync_central_signature($centralPdo, (string) $dbCfg['db_name'], false);
    if ((string) ($tenant['synced_schema_hash'] ?? '') !== $currentCentralSig) {
        tenant_sync_one(
            $centralPdo,
            $tenant,
            (string) $dbCfg['db_host'],
            (string) $dbCfg['db_user'],
            (string) $dbCfg['db_pass'],
            (string) $dbCfg['db_name'],
            ['sync_schema' => true, 'sync_roles' => true]
        );
        $tenant['synced_schema_hash'] = $currentCentralSig;
    }
}

/* ---------- 8. เปิดใช้งาน Tenant Runtime Context และ Dispatch เข้าสู่ระบบเต็ม 100% ---------- */
$GLOBALS['__GS_TENANT_CTX'] = $tenant;
$_SERVER['SCRIPT_NAME'] = $centralPath . '/' . $targetRel;
unset($_GET['t'], $_GET['r']);
chdir(dirname($targetAbs));
require $targetAbs;
