<?php
require_once 'includes/bootstrap.php';

if (!logged_in() || ($_SESSION['role'] ?? '') === 'admin') {
  header('Location: login.php');
  exit;
}

$pageTitle = 'My bookings';
$owner = reservation_owner_sql();
$ownerValue = reservation_owner_value();
$today = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();

  $id = filter_var($_POST['reservation_id'] ?? 0, FILTER_VALIDATE_INT);
  $action = $_POST['action'] ?? '';

  if (!$id || $id < 1 || !in_array($action, ['cancel', 'delete'], true)) {
    flash('Invalid reservation action.', 'error');
  } elseif ($action === 'delete') {
    $stmt = $pdo->prepare("DELETE r FROM bookings r WHERE r.booking_id = ? AND $owner AND r.status = 'cancelled'");
    $stmt->execute([$id, $ownerValue]);
    flash(
      $stmt->rowCount() ? 'Cancelled reservation deleted.' : 'Only your cancelled reservations can be deleted.',
      $stmt->rowCount() ? 'success' : 'error'
    );
  } else {
    $stmt = $pdo->prepare("UPDATE bookings r SET status = 'cancelled' WHERE r.booking_id = ? AND $owner AND r.status IN ('confirmed', 'pending_payment') AND r.reservation_date >= ?");
    $stmt->execute([$id, $ownerValue, $today]);
    flash(
      $stmt->rowCount() ? 'Reservation cancelled.' : 'Reservation could not be cancelled.',
      $stmt->rowCount() ? 'success' : 'error'
    );
  }

  header('Location: reservations.php');
  exit;
}

$query = $pdo->prepare("SELECT r.*, c.court_name, p.status AS payment_status, p.method AS payment_method FROM bookings r JOIN courts c ON c.court_id = r.court_id LEFT JOIN payments p ON p.booking_id = r.booking_id WHERE $owner ORDER BY r.reservation_date DESC, r.start_time DESC");
$query->execute([$ownerValue]);
$rows = $query->fetchAll();

$next = $pdo->prepare("SELECT r.*, c.court_name FROM bookings r JOIN courts c ON c.court_id = r.court_id WHERE $owner AND r.status IN ('confirmed', 'pending_payment') AND r.reservation_date >= ? ORDER BY r.reservation_date, r.start_time LIMIT 1");
$next->execute([$ownerValue, $today]);
$nextBooking = $next->fetch();

require 'includes/header.php';
?>

<div class="app-layout bookings-layout">
  <section class="app-main bookings-main">
    <div class="page-top">
      <div>
        <span class="eyebrow">YOUR PLAY SCHEDULE</span>
        <h1>My <em>bookings.</em></h1>
        <p class="muted">View, edit, and manage your court reservations.</p>
      </div>
      <a class="btn btn-lime" href="book.php">＋ New booking</a>
    </div>

    <?php if ($nextBooking): ?>
      <section class="next-booking">
        <div class="next-booking-icon">✦</div>
        <div class="next-booking-copy">
          <span class="eyebrow">UP NEXT</span>
          <h2><?= e($nextBooking['court_name']) ?> <span>·</span> <?= e(date('D, M j, Y', strtotime($nextBooking['reservation_date']))) ?></h2>
          <p>
            <?= e(date('g:i A', strtotime($nextBooking['start_time']))) ?> – <?= e(date('g:i A', strtotime($nextBooking['end_time']))) ?>
            <span class="next-booking-dot"></span>
            <?= e(ucwords(str_replace('_', ' ', $nextBooking['status']))) ?>
          </p>
        </div>
        <a class="next-booking-action" href="edit_reservation.php?id=<?= (int)$nextBooking['booking_id'] ?>">Edit booking <span>↗</span></a>
      </section>
    <?php else: ?>
      <section class="next-booking next-booking-empty">
        <div class="next-booking-icon">＋</div>
        <div class="next-booking-copy">
          <span class="eyebrow">YOUR NEXT GAME STARTS HERE</span>
          <h2>Ready to get back on court?</h2>
          <p>Choose a court and find a time that works for you.</p>
        </div>
        <a class="next-booking-action" href="book.php">Find a court <span>↗</span></a>
      </section>
    <?php endif; ?>

    <div class="table-card">
      <div class="table-title">
        <h2>All reservations</h2>
        <span><?= count($rows) ?> total</span>
      </div>
      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>COURT</th>
              <th>DATE</th>
              <th>TIME</th>
              <th>BOOKING</th>
              <th>PAYMENT</th>
              <th>BOOKED AS</th>
              <th>ACTIONS</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td><strong><?= e($r['court_name']) ?></strong></td>
                <td><?= e(date('M j, Y', strtotime($r['reservation_date']))) ?></td>
                <td><?= e(date('g:i A', strtotime($r['start_time']))) ?> – <?= e(date('g:i A', strtotime($r['end_time']))) ?></td>
                <td>
                  <span class="status <?= e($r['status'] === 'pending_payment' ? 'pending' : $r['status']) ?>">
                    <?= e(ucwords(str_replace('_', ' ', $r['status']))) ?>
                  </span>
                </td>
                <td>
                  <span class="status <?= e($r['payment_status'] ?? 'pending') ?>">
                    <?= e(ucfirst($r['payment_status'] ?? 'pending')) ?>
                  </span>
                </td>
                <td><?= $r['user_id'] ? 'Player account' : 'Guest · ' . e($r['guest_name'] ?: 'Guest') ?></td>
                <td>
                  <?php if (in_array($r['status'], ['confirmed', 'pending_payment'], true) && $r['reservation_date'] >= $today): ?>
                    <a class="link-button link-edit" href="edit_reservation.php?id=<?= (int)$r['booking_id'] ?>">Edit</a>
                    <form method="post" class="inline-action" data-confirm="Cancel this reservation?">
                      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="reservation_id" value="<?= (int)$r['booking_id'] ?>">
                      <input type="hidden" name="action" value="cancel">
                      <button type="submit" class="link-button">Cancel</button>
                    </form>
                  <?php elseif ($r['status'] === 'cancelled'): ?>
                    <form method="post" data-confirm="Permanently delete this cancelled reservation?">
                      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="reservation_id" value="<?= (int)$r['booking_id'] ?>">
                      <input type="hidden" name="action" value="delete">
                      <button type="submit" class="link-button">Delete</button>
                    </form>
                  <?php else: ?>
                    —
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>

            <?php if (!$rows): ?>
              <tr>
                <td colspan="7" class="empty-state">No reservations yet. Your next game starts with a booking.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>
</div>

<?php require 'includes/app_nav.php';
require 'includes/footer.php'; ?>