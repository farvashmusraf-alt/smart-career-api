
<?php

header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "auth.php";

// Allow only GET method
if ($_SERVER["REQUEST_METHOD"] !== "GET") {

    http_response_code(405);

    echo json_encode([
        "status" => false,
        "message" => "Only GET method is allowed"
    ]);

    exit;
}

// Verify admin authentication
$admin = requireAdminAuth($conn);

// Retrieve assessments
$sql = "SELECT
            a.assessment_id,
            a.role_id,
            cr.role_name,
            a.assessment_name,
            a.total_questions,
            a.duration_minutes,
            a.created_at
        FROM assessments a
        INNER JOIN career_roles cr
            ON a.role_id = cr.role_id
        ORDER BY a.assessment_id ASC";

$result = $conn->query($sql);

if (!$result) {

    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Failed to retrieve assessments"
    ]);

    $conn->close();
    exit;
}

$assessments = [];

while ($row = $result->fetch_assoc()) {
    $assessments[] = $row;
}

echo json_encode([
    "status" => true,
    "message" => "Assessments retrieved successfully",
    "total_assessments" => count($assessments),
    "assessments" => $assessments
]);

$result->free();
$conn->close();

?>
