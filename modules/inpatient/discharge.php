<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['doctor','admin']);

$admission_id = (int)($_GET['admission_id'] ?? $_POST['admission_id'] ?? 0);

if (!$admission_id) {
    header('Location: ' . BASE_URL . '/modules/inpatient/wards.php');
    exit;
}

// Fetch admission details
$stmt = $pdo->prepare("
    SELECT a.*, p.first_name, p.last_name, p.id AS patient_id, b.bed_number, w.name AS ward_name
    FROM admissions a
    JOIN patients p ON a.patient_id = p.id
    JOIN beds b ON a.bed_id = b.id
    JOIN wards w ON b.ward_id = w.id
    WHERE a.id = ? AND a.status = 'admitted'
");
$stmt->execute([$admission_id]);
$admission = $stmt->fetch();

if (!$admission) {
    header('Location: ' . BASE_URL . '/modules/inpatient/wards.php?error=Admission+not+found+or+already+discharged');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $notes = trim($_POST['notes'] ?? '');

    try {
        $pdo->beginTransaction();

        // Mark discharged
        $pdo->prepare("UPDATE admissions SET status = 'discharged', discharge_date = NOW(), notes = CONCAT(IFNULL(notes,''), '\n\nDischarge Note: ', ?) WHERE id = ?")
            ->execute([$notes, $admission_id]);

        // Free the bed
        $pdo->prepare("UPDATE beds SET status = 'available' WHERE id = ?")
            ->execute([$admission['bed_id']]);

        log_activity($pdo, 'DISCHARGE_PATIENT', 'admissions', $admission_id, "Discharged patient ID {$admission['patient_id']} from bed ID {$admission['bed_id']}");

        $pdo->commit();
        header('Location: ' . BASE_URL . '/modules/patients/view.php?id=' . $admission['patient_id'] . '&success=Patient+discharged+successfully');
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Discharge failed: " . $e->getMessage();
    }
}

$page_title = 'Discharge Patient';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div class="page-header-left">
    <h1>Discharge Patient</h1>
    <p>Process discharge and release bed assignment.</p>
  </div>
</div>

<div class="glass-card-elevated" style="padding:var(--space-2xl); max-width:600px">
  <div class="alert alert-warning" style="margin-bottom:var(--space-xl)">
    You are about to discharge <strong><?= htmlspecialchars($admission['first_name'] . ' ' . $admission['last_name']) ?></strong> from <strong><?= htmlspecialchars($admission['ward_name']) ?> (Bed <?= $admission['bed_number'] ?>)</strong>.
  </div>

  <?php if ($error): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="admission_id" value="<?= $admission_id ?>">
    
    <div class="form-group">
      <label class="form-label">Discharge Notes / Instructions</label>
      <textarea name="notes" class="form-control" rows="4" placeholder="Follow-up instructions, condition upon discharge, etc." required></textarea>
    </div>

    <div style="display:flex; gap:10px; margin-top:20px">
      <a href="<?= BASE_URL ?>/modules/patients/view.php?id=<?= $admission['patient_id'] ?>" class="btn btn-ghost">Cancel</a>
      <button type="submit" class="btn btn-danger"><i class="fa-solid fa-person-walking-arrow-right"></i> Confirm Discharge</button>
    </div>
  </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
