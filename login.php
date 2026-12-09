<?php
require_once 'includes/bootstrap.php';
$pageTitle = 'Sign in';
$error = '';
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
    $email = strtolower(trim($_POST['email'] ?? ''));
    $s = $pdo->prepare("SELECT * FROM users WHERE email=? AND role='player'");
    $s->execute([$email]);
    $u = $s->fetch();
    if ($u && password_verify($_POST['password'] ?? '', $u['password'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $u['user_id'];
        $_SESSION['full_name'] = $u['full_name'];
        $_SESSION['email'] = $u['email'];
        $_SESSION['role'] = $u['role'];
        unset($_SESSION['guest_mode'], $_SESSION['guest_email'], $_SESSION['guest_name'], $_SESSION['admin_id']);
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['redirect' => 'index.php']);
            exit;
        }
        header('Location: index.php');
        exit;
    }
    $error = 'Email or password is incorrect. Use the administrator sign-in for staff accounts.';
}
if ($isAjax && $_SERVER['REQUEST_METHOD'] === 'POST') {
    http_response_code(422);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $error]);
    exit;
}
require 'includes/header.php'; ?>
<section class="auth-promo" aria-label="Welcome to PaddlePlay">
    <a class="brand" href="landing.php"><span class="brand-logo" role="img" aria-label="PaddlePlay"></span></a>
    <span class="eyebrow">PLAY · LEARN · COMPETE · CONNECT</span>
    <h2>Make room<br>for a good game.</h2>
    <p>Book a court, meet your people, and enjoy more pickleball together.</p>
</section>
<div class="auth-card"><a class="brand" href="landing.php"><span class="brand-logo" role="img" aria-label="PaddlePlay"></span></a><span class="eyebrow">WELCOME BACK</span>
    <h1>Good to have<br>you <em>back.</em></h1>
    <p class="muted">Sign in to manage your court time.</p><?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form-stack"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><label>Email address<span class="input-icon">✉<input type="email" name="email" required autocomplete="email" placeholder="you@example.com"></span></label><label>Password<span class="input-icon">🔒<input type="password" name="password" required autocomplete="current-password" placeholder="Your password"><button class="password-toggle" type="button" aria-label="Show password" data-password-toggle><svg class="password-eye" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                        <circle cx="12" cy="12" r="3" />
                    </svg><svg class="password-eye-off" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A10.7 10.7 0 0 1 12 5c5.5 0 9.8 4 11 7-.5 1.5-1.6 2.8-3.2 4M6.6 6.6C4.3 7.9 2.5 9.8 1 12c1 3.4 4.8 7 11 7 1.5 0 2.9-.3 4.1-.8" />
                    </svg></button></span></label>
        <div class="auth-options"><a href="mailto:support@paddleplay.local?subject=Password%20reset">Forgot password?</a></div><button class="btn btn-lime btn-wide">Sign in ↗</button>
    </form>
    <p class="auth-foot">New to PaddlePlay? <a href="register.php" data-auth-modal="register">Create an account</a> · <a href="admin_login.php" data-auth-modal="admin">Admin sign in</a></p>
</div>
<?php require 'includes/footer.php'; ?>