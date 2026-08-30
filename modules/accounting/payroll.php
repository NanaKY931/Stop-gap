<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['admin']);

$page_title = 'Payroll';
$active_nav = 'payroll';

$month = (int)($_GET['month'] ?? date('n'));
$year  = (int)($_GET['year']  ?? date('Y'));
if ($month<1||$month>12) $month = date('n');
if ($year<2000||$year>2100) $year = date('Y');

// Load payroll for this period
$rows = $pdo->prepare("
    SELECT py.*, u.first_name, u.last_name, u.staff_id, u.role, d.name AS dept_name,
           ab.first_name AS appr_first, ab.last_name AS appr_last
    FROM payroll py
    JOIN users u ON py.user_id = u.id
    LEFT JOIN departments d ON u.department_id = d.id
    LEFT JOIN users ab ON py.approved_by = ab.id
    WHERE py.pay_period_month=? AND py.pay_period_year=?
    ORDER BY u.role, u.first_name
");
$rows->execute([$month, $year]);
$payroll_rows = $rows->fetchAll();

// All staff not yet in this payroll
$existing_ids = array_column($payroll_rows, 'user_id');
$all_staff = $pdo->query("SELECT id, first_name, last_name, staff_id, role FROM users WHERE status='active' ORDER BY role,first_name")->fetchAll();
$missing = array_filter($all_staff, fn($s) => !in_array($s['id'], $existing_ids));

// Summary
$total_gross = array_sum(array_map(fn($r) => $r['base_salary'] + $r['allowances'], $payroll_rows));
$total_deductions = array_sum(array_column($payroll_rows,'deductions')) + array_sum(array_column($payroll_rows,'tax'));
$total_net = array_sum(array_column($payroll_rows,'net_salary'));

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? '';

    if ($action === 'add_entry') {
        $uid   = (int)$_POST['user_id'];
        $base  = (float)$_POST['base_salary'];
        $allow = (float)$_POST['allowances'];
        $allow_n = trim($_POST['allowance_notes']??'');
        $deduct= (float)$_POST['deductions'];
        $deduct_n= trim($_POST['deduction_notes']??'');
        $tax   = (float)$_POST['tax'];
        $net   = $base + $allow - $deduct - $tax;
        $pmeth = $_POST['payment_method']??'bank_transfer';

        if (!$uid || $base <= 0) { $error = 'Select a staff member and enter a valid base salary.'; }
        else {
            $pdo->prepare("INSERT IGNORE INTO payroll (user_id,pay_period_month,pay_period_year,base_salary,allowances,allowance_notes,deductions,deduction_notes,tax,net_salary,payment_method) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
                ->execute([$uid,$month,$year,$base,$allow,$allow_n,$deduct,$deduct_n,$tax,$net,$pmeth]);
            header("Location:".BASE_URL."/modules/accounting/payroll.php?month=$month&year=$year&success=1"); exit();
        }
    }

    if ($action === 'mark_paid') {
        $pid = (int)$_POST['payroll_id'];
        $pdo->prepare("UPDATE payroll SET status='paid', approved_by=?, paid_at=NOW() WHERE id=?")
            ->execute([$_SESSION['user_id'], $pid]);
        log_activity($pdo,'PAYROLL_PAID','payroll',$pid,"Payroll ID $pid marked as paid");
        header("Location:".BASE_URL."/modules/accounting/payroll.php?month=$month&year=$year&success=1"); exit();
    }

    if ($action === 'approve') {
        $pid = (int)$_POST['payroll_id'];
        $pdo->prepare("UPDATE payroll SET status='approved', approved_by=? WHERE id=? AND status='pending'")
            ->execute([$_SESSION['user_id'], $pid]);
        header("Location:".BASE_URL."/modules/accounting/payroll.php?month=$month&year=$year&success=1"); exit();
    }
}

$months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div class="page-header-left">
    <h1>Payroll</h1>
    <p><?= $months[$month-1] ?> <?= $year ?> · <?= count($payroll_rows) ?> staff entries</p>
  </div>
  <div class="page-header-actions" style="gap:var(--space-sm)">
    <!-- Period Picker -->
    <form method="GET" style="display:flex;gap:var(--space-sm);align-items:center">
      <select name="month" class="form-control" style="width:130px;padding:8px 12px">
        <?php for($m=1;$m<=12;$m++): ?>
        <option value="<?=$m?>" <?=$m===$month?'selected':''?>><?= $months[$m-1] ?></option>
        <?php endfor; ?>
      </select>
      <select name="year" class="form-control" style="width:90px;padding:8px 12px">
        <?php for($y=date('Y');$y>=date('Y')-5;$y--): ?>
        <option value="<?=$y?>" <?=$y===$year?'selected':''?>><?=$y?></option>
        <?php endfor; ?>
      </select>
      <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-magnifying-glass"></i></button>
    </form>
  </div>
</div>

<?php if (isset($_GET['success'])): ?><div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Payroll updated.</div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div><?php endif; ?>

<!-- Summary Stats -->
<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:var(--space-lg);margin-bottom:var(--space-xl)">
  <?php foreach([['Gross Payroll','GHS '.number_format($total_gross,2),'fa-money-bill-wave','primary'],['Total Deductions','GHS '.number_format($total_deductions,2),'fa-circle-minus','danger'],['Net Payroll','GHS '.number_format($total_net,2),'fa-sack-dollar','success']] as [$l,$v,$i,$c]): ?>
  <div class="glass-card stat-card">
    <div class="stat-icon stat-icon-<?=$c?>"><i class="fa-solid <?=$i?>"></i></div>
    <div class="stat-value"><?=$v?></div>
    <div class="stat-label"><?=$l?></div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Add Entry (if staff missing) -->
<?php if (!empty($missing)): ?>
<div class="glass-card" style="padding:var(--space-lg);margin-bottom:var(--space-lg)">
  <h3 style="font-size:14px;font-weight:700;margin-bottom:var(--space-md)"><i class="fa-solid fa-user-plus" style="color:var(--clr-primary)"></i> Add Staff to Payroll</h3>
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="action" value="add_entry">
    <div style="display:grid;grid-template-columns:1fr 120px 110px 110px 100px 130px auto;gap:var(--space-sm);align-items:end">
      <div class="form-group" style="margin:0">
        <select name="user_id" class="form-control" required>
          <option value="">Select staff…</option>
          <?php foreach ($missing as $s): ?>
          <option value="<?=$s['id']?>"><?= htmlspecialchars($s['staff_id'].' — '.$s['first_name'].' '.$s['last_name'].' ('.ucfirst($s['role']).')') ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group" style="margin:0"><input type="number" name="base_salary" class="form-control" placeholder="Base (GHS)" min="0" step="0.01" required></div>
      <div class="form-group" style="margin:0"><input type="number" name="allowances" class="form-control" placeholder="Allowances" min="0" step="0.01" value="0"></div>
      <div class="form-group" style="margin:0"><input type="number" name="deductions" class="form-control" placeholder="Deductions" min="0" step="0.01" value="0"></div>
      <div class="form-group" style="margin:0"><input type="number" name="tax" class="form-control" placeholder="Tax" min="0" step="0.01" value="0"></div>
      <div class="form-group" style="margin:0">
        <select name="payment_method" class="form-control">
          <option value="bank_transfer">Bank Transfer</option>
          <option value="cash">Cash</option>
          <option value="mobile_money">Mobile Money</option>
        </select>
      </div>
      <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> Add</button>
    </div>
  </form>
</div>
<?php endif; ?>

<!-- Payroll Table -->
<div class="glass-card" style="overflow:hidden">
  <div class="table-wrapper" style="border:none;border-radius:0">
    <table class="data-table">
      <thead>
        <tr><th>Staff</th><th>Role</th><th>Base</th><th>Allowances</th><th>Deductions</th><th>Tax</th><th class="text-right">Net</th><th>Method</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if (empty($payroll_rows)): ?>
        <tr><td colspan="10">
          <div class="empty-state">
            <div class="empty-state-icon">💰</div>
            <h3>No payroll entries for <?= $months[$month-1].' '.$year ?></h3>
            <p>Add staff members above to generate payroll.</p>
          </div>
        </td></tr>
        <?php else: foreach ($payroll_rows as $pr):
          $bs = ['pending'=>'muted','approved'=>'info','paid'=>'success'][$pr['status']] ?? 'muted';
        ?>
        <tr>
          <td>
            <div style="font-weight:600"><?= htmlspecialchars($pr['first_name'].' '.$pr['last_name']) ?></div>
            <div class="cell-muted font-mono"><?= htmlspecialchars($pr['staff_id']) ?></div>
          </td>
          <td><span class="badge badge-info"><?= ucfirst($pr['role']) ?></span></td>
          <td>GHS <?= number_format($pr['base_salary'],2) ?></td>
          <td style="color:var(--clr-success)">+ GHS <?= number_format($pr['allowances'],2) ?></td>
          <td style="color:var(--clr-danger)">— GHS <?= number_format($pr['deductions'],2) ?></td>
          <td style="color:var(--clr-warning)">— GHS <?= number_format($pr['tax'],2) ?></td>
          <td style="font-weight:700;color:var(--clr-primary);text-align:right">GHS <?= number_format($pr['net_salary'],2) ?></td>
          <td class="text-sm"><?= ucfirst(str_replace('_',' ',$pr['payment_method'])) ?></td>
          <td><span class="badge badge-<?= $bs ?>"><?= ucfirst($pr['status']) ?></span></td>
          <td>
            <div style="display:flex;gap:4px">
              <?php if ($pr['status'] === 'pending'): ?>
              <form method="POST" style="display:inline-block">
                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="approve"><input type="hidden" name="payroll_id" value="<?=$pr['id']?>"><button type="submit" class="btn btn-secondary btn-sm" title="Approve"><i class="fa-solid fa-thumbs-up"></i></button>
              </form>
              <?php elseif ($pr['status'] === 'approved'): ?>
              <form method="POST" style="display:inline-block">
                <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="mark_paid"><input type="hidden" name="payroll_id" value="<?=$pr['id']?>"><button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-circle-check"></i> Paid</button>
              </form>
              <?php else: ?>
              <span style="font-size:12px;color:var(--clr-success)"><i class="fa-solid fa-check"></i> <?= $pr['paid_at']?date('M d',strtotime($pr['paid_at'])):'—' ?></span>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
