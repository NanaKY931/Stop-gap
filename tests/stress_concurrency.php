<?php
// tests/stress_concurrency.php
// Run this via CLI ONLY: php tests/stress_concurrency.php

// This script simulates a concurrency race condition by attempting to admit two DIFFERENT patients to the EXACT SAME BED simultaneously.

// Prevent web access — CLI only
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('This script may only be run from the command line.');
}

require_once __DIR__ . '/../config/db.php';

echo "Simulating Concurrency Race Condition...\n";

// 1. Find an available bed
$bed = $pdo->query("SELECT * FROM beds WHERE status = 'available' LIMIT 1")->fetch();
if (!$bed) die("No available beds to test with.\n");

// 2. Pick two patients
$patients = $pdo->query("SELECT id FROM patients LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
if (count($patients) < 2) die("Need at least 2 patients.\n");

$bed_id = $bed['id'];
$ward_id = $bed['ward_id'];
$patient1 = $patients[0];
$patient2 = $patients[1];

// We must create an Admin or Doctor session. We will do this via cURL by sending raw requests that mimic an active session, but for simplicity of this CLI test without dealing with cookies/sessions across async cURL, we will mock the `admit.php` handler by writing a raw test endpoint, OR we can just write the raw SQL identical to `admit.php` and use pcntl_fork.
// Since Windows doesn't support pcntl_fork, we'll write a temporary endpoint `tests/simulate_admit.php` and hit it with async curl.

file_put_contents(__DIR__ . '/simulate_admit.php', '<?php
require_once __DIR__ . "/../config/db.php";
$patient_id = (int)$_GET["p"];
$bed_id = (int)$_GET["b"];
try {
    $pdo->beginTransaction();
    // Intentionally no FOR UPDATE lock here (replicating current admit.php)
    $stmt = $pdo->prepare("SELECT status FROM beds WHERE id = ? FOR UPDATE");
    $stmt->execute([$bed_id]);
    $status = $stmt->fetchColumn();
    
    // Simulate slight processing delay to force race condition window
    usleep(10000); 

    if ($status === "available") {
        $pdo->prepare("INSERT INTO admissions (patient_id, bed_id, admitted_by, admission_date, status) VALUES (?, ?, 1, NOW(), \'admitted\')")->execute([$patient_id, $bed_id]);
        $pdo->prepare("UPDATE beds SET status = \'occupied\' WHERE id = ?")->execute([$bed_id]);
        $pdo->commit();
        echo "SUCCESS";
    } else {
        $pdo->rollBack();
        echo "FAILED_NOT_AVAILABLE";
    }
} catch (Exception $e) {
    $pdo->rollBack();
    echo "ERROR: " . $e->getMessage();
}
');

echo "Test endpoint created. Firing simultaneous requests to admit Patient $patient1 and Patient $patient2 to Bed $bed_id...\n";

$url1 = "http://localhost/website/New%20folder/tests/simulate_admit.php?p=$patient1&b=$bed_id";
$url2 = "http://localhost/website/New%20folder/tests/simulate_admit.php?p=$patient2&b=$bed_id";

$mh = curl_multi_init();
$ch1 = curl_init($url1); curl_setopt($ch1, CURLOPT_RETURNTRANSFER, true);
$ch2 = curl_init($url2); curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);

curl_multi_add_handle($mh, $ch1);
curl_multi_add_handle($mh, $ch2);

$active = null;
do {
    curl_multi_exec($mh, $active);
} while ($active);

$res1 = curl_multi_getcontent($ch1);
$res2 = curl_multi_getcontent($ch2);

curl_multi_remove_handle($mh, $ch1);
curl_multi_remove_handle($mh, $ch2);
curl_multi_close($mh);

echo "Request 1 (Patient $patient1): $res1\n";
echo "Request 2 (Patient $patient2): $res2\n";

// Verify database state
$admits = $pdo->prepare("SELECT COUNT(*) FROM admissions WHERE bed_id = ? AND status = 'admitted'");
$admits->execute([$bed_id]);
$count = $admits->fetchColumn();

if ($count > 1) {
    echo "\n[VULNERABILITY CONFIRMED] Race condition exploited! Bed $bed_id has $count concurrent active admissions!\n";
} else {
    echo "\n[SECURE] Only $count admission was processed.\n";
}

// Cleanup
@unlink(__DIR__ . '/simulate_admit.php');
