<?php
mysqli_report(MYSQLI_REPORT_OFF);
$db = new mysqli("127.0.0.1", "root", "", "smart_career_phase1_rehearsal");
if ($db->connect_error) die("DB ERROR: " . $db->connect_error . PHP_EOL);

$db->query("SET SESSION group_concat_max_len = 67108864");

$sql = "
SELECT
  SHA2(CONCAT_WS(CHAR(31 USING utf8mb4),
    IFNULL(CAST(admin_id AS CHAR), '<NULL>'),
    IFNULL(CAST(username AS CHAR), '<NULL>'),
    IFNULL(CAST(password AS CHAR), '<NULL>'),
    IFNULL(CAST(created_at AS CHAR), '<NULL>')
  ), 256) AS implicit_row_hash,

  SHA2(CONCAT_WS(CHAR(31 USING utf8mb4),
    IFNULL(CAST(admin_id AS CHAR CHARACTER SET utf8mb4), '<NULL>'),
    IFNULL(CAST(username AS CHAR CHARACTER SET utf8mb4), '<NULL>'),
    IFNULL(CAST(password AS CHAR CHARACTER SET utf8mb4), '<NULL>'),
    IFNULL(CAST(created_at AS CHAR CHARACTER SET utf8mb4), '<NULL>')
  ), 256) AS explicit_row_hash
FROM admins
";

$result = $db->query($sql);
if (!$result) die("QUERY ERROR: " . $db->error . PHP_EOL);

echo json_encode($result->fetch_assoc(), JSON_PRETTY_PRINT) . PHP_EOL;
$db->close();
?>
