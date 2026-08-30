<?php
// ============================================================
// Stop-gap Database Configuration
// ============================================================

// ── TiDB Cloud Serverless ──────────────────────────────────
define('DB_HOST',    'gateway01.eu-central-1.prod.aws.tidbcloud.com');
define('DB_PORT',    4000);
define('DB_NAME',    'stopgap_db');
define('DB_USER',    '2a89o5BZsp6B62d.root');
define('DB_PASS',    'WhTLyLZ2NYi1HvbY');
define('DB_CHARSET', 'utf8mb4');
// ───────────────────────────────────────────────────────────

define('APP_NAME',    'Stop-gap');
define('APP_VERSION', '1.0.0');
define('BASE_URL',    '/website/Stop-gap');

try {
    $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        // TiDB Cloud Serverless requires SSL (empty CA = use system certs, skip CA bundle)
        PDO::MYSQL_ATTR_SSL_CA               => '',
        PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    die(json_encode(['error' => 'Database connection failed. Please check configuration.']));
}

// ============================================================
// Utility: Log Activity
// ============================================================
function log_activity($pdo, $action, $entity_type = null, $entity_id = null, $description = null) {
    try {
        $user_id = $_SESSION['user_id'] ?? null;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $stmt = $pdo->prepare("INSERT INTO activity_log (user_id, action, entity_type, entity_id, description, ip_address) VALUES (?,?,?,?,?,?)");
        $stmt->execute([$user_id, $action, $entity_type, $entity_id, $description, $ip]);
    } catch (Exception $e) {
        // Non-fatal — never break the main request due to logging failure
        error_log('log_activity failed: ' . $e->getMessage());
    }
}

// ============================================================
// Utility: Generate Patient ID
// Format: DEPT-CONDITION-### (e.g. CARD-HYP-001)
// ============================================================
function generate_patient_id($pdo, $dept_code, $condition_code) {
    $dept_code = strtoupper(trim($dept_code));
    $condition_code = strtoupper(trim($condition_code));

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            INSERT INTO patient_id_counter (dept_code, condition_code, counter)
            VALUES (?, ?, 1)
            ON DUPLICATE KEY UPDATE counter = counter + 1
        ");
        $stmt->execute([$dept_code, $condition_code]);

        $stmt = $pdo->prepare("SELECT counter FROM patient_id_counter WHERE dept_code = ? AND condition_code = ?");
        $stmt->execute([$dept_code, $condition_code]);
        $counter = $stmt->fetchColumn();

        $pdo->commit();
        return $dept_code . '-' . $condition_code . '-' . str_pad($counter, 3, '0', STR_PAD_LEFT);
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// ============================================================
// Utility: Generate Reference Numbers
// ============================================================
function generate_ref($prefix) {
    $rand = strtoupper(bin2hex(random_bytes(3))); // 6 hex chars, cryptographically random
    return strtoupper($prefix) . '-' . date('Ymd') . '-' . $rand;
}

// ============================================================
// Utility: CSRF Token
// ============================================================
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf($token = null) {
    $submitted = $token ?? ($_POST['_csrf'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $submitted)) {
        http_response_code(403);
        die('Invalid CSRF token. Please go back and try again.');
    }
}

// ============================================================
// Utility: Update last login timestamp
// ============================================================
function update_last_login($pdo, $user_id) {
    try {
        $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user_id]);
    } catch (Exception $e) {
        error_log('update_last_login failed: ' . $e->getMessage());
    }
}

// ============================================================
// RBAC: Check Access
// ============================================================
function require_role($allowed_roles) {
    if (!isset($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/index.php?error=session_expired');
        exit();
    }
    if (!in_array($_SESSION['role'], (array)$allowed_roles)) {
        header('Location: ' . BASE_URL . '/dashboard.php?error=unauthorized');
        exit();
    }
}

function has_role($roles) {
    return isset($_SESSION['role']) && in_array($_SESSION['role'], (array)$roles);
}
