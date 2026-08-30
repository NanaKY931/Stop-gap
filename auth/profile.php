<?php
session_start();
require_once __DIR__ . '/../config/db.php';

// Any logged-in user may access their own profile
if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/index.php');
    exit();
}

$page_title   = 'My Profile';
$active_nav   = 'profile';
$user_id      = $_SESSION['user_id'];

// Fetch current user record
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    session_destroy();
    header('Location: ' . BASE_URL . '/index.php?error=session_expired');
    exit();
}

$error   = '';
$success = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verify_csrf();

    // Profile info update
    if ($_POST['action'] === 'update_profile') {
        $first = trim($_POST['first_name'] ?? '');
        $last  = trim($_POST['last_name']  ?? '');
        $phone = trim($_POST['phone']      ?? '');
        $email = trim($_POST['email']      ?? '');

        $errs = [];
        if (!$first) $errs[] = 'First name is required.';
        if (!$last)  $errs[] = 'Last name is required.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errs[] = 'A valid email address is required.';

        if (empty($errs)) {
            $dup = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $dup->execute([$email, $user_id]);
            if ($dup->fetchColumn()) $errs[] = 'That email is already in use by another account.';
        }

        if ($errs) {
            $error = implode(' ', $errs);
        } else {
            $pdo->prepare("UPDATE users SET first_name=?, last_name=?, phone=?, email=?, updated_at=NOW() WHERE id=?")
                ->execute([$first, $last, $phone, $email, $user_id]);

            $_SESSION['first_name'] = $first;
            $_SESSION['last_name']  = $last;
            $_SESSION['email']      = $email;

            log_activity($pdo, 'UPDATE_PROFILE', 'user', $user_id, 'User updated their profile');
            $success = 'Profile updated successfully.';

            $stmt->execute([$user_id]);
            $user = $stmt->fetch();
        }
    }

    // Password change
    if ($_POST['action'] === 'change_password') {
        $current  = $_POST['current_password']  ?? '';
        $new_pw   = $_POST['new_password']       ?? '';
        $confirm  = $_POST['confirm_password']   ?? '';

        $errs = [];
        if (!password_verify($current, $user['password_hash'])) $errs[] = 'Current password is incorrect.';
        if (strlen($new_pw) < 8) $errs[] = 'New password must be at least 8 characters.';
        if ($new_pw !== $confirm) $errs[] = 'New passwords do not match.';

        if ($errs) {
            $error = implode(' ', $errs);
        } else {
            $hash = password_hash($new_pw, PASSWORD_BCRYPT, ['cost' => 12]);
            $pdo->prepare("UPDATE users SET password_hash=?, updated_at=NOW() WHERE id=?")
                ->execute([$hash, $user_id]);

            log_activity($pdo, 'CHANGE_PASSWORD', 'user', $user_id, 'User changed their password');
            $success = 'Password changed successfully.';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.profile-grid {
  display: grid;
  grid-template-columns: 280px 1fr;
  gap: var(--space-xl);
  align-items: start;
}
@media (max-width: 900px) { .profile-grid { grid-template-columns: 1fr; } }

.profile-avatar-card {
  padding: var(--space-2xl);
  text-align: center;
}

.profile-avatar-large {
  width: 90px;
  height: 90px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--clr-primary), var(--clr-secondary));
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 32px;
  font-weight: 800;
  color: #fff;
  margin: 0 auto var(--space-lg);
  box-shadow: 0 0 32px rgba(0,212,170,0.25);
}

.profile-name {
  font-size: 18px;
  font-weight: 800;
  margin-bottom: 4px;
}

.profile-role-badge {
  display: inline-block;
  padding: 4px 12px;
  border-radius: var(--radius-full);
  background: var(--clr-primary-dim);
  color: var(--clr-primary);
  font-size: 12px;
  font-weight: 700;
  margin-bottom: var(--space-lg);
}

.profile-meta {
  font-size: 13px;
  color: var(--txt-muted);
  line-height: 2;
  text-align: left;
}

.profile-meta span {
  display: flex;
  align-items: center;
  gap: var(--space-sm);
}

.profile-meta i { width: 16px; color: var(--clr-primary); }

.profile-section-title {
  font-size: 14px;
  font-weight: 700;
  color: var(--txt-primary);
  padding-bottom: var(--space-md);
  border-bottom: 1px solid var(--clr-border);
  margin-bottom: var(--space-xl);
  display: flex;
  align-items: center;
  gap: var(--space-sm);
}

.profile-section-title i { color: var(--clr-primary); }
</style>

<div class="page-header">
  <div class="page-header-left">
    <h1>My Profile</h1>
    <p>Manage your account details and password</p>
  </div>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>
<?php if ($success): ?>
<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($success) ?></div>
<?php endif; ?>

<div class="profile-grid">

  <!-- Left: Avatar & meta -->
  <div class="glass-card profile-avatar-card">
    <div class="profile-avatar-large">
      <?= strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1)) ?>
    </div>
    <div class="profile-name"><?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?></div>
    <div class="profile-role-badge"><?= ucfirst($user['role']) ?></div>

    <div class="profile-meta">
      <span><i class="fa-solid fa-id-badge"></i> <?= htmlspecialchars($user['staff_id'] ?? '—') ?></span>
      <span><i class="fa-solid fa-envelope"></i> <?= htmlspecialchars($user['email']) ?></span>
      <?php if ($user['phone']): ?>
      <span><i class="fa-solid fa-phone"></i> <?= htmlspecialchars($user['phone']) ?></span>
      <?php endif; ?>
      <span><i class="fa-solid fa-clock"></i> Joined <?= date('M Y', strtotime($user['created_at'])) ?></span>
      <?php if ($user['last_login']): ?>
      <span><i class="fa-solid fa-right-to-bracket"></i> Last login <?= date('M d, H:i', strtotime($user['last_login'])) ?></span>
      <?php endif; ?>
    </div>
  </div>

  <!-- Right: Forms -->
  <div>

    <!-- Profile Info Form -->
    <div class="glass-card-elevated" style="padding:var(--space-xl);margin-bottom:var(--space-xl)">
      <div class="profile-section-title">
        <i class="fa-solid fa-user-pen"></i> Personal Information
      </div>
      <form method="POST" id="profile-form">
        <input type="hidden" name="_csrf"   value="<?= csrf_token() ?>">
        <input type="hidden" name="action"  value="update_profile">

        <div class="form-row-2">
          <div class="form-group">
            <label class="form-label">First Name *</label>
            <input type="text" name="first_name" class="form-control"
                   value="<?= htmlspecialchars($user['first_name']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Last Name *</label>
            <input type="text" name="last_name" class="form-control"
                   value="<?= htmlspecialchars($user['last_name']) ?>" required>
          </div>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label class="form-label">Email Address *</label>
            <input type="email" name="email" class="form-control"
                   value="<?= htmlspecialchars($user['email']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Phone</label>
            <input type="tel" name="phone" class="form-control"
                   value="<?= htmlspecialchars($user['phone'] ?? '') ?>" placeholder="+233 XX XXX XXXX">
          </div>
        </div>

        <div style="display:flex;justify-content:flex-end;gap:var(--space-md);border-top:1px solid var(--clr-border);padding-top:var(--space-lg)">
          <button type="submit" class="btn btn-primary" id="save-profile-btn">
            <i class="fa-solid fa-floppy-disk"></i> Save Changes
          </button>
        </div>
      </form>
    </div>

    <!-- Change Password Form -->
    <div class="glass-card-elevated" style="padding:var(--space-xl)">
      <div class="profile-section-title">
        <i class="fa-solid fa-lock"></i> Change Password
      </div>
      <form method="POST" id="password-form">
        <input type="hidden" name="_csrf"  value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="change_password">

        <div class="form-group">
          <label class="form-label">Current Password *</label>
          <input type="password" name="current_password" class="form-control"
                 placeholder="Enter your current password" required autocomplete="current-password">
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label class="form-label">New Password *</label>
            <input type="password" name="new_password" id="new-pw" class="form-control"
                   placeholder="Min 8 characters" required autocomplete="new-password">
          </div>
          <div class="form-group">
            <label class="form-label">Confirm New Password *</label>
            <input type="password" name="confirm_password" id="confirm-pw" class="form-control"
                   placeholder="Repeat new password" required autocomplete="new-password">
          </div>
        </div>

        <div id="pw-match-msg" style="font-size:12px;margin-top:-8px;margin-bottom:var(--space-md);display:none"></div>

        <div style="display:flex;justify-content:flex-end;gap:var(--space-md);border-top:1px solid var(--clr-border);padding-top:var(--space-lg)">
          <button type="submit" class="btn btn-primary" id="change-pw-btn">
            <i class="fa-solid fa-key"></i> Change Password
          </button>
        </div>
      </form>
    </div>

  </div>
</div>

<script>
// Live password match indicator
const newPw     = document.getElementById('new-pw');
const confirmPw = document.getElementById('confirm-pw');
const msg       = document.getElementById('pw-match-msg');

function checkMatch() {
  if (!confirmPw.value) { msg.style.display = 'none'; return; }
  msg.style.display = 'block';
  if (newPw.value === confirmPw.value) {
    msg.style.color = 'var(--clr-success)';
    msg.textContent = '✓ Passwords match';
  } else {
    msg.style.color = 'var(--clr-danger)';
    msg.textContent = '✗ Passwords do not match';
  }
}

newPw.addEventListener('input',     checkMatch);
confirmPw.addEventListener('input', checkMatch);

document.getElementById('password-form').addEventListener('submit', function(e) {
  if (newPw.value !== confirmPw.value) {
    e.preventDefault();
    confirmPw.focus();
  }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
