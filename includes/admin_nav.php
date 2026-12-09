<?php
$currentAdminPage = basename($_SERVER['PHP_SELF']);
$adminName = trim($_SESSION['admin_name'] ?? $_SESSION['full_name'] ?? 'Administrator');
$adminInitial = strtoupper(substr($adminName !== '' ? $adminName : 'A', 0, 1));
?>
<header class="admin-topbar">
    <a class="brand" href="admin.php"><span class="brand-logo" role="img" aria-label="PaddlePlay"></span><small>ADMIN</small></a>
    <nav aria-label="Administrator navigation">
        <a class="<?= $currentAdminPage === 'admin.php' ? 'active' : '' ?>" href="admin.php">Dashboard</a>
        <a class="<?= $currentAdminPage === 'admin_bookings.php' ? 'active' : '' ?>" href="admin_bookings.php">Booking management</a>
        <a class="<?= $currentAdminPage === 'admin_courts.php' ? 'active' : '' ?>" href="admin_courts.php">Court management</a>
        <a class="<?= $currentAdminPage === 'admin_payments.php' ? 'active' : '' ?>" href="admin_payments.php">Payment management</a>
        <a class="<?= $currentAdminPage === 'admin_users.php' ? 'active' : '' ?>" href="admin_users.php">User management</a>
    </nav>
    <div class="admin-user top-actions">
        <a class="top-profile-pill <?= $currentAdminPage === 'profile.php' ? 'active' : '' ?>" href="profile.php" aria-label="Open your profile" title="<?= e($adminName) ?>">
            <span class="profile-dot"><?= e($adminInitial) ?></span>
            <span>Profile</span>
        </a>
        <a class="top-logout" href="logout.php" aria-label="Log out" title="Log out">Log out</a>
    </div>
</header>