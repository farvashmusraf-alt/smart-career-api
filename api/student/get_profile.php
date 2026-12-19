
<?php

header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "../../config/student_auth.php";

// Allow POST only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);

    echo json_encode([
        "status" => false,
        "message" => "Only POST method is allowed"
    ]);

    exit;
}

// Verify authentication token
$studentAuth = requireStudentAuth($conn);

// Get authenticated student ID
$student_id = intval($studentAuth["student_id"]);

// Get student profile
$sql = "SELECT
            s.student_id,
            s.student_name,
            s.email,
            s.phone,
            s.department,
            s.year_of_study,
            s.created_at,
            cr.role_id,
            cr.role_name
        FROM students s
        LEFT JOIN student_careers sc
            ON s.student_id = sc.student_id
        LEFT JOIN career_roles cr
            ON sc.role_id = cr.role_id
        WHERE s.student_id = ?";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Unable to retrieve student profile"
    ]);

    $conn->close();
    exit;
}

$stmt->bind_param("i", $student_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 0) {
    http_response_code(404);

    echo json_encode([
        "status" => false,
        "message" => "Student not found"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

$profile = $result->fetch_assoc();

// Send profile response
echo json_encode([
    "status" => true,
    "message" => "Student profile retrieved successfully",
    "profile" => $profile
], JSON_PRETTY_PRINT);

$stmt->close();
$conn->close();

?>
