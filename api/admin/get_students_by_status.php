
<?php
header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "auth.php";
$admin = requireAdminAuth($conn);
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    echo json_encode([
        "status" => false,
        "message" => "Only GET method is allowed"
    ]);
    exit;
}

if (!isset($_GET["account_status"])) {
    echo json_encode([
        "status" => false,
        "message" => "Account status is required"
    ]);
    exit;
}

$account_status = trim($_GET["account_status"]);

if (!in_array($account_status, ["active", "inactive"], true)) {
    echo json_encode([
        "status" => false,
        "message" => "Status must be active or inactive"
    ]);
    exit;
}

$sql = "
    SELECT
        s.student_id,
        s.student_name,
        s.email,
        s.phone,
        s.department,
        s.year_of_study,
        s.account_status,
        s.created_at,
        cr.role_name
    FROM students s
    LEFT JOIN (
        SELECT sc1.student_id, sc1.role_id, sc1.selected_at
        FROM student_careers sc1
        INNER JOIN (
            SELECT student_id, MAX(student_career_id) AS latest_career_id
            FROM student_careers
            GROUP BY student_id
        ) latest
            ON latest.latest_career_id = sc1.student_career_id
    ) sc
        ON s.student_id = sc.student_id
    LEFT JOIN career_roles cr
        ON sc.role_id = cr.role_id
    WHERE s.account_status = ?
    ORDER BY s.created_at DESC
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    echo json_encode([
        "status" => false,
        "message" => "Query preparation failed"
    ]);
    exit;
}

$stmt->bind_param("s", $account_status);
$stmt->execute();

$result = $stmt->get_result();

$students = [];

while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}

$stmt->close();
$conn->close();

echo json_encode([
    "status" => true,
    "message" => "Student list retrieved successfully",
    "account_status" => $account_status,
    "total_students" => count($students),
    "students" => $students
], JSON_PRETTY_PRINT);
?>
