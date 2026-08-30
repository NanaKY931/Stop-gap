<?php
session_start();
require_once __DIR__ . '/config/db.php';

// Already logged in
if (isset($_SESSION['user_id'])) {
  header('Location: ' . BASE_URL . '/dashboard.php');
  exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();

  $email = trim($_POST['email'] ?? '');
  $password = $_POST['password'] ?? '';

  if (empty($email) || empty($password)) {
    $error = 'Please enter both email and password.';
  } else {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND status = 'active'");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
      // Regenerate session ID to prevent fixation
      session_regenerate_id(true);

      $_SESSION['user_id'] = $user['id'];
      $_SESSION['first_name'] = $user['first_name'];
      $_SESSION['last_name'] = $user['last_name'];
      $_SESSION['email'] = $user['email'];
      $_SESSION['role'] = $user['role'];
      $_SESSION['dept_id'] = $user['department_id'];
      $_SESSION['staff_id'] = $user['staff_id'];

      // Update last login
      $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
      log_activity($pdo, 'LOGIN', 'user', $user['id'], 'User logged in');

      header('Location: ' . BASE_URL . '/dashboard.php');
      exit();
    } else {
      $error = 'Invalid email or password. Please try again.';
      // Tiny delay to slow brute-force
      usleep(500000);
    }
  }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description"
    content="Stop-gap — Secure healthcare patient records and accounting system. Sign in to access your portal.">
  <title>Sign In — Stop-gap Healthcare</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <script>
    if (localStorage.getItem('theme') === 'light') {
      document.documentElement.removeAttribute('data-theme');
    } else {
      document.documentElement.setAttribute('data-theme', 'dark');
    }
  </script>
  <style>
    body {
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 100vh;
    }

    /* Animated background mesh */
    body::before {
      content: '';
      position: fixed;
      inset: 0;
      background:
        radial-gradient(ellipse 60% 50% at 20% 30%, rgba(0, 212, 170, 0.12) 0%, transparent 60%),
        radial-gradient(ellipse 50% 60% at 80% 70%, rgba(79, 142, 247, 0.10) 0%, transparent 60%),
        radial-gradient(ellipse 40% 40% at 50% 10%, rgba(167, 139, 250, 0.08) 0%, transparent 50%);
      pointer-events: none;
      z-index: 0;
      animation: meshShift 12s ease-in-out infinite alternate;
    }

    @keyframes meshShift {
      0% {
        opacity: 1;
      }

      100% {
        opacity: 0.6;
      }
    }

    .login-wrapper {
      position: relative;
      z-index: 1;
      display: flex;
      gap: 0;
      width: 100%;
      max-width: 900px;
      min-height: 560px;
      border-radius: var(--radius-xl);
      overflow: hidden;
      box-shadow: 0 32px 64px rgba(0, 0, 0, 0.6), 0 0 0 1px var(--clr-border);
    }

    /* Left panel — branding */
    .login-brand {
      flex: 1;
      background: linear-gradient(145deg, #0a1628 0%, #0d2040 50%, #071524 100%);
      border-right: 1px solid var(--clr-border);
      padding: var(--space-3xl) var(--space-2xl);
      display: flex;
      flex-direction: column;
      justify-content: center;
      position: relative;
      overflow: hidden;
    }

    .login-brand::before {
      content: '';
      position: absolute;
      bottom: -60px;
      right: -60px;
      width: 240px;
      height: 240px;
      border-radius: 50%;
      background: radial-gradient(circle, rgba(0, 212, 170, 0.15) 0%, transparent 70%);
    }

    .brand-logo {
      display: flex;
      align-items: center;
      gap: var(--space-md);
      margin-bottom: var(--space-3xl);
    }

    .brand-icon {
      width: 52px;
      height: 52px;
      background: linear-gradient(135deg, var(--clr-primary), var(--clr-secondary));
      border-radius: var(--radius-lg);
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 24px;
      box-shadow: 0 0 32px rgba(0, 212, 170, 0.4);
    }

    .brand-name {
      font-size: 28px;
      font-weight: 800;
      letter-spacing: -1px;
    }

    .brand-name span {
      color: var(--clr-primary);
    }

    .brand-tagline {
      font-size: 22px;
      font-weight: 700;
      color: #5eead4;
      line-height: 1.3;
      margin-bottom: var(--space-lg);
    }

    .brand-desc {
      font-size: 14px;
      color: var(--txt-secondary);
      line-height: 1.7;
      margin-bottom: var(--space-2xl);
    }

    .brand-features {
      list-style: none;
    }

    .brand-features li {
      display: flex;
      align-items: center;
      gap: var(--space-md);
      font-size: 13px;
      color: var(--txt-secondary);
      margin-bottom: var(--space-md);
    }

    .brand-features li i {
      color: var(--clr-primary);
      width: 18px;
    }

    /* Right panel — form */
    .login-form-panel {
      width: 400px;
      background: var(--clr-bg-2);
      padding: var(--space-3xl) var(--space-2xl);
      display: flex;
      flex-direction: column;
      justify-content: center;
    }

    .login-form-panel h1 {
      font-size: 24px;
      font-weight: 800;
      margin-bottom: var(--space-sm);
      letter-spacing: -0.5px;
    }

    .login-sub {
      font-size: 14px;
      color: var(--txt-muted);
      margin-bottom: var(--space-2xl);
    }

    .input-wrapper {
      position: relative;
    }

    .input-icon {
      position: absolute;
      left: 14px;
      top: 50%;
      transform: translateY(-50%);
      color: var(--txt-muted);
      font-size: 14px;
    }

    .input-wrapper .form-control {
      padding-left: 42px;
    }

    .pw-toggle {
      position: absolute;
      right: 14px;
      top: 50%;
      transform: translateY(-50%);
      cursor: pointer;
      color: var(--txt-muted);
      font-size: 14px;
      transition: color var(--transition-fast);
    }

    .pw-toggle:hover {
      color: var(--txt-primary);
    }

    .login-btn {
      width: 100%;
      padding: 12px;
      font-size: 15px;
      justify-content: center;
      margin-top: var(--space-sm);
    }

    .login-divider {
      display: flex;
      align-items: center;
      gap: var(--space-md);
      margin: var(--space-xl) 0;
      color: var(--txt-muted);
      font-size: 12px;
    }

    .login-divider::before,
    .login-divider::after {
      content: '';
      flex: 1;
      height: 1px;
      background: var(--clr-border);
    }

    .role-pills {
      display: flex;
      gap: var(--space-sm);
      flex-wrap: wrap;
    }

    .role-pill {
      flex: 1;
      min-width: 80px;
      padding: 8px;
      background: var(--clr-surface);
      border: 1px solid var(--clr-border);
      border-radius: var(--radius-md);
      text-align: center;
      font-size: 11px;
      font-weight: 600;
      color: var(--txt-muted);
      cursor: pointer;
      transition: all var(--transition-fast);
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 4px;
    }

    .role-pill i {
      font-size: 16px;
    }

    .role-pill:hover {
      border-color: var(--clr-primary);
      color: var(--clr-primary);
      background: var(--clr-primary-dim);
    }

    @media (max-width: 700px) {
      .login-brand {
        display: none;
      }

      .login-form-panel {
        width: 100%;
      }

      .login-wrapper {
        max-width: 420px;
      }
    }
  </style>
</head>

<body>

  <div class="login-wrapper">
    <!-- Brand Panel -->
    <div class="login-brand">
      <div class="brand-logo">
        <div class="brand-icon">⚕</div>
        <div class="brand-name"><span>Stop-gap</span></div>
      </div>
      <h2 class="brand-tagline">Healthcare Records &amp; Accounting System</h2>
      <p class="brand-desc">
        A centralized platform for securely managing patient records, prescriptions, and financial operations across
        your entire healthcare facility.
      </p>
      <ul class="brand-features">
        <li><i class="fa-solid fa-shield-halved"></i> Secure, role-based access control</li>
        <li><i class="fa-solid fa-file-medical"></i> Patient records with full audit trails</li>
        <li><i class="fa-solid fa-prescription-bottle-medical"></i> Prescription tracking &amp; dispensing</li>
        <li><i class="fa-solid fa-file-invoice-dollar"></i> Integrated billing &amp; payroll</li>
        <li><i class="fa-solid fa-arrow-right-arrow-left"></i> Cross-department record transfers</li>
      </ul>
    </div>

    <!-- Form Panel -->
    <div class="login-form-panel">
      <h1>Welcome back</h1>
      <p class="login-sub">Sign in to your Stop-gap portal</p>

      <?php if ($error): ?>
        <div class="alert alert-danger" id="login-error">
          <i class="fa-solid fa-circle-exclamation"></i>
          <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>

      <form method="POST" id="login-form" novalidate>
        <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
        <div class="form-group">
          <label for="email" class="form-label">Email Address</label>
          <div class="input-wrapper">
            <i class="fa-regular fa-envelope input-icon"></i>
            <input type="email" id="email" name="email" class="form-control" placeholder="you@hospital.com"
              value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required autocomplete="email">
          </div>
        </div>

        <div class="form-group">
          <label for="password" class="form-label">Password</label>
          <div class="input-wrapper">
            <i class="fa-solid fa-lock input-icon"></i>
            <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" required
              autocomplete="current-password">
            <span class="pw-toggle" id="pw-toggle" title="Show password"><i class="fa-regular fa-eye"></i></span>
          </div>
        </div>

        <button type="submit" class="btn btn-primary login-btn" id="login-btn">
          <i class="fa-solid fa-right-to-bracket"></i> Sign In
        </button>
      </form>

      <div class="login-divider">Access by role</div>

      <div class="role-pills">
        <div class="role-pill"><i class="fa-solid fa-user-doctor"></i> Doctor</div>
        <div class="role-pill"><i class="fa-solid fa-user-nurse"></i> Nurse</div>
        <div class="role-pill"><i class="fa-solid fa-pills"></i> Pharmacist</div>
        <div class="role-pill"><i class="fa-solid fa-user-gear"></i> Admin</div>
      </div>
    </div>
  </div>

  <script>
    // Password toggle
    document.getElementById('pw-toggle').addEventListener('click', function () {
      const pw = document.getElementById('password');
      const icon = this.querySelector('i');
      if (pw.type === 'password') {
        pw.type = 'text';
        icon.className = 'fa-regular fa-eye-slash';
      } else {
        pw.type = 'password';
        icon.className = 'fa-regular fa-eye';
      }
    });

    // Loading state
    document.getElementById('login-form').addEventListener('submit', function () {
      const btn = document.getElementById('login-btn');
      btn.innerHTML = '<span class="spinner"></span> Signing in...';
      btn.disabled = true;
    });
  </script>
</body>

</html>