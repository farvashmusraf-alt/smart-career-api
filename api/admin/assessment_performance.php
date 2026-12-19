
<?php
header("Content-Type: application/json");
require_once "../../config/dbconnect.php";
require_once "auth.php";
$admin = requireAdminAuth($conn);
function respond($status, $message, $data = null) {
    echo json_encode([
        "status" => $status,
        "message" => $message,
        "assessment_performance" => $data
    ]);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    respond(false, "GET method required");
}

try {

    $sql = "
        SELECT
            a.assessment_id,
            a.assessment_name,
            cr.role_name,

            COUNT(DISTINCT aa.attempt_id) AS total_attempts,

            COUNT(DISTINCT CASE
                WHEN aa.status = 'completed'
                THEN aa.attempt_id
            END) AS completed_attempts,

            COUNT(DISTINCT CASE
                WHEN aa.status = 'in_progress'
                THEN aa.attempt_id
            END) AS in_progress_attempts,

            COUNT(DISTINCT CASE
                WHEN aa.status = 'timed_out'
                THEN aa.attempt_id
            END) AS timed_out_attempts,

            COUNT(DISTINCT ar.result_id) AS total_results,

            ROUND(AVG(ar.total_score), 2) AS average_score,

            ROUND(AVG(ar.percentage), 2) AS average_percentage,

            ROUND(MAX(ar.percentage), 2) AS highest_percentage

        FROM assessments a

        INNER JOIN career_roles cr
            ON a.role_id = cr.role_id

        LEFT JOIN assessment_attempts aa
            ON a.assessment_id = aa.assessment_id

        LEFT JOIN assessment_results ar
            ON aa.attempt_id = ar.attempt_id

        GROUP BY
            a.assessment_id,
            a.assessment_name,
            cr.role_name

        ORDER BY a.assessment_id ASC
    ";

    $result = $conn->query($sql);

    if (!$result) {
        throw new Exception("Unable to fetch assessment performance");
    }

    $performance = [];

    while ($row = $result->fetch_assoc()) {

        $performance[] = [
            "assessment_id" => (int)$row["assessment_id"],
            "assessment_name" => $row["assessment_name"],
            "career_role" => $row["role_name"],
            "total_attempts" => (int)$row["total_attempts"],
            "completed_attempts" => (int)$row["completed_attempts"],
            "in_progress_attempts" => (int)$row["in_progress_attempts"],
            "timed_out_attempts" => (int)$row["timed_out_attempts"],
            "total_results" => (int)$row["total_results"],
            "average_score" => $row["average_score"] !== null
                ? (float)$row["average_score"] : null,
            "average_percentage" => $row["average_percentage"] !== null
                ? (float)$row["average_percentage"] : null,
            "highest_percentage" => $row["highest_percentage"] !== null
                ? (float)$row["highest_percentage"] : null
        ];
    }

    respond(
        true,
        "Assessment performance retrieved successfully",
        $performance
    );

} catch (Exception $e) {

    respond(false, "Unable to retrieve assessment performance");

}
?>
