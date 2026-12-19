<?php

function requireStudentAuth(mysqli $conn): array
{
    // Get Authorization header
    $headers = function_exists("getallheaders")
        ? getallheaders()
        : [];

    $authHeader =
        $headers["Authorization"]
        ?? $headers["authorization"]
        ?? $_SERVER["HTTP_AUTHORIZATION"]
        ?? $_SERVER["REDIRECT_HTTP_AUTHORIZATION"]
        ?? "";

    // Check Bearer token format
    if (!preg_match('/^Bearer\s+([a-fA-F0-9]{64})$/', trim($authHeader), $matches)) {
        http_response_code(401);

        echo json_encode([
            "status" => false,
            "message" => "Authentication token required"
        ]);

        exit;
    }

    // Hash received token
    $tokenHash = hash("sha256", $matches[1]);

    // Verify token and student account
    $stmt = $conn->prepare(
        "SELECT
            s.student_id,
            s.student_name,
            s.email,
            t.token_id
         FROM student_tokens t
         INNER JOIN students s
            ON s.student_id = t.student_id
         WHERE t.token_hash = ?
           AND t.expires_at > NOW()
           AND t.revoked_at IS NULL
           AND s.account_status = 'active'
         LIMIT 1"
    );

    if (!$stmt) {
        http_response_code(500);

        echo json_encode([
            "status" => false,
            "message" => "Authentication service error"
        ]);

        exit;
    }

    $stmt->bind_param("s", $tokenHash);
    $stmt->execute();

    $result = $stmt->get_result();
    $student = $result->fetch_assoc();

    $stmt->close();

    if (!$student) {
        http_response_code(401);

        echo json_encode([
            "status" => false,
            "message" => "Invalid or expired authentication token"
        ]);

        exit;
    }

    return $student;
}
