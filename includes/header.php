<?php
$pageTitle = $pageTitle ?? 'PaddlePlay';
$currentPage = basename($_SERVER['PHP_SELF']);
$isAuth = in_array($currentPage, ['login.php', 'register.php', 'admin_login.php']);
$isAdminSession = !empty($_SESSION['admin_id']) || (($_SESSION['role'] ?? '') === 'admin');
$isAdminPage = in_array($currentPage, ['admin.php', 'admin_bookings.php', 'admin_courts.php', 'admin_payments.php', 'admin_users.php']) || ($currentPage === 'profile.php' && $isAdminSession);
$hideHeader = !empty($hideTopbar) || $isAuth || $isAdminPage;
$isApp = !empty($dashboardBackground) || (!$isAuth && in_array($currentPage, ['index.php', 'dashboard.php', 'book.php', 'reservations.php', 'edit_reservation.php', 'admin.php', 'admin_bookings.php', 'admin_courts.php', 'admin_payments.php', 'admin_users.php', 'open_play.php', 'tournaments.php', 'profile.php']));
$bookTarget = logged_in() ? 'book.php' : 'login.php';
$bookingsTarget = logged_in() ? 'reservations.php' : 'login.php';
$bookingPages = ['reservations.php', 'edit_reservation.php'];
$dashboardPages = ['index.php', 'dashboard.php'];
$bodyClass = $isAuth ? 'auth-page' : ($isApp ? 'app-page' : 'public-page');
if ($currentPage === 'landing.php') $bodyClass .= ' landing-home no-topbar';
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= e($pageTitle) ?> | PaddlePlay</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,400;0,500;0,600;0,700;0,800;1,400;1,600;1,700;1,800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>

<body class="<?= e($bodyClass) ?>">
    <?php if (!$hideHeader): ?><header class="topbar">
            <a class="brand" href="<?= e(logged_in() ? 'index.php' : 'landing.php') ?>"><span class="brand-logo" role="img" aria-label="PaddlePlay"></span></a>
            <nav aria-label="Main navigation">
                <a class="<?= in_array($currentPage, $dashboardPages) ? 'active' : '' ?>" href="index.php">Dashboard</a>
                <a class="<?= $currentPage === 'book.php' ? 'active' : '' ?>" href="<?= e($bookTarget) ?>">Book a Court</a>
                <a class="<?= in_array($currentPage, $bookingPages) ? 'active' : '' ?>" href="<?= e($bookingsTarget) ?>">Bookings</a>
            </nav>
            <div class="top-actions"><?php if (logged_in()): ?><?php $fullName = trim($_SESSION['full_name'] ?? 'Player');
                                                                $initial = strtoupper(substr($fullName !== '' ? $fullName : 'P', 0, 1)); ?><a class="top-profile-pill <?= $currentPage === 'profile.php' ? 'active' : '' ?>" href="profile.php" aria-label="Open your profile" title="<?= e($fullName) ?>"><span class="profile-dot"><?= e($initial) ?></span><span>Profile</span></a><a class="top-logout" href="logout.php" aria-label="Log out" title="Log out">Log out</a><?php else: ?><a class="nav-login" href="login.php" data-auth-modal="login">Login</a><a class="btn btn-lime btn-small" href="register.php" data-auth-modal="register">Sign Up</a><?php endif; ?></div>
        </header><?php endif; ?>
    <main class="<?= $isAuth ? 'auth-shell' : '' ?>">
        <?php if ($f = take_flash()): ?><div class="alert <?= e($f[1]) ?>"><?= e($f[0]) ?></div><?php endif; ?>