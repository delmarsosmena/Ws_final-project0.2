<?php
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<nav class="ios-dock" aria-label="Main navigation">
    <a class="dock-item <?= (in_array($currentPage, ['index.php', 'dashboard.php']) || !empty($dashboardBackground)) ? 'active' : '' ?>" href="index.php"><span aria-hidden="true">⌂</span><small>Dashboard</small></a>
    <a class="dock-item <?= $currentPage === 'book.php' ? 'active' : '' ?>" href="book.php"><span aria-hidden="true">＋</span><small>Book now</small></a>
    <a class="dock-item <?= $currentPage === 'profile.php' ? 'active' : '' ?>" href="profile.php"><svg viewBox="0 0 24 24" aria-hidden="true">
            <circle cx="12" cy="8" r="3.5"></circle>
            <path d="M4.5 20a7.5 7.5 0 0 1 15 0"></path>
        </svg><small>Profile</small></a>
</nav>