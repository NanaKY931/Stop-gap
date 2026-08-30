<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['doctor','admin']);

$rx_id = (int)($_GET['id'] ?? 0);
if (!$rx_id) { header('Location: ' . BASE_URL . '/modules/prescriptions/list.php'); exit(); }

// Load prescription (must belong to this doctor and be in draft)
$stmt = $pdo->prepare("
    SELECT pr.*, p.first_name AS pt_first, p.last_name AS pt_last, p.patient_id AS pid, p.department_id
    FROM prescriptions pr
    JOIN patients p ON pr.patient_id = p.id
    WHERE pr.id = ? AND pr.prescribed_by = ? AND pr.status = 'draft'
");
$stmt->execute([$rx_id, $_SESSION['user_id']]);
$rx = $stmt->fetch();

if (!$rx) { header('Location: ' . BASE_URL . '/modules/prescriptions/list.php?error=Not+found+or+already+forwarded'); exit(); }

// Get pharmacists — prefer same department, show all
$pharmacists = $pdo->query("SELECT id, first_name, last_name, department_id FROM users WHERE role = 'pharmacist' AND status = 'active' ORDER BY first_name")->fetchAll();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $pharm_id = (int)($_POST['pharmacist_id'] ?? 0);
    if (!$pharm_id) { $error = 'Please select a pharmacist.'; }
    else {
        try {
            $pdo->beginTransaction();

            // Forward prescription
            $pdo->prepare("UPDATE prescriptions SET forwarded_to=?, forwarded_at=NOW(), status='forwarded', updated_at=NOW() WHERE id=?")
                ->execute([$pharm_id, $rx_id]);

            // Create notification
            $msg = "New prescription " . $rx['prescription_ref'] . " from Dr. " . $_SESSION['first_name'] . " " . $_SESSION['last_name'] . " for patient " . $rx['pt_first'] . " " . $rx['pt_last'] . " (" . $rx['pid'] . ") is ready for dispensing.";
            $pdo->prepare("INSERT INTO prescription_notifications (prescription_id, notified_user_id, message) VALUES (?,?,?)")
                ->execute([$rx_id, $pharm_id, $msg]);

            $pdo->commit();
            log_activity($pdo, 'FORWARD_PRESCRIPTION', 'prescription', $rx_id, "Forwarded to pharmacist ID $pharm_id");
            header('Location: ' . BASE_URL . '/modules/prescriptions/list.php?success=' . urlencode('Prescription forwarded to pharmacist.'));
            exit();
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Failed to forward. ' . $e->getMessage();
        }
    }
}

$items = $pdo->prepare("SELECT * FROM prescription_items WHERE prescription_id = ?");
$items->execute([$rx_id]);
$items = $items->fetchAll();

$page_title = 'Forward Prescription';
$active_nav = 'prescriptions';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div class="page-header-left">
    <nav class="breadcrumb">
      <a href="<?= BASE_URL ?>/modules/prescriptions/list.php">Prescriptions</a>
      <span class="sep">›</span>
      <span class="current">Forward to Pharmacist</span>
    </nav>
    <h1>Forward Prescription</h1>
    <p>Select which pharmacist should receive and dispense this prescription</p>
  </div>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:1fr 380px;gap:var(--space-xl)">

  <!-- Left: Prescription Summary -->
  <div class="glass-card" style="padding:var(--space-xl)">
    <h3 style="font-size:14px;text-transform:uppercase;letter-spacing:1px;color:var(--txt-muted);margin-bottom:var(--space-lg)">Prescription Summary</h3>

    <div style="display:flex;align-items:center;gap:var(--space-md);margin-bottom:var(--space-xl)">
      <div style="background:var(--clr-primary-dim);border-radius:var(--radius-md);padding:var(--space-md);color:var(--clr-primary);font-size:22px"><i class="fa-solid fa-prescription-bottle-medical"></i></div>
      <div>
        <div class="font-mono" style="font-size:14px;font-weight:700"><?= htmlspecialchars($rx['prescription_ref']) ?></div>
        <div style="font-size:13px;color:var(--txt-muted)">Patient: <?= htmlspecialchars($rx['pt_first'] . ' ' . $rx['pt_last']) ?> · <span class="patient-id-pill"><?= $rx['pid'] ?></span></div>
      </div>
    </div>

    <div class="table-wrapper" style="border-radius:var(--radius-md)">
      <table class="data-table">
        <thead>
          <tr><th>#</th><th>Medication</th><th>Dosage</th><th>Frequency</th><th>Qty</th></tr>
        </thead>
        <tbody>
          <?php foreach ($items as $i => $item): ?>
          <tr>
            <td style="color:var(--txt-muted)"><?= $i+1 ?></td>
            <td>
              <strong><?= htmlspecialchars($item['medication_name']) ?></strong>
              <?php if ($item['generic_name']): ?>
              <div class="cell-muted"><?= htmlspecialchars($item['generic_name']) ?></div>
              <?php endif; ?>
            </td>
            <td><?= htmlspecialchars($item['dosage']) ?></td>
            <td><?= htmlspecialchars($item['frequency']) ?><br><small class="text-muted"><?= htmlspecialchars($item['duration']) ?></small></td>
            <td><?= $item['quantity'] ?> <?= htmlspecialchars($item['unit']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($rx['notes']): ?>
    <div style="margin-top:var(--space-lg);padding:var(--space-md);background:var(--clr-info-dim);border:1px solid rgba(56,189,248,0.2);border-radius:var(--radius-md);font-size:13px;color:var(--clr-info)">
      <i class="fa-solid fa-circle-info"></i> <?= htmlspecialchars($rx['notes']) ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- Right: Select Pharmacist -->
  <div>
    <form method="POST">
<input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
>
      <div class="glass-card-elevated" style="padding:var(--space-xl)">
        <h3 style="font-size:15px;font-weight:700;margin-bottom:var(--space-lg)"><i class="fa-solid fa-pills" style="color:var(--clr-primary)"></i> Select Pharmacist</h3>

        <?php if (empty($pharmacists)): ?>
        <div class="alert alert-warning"><i class="fa-solid fa-triangle-exclamation"></i> No active pharmacists registered in the system.</div>
        <?php else: ?>

        <div id="pharm-list" style="display:flex;flex-direction:column;gap:var(--space-sm);margin-bottom:var(--space-xl)">
          <?php foreach ($pharmacists as $ph): ?>
          <label style="display:flex;align-items:center;gap:var(--space-md);padding:var(--space-md);background:var(--clr-surface);border:2px solid var(--clr-border);border-radius:var(--radius-md);cursor:pointer;transition:all var(--transition-fast)" class="pharm-opt">
            <input type="radio" name="pharmacist_id" value="<?= $ph['id'] ?>" style="accent-color:var(--clr-primary)">
            <div style="width:36px;height:36px;background:linear-gradient(135deg,var(--clr-primary),var(--clr-secondary));border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;color:var(--txt-inverse);font-size:13px;flex-shrink:0">
              <?= strtoupper(substr($ph['first_name'],0,1).substr($ph['last_name'],0,1)) ?>
            </div>
            <div>
              <div style="font-weight:600"><?= htmlspecialchars($ph['first_name'] . ' ' . $ph['last_name']) ?></div>
              <div style="font-size:12px;color:var(--txt-muted)">Pharmacist</div>
            </div>
          </label>
          <?php endforeach; ?>
        </div>

        <div class="form-group">
          <label class="form-label">Additional Note (optional)</label>
          <textarea name="notes" class="form-control" rows="3" placeholder="Any special instructions for the pharmacist…"></textarea>
        </div>

        <button type="submit" class="btn btn-primary w-full" style="justify-content:center">
          <i class="fa-solid fa-paper-plane"></i> Forward Prescription
        </button>

        <?php endif; ?>
      </div>
    </form>

    <a href="<?= BASE_URL ?>/modules/prescriptions/create.php?id=<?= $rx_id ?>" class="btn btn-ghost w-full" style="justify-content:center;margin-top:var(--space-md)">
      <i class="fa-solid fa-pen"></i> Edit Prescription First
    </a>
  </div>

</div>

<style>
.pharm-opt:has(input:checked) {
  border-color: var(--clr-primary);
  background: var(--clr-primary-dim);
}
</style>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
