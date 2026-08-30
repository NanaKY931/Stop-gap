<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['doctor','admin']);

$page_title = 'Write Prescription';
$active_nav = 'prescriptions';

// Pre-fill patient if passed
$patient_id = (int)($_GET['patient_id'] ?? 0);
$edit_id    = (int)($_GET['id'] ?? 0);

$patient = null;
$rx = null;
$rx_items = [];

if ($patient_id) {
    $stmt = $pdo->prepare("SELECT id, first_name, last_name, patient_id AS pid, allergies, gender, date_of_birth, blood_type FROM patients WHERE id = ?");
    $stmt->execute([$patient_id]);
    $patient = $stmt->fetch();

    $stmt2 = $pdo->prepare("SELECT vitals, created_at FROM medical_records WHERE patient_id = ? AND vitals IS NOT NULL AND vitals != '{}' ORDER BY created_at DESC LIMIT 1");
    $stmt2->execute([$patient_id]);
    $latest_vitals_rec = $stmt2->fetch();
    $latest_vitals = $latest_vitals_rec ? json_decode($latest_vitals_rec['vitals'], true) : null;
    $vitals_date = $latest_vitals_rec ? date('M d, Y', strtotime($latest_vitals_rec['created_at'])) : null;
}

if ($edit_id) {
    $stmt = $pdo->prepare("SELECT pr.*, p.first_name, p.last_name, p.patient_id AS pid FROM prescriptions pr JOIN patients p ON pr.patient_id = p.id WHERE pr.id = ? AND pr.prescribed_by = ? AND pr.status = 'draft'");
    $stmt->execute([$edit_id, $_SESSION['user_id']]);
    $rx = $stmt->fetch();
    if ($rx) {
        $patient_id = $rx['patient_id'];
        $stmt2 = $pdo->prepare("SELECT * FROM prescription_items WHERE prescription_id = ?");
        $stmt2->execute([$edit_id]);
        $rx_items = $stmt2->fetchAll();
    }
}

// Load all patients for dropdown
$patients = $pdo->query("SELECT id, patient_id, first_name, last_name FROM patients ORDER BY first_name, last_name")->fetchAll();

$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $pt_id    = (int)($_POST['patient_id'] ?? 0);
    $notes    = trim($_POST['notes'] ?? '');
    $valid_until = $_POST['valid_until'] ?: null;
    $medications = $_POST['medications'] ?? [];

    if (!$pt_id) { $error = 'Please select a patient.'; }
    elseif (empty($medications) || empty(array_filter(array_column($medications, 'name')))) {
        $error = 'Please add at least one medication.';
    } else {
        try {
            $pdo->beginTransaction();

            if ($edit_id && $rx) {
                // Update existing
                $pdo->prepare("UPDATE prescriptions SET notes=?, valid_until=?, updated_at=NOW() WHERE id=?")
                    ->execute([$notes, $valid_until, $edit_id]);
                $pdo->prepare("DELETE FROM prescription_items WHERE prescription_id=?")->execute([$edit_id]);
                $rx_id = $edit_id;
            } else {
                // Create new
                $ref = generate_ref('RX');
                $pdo->prepare("INSERT INTO prescriptions (prescription_ref, patient_id, prescribed_by, notes, valid_until) VALUES (?,?,?,?,?)")
                    ->execute([$ref, $pt_id, $_SESSION['user_id'], $notes, $valid_until]);
                $rx_id = $pdo->lastInsertId();
            }

            // Insert items
            $item_stmt = $pdo->prepare("INSERT INTO prescription_items (prescription_id, medication_name, generic_name, dosage, frequency, duration, quantity, unit, instructions) VALUES (?,?,?,?,?,?,?,?,?)");
            foreach ($medications as $med) {
                if (empty(trim($med['name'] ?? ''))) continue;
                $item_stmt->execute([
                    $rx_id,
                    trim($med['name']),
                    trim($med['generic'] ?? ''),
                    trim($med['dosage'] ?? ''),
                    trim($med['frequency'] ?? ''),
                    trim($med['duration'] ?? ''),
                    max(1, (int)($med['quantity'] ?? 1)),
                    trim($med['unit'] ?? 'tablets'),
                    trim($med['instructions'] ?? ''),
                ]);
            }

            $pdo->commit();
            log_activity($pdo, $edit_id ? 'UPDATE_PRESCRIPTION' : 'CREATE_PRESCRIPTION', 'prescription', $rx_id, "Prescription $ref for patient $pt_id");
            header("Location: " . BASE_URL . "/modules/prescriptions/list.php?success=" . urlencode('Prescription saved successfully.'));
            exit();
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Failed to save prescription. ' . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.rx-item-row {
  background: var(--clr-surface);
  border: 1px solid var(--clr-border);
  border-radius: var(--radius-md);
  padding: var(--space-lg);
  margin-bottom: var(--space-md);
  position: relative;
  transition: border-color var(--transition-fast);
}
.rx-item-row:hover { border-color: var(--clr-border-2); }
.rx-item-number {
  width: 24px; height: 24px;
  background: var(--clr-primary);
  color: var(--txt-inverse);
  border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-size: 11px; font-weight: 700;
  flex-shrink: 0;
}
.remove-item-btn {
  position: absolute;
  top: var(--space-md); right: var(--space-md);
  background: var(--clr-danger-dim);
  border: none;
  border-radius: var(--radius-sm);
  color: var(--clr-danger);
  padding: 4px 8px;
  font-size: 12px;
  cursor: pointer;
  transition: all var(--transition-fast);
}
.remove-item-btn:hover { background: var(--clr-danger); color: #fff; }
</style>

<!-- Page Header -->
<div class="page-header">
  <div class="page-header-left">
    <nav class="breadcrumb">
      <a href="<?= BASE_URL ?>/modules/prescriptions/list.php">Prescriptions</a>
      <span class="sep">›</span>
      <span class="current"><?= $edit_id ? 'Edit Prescription' : 'New Prescription' ?></span>
    </nav>
    <h1><?= $edit_id ? 'Edit Prescription' : 'Write Prescription' ?></h1>
    <p>Add medications and instructions. You can forward to a pharmacist when ready.</p>
  </div>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<form method="POST" id="rx-form">
  <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
<div class="glass-card-elevated" style="padding:var(--space-2xl)">

  <!-- Patient Selection -->
  <div class="form-group">
    <label class="form-label">Patient *</label>
    <?php if ($rx): ?>
      <div class="form-control" style="background:var(--clr-bg-3);cursor:default">
        <?= htmlspecialchars($rx['first_name'] . ' ' . $rx['last_name']) ?> — <span class="patient-id-pill"><?= $rx['pid'] ?></span>
      </div>
      <input type="hidden" name="patient_id" value="<?= $rx['patient_id'] ?>">
    <?php else: ?>
      <select name="patient_id" class="form-control" required id="patient-select">
        <option value="">Search and select patient…</option>
        <?php foreach ($patients as $pt): ?>
        <option value="<?= $pt['id'] ?>" <?= ($patient_id == $pt['id'] || ($_POST['patient_id']??0) == $pt['id']) ? 'selected' : '' ?>>
          <?= htmlspecialchars($pt['patient_id'] . ' — ' . $pt['first_name'] . ' ' . $pt['last_name']) ?>
        </option>
        <?php endforeach; ?>
      </select>
    <?php endif; ?>
  </div>

  <div class="form-row-2">
    <div class="form-group">
      <label class="form-label">Valid Until</label>
      <input type="date" name="valid_until" class="form-control" value="<?= htmlspecialchars($rx['valid_until'] ?? $_POST['valid_until'] ?? '') ?>" min="<?= date('Y-m-d') ?>">
      <span class="form-hint">Leave blank for no expiry</span>
    </div>
    <div class="form-group">
      <label class="form-label">Notes (for pharmacist)</label>
      <input type="text" name="notes" class="form-control" value="<?= htmlspecialchars($rx['notes'] ?? $_POST['notes'] ?? '') ?>" placeholder="Additional instructions or notes">
    </div>
  </div>

  <!-- Medications -->
  <div style="border-top:1px solid var(--clr-border);padding-top:var(--space-xl);margin-top:var(--space-md)">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:var(--space-lg)">
      <h3 style="font-size:15px;font-weight:700"><i class="fa-solid fa-pills" style="color:var(--clr-primary)"></i> Medications</h3>
      <button type="button" class="btn btn-secondary btn-sm" id="add-item-btn">
        <i class="fa-solid fa-plus"></i> Add Medication
      </button>
    </div>

    <div id="medications-container">
      <?php
      $prefill_items = !empty($rx_items) ? $rx_items : (
        !empty($_POST['medications']) ? array_values($_POST['medications']) :
        [['name'=>'','generic'=>'','dosage'=>'','frequency'=>'','duration'=>'','quantity'=>1,'unit'=>'tablets','instructions'=>'']]
      );
      foreach ($prefill_items as $i => $med):
      ?>
      <div class="rx-item-row" id="item-<?= $i ?>">
        <div style="display:flex;align-items:center;gap:var(--space-sm);margin-bottom:var(--space-md)">
          <div class="rx-item-number"><?= $i+1 ?></div>
          <span style="font-size:13px;font-weight:600;color:var(--txt-secondary)">Medication <?= $i+1 ?></span>
        </div>
        <?php if ($i > 0): ?><button type="button" class="remove-item-btn" onclick="removeItem('item-<?= $i ?>')"><i class="fa-solid fa-trash"></i></button><?php endif; ?>

        <div class="form-row-2">
          <div class="form-group" style="margin-bottom:var(--space-md)">
            <label class="form-label">Drug Name *</label>
            <input type="text" name="medications[<?= $i ?>][name]" class="form-control" value="<?= htmlspecialchars($med['medication_name'] ?? $med['name'] ?? '') ?>" placeholder="e.g., Amoxicillin 500mg" required>
          </div>
          <div class="form-group" style="margin-bottom:var(--space-md)">
            <label class="form-label">Generic Name</label>
            <input type="text" name="medications[<?= $i ?>][generic]" class="form-control" value="<?= htmlspecialchars($med['generic_name'] ?? $med['generic'] ?? '') ?>" placeholder="e.g., Amoxicillin">
          </div>
        </div>
        <div class="form-row-3">
          <div class="form-group" style="margin-bottom:var(--space-md)">
            <label class="form-label">Dosage</label>
            <input type="text" name="medications[<?= $i ?>][dosage]" class="form-control" value="<?= htmlspecialchars($med['dosage'] ?? '') ?>" placeholder="e.g., 500mg">
          </div>
          <div class="form-group" style="margin-bottom:var(--space-md)">
            <label class="form-label">Frequency</label>
            <input type="text" name="medications[<?= $i ?>][frequency]" class="form-control" value="<?= htmlspecialchars($med['frequency'] ?? '') ?>" placeholder="e.g., Twice daily">
          </div>
          <div class="form-group" style="margin-bottom:var(--space-md)">
            <label class="form-label">Duration</label>
            <input type="text" name="medications[<?= $i ?>][duration]" class="form-control" value="<?= htmlspecialchars($med['duration'] ?? '') ?>" placeholder="e.g., 7 days">
          </div>
        </div>
        <div class="form-row-2">
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label">Quantity &amp; Unit</label>
            <div style="display:flex;gap:var(--space-sm)">
              <input type="number" name="medications[<?= $i ?>][quantity]" class="form-control" value="<?= (int)($med['quantity'] ?? 1) ?>" min="1" style="width:80px">
              <select name="medications[<?= $i ?>][unit]" class="form-control">
                <?php foreach (['tablets','capsules','ml','mg','vials','sachets','tubes','drops','units'] as $u): ?>
                <option value="<?= $u ?>" <?= ($med['unit']??'tablets')===$u?'selected':'' ?>><?= ucfirst($u) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label">Special Instructions</label>
            <input type="text" name="medications[<?= $i ?>][instructions]" class="form-control" value="<?= htmlspecialchars($med['instructions'] ?? '') ?>" placeholder="e.g., Take with food. Avoid alcohol.">
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Actions -->
  <div style="display:flex;justify-content:flex-end;gap:var(--space-md);padding-top:var(--space-xl);border-top:1px solid var(--clr-border);margin-top:var(--space-xl)">
    <a href="<?= BASE_URL ?>/modules/prescriptions/list.php" class="btn btn-ghost">Cancel</a>
    <button type="submit" class="btn btn-secondary" name="action" value="draft">
      <i class="fa-solid fa-floppy-disk"></i> Save as Draft
    </button>
    <button type="submit" class="btn btn-primary" id="submit-btn">
      <i class="fa-solid fa-check"></i> Save Prescription
    </button>
  </div>

</div>
</form>

<?php if ($patient): ?>
<!-- PATIENT CONTEXT PANEL -->
<div class="context-overlay" id="context-overlay"></div>
<div class="context-panel" id="context-panel">
  <div class="context-header">
    <h3>Patient Context</h3>
    <button type="button" class="modal-close" onclick="closeContextPanel()"><i class="fa-solid fa-xmark"></i></button>
  </div>
  <div class="context-body">
    <div class="context-section">
      <h4><i class="fa-solid fa-user"></i> Demographics</h4>
      <div class="context-data-grid">
        <div class="context-data-item">
          <div class="context-data-label">Age</div>
          <div class="context-data-val"><?= $patient['date_of_birth'] ? date_diff(date_create($patient['date_of_birth']), date_create('today'))->y . ' yrs' : 'N/A' ?></div>
        </div>
        <div class="context-data-item">
          <div class="context-data-label">Gender</div>
          <div class="context-data-val"><?= ucfirst(htmlspecialchars($patient['gender'])) ?></div>
        </div>
        <div class="context-data-item">
          <div class="context-data-label">Blood Type</div>
          <div class="context-data-val"><?= htmlspecialchars($patient['blood_type'] ?: 'Unknown') ?></div>
        </div>
      </div>
    </div>

    <div class="context-section">
      <h4><i class="fa-solid fa-triangle-exclamation"></i> Allergies</h4>
      <?php if ($patient['allergies']): ?>
        <div class="alert alert-danger" style="margin:0; padding:10px; font-size:13px;">
          <?= htmlspecialchars($patient['allergies']) ?>
        </div>
      <?php else: ?>
        <div class="badge badge-muted">No known allergies</div>
      <?php endif; ?>
    </div>

    <div class="context-section">
      <h4><i class="fa-solid fa-heart-pulse"></i> Last Vitals</h4>
      <?php if ($latest_vitals): ?>
        <p class="text-sm text-muted mb-lg">Recorded on <?= $vitals_date ?></p>
        <div class="context-data-grid">
          <div class="context-data-item">
            <div class="context-data-label">Blood Pressure</div>
            <div class="context-data-val"><?= htmlspecialchars($latest_vitals['bp'] ?: '--') ?> mmHg</div>
          </div>
          <div class="context-data-item">
            <div class="context-data-label">Heart Rate</div>
            <div class="context-data-val"><?= htmlspecialchars($latest_vitals['pulse'] ?: '--') ?> bpm</div>
          </div>
          <div class="context-data-item">
            <div class="context-data-label">Temperature</div>
            <div class="context-data-val"><?= htmlspecialchars($latest_vitals['temp'] ?: '--') ?> °C</div>
          </div>
          <div class="context-data-item">
            <div class="context-data-label">SpO2</div>
            <div class="context-data-val"><?= htmlspecialchars($latest_vitals['spo2'] ?: '--') ?> %</div>
          </div>
        </div>
      <?php else: ?>
        <div class="badge badge-muted">No past vitals found</div>
      <?php endif; ?>
    </div>
  </div>
</div>

<button type="button" class="context-toggle-btn" onclick="openContextPanel()" title="View Patient Context">
  <i class="fa-solid fa-clipboard-user"></i>
</button>

<script>
function openContextPanel() {
  document.getElementById('context-panel').classList.add('open');
  document.getElementById('context-overlay').classList.add('open');
}
function closeContextPanel() {
  document.getElementById('context-panel').classList.remove('open');
  document.getElementById('context-overlay').classList.remove('open');
}
document.getElementById('context-overlay').addEventListener('click', closeContextPanel);
</script>
<?php endif; ?>

<script>
let medIndex = <?= max(1, count($prefill_items)) ?>;

function removeItem(id) {
  const el = document.getElementById(id);
  if (el && document.querySelectorAll('.rx-item-row').length > 1) {
    el.style.opacity = '0';
    el.style.transform = 'translateY(-10px)';
    el.style.transition = 'all 0.2s ease';
    setTimeout(() => el.remove(), 200);
  } else {
    window.showToast && showToast('At least one medication is required.', 'warning');
  }
}

document.getElementById('add-item-btn').addEventListener('click', function() {
  const i = itemCount++;
  const template = `
  <div class="rx-item-row" id="item-${i}" style="opacity:0;transform:translateY(10px);transition:all 0.25s ease">
    <div style="display:flex;align-items:center;gap:var(--space-sm);margin-bottom:var(--space-md)">
      <div class="rx-item-number">${i+1}</div>
      <span style="font-size:13px;font-weight:600;color:var(--txt-secondary)">Medication ${i+1}</span>
    </div>
    <button type="button" class="remove-item-btn" onclick="removeItem('item-${i}')"><i class="fa-solid fa-trash"></i></button>
    <div class="form-row-2">
      <div class="form-group" style="margin-bottom:var(--space-md)">
        <label class="form-label">Drug Name *</label>
        <input type="text" name="medications[${i}][name]" class="form-control" placeholder="e.g., Paracetamol 500mg">
      </div>
      <div class="form-group" style="margin-bottom:var(--space-md)">
        <label class="form-label">Generic Name</label>
        <input type="text" name="medications[${i}][generic]" class="form-control" placeholder="e.g., Paracetamol">
      </div>
    </div>
    <div class="form-row-3">
      <div class="form-group" style="margin-bottom:var(--space-md)">
        <label class="form-label">Dosage</label>
        <input type="text" name="medications[${i}][dosage]" class="form-control" placeholder="e.g., 500mg">
      </div>
      <div class="form-group" style="margin-bottom:var(--space-md)">
        <label class="form-label">Frequency</label>
        <input type="text" name="medications[${i}][frequency]" class="form-control" placeholder="e.g., Three times daily">
      </div>
      <div class="form-group" style="margin-bottom:var(--space-md)">
        <label class="form-label">Duration</label>
        <input type="text" name="medications[${i}][duration]" class="form-control" placeholder="e.g., 5 days">
      </div>
    </div>
    <div class="form-row-2">
      <div class="form-group" style="margin-bottom:0">
        <label class="form-label">Quantity &amp; Unit</label>
        <div style="display:flex;gap:var(--space-sm)">
          <input type="number" name="medications[${i}][quantity]" class="form-control" value="1" min="1" style="width:80px">
          <select name="medications[${i}][unit]" class="form-control">
            <option value="tablets">Tablets</option><option value="capsules">Capsules</option>
            <option value="ml">ml</option><option value="vials">Vials</option>
            <option value="sachets">Sachets</option><option value="units">Units</option>
          </select>
        </div>
      </div>
      <div class="form-group" style="margin-bottom:0">
        <label class="form-label">Special Instructions</label>
        <input type="text" name="medications[${i}][instructions]" class="form-control" placeholder="e.g., Take after meals.">
      </div>
    </div>
  </div>`;

  document.getElementById('medications-container').insertAdjacentHTML('beforeend', template);
  const newEl = document.getElementById('item-' + i);
  requestAnimationFrame(() => {
    newEl.style.opacity = '1';
    newEl.style.transform = 'translateY(0)';
  });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
