<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['admin']);

$page_title = 'Create Invoice';
$active_nav = 'billing';

$edit_id    = (int)($_GET['id'] ?? 0);
$patient_id = (int)($_GET['patient_id'] ?? 0);

$invoice = null;
$inv_items = [];

if ($edit_id) {
    $stmt = $pdo->prepare("SELECT i.*, p.first_name, p.last_name, p.patient_id AS pid FROM invoices i JOIN patients p ON i.patient_id=p.id WHERE i.id=?");
    $stmt->execute([$edit_id]);
    $invoice = $stmt->fetch();
    if ($invoice) {
        $patient_id = $invoice['patient_id'];
        $items_stmt = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id=?");
        $items_stmt->execute([$edit_id]);
        $inv_items = $items_stmt->fetchAll();
    }
}

$patients = $pdo->query("SELECT id, patient_id, first_name, last_name FROM patients ORDER BY first_name,last_name")->fetchAll();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $pt_id    = (int)($_POST['patient_id'] ?? 0);
    $due_date = $_POST['due_date'] ?: null;
    $notes    = trim($_POST['notes'] ?? '');
    $discount = max(0, (float)($_POST['discount'] ?? 0));
    $tax_pct  = max(0, (float)($_POST['tax_pct'] ?? 0));
    $status   = $_POST['status'] ?? 'draft';
    $items    = $_POST['items'] ?? [];

    if (!$pt_id) { $error = 'Please select a patient.'; }
    elseif (empty(array_filter(array_column($items,'description')))) { $error = 'Add at least one line item.'; }
    else {
        try {
            $pdo->beginTransaction();

            // Calculate totals
            $subtotal = 0;
            foreach ($items as $item) {
                if (empty(trim($item['description'] ?? ''))) continue;
                $subtotal += (float)($item['unit_price']??0) * max(1,(int)($item['quantity']??1));
            }
            $discount_amt = min($subtotal, $discount);
            $taxable      = $subtotal - $discount_amt;
            $tax_amt      = round($taxable * ($tax_pct / 100), 2);
            $total        = $taxable + $tax_amt;
            $balance      = $total - (float)($invoice['amount_paid'] ?? 0);

            if ($edit_id && $invoice) {
                $pdo->prepare("UPDATE invoices SET patient_id=?,subtotal=?,discount=?,tax=?,total_amount=?,balance_due=?,status=?,due_date=?,notes=?,updated_at=NOW() WHERE id=?")
                    ->execute([$pt_id,$subtotal,$discount_amt,$tax_amt,$total,$balance,$status,$due_date,$notes,$edit_id]);
                $pdo->prepare("DELETE FROM invoice_items WHERE invoice_id=?")->execute([$edit_id]);
                $inv_id = $edit_id;
                $ref = $invoice['invoice_ref'];
            } else {
                $ref = generate_ref('INV');
                $pdo->prepare("INSERT INTO invoices (invoice_ref,patient_id,created_by,subtotal,discount,tax,total_amount,balance_due,status,due_date,notes) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
                    ->execute([$ref,$pt_id,$_SESSION['user_id'],$subtotal,$discount_amt,$tax_amt,$total,$balance,$status,$due_date,$notes]);
                $inv_id = $pdo->lastInsertId();
            }

            $item_stmt = $pdo->prepare("INSERT INTO invoice_items (invoice_id,item_type,description,quantity,unit_price,amount,reference_id) VALUES (?,?,?,?,?,?,?)");
            foreach ($items as $item) {
                if (empty(trim($item['description']??''))) continue;
                $qty = max(1,(int)($item['quantity']??1));
                $up  = (float)($item['unit_price']??0);
                $item_stmt->execute([$inv_id,$item['type']??'other',trim($item['description']),$qty,$up,$qty*$up,$item['ref_id']??null]);
            }

            $pdo->commit();
            log_activity($pdo,$edit_id?'UPDATE_INVOICE':'CREATE_INVOICE','invoice',$inv_id,"Invoice $ref for patient $pt_id");
            header('Location:'.BASE_URL.'/modules/accounting/billing.php?success='.urlencode("Invoice $ref saved."));
            exit();
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Failed to save invoice: '.$e->getMessage();
        }
    }
}

// Load recent prescriptions for quick-add
$recent_rx = [];
if ($patient_id) {
    $rx_stmt = $pdo->prepare("SELECT pr.id, pr.prescription_ref, pr.created_at FROM prescriptions pr WHERE pr.patient_id=? AND pr.status='fulfilled' ORDER BY pr.created_at DESC LIMIT 5");
    $rx_stmt->execute([$patient_id]);
    $recent_rx = $rx_stmt->fetchAll();
}

$v = fn($k,$d='') => htmlspecialchars($_POST[$k] ?? $invoice[$k] ?? $d);
require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.line-item-row { background:var(--clr-surface); border:1px solid var(--clr-border); border-radius:var(--radius-md); padding:var(--space-md); margin-bottom:var(--space-sm); display:grid; grid-template-columns:1fr auto 110px 110px auto; gap:var(--space-sm); align-items:center; }
.line-item-row:hover { border-color:var(--clr-border-2); }
.line-amount { font-weight:700; text-align:right; color:var(--clr-primary); min-width:90px; }
.totals-box { background:var(--clr-surface); border:1px solid var(--clr-border); border-radius:var(--radius-md); padding:var(--space-lg); }
.total-row { display:flex; justify-content:space-between; padding:6px 0; font-size:14px; border-bottom:1px solid var(--clr-border); }
.total-row:last-child { border-bottom:none; font-size:18px; font-weight:800; color:var(--clr-primary); padding-top:var(--space-md); }
</style>

<div class="page-header">
  <div class="page-header-left">
    <nav class="breadcrumb"><a href="<?= BASE_URL ?>/modules/accounting/billing.php">Billing</a><span class="sep">›</span><span class="current"><?= $edit_id?'Edit Invoice':'New Invoice' ?></span></nav>
    <h1><?= $edit_id?'Edit Invoice':'Create Invoice' ?></h1>
    <p>Add line items and generate a patient invoice</p>
  </div>
</div>

<?php if ($error): ?><div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div><?php endif; ?>

<form method="POST" id="inv-form">
  <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
<div style="display:grid;grid-template-columns:1fr 280px;gap:var(--space-xl)">

  <!-- LEFT -->
  <div>
    <div class="glass-card-elevated" style="padding:var(--space-xl);margin-bottom:var(--space-lg)">

      <!-- Patient -->
      <div class="form-group">
        <label class="form-label">Patient *</label>
        <?php if ($invoice): ?>
          <div style="padding:10px 14px;background:var(--clr-bg-3);border:1px solid var(--clr-border);border-radius:var(--radius-md);font-weight:600">
            <?= htmlspecialchars($invoice['first_name'].' '.$invoice['last_name']) ?> — <span class="patient-id-pill"><?= $invoice['pid'] ?></span>
          </div>
          <input type="hidden" name="patient_id" value="<?= $invoice['patient_id'] ?>">
        <?php else: ?>
          <select name="patient_id" class="form-control" required id="pt-select">
            <option value="">Select patient…</option>
            <?php foreach ($patients as $pt): ?>
            <option value="<?= $pt['id'] ?>" <?= ($_POST['patient_id']??$patient_id)==$pt['id']?'selected':'' ?>>
              <?= htmlspecialchars($pt['patient_id'].' — '.$pt['first_name'].' '.$pt['last_name']) ?>
            </option>
            <?php endforeach; ?>
          </select>
        <?php endif; ?>
      </div>

      <div class="form-row-2">
        <div class="form-group">
          <label class="form-label">Due Date</label>
          <input type="date" name="due_date" class="form-control" value="<?= $v('due_date') ?>" min="<?= date('Y-m-d') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Status</label>
          <select name="status" class="form-control">
            <?php foreach(['draft'=>'Draft','issued'=>'Issued (Send to Patient)','paid'=>'Paid','waived'=>'Waived'] as $k=>$l): ?>
            <option value="<?=$k?>" <?= $v('status','draft')===$k?'selected':'' ?>><?= $l ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <!-- Line Items -->
      <div style="border-top:1px solid var(--clr-border);padding-top:var(--space-lg);margin-top:var(--space-md)">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--space-md)">
          <h3 style="font-size:14px;font-weight:700"><i class="fa-solid fa-list-ul" style="color:var(--clr-primary)"></i> Line Items</h3>
          <button type="button" class="btn btn-secondary btn-sm" onclick="addItem()"><i class="fa-solid fa-plus"></i> Add Line</button>
        </div>
        <!-- Header row -->
        <div style="display:grid;grid-template-columns:1fr auto 110px 110px auto;gap:var(--space-sm);padding:0 var(--space-md) var(--space-sm);font-size:11px;font-weight:700;color:var(--txt-muted);text-transform:uppercase;letter-spacing:1px">
          <span>Description</span><span>Type</span><span>Qty</span><span>Unit Price</span><span></span>
        </div>
        <div id="items-container">
          <?php
          $prefill = !empty($inv_items) ? $inv_items : [['item_type'=>'consultation','description'=>'','quantity'=>1,'unit_price'=>0]];
          foreach ($prefill as $i => $item): ?>
          <div class="line-item-row" id="li-<?= $i ?>">
            <input type="text" name="items[<?=$i?>][description]" class="form-control" placeholder="Description…" value="<?= htmlspecialchars($item['description']??'') ?>" required>
            <select name="items[<?=$i?>][type]" class="form-control" style="width:130px">
              <?php foreach(['consultation'=>'Consult','procedure'=>'Procedure','prescription'=>'Prescription','lab'=>'Lab','imaging'=>'Imaging','accommodation'=>'Ward','other'=>'Other'] as $k=>$l): ?>
              <option value="<?=$k?>" <?= ($item['item_type']??'other')===$k?'selected':'' ?>><?=$l?></option>
              <?php endforeach; ?>
            </select>
            <input type="number" name="items[<?=$i?>][quantity]" class="form-control item-qty" value="<?= (int)($item['quantity']??1) ?>" min="1" style="text-align:center">
            <input type="number" name="items[<?=$i?>][unit_price]" class="form-control item-price" value="<?= number_format((float)($item['unit_price']??0),2,'.','') ?>" min="0" step="0.01" placeholder="0.00">
            <?php if ($i>0): ?>
            <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('li-<?=$i?>').remove();recalcTotals()" style="color:var(--clr-danger)"><i class="fa-solid fa-trash"></i></button>
            <?php else: ?>
            <span style="width:36px"></span>
            <?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Notes -->
      <div class="form-group" style="margin-top:var(--space-lg)">
        <label class="form-label">Notes / Terms</label>
        <textarea name="notes" class="form-control" rows="2" placeholder="Payment terms, insurance info, additional notes…"><?= $v('notes') ?></textarea>
      </div>

    </div>
  </div>

  <!-- RIGHT: Totals -->
  <div>
    <div class="glass-card-elevated" style="padding:var(--space-xl);position:sticky;top:var(--space-lg)">
      <h3 style="font-size:14px;font-weight:700;margin-bottom:var(--space-lg)"><i class="fa-solid fa-calculator" style="color:var(--clr-primary)"></i> Invoice Total</h3>

      <div class="form-group">
        <label class="form-label">Discount (GHS)</label>
        <input type="number" name="discount" id="discount" class="form-control" value="<?= $v('discount','0') ?>" min="0" step="0.01" oninput="recalcTotals()">
      </div>
      <div class="form-group">
        <label class="form-label">Tax / VAT (%)</label>
        <input type="number" name="tax_pct" id="tax_pct" class="form-control" value="<?= $v('tax_pct','0') ?>" min="0" max="100" step="0.1" oninput="recalcTotals()">
      </div>

      <div class="totals-box" style="margin-top:var(--space-lg)">
        <div class="total-row"><span style="color:var(--txt-muted)">Subtotal</span><span id="t-subtotal">GHS 0.00</span></div>
        <div class="total-row"><span style="color:var(--txt-muted)">Discount</span><span id="t-discount" style="color:var(--clr-danger)">— GHS 0.00</span></div>
        <div class="total-row"><span style="color:var(--txt-muted)">Tax</span><span id="t-tax">+ GHS 0.00</span></div>
        <div class="total-row"><span>Total Due</span><span id="t-total">GHS 0.00</span></div>
      </div>

      <div style="display:flex;flex-direction:column;gap:var(--space-sm);margin-top:var(--space-xl)">
        <button type="submit" class="btn btn-primary w-full" style="justify-content:center">
          <i class="fa-solid fa-floppy-disk"></i> <?= $edit_id?'Update Invoice':'Generate Invoice' ?>
        </button>
        <a href="<?= BASE_URL ?>/modules/accounting/billing.php" class="btn btn-ghost w-full" style="justify-content:center">Cancel</a>
      </div>
    </div>
  </div>

</div>
</form>

<script>
let itemCount = <?= count($prefill) ?>;

function addItem() {
  const i = itemCount++;
  const row = `<div class="line-item-row" id="li-${i}">
    <input type="text" name="items[${i}][description]" class="form-control" placeholder="Description…" required>
    <select name="items[${i}][type]" class="form-control" style="width:130px">
      <option value="consultation">Consult</option><option value="procedure">Procedure</option>
      <option value="prescription">Prescription</option><option value="lab">Lab</option>
      <option value="imaging">Imaging</option><option value="accommodation">Ward</option><option value="other">Other</option>
    </select>
    <input type="number" name="items[${i}][quantity]" class="form-control item-qty" value="1" min="1" style="text-align:center" oninput="recalcTotals()">
    <input type="number" name="items[${i}][unit_price]" class="form-control item-price" value="0.00" min="0" step="0.01" placeholder="0.00" oninput="recalcTotals()">
    <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('li-${i}').remove();recalcTotals()" style="color:var(--clr-danger)"><i class="fa-solid fa-trash"></i></button>
  </div>`;
  document.getElementById('items-container').insertAdjacentHTML('beforeend', row);
}

function recalcTotals() {
  let subtotal = 0;
  document.querySelectorAll('.line-item-row').forEach(row => {
    const qty = parseFloat(row.querySelector('.item-qty')?.value || 0);
    const price = parseFloat(row.querySelector('.item-price')?.value || 0);
    subtotal += qty * price;
  });
  const discount = Math.min(subtotal, parseFloat(document.getElementById('discount')?.value || 0));
  const taxPct   = parseFloat(document.getElementById('tax_pct')?.value || 0);
  const taxable  = subtotal - discount;
  const tax      = taxable * (taxPct / 100);
  const total    = taxable + tax;

  const fmt = v => 'GHS ' + v.toFixed(2);
  document.getElementById('t-subtotal').textContent = fmt(subtotal);
  document.getElementById('t-discount').textContent = '— ' + fmt(discount);
  document.getElementById('t-tax').textContent      = '+ ' + fmt(tax);
  document.getElementById('t-total').textContent    = fmt(total);
}

document.getElementById('items-container').addEventListener('input', recalcTotals);
recalcTotals();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
