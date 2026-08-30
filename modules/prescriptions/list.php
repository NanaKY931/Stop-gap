<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['doctor','nurse','pharmacist','admin']);

$page_title = 'Prescriptions';
$active_nav = 'prescriptions';
$role = $_SESSION['role'];

$filter = $_GET['filter'] ?? 'all';
$page   = max(1, (int)($_GET['page'] ?? 1));
$per_page = 15;
$offset   = ($page - 1) * $per_page;

// Build WHERE conditions
$where = ['1=1'];
$params = [];

if ($role === 'doctor') {
    $where[] = "pr.prescribed_by = ?";
    $params[] = $_SESSION['user_id'];
} elseif ($role === 'pharmacist') {
    $where[] = "(pr.forwarded_to = ? OR (pr.forwarded_to IS NULL AND pr.status = 'forwarded'))";
    $params[] = $_SESSION['user_id'];
}

if ($filter === 'pending') {
    $where[] = "pr.status IN ('forwarded','acknowledged','partially_fulfilled')";
} elseif ($filter === 'fulfilled') {
    $where[] = "pr.status = 'fulfilled'";
} elseif ($filter === 'draft') {
    $where[] = "pr.status = 'draft'";
}

$where_sql = implode(' AND ', $where);

$count = $pdo->prepare("SELECT COUNT(*) FROM prescriptions pr WHERE $where_sql");
$count->execute($params);
$total = (int)$count->fetchColumn();
$total_pages = max(1, ceil($total / $per_page));

$stmt = $pdo->prepare("
    SELECT pr.*,
           p.first_name AS pt_first, p.last_name AS pt_last, p.patient_id AS pid,
           u.first_name AS doc_first, u.last_name AS doc_last,
           ph.first_name AS ph_first, ph.last_name AS ph_last,
           (SELECT COUNT(*) FROM prescription_items pi2 WHERE pi2.prescription_id = pr.id) AS item_count,
           (SELECT COUNT(*) FROM prescription_items pi2 WHERE pi2.prescription_id = pr.id AND pi2.status = 'dispensed') AS dispensed_count
    FROM prescriptions pr
    JOIN patients p ON pr.patient_id = p.id
    JOIN users u ON pr.prescribed_by = u.id
    LEFT JOIN users ph ON pr.forwarded_to = ph.id
    WHERE $where_sql
    ORDER BY pr.created_at DESC
    LIMIT $per_page OFFSET $offset
");
$stmt->execute($params);
$prescriptions = $stmt->fetchAll();

// Mark notifications as read for pharmacist
if ($role === 'pharmacist') {
    $pdo->prepare("UPDATE prescription_notifications SET is_read=1, read_at=NOW() WHERE notified_user_id=? AND is_read=0")
        ->execute([$_SESSION['user_id']]);
}

require_once __DIR__ . '/../../includes/header.php';
?>

<!-- Page Header -->
<div class="page-header">
  <div class="page-header-left">
    <h1>Prescriptions</h1>
    <p><?= $role === 'pharmacist' ? 'Prescriptions forwarded to you for dispensing' : 'All prescriptions you have created' ?> · <strong><?= $total ?></strong> total</p>
  </div>
  <div class="page-header-actions">
    <?php if ($role === 'doctor'): ?>
    <a href="<?= BASE_URL ?>/modules/prescriptions/create.php" class="btn btn-primary">
      <i class="fa-solid fa-plus"></i> New Prescription
    </a>
    <?php endif; ?>
  </div>
</div>

<!-- Filter Tabs -->
<div class="tabs" style="margin-bottom:var(--space-lg)">
  <a href="?filter=all"       class="tab-btn <?= $filter==='all'?'active':'' ?>">All</a>
  <a href="?filter=pending"   class="tab-btn <?= $filter==='pending'?'active':'' ?>">Pending / Active</a>
  <a href="?filter=fulfilled" class="tab-btn <?= $filter==='fulfilled'?'active':'' ?>">Fulfilled</a>
  <?php if ($role === 'doctor'): ?>
  <a href="?filter=draft"     class="tab-btn <?= $filter==='draft'?'active':'' ?>">Drafts</a>
  <?php endif; ?>
</div>

<!-- Table -->
<div class="glass-card" style="overflow:hidden">
  <div class="table-wrapper" style="border:none;border-radius:0">
    <table class="data-table">
      <thead>
        <tr>
          <th>Ref #</th>
          <th>Patient</th>
          <?php if ($role !== 'doctor'): ?><th>Prescribed By</th><?php endif; ?>
          <th>Items</th>
          <th>Status</th>
          <?php if ($role !== 'pharmacist'): ?><th>Forwarded To</th><?php endif; ?>
          <th>Date</th>
          <th style="width:120px">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($prescriptions)): ?>
        <tr><td colspan="8">
          <div class="empty-state">
            <div class="empty-state-icon">💊</div>
            <h3>No prescriptions found</h3>
            <p><?= $role === 'doctor' ? 'You haven\'t written any prescriptions yet.' : 'No prescriptions have been forwarded to you.' ?></p>
            <?php if ($role === 'doctor'): ?>
            <a href="<?= BASE_URL ?>/modules/prescriptions/create.php" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Write Prescription</a>
            <?php endif; ?>
          </div>
        </td></tr>
        <?php else: foreach ($prescriptions as $rx):
          $status_badge = [
            'draft'               => ['muted',  'Draft'],
            'forwarded'           => ['warning', 'Forwarded'],
            'acknowledged'        => ['info',    'Acknowledged'],
            'fulfilled'           => ['success', 'Fulfilled'],
            'partially_fulfilled' => ['warning', 'Partial'],
            'cancelled'           => ['danger',  'Cancelled'],
          ][$rx['status']] ?? ['muted', ucfirst($rx['status'])];
        ?>
        <tr>
          <td class="font-mono text-sm"><?= htmlspecialchars($rx['prescription_ref']) ?></td>
          <td>
            <a href="<?= BASE_URL ?>/modules/patients/view.php?id=<?= $rx['patient_id'] ?>" style="color:var(--txt-primary);font-weight:600">
              <?= htmlspecialchars($rx['pt_first'] . ' ' . $rx['pt_last']) ?>
            </a>
            <div class="cell-muted"><span class="patient-id-pill"><?= htmlspecialchars($rx['pid']) ?></span></div>
          </td>
          <?php if ($role !== 'doctor'): ?>
          <td>Dr. <?= htmlspecialchars($rx['doc_first'] . ' ' . $rx['doc_last']) ?></td>
          <?php endif; ?>
          <td>
            <span class="badge badge-info">
              <?= $rx['dispensed_count'] ?> / <?= $rx['item_count'] ?> dispensed
            </span>
          </td>
          <td><span class="badge badge-<?= $status_badge[0] ?>"><?= $status_badge[1] ?></span></td>
          <?php if ($role !== 'pharmacist'): ?>
          <td><?= $rx['ph_first'] ? htmlspecialchars('⚗️ ' . $rx['ph_first'] . ' ' . $rx['ph_last']) : '<span class="text-muted">—</span>' ?></td>
          <?php endif; ?>
          <td class="text-sm text-muted"><?= date('M d, Y', strtotime($rx['created_at'])) ?></td>
          <td>
            <div style="display:flex;gap:4px;flex-wrap:wrap">
              <?php if ($role === 'doctor' && $rx['status'] === 'draft'): ?>
                <a href="<?= BASE_URL ?>/modules/prescriptions/create.php?id=<?= $rx['id'] ?>" class="btn btn-ghost btn-sm" title="Edit"><i class="fa-solid fa-pen"></i></a>
                <a href="<?= BASE_URL ?>/modules/prescriptions/forward.php?id=<?= $rx['id'] ?>" class="btn btn-primary btn-sm">Forward</a>
              <?php elseif ($role === 'pharmacist' && in_array($rx['status'], ['forwarded','acknowledged','partially_fulfilled'])): ?>
                <a href="<?= BASE_URL ?>/modules/prescriptions/fulfill.php?id=<?= $rx['id'] ?>" class="btn btn-primary btn-sm">Dispense</a>
              <?php endif; ?>
              <a href="<?= BASE_URL ?>/modules/prescriptions/print.php?id=<?= $rx['id'] ?>" class="btn btn-ghost btn-sm" title="Print" target="_blank"><i class="fa-solid fa-print"></i></a>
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
    <span><?= $total ?> total</span>
    <div class="pagination-controls">
      <?php if ($page > 1): ?><a href="?page=<?= $page-1 ?>&filter=<?= $filter ?>" class="page-btn"><i class="fa-solid fa-chevron-left"></i></a><?php endif; ?>
      <?php for ($i = max(1,$page-2); $i <= min($total_pages,$page+2); $i++): ?>
      <a href="?page=<?= $i ?>&filter=<?= $filter ?>" class="page-btn <?= $i==$page?'active':'' ?>"><?= $i ?></a>
      <?php endfor; ?>
      <?php if ($page < $total_pages): ?><a href="?page=<?= $page+1 ?>&filter=<?= $filter ?>" class="page-btn"><i class="fa-solid fa-chevron-right"></i></a><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
