<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['doctor','pharmacist','nurse','admin']);

$id = (int)($_GET['id'] ?? 0);
if (!$id) { die("Invalid ID."); }

// Fetch prescription + patient + doctor
$stmt = $pdo->prepare("
    SELECT pr.*, 
           p.first_name AS pt_first, p.last_name AS pt_last, p.patient_id AS pid, p.date_of_birth, p.gender,
           u.first_name AS doc_first, u.last_name AS doc_last, u.email AS doc_email
    FROM prescriptions pr
    JOIN patients p ON pr.patient_id = p.id
    LEFT JOIN users u ON pr.prescribed_by = u.id
    WHERE pr.id = ?
");
$stmt->execute([$id]);
$rx = $stmt->fetch();
if (!$rx) { die("Prescription not found."); }

// Fetch items
$items_stmt = $pdo->prepare("SELECT * FROM prescription_items WHERE prescription_id = ?");
$items_stmt->execute([$id]);
$items = $items_stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Prescription <?= htmlspecialchars($rx['prescription_ref']) ?></title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css?v=<?= time() ?>">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <style>
    body { background: #fff; color: #000; padding: 40px; margin: 0; font-family: var(--font-base); }
    .print-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 40px; border-bottom: 2px solid #000; padding-bottom: 20px; }
    .hospital-info h1 { margin: 0; font-size: 24px; color: var(--clr-primary); }
    .hospital-info p { margin: 4px 0 0; color: #555; }
    .rx-meta { text-align: right; }
    .rx-meta h2 { margin: 0; font-size: 20px; }
    .rx-meta p { margin: 4px 0 0; color: #555; }
    .pt-info { margin-bottom: 40px; display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
    .pt-info-col { border: 1px solid #ccc; padding: 15px; border-radius: 8px; }
    .pt-info-col h3 { margin-top: 0; font-size: 14px; text-transform: uppercase; color: #555; margin-bottom: 10px; border-bottom: 1px solid #eee; padding-bottom: 5px; }
    .pt-data { display: grid; grid-template-columns: 100px 1fr; margin-bottom: 5px; }
    .pt-data strong { color: #333; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 40px; }
    th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; font-size: 14px; }
    th { background: #f9f9f9; font-weight: 700; color: #333; }
    .notes-box { padding: 15px; background: #f9f9f9; border-left: 4px solid var(--clr-primary); margin-bottom: 40px; }
    .signatures { display: flex; justify-content: space-between; margin-top: 60px; }
    .sig-line { border-top: 1px solid #000; width: 250px; padding-top: 10px; text-align: center; }
    @media print {
      body { padding: 0; }
      @page { margin: 2cm; }
    }
  </style>
</head>
<body onload="window.print()">

<div class="print-header">
  <div class="hospital-info">
    <h1>Stop-gap Healthcare</h1>
    <p>123 Medical Boulevard, Accra</p>
    <p>Phone: +233 55 123 4567 | Email: info@stopgap.health</p>
  </div>
  <div class="rx-meta">
    <h2>PRESCRIPTION</h2>
    <p><strong>Ref:</strong> <?= htmlspecialchars($rx['prescription_ref']) ?></p>
    <p><strong>Date:</strong> <?= date('M d, Y', strtotime($rx['created_at'])) ?></p>
  </div>
</div>

<div class="pt-info">
  <div class="pt-info-col">
    <h3>Patient Details</h3>
    <div class="pt-data"><strong>Name:</strong> <span><?= htmlspecialchars($rx['pt_first'] . ' ' . $rx['pt_last']) ?></span></div>
    <div class="pt-data"><strong>Patient ID:</strong> <span><?= htmlspecialchars($rx['pid']) ?></span></div>
    <div class="pt-data"><strong>DOB:</strong> <span><?= date('M d, Y', strtotime($rx['date_of_birth'])) ?></span></div>
    <div class="pt-data"><strong>Gender:</strong> <span><?= ucfirst($rx['gender']) ?></span></div>
  </div>
  <div class="pt-info-col">
    <h3>Prescriber Details</h3>
    <div class="pt-data"><strong>Doctor:</strong> <span>Dr. <?= htmlspecialchars($rx['doc_first'] . ' ' . $rx['doc_last']) ?></span></div>
    <div class="pt-data"><strong>Email:</strong> <span><?= htmlspecialchars($rx['doc_email']) ?></span></div>
    <div class="pt-data"><strong>Status:</strong> <span><?= ucfirst($rx['status']) ?></span></div>
  </div>
</div>

<table>
  <thead>
    <tr>
      <th>Medication</th>
      <th>Dosage</th>
      <th>Frequency</th>
      <th>Duration</th>
      <th>Qty</th>
      <th>Instructions</th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ($items as $item): ?>
    <tr>
      <td><strong><?= htmlspecialchars($item['name']) ?></strong><br><small style="color:#666"><?= htmlspecialchars($item['generic_name']) ?></small></td>
      <td><?= htmlspecialchars($item['dosage']) ?></td>
      <td><?= htmlspecialchars($item['frequency']) ?></td>
      <td><?= htmlspecialchars($item['duration']) ?></td>
      <td><?= htmlspecialchars($item['quantity']) ?> <?= htmlspecialchars($item['unit']) ?></td>
      <td><?= htmlspecialchars($item['instructions']) ?></td>
    </tr>
    <?php endforeach; ?>
  </tbody>
</table>

<?php if ($rx['notes']): ?>
<div class="notes-box">
  <strong>Notes/Instructions:</strong><br>
  <?= nl2br(htmlspecialchars($rx['notes'])) ?>
</div>
<?php endif; ?>

<div class="signatures">
  <div class="sig-line">
    <strong>Doctor's Signature</strong><br>
    Dr. <?= htmlspecialchars($rx['doc_first'] . ' ' . $rx['doc_last']) ?>
  </div>
  <div class="sig-line">
    <strong>Pharmacist's Signature</strong><br>
    <br>
  </div>
</div>

</body>
</html>
