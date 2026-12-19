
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

if (!isset($_GET["keyword"]) || trim($_GET["keyword"]) === "") {
    echo json_encode([
        "status" => false,
        "message" => "Search keyword is required"
    ]);
    exit;
}

$keyword = trim($_GET["keyword"]);
$search = "%" . $keyword . "%";

$sql = "
    SELECT
        s.student_id,
        s.student_name,
        s.email,
        s.phone,
        s.department,
        s.year_of_study,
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
    WHERE
        s.student_name LIKE ?
        OR s.email LIKE ?
        OR s.department LIKE ?
    ORDER BY s.created_at DESC
    LIMIT 50
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    echo json_encode([
        "status" => false,
        "message" => "Search query preparation failed"
    ]);
    exit;
}

$stmt->bind_param("sss", $search, $search, $search);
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
    "message" => count($students) > 0
        ? "Students found successfully"
        : "No students found",
    "search_keyword" => $keyword,
    "total_students" => count($students),
    "students" => $students
], JSON_PRETTY_PRINT);
?>
