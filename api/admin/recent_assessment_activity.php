
<?php
header("Content-Type: application/json");
require_once "../../config/dbconnect.php";
require_once "auth.php";
$admin = requireAdminAuth($conn);
function respond($status, $message, $data = null) {
    echo json_encode([
        "status" => $status,
        "message" => $message,
        "recent_activity" => $data
    ]);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    respond(false, "GET method required");
}

$limit = isset($_GET["limit"])
    ? filter_var($_GET["limit"], FILTER_VALIDATE_INT)
    : 10;

if ($limit === false || $limit === null || $limit < 1 || $limit > 100) {
    respond(false, "Limit must be between 1 and 100");
}

try {

    $sql = "
        SELECT
            aa.attempt_id,
            aa.student_id,
            s.student_name,
            aa.assessment_id,
            a.assessment_name,
            cr.role_name,
            aa.status,
            aa.started_at,
            aa.submitted_at,
            ar.result_id,
            ar.total_questions,
            ar.correct_answers,
            ar.wrong_answers,
            ar.total_score,
            ar.percentage,
            ar.time_taken,
            ar.completed_at

        FROM assessment_attempts aa

        INNER JOIN students s
            ON aa.student_id = s.student_id

        INNER JOIN assessments a
            ON aa.assessment_id = a.assessment_id

        INNER JOIN career_roles cr
            ON a.role_id = cr.role_id

        LEFT JOIN assessment_results ar
            ON aa.attempt_id = ar.attempt_id

        ORDER BY aa.started_at DESC, aa.attempt_id DESC

        LIMIT ?
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $limit);
    $stmt->execute();

    $result = $stmt->get_result();

    $activities = [];

    while ($row = $result->fetch_assoc()) {

        $activities[] = [
            "attempt_id" => (int)$row["attempt_id"],
            "student_id" => (int)$row["student_id"],
            "student_name" => $row["student_name"],
            "assessment_id" => (int)$row["assessment_id"],
            "assessment_name" => $row["assessment_name"],
            "career_role" => $row["role_name"],
            "status" => $row["status"],
            "started_at" => $row["started_at"],
            "submitted_at" => $row["submitted_at"],

            "result" => $row["result_id"] === null ? null : [
                "result_id" => (int)$row["result_id"],
                "total_questions" => (int)$row["total_questions"],
                "correct_answers" => (int)$row["correct_answers"],
                "wrong_answers" => (int)$row["wrong_answers"],
                "total_score" => (int)$row["total_score"],
                "percentage" => (float)$row["percentage"],
                "time_taken_seconds" => (int)$row["time_taken"],
                "completed_at" => $row["completed_at"]
            ]
        ];
    }

    $stmt->close();

    respond(
        true,
        "Recent assessment activity retrieved successfully",
        $activities
    );

} catch (Exception $e) {

    respond(false, "Unable to retrieve recent assessment activity");

}
?>
