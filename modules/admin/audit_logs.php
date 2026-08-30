<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['admin']);

$page_title = 'Audit Logs';
$active_nav = 'audit';

$search = trim($_GET['search'] ?? '');
$page   = max(1, (int)($_GET['page'] ?? 1));
$per_page = 20;
$offset   = ($page - 1) * $per_page;

$where = ['1=1'];
$params = [];

if ($search) {
    $where[] = "(al.action LIKE ? OR u.email LIKE ? OR al.description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$where_sql = implode(' AND ', $where);

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM activity_log al LEFT JOIN users u ON al.user_id = u.id WHERE $where_sql");
$count_stmt->execute($params);
$total = (int)$count_stmt->fetchColumn();
$total_pages = max(1, ceil($total / $per_page));

$stmt = $pdo->prepare("
    SELECT al.*, u.first_name, u.last_name, u.email, u.role
    FROM activity_log al
    LEFT JOIN users u ON al.user_id = u.id
    WHERE $where_sql
    ORDER BY al.created_at DESC
    LIMIT $per_page OFFSET $offset
");
$stmt->execute($params);
$logs = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div class="page-header-left">
    <h1>System Audit Logs</h1>
    <p>Monitor all critical actions and security events.</p>
  </div>
</div>

<div class="glass-card">
  <div style="padding: var(--space-lg); display: flex; gap: var(--space-md); flex-wrap: wrap;">
    <form method="GET" class="flex gap-sm w-full" style="max-width: 400px;">
      <input type="text" name="search" class="form-control" placeholder="Search logs, actions, or users..." value="<?= htmlspecialchars($search) ?>">
      <button type="submit" class="btn btn-primary">Search</button>
      <?php if ($search): ?>
        <a href="audit_logs.php" class="btn btn-ghost">Clear</a>
      <?php endif; ?>
    </form>
  </div>

  <div class="table-wrapper">
    <table class="data-table">
      <thead>
        <tr>
          <th>Timestamp</th>
          <th>User</th>
          <th>Role</th>
          <th>Action</th>
          <th>IP Address</th>
          <th>Details</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($logs) === 0): ?>
          <tr><td colspan="6" class="text-muted" style="text-align: center; padding: var(--space-xl)">No audit logs found.</td></tr>
        <?php else: ?>
          <?php foreach ($logs as $log): ?>
            <tr>
              <td class="font-mono text-sm"><?= date('M d, Y H:i:s', strtotime($log['created_at'])) ?></td>
              <td>
                <?php if ($log['user_id']): ?>
                  <div class="font-bold"><?= htmlspecialchars($log['first_name'] . ' ' . $log['last_name']) ?></div>
                  <div class="cell-muted"><?= htmlspecialchars($log['email']) ?></div>
                <?php else: ?>
                  <span class="text-muted">System / Unknown</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($log['role']): ?>
                  <span class="badge badge-muted"><?= ucfirst(htmlspecialchars($log['role'])) ?></span>
                <?php else: ?>
                  -
                <?php endif; ?>
              </td>
              <td class="font-bold text-primary-color"><?= htmlspecialchars($log['action']) ?></td>
              <td class="font-mono text-sm"><?= htmlspecialchars($log['ip_address']) ?></td>
              <td class="text-sm text-muted" style="max-width: 300px; white-space: normal;">
                <?= htmlspecialchars($log['description'] ?? 'N/A') ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($total_pages > 1): ?>
  <div class="pagination">
    <div>Showing <?= count($logs) ?> of <?= $total ?> logs</div>
    <div class="pagination-controls">
      <?php for ($i = 1; $i <= $total_pages; $i++): ?>
        <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>" class="page-btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
      <?php endfor; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
