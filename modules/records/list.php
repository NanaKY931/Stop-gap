<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['doctor','nurse','admin']);

$page_title = 'Medical Records';
$active_nav = 'records';
$role = $_SESSION['role'];

$filter  = $_GET['filter'] ?? 'all';
$search  = trim($_GET['search'] ?? '');
$page    = max(1, (int)($_GET['page'] ?? 1));
$per_page = 15;
$offset   = ($page - 1) * $per_page;

$where  = ['1=1'];
$params = [];

// Doctors see their own records; nurses and admins see all
if ($role === 'doctor') {
    $where[] = 'mr.created_by = ?';
    $params[] = $_SESSION['user_id'];
}

// Pending transfers for this user
if ($filter === 'transfers') {
    $where[] = 'rt.to_user_id = ? AND rt.status = \'pending\'';
    $params[] = $_SESSION['user_id'];
    $join_transfers = 'JOIN record_transfers rt ON rt.record_id = mr.id';
} else {
    $join_transfers = '';
}

if ($filter === 'finalized') { $where[] = "mr.status = 'finalized'"; }
if ($filter === 'draft')     { $where[] = "mr.status = 'draft'"; }

if ($search !== '') {
    $where[] = "(p.first_name LIKE ? OR p.last_name LIKE ? OR p.patient_id LIKE ? OR mr.title LIKE ?)";
    $like = "%$search%";
    array_push($params, $like, $like, $like, $like);
}

$where_sql = implode(' AND ', $where);

$count = $pdo->prepare("SELECT COUNT(*) FROM medical_records mr JOIN patients p ON mr.patient_id = p.id $join_transfers WHERE $where_sql");
$count->execute($params);
$total = (int)$count->fetchColumn();
$total_pages = max(1, ceil($total / $per_page));

$stmt = $pdo->prepare("
    SELECT mr.*,
           p.first_name AS pt_first, p.last_name AS pt_last, p.patient_id AS pid,
           u.first_name AS doc_first, u.last_name AS doc_last
    FROM medical_records mr
    JOIN patients p ON mr.patient_id = p.id
    JOIN users u ON mr.created_by = u.id
    $join_transfers
    WHERE $where_sql
    ORDER BY mr.created_at DESC
    LIMIT $per_page OFFSET $offset
");
$stmt->execute($params);
$records = $stmt->fetchAll();

// Pending transfers count for badge
$pending_count = 0;
if (in_array($role, ['doctor','nurse','admin'])) {
    $tc = $pdo->prepare("SELECT COUNT(*) FROM record_transfers WHERE to_user_id = ? AND status = 'pending'");
    $tc->execute([$_SESSION['user_id']]);
    $pending_count = (int)$tc->fetchColumn();
}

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
.filter-bar input:focus, .filter-bar select:focus { outline: none; border-color: var(--clr-primary); }
.filter-bar input { width: 260px; }
</style>

<!-- Page Header -->
<div class="page-header">
  <div class="page-header-left">
    <h1>Medical Records</h1>
    <p>
      <?= $role === 'doctor' ? 'Records you have created' : 'All patient medical records' ?>
      · <strong><?= number_format($total) ?></strong> total
      <?php if ($pending_count > 0): ?>
      · <span style="color:var(--clr-warning)"><i class="fa-solid fa-triangle-exclamation"></i> <?= $pending_count ?> pending transfer<?= $pending_count > 1 ? 's' : '' ?></span>
      <?php endif; ?>
    </p>
  </div>
  <div class="page-header-actions">
    <?php if (has_role(['doctor','admin'])): ?>
    <a href="<?= BASE_URL ?>/modules/records/create.php" class="btn btn-primary">
      <i class="fa-solid fa-file-circle-plus"></i> New Record
    </a>
    <?php endif; ?>
  </div>
</div>

<!-- Filter Tabs -->
<div class="tabs" style="margin-bottom:var(--space-md)">
  <a href="?filter=all&search=<?= urlencode($search) ?>"       class="tab-btn <?= $filter==='all'?'active':'' ?>">All</a>
  <a href="?filter=finalized&search=<?= urlencode($search) ?>" class="tab-btn <?= $filter==='finalized'?'active':'' ?>">Finalized</a>
  <a href="?filter=draft&search=<?= urlencode($search) ?>"     class="tab-btn <?= $filter==='draft'?'active':'' ?>">Drafts</a>
  <?php if ($pending_count > 0): ?>
  <a href="?filter=transfers" class="tab-btn <?= $filter==='transfers'?'active':'' ?>">
    Pending Transfers <span class="nav-badge" style="position:relative;top:0;margin-left:4px"><?= $pending_count ?></span>
  </a>
  <?php endif; ?>
</div>

<!-- Search Bar -->
<form method="GET" class="filter-bar" id="filter-form">
  <input type="hidden" name="filter" value="<?= htmlspecialchars($filter) ?>">
  <i class="fa-solid fa-magnifying-glass" style="color:var(--txt-muted)"></i>
  <input type="search" name="search" placeholder="Search patient name, ID, or title…" value="<?= htmlspecialchars($search) ?>" id="search-input">
  <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-filter"></i> Search</button>
  <?php if ($search): ?>
  <a href="?filter=<?= $filter ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-xmark"></i> Clear</a>
  <?php endif; ?>
  <span style="margin-left:auto;font-size:13px;color:var(--txt-muted)">
    Showing <?= min($offset+1,$total) ?>–<?= min($offset+$per_page,$total) ?> of <?= $total ?>
  </span>
</form>

<!-- Table -->
<div class="glass-card" style="overflow:hidden">
  <div class="table-wrapper" style="border:none;border-radius:0">
    <table class="data-table">
      <thead>
        <tr>
          <th>Ref</th>
          <th>Patient</th>
          <th>Title</th>
          <th>Visit Type</th>
          <?php if ($role !== 'doctor'): ?><th>Doctor</th><?php endif; ?>
          <th>Status</th>
          <th>Date</th>
          <th style="width:120px">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($records)): ?>
        <tr><td colspan="8">
          <div class="empty-state">
            <div class="empty-state-icon">📋</div>
            <h3>No records found</h3>
            <p><?= $search ? "No results for \"".htmlspecialchars($search)."\"." : 'No medical records have been created yet.' ?></p>
            <?php if (has_role(['doctor','admin'])): ?>
            <a href="<?= BASE_URL ?>/modules/records/create.php" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Create First Record</a>
            <?php endif; ?>
          </div>
        </td></tr>
        <?php else: foreach ($records as $rec):
          $sc = ['draft'=>'muted','finalized'=>'success','transferred'=>'info','archived'=>'warning'][$rec['status']] ?? 'muted';
          $vt_labels = ['outpatient'=>'Outpatient','inpatient'=>'Inpatient','emergency'=>'Emergency','follow_up'=>'Follow-up','teleconsult'=>'Teleconsult'];
        ?>
        <tr>
          <td class="font-mono text-sm"><?= htmlspecialchars($rec['record_ref'] ?? '—') ?></td>
          <td>
            <a href="<?= BASE_URL ?>/modules/patients/view.php?id=<?= $rec['patient_id'] ?>" style="font-weight:600;color:var(--txt-primary)">
              <?= htmlspecialchars($rec['pt_first'] . ' ' . $rec['pt_last']) ?>
            </a>
            <div class="cell-muted"><span class="patient-id-pill"><?= htmlspecialchars($rec['pid']) ?></span></div>
          </td>
          <td>
            <div style="max-width:220px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
              <?= htmlspecialchars($rec['title']) ?>
            </div>
            <?php if ($rec['diagnosis']): ?>
            <div class="cell-muted" style="max-width:220px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
              <?= htmlspecialchars($rec['diagnosis']) ?>
            </div>
            <?php endif; ?>
          </td>
          <td><span class="badge badge-info"><?= $vt_labels[$rec['visit_type']] ?? ucfirst($rec['visit_type']) ?></span></td>
          <?php if ($role !== 'doctor'): ?>
          <td>Dr. <?= htmlspecialchars($rec['doc_first'] . ' ' . $rec['doc_last']) ?></td>
          <?php endif; ?>
          <td>
            <span class="badge badge-<?= $sc ?>"><?= ucfirst($rec['status']) ?></span>
            <?php if ($rec['is_confidential']): ?>
            <span class="badge badge-danger" style="margin-left:4px"><i class="fa-solid fa-lock"></i> Confidential</span>
            <?php endif; ?>
          </td>
          <td class="text-sm text-muted"><?= date('M d, Y', strtotime($rec['visit_date'] ?? $rec['created_at'])) ?></td>
          <td>
            <div style="display:flex;gap:4px">
              <a href="<?= BASE_URL ?>/modules/records/create.php?id=<?= $rec['id'] ?>" class="btn btn-ghost btn-sm" title="Edit/View">
                <i class="fa-solid fa-<?= has_role(['doctor','admin']) ? 'pen' : 'eye' ?>"></i>
              </a>
              <?php if ($rec['status'] === 'finalized' && has_role(['doctor','admin'])): ?>
              <a href="<?= BASE_URL ?>/modules/records/transfer.php?id=<?= $rec['id'] ?>" class="btn btn-ghost btn-sm" title="Transfer">
                <i class="fa-solid fa-arrow-right-arrow-left"></i>
              </a>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($total_pages > 1): ?>
  <div class="pagination">
    <span><?= $total ?> records</span>
    <div class="pagination-controls">
      <?php if ($page > 1): ?><a href="?page=<?=$page-1?>&filter=<?=$filter?>&search=<?=urlencode($search)?>" class="page-btn"><i class="fa-solid fa-chevron-left"></i></a><?php endif; ?>
      <?php for ($i=max(1,$page-2); $i<=min($total_pages,$page+2); $i++): ?>
      <a href="?page=<?=$i?>&filter=<?=$filter?>&search=<?=urlencode($search)?>" class="page-btn <?=$i==$page?'active':''?>"><?=$i?></a>
      <?php endfor; ?>
      <?php if ($page < $total_pages): ?><a href="?page=<?=$page+1?>&filter=<?=$filter?>&search=<?=urlencode($search)?>" class="page-btn"><i class="fa-solid fa-chevron-right"></i></a><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<script>
let dt;
document.getElementById('search-input').addEventListener('input', function() {
  clearTimeout(dt);
  dt = setTimeout(() => document.getElementById('filter-form').submit(), 500);
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
