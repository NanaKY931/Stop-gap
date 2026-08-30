<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['doctor', 'admin']);

$page_title = 'Transfer Record';
$active_nav = 'records';

$record_id = (int)($_GET['id'] ?? 0);
if (!$record_id) { header('Location: ' . BASE_URL . '/modules/records/list.php'); exit(); }

// Load record — must be finalized
$stmt = $pdo->prepare("
    SELECT mr.*, p.first_name AS pt_first, p.last_name AS pt_last, p.patient_id AS pid
    FROM medical_records mr
    JOIN patients p ON mr.patient_id = p.id
    WHERE mr.id = ? AND mr.status = 'finalized'
");
$stmt->execute([$record_id]);
$record = $stmt->fetch();

if (!$record) {
    header('Location: ' . BASE_URL . '/modules/records/list.php?error=' . urlencode('Record not found or not yet finalized.'));
    exit();
}

// Transfer history for this record
$history = $pdo->prepare("
    SELECT rt.*,
           fu.first_name AS from_first, fu.last_name AS from_last, fu.role AS from_role,
           tu.first_name AS to_first,   tu.last_name AS to_last,   tu.role AS to_role,
           td.name AS to_dept_name
    FROM record_transfers rt
    JOIN users fu ON rt.from_user_id = fu.id
    JOIN users tu ON rt.to_user_id   = tu.id
    LEFT JOIN departments td ON rt.to_department_id = td.id
    WHERE rt.record_id = ?
    ORDER BY rt.sent_at DESC
");
$history->execute([$record_id]);
$history = $history->fetchAll();

// All active staff (excluding self)
$staff = $pdo->prepare("
    SELECT u.id, u.first_name, u.last_name, u.role, d.name AS dept_name
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE u.status = 'active' AND u.id != ?
    ORDER BY u.role, u.first_name
");
$staff->execute([$_SESSION['user_id']]);
$staff = $staff->fetchAll();

// Group staff by role
$staff_by_role = [];
foreach ($staff as $s) {
    $staff_by_role[$s['role']][] = $s;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $to_user_id   = (int)($_POST['to_user_id'] ?? 0);
    $priority     = $_POST['priority'] ?? 'routine';
    $notes        = trim($_POST['transfer_notes'] ?? '');

    if (!$to_user_id) {
        $error = 'Please select a recipient.';
    } else {
        // Get recipient's department
        $dept_stmt = $pdo->prepare("SELECT department_id FROM users WHERE id = ?");
        $dept_stmt->execute([$to_user_id]);
        $to_dept = $dept_stmt->fetchColumn();

        $pdo->prepare("
            INSERT INTO record_transfers
            (record_id, from_user_id, to_user_id, to_department_id, transfer_notes, priority, status)
            VALUES (?, ?, ?, ?, ?, ?, 'pending')
        ")->execute([$record_id, $_SESSION['user_id'], $to_user_id, $to_dept ?: null, $notes, $priority]);

        // Update record status to transferred
        $pdo->prepare("UPDATE medical_records SET status = 'transferred', updated_at = NOW() WHERE id = ?")
            ->execute([$record_id]);

        log_activity($pdo, 'TRANSFER_RECORD', 'medical_record', $record_id,
            "Record transferred to user ID $to_user_id (priority: $priority)");

        header('Location: ' . BASE_URL . '/modules/records/list.php?success=' . urlencode('Record transferred successfully.'));
        exit();
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.staff-option {
  display: flex;
  align-items: center;
  gap: var(--space-md);
  padding: var(--space-md);
  background: var(--clr-surface);
  border: 2px solid var(--clr-border);
  border-radius: var(--radius-md);
  cursor: pointer;
  transition: all var(--transition-fast);
  margin-bottom: var(--space-sm);
}
.staff-option:has(input:checked) {
  border-color: var(--clr-primary);
  background: var(--clr-primary-dim);
}
.staff-option input { display: none; }

.staff-avatar-sm {
  width: 36px; height: 36px;
  border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-size: 12px; font-weight: 700;
  color: var(--txt-inverse);
  flex-shrink: 0;
}
.avatar-doctor     { background: linear-gradient(135deg, var(--clr-primary), #00a882); }
.avatar-nurse      { background: linear-gradient(135deg, #f472b6, #ec4899); }
.avatar-pharmacist { background: linear-gradient(135deg, var(--clr-secondary), #3b6fd4); }
.avatar-admin      { background: linear-gradient(135deg, var(--clr-accent), #7c3aed); }

.role-section-label {
  font-size: 11px; font-weight: 700; text-transform: uppercase;
  letter-spacing: 1.2px; color: var(--txt-muted);
  margin: var(--space-md) 0 var(--space-sm);
}

.priority-option {
  flex: 1;
  padding: 10px var(--space-sm);
  border: 2px solid var(--clr-border);
  border-radius: var(--radius-md);
  text-align: center;
  cursor: pointer;
  font-size: 12px; font-weight: 700;
  color: var(--txt-muted);
  transition: all var(--transition-fast);
}
.priority-option input { display: none; }
.priority-option.routine:has(input:checked)  { border-color: var(--clr-info);    color: var(--clr-info);    background: var(--clr-info-dim); }
.priority-option.urgent:has(input:checked)   { border-color: var(--clr-warning); color: var(--clr-warning); background: var(--clr-warning-dim); }
.priority-option.critical:has(input:checked) { border-color: var(--clr-danger);  color: var(--clr-danger);  background: var(--clr-danger-dim); }

.timeline-item {
  display: flex;
  gap: var(--space-md);
  padding-bottom: var(--space-lg);
  position: relative;
}
.timeline-item:not(:last-child)::before {
  content: '';
  position: absolute;
  left: 15px; top: 32px; bottom: 0;
  width: 2px;
  background: var(--clr-border);
}
.timeline-dot {
  width: 32px; height: 32px;
  border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-size: 13px;
  flex-shrink: 0;
  z-index: 1;
}
.dot-pending   { background: var(--clr-warning-dim); color: var(--clr-warning); border: 2px solid rgba(245,158,11,0.3); }
.dot-acknowledged { background: var(--clr-info-dim);    color: var(--clr-info);    border: 2px solid rgba(56,189,248,0.3); }
.dot-completed { background: var(--clr-success-dim); color: var(--clr-success); border: 2px solid rgba(34,197,94,0.3); }
.dot-rejected  { background: var(--clr-danger-dim);  color: var(--clr-danger);  border: 2px solid rgba(239,68,68,0.3); }
</style>

<!-- Page Header -->
<div class="page-header">
  <div class="page-header-left">
    <nav class="breadcrumb">
      <a href="<?= BASE_URL ?>/modules/records/list.php">Records</a>
      <span class="sep">›</span>
      <span class="current">Transfer Record</span>
    </nav>
    <h1>Transfer Medical Record</h1>
    <p>Forward this record to another staff member or department</p>
  </div>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:1fr 360px;gap:var(--space-xl)">

  <!-- LEFT: Transfer Form -->
  <div>
    <!-- Record Summary -->
    <div class="glass-card" style="padding:var(--space-lg);margin-bottom:var(--space-lg)">
      <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:var(--txt-muted);margin-bottom:var(--space-md)">Record Being Transferred</div>
      <div style="display:flex;align-items:center;gap:var(--space-md)">
        <div style="background:var(--clr-info-dim);border-radius:var(--radius-md);padding:var(--space-md);color:var(--clr-info);font-size:20px">
          <i class="fa-solid fa-file-medical"></i>
        </div>
        <div>
          <div style="font-weight:700;font-size:15px"><?= htmlspecialchars($record['title']) ?></div>
          <div style="font-size:13px;color:var(--txt-muted)">
            Patient: <?= htmlspecialchars($record['pt_first'] . ' ' . $record['pt_last']) ?>
            · <span class="patient-id-pill"><?= htmlspecialchars($record['pid']) ?></span>
          </div>
          <div style="font-size:12px;color:var(--txt-muted);margin-top:2px">
            <span class="font-mono"><?= htmlspecialchars($record['record_ref'] ?? '—') ?></span>
            · <?= date('M d, Y', strtotime($record['visit_date'] ?? $record['created_at'])) ?>
          </div>
        </div>
      </div>
    </div>

    <!-- Transfer Form -->
    <form method="POST">
<input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
>
      <div class="glass-card-elevated" style="padding:var(--space-xl)">

        <!-- Priority -->
        <div class="form-group">
          <label class="form-label">Transfer Priority</label>
          <div style="display:flex;gap:var(--space-sm)">
            <label class="priority-option routine">
              <input type="radio" name="priority" value="routine" checked> 🔵 Routine
            </label>
            <label class="priority-option urgent">
              <input type="radio" name="priority" value="urgent"> 🟡 Urgent
            </label>
            <label class="priority-option critical">
              <input type="radio" name="priority" value="critical"> 🔴 Critical
            </label>
          </div>
        </div>

        <!-- Select Recipient -->
        <div class="form-group">
          <label class="form-label">Transfer To *</label>

          <?php if (empty($staff)): ?>
          <div class="alert alert-warning"><i class="fa-solid fa-triangle-exclamation"></i> No other active staff members found.</div>
          <?php else: ?>

          <?php $role_labels = ['doctor'=>'Doctors','nurse'=>'Nurses','pharmacist'=>'Pharmacists','admin'=>'Administrators']; ?>
          <?php foreach (['doctor','nurse','pharmacist','admin'] as $r): ?>
          <?php if (!empty($staff_by_role[$r])): ?>
          <div class="role-section-label"><?= $role_labels[$r] ?></div>
          <?php foreach ($staff_by_role[$r] as $s): ?>
          <label class="staff-option">
            <input type="radio" name="to_user_id" value="<?= $s['id'] ?>">
            <div class="staff-avatar-sm avatar-<?= $s['role'] ?>">
              <?= strtoupper(substr($s['first_name'],0,1).substr($s['last_name'],0,1)) ?>
            </div>
            <div>
              <div style="font-weight:600;font-size:14px">
                <?= $r === 'doctor' ? 'Dr. ' : '' ?><?= htmlspecialchars($s['first_name'] . ' ' . $s['last_name']) ?>
              </div>
              <div style="font-size:12px;color:var(--txt-muted)"><?= ucfirst($s['role']) ?><?= $s['dept_name'] ? ' · ' . htmlspecialchars($s['dept_name']) : '' ?></div>
            </div>
          </label>
          <?php endforeach; ?>
          <?php endif; ?>
          <?php endforeach; ?>

          <?php endif; ?>
        </div>

        <!-- Notes -->
        <div class="form-group">
          <label class="form-label">Transfer Notes</label>
          <textarea name="transfer_notes" class="form-control" rows="3"
            placeholder="Reason for transfer, special instructions, or context for the recipient…"><?= htmlspecialchars($_POST['transfer_notes'] ?? '') ?></textarea>
        </div>

        <div style="display:flex;justify-content:flex-end;gap:var(--space-md);border-top:1px solid var(--clr-border);padding-top:var(--space-lg)">
          <a href="<?= BASE_URL ?>/modules/records/list.php" class="btn btn-ghost">Cancel</a>
          <button type="submit" class="btn btn-primary">
            <i class="fa-solid fa-arrow-right-arrow-left"></i> Transfer Record
          </button>
        </div>
      </div>
    </form>
  </div>

  <!-- RIGHT: Transfer History -->
  <div>
    <div style="font-size:15px;font-weight:700;margin-bottom:var(--space-md)">Transfer History</div>
    <div class="glass-card" style="padding:var(--space-lg)">
      <?php if (empty($history)): ?>
      <div style="text-align:center;color:var(--txt-muted);padding:var(--space-xl) 0;font-size:13px">
        <i class="fa-solid fa-clock-rotate-left" style="font-size:28px;opacity:0.2;display:block;margin-bottom:var(--space-md)"></i>
        No transfer history yet.
      </div>
      <?php else: ?>
      <?php foreach ($history as $h):
        $dot_cls = 'dot-' . $h['status'];
        $dot_icon = ['pending'=>'fa-clock','acknowledged'=>'fa-eye','completed'=>'fa-check','rejected'=>'fa-xmark'][$h['status']] ?? 'fa-circle';
      ?>
      <div class="timeline-item">
        <div class="timeline-dot <?= $dot_cls ?>"><i class="fa-solid <?= $dot_icon ?>"></i></div>
        <div style="flex:1;min-width:0">
          <div style="font-size:13px;font-weight:600">
            <?= htmlspecialchars($h['from_first'] . ' ' . $h['from_last']) ?>
            <span style="color:var(--txt-muted);font-weight:400"> → </span>
            <?= htmlspecialchars($h['to_first'] . ' ' . $h['to_last']) ?>
          </div>
          <div style="font-size:12px;color:var(--txt-muted)">
            <?= ucfirst($h['to_role']) ?><?= $h['to_dept_name'] ? ' · ' . htmlspecialchars($h['to_dept_name']) : '' ?>
          </div>
          <?php $priority_color = ['routine'=>'var(--clr-info)','urgent'=>'var(--clr-warning)','critical'=>'var(--clr-danger)'][$h['priority']]; ?>
          <div style="font-size:11px;margin-top:4px">
            <span style="color:<?= $priority_color ?>;font-weight:600;text-transform:uppercase"><?= $h['priority'] ?></span>
            · <span class="badge badge-<?= ['pending'=>'warning','acknowledged'=>'info','completed'=>'success','rejected'=>'danger'][$h['status']] ?? 'muted' ?>"><?= ucfirst($h['status']) ?></span>
          </div>
          <?php if ($h['transfer_notes']): ?>
          <div style="font-size:12px;color:var(--txt-secondary);margin-top:4px;font-style:italic">"<?= htmlspecialchars($h['transfer_notes']) ?>"</div>
          <?php endif; ?>
          <div style="font-size:11px;color:var(--txt-muted);margin-top:4px"><?= date('M d, Y H:i', strtotime($h['sent_at'])) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
