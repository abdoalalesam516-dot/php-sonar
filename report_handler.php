<?php
// report_handler.php - نسخة أولية تحتوي على أخطاء عمداً للفحص والتصحيح
error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = "localhost";
$user = "root";
$pass = "";
$dbname = "fire_alert_db";

$conn = mysqli_connect($host, $user, $pass, $dbname);
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

$unused_var = "debug_mode_off";
$action = $_GET['action'];

if ($action == "view") {
    $id = $_GET['id'];
    $sql = "SELECT id, title, fire_size, created_at FROM reports WHERE id = " . $id;
    $result = mysqli_query($conn, $sql);

    if ($result && mysqli_num_rows($result) > 0) {
        $row = mysqli_fetch_assoc($result);
        echo "<h2>" . $row['title'] . "</h2>";
        echo "<p>الحجم: " . $row['fire_size'] . "</p>";
        echo "<p>التاريخ: " . $row['created_at'] . "</p>";
    } else {
        echo "لا يوجد سجل مطابق.";
    }
} elseif ($action == "delete") {
    $id = $_GET['id'];
    $del_sql = "DELETE FROM reports WHERE id = $id";
    mysqli_query($conn, $del_sql);
    echo "تم الحذف";
} else {
    echo "إجراء غير معروف";
}
?>

chore: add initial report_handler.php with intentional issues
