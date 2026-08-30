<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['doctor','admin']);

$page_title = 'Register Patient';
$active_nav = 'patients';

$errors = [];
$success = false;

// Load departments and conditions
$departments = $pdo->query("SELECT * FROM departments ORDER BY name")->fetchAll();
$conditions  = $pdo->query("SELECT cc.*, d.code AS dept_code FROM conditions_catalog cc LEFT JOIN departments d ON cc.department_id = d.id ORDER BY cc.name")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    // Validate required fields
    $required = ['first_name','last_name','date_of_birth','gender','department_id','primary_condition_id'];
    foreach ($required as $field) {
        if (empty(trim($_POST[$field] ?? ''))) {
            $errors[$field] = 'This field is required.';
        }
    }

    if (empty($errors)) {
        $dept = $pdo->prepare("SELECT code FROM departments WHERE id = ?");
        $dept->execute([$_POST['department_id']]);
        $dept_code = $dept->fetchColumn() ?: 'GEN';

        $cond = $pdo->prepare("SELECT code FROM conditions_catalog WHERE id = ?");
        $cond->execute([$_POST['primary_condition_id']]);
        $cond_code = $cond->fetchColumn() ?: 'GEN';

        try {
            $patient_id = generate_patient_id($pdo, $dept_code, $cond_code);

            $stmt = $pdo->prepare("
                INSERT INTO patients
                (patient_id, first_name, last_name, date_of_birth, gender, blood_type,
                 phone, email, address, nationality,
                 allergies, chronic_conditions, current_medications,
                 primary_condition_id, department_id,
                 emergency_contact_name, emergency_contact_phone, emergency_contact_relation,
                 insurance_provider, insurance_id, insurance_expiry,
                 registered_by)
                VALUES
                (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ");

            $stmt->execute([
                $patient_id,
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
                $_SESSION['user_id']
            ]);

            $new_id = $pdo->lastInsertId();
            log_activity($pdo, 'CREATE_PATIENT', 'patient', $new_id, "Registered patient $patient_id");
            $success = $patient_id;
            header("Location: " . BASE_URL . "/modules/patients/view.php?id=$new_id&new=1");
            exit();
        } catch (Exception $e) {
            $errors['general'] = 'Failed to register patient. Please try again.';
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.form-section {
  margin-bottom: var(--space-2xl);
}
.form-section-title {
  font-size: 13px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 1px;
  color: var(--clr-primary);
  border-bottom: 1px solid var(--clr-border);
  padding-bottom: var(--space-sm);
  margin-bottom: var(--space-lg);
  display: flex;
  align-items: center;
  gap: var(--space-sm);
}
.patient-id-preview {
  font-family: var(--font-mono);
  font-size: 18px;
  font-weight: 700;
  color: var(--clr-primary);
  letter-spacing: 1px;
}
</style>

<!-- Page Header -->
<div class="page-header">
  <div class="page-header-left">
    <nav class="breadcrumb">
      <a href="<?= BASE_URL ?>/modules/patients/list.php">Patients</a>
      <span class="sep">›</span>
      <span class="current">Register New Patient</span>
    </nav>
    <h1>Register New Patient</h1>
    <p>Fill in the patient's demographic and medical information</p>
  </div>
</div>

<?php if (!empty($errors['general'])): ?>
<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($errors['general']) ?></div>
<?php endif; ?>

<!-- Patient ID Preview -->
<div class="glass-card" style="padding:var(--space-lg);margin-bottom:var(--space-xl);display:flex;align-items:center;gap:var(--space-lg)">
  <div style="background:var(--clr-primary-dim);border-radius:var(--radius-md);padding:var(--space-md);color:var(--clr-primary);font-size:20px"><i class="fa-solid fa-id-card-clip"></i></div>
  <div>
    <div style="font-size:12px;color:var(--txt-muted);margin-bottom:4px">PATIENT ID WILL BE GENERATED AS</div>
    <div class="patient-id-preview" id="id-preview">DEPT-CONDITION-###</div>
    <div style="font-size:12px;color:var(--txt-muted);margin-top:2px">Based on selected department and primary condition</div>
  </div>
</div>

<form method="POST" id="patient-form" novalidate>
<input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
<div class="glass-card-elevated" style="padding:var(--space-2xl)">

  <!-- Section: Personal Information -->
  <div class="form-section">
    <div class="form-section-title"><i class="fa-solid fa-user"></i> Personal Information</div>
    <div class="form-row-3">
      <div class="form-group">
        <label class="form-label">First Name *</label>
        <input type="text" name="first_name" class="form-control <?= isset($errors['first_name'])?'is-invalid':'' ?>" value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>" placeholder="John" required>
        <span class="form-error"><?= $errors['first_name'] ?? '' ?></span>
      </div>
      <div class="form-group">
        <label class="form-label">Last Name *</label>
        <input type="text" name="last_name" class="form-control <?= isset($errors['last_name'])?'is-invalid':'' ?>" value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>" placeholder="Mensah" required>
        <span class="form-error"><?= $errors['last_name'] ?? '' ?></span>
      </div>
      <div class="form-group">
        <label class="form-label">Date of Birth *</label>
        <input type="date" name="date_of_birth" class="form-control <?= isset($errors['date_of_birth'])?'is-invalid':'' ?>" value="<?= htmlspecialchars($_POST['date_of_birth'] ?? '') ?>" max="<?= date('Y-m-d') ?>" required>
        <span class="form-error"><?= $errors['date_of_birth'] ?? '' ?></span>
      </div>
    </div>
    <div class="form-row-3">
      <div class="form-group">
        <label class="form-label">Gender *</label>
        <select name="gender" class="form-control <?= isset($errors['gender'])?'is-invalid':'' ?>" required>
          <option value="">Select gender</option>
          <option value="male"   <?= ($_POST['gender']??'')==='male'?'selected':'' ?>>Male</option>
          <option value="female" <?= ($_POST['gender']??'')==='female'?'selected':'' ?>>Female</option>
          <option value="other"  <?= ($_POST['gender']??'')==='other'?'selected':'' ?>>Other</option>
        </select>
        <span class="form-error"><?= $errors['gender'] ?? '' ?></span>
      </div>
      <div class="form-group">
        <label class="form-label">Blood Type</label>
        <select name="blood_type" class="form-control">
          <?php foreach (['unknown','A+','A-','B+','B-','AB+','AB-','O+','O-'] as $bt): ?>
          <option value="<?= $bt ?>" <?= ($_POST['blood_type']??'unknown')===$bt?'selected':'' ?>><?= $bt === 'unknown' ? 'Unknown' : $bt ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Nationality</label>
        <input type="text" name="nationality" class="form-control" value="<?= htmlspecialchars($_POST['nationality'] ?? '') ?>" placeholder="Ghanaian">
      </div>
    </div>
    <div class="form-row-2">
      <div class="form-group">
        <label class="form-label">Phone</label>
        <input type="tel" name="phone" class="form-control" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" placeholder="+233 XX XXX XXXX">
      </div>
      <div class="form-group">
        <label class="form-label">Email</label>
        <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" placeholder="patient@email.com">
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Address</label>
      <textarea name="address" class="form-control" rows="2" placeholder="Street, City, Region"><?= htmlspecialchars($_POST['address'] ?? '') ?></textarea>
    </div>
  </div>

  <!-- Section: Medical Classification -->
  <div class="form-section">
    <div class="form-section-title"><i class="fa-solid fa-stethoscope"></i> Medical Classification</div>
    <div class="form-row-2">
      <div class="form-group">
        <label class="form-label">Department *</label>
        <select name="department_id" class="form-control <?= isset($errors['department_id'])?'is-invalid':'' ?>" id="dept-select" required>
          <option value="">Select department</option>
          <?php foreach ($departments as $d): ?>
          <option value="<?= $d['id'] ?>" data-code="<?= $d['code'] ?>" <?= ($_POST['department_id']??'')==$d['id']?'selected':'' ?>><?= htmlspecialchars($d['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="form-error"><?= $errors['department_id'] ?? '' ?></span>
      </div>
      <div class="form-group">
        <label class="form-label">Primary Condition *</label>
        <select name="primary_condition_id" class="form-control <?= isset($errors['primary_condition_id'])?'is-invalid':'' ?>" id="cond-select" required>
          <option value="">Select condition</option>
          <?php foreach ($conditions as $c): ?>
          <option value="<?= $c['id'] ?>" data-code="<?= $c['code'] ?>" <?= ($_POST['primary_condition_id']??'')==$c['id']?'selected':'' ?>><?= htmlspecialchars($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="form-error"><?= $errors['primary_condition_id'] ?? '' ?></span>
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Known Allergies</label>
      <textarea name="allergies" class="form-control" rows="2" placeholder="e.g., Penicillin, Aspirin, Peanuts — list all known allergies"><?= htmlspecialchars($_POST['allergies'] ?? '') ?></textarea>
    </div>
    <div class="form-row-2">
      <div class="form-group">
        <label class="form-label">Chronic Conditions</label>
        <textarea name="chronic_conditions" class="form-control" rows="2" placeholder="Pre-existing chronic conditions"><?= htmlspecialchars($_POST['chronic_conditions'] ?? '') ?></textarea>
      </div>
      <div class="form-group">
        <label class="form-label">Current Medications</label>
        <textarea name="current_medications" class="form-control" rows="2" placeholder="Medications patient is currently taking"><?= htmlspecialchars($_POST['current_medications'] ?? '') ?></textarea>
      </div>
    </div>
  </div>

  <!-- Section: Emergency Contact -->
  <div class="form-section">
    <div class="form-section-title"><i class="fa-solid fa-phone-volume"></i> Emergency Contact</div>
    <div class="form-row-3">
      <div class="form-group">
        <label class="form-label">Contact Name</label>
        <input type="text" name="emergency_contact_name" class="form-control" value="<?= htmlspecialchars($_POST['emergency_contact_name'] ?? '') ?>" placeholder="Full Name">
      </div>
      <div class="form-group">
        <label class="form-label">Contact Phone</label>
        <input type="tel" name="emergency_contact_phone" class="form-control" value="<?= htmlspecialchars($_POST['emergency_contact_phone'] ?? '') ?>" placeholder="+233 XX XXX XXXX">
      </div>
      <div class="form-group">
        <label class="form-label">Relationship</label>
        <input type="text" name="emergency_contact_relation" class="form-control" value="<?= htmlspecialchars($_POST['emergency_contact_relation'] ?? '') ?>" placeholder="e.g., Spouse, Parent, Sibling">
      </div>
    </div>
  </div>

  <!-- Section: Insurance -->
  <div class="form-section">
    <div class="form-section-title"><i class="fa-solid fa-shield-heart"></i> Insurance Details</div>
    <div class="form-row-3">
      <div class="form-group">
        <label class="form-label">Insurance Provider</label>
        <input type="text" name="insurance_provider" class="form-control" value="<?= htmlspecialchars($_POST['insurance_provider'] ?? '') ?>" placeholder="e.g., NHIS, AXA">
      </div>
      <div class="form-group">
        <label class="form-label">Insurance / Card ID</label>
        <input type="text" name="insurance_id" class="form-control" value="<?= htmlspecialchars($_POST['insurance_id'] ?? '') ?>" placeholder="Policy number">
      </div>
      <div class="form-group">
        <label class="form-label">Expiry Date</label>
        <input type="date" name="insurance_expiry" class="form-control" value="<?= htmlspecialchars($_POST['insurance_expiry'] ?? '') ?>">
      </div>
    </div>
  </div>

  <!-- Actions -->
  <div style="display:flex;justify-content:flex-end;gap:var(--space-md);padding-top:var(--space-md);border-top:1px solid var(--clr-border)">
    <a href="<?= BASE_URL ?>/modules/patients/list.php" class="btn btn-ghost">Cancel</a>
    <button type="submit" class="btn btn-primary" id="submit-btn">
      <i class="fa-solid fa-user-plus"></i> Register Patient
    </button>
  </div>

</div><!-- /.glass-card-elevated -->
</form>

<script>
// Live Patient ID Preview
const deptSelect = document.getElementById('dept-select');
const condSelect = document.getElementById('cond-select');
const preview    = document.getElementById('id-preview');

function updatePreview() {
  const dOpt = deptSelect.options[deptSelect.selectedIndex];
  const cOpt = condSelect.options[condSelect.selectedIndex];
  const dc = dOpt && dOpt.dataset.code ? dOpt.dataset.code : 'DEPT';
  const cc = cOpt && cOpt.dataset.code ? cOpt.dataset.code : 'COND';
  preview.textContent = dc + '-' + cc + '-###';
}

deptSelect.addEventListener('change', updatePreview);
condSelect.addEventListener('change', updatePreview);
updatePreview();

// Submit loading state
document.getElementById('patient-form').addEventListener('submit', function() {
  const btn = document.getElementById('submit-btn');
  btn.innerHTML = '<span class="spinner"></span> Registering...';
  btn.disabled = true;
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
