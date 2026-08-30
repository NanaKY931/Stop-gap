<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['admin']);

$page_title = 'Expenses';
$active_nav = 'expenses';

$filter_cat = $_GET['category'] ?? 'all';
$date_from  = $_GET['date_from'] ?? date('Y-m-01');
$date_to    = $_GET['date_to']   ?? date('Y-m-d');
$page       = max(1,(int)($_GET['page']??1));
$per_page   = 15;
$offset     = ($page-1)*$per_page;

$where  = ['1=1'];
$params = [];
if ($filter_cat !== 'all') { $where[] = "e.category=?"; $params[] = $filter_cat; }
if ($date_from) { $where[] = "e.expense_date>=?"; $params[] = $date_from; }
if ($date_to)   { $where[] = "e.expense_date<=?"; $params[] = $date_to; }
$where_sql = implode(' AND ', $where);

$cnt = $pdo->prepare("SELECT COUNT(*),SUM(amount) FROM expenses e WHERE $where_sql");
$cnt->execute($params);
[$total, $period_total] = $cnt->fetch(PDO::FETCH_NUM);
$total = (int)$total;
$total_pages = max(1,ceil($total/$per_page));

$stmt = $pdo->prepare("
    SELECT e.*, u.first_name AS rec_first, u.last_name AS rec_last,
           ab.first_name AS appr_first, ab.last_name AS appr_last
    FROM expenses e
    JOIN users u ON e.recorded_by=u.id
    LEFT JOIN users ab ON e.approved_by=ab.id
    WHERE $where_sql
    ORDER BY e.expense_date DESC
    LIMIT $per_page OFFSET $offset
");
$stmt->execute($params);
$expenses = $stmt->fetchAll();

// Category totals for the period
$cat_totals = $pdo->prepare("SELECT category, SUM(amount) as total FROM expenses e WHERE $where_sql GROUP BY category ORDER BY total DESC");
$cat_totals->execute($params);
$cat_totals = $cat_totals->fetchAll(PDO::FETCH_KEY_PAIR);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $cat     = $_POST['category'] ?? 'other';
    $desc    = trim($_POST['description'] ?? '');
    $amount  = (float)($_POST['amount'] ?? 0);
    $date    = $_POST['expense_date'] ?: date('Y-m-d');
    $vendor  = trim($_POST['vendor'] ?? '');
    $receipt = trim($_POST['receipt_ref'] ?? '');

    if (!$desc) { $error = 'Description is required.'; }
    elseif ($amount <= 0) { $error = 'Amount must be greater than 0.'; }
    else {
        $pdo->prepare("INSERT INTO expenses (category,description,amount,expense_date,vendor,receipt_ref,recorded_by) VALUES (?,?,?,?,?,?,?)")
            ->execute([$cat,$desc,$amount,$date,$vendor,$receipt,$_SESSION['user_id']]);
        log_activity($pdo,'CREATE_EXPENSE','expense',$pdo->lastInsertId(),"Expense GHS $amount - $desc");
        header('Location:'.BASE_URL.'/modules/accounting/expenses.php?success=1'); exit();
    }
}

$categories = ['utilities'=>'⚡ Utilities','supplies'=>'🛒 Supplies','equipment'=>'🔧 Equipment','maintenance'=>'🏗 Maintenance','salaries'=>'💼 Salaries','other'=>'📦 Other'];
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div class="page-header-left">
    <h1>Expenses</h1>
    <p><?= date('M j',strtotime($date_from)) ?> – <?= date('M j, Y',strtotime($date_to)) ?> · <strong>GHS <?= number_format((float)$period_total,2) ?></strong> total</p>
  </div>
</div>

<?php if (isset($_GET['success'])): ?><div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Expense recorded successfully.</div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div><?php endif; ?>

<div style="display:grid;grid-template-columns:1fr 300px;gap:var(--space-xl)">

  <!-- LEFT: Filters + Table -->
  <div>
    <!-- Date / Category Filter -->
    <form method="GET" style="display:flex;gap:var(--space-sm);margin-bottom:var(--space-lg);flex-wrap:wrap;align-items:center">
      <select name="category" class="form-control" style="width:160px;padding:8px 12px">
        <option value="all" <?= $filter_cat==='all'?'selected':'' ?>>All Categories</option>
        <?php foreach ($categories as $k=>$l): ?>
        <option value="<?=$k?>" <?= $filter_cat===$k?'selected':'' ?>><?=$l?></option>
        <?php endforeach; ?>
      </select>
      <input type="date" name="date_from" class="form-control" value="<?= $date_from ?>" style="width:150px;padding:8px 12px">
      <input type="date" name="date_to" class="form-control" value="<?= $date_to ?>" style="width:150px;padding:8px 12px">
      <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-filter"></i> Filter</button>
    </form>

    <div class="glass-card" style="overflow:hidden">
      <div class="table-wrapper" style="border:none;border-radius:0">
        <table class="data-table">
          <thead><tr><th>Date</th><th>Category</th><th>Description</th><th>Vendor</th><th class="text-right">Amount</th><th>Recorded By</th></tr></thead>
          <tbody>
            <?php if (empty($expenses)): ?>
            <tr><td colspan="6"><div class="empty-state"><div class="empty-state-icon">📋</div><h3>No expenses found</h3><p>No expenses recorded for this period.</p></div></td></tr>
            <?php else: foreach ($expenses as $exp): ?>
            <tr>
              <td class="text-sm text-muted"><?= date('M d, Y',strtotime($exp['expense_date'])) ?></td>
              <td><span class="badge badge-info"><?= $categories[$exp['category']] ?? ucfirst($exp['category']) ?></span></td>
              <td>
                <div style="font-weight:500"><?= htmlspecialchars($exp['description']) ?></div>
                <?php if ($exp['receipt_ref']): ?>
                <div class="cell-muted">Receipt: <?= htmlspecialchars($exp['receipt_ref']) ?></div>
                <?php endif; ?>
              </td>
              <td class="text-sm"><?= htmlspecialchars($exp['vendor']?:'—') ?></td>
              <td style="font-weight:700;text-align:right">GHS <?= number_format($exp['amount'],2) ?></td>
              <td class="text-sm"><?= htmlspecialchars($exp['rec_first'].' '.$exp['rec_last']) ?></td>
            </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
      <?php if ($total_pages > 1): ?>
      <div class="pagination">
        <span><?= $total ?> records</span>
        <div class="pagination-controls">
          <?php if ($page>1): ?><a href="?page=<?=$page-1?>&category=<?=$filter_cat?>&date_from=<?=$date_from?>&date_to=<?=$date_to?>" class="page-btn"><i class="fa-solid fa-chevron-left"></i></a><?php endif; ?>
          <?php for($i=max(1,$page-2);$i<=min($total_pages,$page+2);$i++): ?><a href="?page=<?=$i?>&category=<?=$filter_cat?>&date_from=<?=$date_from?>&date_to=<?=$date_to?>" class="page-btn <?=$i==$page?'active':''?>"><?=$i?></a><?php endfor; ?>
          <?php if ($page<$total_pages): ?><a href="?page=<?=$page+1?>&category=<?=$filter_cat?>&date_from=<?=$date_from?>&date_to=<?=$date_to?>" class="page-btn"><i class="fa-solid fa-chevron-right"></i></a><?php endif; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- RIGHT: Add Expense + Category Breakdown -->
  <div>
    <div class="glass-card-elevated" style="padding:var(--space-xl);margin-bottom:var(--space-md)">
      <h3 style="font-size:14px;font-weight:700;margin-bottom:var(--space-lg)"><i class="fa-solid fa-plus" style="color:var(--clr-primary)"></i> Record Expense</h3>
      <form method="POST">
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <div class="form-group">
          <label class="form-label">Category *</label>
          <select name="category" class="form-control">
            <?php foreach ($categories as $k=>$l): ?><option value="<?=$k?>"><?=$l?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Description *</label>
          <input type="text" name="description" class="form-control" placeholder="What was this expense for?">
        </div>
        <div class="form-row-2">
          <div class="form-group">
            <label class="form-label">Amount (GHS) *</label>
            <input type="number" name="amount" class="form-control" min="0.01" step="0.01" placeholder="0.00">
          </div>
          <div class="form-group">
            <label class="form-label">Date</label>
            <input type="date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Vendor / Supplier</label>
          <input type="text" name="vendor" class="form-control" placeholder="e.g., Pharmacy Suppliers Ltd">
        </div>
        <div class="form-group">
          <label class="form-label">Receipt Ref</label>
          <input type="text" name="receipt_ref" class="form-control" placeholder="e.g., RCP-20240716-001">
        </div>
        <button type="submit" class="btn btn-primary w-full" style="justify-content:center"><i class="fa-solid fa-plus"></i> Add Expense</button>
      </form>
    </div>

    <!-- Category Breakdown -->
    <?php if (!empty($cat_totals)): ?>
    <div class="glass-card" style="padding:var(--space-lg)">
      <div style="font-size:13px;font-weight:700;margin-bottom:var(--space-md)"><i class="fa-solid fa-chart-pie" style="color:var(--clr-primary)"></i> By Category</div>
      <?php $period_sum = array_sum($cat_totals); foreach ($cat_totals as $cat=>$tot): $pct = $period_sum > 0 ? round(($tot/$period_sum)*100) : 0; ?>
      <div style="margin-bottom:var(--space-md)">
        <div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:4px">
          <span><?= $categories[$cat] ?? ucfirst($cat) ?></span>
          <span style="font-weight:600">GHS <?= number_format($tot,2) ?> <span style="color:var(--txt-muted)">(<?=$pct?>%)</span></span>
        </div>
        <div style="background:var(--clr-border);border-radius:var(--radius-full);height:6px;overflow:hidden">
          <div style="background:var(--clr-primary);width:<?=$pct?>%;height:100%;border-radius:var(--radius-full)"></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
