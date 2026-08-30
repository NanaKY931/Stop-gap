<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['doctor','nurse','admin']);

$page_title = 'Patients';
$active_nav = 'patients';

// Filters
$search  = trim($_GET['search'] ?? '');
$dept_f  = (int)($_GET['dept'] ?? 0);
$page    = max(1, (int)($_GET['page'] ?? 1));
$per_page = 15;
$offset  = ($page - 1) * $per_page;

// Build query
$where = ['1=1'];
$params = [];

if ($search !== '') {
    $where[] = "(p.first_name LIKE ? OR p.last_name LIKE ? OR p.patient_id LIKE ? OR p.phone LIKE ?)";
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like, $like]);
}
if ($dept_f > 0) {
    $where[] = "p.department_id = ?";
    $params[] = $dept_f;
}

$where_sql = implode(' AND ', $where);

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM patients p WHERE $where_sql");
$count_stmt->execute($params);
$total = (int)$count_stmt->fetchColumn();
$total_pages = max(1, ceil($total / $per_page));

$stmt = $pdo->prepare("
    SELECT p.*, d.name AS dept_name, cc.name AS condition_name
    FROM patients p
    LEFT JOIN departments d ON p.department_id = d.id
    LEFT JOIN conditions_catalog cc ON p.primary_condition_id = cc.id
    WHERE $where_sql
    ORDER BY p.created_at DESC
    LIMIT $per_page OFFSET $offset
");
$stmt->execute($params);
$patients = $stmt->fetchAll();

// All departments for filter dropdown
$departments = $pdo->query("SELECT * FROM departments ORDER BY name")->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.filter-bar {
  background: var(--clr-surface);
  border: 1px solid var(--clr-border);
  border-radius: var(--radius-lg);
  padding: var(--space-md) var(--space-lg);
  display: flex;
  align-items: center;
  gap: var(--space-md);
  margin-bottom: var(--space-lg);
  flex-wrap: wrap;
}

.filter-bar input, .filter-bar select {
  background: var(--clr-bg);
  border: 1px solid var(--clr-border);
  border-radius: var(--radius-md);
  color: var(--txt-primary);
  padding: 8px 12px;
  font-size: 13px;
  font-family: var(--font-base);
}

.filter-bar input { width: 260px; }
.filter-bar input:focus, .filter-bar select:focus { outline: none; border-color: var(--clr-primary); }

.patient-row td:first-child { border-left: 3px solid transparent; transition: border-color var(--transition-fast); }
.patient-row:hover td:first-child { border-left-color: var(--clr-primary); }

.gender-dot {
  width: 8px; height: 8px;
  border-radius: 50%;
  display: inline-block;
  margin-right: 4px;
}
.gender-dot.male   { background: var(--clr-secondary); }
.gender-dot.female { background: #f472b6; }
.gender-dot.other  { background: var(--clr-accent); }
</style>

<!-- Page Header -->
<div class="page-header">
  <div class="page-header-left">
    <h1>Patient Registry</h1>
    <p>Manage and access all registered patients · <strong><?= number_format($total) ?></strong> total</p>
  </div>
  <div class="page-header-actions">
    <?php if (has_role(['doctor','admin'])): ?>
    <a href="<?= BASE_URL ?>/modules/patients/add.php" class="btn btn-primary">
      <i class="fa-solid fa-user-plus"></i> Register Patient
    </a>
    <?php endif; ?>
  </div>
</div>

<!-- Filter Bar -->
<form method="GET" class="filter-bar" id="filter-form">
  <i class="fa-solid fa-magnifying-glass" style="color:var(--txt-muted)"></i>
  <input type="search" name="search" placeholder="Search name, ID or phone…" value="<?= htmlspecialchars($search) ?>" id="search-input">
  <select name="dept" onchange="this.form.submit()">
    <option value="0">All Departments</option>
    <?php foreach ($departments as $d): ?>
    <option value="<?= $d['id'] ?>" <?= $dept_f == $d['id'] ? 'selected' : '' ?>><?= htmlspecialchars($d['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
  <?php if ($search || $dept_f): ?>
  <a href="<?= BASE_URL ?>/modules/patients/list.php" class="btn btn-ghost btn-sm"><i class="fa-solid fa-xmark"></i> Clear</a>
  <?php endif; ?>
  <span style="margin-left:auto;font-size:13px;color:var(--txt-muted)">
    Showing <?= min($offset+1, $total) ?>–<?= min($offset+$per_page, $total) ?> of <?= $total ?>
  </span>
</form>

<!-- Table -->
<div class="glass-card" style="overflow:hidden">
  <div class="table-wrapper" style="border:none;border-radius:0">
    <table class="data-table" id="patients-table">
      <thead>
        <tr>
          <th>Patient ID</th>
          <th>Name</th>
          <th>Age / Gender</th>
          <th>Department</th>
          <th>Primary Condition</th>
          <th>Insurance</th>
          <th>Registered</th>
          <th style="width:100px">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($patients)): ?>
        <tr>
          <td colspan="8">
            <div class="empty-state">
              <div class="empty-state-icon">🏥</div>
              <h3>No patients found</h3>
              <p><?= $search ? "No results for \"$search\". Try a different search." : 'No patients have been registered yet.' ?></p>
              <?php if (has_role(['doctor','admin'])): ?>
              <a href="<?= BASE_URL ?>/modules/patients/add.php" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i> Register First Patient</a>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php else: foreach ($patients as $pt):
          $age = date('Y') - date('Y', strtotime($pt['date_of_birth']));
        ?>
        <tr class="patient-row">
          <td><span class="patient-id-pill"><?= htmlspecialchars($pt['patient_id']) ?></span></td>
          <td>
            <a href="<?= BASE_URL ?>/modules/patients/view.php?id=<?= $pt['id'] ?>" style="color:var(--txt-primary);font-weight:600">
              <?= htmlspecialchars($pt['first_name'] . ' ' . $pt['last_name']) ?>
            </a>
            <?php if ($pt['phone']): ?>
            <div class="cell-muted"><i class="fa-solid fa-phone" style="font-size:10px"></i> <?= htmlspecialchars($pt['phone']) ?></div>
            <?php endif; ?>
          </td>
          <td>
            <span class="gender-dot <?= $pt['gender'] ?>"></span>
            <?= $age ?>y <span class="text-muted">· <?= ucfirst($pt['gender']) ?></span>
            <div class="cell-muted"><?= $pt['blood_type'] ?></div>
          </td>
          <td><?= htmlspecialchars($pt['dept_name'] ?? '—') ?></td>
          <td><?= htmlspecialchars($pt['condition_name'] ?? '—') ?></td>
          <td>
            <?php if ($pt['insurance_provider']): ?>
              <span class="badge badge-success"><i class="fa-solid fa-shield-heart"></i> <?= htmlspecialchars($pt['insurance_provider']) ?></span>
            <?php else: ?>
              <span class="badge badge-muted">Self-pay</span>
            <?php endif; ?>
          </td>
          <td>
            <span class="text-sm text-muted"><?= date('M d, Y', strtotime($pt['created_at'])) ?></span>
          </td>
          <td>
            <div style="display:flex;gap:4px">
              <a href="<?= BASE_URL ?>/modules/patients/view.php?id=<?= $pt['id'] ?>" class="btn btn-ghost btn-sm" title="View"><i class="fa-solid fa-eye"></i></a>
              <?php if (has_role(['doctor','admin'])): ?>
              <a href="<?= BASE_URL ?>/modules/patients/edit.php?id=<?= $pt['id'] ?>" class="btn btn-ghost btn-sm" title="Edit"><i class="fa-solid fa-pen"></i></a>
              <?php endif; ?>
              <a href="<?= BASE_URL ?>/modules/records/create.php?patient_id=<?= $pt['id'] ?>" class="btn btn-ghost btn-sm" title="New Record"><i class="fa-solid fa-file-circle-plus"></i></a>
            </div>
          </td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Pagination -->
  <?php if ($total_pages > 1): ?>
  <div class="pagination">
    <span><?= number_format($total) ?> total patients</span>
    <div class="pagination-controls">
      <?php if ($page > 1): ?>
      <a href="?page=<?= $page-1 ?>&search=<?= urlencode($search) ?>&dept=<?= $dept_f ?>" class="page-btn"><i class="fa-solid fa-chevron-left"></i></a>
      <?php endif; ?>
      <?php for ($i = max(1,$page-2); $i <= min($total_pages,$page+2); $i++): ?>
      <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&dept=<?= $dept_f ?>" class="page-btn <?= $i==$page?'active':'' ?>"><?= $i ?></a>
      <?php endfor; ?>
      <?php if ($page < $total_pages): ?>
      <a href="?page=<?= $page+1 ?>&search=<?= urlencode($search) ?>&dept=<?= $dept_f ?>" class="page-btn"><i class="fa-solid fa-chevron-right"></i></a>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<script>
// Live search with debounce
let debounceTimer;
document.getElementById('search-input').addEventListener('input', function() {
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(() => {
    document.getElementById('filter-form').submit();
  }, 500);
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
