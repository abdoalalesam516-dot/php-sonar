<?php
declare(strict_types=1);

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Strict',
    'use_strict_mode' => true,
]);

ini_set('display_errors', '0');
error_reporting(E_ALL);

$host = getenv('DB_HOST') ?: 'localhost';
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') ?: '';
$dbname = getenv('DB_NAME') ?: 'fire_alert_db';
$auditLogPath = __DIR__ . '/logs/delete_audit.log';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function getOrCreateCsrfToken(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token): bool
{
    if (!is_string($token) || $token === '' || empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function writeDeleteAuditLog(string $logFile, array $entry): void
{
    $dir = dirname($logFile);
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }

    $entry['timestamp_utc'] = gmdate('c');
    $entry['ip'] = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $entry['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';

    $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    if ($line !== false) {
        file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
    }
}

try {
    $conn = new mysqli($host, $user, $pass, $dbname);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    error_log('Database connection error: ' . $e->getMessage());
    http_response_code(500);
    exit('تعذر الاتصال بقاعدة البيانات حالياً.');
}

$action = filter_input(INPUT_GET, 'action', FILTER_SANITIZE_SPECIAL_CHARS) ?? '';
$csrfToken = getOrCreateCsrfToken();

if ($action === 'view') {
    $idRaw = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($idRaw === false || $idRaw === null) {
        http_response_code(400);
        exit('معرّف السجل غير صالح.');
    }

    $stmt = $conn->prepare('SELECT id, title, fire_size, created_at FROM reports WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $idRaw);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row !== null) {
        echo '<h2>' . escapeHtml((string) $row['title']) . '</h2>';
        echo '<p>الحجم: ' . escapeHtml((string) $row['fire_size']) . '</p>';
        echo '<p>التاريخ: ' . escapeHtml((string) $row['created_at']) . '</p>';

        echo '<form method="POST" action="?action=delete">';
        echo '<input type="hidden" name="id" value="' . (int) $row['id'] . '">';
        echo '<input type="hidden" name="csrf_token" value="' . escapeHtml($csrfToken) . '">';
        echo '<button type="submit">حذف السجل</button>';
        echo '</form>';
    } else {
        http_response_code(404);
        echo 'لا يوجد سجل مطابق.';
    }
} elseif ($action === 'delete') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('يجب إرسال طلب الحذف عبر POST.');
    }

    $submittedToken = filter_input(INPUT_POST, 'csrf_token', FILTER_UNSAFE_RAW);
    $postId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if (!verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
        writeDeleteAuditLog($auditLogPath, [
            'event' => 'delete_report',
            'status' => 'rejected_csrf',
            'target_id' => $postId ?: null,
        ]);
        http_response_code(403);
        exit('فشل التحقق الأمني (CSRF Token غير صالح).');
    }

    if ($postId === false || $postId === null) {
        writeDeleteAuditLog($auditLogPath, [
            'event' => 'delete_report',
            'status' => 'invalid_id',
            'target_id' => null,
        ]);
        http_response_code(400);
        exit('معرّف السجل غير صالح للحذف.');
    }

    $selectStmt = $conn->prepare('SELECT id, title, fire_size FROM reports WHERE id = ? LIMIT 1');
    $selectStmt->bind_param('i', $postId);
    $selectStmt->execute();
    $targetRow = $selectStmt->get_result()->fetch_assoc();
    $selectStmt->close();

    if ($targetRow === null) {
        writeDeleteAuditLog($auditLogPath, [
            'event' => 'delete_report',
            'status' => 'not_found',
            'target_id' => $postId,
        ]);
        http_response_code(404);
        exit('لم يتم العثور على السجل المراد حذفه.');
    }

    $delStmt = $conn->prepare('DELETE FROM reports WHERE id = ?');
    $delStmt->bind_param('i', $postId);
    $delStmt->execute();
    $affected = $delStmt->affected_rows;
    $delStmt->close();

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    writeDeleteAuditLog($auditLogPath, [
        'event' => 'delete_report',
        'status' => $affected > 0 ? 'deleted' : 'no_rows_affected',
        'target_id' => (int) $targetRow['id'],
        'deleted_title' => (string) $targetRow['title'],
        'deleted_fire_size' => (string) $targetRow['fire_size'],
    ]);

    echo $affected > 0 ? 'تم الحذف بنجاح.' : 'لم يتم حذف أي سجل.';
} else {
    http_response_code(400);
    echo 'إجراء غير معروف.';
}

$conn->close();
