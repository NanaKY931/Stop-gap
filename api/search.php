<?php
session_start();
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode([]);
    exit;
}

$q = trim($_GET['q'] ?? '');
if (strlen($q) < 2) {
    echo json_encode([]);
    exit;
}

$results = [];
$term = "%$q%";

// 1. Search Patients
$stmt = $pdo->prepare("SELECT id, patient_id, first_name, last_name, date_of_birth FROM patients WHERE patient_id LIKE ? OR first_name LIKE ? OR last_name LIKE ? LIMIT 5");
$stmt->execute([$term, $term, $term]);
foreach ($stmt->fetchAll() as $row) {
    $results[] = [
        'type'  => 'Patient',
        'icon'  => 'fa-hospital-user',
        'title' => htmlspecialchars($row['first_name'] . ' ' . $row['last_name']),
        'desc'  => htmlspecialchars($row['patient_id']) . ' · ' . ($row['date_of_birth'] ? date_diff(date_create($row['date_of_birth']), date_create('today'))->y . ' yrs' : ''),
        'url'   => BASE_URL . '/modules/patients/view.php?id=' . $row['id']
    ];
}

// 2. Search Medical Records
$stmt = $pdo->prepare("
    SELECT mr.id, mr.record_ref, mr.title, mr.created_at, p.first_name, p.last_name 
    FROM medical_records mr 
    JOIN patients p ON mr.patient_id = p.id
    WHERE mr.record_ref LIKE ? OR mr.title LIKE ? OR mr.diagnosis LIKE ? 
    LIMIT 5
");
$stmt->execute([$term, $term, $term]);
foreach ($stmt->fetchAll() as $row) {
    $results[] = [
        'type'  => 'Record',
        'icon'  => 'fa-notes-medical',
        'title' => htmlspecialchars($row['title']),
        'desc'  => htmlspecialchars($row['record_ref'] . ' · ' . $row['first_name'] . ' ' . $row['last_name']),
        'url'   => BASE_URL . '/modules/records/list.php?ref=' . urlencode($row['record_ref'])
    ];
}

// 3. Search Invoices
$stmt = $pdo->prepare("
    SELECT i.id, i.invoice_ref, i.total_amount, i.status, p.first_name, p.last_name
    FROM invoices i
    JOIN patients p ON i.patient_id = p.id
    WHERE i.invoice_ref LIKE ?
    LIMIT 5
");
$stmt->execute([$term]);
foreach ($stmt->fetchAll() as $row) {
    $results[] = [
        'type'  => 'Invoice',
        'icon'  => 'fa-file-invoice-dollar',
        'title' => htmlspecialchars($row['invoice_ref']),
        'desc'  => 'GHS ' . number_format($row['total_amount'], 2) . ' · ' . ucfirst($row['status']) . ' · ' . htmlspecialchars($row['first_name'] . ' ' . $row['last_name']),
        'url'   => BASE_URL . '/modules/accounting/payments.php?invoice_id=' . $row['id']
    ];
}

echo json_encode($results);
