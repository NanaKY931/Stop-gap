<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['doctor','nurse','admin']);

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: ' . BASE_URL . '/modules/patients/list.php'); exit(); }

// Load patient
$stmt = $pdo->prepare("
    SELECT p.*,
           d.name  AS dept_name,  d.code  AS dept_code,
           cc.name AS cond_name,  cc.code AS cond_code,
           u.first_name AS reg_first, u.last_name AS reg_last
    FROM patients p
    LEFT JOIN departments d        ON p.department_id       = d.id
    LEFT JOIN conditions_catalog cc ON p.primary_condition_id = cc.id
    LEFT JOIN users u               ON p.registered_by        = u.id
    WHERE p.id = ?
");
$stmt->execute([$id]);
$pt = $stmt->fetch();

if (!$pt) { header('Location: ' . BASE_URL . '/modules/patients/list.php?error=Patient+not+found'); exit(); }

// Medical records
$records = $pdo->prepare("
    SELECT mr.*, u.first_name AS doc_first, u.last_name AS doc_last
    FROM medical_records mr
    JOIN users u ON mr.created_by = u.id
    WHERE mr.patient_id = ?
    ORDER BY mr.created_at DESC
");
$records->execute([$id]);
$records = $records->fetchAll();

// Prescriptions
$rxs = $pdo->prepare("
    SELECT pr.*,
           u.first_name AS doc_first, u.last_name AS doc_last,
           (SELECT COUNT(*) FROM prescription_items WHERE prescription_id = pr.id) AS item_count
    FROM prescriptions pr
    JOIN users u ON pr.prescribed_by = u.id
    WHERE pr.patient_id = ?
    ORDER BY pr.created_at DESC
");
$rxs->execute([$id]);
$rxs = $rxs->fetchAll();

// Invoices
$invoices = $pdo->prepare("
    SELECT * FROM invoices WHERE patient_id = ? ORDER BY created_at DESC
");
$invoices->execute([$id]);
$invoices = $invoices->fetchAll();

// Vitals trend (last 5)
$stmt = $pdo->prepare("SELECT created_at, vitals FROM medical_records WHERE patient_id = ? AND vitals IS NOT NULL AND vitals != '{}' ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$id]);
$raw_vitals = array_reverse($stmt->fetchAll());
$v_labels = []; $v_sys = []; $v_dia = []; $v_pulse = [];
foreach ($raw_vitals as $r) {
    $v = json_decode($r['vitals'], true);
    if (!$v) continue;
    $v_labels[] = date('M d', strtotime($r['created_at']));
    $bp = explode('/', $v['bp'] ?? '0/0');
    $v_sys[] = (int)($bp[0] ?? 0);
    $v_dia[] = (int)($bp[1] ?? 0);
    $v_pulse[] = (int)($v['pulse'] ?? 0);
}

// Check if currently admitted
$admission_stmt = $pdo->prepare("
    SELECT a.*, w.name AS ward_name, b.bed_number 
    FROM admissions a
    JOIN beds b ON a.bed_id = b.id
    JOIN wards w ON b.ward_id = w.id
    WHERE a.patient_id = ? AND a.status = 'admitted'
");
$admission_stmt->execute([$id]);
$current_admission = $admission_stmt->fetch();

$age = date_diff(date_create($pt['date_of_birth']), date_create('today'))->y;
$page_title = $pt['first_name'] . ' ' . $pt['last_name'];
$active_nav = 'patients';

$is_new = isset($_GET['new']);
require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.patient-hero {
  background: linear-gradient(135deg, rgba(0,212,170,0.08) 0%, rgba(79,142,247,0.06) 100%);
  border: 1px solid rgba(0,212,170,0.15);
  border-radius: var(--radius-xl);
  padding: var(--space-xl) var(--space-2xl);
  display: flex;
  align-items: center;
  gap: var(--space-xl);
  margin-bottom: var(--space-xl);
  flex-wrap: wrap;
}

.patient-avatar-lg {
  width: 80px; height: 80px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--clr-primary), var(--clr-secondary));
  display: flex; align-items: center; justify-content: center;
  font-size: 28px; font-weight: 800;
  color: var(--txt-inverse);
  flex-shrink: 0;
  box-shadow: 0 0 32px rgba(0,212,170,0.3);
}

.patient-hero-info { flex: 1; min-width: 0; }
.patient-hero-info h1 { font-size: 26px; font-weight: 800; margin-bottom: 6px; letter-spacing: -0.5px; }
.patient-hero-meta { display: flex; flex-wrap: wrap; gap: var(--space-md); margin-top: var(--space-sm); }
.patient-hero-meta span { display: flex; align-items: center; gap: 6px; font-size: 13px; color: var(--txt-secondary); }
.patient-hero-meta i { color: var(--clr-primary); }

.patient-hero-actions { display: flex; gap: var(--space-sm); flex-wrap: wrap; }

.info-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: var(--space-lg);
  margin-bottom: var(--space-xl);
}

.info-card { padding: var(--space-lg); }

.info-card-title {
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 1.2px;
  color: var(--clr-primary);
  margin-bottom: var(--space-md);
  display: flex;
  align-items: center;
  gap: var(--space-sm);
}

.info-row {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  padding: 8px 0;
  border-bottom: 1px solid var(--clr-border);
  font-size: 13px;
  gap: var(--space-md);
}
.info-row:last-child { border-bottom: none; }
.info-label { color: var(--txt-muted); flex-shrink: 0; width: 130px; }
.info-value { color: var(--txt-primary); font-weight: 500; text-align: right; word-break: break-word; }

.allergy-tag {
  display: inline-flex; align-items: center; gap: 4px;
  background: var(--clr-danger-dim); color: var(--clr-danger);
  border: 1px solid rgba(239,68,68,0.25);
  border-radius: var(--radius-full);
  padding: 2px 10px; font-size: 11px; font-weight: 600;
  margin: 2px;
}

.empty-tab {
  padding: var(--space-3xl);
  text-align: center;
  color: var(--txt-muted);
}
.empty-tab i { font-size: 40px; opacity: 0.2; display: block; margin-bottom: var(--space-md); }
.empty-tab p { font-size: 14px; }
</style>

<?php if ($is_new): ?>
<div class="alert alert-success">
  <i class="fa-solid fa-circle-check"></i>
  Patient <strong><?= htmlspecialchars($pt['patient_id']) ?></strong> — <?= htmlspecialchars($pt['first_name'] . ' ' . $pt['last_name']) ?> registered successfully!
  <span class="alert-close" onclick="this.parentElement.remove()">×</span>
</div>
<?php endif; ?>

<!-- Breadcrumb -->
<nav class="breadcrumb">
  <a href="<?= BASE_URL ?>/modules/patients/list.php">Patients</a>
  <span class="sep">›</span>
  <span class="current"><?= htmlspecialchars($pt['first_name'] . ' ' . $pt['last_name']) ?></span>
</nav>

<?php if ($current_admission): ?>
<div class="alert alert-warning" style="background:var(--clr-primary-dim); border-color:var(--clr-primary); color:var(--clr-primary)">
  <i class="fa-solid fa-bed-pulse" style="font-size:18px"></i>
  <div>
    <strong>Currently Admitted:</strong> Patient is in <strong><?= htmlspecialchars($current_admission['ward_name']) ?></strong> (Bed <?= htmlspecialchars($current_admission['bed_number']) ?>) 
    since <?= date('M d, H:i', strtotime($current_admission['admission_date'])) ?>.
  </div>
</div>
<?php endif; ?>

<!-- Patient Hero Banner -->
<div class="patient-hero">
  <div class="patient-avatar-lg">
    <?= strtoupper(substr($pt['first_name'],0,1) . substr($pt['last_name'],0,1)) ?>
  </div>

  <div class="patient-hero-info">
    <h1><?= htmlspecialchars($pt['first_name'] . ' ' . $pt['last_name']) ?></h1>
    <span class="patient-id-pill" style="font-size:13px"><?= htmlspecialchars($pt['patient_id']) ?></span>
    <div class="patient-hero-meta">
      <span><i class="fa-solid fa-cake-candles"></i> <?= $age ?> years old · <?= date('M d, Y', strtotime($pt['date_of_birth'])) ?></span>
      <span><i class="fa-solid fa-venus-mars"></i> <?= ucfirst($pt['gender']) ?></span>
      <span><i class="fa-solid fa-droplet"></i> <?= $pt['blood_type'] ?></span>
      <?php if ($pt['dept_name']): ?>
      <span><i class="fa-solid fa-hospital"></i> <?= htmlspecialchars($pt['dept_name']) ?></span>
      <?php endif; ?>
      <?php if ($pt['cond_name']): ?>
      <span><i class="fa-solid fa-stethoscope"></i> <?= htmlspecialchars($pt['cond_name']) ?></span>
      <?php endif; ?>
      <?php if ($pt['phone']): ?>
      <span><i class="fa-solid fa-phone"></i> <?= htmlspecialchars($pt['phone']) ?></span>
      <?php endif; ?>
    </div>
  </div>

  <div class="patient-hero-actions">
    <?php if (has_role(['doctor'])): ?>
      <?php if ($current_admission): ?>
        <a href="<?= BASE_URL ?>/modules/inpatient/discharge.php?admission_id=<?= $current_admission['id'] ?>" class="btn btn-danger btn-sm">
          <i class="fa-solid fa-person-walking-arrow-right"></i> Discharge
        </a>
      <?php else: ?>
        <a href="<?= BASE_URL ?>/modules/inpatient/admit.php?patient_id=<?= $pt['id'] ?>" class="btn btn-warning btn-sm" style="background:#eab308; color:#fff; border-color:#eab308">
          <i class="fa-solid fa-bed"></i> Admit
        </a>
      <?php endif; ?>
    <?php endif; ?>
    <?php if (has_role(['doctor','admin'])): ?>
    <a href="<?= BASE_URL ?>/modules/records/create.php?patient_id=<?= $pt['id'] ?>" class="btn btn-primary btn-sm">
      <i class="fa-solid fa-file-circle-plus"></i> New Record
    </a>
    <a href="<?= BASE_URL ?>/modules/prescriptions/create.php?patient_id=<?= $pt['id'] ?>" class="btn btn-secondary btn-sm">
      <i class="fa-solid fa-prescription"></i> Prescribe
    </a>
    <a href="<?= BASE_URL ?>/modules/patients/edit.php?id=<?= $pt['id'] ?>" class="btn btn-ghost btn-sm">
      <i class="fa-solid fa-pen"></i> Edit
    </a>
    <?php endif; ?>
  </div>
</div>

<!-- Info Cards -->
<div class="info-grid">

  <!-- Personal Info -->
  <div class="glass-card info-card">
    <div class="info-card-title"><i class="fa-solid fa-user"></i> Personal Details</div>
    <div class="info-row"><span class="info-label">Full Name</span><span class="info-value"><?= htmlspecialchars($pt['first_name'] . ' ' . $pt['last_name']) ?></span></div>
    <div class="info-row"><span class="info-label">Date of Birth</span><span class="info-value"><?= date('M d, Y', strtotime($pt['date_of_birth'])) ?> (<?= $age ?>y)</span></div>
    <div class="info-row"><span class="info-label">Gender</span><span class="info-value"><?= ucfirst($pt['gender']) ?></span></div>
    <div class="info-row"><span class="info-label">Blood Type</span><span class="info-value"><?= $pt['blood_type'] ?></span></div>
    <div class="info-row"><span class="info-label">Nationality</span><span class="info-value"><?= htmlspecialchars($pt['nationality'] ?: '—') ?></span></div>
    <div class="info-row"><span class="info-label">Phone</span><span class="info-value"><?= htmlspecialchars($pt['phone'] ?: '—') ?></span></div>
    <div class="info-row"><span class="info-label">Email</span><span class="info-value"><?= htmlspecialchars($pt['email'] ?: '—') ?></span></div>
    <div class="info-row"><span class="info-label">Address</span><span class="info-value"><?= htmlspecialchars($pt['address'] ?: '—') ?></span></div>
  </div>

  <!-- Medical Info -->
  <div class="glass-card info-card">
    <div class="info-card-title"><i class="fa-solid fa-stethoscope"></i> Medical Background</div>
    <div class="info-row"><span class="info-label">Department</span><span class="info-value"><?= htmlspecialchars($pt['dept_name'] ?: '—') ?></span></div>
    <div class="info-row"><span class="info-label">Primary Condition</span><span class="info-value"><?= htmlspecialchars($pt['cond_name'] ?: '—') ?></span></div>
    <div class="info-row">
      <span class="info-label">Allergies</span>
      <span class="info-value">
        <?php if ($pt['allergies']): ?>
          <?php foreach (array_filter(array_map('trim', explode(',', $pt['allergies']))) as $a): ?>
          <span class="allergy-tag"><i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($a) ?></span>
          <?php endforeach; ?>
        <?php else: echo '<span style="color:var(--clr-success)">None on record</span>'; endif; ?>
      </span>
    </div>
    <div class="info-row"><span class="info-label">Chronic Conditions</span><span class="info-value"><?= htmlspecialchars($pt['chronic_conditions'] ?: '—') ?></span></div>
    <div class="info-row"><span class="info-label">Current Medications</span><span class="info-value"><?= htmlspecialchars($pt['current_medications'] ?: '—') ?></span></div>
    <div class="info-row"><span class="info-label">Registered By</span><span class="info-value"><?= htmlspecialchars($pt['reg_first'] . ' ' . $pt['reg_last']) ?></span></div>
    <div class="info-row"><span class="info-label">Registered On</span><span class="info-value"><?= date('M d, Y H:i', strtotime($pt['created_at'])) ?></span></div>
  </div>

  <!-- Emergency Contact -->
  <div class="glass-card info-card">
    <div class="info-card-title"><i class="fa-solid fa-phone-volume"></i> Emergency Contact</div>
    <?php if ($pt['emergency_contact_name']): ?>
    <div class="info-row"><span class="info-label">Name</span><span class="info-value"><?= htmlspecialchars($pt['emergency_contact_name']) ?></span></div>
    <div class="info-row"><span class="info-label">Phone</span><span class="info-value"><?= htmlspecialchars($pt['emergency_contact_phone'] ?: '—') ?></span></div>
    <div class="info-row"><span class="info-label">Relationship</span><span class="info-value"><?= htmlspecialchars($pt['emergency_contact_relation'] ?: '—') ?></span></div>
    <?php else: ?>
    <div style="color:var(--txt-muted);font-size:13px;padding:var(--space-md) 0">No emergency contact on file.</div>
    <?php endif; ?>

    <div class="info-card-title" style="margin-top:var(--space-lg)"><i class="fa-solid fa-shield-heart"></i> Insurance</div>
    <?php if ($pt['insurance_provider']): ?>
    <div class="info-row"><span class="info-label">Provider</span><span class="info-value"><?= htmlspecialchars($pt['insurance_provider']) ?></span></div>
    <div class="info-row"><span class="info-label">Card / Policy ID</span><span class="info-value"><?= htmlspecialchars($pt['insurance_id'] ?: '—') ?></span></div>
    <div class="info-row"><span class="info-label">Expiry</span>
      <span class="info-value">
        <?php if ($pt['insurance_expiry']):
          $exp = strtotime($pt['insurance_expiry']);
          $expired = $exp < time();
        ?>
          <span style="color:<?= $expired ? 'var(--clr-danger)' : 'var(--clr-success)' ?>">
            <?= date('M d, Y', $exp) ?> <?= $expired ? '(Expired)' : '' ?>
          </span>
        <?php else: echo '—'; endif; ?>
      </span>
    </div>
    <?php else: ?>
    <div style="color:var(--txt-muted);font-size:13px;padding:var(--space-md) 0">Self-pay — no insurance registered.</div>
    <?php endif; ?>
  </div>
  </div>
  <!-- Vitals Sparklines -->
  <?php if (count($v_labels) > 1): ?>
  <div class="glass-card info-card">
    <div class="info-card-title"><i class="fa-solid fa-chart-area"></i> Vitals Trend</div>
    <div style="position:relative; height:80px; margin-bottom:10px;">
      <span style="position:absolute; top:-5px; right:0; font-size:10px; color:var(--txt-muted)">BP (mmHg)</span>
      <canvas id="spark-bp"></canvas>
    </div>
    <div style="position:relative; height:60px;">
      <span style="position:absolute; top:-5px; right:0; font-size:10px; color:var(--txt-muted)">Heart Rate</span>
      <canvas id="spark-hr"></canvas>
    </div>
  </div>
  <?php endif; ?>

</div>

<!-- Tabbed History -->
<div class="glass-card" style="overflow:hidden">
  <div class="tabs" style="padding:0 var(--space-lg);margin-bottom:0;border-bottom:1px solid var(--clr-border)">
    <button class="tab-btn active" data-tab="tab-records">
      <i class="fa-solid fa-file-medical"></i> Records (<?= count($records) ?>)
    </button>
    <button class="tab-btn" data-tab="tab-rx">
      <i class="fa-solid fa-prescription-bottle-medical"></i> Prescriptions (<?= count($rxs) ?>)
    </button>
    <button class="tab-btn" data-tab="tab-billing">
      <i class="fa-solid fa-file-invoice-dollar"></i> Billing (<?= count($invoices) ?>)
    </button>
  </div>

  <!-- Records Tab -->
  <div id="tab-records" class="tab-content active" style="padding:var(--space-lg)">
    <?php if (empty($records)): ?>
    <div class="empty-tab">
      <i class="fa-solid fa-file-medical"></i>
      <p>No medical records yet.</p>
      <?php if (has_role(['doctor','admin'])): ?>
      <a href="<?= BASE_URL ?>/modules/records/create.php?patient_id=<?= $pt['id'] ?>" class="btn btn-primary btn-sm" style="margin-top:var(--space-md)">
        <i class="fa-solid fa-plus"></i> Create First Record
      </a>
      <?php endif; ?>
    </div>
    <?php else: ?>
    <table class="data-table">
      <thead>
        <tr><th>Date</th><th>Title</th><th>Visit Type</th><th>Doctor</th><th>Status</th><th></th></tr>
      </thead>
      <tbody>
        <?php foreach ($records as $rec):
          $sc = ['draft'=>'muted','finalized'=>'success','transferred'=>'info','archived'=>'warning'][$rec['status']] ?? 'muted';
        ?>
        <tr>
          <td class="text-sm text-muted"><?= date('M d, Y', strtotime($rec['created_at'])) ?></td>
          <td><strong><?= htmlspecialchars($rec['title']) ?></strong><div class="cell-muted"><?= htmlspecialchars($rec['diagnosis'] ? substr($rec['diagnosis'],0,60).'…' : '') ?></div></td>
          <td><span class="badge badge-info"><?= ucfirst(str_replace('_',' ',$rec['visit_type'])) ?></span></td>
          <td>Dr. <?= htmlspecialchars($rec['doc_first'] . ' ' . $rec['doc_last']) ?></td>
          <td><span class="badge badge-<?= $sc ?>"><?= ucfirst($rec['status']) ?></span></td>
          <td><a href="<?= BASE_URL ?>/modules/records/create.php?id=<?= $rec['id'] ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-eye"></i></a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

  <!-- Prescriptions Tab -->
  <div id="tab-rx" class="tab-content" style="padding:var(--space-lg)">
    <?php if (empty($rxs)): ?>
    <div class="empty-tab">
      <i class="fa-solid fa-prescription-bottle-medical"></i>
      <p>No prescriptions written yet.</p>
      <?php if (has_role(['doctor','admin'])): ?>
      <a href="<?= BASE_URL ?>/modules/prescriptions/create.php?patient_id=<?= $pt['id'] ?>" class="btn btn-primary btn-sm" style="margin-top:var(--space-md)">
        <i class="fa-solid fa-plus"></i> Write Prescription
      </a>
      <?php endif; ?>
    </div>
    <?php else: ?>
    <table class="data-table">
      <thead>
        <tr><th>Ref</th><th>Doctor</th><th>Items</th><th>Status</th><th>Date</th><th></th></tr>
      </thead>
      <tbody>
        <?php foreach ($rxs as $rx):
          $bs = ['draft'=>'muted','forwarded'=>'warning','acknowledged'=>'info','fulfilled'=>'success','partially_fulfilled'=>'warning','cancelled'=>'danger'][$rx['status']] ?? 'muted';
        ?>
        <tr>
          <td class="font-mono text-sm"><?= htmlspecialchars($rx['prescription_ref']) ?></td>
          <td>Dr. <?= htmlspecialchars($rx['doc_first'] . ' ' . $rx['doc_last']) ?></td>
          <td><span class="badge badge-info"><?= $rx['item_count'] ?> item<?= $rx['item_count']!=1?'s':'' ?></span></td>
          <td><span class="badge badge-<?= $bs ?>"><?= ucfirst(str_replace('_',' ',$rx['status'])) ?></span></td>
          <td class="text-sm text-muted"><?= date('M d, Y', strtotime($rx['created_at'])) ?></td>
          <td>
            <a href="<?= BASE_URL ?>/modules/prescriptions/print.php?id=<?= $rx['id'] ?>" class="btn btn-ghost btn-sm" target="_blank"><i class="fa-solid fa-print"></i></a>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

  <!-- Billing Tab -->
  <div id="tab-billing" class="tab-content" style="padding:var(--space-lg)">
    <?php if (empty($invoices)): ?>
    <div class="empty-tab">
      <i class="fa-solid fa-file-invoice-dollar"></i>
      <p>No invoices generated yet.</p>
    </div>
    <?php else: ?>
    <table class="data-table">
      <thead>
        <tr><th>Invoice Ref</th><th>Total</th><th>Paid</th><th>Balance</th><th>Status</th><th>Due Date</th></tr>
      </thead>
      <tbody>
        <?php foreach ($invoices as $inv):
          $bs = ['draft'=>'muted','issued'=>'info','paid'=>'success','partially_paid'=>'warning','overdue'=>'danger','waived'=>'muted'][$inv['status']] ?? 'muted';
        ?>
        <tr>
          <td class="font-mono text-sm"><?= htmlspecialchars($inv['invoice_ref']) ?></td>
          <td>GHS <?= number_format($inv['total_amount'],2) ?></td>
          <td style="color:var(--clr-success)">GHS <?= number_format($inv['amount_paid'],2) ?></td>
          <td style="color:<?= $inv['balance_due']>0?'var(--clr-danger)':'var(--clr-success)' ?>">GHS <?= number_format($inv['balance_due'],2) ?></td>
          <td><span class="badge badge-<?= $bs ?>"><?= ucfirst(str_replace('_',' ',$inv['status'])) ?></span></td>
          <td class="text-sm text-muted"><?= $inv['due_date'] ? date('M d, Y', strtotime($inv['due_date'])) : '—' ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>

<script>
// Tab switching
document.querySelectorAll('.tab-btn').forEach(btn => {
  btn.addEventListener('click', function() {
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
    this.classList.add('active');
    const target = this.dataset.tab;
    if (target) document.getElementById(target)?.classList.add('active');
  });
});
</script>

<?php if (count($v_labels) > 1): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const vLabels = <?= json_encode($v_labels) ?>;
const vSys = <?= json_encode($v_sys) ?>;
const vDia = <?= json_encode($v_dia) ?>;
const vPulse = <?= json_encode($v_pulse) ?>;

const sparkOpts = {
  responsive: true, maintainAspectRatio: false,
  plugins: { legend: { display: false }, tooltip: { enabled: true, mode: 'index', intersect: false } },
  scales: { x: { display: false }, y: { display: false } },
  layout: { padding: 0 }
};

new Chart(document.getElementById('spark-bp'), {
  type: 'line',
  data: {
    labels: vLabels,
    datasets: [
      { label: 'Systolic', data: vSys, borderColor: 'rgba(239,68,68,0.8)', borderWidth: 2, pointRadius: 2, tension: 0.4 },
      { label: 'Diastolic', data: vDia, borderColor: 'rgba(0,212,170,0.8)', borderWidth: 2, pointRadius: 2, tension: 0.4 }
    ]
  },
  options: sparkOpts
});

new Chart(document.getElementById('spark-hr'), {
  type: 'line',
  data: {
    labels: vLabels,
    datasets: [{ label: 'Pulse', data: vPulse, borderColor: 'rgba(79,142,247,0.8)', backgroundColor: 'rgba(79,142,247,0.1)', fill: true, borderWidth: 2, pointRadius: 2, tension: 0.4 }]
  },
  options: sparkOpts
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
