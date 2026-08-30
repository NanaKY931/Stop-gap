<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['doctor', 'nurse', 'admin']);
$readonly = !has_role(['doctor','admin']); // nurses get read-only view

$page_title = 'Medical Record';
$active_nav = 'records';

$patient_id = (int)($_GET['patient_id'] ?? 0);
$edit_id    = (int)($_GET['id'] ?? 0);

$patient = null;
$record  = null;

// Load existing record for editing
if ($edit_id) {
    $stmt = $pdo->prepare("
        SELECT mr.*, p.first_name, p.last_name, p.patient_id AS pid
        FROM medical_records mr
        JOIN patients p ON mr.patient_id = p.id
        WHERE mr.id = ?
    ");
    $stmt->execute([$edit_id]);
    $record = $stmt->fetch();
    if ($record) {
        $patient_id = $record['patient_id'];
        $page_title = 'Edit Record';
    }
}

// Load patient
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

// All patients for dropdown (if no patient pre-selected)
$all_patients = $pdo->query("SELECT id, patient_id, first_name, last_name FROM patients ORDER BY first_name, last_name")->fetchAll();

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$readonly) {
    verify_csrf();

    $pt_id       = (int)($_POST['patient_id'] ?? 0);
    $title       = trim($_POST['title'] ?? '');
    $visit_type  = $_POST['visit_type'] ?? 'outpatient';
    $visit_date  = $_POST['visit_date'] ?? date('Y-m-d\TH:i');
    $complaint   = trim($_POST['chief_complaint'] ?? '');
    $diagnosis   = trim($_POST['diagnosis'] ?? '');
    $diag_code   = trim($_POST['diagnosis_code'] ?? '');
    $treatment   = trim($_POST['treatment_notes'] ?? '');
    $follow_date = $_POST['follow_up_date'] ?: null;
    $follow_note = trim($_POST['follow_up_notes'] ?? '');
    $status      = $_POST['status'] ?? 'draft';
    $confidential = isset($_POST['is_confidential']) ? 1 : 0;

    // Vitals
    $vitals = json_encode([
        'bp'     => trim($_POST['bp'] ?? ''),
        'temp'   => trim($_POST['temp'] ?? ''),
        'pulse'  => trim($_POST['pulse'] ?? ''),
        'spo2'   => trim($_POST['spo2'] ?? ''),
        'weight' => trim($_POST['weight'] ?? ''),
        'height' => trim($_POST['height'] ?? ''),
    ]);

    if (!$pt_id)  { $error = 'Please select a patient.'; }
    elseif (!$title) { $error = 'Record title / chief summary is required.'; }
    else {
        try {
            if ($edit_id && $record) {
                $pdo->prepare("
                    UPDATE medical_records SET
                        title=?, visit_type=?, visit_date=?, chief_complaint=?,
                        diagnosis=?, diagnosis_code=?, treatment_notes=?,
                        vitals=?, follow_up_date=?, follow_up_notes=?,
                        status=?, is_confidential=?, updated_at=NOW()
                    WHERE id=?
                ")->execute([
                    $title, $visit_type, $visit_date, $complaint,
                    $diagnosis, $diag_code, $treatment,
                    $vitals, $follow_date, $follow_note,
                    $status, $confidential, $edit_id
                ]);
                log_activity($pdo, 'UPDATE_RECORD', 'medical_record', $edit_id, "Updated record for patient $pt_id");
                header('Location: ' . BASE_URL . '/modules/patients/view.php?id=' . $pt_id . '&success=Record+updated');
                exit();
            } else {
                $ref = generate_ref('REC');
                $pdo->prepare("
                    INSERT INTO medical_records
                    (record_ref, patient_id, created_by, title, visit_type, visit_date,
                     chief_complaint, diagnosis, diagnosis_code, treatment_notes,
                     vitals, follow_up_date, follow_up_notes, status, is_confidential)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                ")->execute([
                    $ref, $pt_id, $_SESSION['user_id'],
                    $title, $visit_type, $visit_date,
                    $complaint, $diagnosis, $diag_code, $treatment,
                    $vitals, $follow_date, $follow_note, $status, $confidential
                ]);
                $new_rec_id = $pdo->lastInsertId();
                log_activity($pdo, 'CREATE_RECORD', 'medical_record', $new_rec_id, "Created record $ref for patient $pt_id");
                header('Location: ' . BASE_URL . '/modules/patients/view.php?id=' . $pt_id . '&success=Record+created');
                exit();
            }
        } catch (Exception $e) {
            $error = 'Failed to save record: ' . $e->getMessage();
        }
    }
}

// Prefill values (from POST on validation error, or from existing record)
$v = fn($k, $d = '') => htmlspecialchars($_POST[$k] ?? $record[$k] ?? $d);
$vitals_decoded = $record ? json_decode($record['vitals'] ?? '{}', true) : [];
$vv = fn($k) => htmlspecialchars($_POST[$k] ?? $vitals_decoded[$k] ?? '');

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.vitals-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: var(--space-md);
}
.vitals-grid .form-group { margin-bottom: 0; }

.vital-input-wrapper {
  position: relative;
}
.vital-unit {
  position: absolute;
  right: 12px; top: 50%;
  transform: translateY(-50%);
  font-size: 11px;
  color: var(--txt-muted);
  font-family: var(--font-mono);
  pointer-events: none;
}
.vital-input-wrapper .form-control { padding-right: 44px; }

.form-section-title {
  font-size: 12px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 1.2px;
  color: var(--clr-primary);
  border-bottom: 1px solid var(--clr-border);
  padding-bottom: var(--space-sm);
  margin-bottom: var(--space-lg);
  display: flex;
  align-items: center;
  gap: var(--space-sm);
}

.status-toggle { display: flex; gap: var(--space-sm); }
.status-option {
  flex: 1;
  padding: 10px;
  border: 2px solid var(--clr-border);
  border-radius: var(--radius-md);
  text-align: center;
  cursor: pointer;
  font-size: 13px;
  font-weight: 600;
  color: var(--txt-muted);
  transition: all var(--transition-fast);
}
.status-option:has(input:checked) { border-color: var(--clr-primary); color: var(--clr-primary); background: var(--clr-primary-dim); }
.status-option input { display: none; }

.allergy-banner {
  background: var(--clr-danger-dim);
  border: 1px solid rgba(239,68,68,0.3);
  border-radius: var(--radius-md);
  padding: var(--space-md) var(--space-lg);
  font-size: 13px;
  color: var(--clr-danger);
  margin-bottom: var(--space-lg);
  display: flex;
  align-items: center;
  gap: var(--space-md);
}
</style>

<!-- Page Header -->
<div class="page-header">
  <div class="page-header-left">
    <nav class="breadcrumb">
      <a href="<?= BASE_URL ?>/modules/patients/list.php">Patients</a>
      <?php if ($patient): ?>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/modules/patients/view.php?id=<?= $patient_id ?>"><?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) ?></a>
      <?php endif; ?>
      <span class="sep">›</span>
      <span class="current"><?= $edit_id ? 'Edit Record' : 'New Record' ?></span>
    </nav>
    <h1><?= $readonly ? 'View Record' : ($edit_id ? 'Edit Medical Record' : 'Create Medical Record') ?></h1>
    <p><?= $readonly ? 'Viewing this clinical record in read-only mode' : ($edit_id ? 'Update the patient\'s clinical record' : 'Document this patient visit and clinical findings') ?></p>
  </div>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if ($patient && $patient['allergies']): ?>
<div class="allergy-banner">
  <i class="fa-solid fa-triangle-exclamation" style="font-size:18px;flex-shrink:0"></i>
  <div><strong>⚠ Allergy Alert:</strong> <?= htmlspecialchars($patient['allergies']) ?></div>
</div>
<?php endif; ?>

<?php if ($readonly): ?>
<div class="alert alert-info" style="margin-bottom:var(--space-lg)">
  <i class="fa-solid fa-lock"></i>
  <div><strong>Read-only view.</strong> You can view this record but cannot make changes. Contact the attending doctor to request edits.</div>
</div>
<?php endif; ?>

<form method="POST" id="record-form">
<input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
<?php if ($readonly): ?><fieldset disabled style="border:none;padding:0;margin:0"><?php endif; ?>
<div class="glass-card-elevated" style="padding:var(--space-2xl)">

  <!-- Patient -->
  <div class="form-group">
    <label class="form-label">Patient *</label>
    <?php if ($patient): ?>
      <div style="display:flex;align-items:center;gap:var(--space-md);padding:10px 14px;background:var(--clr-bg-3);border:1px solid var(--clr-border);border-radius:var(--radius-md)">
        <i class="fa-solid fa-hospital-user" style="color:var(--clr-primary)"></i>
        <span style="font-weight:600"><?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) ?></span>
        <span class="patient-id-pill"><?= htmlspecialchars($patient['pid']) ?></span>
      </div>
      <input type="hidden" name="patient_id" value="<?= $patient_id ?>">
    <?php else: ?>
      <select name="patient_id" class="form-control" required>
        <option value="">Select patient…</option>
        <?php foreach ($all_patients as $p): ?>
        <option value="<?= $p['id'] ?>" <?= ($_POST['patient_id']??0)==$p['id']?'selected':'' ?>>
          <?= htmlspecialchars($p['patient_id'] . ' — ' . $p['first_name'] . ' ' . $p['last_name']) ?>
        </option>
        <?php endforeach; ?>
      </select>
    <?php endif; ?>
  </div>

  <!-- Visit Details -->
  <div class="form-section-title"><i class="fa-solid fa-calendar-check"></i> Visit Details</div>
  <div class="form-row-3">
    <div class="form-group">
      <label class="form-label">Visit Type *</label>
      <select name="visit_type" class="form-control">
        <?php foreach (['outpatient'=>'Outpatient','inpatient'=>'Inpatient','emergency'=>'Emergency','follow_up'=>'Follow-up','teleconsult'=>'Teleconsult'] as $k=>$l): ?>
        <option value="<?= $k ?>" <?= $v('visit_type','outpatient')===$k?'selected':'' ?>><?= $l ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group" style="grid-column:span 2">
      <label class="form-label">Visit Date &amp; Time *</label>
      <input type="datetime-local" name="visit_date" class="form-control"
             value="<?= $v('visit_date', date('Y-m-d\TH:i')) ?>" max="<?= date('Y-m-d\TH:i') ?>">
    </div>
  </div>

  <div class="form-group">
    <label class="form-label">Record Title / Chief Summary *</label>
    <input type="text" name="title" class="form-control"
           placeholder="e.g., Routine checkup, Hypertension follow-up, Trauma assessment"
           value="<?= $v('title') ?>" required>
  </div>

  <div class="form-group">
    <label class="form-label">Chief Complaint</label>
    <textarea name="chief_complaint" class="form-control" rows="2"
              placeholder="Patient's presenting complaint in their own words…"><?= $v('chief_complaint') ?></textarea>
  </div>

  <!-- Vitals -->
  <div class="form-section-title" style="margin-top:var(--space-xl)"><i class="fa-solid fa-heart-pulse"></i> Vitals</div>
  <div class="vitals-grid">
    <div class="form-group">
      <label class="form-label">Blood Pressure</label>
      <div class="vital-input-wrapper">
        <input type="text" name="bp" class="form-control" placeholder="120/80" value="<?= $vv('bp') ?>">
        <span class="vital-unit">mmHg</span>
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Temperature</label>
      <div class="vital-input-wrapper">
        <input type="text" name="temp" class="form-control" placeholder="37.0" value="<?= $vv('temp') ?>">
        <span class="vital-unit">°C</span>
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Pulse Rate</label>
      <div class="vital-input-wrapper">
        <input type="text" name="pulse" class="form-control" placeholder="72" value="<?= $vv('pulse') ?>">
        <span class="vital-unit">bpm</span>
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">SpO₂</label>
      <div class="vital-input-wrapper">
        <input type="text" name="spo2" class="form-control" placeholder="98" value="<?= $vv('spo2') ?>">
        <span class="vital-unit">%</span>
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Weight</label>
      <div class="vital-input-wrapper">
        <input type="text" name="weight" class="form-control" placeholder="70" value="<?= $vv('weight') ?>">
        <span class="vital-unit">kg</span>
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Height</label>
      <div class="vital-input-wrapper">
        <input type="text" name="height" class="form-control" placeholder="175" value="<?= $vv('height') ?>">
        <span class="vital-unit">cm</span>
      </div>
    </div>
  </div>

  <!-- Diagnosis -->
  <div class="form-section-title" style="margin-top:var(--space-xl)"><i class="fa-solid fa-stethoscope"></i> Clinical Findings</div>
  <div class="form-row-2">
    <div class="form-group" style="grid-column:span 2">
      <label class="form-label">Diagnosis</label>
      <textarea name="diagnosis" class="form-control" rows="3"
                placeholder="Clinical diagnosis and findings…"><?= $v('diagnosis') ?></textarea>
    </div>
  </div>
  <div class="form-row-2">
    <div class="form-group">
      <label class="form-label">ICD-10 Code <span class="form-hint" style="display:inline">(optional)</span></label>
      <input type="text" name="diagnosis_code" class="form-control" placeholder="e.g., I10, E11.9, J45" value="<?= $v('diagnosis_code') ?>">
    </div>
  </div>
  <div class="form-group">
    <label class="form-label">Treatment Notes / Management Plan</label>
    <textarea name="treatment_notes" class="form-control" rows="4"
              placeholder="Treatment given, medications administered, management plan, referrals…"><?= $v('treatment_notes') ?></textarea>
  </div>

  <!-- Follow-up -->
  <div class="form-section-title" style="margin-top:var(--space-xl)"><i class="fa-solid fa-calendar-days"></i> Follow-up</div>
  <div class="form-row-2">
    <div class="form-group">
      <label class="form-label">Follow-up Date</label>
      <input type="date" name="follow_up_date" class="form-control"
             value="<?= $v('follow_up_date') ?>" min="<?= date('Y-m-d') ?>">
    </div>
    <div class="form-group">
      <label class="form-label">Follow-up Instructions</label>
      <input type="text" name="follow_up_notes" class="form-control"
             placeholder="e.g., Return if symptoms worsen. Monitor BP weekly."
             value="<?= $v('follow_up_notes') ?>">
    </div>
  </div>

  <!-- Status & Options -->
  <div class="form-section-title" style="margin-top:var(--space-xl)"><i class="fa-solid fa-sliders"></i> Record Status</div>
  <div class="status-toggle">
    <?php foreach (['draft'=>'💾 Save as Draft','finalized'=>'✅ Finalize Record'] as $s=>$l): ?>
    <label class="status-option">
      <input type="radio" name="status" value="<?= $s ?>" <?= $v('status','draft')===$s?'checked':'' ?>>
      <?= $l ?>
    </label>
    <?php endforeach; ?>
  </div>
  <div style="margin-top:var(--space-md)">
    <label style="display:flex;align-items:center;gap:var(--space-sm);cursor:pointer;font-size:13px;color:var(--txt-secondary)">
      <input type="checkbox" name="is_confidential" value="1" <?= $v('is_confidential',$record['is_confidential']??0)?'checked':'' ?>
             style="accent-color:var(--clr-danger);width:16px;height:16px">
      Mark as <strong style="color:var(--clr-danger)">Confidential</strong> — restricts access to authorised staff only
    </label>
  </div>

  <!-- Actions -->
  <div style="display:flex;justify-content:flex-end;gap:var(--space-md);padding-top:var(--space-xl);border-top:1px solid var(--clr-border);margin-top:var(--space-xl)">
    <?php if ($patient_id): ?>
    <a href="<?= BASE_URL ?>/modules/patients/view.php?id=<?= $patient_id ?>" class="btn btn-ghost">
      <?= $readonly ? '← Back to Patient' : 'Cancel' ?>
    </a>
    <?php else: ?>
    <a href="<?= BASE_URL ?>/modules/patients/list.php" class="btn btn-ghost">
      <?= $readonly ? '← Back to Patients' : 'Cancel' ?>
    </a>
    <?php endif; ?>
    <?php if (!$readonly): ?>
    <button type="submit" class="btn btn-primary" id="submit-btn">
      <i class="fa-solid fa-floppy-disk"></i> <?= $edit_id ? 'Update Record' : 'Save Record' ?>
    </button>
    <?php endif; ?>
  </div>

</div>
<?php if ($readonly): ?></fieldset><?php endif; ?>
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
document.getElementById('record-form').addEventListener('submit', function() {
  const btn = document.getElementById('submit-btn');
  btn.innerHTML = '<span class="spinner"></span> Saving…';
  btn.disabled = true;
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
