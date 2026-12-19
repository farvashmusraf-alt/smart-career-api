<?php
mysqli_report(MYSQLI_REPORT_OFF);

$db = new mysqli("127.0.0.1", "root", "", "smart_career_phase1_rehearsal");
if ($db->connect_error) {
    die("Connection failed: " . $db->connect_error . PHP_EOL);
}

$db->set_charset("utf8mb4");
$db->query("SET SESSION group_concat_max_len = 67108864");

$sql = "
SELECT
    SHA2(
        CONCAT_WS(
            CHAR(31 USING utf8mb4),
            IFNULL(CAST(admin_id AS CHAR CHARACTER SET utf8mb4), '<NULL>'),
            IFNULL(CAST(username AS CHAR CHARACTER SET utf8mb4), '<NULL>'),
            IFNULL(CAST(password AS CHAR CHARACTER SET utf8mb4), '<NULL>'),
            IFNULL(CAST(created_at AS CHAR CHARACTER SET utf8mb4), '<NULL>')
        ),
        256
    ) AS row_hash,
    SHA2(
        GROUP_CONCAT(
            SHA2(
                CONCAT_WS(
                    CHAR(31 USING utf8mb4),
                    IFNULL(CAST(admin_id AS CHAR CHARACTER SET utf8mb4), '<NULL>'),
                    IFNULL(CAST(username AS CHAR CHARACTER SET utf8mb4), '<NULL>'),
                    IFNULL(CAST(password AS CHAR CHARACTER SET utf8mb4), '<NULL>'),
                    IFNULL(CAST(created_at AS CHAR CHARACTER SET utf8mb4), '<NULL>')
                ),
                256
            )
            ORDER BY admin_id SEPARATOR ''
        ),
        256
    ) AS calculated_fingerprint
FROM admins
";

$result = $db->query($sql);
if (!$result) {
    die("SQL error: " . $db->error . PHP_EOL);
}

print_r($result->fetch_assoc());

$db->close();
?>
