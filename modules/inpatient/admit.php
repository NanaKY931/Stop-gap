<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['doctor']);

$page_title = 'Admit Patient';
$active_nav = 'wards';

// 1. Fetch unadmitted patients
$patients = $pdo->query("
    SELECT p.id, p.patient_id, p.first_name, p.last_name 
    FROM patients p
    WHERE p.id NOT IN (
        SELECT patient_id FROM admissions WHERE status = 'admitted'
    )
    ORDER BY p.first_name
")->fetchAll();

// 2. Fetch wards
$wards = $pdo->query("SELECT id, name FROM wards ORDER BY name")->fetchAll();

// 3. Fetch available beds (for JS filtering)
$beds = $pdo->query("SELECT id, ward_id, bed_number FROM beds WHERE status = 'available' ORDER BY bed_number")->fetchAll();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $patient_id = (int)$_POST['patient_id'];
    $ward_id = (int)$_POST['ward_id'];
    $bed_id = (int)$_POST['bed_id'];
    $notes = trim($_POST['notes'] ?? '');

    if (!$patient_id || !$ward_id || !$bed_id) {
        $error = "Please fill all required fields.";
    } else {
        try {
            $pdo->beginTransaction();
            
            // Acquire an exclusive row lock on the bed
            $lock_stmt = $pdo->prepare("SELECT status FROM beds WHERE id = ? FOR UPDATE");
            $lock_stmt->execute([$bed_id]);
            $current_status = $lock_stmt->fetchColumn();

            if ($current_status !== 'available') {
                throw new Exception("This bed is no longer available.");
            }

            // Insert Admission
            $stmt = $pdo->prepare("
                INSERT INTO admissions (patient_id, bed_id, admitted_by, admission_date, status, notes)
                VALUES (?, ?, ?, NOW(), 'admitted', ?)
            ");
            $stmt->execute([$patient_id, $bed_id, $_SESSION['user_id'], $notes]);
            $admission_id = $pdo->lastInsertId();

            // Update Bed Status
            $pdo->prepare("UPDATE beds SET status = 'occupied' WHERE id = ?")->execute([$bed_id]);

            log_activity($pdo, 'ADMIT_PATIENT', 'admissions', $admission_id, "Admitted patient ID $patient_id to bed ID $bed_id");

            $pdo->commit();
            header('Location: ' . BASE_URL . '/modules/inpatient/wards.php?success=Patient+admitted+successfully');
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Admission failed: " . $e->getMessage();
        }
    }
}

$preselect_ward = (int)($_GET['ward_id'] ?? 0);
$preselect_bed = (int)($_GET['bed_id'] ?? 0);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div class="page-header-left">
    <nav class="breadcrumb">
      <a href="<?= BASE_URL ?>/modules/inpatient/wards.php">Wards</a>
      <span class="sep">›</span>
      <span class="current">Admit Patient</span>
    </nav>
    <h1>Admit Patient to Ward</h1>
    <p>Assign a patient to an available bed in a facility ward.</p>
  </div>
</div>

<form method="POST" class="glass-card-elevated" style="padding:var(--space-2xl); max-width:600px">
  <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">

  <?php if ($error): ?>
  <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <div class="form-group">
    <label class="form-label">Select Patient *</label>
    <select name="patient_id" class="form-control" required>
      <option value="">-- Choose unadmitted patient --</option>
      <?php foreach ($patients as $p): ?>
      <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['patient_id'] . ' — ' . $p['first_name'] . ' ' . $p['last_name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="form-group">
    <label class="form-label">Select Ward *</label>
    <select name="ward_id" id="ward_select" class="form-control" required onchange="filterBeds()">
      <option value="">-- Choose ward --</option>
      <?php foreach ($wards as $w): ?>
      <option value="<?= $w['id'] ?>" <?= $preselect_ward === $w['id'] ? 'selected' : '' ?>><?= htmlspecialchars($w['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="form-group">
    <label class="form-label">Select Bed *</label>
    <select name="bed_id" id="bed_select" class="form-control" required>
      <option value="">-- Choose bed --</option>
    </select>
  </div>

  <div class="form-group">
    <label class="form-label">Admission Notes (Optional)</label>
    <textarea name="notes" class="form-control" rows="3" placeholder="Reason for admission, special instructions, etc."></textarea>
  </div>

  <button type="submit" class="btn btn-primary" style="width:100%"><i class="fa-solid fa-bed-pulse"></i> Complete Admission</button>
</form>

<script>
const allBeds = <?= json_encode($beds) ?>;
const preselectBed = <?= $preselect_bed ?>;

function filterBeds() {
    const wardId = parseInt(document.getElementById('ward_select').value);
    const bedSelect = document.getElementById('bed_select');
    
    bedSelect.innerHTML = '<option value="">-- Choose bed --</option>';
    
    if (!wardId) return;

    const available = allBeds.filter(b => b.ward_id === wardId);
    
    if (available.length === 0) {
        bedSelect.innerHTML = '<option value="">-- No beds available in this ward --</option>';
        return;
    }

    available.forEach(b => {
        const opt = document.createElement('option');
        opt.value = b.id;
        opt.textContent = 'Bed ' + b.bed_number;
        if (b.id === preselectBed) opt.selected = true;
        bedSelect.appendChild(opt);
    });
}

// Init on load
filterBeds();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
