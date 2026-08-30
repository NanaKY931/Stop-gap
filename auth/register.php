<?php
session_start();
require_once __DIR__ . '/../config/db.php';
require_role(['admin']);

$page_title = 'Register Staff';
$active_nav = 'users';

$departments = $pdo->query("SELECT * FROM departments ORDER BY name")->fetchAll();
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $first  = trim($_POST['first_name'] ?? '');
    $last   = trim($_POST['last_name'] ?? '');
    $email  = trim($_POST['email'] ?? '');
    $role   = $_POST['role'] ?? '';
    $dept   = (int)($_POST['department_id'] ?? 0);
    $phone  = trim($_POST['phone'] ?? '');
    $pw     = $_POST['password'] ?? '';
    $pw2    = $_POST['password2'] ?? '';

    $valid_roles = ['doctor','nurse','pharmacist','admin'];
    $errs = [];
    if (!$first) $errs[] = 'First name required.';
    if (!$last)  $errs[] = 'Last name required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errs[] = 'Valid email required.';
    if (!in_array($role, $valid_roles)) $errs[] = 'Invalid role.';
    if (strlen($pw) < 8) $errs[] = 'Password must be at least 8 characters.';
    if ($pw !== $pw2) $errs[] = 'Passwords do not match.';

    // Check duplicate email
    $dup = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $dup->execute([$email]);
    if ($dup->fetchColumn()) $errs[] = 'A user with that email already exists.';

    if (empty($errs)) {
        // Generate staff ID: ROLE-RANDOM
        $role_prefix = strtoupper(substr($role, 0, 3));
        // Use prepare to prevent SQL injection on $role
        $cnt_stmt = $pdo->prepare("SELECT COUNT(*)+1 FROM users WHERE role = ?");
        $cnt_stmt->execute([$role]);
        $count = $cnt_stmt->fetchColumn();
        $staff_id = $role_prefix . '-' . str_pad($count, 4, '0', STR_PAD_LEFT);

        $hash = password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]);
        $stmt = $pdo->prepare("INSERT INTO users (staff_id, first_name, last_name, email, password_hash, role, department_id, phone) VALUES (?,?,?,?,?,?,?,?)");
        $stmt->execute([$staff_id, $first, $last, $email, $hash, $role, $dept ?: null, $phone]);

        $new_id = $pdo->lastInsertId();
        log_activity($pdo, 'CREATE_USER', 'user', $new_id, "Registered staff $staff_id ($role)");
        $success = "Staff member $first $last registered with ID: $staff_id";
    } else {
        $error = implode(' ', $errs);
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div class="page-header-left">
    <nav class="breadcrumb">
      <a href="<?= BASE_URL ?>/modules/users/list.php">Staff</a>
      <span class="sep">›</span>
      <span class="current">Register Staff</span>
    </nav>
    <h1>Register Staff Member</h1>
    <p>Create a new account for a doctor, nurse, pharmacist, or admin</p>
  </div>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>
<?php if ($success): ?>
<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($success) ?></div>
<?php endif; ?>

<form method="POST">
<input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
<div class="glass-card-elevated" style="padding:var(--space-2xl)">

  <div class="form-row-3">
    <div class="form-group">
      <label class="form-label">First Name *</label>
      <input type="text" name="first_name" class="form-control" value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>" required>
    </div>
    <div class="form-group">
      <label class="form-label">Last Name *</label>
      <input type="text" name="last_name" class="form-control" value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>" required>
    </div>
    <div class="form-group">
      <label class="form-label">Phone</label>
      <input type="tel" name="phone" class="form-control" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" placeholder="+233 XX XXX XXXX">
    </div>
  </div>

  <div class="form-row-2">
    <div class="form-group">
      <label class="form-label">Email Address *</label>
      <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
    </div>
    <div class="form-group">
      <label class="form-label">Role *</label>
      <select name="role" class="form-control" required>
        <option value="">Select role</option>
        <option value="doctor"     <?= ($_POST['role']??'')==='doctor'?'selected':'' ?>>Doctor</option>
        <option value="nurse"      <?= ($_POST['role']??'')==='nurse'?'selected':'' ?>>Nurse</option>
        <option value="pharmacist" <?= ($_POST['role']??'')==='pharmacist'?'selected':'' ?>>Pharmacist</option>
        <option value="admin"      <?= ($_POST['role']??'')==='admin'?'selected':'' ?>>Administrator</option>
      </select>
    </div>
  </div>

  <div class="form-group">
    <label class="form-label">Department</label>
    <select name="department_id" class="form-control">
      <option value="">— Assign department (optional) —</option>
      <?php foreach ($departments as $d): ?>
      <option value="<?= $d['id'] ?>" <?= ($_POST['department_id']??'')==$d['id']?'selected':'' ?>><?= htmlspecialchars($d['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <div style="border-top:1px solid var(--clr-border);padding-top:var(--space-xl);margin-top:var(--space-md)">
    <h3 style="font-size:14px;font-weight:700;margin-bottom:var(--space-lg)"><i class="fa-solid fa-lock" style="color:var(--clr-primary)"></i> Set Password</h3>
    <div class="form-row-2">
      <div class="form-group">
        <label class="form-label">Password *</label>
        <input type="password" name="password" class="form-control" placeholder="Min 8 characters" required>
      </div>
      <div class="form-group">
        <label class="form-label">Confirm Password *</label>
        <input type="password" name="password2" class="form-control" placeholder="Repeat password" required>
      </div>
    </div>
  </div>

  <div style="display:flex;justify-content:flex-end;gap:var(--space-md);padding-top:var(--space-md);border-top:1px solid var(--clr-border)">
    <a href="<?= BASE_URL ?>/modules/users/list.php" class="btn btn-ghost">Cancel</a>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i> Register Staff</button>
  </div>

</div>
</form>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
