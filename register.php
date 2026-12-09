<?php
require_once 'includes/bootstrap.php';

$pageTitle = 'Create account';
$error = '';
$name = '';
$email = '';
$isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';

if (logged_in() && ($_SESSION['role'] ?? '') !== 'admin') {
  if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['redirect' => 'index.php']);
    exit;
  }
  header('Location: index.php');
  exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();

  $name = preg_replace('/\s+/', ' ', trim($_POST['full_name'] ?? ''));
  $email = strtolower(trim($_POST['email'] ?? ''));
  $pass = $_POST['password'] ?? '';
  $confirm = $_POST['confirm_password'] ?? '';

  if ($msg = validate_person_name($name)) {
    $error = $msg;
  } elseif ($msg = validate_email($email)) {
    $error = $msg;
  } elseif (str_ends_with($email, '@admin.com')) {
    $error = 'Reserved administrator email domains cannot be used for player accounts.';
  } elseif ($msg = validate_password($pass)) {
    $error = $msg;
  } elseif ($pass !== $confirm) {
    $error = 'Your passwords do not match.';
  } else {
    $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);

    if ($stmt->fetch()) {
      $error = 'That email is already registered.';
    } else {
      try {
        $insert = $pdo->prepare('INSERT INTO users (full_name, email, password) VALUES (?, ?, ?)');
        $insert->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);

        if ($isAjax) {
          header('Content-Type: application/json; charset=utf-8');
          echo json_encode([
            'redirect'  => 'landing.php?auth=login',
            'openModal' => 'login',
            'message'   => 'Account created successfully. Please sign in to continue.'
          ]);
          exit;
        }

        flash('Account created successfully. Please sign in to continue.');
        header('Location: landing.php?auth=login');
        exit;
      } catch (PDOException $e) {
        if (($e->errorInfo[0] ?? '') === '23000') {
          $error = 'That email is already registered.';
        } else {
          throw $e;
        }
      }
    }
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

<section class="auth-promo" aria-label="Join the PaddlePlay community">
  <a class="brand" href="landing.php"><span class="brand-logo" role="img" aria-label="PaddlePlay"></span></a>
  <span class="eyebrow">YOUR NEXT GAME STARTS HERE</span>
  <h2>Find your court.<br>Find your people.</h2>
  <p>Create an account to reserve courts, manage bookings, and keep up with local events.</p>
</section>

<div class="auth-card">
  <a class="brand" href="landing.php"><span class="brand-logo" role="img" aria-label="PaddlePlay"></span></a>
  <span class="eyebrow">JOIN THE GAME</span>
  <h1>Create your<br><em>player account.</em></h1>
  <p class="muted">A few details and you’re ready to book.</p>

  <?php if ($error): ?>
    <div class="alert error"><?= e($error) ?></div>
  <?php endif; ?>

  <form method="post" class="form-stack">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

    <label>
      Full name
      <span class="input-icon">
        👤
        <input type="text" name="full_name" value="<?= e($name) ?>" required minlength="2" maxlength="100" autocomplete="name" placeholder="Your full name">
      </span>
    </label>

    <label>
      Email address
      <span class="input-icon">
        ✉
        <input type="email" name="email" value="<?= e($email) ?>" required maxlength="150" autocomplete="email" placeholder="you@example.com">
      </span>
    </label>

    <label>
      Password
      <span class="input-icon">
        🔒
        <input type="password" name="password" required minlength="8" maxlength="128" autocomplete="new-password" placeholder="At least 8 characters">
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

    <label>
      Confirm password
      <span class="input-icon">
        🔒
        <input type="password" name="confirm_password" required minlength="8" maxlength="128" autocomplete="new-password" placeholder="Repeat your password">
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

    <button type="submit" class="btn btn-lime btn-wide">Create account ↗</button>
  </form>

  <p class="auth-foot">Already have an account? <a href="landing.php?auth=login">Sign in</a></p>
</div>

<?php require 'includes/footer.php'; ?>