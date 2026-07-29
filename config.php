<?php

// --- Database ---
define('DB_HOST', 'sql113.infinityfree.com');
define('DB_USER', '');
define('DB_PASS', '');
define('DB_NAME', '');

// --- Session security ---
define('SESSION_TIMEOUT', 1800);  // 30 minutes idle
define('MAX_LOGIN_ATTEMPTS', 5);  // attempts before lockout
define('LOCKOUT_MINUTES', 15);    // lockout duration

// Security headers (output before any HTML)
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');

// Secure session cookie settings
ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_samesite', 'Lax');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Database connection ---
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die('<div style="font-family:sans-serif;padding:40px;text-align:center;">
        <h2>⚠️ Database Connection Failed</h2>
        <p>Please check <strong>config.php</strong> and ensure your database is running.</p>
    </div>');
}
$conn->set_charset('utf8mb4');

// ============================================================
//  AUTH HELPERS
// ============================================================

function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: index.php');
        exit();
    }
    // Session timeout check
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_TIMEOUT) {
        session_unset();
        session_destroy();
        header('Location: index.php?msg=timeout');
        exit();
    }
    $_SESSION['last_activity'] = time();
}

function requireRole(...$roles) {
    requireLogin();
    if (!in_array($_SESSION['role'], $roles)) {
        header('Location: dashboard.php');
        exit();
    }
}

// ============================================================
//  CSRF HELPERS
// ============================================================

function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken()) . '">';
}

function verifyCsrf(): void {
    if (
        !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        http_response_code(403);
        die('<div style="font-family:sans-serif;padding:40px;text-align:center;">
            <h2>⚠️ Invalid Request</h2>
            <p>Security check failed. <a href="javascript:history.back()">Go back</a> and try again.</p>
        </div>');
    }
}

// ============================================================
//  RATE LIMITING (login brute-force protection)
// ============================================================

function getLoginAttempts(mysqli $conn, string $email): int {
    $stmt = $conn->prepare(
        "SELECT COUNT(*) FROM login_attempts
         WHERE email = ? AND attempted_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)"
    );
    $mins = LOCKOUT_MINUTES;
    $stmt->bind_param('si', $email, $mins);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
    return (int)$count;
}

function recordLoginAttempt(mysqli $conn, string $email): void {
    $ip   = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $stmt = $conn->prepare("INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)");
    $stmt->bind_param('ss', $email, $ip);
    $stmt->execute();
    $stmt->close();
}

function clearLoginAttempts(mysqli $conn, string $email): void {
    $stmt = $conn->prepare("DELETE FROM login_attempts WHERE email = ?");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $stmt->close();
}

// ============================================================
//  OUTPUT HELPER
// ============================================================
function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
?>