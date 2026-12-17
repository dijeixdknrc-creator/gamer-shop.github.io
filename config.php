<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Bangkok');
mb_internal_encoding('UTF-8');

/*
 * ค่าเริ่มต้นสำหรับเครื่อง local (XAMPP)
 * เมื่อขึ้นโฮสต์จริง ให้สร้างไฟล์ config.local.php ที่คืนค่า array เพื่อทับค่าเหล่านี้
 * ตัวอย่าง:
 *   <?php return ['base_url' => 'https://example.com', 'db_user' => '...', 'db_pass' => '...'];
 */
$defaultBase = 'http://localhost/shop';
if (PHP_SAPI !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $scheme = $https ? 'https' : 'http';
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    /* Windows PHP คืน "\" จาก dirname() ต้อง normalize ก่อนจึง rtrim ได้ถูกต้อง */
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    /* AJAX endpoints under /admin/api/ must resolve the same site root as /admin/ */
    if (basename($dir) === 'api' && basename(dirname($dir)) === 'admin') {
        $dir = rtrim(str_replace('\\', '/', dirname($dir)), '/');
    }
    if (in_array(basename($dir), ['admin', 'ai-admin', 'phone-ui'], true)) {
        $dir = rtrim(str_replace('\\', '/', dirname($dir)), '/');
    }
    if ($dir === '.' || $dir === '/' || $dir === '') {
        $dir = '';
    }
    $defaultBase = $scheme . '://' . $_SERVER['HTTP_HOST'] . $dir;
}

$config = [
    'base_url' => $defaultBase,
    'db_host'  => '127.0.0.1',
    'db_name'  => 'shop',
    'db_user'  => 'root',
    'db_pass'  => '',
    /* ใส่ใน config.local.php หรือ environment เมื่อพร้อมใช้งาน Google OAuth */
    'google_client_id'     => getenv('GOOGLE_CLIENT_ID') ?: '',
    'google_client_secret' => getenv('GOOGLE_CLIENT_SECRET') ?: '',
];

if (is_file(__DIR__ . '/config.local.php')) {
    $override = require __DIR__ . '/config.local.php';
    if (is_array($override)) {
        $config = array_merge($config, $override);
    }
}

/* Local test override: SHOP_DB_NAME=shop_scratch php -S 127.0.0.1:8099 -t <this dir> */
if (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server') {
    $testDb = getenv('SHOP_DB_NAME');
    if (is_string($testDb) && preg_match('/^[A-Za-z0-9_]+$/', $testDb)) {
        $config['db_name'] = $testDb;
    }
}

define('APP_NAME', 'GamerShop CMS');
define('DB_HOST', (string) $config['db_host']);
define('DB_USER', (string) $config['db_user']);
define('DB_PASS', (string) $config['db_pass']);
define('ROOT_DIR', __DIR__);
define('CENTRAL_DB_NAME', (string) $config['db_name']);
define('CENTRAL_BASE_URL', rtrim((string) $config['base_url'], '/\\'));

/* โหมดร้านเช่าแบบ Full-Clone Multi-Tenant (กำหนดจาก tenant_router.php ฝั่งเซิร์ฟเวอร์เท่านั้น) */
$__tCtx = (isset($GLOBALS['__GS_TENANT_CTX']) && is_array($GLOBALS['__GS_TENANT_CTX'])) ? $GLOBALS['__GS_TENANT_CTX'] : null;
if ($__tCtx !== null && !empty($__tCtx['db_name']) && !empty($__tCtx['slug'])) {
    define('TENANT_MODE', true);
    define('TENANT_ID', (int) $__tCtx['id']);
    define('TENANT_CODE', (string) $__tCtx['tenant_code']);
    define('TENANT_SLUG', (string) $__tCtx['slug']);
    define('TENANT_DB_NAME', (string) $__tCtx['db_name']);
    define('TENANT_EXPIRES_AT', (string) ($__tCtx['expires_at'] ?? ''));
    define('TENANT_STATUS', (string) ($__tCtx['status'] ?? 'active'));
    define('BASE_URL', CENTRAL_BASE_URL . '/s/' . rawurlencode(TENANT_SLUG));
    define('DB_NAME', TENANT_DB_NAME);
    define('UPLOAD_ROOT', __DIR__ . '/uploads/tenants/' . preg_replace('/[^A-Za-z0-9_-]/', '', TENANT_CODE));
} else {
    define('TENANT_MODE', false);
    define('BASE_URL', CENTRAL_BASE_URL);
    define('DB_NAME', CENTRAL_DB_NAME);
    define('UPLOAD_ROOT', __DIR__ . '/uploads');
}
define('GOOGLE_CLIENT_ID', (string) ($config['google_client_id'] ?? ''));
define('GOOGLE_CLIENT_SECRET', (string) ($config['google_client_secret'] ?? ''));

if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(self), camera=()');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    if (TENANT_MODE) {
        session_name('GS_T_' . TENANT_ID);
    }
    $cookiePath = (string) (parse_url(BASE_URL, PHP_URL_PATH) ?: '/');
    $cookieSecure = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    session_set_cookie_params([
        'path' => rtrim($cookiePath, '/') . '/',
        'secure' => $cookieSecure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

function central_db(): PDO
{
    if (!TENANT_MODE) {
        return db();
    }
    static $cpdo = null;
    if ($cpdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . CENTRAL_DB_NAME . ';charset=utf8mb4';
        $cpdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $cpdo;
}
