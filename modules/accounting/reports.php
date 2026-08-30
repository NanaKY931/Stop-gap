<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['admin']);

$page_title = 'Financial Reports';
$active_nav = 'reports';

$year  = (int)($_GET['year']  ?? date('Y'));
$month = (int)($_GET['month'] ?? 0); // 0 = full year

// === Revenue by month ===
$rev = $pdo->prepare("
    SELECT MONTH(payment_date) AS m, SUM(amount) AS total
    FROM payments WHERE YEAR(payment_date)=?
    GROUP BY MONTH(payment_date) ORDER BY m
");
$rev->execute([$year]);
$revenue_monthly = array_fill(1,12,0);
foreach ($rev->fetchAll() as $r) $revenue_monthly[(int)$r['m']] = (float)$r['total'];

// === Expenses by month ===
$exp = $pdo->prepare("
    SELECT MONTH(expense_date) AS m, SUM(amount) AS total
    FROM expenses WHERE YEAR(expense_date)=?
    GROUP BY MONTH(expense_date) ORDER BY m
");
$exp->execute([$year]);
$expense_monthly = array_fill(1,12,0);
foreach ($exp->fetchAll() as $r) $expense_monthly[(int)$r['m']] = (float)$r['total'];

// Profit = revenue - expenses
$profit_monthly = [];
for ($m=1;$m<=12;$m++) $profit_monthly[$m] = $revenue_monthly[$m] - $expense_monthly[$m];

// === Totals ===
$total_revenue  = array_sum($revenue_monthly);
$total_expenses = array_sum($expense_monthly);
$total_profit   = $total_revenue - $total_expenses;

// === Outstanding invoices ===
$outstanding = $pdo->query("SELECT SUM(balance_due) FROM invoices WHERE status NOT IN ('paid','waived','cancelled')")->fetchColumn();
$overdue_cnt = $pdo->query("SELECT COUNT(*) FROM invoices WHERE status='overdue' OR (due_date<NOW() AND balance_due>0)")->fetchColumn();

// === Expense by category ===
$exp_cat = $pdo->prepare("SELECT category, SUM(amount) AS total FROM expenses WHERE YEAR(expense_date)=? GROUP BY category ORDER BY total DESC");
$exp_cat->execute([$year]);
$exp_cat = $exp_cat->fetchAll();

// === Recent payments ===
$recent_pay = $pdo->query("SELECT py.payment_ref, py.amount, py.payment_method, py.payment_date, p.first_name, p.last_name FROM payments py JOIN patients p ON py.patient_id=p.id ORDER BY py.payment_date DESC LIMIT 8")->fetchAll();

// === Patients registered by month ===
$pt_m = $pdo->prepare("SELECT MONTH(created_at) AS m, COUNT(*) AS cnt FROM patients WHERE YEAR(created_at)=? GROUP BY MONTH(created_at)");
$pt_m->execute([$year]);
$patients_monthly = array_fill(1,12,0);
foreach ($pt_m->fetchAll() as $r) $patients_monthly[(int)$r['m']] = (int)$r['cnt'];

$months_short = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
require_once __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<style>
.report-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:var(--space-lg); margin-bottom:var(--space-xl); }
@media(max-width:900px){.report-grid{grid-template-columns:repeat(2,1fr);}}
.chart-card { padding:var(--space-xl); }
.chart-card h3 { font-size:14px; font-weight:700; margin-bottom:var(--space-lg); color:var(--txt-secondary); }
canvas { max-height:280px; }
.kpi-delta { font-size:12px; margin-top:4px; }
.kpi-delta.pos { color:var(--clr-success); }
.kpi-delta.neg { color:var(--clr-danger); }
</style>

<!-- Page Header -->
<div class="page-header">
  <div class="page-header-left">
    <h1>Financial Reports</h1>
    <p>Facility performance overview · <?= $year ?></p>
  </div>
  <div class="page-header-actions">
    <form method="GET" style="display:flex;gap:var(--space-sm)">
      <select name="year" class="form-control" style="width:100px;padding:8px 12px">
        <?php for($y=date('Y');$y>=date('Y')-5;$y--): ?>
        <option value="<?=$y?>" <?=$y===$year?'selected':''?>><?=$y?></option>
        <?php endfor; ?>
      </select>
      <button type="submit" class="btn btn-secondary btn-sm"><i class="fa-solid fa-rotate"></i> Load</button>
    </form>
  </div>
</div>

<!-- KPI Row -->
<div class="report-grid">
  <?php
  $kpis = [
    ['Total Revenue',   'GHS '.number_format($total_revenue,2),  'fa-arrow-trend-up',       'success', $total_revenue>0?'↑ Collected this year':''],
    ['Total Expenses',  'GHS '.number_format($total_expenses,2), 'fa-arrow-trend-down',      'danger',  $total_expenses>0?'↓ Spent this year':''],
    ['Net Profit',      'GHS '.number_format($total_profit,2),   'fa-sack-dollar',            $total_profit>=0?'success':'danger', ''],
    ['Outstanding',     'GHS '.number_format((float)$outstanding,2), 'fa-hourglass-half',    'warning', $overdue_cnt.' invoice(s) overdue'],
  ];
  foreach ($kpis as [$l,$v,$i,$c,$sub]): ?>
  <div class="glass-card stat-card">
    <div class="stat-icon stat-icon-<?=$c?>"><i class="fa-solid <?=$i?>"></i></div>
    <div class="stat-value" style="font-size:20px"><?=$v?></div>
    <div class="stat-label"><?=$l?></div>
    <?php if ($sub): ?><div class="kpi-delta <?=$c==='success'?'pos':'neg'?>"><?=$sub?></div><?php endif; ?>
  </div>
  <?php endforeach; ?>
</div>

<!-- Charts Row -->
<div style="display:grid;grid-template-columns:2fr 1fr;gap:var(--space-lg);margin-bottom:var(--space-lg)">

  <!-- Revenue vs Expenses Bar Chart -->
  <div class="glass-card chart-card">
    <h3><i class="fa-solid fa-chart-bar" style="color:var(--clr-primary)"></i> Revenue vs Expenses (<?= $year ?>)</h3>
    <canvas id="rev-exp-chart"></canvas>
  </div>

  <!-- Expense Category Donut -->
  <div class="glass-card chart-card">
    <h3><i class="fa-solid fa-chart-pie" style="color:var(--clr-primary)"></i> Expenses by Category</h3>
    <?php if (empty($exp_cat)): ?>
    <div style="text-align:center;color:var(--txt-muted);padding:var(--space-2xl) 0;font-size:13px">No expense data yet.</div>
    <?php else: ?>
    <canvas id="exp-cat-chart"></canvas>
    <?php endif; ?>
  </div>

</div>

<!-- Patients + Recent Payments -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:var(--space-lg);margin-bottom:var(--space-lg)">

  <!-- Patients Registered -->
  <div class="glass-card chart-card">
    <h3><i class="fa-solid fa-hospital-user" style="color:var(--clr-primary)"></i> Patients Registered (<?= $year ?>)</h3>
    <canvas id="patients-chart"></canvas>
  </div>

  <!-- Recent Payments -->
  <div class="glass-card" style="padding:var(--space-xl)">
    <h3 style="font-size:14px;font-weight:700;margin-bottom:var(--space-lg);color:var(--txt-secondary)"><i class="fa-solid fa-clock-rotate-left" style="color:var(--clr-primary)"></i> Recent Payments</h3>
    <?php if (empty($recent_pay)): ?>
    <div style="color:var(--txt-muted);font-size:13px;text-align:center;padding:var(--space-xl)">No payments recorded yet.</div>
    <?php else: foreach ($recent_pay as $py): ?>
    <div style="display:flex;justify-content:space-between;align-items:center;padding:var(--space-sm) 0;border-bottom:1px solid var(--clr-border);font-size:13px">
      <div>
        <div style="font-weight:600"><?= htmlspecialchars($py['first_name'].' '.$py['last_name']) ?></div>
        <div style="color:var(--txt-muted);font-size:12px"><?= ucfirst(str_replace('_',' ',$py['payment_method'])) ?> · <?= date('M d, H:i',strtotime($py['payment_date'])) ?></div>
      </div>
      <span style="font-weight:700;color:var(--clr-success)">+GHS <?= number_format($py['amount'],2) ?></span>
    </div>
    <?php endforeach; endif; ?>
  </div>

</div>

<!-- Profit / Loss Line Chart -->
<div class="glass-card chart-card" style="margin-bottom:var(--space-lg)">
  <h3><i class="fa-solid fa-chart-line" style="color:var(--clr-primary)"></i> Net Profit / Loss (<?= $year ?>)</h3>
  <canvas id="profit-chart"></canvas>
</div>

<script>
const months = <?= json_encode(array_values($months_short)) ?>;
const revenue  = <?= json_encode(array_values($revenue_monthly)) ?>;
const expenses = <?= json_encode(array_values($expense_monthly)) ?>;
const profit   = <?= json_encode(array_values($profit_monthly)) ?>;
const patients = <?= json_encode(array_values($patients_monthly)) ?>;

const gridColor = 'rgba(255,255,255,0.05)';
const baseOpts  = { responsive:true, maintainAspectRatio:true, plugins:{ legend:{ labels:{ color:'rgba(255,255,255,0.7)', font:{size:12} } } }, scales:{ x:{ ticks:{ color:'rgba(255,255,255,0.5)' }, grid:{ color:gridColor } }, y:{ ticks:{ color:'rgba(255,255,255,0.5)', callback:v=>'GHS '+v.toLocaleString() }, grid:{ color:gridColor }, beginAtZero:true } } };

// Revenue vs Expenses
new Chart(document.getElementById('rev-exp-chart'), {
  type:'bar',
  data:{ labels:months, datasets:[
    { label:'Revenue', data:revenue,  backgroundColor:'rgba(0,212,170,0.7)', borderRadius:4 },
    { label:'Expenses',data:expenses, backgroundColor:'rgba(239,68,68,0.6)', borderRadius:4 }
  ]},
  options: baseOpts
});

// Profit Line
new Chart(document.getElementById('profit-chart'), {
  type:'line',
  data:{ labels:months, datasets:[{
    label:'Net Profit',
    data:profit,
    borderColor:'#00d4aa',
    backgroundColor:'rgba(0,212,170,0.08)',
    borderWidth:2,
    fill:true,
    tension:0.4,
    pointBackgroundColor: profit.map(v=>v>=0?'#00d4aa':'#ef4444'),
    pointRadius:5
  }]},
  options:{...baseOpts, scales:{...baseOpts.scales, y:{...baseOpts.scales.y, ticks:{...baseOpts.scales.y.ticks, callback:v=>(v>=0?'+':'')+' GHS '+v.toLocaleString()}}}}
});

// Patients Line
new Chart(document.getElementById('patients-chart'), {
  type:'line',
  data:{ labels:months, datasets:[{ label:'New Patients', data:patients, borderColor:'#4f8ef7', backgroundColor:'rgba(79,142,247,0.1)', fill:true, tension:0.4, borderWidth:2, pointBackgroundColor:'#4f8ef7' }]},
  options:{...baseOpts, scales:{...baseOpts.scales, y:{...baseOpts.scales.y, ticks:{ color:'rgba(255,255,255,0.5)' }, beginAtZero:true}}}
});

// Expenses Donut
<?php if (!empty($exp_cat)): ?>
const cats = <?= json_encode(array_column($exp_cat,'category')) ?>;
const catTotals = <?= json_encode(array_map(fn($r)=>(float)$r['total'],$exp_cat)) ?>;
new Chart(document.getElementById('exp-cat-chart'), {
  type:'doughnut',
  data:{ labels:cats, datasets:[{ data:catTotals, backgroundColor:['rgba(0,212,170,0.8)','rgba(79,142,247,0.8)','rgba(245,158,11,0.8)','rgba(239,68,68,0.8)','rgba(139,92,246,0.8)','rgba(156,163,175,0.7)'], borderWidth:0 }]},
  options:{ responsive:true, plugins:{ legend:{ position:'bottom', labels:{ color:'rgba(255,255,255,0.7)', padding:10, font:{size:11} } } } }
});
<?php endif; ?>
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
