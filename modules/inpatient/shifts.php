<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['nurse','admin']);

$page_title = 'Nursing Shifts';
$active_nav = 'shifts';

$error = '';
$success = '';

// Handle Shift Creation (Admin Only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'assign_shift' && has_role(['admin'])) {
    verify_csrf();
    $nurse_id = (int)$_POST['nurse_id'];
    $ward_id = (int)$_POST['ward_id'];
    $date = $_POST['shift_date'];
    $type = $_POST['shift_type'];

    try {
        $pdo->prepare("INSERT INTO nurse_shifts (nurse_id, ward_id, shift_date, shift_type) VALUES (?, ?, ?, ?)")
            ->execute([$nurse_id, $ward_id, $date, $type]);
        $success = "Shift assigned successfully.";
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) { // Unique constraint violation
            $error = "This nurse is already assigned to a shift on this date and time.";
        } else {
            $error = "Failed to assign shift: " . $e->getMessage();
        }
    }
}

// Handle Shift Handover Logging (Nurse)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'log_handover') {
    verify_csrf();
    $shift_id = (int)$_POST['shift_id'];
    $patient_id = (int)$_POST['patient_id'];
    $notes = trim($_POST['notes'] ?? '');
    
    $vitals = json_encode([
        'bp' => $_POST['bp'] ?? '',
        'pulse' => $_POST['pulse'] ?? '',
        'temp' => $_POST['temp'] ?? '',
        'spo2' => $_POST['spo2'] ?? ''
    ]);

    try {
        $pdo->prepare("INSERT INTO shift_handovers (shift_id, patient_id, vitals_summary, notes) VALUES (?, ?, ?, ?)")
            ->execute([$shift_id, $patient_id, $vitals, $notes]);
        $success = "Handover logged for patient.";
    } catch (Exception $e) {
        $error = "Failed to log handover: " . $e->getMessage();
    }
}

// Fetch upcoming shifts (next 7 days)
$shifts_stmt = $pdo->prepare("
    SELECT ns.*, u.first_name, u.last_name, w.name AS ward_name
    FROM nurse_shifts ns
    JOIN users u ON ns.nurse_id = u.id
    JOIN wards w ON ns.ward_id = w.id
    WHERE ns.shift_date >= CURDATE()
    ORDER BY ns.shift_date ASC, ns.shift_type ASC
");
$shifts_stmt->execute();
$upcoming_shifts = $shifts_stmt->fetchAll();

// Find active shift for current nurse (Today)
$active_shift = null;
$ward_patients = [];
if ($_SESSION['role'] === 'nurse') {
    $stmt = $pdo->prepare("
        SELECT ns.*, w.name AS ward_name
        FROM nurse_shifts ns
        JOIN wards w ON ns.ward_id = w.id
        WHERE ns.nurse_id = ? AND ns.shift_date = CURDATE()
        LIMIT 1
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $active_shift = $stmt->fetch();

    if ($active_shift) {
        // Fetch patients currently admitted to this ward
        $pts = $pdo->prepare("
            SELECT a.id AS admission_id, a.patient_id, p.patient_id AS pt_ref, p.first_name, p.last_name, b.bed_number,
                   (SELECT COUNT(*) FROM shift_handovers WHERE shift_id = ? AND patient_id = a.patient_id) as handed_over
            FROM admissions a
            JOIN patients p ON a.patient_id = p.id
            JOIN beds b ON a.bed_id = b.id
            WHERE b.ward_id = ? AND a.status = 'admitted'
            ORDER BY b.bed_number
        ");
        $pts->execute([$active_shift['id'], $active_shift['ward_id']]);
        $ward_patients = $pts->fetchAll();
    }
}

// Data for Admin Dropdowns
$nurses = [];
$wards = [];
if (has_role(['admin'])) {
    $nurses = $pdo->query("SELECT id, first_name, last_name FROM users WHERE role = 'nurse' ORDER BY first_name")->fetchAll();
    $wards = $pdo->query("SELECT id, name FROM wards ORDER BY name")->fetchAll();
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div class="page-header-left">
    <h1>Nursing Shifts & Handovers</h1>
    <p>Manage shift rosters and continuous care logs.</p>
  </div>
  <?php if (has_role(['admin'])): ?>
  <div class="page-header-right">
    <button class="btn btn-primary" onclick="openModal('assignShiftModal')"><i class="fa-solid fa-calendar-plus"></i> Assign Shift</button>
  </div>
  <?php endif; ?>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>
<?php if ($success): ?>
<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($success) ?></div>
<?php endif; ?>


<?php if ($_SESSION['role'] === 'nurse'): ?>
  <?php if ($active_shift): ?>
    <div class="glass-card" style="border-left: 4px solid var(--clr-primary); margin-bottom:var(--space-2xl)">
      <h2 style="font-size:20px; color:var(--clr-primary); margin-bottom:var(--space-md)">
        <i class="fa-solid fa-user-nurse"></i> Active Shift: <?= htmlspecialchars($active_shift['ward_name']) ?> (<?= ucfirst($active_shift['shift_type']) ?>)
      </h2>
      <p style="color:var(--txt-secondary); margin-bottom:var(--space-xl)">You are currently assigned to this ward. Log your handovers before your shift ends.</p>
      
      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th>Bed</th>
              <th>Patient</th>
              <th>ID</th>
              <th>Status</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($ward_patients as $p): ?>
            <tr>
              <td style="font-weight:700"><?= htmlspecialchars($p['bed_number']) ?></td>
              <td><?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name']) ?></td>
              <td><span class="patient-id-pill"><?= htmlspecialchars($p['pt_ref']) ?></span></td>
              <td>
                <?php if ($p['handed_over'] > 0): ?>
                  <span class="badge badge-success"><i class="fa-solid fa-check"></i> Logged</span>
                <?php else: ?>
                  <span class="badge badge-warning"><i class="fa-solid fa-clock"></i> Pending</span>
                <?php endif; ?>
              </td>
              <td>
                <button class="btn btn-sm btn-ghost" onclick="openHandoverModal(<?= $active_shift['id'] ?>, <?= $p['patient_id'] ?>, '<?= addslashes(htmlspecialchars($p['first_name'].' '.$p['last_name'])) ?>', '<?= $p['bed_number'] ?>')">
                  <i class="fa-solid fa-notes-medical"></i> <?= $p['handed_over'] > 0 ? 'Update Log' : 'Log Vitals' ?>
                </button>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($ward_patients)): ?>
            <tr><td colspan="5" class="text-center text-muted">No patients currently admitted to this ward.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php else: ?>
    <div class="glass-card" style="margin-bottom:var(--space-2xl); text-align:center; padding:var(--space-3xl)">
      <i class="fa-solid fa-mug-hot" style="font-size:48px; color:var(--txt-muted); margin-bottom:var(--space-md)"></i>
      <h3>No Active Shift Today</h3>
      <p class="text-muted">You are not scheduled for a shift today. Enjoy your day off!</p>
    </div>
  <?php endif; ?>
<?php endif; ?>


<!-- Upcoming Shifts Roster (Visible to all) -->
<div class="glass-card-elevated" style="padding:var(--space-xl)">
  <h3 style="margin-bottom:var(--space-lg)"><i class="fa-solid fa-calendar-days" style="color:var(--clr-primary)"></i> Upcoming Roster (Next 7 Days)</h3>
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>Date</th>
          <th>Shift</th>
          <th>Ward</th>
          <th>Nurse</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($upcoming_shifts as $s): ?>
        <tr>
          <td><?= date('M d, Y', strtotime($s['shift_date'])) ?></td>
          <td>
            <?php
              $color = 'var(--txt-muted)';
              if ($s['shift_type'] === 'morning') $color = 'var(--clr-warning)';
              if ($s['shift_type'] === 'evening') $color = 'var(--clr-primary)';
              if ($s['shift_type'] === 'night') $color = '#8b5cf6';
            ?>
            <span class="badge" style="background:<?= $color ?>20; color:<?= $color ?>; border-color:<?= $color ?>40">
              <?= ucfirst($s['shift_type']) ?>
            </span>
          </td>
          <td style="font-weight:600"><?= htmlspecialchars($s['ward_name']) ?></td>
          <td><?= htmlspecialchars($s['first_name'] . ' ' . $s['last_name']) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($upcoming_shifts)): ?>
        <tr><td colspan="4" class="text-center text-muted">No upcoming shifts scheduled.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>


<!-- Modals -->
<?php if (has_role(['admin'])): ?>
<div class="modal-overlay" id="assignShiftModal">
  <div class="modal">
    <div class="modal-header">
      <h2>Assign Nurse Shift</h2>
      <button type="button" class="modal-close" onclick="closeModal('assignShiftModal')"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <form method="POST">
      <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="assign_shift">
      
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Select Nurse</label>
          <select name="nurse_id" class="form-control" required>
            <?php foreach ($nurses as $n): ?>
            <option value="<?= $n['id'] ?>"><?= htmlspecialchars($n['first_name'] . ' ' . $n['last_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Select Ward</label>
          <select name="ward_id" class="form-control" required>
            <?php foreach ($wards as $w): ?>
            <option value="<?= $w['id'] ?>"><?= htmlspecialchars($w['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Date</label>
          <input type="date" name="shift_date" class="form-control" value="<?= date('Y-m-d') ?>" required min="<?= date('Y-m-d') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Shift Type</label>
          <select name="shift_type" class="form-control" required>
            <option value="morning">Morning (06:00 - 14:00)</option>
            <option value="evening">Evening (14:00 - 22:00)</option>
            <option value="night">Night (22:00 - 06:00)</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('assignShiftModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Assign Shift</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($_SESSION['role'] === 'nurse'): ?>
<div class="modal-overlay" id="handoverModal">
  <div class="modal" style="max-width:500px">
    <div class="modal-header">
      <h2>Log Shift Handover</h2>
      <button type="button" class="modal-close" onclick="closeModal('handoverModal')"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <form method="POST">
      <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="log_handover">
      <input type="hidden" name="shift_id" id="ho_shift_id">
      <input type="hidden" name="patient_id" id="ho_patient_id">
      
      <div class="modal-body">
        <div style="margin-bottom:var(--space-lg); padding-bottom:var(--space-md); border-bottom:1px solid var(--clr-border)">
          <div style="font-weight:700; color:var(--clr-primary)" id="ho_patient_name"></div>
          <div class="text-sm text-muted" id="ho_bed_num"></div>
        </div>

        <h4 style="margin-bottom:var(--space-sm); font-size:13px">End of Shift Vitals</h4>
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:var(--space-md); margin-bottom:var(--space-lg)">
          <div>
            <label class="form-label">BP (mmHg)</label>
            <input type="text" name="bp" class="form-control" placeholder="120/80">
          </div>
          <div>
            <label class="form-label">Pulse (bpm)</label>
            <input type="number" name="pulse" class="form-control" placeholder="72">
          </div>
          <div>
            <label class="form-label">Temp (°C)</label>
            <input type="number" step="0.1" name="temp" class="form-control" placeholder="36.5">
          </div>
          <div>
            <label class="form-label">SpO2 (%)</label>
            <input type="number" name="spo2" class="form-control" placeholder="98">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Handover Notes</label>
          <textarea name="notes" class="form-control" rows="4" placeholder="Observation notes for the incoming shift nurse..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('handoverModal')">Cancel</button>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Save Log</button>
      </div>
    </form>
  </div>
</div>

<script>
function openHandoverModal(shiftId, patientId, ptName, bedNum) {
    document.getElementById('ho_shift_id').value = shiftId;
    document.getElementById('ho_patient_id').value = patientId;
    document.getElementById('ho_patient_name').innerText = ptName;
    document.getElementById('ho_bed_num').innerText = 'Bed ' + bedNum;
    openModal('handoverModal');
}
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
