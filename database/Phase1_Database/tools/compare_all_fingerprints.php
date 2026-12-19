<?php
mysqli_report(MYSQLI_REPORT_OFF);

$c = new mysqli('127.0.0.1', 'root', '', 'smart_career_phase1_rehearsal');
if ($c->connect_error) die("CONNECTION FAILED: " . $c->connect_error . PHP_EOL);

$sql = file_get_contents(__DIR__ . '/verify_restore_fingerprints.sql');
if ($sql === false || !$c->multi_query($sql)) {
    die("VERIFICATION SQL FAILED: " . $c->error . PHP_EOL);
}

$restore = [];
do {
    $r = $c->store_result();
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            if (isset($row['table_name'])) {
                $restore[$row['table_name']] = $row['fingerprint'];
            }
        }
        $r->free();
    }
} while ($c->more_results() && $c->next_result());

if ($c->errno) die("SQL RESULT ERROR: " . $c->error . PHP_EOL);

$q = "
SELECT b.table_name, b.row_count AS baseline_rows,
       b.fingerprint AS baseline_hash,
       v.row_count AS current_rows,
       v.fingerprint AS view_hash
FROM migration_baseline_v2 b
LEFT JOIN v_migration_fingerprints v ON v.table_name = b.table_name
ORDER BY b.table_name
";

$r = $c->query($q);
if (!$r) die("BASELINE QUERY FAILED: " . $c->error . PHP_EOL);

echo "TABLE | ROWS BASE/CURRENT | BASELINE vs VIEW | RESTORE vs VIEW" . PHP_EOL;
echo str_repeat("-", 105) . PHP_EOL;

while ($row = $r->fetch_assoc()) {
    $name = $row['table_name'];
    $baseMatch = ($row['baseline_hash'] === $row['view_hash']) ? 'MATCH' : 'DIFFERENT';
    $restoreHash = $restore[$name] ?? null;
    $restoreMatch = ($restoreHash !== null && $restoreHash === $row['view_hash'])
        ? 'MATCH'
        : (($restoreHash === null) ? 'MISSING' : 'DIFFERENT');

    printf(
        "%s | %s/%s | %s | %s\n",
        $name,
        $row['baseline_rows'],
        $row['current_rows'],
        $baseMatch,
        $restoreMatch
    );
}
$c->close();
?>
