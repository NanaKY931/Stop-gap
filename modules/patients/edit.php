<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['doctor','admin']);

$page_title = 'Edit Patient';
$active_nav = 'patients';

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: ' . BASE_URL . '/modules/patients/list.php'); exit(); }

// Load patient
$stmt = $pdo->prepare("SELECT * FROM patients WHERE id = ?");
$stmt->execute([$id]);
$pt = $stmt->fetch();
if (!$pt) { header('Location: ' . BASE_URL . '/modules/patients/list.php?error=Patient+not+found'); exit(); }

$errors  = [];
$success = false;

$departments = $pdo->query("SELECT * FROM departments ORDER BY name")->fetchAll();
$conditions  = $pdo->query("SELECT cc.*, d.code AS dept_code FROM conditions_catalog cc LEFT JOIN departments d ON cc.department_id = d.id ORDER BY cc.name")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $required = ['first_name','last_name','date_of_birth','gender','department_id','primary_condition_id'];
    foreach ($required as $field) {
        if (empty(trim($_POST[$field] ?? ''))) {
            $errors[$field] = 'This field is required.';
        }
    }

    if (empty($errors)) {
        try {
            $pdo->prepare("
                UPDATE patients SET
                    first_name=?, last_name=?, date_of_birth=?, gender=?, blood_type=?,
                    phone=?, email=?, address=?, nationality=?,
                    allergies=?, chronic_conditions=?, current_medications=?,
                    primary_condition_id=?, department_id=?,
                    emergency_contact_name=?, emergency_contact_phone=?, emergency_contact_relation=?,
                    insurance_provider=?, insurance_id=?, insurance_expiry=?,
                    updated_at=NOW()
                WHERE id=?
            ")->execute([
                trim($_POST['first_name']),
                trim($_POST['last_name']),
                $_POST['date_of_birth'],
                $_POST['gender'],
                $_POST['blood_type'] ?: 'unknown',
                trim($_POST['phone'] ?? ''),
                trim($_POST['email'] ?? ''),
                trim($_POST['address'] ?? ''),
                trim($_POST['nationality'] ?? ''),
                trim($_POST['allergies'] ?? ''),
                trim($_POST['chronic_conditions'] ?? ''),
                trim($_POST['current_medications'] ?? ''),
                (int)$_POST['primary_condition_id'],
                (int)$_POST['department_id'],
                trim($_POST['emergency_contact_name'] ?? ''),
                trim($_POST['emergency_contact_phone'] ?? ''),
                trim($_POST['emergency_contact_relation'] ?? ''),
                trim($_POST['insurance_provider'] ?? ''),
                trim($_POST['insurance_id'] ?? ''),
                $_POST['insurance_expiry'] ?: null,
                $id
            ]);
            log_activity($pdo, 'UPDATE_PATIENT', 'patient', $id, "Updated patient {$pt['patient_id']}");
            header('Location: ' . BASE_URL . '/modules/patients/view.php?id=' . $id . '&updated=1');
            exit();
        } catch (Exception $e) {
            $errors['general'] = 'Failed to update patient. Please try again.';
        }
    }
    // Repopulate $pt from POST for form re-display
    $pt = array_merge($pt, $_POST);
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.form-section { margin-bottom: var(--space-2xl); }
.form-section-title {
  font-size: 13px; font-weight: 700; text-transform: uppercase;
  letter-spacing: 1px; color: var(--clr-primary);
  border-bottom: 1px solid var(--clr-border);
  padding-bottom: var(--space-sm); margin-bottom: var(--space-lg);
  display: flex; align-items: center; gap: var(--space-sm);
}
</style>

<div class="page-header">
  <div class="page-header-left">
    <nav class="breadcrumb">
      <a href="<?= BASE_URL ?>/modules/patients/list.php">Patients</a>
      <span class="sep">›</span>
      <a href="<?= BASE_URL ?>/modules/patients/view.php?id=<?= $id ?>"><?= htmlspecialchars($pt['first_name'] . ' ' . $pt['last_name']) ?></a>
      <span class="sep">›</span>
      <span class="current">Edit</span>
    </nav>
    <h1>Edit Patient</h1>
    <p>Update demographic and medical information for <strong><?= htmlspecialchars($pt['first_name'] . ' ' . $pt['last_name']) ?></strong> · <span class="patient-id-pill"><?= htmlspecialchars($pt['patient_id']) ?></span></p>
  </div>
</div>

<?php if (!empty($errors['general'])): ?>
<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($errors['general']) ?></div>
<?php endif; ?>

<form method="POST" id="edit-patient-form">
<input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
<div class="glass-card-elevated" style="padding:var(--space-2xl)">

  <!-- Personal Information -->
  <div class="form-section">
    <div class="form-section-title"><i class="fa-solid fa-user"></i> Personal Information</div>
    <div class="form-row-3">
      <div class="form-group">
        <label class="form-label">First Name *</label>
        <input type="text" name="first_name" class="form-control <?= isset($errors['first_name'])?'is-invalid':'' ?>" value="<?= htmlspecialchars($pt['first_name'] ?? '') ?>" required>
        <span class="form-error"><?= $errors['first_name'] ?? '' ?></span>
      </div>
      <div class="form-group">
        <label class="form-label">Last Name *</label>
        <input type="text" name="last_name" class="form-control <?= isset($errors['last_name'])?'is-invalid':'' ?>" value="<?= htmlspecialchars($pt['last_name'] ?? '') ?>" required>
        <span class="form-error"><?= $errors['last_name'] ?? '' ?></span>
      </div>
      <div class="form-group">
        <label class="form-label">Date of Birth *</label>
        <input type="date" name="date_of_birth" class="form-control <?= isset($errors['date_of_birth'])?'is-invalid':'' ?>" value="<?= htmlspecialchars($pt['date_of_birth'] ?? '') ?>" max="<?= date('Y-m-d') ?>" required>
        <span class="form-error"><?= $errors['date_of_birth'] ?? '' ?></span>
      </div>
    </div>
    <div class="form-row-3">
      <div class="form-group">
        <label class="form-label">Gender *</label>
        <select name="gender" class="form-control <?= isset($errors['gender'])?'is-invalid':'' ?>" required>
          <option value="">Select gender</option>
          <?php foreach (['male','female','other'] as $g): ?>
          <option value="<?= $g ?>" <?= ($pt['gender']??'')===$g?'selected':'' ?>><?= ucfirst($g) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="form-error"><?= $errors['gender'] ?? '' ?></span>
      </div>
      <div class="form-group">
        <label class="form-label">Blood Type</label>
        <select name="blood_type" class="form-control">
          <?php foreach (['unknown','A+','A-','B+','B-','AB+','AB-','O+','O-'] as $bt): ?>
          <option value="<?= $bt ?>" <?= ($pt['blood_type']??'unknown')===$bt?'selected':'' ?>><?= $bt==='unknown'?'Unknown':$bt ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Nationality</label>
        <input type="text" name="nationality" class="form-control" value="<?= htmlspecialchars($pt['nationality'] ?? '') ?>" placeholder="Ghanaian">
      </div>
    </div>
    <div class="form-row-2">
      <div class="form-group">
        <label class="form-label">Phone</label>
        <input type="tel" name="phone" class="form-control" value="<?= htmlspecialchars($pt['phone'] ?? '') ?>" placeholder="+233 XX XXX XXXX">
      </div>
      <div class="form-group">
        <label class="form-label">Email</label>
        <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($pt['email'] ?? '') ?>" placeholder="patient@email.com">
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Address</label>
      <textarea name="address" class="form-control" rows="2" placeholder="Street, City, Region"><?= htmlspecialchars($pt['address'] ?? '') ?></textarea>
    </div>
  </div>

  <!-- Medical Classification -->
  <div class="form-section">
    <div class="form-section-title"><i class="fa-solid fa-stethoscope"></i> Medical Classification</div>
    <div class="form-row-2">
      <div class="form-group">
        <label class="form-label">Department *</label>
        <select name="department_id" class="form-control <?= isset($errors['department_id'])?'is-invalid':'' ?>" required>
          <option value="">Select department</option>
          <?php foreach ($departments as $d): ?>
          <option value="<?= $d['id'] ?>" <?= ($pt['department_id']??'')==$d['id']?'selected':'' ?>><?= htmlspecialchars($d['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="form-error"><?= $errors['department_id'] ?? '' ?></span>
      </div>
      <div class="form-group">
        <label class="form-label">Primary Condition *</label>
        <select name="primary_condition_id" class="form-control <?= isset($errors['primary_condition_id'])?'is-invalid':'' ?>" required>
          <option value="">Select condition</option>
          <?php foreach ($conditions as $c): ?>
          <option value="<?= $c['id'] ?>" <?= ($pt['primary_condition_id']??'')==$c['id']?'selected':'' ?>><?= htmlspecialchars($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="form-error"><?= $errors['primary_condition_id'] ?? '' ?></span>
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Known Allergies</label>
      <textarea name="allergies" class="form-control" rows="2" placeholder="e.g., Penicillin, Aspirin"><?= htmlspecialchars($pt['allergies'] ?? '') ?></textarea>
    </div>
    <div class="form-row-2">
      <div class="form-group">
        <label class="form-label">Chronic Conditions</label>
        <textarea name="chronic_conditions" class="form-control" rows="2"><?= htmlspecialchars($pt['chronic_conditions'] ?? '') ?></textarea>
      </div>
      <div class="form-group">
        <label class="form-label">Current Medications</label>
        <textarea name="current_medications" class="form-control" rows="2"><?= htmlspecialchars($pt['current_medications'] ?? '') ?></textarea>
      </div>
    </div>
  </div>

  <!-- Emergency Contact -->
  <div class="form-section">
    <div class="form-section-title"><i class="fa-solid fa-phone-volume"></i> Emergency Contact</div>
    <div class="form-row-3">
      <div class="form-group">
        <label class="form-label">Contact Name</label>
        <input type="text" name="emergency_contact_name" class="form-control" value="<?= htmlspecialchars($pt['emergency_contact_name'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Contact Phone</label>
        <input type="tel" name="emergency_contact_phone" class="form-control" value="<?= htmlspecialchars($pt['emergency_contact_phone'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Relationship</label>
        <input type="text" name="emergency_contact_relation" class="form-control" value="<?= htmlspecialchars($pt['emergency_contact_relation'] ?? '') ?>" placeholder="e.g., Spouse, Parent">
      </div>
    </div>
  </div>

  <!-- Insurance -->
  <div class="form-section">
    <div class="form-section-title"><i class="fa-solid fa-shield-heart"></i> Insurance Details</div>
    <div class="form-row-3">
      <div class="form-group">
        <label class="form-label">Insurance Provider</label>
        <input type="text" name="insurance_provider" class="form-control" value="<?= htmlspecialchars($pt['insurance_provider'] ?? '') ?>" placeholder="e.g., NHIS, AXA">
      </div>
      <div class="form-group">
        <label class="form-label">Insurance / Card ID</label>
        <input type="text" name="insurance_id" class="form-control" value="<?= htmlspecialchars($pt['insurance_id'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label class="form-label">Expiry Date</label>
        <input type="date" name="insurance_expiry" class="form-control" value="<?= htmlspecialchars($pt['insurance_expiry'] ?? '') ?>">
      </div>
    </div>
  </div>

  <!-- Actions -->
  <div style="display:flex;justify-content:flex-end;gap:var(--space-md);padding-top:var(--space-md);border-top:1px solid var(--clr-border)">
    <a href="<?= BASE_URL ?>/modules/patients/view.php?id=<?= $id ?>" class="btn btn-ghost">Cancel</a>
    <button type="submit" class="btn btn-primary" id="save-btn">
      <i class="fa-solid fa-floppy-disk"></i> Save Changes
    </button>
  </div>

</div>
</form>

<script>
document.getElementById('edit-patient-form').addEventListener('submit', function() {
  const btn = document.getElementById('save-btn');
  btn.innerHTML = '<span class="spinner"></span> Saving...';
  btn.disabled = true;
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
