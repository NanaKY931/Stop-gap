<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['admin']);

$page_title = 'Staff Directory';
$active_nav = 'users';

$filter_role = $_GET['role'] ?? 'all';
$search      = trim($_GET['search'] ?? '');
$page        = max(1, (int)($_GET['page'] ?? 1));
$per_page    = 20;
$offset      = ($page - 1) * $per_page;

$where  = ['1=1'];
$params = [];

if ($filter_role !== 'all') {
    $where[] = "u.role = ?";
    $params[] = $filter_role;
}
if ($search !== '') {
    $like = "%$search%";
    $where[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.staff_id LIKE ?)";
    array_push($params, $like, $like, $like, $like);
}

$where_sql = implode(' AND ', $where);

$count = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE $where_sql");
$count->execute($params);
$total = (int)$count->fetchColumn();
$total_pages = max(1, ceil($total / $per_page));

$stmt = $pdo->prepare("
    SELECT u.*, d.name AS dept_name
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE $where_sql
    ORDER BY u.role, u.first_name
    LIMIT $per_page OFFSET $offset
");
$stmt->execute($params);
$staff = $stmt->fetchAll();

// Role counts for tabs
$role_counts = $pdo->query("SELECT role, COUNT(*) AS cnt FROM users GROUP BY role")->fetchAll(PDO::FETCH_KEY_PAIR);
$total_all   = array_sum($role_counts);

// Handle toggle status (AJAX-style POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_status'])) {
    verify_csrf();

    $uid     = (int)$_POST['user_id'];
    $new_status = $_POST['new_status'] === 'active' ? 'active' : 'inactive';
    if ($uid !== $_SESSION['user_id']) { // prevent self-deactivation
        $pdo->prepare("UPDATE users SET status=? WHERE id=?")->execute([$new_status, $uid]);
        log_activity($pdo, 'TOGGLE_USER_STATUS', 'user', $uid, "Set user $uid to $new_status");
    }
    header('Location: ' . BASE_URL . '/modules/users/list.php?role=' . $filter_role . '&search=' . urlencode($search));
    exit();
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
.filter-bar input {
  background: var(--clr-bg);
  border: 1px solid var(--clr-border);
  border-radius: var(--radius-md);
  color: var(--txt-primary);
  padding: 8px 12px;
  font-size: 13px;
  font-family: var(--font-base);
  width: 260px;
}
.filter-bar input:focus { outline: none; border-color: var(--clr-primary); }

.staff-avatar {
  width: 40px; height: 40px;
  border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-size: 14px; font-weight: 700;
  color: var(--txt-inverse);
  flex-shrink: 0;
}
.avatar-doctor     { background: linear-gradient(135deg, var(--clr-primary), #00a882); }
.avatar-nurse      { background: linear-gradient(135deg, #f472b6, #ec4899); }
.avatar-pharmacist { background: linear-gradient(135deg, var(--clr-secondary), #3b6fd4); }
.avatar-admin      { background: linear-gradient(135deg, var(--clr-accent), #7c3aed); }

.role-icon { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
</style>

<!-- Page Header -->
<div class="page-header">
  <div class="page-header-left">
    <h1>Staff Directory</h1>
    <p>All registered healthcare staff · <strong><?= $total_all ?></strong> total members</p>
  </div>
  <div class="page-header-actions">
    <a href="<?= BASE_URL ?>/auth/register.php" class="btn btn-primary">
      <i class="fa-solid fa-user-plus"></i> Register Staff
    </a>
  </div>
</div>

<!-- Role Tabs -->
<div class="tabs" style="margin-bottom:var(--space-md)">
  <a href="?role=all&search=<?= urlencode($search) ?>"       class="tab-btn <?= $filter_role==='all'?'active':'' ?>">
    All <span style="color:var(--txt-muted);font-size:12px">(<?= $total_all ?>)</span>
  </a>
  <?php foreach (['doctor'=>'👨‍⚕️ Doctors','nurse'=>'👩‍⚕️ Nurses','pharmacist'=>'💊 Pharmacists','admin'=>'⚙️ Admins'] as $r=>$label): ?>
  <a href="?role=<?= $r ?>&search=<?= urlencode($search) ?>" class="tab-btn <?= $filter_role===$r?'active':'' ?>">
    <?= $label ?> <span style="color:var(--txt-muted);font-size:12px">(<?= $role_counts[$r] ?? 0 ?>)</span>
  </a>
  <?php endforeach; ?>
</div>

<!-- Search Bar -->
<form method="GET" class="filter-bar" id="filter-form">
  <input type="hidden" name="role" value="<?= htmlspecialchars($filter_role) ?>">
  <i class="fa-solid fa-magnifying-glass" style="color:var(--txt-muted)"></i>
  <input type="search" name="search" placeholder="Search name, email or staff ID…"
         value="<?= htmlspecialchars($search) ?>" id="search-input">
  <?php if ($search): ?>
  <a href="?role=<?= $filter_role ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-xmark"></i> Clear</a>
  <?php endif; ?>
  <span style="margin-left:auto;font-size:13px;color:var(--txt-muted)">
    Showing <?= min($offset+1,$total) ?>–<?= min($offset+$per_page,$total) ?> of <?= $total ?>
  </span>
</form>

<!-- Staff Table -->
<div class="glass-card" style="overflow:hidden">
  <div class="table-wrapper" style="border:none;border-radius:0">
    <table class="data-table">
      <thead>
        <tr>
          <th>Staff</th>
          <th>Staff ID</th>
          <th>Role</th>
          <th>Department</th>
          <th>Email</th>
          <th>Last Login</th>
          <th>Status</th>
          <th style="width:120px">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($staff)): ?>
        <tr><td colspan="8">
          <div class="empty-state">
            <div class="empty-state-icon">👥</div>
            <h3>No staff found</h3>
            <p><?= $search ? "No results for \"".htmlspecialchars($search)."\"." : 'No staff registered yet.' ?></p>
            <a href="<?= BASE_URL ?>/auth/register.php" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i> Register First Staff Member</a>
          </div>
        </td></tr>
        <?php else: foreach ($staff as $s): ?>
        <tr>
          <td>
            <div style="display:flex;align-items:center;gap:var(--space-md)">
              <div class="staff-avatar avatar-<?= $s['role'] ?>">
                <?= strtoupper(substr($s['first_name'],0,1).substr($s['last_name'],0,1)) ?>
              </div>
              <div>
                <div style="font-weight:600"><?= htmlspecialchars($s['first_name'] . ' ' . $s['last_name']) ?></div>
                <?php if ($s['phone']): ?>
                <div class="cell-muted"><i class="fa-solid fa-phone" style="font-size:10px"></i> <?= htmlspecialchars($s['phone']) ?></div>
                <?php endif; ?>
              </div>
            </div>
          </td>
          <td class="font-mono text-sm"><?= htmlspecialchars($s['staff_id'] ?? '—') ?></td>
          <td>
            <?php $role_styles = [
              'doctor'     => ['primary','fa-user-doctor'],
              'nurse'      => ['info','fa-user-nurse'],
              'pharmacist' => ['secondary','fa-pills'],
              'admin'      => ['accent','fa-user-gear'],
            ]; $rs = $role_styles[$s['role']] ?? ['muted','fa-user']; ?>
            <span class="badge badge-<?= $rs[0] ?>">
              <i class="fa-solid <?= $rs[1] ?>"></i> <?= ucfirst($s['role']) ?>
            </span>
          </td>
          <td><?= htmlspecialchars($s['dept_name'] ?? '—') ?></td>
          <td style="font-size:13px"><?= htmlspecialchars($s['email']) ?></td>
          <td class="text-sm text-muted">
            <?= $s['last_login'] ? date('M d, H:i', strtotime($s['last_login'])) : 'Never' ?>
          </td>
          <td>
            <?php if ($s['status'] === 'active'): ?>
              <span class="badge badge-success"><i class="fa-solid fa-circle" style="font-size:8px"></i> Active</span>
            <?php else: ?>
              <span class="badge badge-danger"><i class="fa-solid fa-circle" style="font-size:8px"></i> Inactive</span>
            <?php endif; ?>
          </td>
          <td>
            <div style="display:flex;gap:4px;align-items:center">
              <?php if ($s['id'] !== (int)$_SESSION['user_id']): ?>
              <form method="POST" style="display:inline">
                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="toggle_status" value="1">
                <input type="hidden" name="user_id" value="<?= $s['id'] ?>">
                <input type="hidden" name="new_status" value="<?= $s['status'] === 'active' ? 'inactive' : 'active' ?>">
                <button type="submit" class="btn btn-ghost btn-sm"
                        title="<?= $s['status'] === 'active' ? 'Deactivate' : 'Activate' ?>"
                        data-confirm="<?= $s['status'] === 'active' ? 'Deactivate ' . htmlspecialchars($s['first_name']) . '?' : 'Activate ' . htmlspecialchars($s['first_name']) . '?' ?>">
                  <i class="fa-solid fa-<?= $s['status'] === 'active' ? 'user-slash' : 'user-check' ?>"></i>
                </button>
              </form>
              <?php endif; ?>
              <span style="font-size:11px;color:var(--txt-muted)"><?= date('M Y', strtotime($s['created_at'])) ?></span>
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
    <span><?= $total ?> staff members</span>
    <div class="pagination-controls">
      <?php if ($page>1): ?><a href="?page=<?=$page-1?>&role=<?=$filter_role?>&search=<?=urlencode($search)?>" class="page-btn"><i class="fa-solid fa-chevron-left"></i></a><?php endif; ?>
      <?php for ($i=max(1,$page-2); $i<=min($total_pages,$page+2); $i++): ?>
      <a href="?page=<?=$i?>&role=<?=$filter_role?>&search=<?=urlencode($search)?>" class="page-btn <?=$i==$page?'active':''?>"><?=$i?></a>
      <?php endfor; ?>
      <?php if ($page<$total_pages): ?><a href="?page=<?=$page+1?>&role=<?=$filter_role?>&search=<?=urlencode($search)?>" class="page-btn"><i class="fa-solid fa-chevron-right"></i></a><?php endif; ?>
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
