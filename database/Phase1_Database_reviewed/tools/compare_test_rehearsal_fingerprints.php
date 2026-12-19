<?php
mysqli_report(MYSQLI_REPORT_OFF);

function getFingerprints($db) {
    $c = new mysqli('127.0.0.1', 'root', '', $db);
    if ($c->connect_error) die("$db CONNECTION FAILED: " . $c->connect_error . PHP_EOL);

    $r = $c->query("SELECT table_name, row_count, fingerprint, complete
                    FROM v_migration_fingerprints
                    ORDER BY table_name");

    if (!$r) die("$db VIEW QUERY FAILED: " . $c->error . PHP_EOL);

    $data = [];
    while ($row = $r->fetch_assoc()) {
        $data[$row['table_name']] = $row;
    }

    $c->close();
    return $data;
}

$a = getFingerprints('smart_career_db_test');
$b = getFingerprints('smart_career_phase1_rehearsal');

$tables = array_unique(array_merge(array_keys($a), array_keys($b)));
sort($tables);

echo "TABLE | TEST vs REHEARSAL" . PHP_EOL;

$allMatch = true;

foreach ($tables as $table) {
    if (!isset($a[$table]) || !isset($b[$table])) {
        echo "$table | MISSING IN ONE DATABASE" . PHP_EOL;
        $allMatch = false;
        continue;
    }

    $match = (
        $a[$table]['row_count'] === $b[$table]['row_count'] &&
        $a[$table]['fingerprint'] === $b[$table]['fingerprint'] &&
        $a[$table]['complete'] === $b[$table]['complete']
    );

    echo "$table | " . ($match ? "MATCH" : "DIFFERENT") . PHP_EOL;

    if (!$match) $allMatch = false;
}

echo PHP_EOL . ($allMatch ? "RESULT: ALL FINGERPRINTS MATCH" : "RESULT: DIFFERENCES FOUND") . PHP_EOL;
?>
