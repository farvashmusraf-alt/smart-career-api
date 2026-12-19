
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

if (!isset($_GET["student_id"]) || !is_numeric($_GET["student_id"])) {
    echo json_encode([
        "status" => false,
        "message" => "Valid student_id is required"
    ]);
    exit;
}

$student_id = (int) $_GET["student_id"];

if ($student_id <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid student ID"
    ]);
    exit;
}

// Check whether student exists
$check_sql = "SELECT student_id, student_name
              FROM students
              WHERE student_id = ?";

$check_stmt = $conn->prepare($check_sql);
$check_stmt->bind_param("i", $student_id);
$check_stmt->execute();

$student_result = $check_stmt->get_result();

if ($student_result->num_rows === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Student not found"
    ]);
    exit;
}

$student = $student_result->fetch_assoc();
$check_stmt->close();

// Get performance summary
$sql = "
    SELECT
        COUNT(DISTINCT aa.attempt_id) AS total_attempts,

        COUNT(DISTINCT CASE
            WHEN aa.status = 'completed'
            THEN aa.attempt_id
        END) AS completed_assessments,

        COUNT(DISTINCT CASE
            WHEN aa.status = 'in_progress'
            THEN aa.attempt_id
        END) AS in_progress_assessments,

        COUNT(DISTINCT CASE
            WHEN aa.status = 'timed_out'
            THEN aa.attempt_id
        END) AS timed_out_assessments,

        COUNT(DISTINCT ar.result_id) AS total_results,

        COALESCE(SUM(ar.correct_answers), 0)
            AS total_correct_answers,

        COALESCE(SUM(ar.wrong_answers), 0)
            AS total_wrong_answers,

        ROUND(AVG(ar.percentage), 2)
            AS average_percentage,

        MAX(ar.percentage)
            AS highest_percentage,

        MAX(ar.completed_at)
            AS latest_assessment_date

    FROM assessment_attempts aa

    LEFT JOIN assessment_results ar
        ON aa.attempt_id = ar.attempt_id

    WHERE aa.student_id = ?
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $student_id);
$stmt->execute();

$result = $stmt->get_result();
$performance = $result->fetch_assoc();

$stmt->close();
$conn->close();

echo json_encode([
    "status" => true,
    "message" => "Student performance retrieved successfully",
    "student" => $student,
    "performance" => $performance
], JSON_PRETTY_PRINT);
?>
