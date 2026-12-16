<?php
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

$host = getenv('DB_HOST') ?: 'localhost';
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') ?: '';
$dbname = getenv('DB_NAME') ?: 'fire_alert_db';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
    } else {
        http_response_code(404);
        echo 'لا يوجد سجل مطابق.';
    }
} elseif ($action === 'delete') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('يجب إرسال طلب الحذف عبر POST.');
    }

    $postId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($postId === false || $postId === null) {
        http_response_code(400);
        exit('معرّف السجل غير صالح للحذف.');
    }

    $stmt = $conn->prepare('DELETE FROM reports WHERE id = ?');
    $stmt->bind_param('i', $postId);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    echo $affected > 0 ? 'تم الحذف بنجاح.' : 'لم يتم العثور على السجل المراد حذفه.';
} else {
    http_response_code(400);
    echo 'إجراء غير معروف.';
}

$conn->close();
