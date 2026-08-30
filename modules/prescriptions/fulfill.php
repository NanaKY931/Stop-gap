<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['pharmacist', 'admin']);

$page_title = 'Dispense Prescription';
$active_nav = 'prescriptions';

$rx_id = (int)($_GET['id'] ?? 0);
if (!$rx_id) { header('Location: ' . BASE_URL . '/modules/prescriptions/list.php'); exit(); }

// Load prescription
$stmt = $pdo->prepare("
    SELECT pr.*,
           p.first_name AS pt_first, p.last_name AS pt_last,
           p.patient_id AS pid, p.allergies,
           u.first_name AS doc_first, u.last_name AS doc_last
    FROM prescriptions pr
    JOIN patients p ON pr.patient_id = p.id
    JOIN users u ON pr.prescribed_by = u.id
    WHERE pr.id = ? AND pr.status IN ('forwarded','acknowledged','partially_fulfilled')
");
$stmt->execute([$rx_id]);
$rx = $stmt->fetch();

if (!$rx) {
    header('Location: ' . BASE_URL . '/modules/prescriptions/list.php?error=' . urlencode('Prescription not found or already fulfilled.'));
    exit();
}

// Auto-acknowledge on first view
if ($rx['status'] === 'forwarded') {
    $pdo->prepare("UPDATE prescriptions SET status='acknowledged', updated_at=NOW() WHERE id=?")
        ->execute([$rx_id]);
    $rx['status'] = 'acknowledged';
}

// Load items
$items_stmt = $pdo->prepare("SELECT * FROM prescription_items WHERE prescription_id = ? ORDER BY id");
$items_stmt->execute([$rx_id]);
$items = $items_stmt->fetchAll();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $dispensed = $_POST['dispense'] ?? [];
    $qty_dispensed = $_POST['qty_dispensed'] ?? [];

    $pdo->beginTransaction();
    try {
        $all_done = true;
        $any_dispensed = false;

        foreach ($items as $item) {
            $item_id  = $item['id'];
            $should_dispense = isset($dispensed[$item_id]);
            $qty = max(0, (int)($qty_dispensed[$item_id] ?? 0));

            if ($should_dispense && $qty > 0) {
                $new_qty = min($item['quantity'], $item['dispensed_quantity'] + $qty);
                $new_status = $new_qty >= $item['quantity'] ? 'dispensed' : 'partially_dispensed';

                $pdo->prepare("
                    UPDATE prescription_items SET
                        dispensed_quantity = ?,
                        status = ?,
                        dispensed_by = ?,
                        dispensed_at = NOW()
                    WHERE id = ?
                ")->execute([$new_qty, $new_status, $_SESSION['user_id'], $item_id]);

                $any_dispensed = true;

                // Deduct from inventory if linked
                // (inventory deduction is best-effort — no hard fail if not found)
                $inv = $pdo->prepare("SELECT id, quantity_in_stock FROM inventory WHERE medication_name LIKE ? LIMIT 1 FOR UPDATE");
                $inv->execute(['%' . $item['medication_name'] . '%']);
                $inv_row = $inv->fetch();
                if ($inv_row && $inv_row['quantity_in_stock'] >= $qty) {
                    $pdo->prepare("UPDATE inventory SET quantity_in_stock = quantity_in_stock - ?, updated_at=NOW() WHERE id=?")
                        ->execute([$qty, $inv_row['id']]);
                    $pdo->prepare("INSERT INTO inventory_transactions (inventory_id, transaction_type, quantity, reference_id, performed_by) VALUES (?,?,?,?,?)")
                        ->execute([$inv_row['id'], 'dispensed', $qty, $rx_id, $_SESSION['user_id']]);
                }
            }

            // Check if item is fully dispensed
            $check = $pdo->prepare("SELECT status FROM prescription_items WHERE id=?");
            $check->execute([$item_id]);
            $item_status = $check->fetchColumn();
            if ($item_status !== 'dispensed') $all_done = false;
        }

        // Update prescription overall status
        if ($any_dispensed) {
            $new_rx_status = $all_done ? 'fulfilled' : 'partially_fulfilled';
            $pdo->prepare("UPDATE prescriptions SET status=?, updated_at=NOW() WHERE id=?")
                ->execute([$new_rx_status, $rx_id]);
        }

        $pdo->commit();
        log_activity($pdo, 'DISPENSE_PRESCRIPTION', 'prescription', $rx_id, "Dispensed items for Rx $rx_id");

        $msg = $all_done ? 'Prescription fully dispensed.' : 'Items dispensed. Prescription partially fulfilled.';
        header('Location: ' . BASE_URL . '/modules/prescriptions/list.php?success=' . urlencode($msg));
        exit();

    } catch (Exception $e) {
        $pdo->rollBack();
        $error = 'Failed to dispense: ' . $e->getMessage();
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.rx-item-card {
  background: var(--clr-surface);
  border: 1px solid var(--clr-border);
  border-radius: var(--radius-md);
  padding: var(--space-lg);
  margin-bottom: var(--space-md);
  transition: border-color var(--transition-fast);
  position: relative;
}
.rx-item-card.dispensed {
  border-color: rgba(34,197,94,0.3);
  background: rgba(34,197,94,0.04);
}
.rx-item-card:has(.item-check:checked) {
  border-color: var(--clr-primary);
  background: var(--clr-primary-dim);
}

.dispensed-stamp {
  position: absolute;
  top: 12px; right: 12px;
  background: var(--clr-success-dim);
  color: var(--clr-success);
  border: 1px solid rgba(34,197,94,0.3);
  border-radius: var(--radius-full);
  padding: 3px 10px;
  font-size: 11px; font-weight: 700;
  display: flex; align-items: center; gap: 4px;
}

.qty-dispensed-row {
  display: none;
  margin-top: var(--space-md);
  align-items: center;
  gap: var(--space-md);
}
.rx-item-card:has(.item-check:checked) .qty-dispensed-row { display: flex; }

.med-detail { font-size: 12px; color: var(--txt-muted); margin-top: 2px; }
</style>

<!-- Page Header -->
<div class="page-header">
  <div class="page-header-left">
    <nav class="breadcrumb">
      <a href="<?= BASE_URL ?>/modules/prescriptions/list.php">Prescriptions</a>
      <span class="sep">›</span>
      <span class="current">Dispense</span>
    </nav>
    <h1>Dispense Prescription</h1>
    <p>Check off medications as you dispense them to the patient</p>
  </div>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if ($rx['allergies']): ?>
<div class="alert alert-danger" style="margin-bottom:var(--space-lg)">
  <i class="fa-solid fa-triangle-exclamation" style="font-size:18px;flex-shrink:0"></i>
  <div><strong>⚠ Allergy Alert for this patient:</strong> <?= htmlspecialchars($rx['allergies']) ?></div>
</div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:1fr 300px;gap:var(--space-xl)">

  <!-- LEFT: Items to Dispense -->
  <div>
    <!-- Prescription Summary Bar -->
    <div class="glass-card" style="padding:var(--space-md) var(--space-lg);margin-bottom:var(--space-lg);display:flex;align-items:center;gap:var(--space-lg);flex-wrap:wrap">
      <div>
        <div style="font-size:11px;color:var(--txt-muted);text-transform:uppercase;letter-spacing:1px">Prescription</div>
        <div class="font-mono" style="font-weight:700"><?= htmlspecialchars($rx['prescription_ref']) ?></div>
      </div>
      <div>
        <div style="font-size:11px;color:var(--txt-muted);text-transform:uppercase;letter-spacing:1px">Patient</div>
        <div style="font-weight:700"><?= htmlspecialchars($rx['pt_first'] . ' ' . $rx['pt_last']) ?></div>
        <span class="patient-id-pill"><?= htmlspecialchars($rx['pid']) ?></span>
      </div>
      <div>
        <div style="font-size:11px;color:var(--txt-muted);text-transform:uppercase;letter-spacing:1px">Prescribed By</div>
        <div style="font-weight:700">Dr. <?= htmlspecialchars($rx['doc_first'] . ' ' . $rx['doc_last']) ?></div>
      </div>
      <div style="margin-left:auto">
        <?php
        $s = $rx['status'];
        $bs = ['acknowledged'=>['info','Acknowledged'],'partially_fulfilled'=>['warning','Partially Fulfilled']][$s] ?? ['muted', ucfirst($s)];
        ?>
        <span class="badge badge-<?= $bs[0] ?>"><?= $bs[1] ?></span>
      </div>
    </div>

    <?php if ($rx['notes']): ?>
    <div class="alert alert-info" style="margin-bottom:var(--space-lg)">
      <i class="fa-solid fa-circle-info"></i>
      <div><strong>Doctor's note:</strong> <?= htmlspecialchars($rx['notes']) ?></div>
    </div>
    <?php endif; ?>

    <!-- Items Form -->
    <form method="POST">
<input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
 id="dispense-form">
      <div style="margin-bottom:var(--space-lg)">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:var(--space-md)">
          <h3 style="font-size:15px;font-weight:700"><i class="fa-solid fa-pills" style="color:var(--clr-primary)"></i> Medications (<?= count($items) ?>)</h3>
          <button type="button" class="btn btn-secondary btn-sm" id="select-all-btn" onclick="toggleAll()">
            <i class="fa-solid fa-check-double"></i> Select All Pending
          </button>
        </div>

        <?php foreach ($items as $item): ?>
        <?php $is_dispensed = $item['status'] === 'dispensed'; ?>
        <div class="rx-item-card <?= $is_dispensed ? 'dispensed' : '' ?>">
          <?php if ($is_dispensed): ?>
            <div class="dispensed-stamp"><i class="fa-solid fa-check"></i> Dispensed</div>
          <?php endif; ?>

          <div style="display:flex;align-items:flex-start;gap:var(--space-md)">
            <?php if (!$is_dispensed): ?>
            <input type="checkbox" name="dispense[<?= $item['id'] ?>]" value="1"
                   class="item-check"
                   style="width:18px;height:18px;accent-color:var(--clr-primary);margin-top:3px;flex-shrink:0"
                   id="check-<?= $item['id'] ?>">
            <?php endif; ?>

            <div style="flex:1">
              <label for="check-<?= $item['id'] ?>" style="cursor:pointer">
                <div style="font-weight:700;font-size:15px"><?= htmlspecialchars($item['medication_name']) ?></div>
                <?php if ($item['generic_name']): ?>
                <div class="med-detail"><?= htmlspecialchars($item['generic_name']) ?></div>
                <?php endif; ?>
              </label>
              <div style="display:flex;flex-wrap:wrap;gap:var(--space-sm);margin-top:var(--space-sm)">
                <?php if ($item['dosage']): ?>
                <span class="badge badge-info"><?= htmlspecialchars($item['dosage']) ?></span>
                <?php endif; ?>
                <?php if ($item['frequency']): ?>
                <span class="badge badge-muted"><?= htmlspecialchars($item['frequency']) ?></span>
                <?php endif; ?>
                <?php if ($item['duration']): ?>
                <span class="badge badge-muted"><?= htmlspecialchars($item['duration']) ?></span>
                <?php endif; ?>
                <span class="badge badge-primary">Qty: <?= $item['quantity'] ?> <?= htmlspecialchars($item['unit']) ?></span>
                <?php if ($item['status'] === 'partially_dispensed'): ?>
                <span class="badge badge-warning">Dispensed: <?= $item['dispensed_quantity'] ?>/<?= $item['quantity'] ?></span>
                <?php endif; ?>
              </div>
              <?php if ($item['instructions']): ?>
              <div class="med-detail" style="margin-top:var(--space-sm)"><i class="fa-solid fa-circle-info" style="color:var(--clr-info)"></i> <?= htmlspecialchars($item['instructions']) ?></div>
              <?php endif; ?>

              <!-- Quantity to dispense (shown on check) -->
              <?php if (!$is_dispensed): ?>
              <div class="qty-dispensed-row">
                <label style="font-size:13px;color:var(--txt-secondary);white-space:nowrap">Qty to dispense:</label>
                <input type="number"
                       name="qty_dispensed[<?= $item['id'] ?>]"
                       class="form-control"
                       value="<?= $item['quantity'] - $item['dispensed_quantity'] ?>"
                       min="1"
                       max="<?= $item['quantity'] - $item['dispensed_quantity'] ?>"
                       style="width:90px">
                <span style="font-size:13px;color:var(--txt-muted)">of <?= $item['quantity'] - $item['dispensed_quantity'] ?> <?= htmlspecialchars($item['unit']) ?> remaining</span>
              </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

      <?php $pending_items = array_filter($items, fn($i) => $i['status'] !== 'dispensed'); ?>
      <?php if (!empty($pending_items)): ?>
      <div style="display:flex;justify-content:flex-end;gap:var(--space-md);padding-top:var(--space-md);border-top:1px solid var(--clr-border)">
        <a href="<?= BASE_URL ?>/modules/prescriptions/list.php" class="btn btn-ghost">Cancel</a>
        <button type="submit" class="btn btn-primary" id="submit-btn">
          <i class="fa-solid fa-check-double"></i> Confirm Dispensing
        </button>
      </div>
      <?php else: ?>
      <div class="alert alert-success">
        <i class="fa-solid fa-circle-check"></i>
        All medications in this prescription have been fully dispensed.
      </div>
      <?php endif; ?>
    </form>
  </div>

  <!-- RIGHT: Valid Until & Summary -->
  <div>
    <div class="glass-card" style="padding:var(--space-lg);margin-bottom:var(--space-md)">
      <div style="font-size:13px;font-weight:700;margin-bottom:var(--space-md)"><i class="fa-solid fa-calendar-check" style="color:var(--clr-primary)"></i> Prescription Details</div>
      <div class="info-row" style="display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--clr-border);font-size:13px">
        <span style="color:var(--txt-muted)">Valid Until</span>
        <span style="font-weight:500">
          <?php if ($rx['valid_until']): ?>
            <?php $expired = strtotime($rx['valid_until']) < time(); ?>
            <span style="color:<?= $expired ? 'var(--clr-danger)':'var(--clr-success)' ?>">
              <?= date('M d, Y', strtotime($rx['valid_until'])) ?>
              <?= $expired ? '(Expired)' : '' ?>
            </span>
          <?php else: echo '<span style="color:var(--txt-muted)">No expiry</span>'; endif; ?>
        </span>
      </div>
      <div class="info-row" style="display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--clr-border);font-size:13px">
        <span style="color:var(--txt-muted)">Forwarded</span>
        <span style="font-weight:500"><?= $rx['forwarded_at'] ? date('M d, H:i', strtotime($rx['forwarded_at'])) : '—' ?></span>
      </div>
      <div class="info-row" style="display:flex;justify-content:space-between;padding:8px 0;font-size:13px">
        <span style="color:var(--txt-muted)">Total Items</span>
        <span style="font-weight:500"><?= count($items) ?></span>
      </div>
    </div>

    <!-- Progress -->
    <?php
    $total_items   = count($items);
    $done_items    = count(array_filter($items, fn($i) => $i['status'] === 'dispensed'));
    $pct = $total_items > 0 ? round(($done_items / $total_items) * 100) : 0;
    ?>
    <div class="glass-card" style="padding:var(--space-lg)">
      <div style="font-size:13px;font-weight:700;margin-bottom:var(--space-md)"><i class="fa-solid fa-chart-pie" style="color:var(--clr-primary)"></i> Dispensing Progress</div>
      <div style="font-size:32px;font-weight:800;color:var(--clr-primary);line-height:1"><?= $pct ?>%</div>
      <div style="font-size:13px;color:var(--txt-muted);margin-bottom:var(--space-md)"><?= $done_items ?> of <?= $total_items ?> items dispensed</div>
      <div style="background:var(--clr-border);border-radius:var(--radius-full);height:8px;overflow:hidden">
        <div style="background:linear-gradient(90deg,var(--clr-primary),var(--clr-secondary));width:<?= $pct ?>%;height:100%;border-radius:var(--radius-full);transition:width 0.5s ease"></div>
      </div>
    </div>
  </div>

</div>

<script>
function toggleAll() {
  const checks = document.querySelectorAll('.item-check:not(:disabled)');
  const allChecked = [...checks].every(c => c.checked);
  checks.forEach(c => c.checked = !allChecked);
}

document.getElementById('dispense-form')?.addEventListener('submit', function() {
  const btn = document.getElementById('submit-btn');
  const checked = document.querySelectorAll('.item-check:checked').length;
  if (checked === 0) { alert('Please select at least one medication to dispense.'); event.preventDefault(); return; }
  btn.innerHTML = '<span class="spinner"></span> Processing…';
  btn.disabled = true;
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
