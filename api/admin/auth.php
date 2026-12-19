
<?php

function requireAdminAuth($conn) {

    // Read Authorization header
    $authorization = '';

    if (function_exists('getallheaders')) {
        $headers = getallheaders();

        $authorization = $headers['Authorization']
            ?? $headers['authorization']
            ?? '';
    }

    if (empty($authorization)) {
        $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    }

    // Check Bearer token format
    if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim($authorization), $matches)) {

        http_response_code(401);

        echo json_encode([
            "status" => false,
            "message" => "Authentication token is required"
        ]);

        exit;
    }

    // Hash received token
    $token = $matches[1];
    $token_hash = hash("sha256", $token);

    // Verify token in database
    $sql = "
        SELECT
            at.token_id,
            at.admin_id,
            at.expires_at,
            ad.username
        FROM admin_tokens at
        INNER JOIN admins ad
            ON at.admin_id = ad.admin_id
        WHERE at.token_hash = ?
          AND at.revoked_at IS NULL
          AND at.expires_at > NOW()
        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {

        http_response_code(500);

        echo json_encode([
            "status" => false,
            "message" => "Authentication verification failed"
        ]);

        exit;
    }

    $stmt->bind_param("s", $token_hash);

    if (!$stmt->execute()) {

        $stmt->close();

        http_response_code(500);

        echo json_encode([
            "status" => false,
            "message" => "Authentication verification failed"
        ]);

        exit;
    }

    $stmt->bind_result(
        $token_id,
        $admin_id,
        $expires_at,
        $username
    );

    if (!$stmt->fetch()) {

        $stmt->close();

        http_response_code(401);

        echo json_encode([
            "status" => false,
            "message" => "Invalid, expired or revoked token"
        ]);

        exit;
    }

    $stmt->close();

    return [
        "admin_id" => (int)$admin_id,
        "username" => $username,
        "token_id" => (int)$token_id,
        "expires_at" => $expires_at
    ];
}

?>
