<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['pharmacist', 'admin']);

$page_title = 'Inventory';
$active_nav = 'inventory';

$search    = trim($_GET['search'] ?? '');
$category  = $_GET['category'] ?? 'all';
$page      = max(1, (int)($_GET['page'] ?? 1));
$per_page  = 20;
$offset    = ($page - 1) * $per_page;

$where  = ['1=1'];
$params = [];
if ($search !== '') { $where[] = "(medication_name LIKE ? OR generic_name LIKE ? OR batch_number LIKE ?)"; $like = "%$search%"; array_push($params, $like, $like, $like); }
if ($category !== 'all') { $where[] = "category = ?"; $params[] = $category; }
$where_sql = implode(' AND ', $where);

$cnt = $pdo->prepare("SELECT COUNT(*) FROM inventory WHERE $where_sql");
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$total_pages = max(1, ceil($total / $per_page));

$stmt = $pdo->prepare("SELECT * FROM inventory WHERE $where_sql ORDER BY medication_name LIMIT $per_page OFFSET $offset");
$stmt->execute($params);
$items = $stmt->fetchAll();

// Low stock count
$low_stock = $pdo->query("SELECT COUNT(*) FROM inventory WHERE quantity_in_stock <= reorder_level AND quantity_in_stock > 0")->fetchColumn();
$out_stock  = $pdo->query("SELECT COUNT(*) FROM inventory WHERE quantity_in_stock = 0")->fetchColumn();
$expiring   = $pdo->query("SELECT COUNT(*) FROM inventory WHERE expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(NOW(), INTERVAL 30 DAY) AND expiry_date >= NOW()")->fetchColumn();
$total_items = $pdo->query("SELECT COUNT(*) FROM inventory")->fetchColumn();

$categories = $pdo->query("SELECT DISTINCT category FROM inventory WHERE category IS NOT NULL ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);

$error = '';

// ADD / EDIT stock
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? '';

    if ($action === 'add_item') {
        $med_name = trim($_POST['medication_name'] ?? '');
        $generic  = trim($_POST['generic_name'] ?? '');
        $cat      = trim($_POST['category'] ?? 'tablet');
        $form     = trim($_POST['form'] ?? '');
        $unit     = trim($_POST['unit'] ?? 'tablets');
        $qty      = max(0, (int)($_POST['quantity_in_stock'] ?? 0));
        $reorder  = max(0, (int)($_POST['reorder_level'] ?? 10));
        $cost     = (float)($_POST['unit_cost'] ?? 0);
        $sell     = (float)($_POST['selling_price'] ?? 0);
        $supplier = trim($_POST['supplier'] ?? '');
        $batch    = trim($_POST['batch_number'] ?? '');
        $expiry   = $_POST['expiry_date'] ?: null;
        $req_rx   = isset($_POST['requires_prescription']) ? 1 : 0;

        if (!$med_name) { $error = 'Medication name is required.'; }
        else {
            $pdo->prepare("INSERT INTO inventory (medication_name,generic_name,category,form,unit,quantity_in_stock,reorder_level,unit_cost,selling_price,supplier,batch_number,expiry_date,requires_prescription) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
                ->execute([$med_name,$generic,$cat,$form,$unit,$qty,$reorder,$cost,$sell,$supplier,$batch,$expiry,$req_rx]);
            log_activity($pdo,'ADD_INVENTORY','inventory',$pdo->lastInsertId(),"Added $qty units of $med_name");
            header('Location:'.BASE_URL.'/modules/accounting/inventory.php?success=1'); exit();
        }
    }

    if ($action === 'restock') {
        $inv_id = (int)($_POST['inventory_id'] ?? 0);
        $qty_add = max(1, (int)($_POST['qty_add'] ?? 0));
        $cost = (float)($_POST['unit_cost'] ?? 0);
        $pdo->prepare("UPDATE inventory SET quantity_in_stock=quantity_in_stock+?, unit_cost=IF(?>0,?,unit_cost), updated_at=NOW() WHERE id=?")
            ->execute([$qty_add, $cost, $cost, $inv_id]);
        $pdo->prepare("INSERT INTO inventory_transactions (inventory_id,transaction_type,quantity,unit_cost,performed_by,notes) VALUES (?,?,?,?,?,?)")
            ->execute([$inv_id,'restock',$qty_add,$cost,$_SESSION['user_id'],'Manual restock']);
        log_activity($pdo,'RESTOCK','inventory',$inv_id,"Restocked $qty_add units");
        header('Location:'.BASE_URL.'/modules/accounting/inventory.php?success=1'); exit();
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.inv-card-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:var(--space-lg); margin-bottom:var(--space-xl); }
@media(max-width:900px){.inv-card-grid{grid-template-columns:repeat(2,1fr);}}
.stock-badge { padding:3px 10px; border-radius:var(--radius-full); font-size:11px; font-weight:700; }
.stock-ok    { background:rgba(34,197,94,0.15); color:var(--clr-success); }
.stock-low   { background:rgba(245,158,11,0.15); color:var(--clr-warning); }
.stock-out   { background:rgba(239,68,68,0.15);  color:var(--clr-danger); }
.restock-form { display:flex; gap:var(--space-sm); align-items:center; }
</style>

<div class="page-header">
  <div class="page-header-left">
    <h1>Pharmacy Inventory</h1>
    <p><?= $total_items ?> medications tracked · <?= $low_stock ?> low stock · <?= $out_stock ?> out of stock</p>
  </div>
  <div class="page-header-actions">
    <button class="btn btn-primary" onclick="document.getElementById('add-modal').classList.add('open')">
      <i class="fa-solid fa-plus"></i> Add Medication
    </button>
  </div>
</div>

<?php if (isset($_GET['success'])): ?><div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Inventory updated.</div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div><?php endif; ?>

<!-- Alert Cards -->
<div class="inv-card-grid">
  <?php foreach ([
    ['Total Items','fa-boxes-stacked','primary',$total_items,'medications tracked'],
    ['Low Stock','fa-triangle-exclamation','warning',$low_stock,'at or below reorder level'],
    ['Out of Stock','fa-ban','danger',$out_stock,'medications depleted'],
    ['Expiring Soon','fa-calendar-xmark','warning',$expiring,'within 30 days'],
  ] as [$l,$i,$c,$v,$sub]): ?>
  <div class="glass-card stat-card">
    <div class="stat-icon stat-icon-<?=$c?>"><i class="fa-solid <?=$i?>"></i></div>
    <div class="stat-value"><?=$v?></div>
    <div class="stat-label"><?=$l?></div>
    <div style="font-size:11px;color:var(--txt-muted);margin-top:2px"><?=$sub?></div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Filters -->
<form method="GET" style="display:flex;gap:var(--space-sm);margin-bottom:var(--space-lg);align-items:center;flex-wrap:wrap" id="filter-form">
  <input type="search" name="search" placeholder="Search medication…" value="<?= htmlspecialchars($search) ?>" class="form-control" style="width:240px;padding:8px 12px" id="search-input">
  <select name="category" class="form-control" style="width:160px;padding:8px 12px" onchange="this.form.submit()">
    <option value="all" <?=$category==='all'?'selected':''?>>All Categories</option>
    <?php foreach ($categories as $cat): ?>
    <option value="<?=$cat?>" <?=$category===$cat?'selected':''?>><?= ucfirst($cat) ?></option>
    <?php endforeach; ?>
  </select>
  <?php if ($search||$category!=='all'): ?><a href="?" class="btn btn-ghost btn-sm"><i class="fa-solid fa-xmark"></i> Clear</a><?php endif; ?>
</form>

<!-- Table -->
<div class="glass-card" style="overflow:hidden">
  <div class="table-wrapper" style="border:none;border-radius:0">
    <table class="data-table">
      <thead><tr><th>Medication</th><th>Category</th><th>Stock</th><th>Reorder At</th><th>Expiry</th><th>Unit Cost</th><th>Selling</th><th>Restock</th></tr></thead>
      <tbody>
        <?php if (empty($items)): ?>
        <tr><td colspan="8"><div class="empty-state"><div class="empty-state-icon">💊</div><h3>No medications found</h3><p>Add your first medication to start tracking inventory.</p></div></td></tr>
        <?php else: foreach ($items as $item):
          $stock_class = $item['quantity_in_stock'] == 0 ? 'stock-out' : ($item['quantity_in_stock'] <= $item['reorder_level'] ? 'stock-low' : 'stock-ok');
          $expired = $item['expiry_date'] && strtotime($item['expiry_date']) < time();
          $expiring_soon = $item['expiry_date'] && strtotime($item['expiry_date']) <= strtotime('+30 days') && !$expired;
        ?>
        <tr <?= $item['quantity_in_stock']==0?'style="background:rgba(239,68,68,0.04)"':'' ?>>
          <td>
            <div style="font-weight:600"><?= htmlspecialchars($item['medication_name']) ?></div>
            <?php if ($item['generic_name']): ?><div class="cell-muted"><?= htmlspecialchars($item['generic_name']) ?></div><?php endif; ?>
            <?php if ($item['requires_prescription']): ?><span class="badge badge-warning" style="font-size:10px">Rx Required</span><?php endif; ?>
          </td>
          <td class="text-sm"><?= ucfirst(htmlspecialchars($item['category']??'—')) ?></td>
          <td>
            <span class="stock-badge <?= $stock_class ?>"><?= $item['quantity_in_stock'] ?> <?= htmlspecialchars($item['unit']) ?></span>
          </td>
          <td class="text-sm text-muted"><?= $item['reorder_level'] ?></td>
          <td class="text-sm <?= $expired?'text-danger':($expiring_soon?'':'text-muted') ?>">
            <?= $item['expiry_date'] ? date('M Y', strtotime($item['expiry_date'])) . ($expired?' (Expired)':($expiring_soon?' ⚠':'')):'—' ?>
          </td>
          <td class="text-sm">GHS <?= number_format($item['unit_cost'],2) ?></td>
          <td class="text-sm" style="color:var(--clr-success)">GHS <?= number_format($item['selling_price'],2) ?></td>
          <td>
            <form method="POST" class="restock-form">
              <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
              <input type="hidden" name="action" value="restock">
              <input type="hidden" name="inventory_id" value="<?= $item['id'] ?>">
              <input type="number" name="qty_add" class="form-control" value="10" min="1" style="width:65px;padding:5px 8px;text-align:center">
              <button type="submit" class="btn btn-secondary btn-sm" title="Restock"><i class="fa-solid fa-plus"></i></button>
            </form>
          </td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($total_pages>1): ?>
  <div class="pagination"><span><?=$total?> items</span><div class="pagination-controls">
    <?php if($page>1):?><a href="?page=<?=$page-1?>&search=<?=urlencode($search)?>&category=<?=$category?>" class="page-btn"><i class="fa-solid fa-chevron-left"></i></a><?php endif;?>
    <?php for($i=max(1,$page-2);$i<=min($total_pages,$page+2);$i++):?><a href="?page=<?=$i?>&search=<?=urlencode($search)?>&category=<?=$category?>" class="page-btn <?=$i==$page?'active':''?>"><?=$i?></a><?php endfor;?>
    <?php if($page<$total_pages):?><a href="?page=<?=$page+1?>&search=<?=urlencode($search)?>&category=<?=$category?>" class="page-btn"><i class="fa-solid fa-chevron-right"></i></a><?php endif;?>
  </div></div>
  <?php endif; ?>
</div>

<!-- Add Medication Modal -->
<div class="modal-overlay" id="add-modal">
  <div class="modal-box" style="width:560px;max-height:85vh;overflow-y:auto">
    <div class="modal-header">
      <h3>Add Medication to Inventory</h3>
      <button class="modal-close" onclick="document.getElementById('add-modal').classList.remove('open')"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <form method="POST" style="padding:var(--space-lg)">
      <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="add_item">
      <div class="form-row-2">
        <div class="form-group"><label class="form-label">Medication Name *</label><input type="text" name="medication_name" class="form-control" required></div>
        <div class="form-group"><label class="form-label">Generic Name</label><input type="text" name="generic_name" class="form-control"></div>
      </div>
      <div class="form-row-2">
        <div class="form-group"><label class="form-label">Category</label>
          <select name="category" class="form-control"><option value="tablet">Tablet</option><option value="capsule">Capsule</option><option value="syrup">Syrup</option><option value="injection">Injection</option><option value="cream">Cream</option><option value="other">Other</option></select>
        </div>
        <div class="form-group"><label class="form-label">Form (e.g. 500mg, 5ml)</label><input type="text" name="form" class="form-control"></div>
      </div>
      <div class="form-row-2">
        <div class="form-group"><label class="form-label">Unit</label><input type="text" name="unit" class="form-control" value="tablets"></div>
        <div class="form-group"><label class="form-label">Initial Stock Qty *</label><input type="number" name="quantity_in_stock" class="form-control" min="0" value="0" required></div>
      </div>
      <div class="form-row-2">
        <div class="form-group"><label class="form-label">Reorder Level</label><input type="number" name="reorder_level" class="form-control" value="10" min="0"></div>
        <div class="form-group"><label class="form-label">Expiry Date</label><input type="date" name="expiry_date" class="form-control"></div>
      </div>
      <div class="form-row-2">
        <div class="form-group"><label class="form-label">Unit Cost (GHS)</label><input type="number" name="unit_cost" class="form-control" step="0.01" min="0" value="0"></div>
        <div class="form-group"><label class="form-label">Selling Price (GHS)</label><input type="number" name="selling_price" class="form-control" step="0.01" min="0" value="0"></div>
      </div>
      <div class="form-row-2">
        <div class="form-group"><label class="form-label">Supplier</label><input type="text" name="supplier" class="form-control"></div>
        <div class="form-group"><label class="form-label">Batch Number</label><input type="text" name="batch_number" class="form-control"></div>
      </div>
      <div class="form-group">
        <label style="display:flex;align-items:center;gap:var(--space-sm);cursor:pointer">
          <input type="checkbox" name="requires_prescription" style="width:16px;height:16px;accent-color:var(--clr-primary)">
          <span class="form-label" style="margin:0">Requires prescription</span>
        </label>
      </div>
      <div style="display:flex;justify-content:flex-end;gap:var(--space-sm);border-top:1px solid var(--clr-border);padding-top:var(--space-md)">
        <button type="button" class="btn btn-ghost" onclick="document.getElementById('add-modal').classList.remove('open')">Cancel</button>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add to Inventory</button>
      </div>
    </form>
  </div>
</div>

<script>
let st;
document.getElementById('search-input').addEventListener('input',function(){clearTimeout(st);st=setTimeout(()=>document.getElementById('filter-form').submit(),500);});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
