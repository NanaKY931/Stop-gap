<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['admin']);

$page_title = 'Payments';
$active_nav = 'payments';

$invoice_id = (int)($_GET['invoice_id'] ?? 0);
$invoice = null;
$inv_items = [];

if ($invoice_id) {
    $stmt = $pdo->prepare("SELECT i.*, p.first_name AS pt_first, p.last_name AS pt_last, p.patient_id AS pid FROM invoices i JOIN patients p ON i.patient_id=p.id WHERE i.id=?");
    $stmt->execute([$invoice_id]);
    $invoice = $stmt->fetch();
    if ($invoice) {
        $items_stmt = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id=?");
        $items_stmt->execute([$invoice_id]);
        $inv_items = $items_stmt->fetchAll();
    }
}

// Payment history for this invoice
$pay_history = [];
if ($invoice_id) {
    $ph = $pdo->prepare("SELECT py.*, u.first_name, u.last_name FROM payments py JOIN users u ON py.recorded_by=u.id WHERE py.invoice_id=? ORDER BY py.payment_date DESC");
    $ph->execute([$invoice_id]);
    $pay_history = $ph->fetchAll();
}

// All invoices with balance (for dropdown when no invoice_id)
$open_invoices = $pdo->query("SELECT i.id, i.invoice_ref, i.balance_due, p.first_name, p.last_name FROM invoices i JOIN patients p ON i.patient_id=p.id WHERE i.balance_due>0 AND i.status NOT IN ('paid','waived','cancelled') ORDER BY i.created_at DESC")->fetchAll();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $inv_id  = (int)($_POST['invoice_id'] ?? 0);
    $amount  = (float)($_POST['amount'] ?? 0);
    $method  = $_POST['payment_method'] ?? 'cash';
    $txn_ref = trim($_POST['transaction_reference'] ?? '');
    $ins_id  = trim($_POST['insurance_claim_id'] ?? '');
    $notes   = trim($_POST['notes'] ?? '');
    $pay_date = $_POST['payment_date'] ?: date('Y-m-d H:i:s');

    // Load invoice
    $inv_chk = $pdo->prepare("SELECT * FROM invoices WHERE id=?");
    $inv_chk->execute([$inv_id]);
    $inv_row = $inv_chk->fetch();

    if (!$inv_id || !$inv_row) { $error = 'Invalid invoice.'; }
    elseif ($amount <= 0) { $error = 'Payment amount must be greater than 0.'; }
    elseif ($amount > $inv_row['balance_due']) { $error = 'Payment exceeds outstanding balance of GHS ' . number_format($inv_row['balance_due'],2) . '.'; }
    else {
        try {
            $pdo->beginTransaction();

            $pay_ref = generate_ref('PAY');
            $pdo->prepare("INSERT INTO payments (payment_ref,invoice_id,patient_id,amount,payment_method,transaction_reference,insurance_claim_id,recorded_by,payment_date,notes) VALUES (?,?,?,?,?,?,?,?,?,?)")
                ->execute([$pay_ref,$inv_id,$inv_row['patient_id'],$amount,$method,$txn_ref,$ins_id,$_SESSION['user_id'],$pay_date,$notes]);

            // Update invoice
            $new_paid    = $inv_row['amount_paid'] + $amount;
            $new_balance = $inv_row['total_amount'] - $new_paid;
            $new_status  = $new_balance <= 0 ? 'paid' : 'partially_paid';

            $pdo->prepare("UPDATE invoices SET amount_paid=?,balance_due=?,status=?,updated_at=NOW() WHERE id=?")
                ->execute([$new_paid,$new_balance,$new_status,$inv_id]);

            $pdo->commit();
            log_activity($pdo,'RECORD_PAYMENT','payment',$pdo->lastInsertId(),"Payment $pay_ref of GHS $amount for invoice $inv_id");
            header('Location:'.BASE_URL.'/modules/accounting/payments.php?invoice_id='.$inv_id.'&success='.urlencode("Payment of GHS ".number_format($amount,2)." recorded."));
            exit();
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Failed to record payment: '.$e->getMessage();
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <div class="page-header-left">
    <nav class="breadcrumb"><a href="<?= BASE_URL ?>/modules/accounting/billing.php">Billing</a><span class="sep">›</span><span class="current">Record Payment</span></nav>
    <h1>Record Payment</h1>
    <p>Apply a payment against an outstanding invoice</p>
  </div>
</div>

<?php if (isset($_GET['success'])): ?>
<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($_GET['success']) ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:1fr 340px;gap:var(--space-xl)">

  <!-- Payment Form -->
  <form method="POST">
    <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
    <div class="glass-card-elevated" style="padding:var(--space-xl)">

      <!-- Invoice Selector -->
      <div class="form-group">
        <label class="form-label">Invoice *</label>
        <?php if ($invoice): ?>
          <div style="padding:10px 14px;background:var(--clr-bg-3);border:1px solid var(--clr-border);border-radius:var(--radius-md)">
            <span class="font-mono" style="font-weight:700"><?= htmlspecialchars($invoice['invoice_ref']) ?></span>
            · <?= htmlspecialchars($invoice['pt_first'].' '.$invoice['pt_last']) ?>
            · <span style="color:var(--clr-danger);font-weight:700">Balance: GHS <?= number_format($invoice['balance_due'],2) ?></span>
          </div>
          <input type="hidden" name="invoice_id" value="<?= $invoice_id ?>">
        <?php else: ?>
          <select name="invoice_id" class="form-control" required>
            <option value="">Select invoice…</option>
            <?php foreach ($open_invoices as $oi): ?>
            <option value="<?= $oi['id'] ?>"><?= htmlspecialchars($oi['invoice_ref'].' — '.$oi['first_name'].' '.$oi['last_name'].' (Balance: GHS '.number_format($oi['balance_due'],2).')') ?></option>
            <?php endforeach; ?>
          </select>
        <?php endif; ?>
      </div>

      <div class="form-row-2">
        <div class="form-group">
          <label class="form-label">Amount (GHS) *</label>
          <input type="number" name="amount" class="form-control" step="0.01" min="0.01"
                 max="<?= $invoice ? $invoice['balance_due'] : '' ?>"
                 value="<?= $invoice ? number_format($invoice['balance_due'],2,'.','') : '' ?>"
                 placeholder="0.00" required id="pay-amount">
          <?php if ($invoice): ?>
          <span class="form-hint">Max: GHS <?= number_format($invoice['balance_due'],2) ?></span>
          <?php endif; ?>
        </div>
        <div class="form-group">
          <label class="form-label">Payment Date *</label>
          <input type="datetime-local" name="payment_date" class="form-control" value="<?= date('Y-m-d\TH:i') ?>">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Payment Method *</label>
        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:var(--space-sm)">
          <?php foreach(['cash'=>['💵','Cash'],'insurance'=>['🏥','Insurance'],'mobile_money'=>['📱','Mobile Money'],'bank_transfer'=>['🏦','Bank Transfer'],'card'=>['💳','Card'],'waived'=>['✓','Waived']] as $k=>[$ico,$lbl]): ?>
          <label style="display:flex;align-items:center;gap:var(--space-sm);padding:10px;border:2px solid var(--clr-border);border-radius:var(--radius-md);cursor:pointer;font-size:13px;font-weight:600;color:var(--txt-muted);transition:all var(--transition-fast)" class="pay-method-opt">
            <input type="radio" name="payment_method" value="<?= $k ?>" style="display:none" <?= $k==='cash'?'checked':'' ?>>
            <?= $ico ?> <?= $lbl ?>
          </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="form-row-2">
        <div class="form-group">
          <label class="form-label">Transaction / Receipt Ref</label>
          <input type="text" name="transaction_reference" class="form-control" placeholder="e.g., MTN-12345, Bank Ref">
        </div>
        <div class="form-group" id="ins-field" style="display:none">
          <label class="form-label">Insurance Claim ID</label>
          <input type="text" name="insurance_claim_id" class="form-control" placeholder="Claim reference number">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Notes</label>
        <textarea name="notes" class="form-control" rows="2" placeholder="Additional payment notes…"></textarea>
      </div>

      <div style="display:flex;justify-content:flex-end;gap:var(--space-md);border-top:1px solid var(--clr-border);padding-top:var(--space-lg)">
        <a href="<?= BASE_URL ?>/modules/accounting/billing.php" class="btn btn-ghost">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-circle-check"></i> Confirm Payment</button>
      </div>
    </div>
  </form>

  <!-- Invoice Summary + Payment History -->
  <div>
    <?php if ($invoice): ?>
    <!-- Invoice Items -->
    <div class="glass-card" style="padding:var(--space-lg);margin-bottom:var(--space-md)">
      <div style="font-size:13px;font-weight:700;margin-bottom:var(--space-md)"><i class="fa-solid fa-file-invoice" style="color:var(--clr-primary)"></i> Invoice Summary</div>
      <?php foreach ($inv_items as $ii): ?>
      <div style="display:flex;justify-content:space-between;font-size:13px;padding:4px 0;border-bottom:1px solid var(--clr-border)">
        <span><?= htmlspecialchars($ii['description']) ?> <?= $ii['quantity']>1?'×'.$ii['quantity']:'' ?></span>
        <span style="font-weight:600">GHS <?= number_format($ii['amount'],2) ?></span>
      </div>
      <?php endforeach; ?>
      <div style="display:flex;justify-content:space-between;font-size:15px;font-weight:800;padding-top:var(--space-md);color:var(--clr-primary)">
        <span>Total</span><span>GHS <?= number_format($invoice['total_amount'],2) ?></span>
      </div>
      <?php if ($invoice['amount_paid'] > 0): ?>
      <div style="display:flex;justify-content:space-between;font-size:13px;color:var(--clr-success);padding-top:4px">
        <span>Paid</span><span>— GHS <?= number_format($invoice['amount_paid'],2) ?></span>
      </div>
      <div style="display:flex;justify-content:space-between;font-size:14px;font-weight:700;color:var(--clr-danger)">
        <span>Balance</span><span>GHS <?= number_format($invoice['balance_due'],2) ?></span>
      </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Payment History -->
    <?php if (!empty($pay_history)): ?>
    <div class="glass-card" style="padding:var(--space-lg)">
      <div style="font-size:13px;font-weight:700;margin-bottom:var(--space-md)"><i class="fa-solid fa-clock-rotate-left" style="color:var(--clr-primary)"></i> Payment History</div>
      <?php foreach ($pay_history as $py): ?>
      <div style="padding:var(--space-sm) 0;border-bottom:1px solid var(--clr-border);font-size:13px">
        <div style="display:flex;justify-content:space-between">
          <span style="font-weight:600">GHS <?= number_format($py['amount'],2) ?></span>
          <span class="badge badge-success"><?= ucfirst(str_replace('_',' ',$py['payment_method'])) ?></span>
        </div>
        <div style="color:var(--txt-muted);font-size:12px;margin-top:2px">
          <span class="font-mono"><?= htmlspecialchars($py['payment_ref']) ?></span>
          · <?= date('M d, Y H:i', strtotime($py['payment_date'])) ?>
        </div>
        <?php if ($py['transaction_reference']): ?>
        <div style="color:var(--txt-muted);font-size:12px">Ref: <?= htmlspecialchars($py['transaction_reference']) ?></div>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

</div>

<style>
.pay-method-opt:has(input:checked) { border-color:var(--clr-primary); color:var(--clr-primary); background:var(--clr-primary-dim); }
</style>
<script>
document.querySelectorAll('[name="payment_method"]').forEach(r => {
  r.addEventListener('change', function() {
    document.getElementById('ins-field').style.display = this.value === 'insurance' ? 'block' : 'none';
  });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
