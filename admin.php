<?php
require_once 'includes/bootstrap.php';
require_admin();

$pageTitle = 'Admin dashboard';
$today = date('Y-m-d');

$totalBookings = (int)$pdo->query('SELECT COUNT(*) FROM bookings')->fetchColumn();
$totalCourts = (int)$pdo->query('SELECT COUNT(*) FROM courts')->fetchColumn();

$reservedStmt = $pdo->prepare("SELECT COUNT(DISTINCT b.court_id) FROM bookings b JOIN courts c ON c.court_id = b.court_id WHERE c.status = 'available' AND b.reservation_date = ? AND b.status IN ('pending_payment', 'confirmed')");
$reservedStmt->execute([$today]);
$reservedCourts = (int)$reservedStmt->fetchColumn();

$openCourts = (int)$pdo->query("SELECT COUNT(*) FROM courts WHERE status = 'available'")->fetchColumn();
$availableCourts = max(0, $openCourts - $reservedCourts);

$totalPayments = (int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn();
$pendingPayments = (int)$pdo->query("SELECT COUNT(*) FROM payments WHERE status = 'pending'")->fetchColumn();

$recent = $pdo->query("SELECT b.booking_id, b.reservation_date, b.start_time, b.end_time, b.booking_price, b.status AS booking_status, p.status AS payment_status, c.court_name, COALESCE(u.full_name, b.guest_name, 'Guest') AS customer_name FROM bookings b JOIN courts c ON c.court_id = b.court_id LEFT JOIN users u ON u.user_id = b.user_id LEFT JOIN payments p ON p.booking_id = b.booking_id ORDER BY b.created_at DESC LIMIT 8")->fetchAll();

require 'includes/header.php';
require 'includes/admin_nav.php';
?>

<div class="app-layout">
  <section class="app-main admin-main">
    <div class="page-top">
      <div>
        <span class="eyebrow">PADDLEPLAY CONTROL CENTER</span>
        <h1>Admin <em>dashboard.</em></h1>
        <p class="muted">Bookings, court availability, and payment activity at a glance.</p>
      </div>
    </div>

    <div class="stat-grid admin-stats">
      <div class="stat-card">
        <span>TOTAL BOOKINGS</span>
        <strong><?= $totalBookings ?></strong>
        <small>All booking records</small>
      </div>
      <div class="stat-card">
        <span>TOTAL COURTS</span>
        <strong><?= $totalCourts ?></strong>
        <small>Venue capacity</small>
      </div>
      <div class="stat-card">
        <span>AVAILABLE COURTS</span>
        <strong><?= $availableCourts ?></strong>
        <small>Not blocked or reserved today</small>
      </div>
      <div class="stat-card">
        <span>RESERVED COURTS</span>
        <strong><?= $reservedCourts ?></strong>
        <small>With bookings today</small>
      </div>
      <div class="stat-card stat-dark">
        <span>TOTAL PAYMENTS</span>
        <strong><?= $totalPayments ?></strong>
        <small>Linked payment records</small>
      </div>
      <div class="stat-card">
        <span>PENDING PAYMENTS</span>
        <strong><?= $pendingPayments ?></strong>
        <small>Awaiting verification</small>
      </div>
    </div>

    <div class="table-card">
      <div class="table-title">
        <h2>Recent bookings</h2>
        <a class="text-link" href="admin_bookings.php">Manage bookings ↗</a>
      </div>
      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>BOOKED BY</th>
              <th>COURT</th>
              <th>DATE / TIME</th>
              <th>PRICE</th>
              <th>BOOKING</th>
              <th>PAYMENT</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recent as $booking): ?>
              <tr>
                <td><?= e($booking['customer_name']) ?></td>
                <td><?= e($booking['court_name']) ?></td>
                <td>
                  <?= e(date('M j, Y', strtotime($booking['reservation_date']))) ?>
                  <small class="cell-sub"><?= e(date('g:i A', strtotime($booking['start_time']))) ?>–<?= e(date('g:i A', strtotime($booking['end_time']))) ?></small>
                </td>
                <td>₱<?= e(number_format((float)$booking['booking_price'], 2)) ?></td>
                <td>
                  <span class="status <?= e($booking['booking_status'] === 'pending_payment' ? 'pending' : $booking['booking_status']) ?>">
                    <?= e(ucwords(str_replace('_', ' ', $booking['booking_status']))) ?>
                  </span>
                </td>
                <td>
                  <span class="status <?= e($booking['payment_status'] ?? 'pending') ?>">
                    <?= e(ucfirst($booking['payment_status'] ?? 'Missing')) ?>
                  </span>
                </td>
              </tr>
            <?php endforeach; ?>

            <?php if (!$recent): ?>
              <tr>
                <td colspan="6" class="empty-state">No bookings have been created yet.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>
</div>

<?php require 'includes/footer.php'; ?>