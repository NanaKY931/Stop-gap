<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
require_role(['doctor','nurse','admin']);

$page_title = 'Wards & Beds';
$active_nav = 'wards';

// Fetch all wards and their beds
$wards_stmt = $pdo->query("SELECT * FROM wards ORDER BY name");
$wards = $wards_stmt->fetchAll();

$beds_stmt = $pdo->query("
    SELECT b.*, a.patient_id, p.first_name, p.last_name 
    FROM beds b 
    LEFT JOIN admissions a ON b.id = a.bed_id AND a.status = 'admitted'
    LEFT JOIN patients p ON a.patient_id = p.id
    ORDER BY b.bed_number
");
$all_beds = $beds_stmt->fetchAll();

// Group beds by ward
$ward_beds = [];
foreach ($wards as $w) {
    $ward_beds[$w['id']] = [];
}
foreach ($all_beds as $b) {
    if (isset($ward_beds[$b['ward_id']])) {
        $ward_beds[$b['ward_id']][] = $b;
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.ward-section { margin-bottom: var(--space-3xl); }
.ward-header {
  display: flex; justify-content: space-between; align-items: center;
  border-bottom: 2px solid var(--clr-border);
  padding-bottom: var(--space-md); margin-bottom: var(--space-xl);
}
.ward-header h2 { font-size: 20px; font-weight: 700; color: var(--clr-primary); display: flex; align-items: center; gap: 8px; }
.ward-stats { display: flex; gap: var(--space-lg); font-size: 13px; font-weight: 600; }
.stat-avail { color: var(--clr-success); }
.stat-occ { color: var(--clr-danger); }

.bed-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
  gap: var(--space-lg);
}

.bed-card {
  background: var(--clr-surface);
  border: 1px solid var(--clr-border);
  border-radius: var(--radius-lg);
  padding: var(--space-lg);
  text-align: center;
  position: relative;
  transition: transform 0.2s, box-shadow 0.2s;
  text-decoration: none;
  display: block;
}
.bed-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-md); }

.bed-card.status-available { border-top: 4px solid var(--clr-success); }
.bed-card.status-occupied { border-top: 4px solid var(--clr-primary); background: var(--clr-primary-dim); }
.bed-card.status-maintenance { border-top: 4px solid var(--txt-muted); opacity: 0.7; pointer-events: none; }

.bed-icon { font-size: 24px; margin-bottom: var(--space-sm); }
.status-available .bed-icon { color: var(--clr-success); }
.status-occupied .bed-icon { color: var(--clr-primary); }
.status-maintenance .bed-icon { color: var(--txt-muted); }

.bed-num { font-weight: 800; font-size: 16px; color: var(--txt-primary); margin-bottom: 4px; }
.bed-patient { font-size: 12px; font-weight: 600; color: var(--txt-secondary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

.bed-action-btn {
  display: inline-block;
  margin-top: 10px;
  padding: 4px 10px;
  font-size: 11px; font-weight: 700;
  border-radius: var(--radius-sm);
  background: var(--clr-bg-3); color: var(--txt-primary);
  text-decoration: none;
}
.status-available .bed-action-btn:hover { background: var(--clr-success); color: #fff; }
.status-occupied .bed-action-btn { background: var(--clr-primary); color: #fff; }
</style>

<div class="page-header">
  <div class="page-header-left">
    <h1>Wards & Beds Map</h1>
    <p>Live overview of facility occupancy and bed availability.</p>
  </div>
  <div class="page-header-right">
    <?php if (has_role(['doctor'])): ?>
    <a href="<?= BASE_URL ?>/modules/inpatient/admit.php" class="btn btn-primary"><i class="fa-solid fa-bed-pulse"></i> Admit Patient</a>
    <?php endif; ?>
  </div>
</div>

<?php foreach ($wards as $w): 
  $beds = $ward_beds[$w['id']];
  $avail = count(array_filter($beds, fn($b)=>$b['status']==='available'));
  $occ = count(array_filter($beds, fn($b)=>$b['status']==='occupied'));
?>
<div class="ward-section">
  <div class="ward-header">
    <h2><i class="fa-solid fa-hospital"></i> <?= htmlspecialchars($w['name']) ?></h2>
    <div class="ward-stats">
      <span class="stat-avail"><i class="fa-solid fa-check"></i> <?= $avail ?> Available</span>
      <span class="stat-occ"><i class="fa-solid fa-bed"></i> <?= $occ ?> Occupied</span>
      <span style="color:var(--txt-muted)">Total Capacity: <?= $w['capacity'] ?></span>
    </div>
  </div>

  <div class="bed-grid">
    <?php foreach ($beds as $b): ?>
      <?php if ($b['status'] === 'occupied'): ?>
        <a href="<?= BASE_URL ?>/modules/patients/view.php?id=<?= $b['patient_id'] ?>" class="bed-card status-occupied">
          <div class="bed-icon"><i class="fa-solid fa-bed"></i></div>
          <div class="bed-num"><?= htmlspecialchars($b['bed_number']) ?></div>
          <div class="bed-patient"><?= htmlspecialchars($b['first_name'] . ' ' . $b['last_name']) ?></div>
          <div class="bed-action-btn">View Patient</div>
        </a>
      <?php elseif ($b['status'] === 'available'): ?>
        <?php if (has_role(['doctor'])): ?>
        <a href="<?= BASE_URL ?>/modules/inpatient/admit.php?ward_id=<?= $w['id'] ?>&bed_id=<?= $b['id'] ?>" class="bed-card status-available">
        <?php else: ?>
        <div class="bed-card status-available">
        <?php endif; ?>
          <div class="bed-icon"><i class="fa-solid fa-bed-empty"></i></div>
          <div class="bed-num"><?= htmlspecialchars($b['bed_number']) ?></div>
          <div class="bed-patient" style="color:var(--clr-success)">Available</div>
          <?php if (has_role(['doctor'])): ?>
          <div class="bed-action-btn">Admit Here</div>
          <?php endif; ?>
        <?= has_role(['doctor']) ? '</a>' : '</div>' ?>
      <?php else: ?>
        <div class="bed-card status-maintenance">
          <div class="bed-icon"><i class="fa-solid fa-wrench"></i></div>
          <div class="bed-num"><?= htmlspecialchars($b['bed_number']) ?></div>
          <div class="bed-patient">Maintenance</div>
        </div>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
</div>
<?php endforeach; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
