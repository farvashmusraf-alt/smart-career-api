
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

// Verify student token
$studentAuth = requireStudentAuth($conn);

// Get authenticated student ID
$student_id = intval($studentAuth["student_id"]);

// Get completed assessment results
$sql = "SELECT
            r.result_id,
            aa.attempt_id,
            r.percentage,
            r.total_score,
            r.total_questions,
            r.completed_at
        FROM assessment_results r
        INNER JOIN assessment_attempts aa
            ON r.attempt_id = aa.attempt_id
        WHERE aa.student_id = ?
        ORDER BY r.completed_at DESC";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Unable to retrieve student progress"
    ]);

    $conn->close();
    exit;
}

$stmt->bind_param("i", $student_id);
$stmt->execute();

$result = $stmt->get_result();

$assessments = [];
$total_percentage = 0;

while ($row = $result->fetch_assoc()) {

    $row["percentage"] = (float) $row["percentage"];

    $assessments[] = $row;

    $total_percentage += $row["percentage"];
}

$total_assessments = count($assessments);

if ($total_assessments > 0) {

    $average_percentage =
        $total_percentage / $total_assessments;

    $latest_percentage =
        $assessments[0]["percentage"];

    $previous_percentage = null;
    $improvement = null;

    if ($total_assessments >= 2) {

        $previous_percentage =
            $assessments[1]["percentage"];

        $improvement =
            $latest_percentage - $previous_percentage;
    }

    $progress = [
        "total_assessments" => $total_assessments,
        "average_percentage" => round($average_percentage, 2),
        "latest_percentage" => $latest_percentage,
        "previous_percentage" => $previous_percentage,
        "improvement" => $improvement !== null
            ? round($improvement, 2)
            : null,
        "progress_status" => $improvement === null
            ? "Not Enough Data"
            : ($improvement > 0
                ? "Improved"
                : ($improvement < 0
                    ? "Needs Improvement"
                    : "No Change"))
    ];

    $message = "Student progress retrieved successfully";

} else {

    $progress = [
        "total_assessments" => 0,
        "average_percentage" => 0,
        "latest_percentage" => null,
        "previous_percentage" => null,
        "improvement" => null,
        "progress_status" => "No Assessment Completed"
    ];

    $message = "No assessment progress found";
}

// Send response
echo json_encode([
    "status" => true,
    "message" => $message,
    "student_id" => $student_id,
    "progress" => $progress,
    "assessments" => $assessments
], JSON_PRETTY_PRINT);

$stmt->close();
$conn->close();

?>
