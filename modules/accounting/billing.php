<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['admin']);

$page_title = 'Billing';
$active_nav = 'billing';

// Filter / pagination
$status_f = $_GET['status'] ?? 'all';
$search   = trim($_GET['search'] ?? '');
$page     = max(1, (int)($_GET['page'] ?? 1));
$per_page = 15;
$offset   = ($page - 1) * $per_page;

$where  = ['1=1'];
$params = [];

if ($status_f !== 'all') { $where[] = "i.status = ?"; $params[] = $status_f; }
if ($search !== '') {
    $like = "%$search%";
    $where[] = "(p.first_name LIKE ? OR p.last_name LIKE ? OR i.invoice_ref LIKE ? OR p.patient_id LIKE ?)";
    array_push($params, $like, $like, $like, $like);
}
$where_sql = implode(' AND ', $where);

$cnt = $pdo->prepare("SELECT COUNT(*) FROM invoices i JOIN patients p ON i.patient_id = p.id WHERE $where_sql");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$total_pages = max(1, ceil($total / $per_page));

$stmt = $pdo->prepare("
    SELECT i.*, p.first_name AS pt_first, p.last_name AS pt_last, p.patient_id AS pid,
           u.first_name AS by_first, u.last_name AS by_last
    FROM invoices i
    JOIN patients p ON i.patient_id = p.id
    JOIN users u ON i.created_by = u.id
    WHERE $where_sql
    ORDER BY i.created_at DESC
    LIMIT $per_page OFFSET $offset
");
$stmt->execute($params);
$invoices = $stmt->fetchAll();

// Summary stats
$stats = $pdo->query("
    SELECT
      SUM(total_amount)                                         AS total_billed,
      SUM(amount_paid)                                          AS total_collected,
      SUM(balance_due)                                          AS total_outstanding,
      SUM(CASE WHEN status='overdue' THEN balance_due ELSE 0 END) AS total_overdue
    FROM invoices
")->fetch();

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.stat-grid-4 { display:grid; grid-template-columns:repeat(4,1fr); gap:var(--space-lg); margin-bottom:var(--space-xl); }
@media(max-width:900px){ .stat-grid-4{ grid-template-columns:repeat(2,1fr); } }
.filter-bar { background:var(--clr-surface); border:1px solid var(--clr-border); border-radius:var(--radius-lg); padding:var(--space-md) var(--space-lg); display:flex; align-items:center; gap:var(--space-md); margin-bottom:var(--space-lg); flex-wrap:wrap; }
.filter-bar input { background:var(--clr-bg); border:1px solid var(--clr-border); border-radius:var(--radius-md); color:var(--txt-primary); padding:8px 12px; font-size:13px; font-family:var(--font-base); width:240px; }
.filter-bar input:focus { outline:none; border-color:var(--clr-primary); }
</style>

<!-- Page Header -->
<div class="page-header">
  <div class="page-header-left">
    <h1>Billing</h1>
    <p>Patient invoices and outstanding balances · <strong><?= number_format($total) ?></strong> total</p>
  </div>
  <div class="page-header-actions">
    <a href="<?= BASE_URL ?>/modules/accounting/create_invoice.php" class="btn btn-primary">
      <i class="fa-solid fa-file-invoice-dollar"></i> New Invoice
    </a>
  </div>
</div>

<!-- Summary Stats -->
<div class="stat-grid-4">
  <?php
  $s_cards = [
    ['Total Billed',       $stats['total_billed']??0,       'fa-file-invoice-dollar', 'primary', 'GHS '],
    ['Collected',          $stats['total_collected']??0,     'fa-circle-check',         'success', 'GHS '],
    ['Outstanding',        $stats['total_outstanding']??0,   'fa-hourglass-half',       'warning', 'GHS '],
    ['Overdue',            $stats['total_overdue']??0,       'fa-triangle-exclamation', 'danger',  'GHS '],
  ];
  foreach ($s_cards as [$label, $val, $icon, $clr, $pfx]):
  ?>
  <div class="glass-card stat-card">
    <div class="stat-icon stat-icon-<?= $clr ?>"><i class="fa-solid <?= $icon ?>"></i></div>
    <div class="stat-value"><?= $pfx . number_format((float)$val, 2) ?></div>
    <div class="stat-label"><?= $label ?></div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Filter Tabs -->
<div class="tabs" style="margin-bottom:var(--space-md)">
  <?php foreach (['all'=>'All','draft'=>'Draft','issued'=>'Issued','paid'=>'Paid','partially_paid'=>'Partial','overdue'=>'Overdue','waived'=>'Waived'] as $k=>$l): ?>
  <a href="?status=<?= $k ?>&search=<?= urlencode($search) ?>" class="tab-btn <?= $status_f===$k?'active':'' ?>"><?= $l ?></a>
  <?php endforeach; ?>
</div>

<!-- Search -->
<form method="GET" class="filter-bar" id="filter-form">
  <input type="hidden" name="status" value="<?= htmlspecialchars($status_f) ?>">
  <i class="fa-solid fa-magnifying-glass" style="color:var(--txt-muted)"></i>
  <input type="search" name="search" id="search-input" placeholder="Search patient or invoice ref…" value="<?= htmlspecialchars($search) ?>">
  <?php if ($search): ?><a href="?status=<?= $status_f ?>" class="btn btn-ghost btn-sm"><i class="fa-solid fa-xmark"></i> Clear</a><?php endif; ?>
  <span style="margin-left:auto;font-size:13px;color:var(--txt-muted)">Showing <?= min($offset+1,$total) ?>–<?= min($offset+$per_page,$total) ?> of <?= $total ?></span>
</form>

<!-- Table -->
<div class="glass-card" style="overflow:hidden">
  <div class="table-wrapper" style="border:none;border-radius:0">
    <table class="data-table">
      <thead>
        <tr><th>Invoice Ref</th><th>Patient</th><th>Total</th><th>Paid</th><th>Balance</th><th>Status</th><th>Due Date</th><th style="width:100px">Actions</th></tr>
      </thead>
      <tbody>
        <?php if (empty($invoices)): ?>
        <tr><td colspan="8">
          <div class="empty-state">
            <div class="empty-state-icon">🧾</div>
            <h3>No invoices found</h3>
            <p><?= $search ? "No results for \"".htmlspecialchars($search)."\"." : 'No invoices created yet.' ?></p>
            <a href="<?= BASE_URL ?>/modules/accounting/create_invoice.php" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Create First Invoice</a>
          </div>
        </td></tr>
        <?php else: foreach ($invoices as $inv):
          $bs = ['draft'=>'muted','issued'=>'info','paid'=>'success','partially_paid'=>'warning','overdue'=>'danger','waived'=>'muted','cancelled'=>'danger'][$inv['status']] ?? 'muted';
          $overdue = $inv['status'] === 'overdue' || ($inv['due_date'] && strtotime($inv['due_date']) < time() && $inv['balance_due'] > 0);
        ?>
        <tr <?= $overdue ? 'style="background:rgba(239,68,68,0.04)"' : '' ?>>
          <td class="font-mono text-sm"><?= htmlspecialchars($inv['invoice_ref']) ?></td>
          <td>
            <a href="<?= BASE_URL ?>/modules/patients/view.php?id=<?= $inv['patient_id'] ?>" style="font-weight:600;color:var(--txt-primary)">
              <?= htmlspecialchars($inv['pt_first'] . ' ' . $inv['pt_last']) ?>
            </a>
            <div class="cell-muted"><span class="patient-id-pill"><?= htmlspecialchars($inv['pid']) ?></span></div>
          </td>
          <td style="font-weight:600">GHS <?= number_format($inv['total_amount'],2) ?></td>
          <td style="color:var(--clr-success)">GHS <?= number_format($inv['amount_paid'],2) ?></td>
          <td style="color:<?= $inv['balance_due']>0?'var(--clr-danger)':'var(--clr-success)' ?>;font-weight:600">
            GHS <?= number_format($inv['balance_due'],2) ?>
          </td>
          <td><span class="badge badge-<?= $bs ?>"><?= ucfirst(str_replace('_',' ',$inv['status'])) ?></span></td>
          <td class="text-sm <?= $overdue?'text-danger':'' ?>">
            <?= $inv['due_date'] ? date('M d, Y', strtotime($inv['due_date'])) : '—' ?>
          </td>
          <td>
            <div style="display:flex;gap:4px">
              <?php if ($inv['status'] !== 'paid' && $inv['balance_due'] > 0): ?>
              <a href="<?= BASE_URL ?>/modules/accounting/payments.php?invoice_id=<?= $inv['id'] ?>" class="btn btn-primary btn-sm" title="Record Payment">
                <i class="fa-solid fa-money-bill-wave"></i>
              </a>
              <?php endif; ?>
              <a href="<?= BASE_URL ?>/modules/accounting/create_invoice.php?id=<?= $inv['id'] ?>" class="btn btn-ghost btn-sm" title="View / Edit">
                <i class="fa-solid fa-eye"></i>
              </a>
            </div>
          </td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($total_pages > 1): ?>
  <div class="pagination">
    <span><?= $total ?> invoices</span>
    <div class="pagination-controls">
      <?php if ($page>1): ?><a href="?page=<?=$page-1?>&status=<?=$status_f?>&search=<?=urlencode($search)?>" class="page-btn"><i class="fa-solid fa-chevron-left"></i></a><?php endif; ?>
      <?php for ($i=max(1,$page-2);$i<=min($total_pages,$page+2);$i++): ?>
      <a href="?page=<?=$i?>&status=<?=$status_f?>&search=<?=urlencode($search)?>" class="page-btn <?=$i==$page?'active':''?>"><?=$i?></a>
      <?php endfor; ?>
      <?php if ($page<$total_pages): ?><a href="?page=<?=$page+1?>&status=<?=$status_f?>&search=<?=urlencode($search)?>" class="page-btn"><i class="fa-solid fa-chevron-right"></i></a><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>

<script>
let dt;
document.getElementById('search-input').addEventListener('input',function(){clearTimeout(dt);dt=setTimeout(()=>document.getElementById('filter-form').submit(),500);});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
