
<?php
header("Content-Type: application/json");
require_once "../../config/dbconnect.php";
require_once "auth.php";
$admin = requireAdminAuth($conn);
function respond($status, $message, $data = null) {
    echo json_encode([
        "status" => $status,
        "message" => $message,
        "question" => $data
    ]);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    respond(false, "POST method required");
}

$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    respond(false, "Invalid JSON input");
}

$question_id = filter_var($data["question_id"] ?? null, FILTER_VALIDATE_INT);
$assessment_id = filter_var($data["assessment_id"] ?? null, FILTER_VALIDATE_INT);
$skill_id = filter_var($data["skill_id"] ?? null, FILTER_VALIDATE_INT);

$question_text = trim($data["question_text"] ?? "");
$option_a = trim($data["option_a"] ?? "");
$option_b = trim($data["option_b"] ?? "");
$option_c = trim($data["option_c"] ?? "");
$option_d = trim($data["option_d"] ?? "");
$correct_answer = strtoupper(trim($data["correct_answer"] ?? ""));
$difficulty_level = trim($data["difficulty_level"] ?? "");
$explanation = trim($data["explanation"] ?? "");
$marks = filter_var($data["marks"] ?? null, FILTER_VALIDATE_INT);

if (!$question_id || !$assessment_id || !$skill_id) {
    respond(false, "Valid question_id, assessment_id and skill_id are required");
}

if (
    $question_text === "" ||
    $option_a === "" ||
    $option_b === "" ||
    $option_c === "" ||
    $option_d === ""
) {
    respond(false, "Question and all four options are required");
}

if (
    strlen($option_a) > 255 ||
    strlen($option_b) > 255 ||
    strlen($option_c) > 255 ||
    strlen($option_d) > 255
) {
    respond(false, "Each option must not exceed 255 characters");
}

if (!in_array($correct_answer, ["A", "B", "C", "D"], true)) {
    respond(false, "Correct answer must be A, B, C or D");
}

if (!in_array($difficulty_level, ["Easy", "Medium", "Hard"], true)) {
    respond(false, "Invalid difficulty level");
}

if (!$marks || $marks < 1) {
    respond(false, "Marks must be at least 1");
}

$conn->begin_transaction();

try {
    // Check whether question exists
    $stmt = $conn->prepare(
        "SELECT question_id, assessment_id
         FROM questions
         WHERE question_id = ?"
    );
    $stmt->bind_param("i", $question_id);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        throw new Exception("Question not found");
    }

    // Prevent moving questions already used in an attempt
    if ((int)$existing["assessment_id"] !== $assessment_id) {
        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS total
             FROM attempt_questions
             WHERE question_id = ?"
        );
        $stmt->bind_param("i", $question_id);
        $stmt->execute();
        $used = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ((int)$used["total"] > 0) {
            throw new Exception(
                "Cannot change assessment because this question is already assigned to an attempt"
            );
        }
    }

    // Check assessment and its role
    $stmt = $conn->prepare(
        "SELECT role_id FROM assessments WHERE assessment_id = ?"
    );
    $stmt->bind_param("i", $assessment_id);
    $stmt->execute();
    $assessment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$assessment) {
        throw new Exception("Assessment not found");
    }

    // Check skill and its role
    $stmt = $conn->prepare(
        "SELECT role_id FROM skills WHERE skill_id = ?"
    );
    $stmt->bind_param("i", $skill_id);
    $stmt->execute();
    $skill = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$skill) {
        throw new Exception("Skill not found");
    }

    if ((int)$assessment["role_id"] !== (int)$skill["role_id"]) {
        throw new Exception(
            "Selected skill does not belong to the assessment career role"
        );
    }

    // Prevent duplicate question text in the same assessment
    $stmt = $conn->prepare(
        "SELECT question_id
         FROM questions
         WHERE assessment_id = ?
         AND question_text = ?
         AND question_id != ?
         LIMIT 1"
    );
    $stmt->bind_param("isi", $assessment_id, $question_text, $question_id);
    $stmt->execute();
    $duplicate = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($duplicate) {
        throw new Exception("This question already exists in the assessment");
    }

    // Update question
    $stmt = $conn->prepare(
        "UPDATE questions
         SET assessment_id = ?,
             skill_id = ?,
             question_text = ?,
             option_a = ?,
             option_b = ?,
             option_c = ?,
             option_d = ?,
             correct_answer = ?,
             difficulty_level = ?,
             explanation = ?,
             marks = ?
         WHERE question_id = ?"
    );

    $stmt->bind_param(
        "iissssssssii",
        $assessment_id,
        $skill_id,
        $question_text,
        $option_a,
        $option_b,
        $option_c,
        $option_d,
        $correct_answer,
        $difficulty_level,
        $explanation,
        $marks,
        $question_id
    );

    $stmt->execute();
    $stmt->close();

    // Fetch updated question
    $stmt = $conn->prepare(
        "SELECT
            q.question_id,
            q.assessment_id,
            a.assessment_name,
            q.skill_id,
            s.skill_name,
            q.question_text,
            q.option_a,
            q.option_b,
            q.option_c,
            q.option_d,
            q.correct_answer,
            q.difficulty_level,
            q.explanation,
            q.marks
         FROM questions q
         INNER JOIN assessments a
            ON q.assessment_id = a.assessment_id
         INNER JOIN skills s
            ON q.skill_id = s.skill_id
         WHERE q.question_id = ?"
    );

    $stmt->bind_param("i", $question_id);
    $stmt->execute();
    $updated = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $conn->commit();

    respond(true, "Question updated successfully", $updated);

} catch (Exception $e) {
    $conn->rollback();
    respond(false, $e->getMessage());
}
?>
