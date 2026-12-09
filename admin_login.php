<?php
require_once 'includes/bootstrap.php';

$pageTitle = 'Admin sign in';
$error = '';
$email = '';
$isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';

if (!empty($_SESSION['admin_id']) || (logged_in() && ($_SESSION['role'] ?? '') === 'admin')) {
  if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['redirect' => 'admin.php']);
    exit;
  }
  header('Location: admin.php');
  exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();

  $email = strtolower(trim($_POST['email'] ?? ''));
  $password = $_POST['password'] ?? '';

  if ($email === '' || $password === '') {
    $error = 'Please enter both your administrator email and password.';
  } elseif (validate_email($email) !== null || !str_ends_with($email, '@admin.com')) {
    $error = 'Please enter a valid @admin.com administrator email address.';
  } else {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND role = 'admin' AND email LIKE '%@admin.com' LIMIT 1");
    $stmt->execute([$email]);
    $admin = $stmt->fetch();

    if ($admin && password_verify($password, $admin['password'])) {
      session_regenerate_id(true);
      $_SESSION['admin_id'] = $admin['user_id'];
      $_SESSION['user_id'] = $admin['user_id'];
      $_SESSION['admin_name'] = $admin['full_name'];
      $_SESSION['admin_email'] = $admin['email'];
      $_SESSION['full_name'] = $admin['full_name'];
      $_SESSION['email'] = $admin['email'];
      $_SESSION['role'] = 'admin';
      unset($_SESSION['guest_mode'], $_SESSION['guest_email'], $_SESSION['guest_name']);

      if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['redirect' => 'admin.php']);
        exit;
      }
      header('Location: admin.php');
      exit;
    }

    $error = 'Administrator email or password is incorrect.';
  }
}

if ($isAjax && $_SERVER['REQUEST_METHOD'] === 'POST') {
  http_response_code(422);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['error' => $error]);
  exit;
}

require 'includes/header.php';
?>

<section class="auth-promo" aria-label="PaddlePlay Administration">
  <a class="brand" href="landing.php"><span class="brand-logo" role="img" aria-label="PaddlePlay"></span></a>
  <span class="eyebrow">PADDLEPLAY CONTROL CENTER</span>
  <h2>Manage courts,<br>bookings &amp; schedules.</h2>
  <p>Sign in with your administrator credentials to oversee court availability, reservations, and payments.</p>
</section>

<div class="auth-card">
  <a class="brand" href="landing.php"><span class="brand-logo" role="img" aria-label="PaddlePlay"></span></a>
  <span class="eyebrow">STAFF ACCESS</span>
  <h1>Administrator<br><em>sign in.</em></h1>
  <p class="muted">Authorized personnel only.</p>

  <?php if ($error): ?>
    <div class="alert error"><?= e($error) ?></div>
  <?php endif; ?>

  <form method="post" class="form-stack">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

    <label>
      Admin email address
      <span class="input-icon">
        ✉
        <input type="email" name="email" value="<?= e($email) ?>" required maxlength="150" autocomplete="email" placeholder="staff@admin.com">
      </span>
    </label>

    <label>
      Password
      <span class="input-icon">
        🔒
        <input type="password" name="password" required autocomplete="current-password" placeholder="Your password">
        <button class="password-toggle" type="button" aria-label="Show password" data-password-toggle>
          <svg class="password-eye" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
            <circle cx="12" cy="12" r="3" />
          </svg>
          <svg class="password-eye-off" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
            <path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A10.7 10.7 0 0 1 12 5c5.5 0 9.8 4 11 7-.5 1.5-1.6 2.8-3.2 4M6.6 6.6C4.3 7.9 2.5 9.8 1 12c1 3.4 4.8 7 11 7 1.5 0 2.9-.3 4.1-.8" />
          </svg>
        </button>
      </span>
    </label>

    <button type="submit" class="btn btn-lime btn-wide">Sign in to dashboard ↗</button>
  </form>

  <p class="auth-foot">
    Player account? <a href="login.php">Player sign in</a> · <a href="landing.php">Back to home</a>
  </p>
</div>

<?php require 'includes/footer.php'; ?>