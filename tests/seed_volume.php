<?php
// tests/seed_volume.php
// Run this via CLI ONLY: php tests/seed_volume.php

// Prevent web access — CLI only
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    die('This script may only be run from the command line.');
}

require_once __DIR__ . '/../config/db.php';

echo "Seeding 1,000 patients to test database volume and pagination...\n";

$first_names = ['James', 'Mary', 'John', 'Patricia', 'Robert', 'Jennifer', 'Michael', 'Linda', 'William', 'Elizabeth', 'David', 'Barbara', 'Richard', 'Susan', 'Joseph', 'Jessica', 'Thomas', 'Sarah', 'Charles', 'Karen'];
$last_names = ['Smith', 'Johnson', 'Williams', 'Brown', 'Jones', 'Garcia', 'Miller', 'Davis', 'Rodriguez', 'Martinez', 'Hernandez', 'Lopez', 'Gonzalez', 'Wilson', 'Anderson', 'Thomas', 'Taylor', 'Moore', 'Jackson', 'Martin'];
$blood_types = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
$genders = ['male', 'female', 'other'];

$depts = $pdo->query("SELECT id, code FROM departments")->fetchAll(PDO::FETCH_KEY_PAIR);
$conds = $pdo->query("SELECT id, code FROM conditions_catalog")->fetchAll(PDO::FETCH_KEY_PAIR);

if (empty($depts) || empty($conds)) {
    die("Error: No departments or conditions found in the database. Please seed them first.\n");
}

$dept_ids = array_keys($depts);
$cond_ids = array_keys($conds);

// We need the admin user ID to set 'registered_by'
$admin_id = $pdo->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn();
if (!$admin_id) $admin_id = 1;

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO patients (patient_id, first_name, last_name, date_of_birth, gender, phone, email, blood_type, department_id, primary_condition_id, registered_by, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $start_time = microtime(true);

    for ($i = 0; $i < 1000; $i++) {
        $first = $first_names[array_rand($first_names)];
        $last = $last_names[array_rand($last_names)];
        
        // Random date between 1950 and 2010
        $timestamp = mt_rand(strtotime('1950-01-01'), strtotime('2010-12-31'));
        $dob = date('Y-m-d', $timestamp);
        
        $gender = $genders[array_rand($genders)];
        $phone = '555-' . str_pad(mt_rand(0, 9999999), 7, '0', STR_PAD_LEFT);
        $email = strtolower($first . '.' . $last . $i . '@example.com');
        $bt = $blood_types[array_rand($blood_types)];
        
        $dept_id = $dept_ids[array_rand($dept_ids)];
        $cond_id = $cond_ids[array_rand($cond_ids)];

        // Patient ID format: DEPT-COND-###
        $pt_id = $depts[$dept_id] . '-' . $conds[$cond_id] . '-' . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);

        // Random created_at within the last year
        $created_at = date('Y-m-d H:i:s', time() - mt_rand(0, 31536000));

        $stmt->execute([$pt_id, $first, $last, $dob, $gender, $phone, $email, $bt, $dept_id, $cond_id, $admin_id, $created_at]);
        
        if ($i > 0 && $i % 100 == 0) {
            echo "Inserted $i patients...\n";
        }
    }

    $pdo->commit();
    $end_time = microtime(true);
    $duration = round($end_time - $start_time, 2);

    echo "Successfully seeded 1,000 patients in $duration seconds!\n";

} catch (Exception $e) {
    $pdo->rollBack();
    echo "Failed to seed database: " . $e->getMessage() . "\n";
}
