<?php
require_once 'includes/bootstrap.php';

if (!logged_in() || ($_SESSION['role'] ?? '') === 'admin') {
  header('Location: login.php');
  exit;
}

$pageTitle = 'Book a court';
$error = '';
$hourlyRate = 250.00;
$openHour = 8;
$closeHour = 24;

$courts = $pdo->query("SELECT * FROM courts WHERE status = 'available' ORDER BY court_id")->fetchAll();
$courtId = (int)($_POST['court_id'] ?? $_GET['court_id'] ?? ($courts[0]['court_id'] ?? 0));

$dateInput = $_POST['reservation_date'] ?? $_GET['date'] ?? date('Y-m-d');
$selectedDate = is_string($dateInput) ? $dateInput : '';

$timeInput = $_POST['time_slot'] ?? '';
$selectedTime = is_string($timeInput) ? $timeInput : '';

$durationInput = $_POST['duration_hours'] ?? '1';
$selectedDuration = is_string($durationInput) ? $durationInput : '';

$selectedMethod = $_POST['payment_method'] ?? 'cash';

$reserved = [];
$isDateValid = validate_booking_date($selectedDate, true) === null;

if ($courtId && $isDateValid) {
  $busy = $pdo->prepare("SELECT start_time, end_time FROM bookings WHERE court_id = ? AND reservation_date = ? AND status IN ('pending_payment', 'confirmed')");
  $busy->execute([$courtId, $selectedDate]);
  $reserved = $busy->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  verify_csrf();

  $durationHours = filter_var($selectedDuration, FILTER_VALIDATE_INT);
  $dateError = validate_booking_date($selectedDate, false);
  $slotError = $durationHours === false
    ? 'Please select a valid booking duration.'
    : validate_time_slot($selectedTime, $durationHours, $openHour, $closeHour);

  if (!$courtId || $dateError !== null || $slotError !== null || ($selectedDate === date('Y-m-d') && $selectedTime <= date('H:00'))) {
    $error = $dateError ?? $slotError ?? 'Choose an available court, a future date, and a valid duration within the 8:00 AM to midnight schedule.';
  } elseif ($selectedMethod !== 'cash') {
    $error = 'Select a valid payment method before confirming your booking.';
  } else {
    try {
      $pdo->beginTransaction();

      $lock = $pdo->prepare("SELECT court_id FROM courts WHERE court_id = ? AND status = 'available' FOR UPDATE");
      $lock->execute([$courtId]);

      if (!$lock->fetchColumn()) {
        $error = 'This court is not currently available. Choose another court.';
        $pdo->rollBack();
      } else {
        $endTime = date('H:i:s', strtotime($selectedTime . ' +' . $durationHours . ' hours'));
        $overlapEnd = $endTime === '00:00:00' ? '24:00:00' : $endTime;

        $check = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE court_id = ? AND reservation_date = ? AND status IN ('pending_payment', 'confirmed') AND start_time < ? AND (end_time > ? OR end_time = '00:00:00')");
        $check->execute([$courtId, $selectedDate, $overlapEnd, $selectedTime . ':00']);

        if ($check->fetchColumn()) {
          $error = 'One or more selected hours are no longer available. Please choose another time or duration.';
          $pdo->rollBack();
        } else {
          $price = booking_price_for_period($selectedTime, $durationHours);

          $insert = $pdo->prepare("INSERT INTO bookings (user_id, guest_name, guest_email, court_id, reservation_date, start_time, end_time, booking_price, status) VALUES (?, NULL, NULL, ?, ?, ?, ?, ?, 'pending_payment')");
          $insert->execute([$_SESSION['user_id'], $courtId, $selectedDate, $selectedTime . ':00', $endTime, $price]);

          $bookingId = (int)$pdo->lastInsertId();
          $payment = $pdo->prepare("INSERT INTO payments (booking_id, amount, method, status) VALUES (?, ?, ?, 'pending')");
          $payment->execute([$bookingId, $price, $selectedMethod]);

          $pdo->commit();
          flash('Booking saved (₱' . number_format($price, 2) . '). Payment is pending until verified.');
          header('Location: reservations.php');
          exit;
        }
      }
    } catch (Throwable $e) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      throw $e;
    }
  }
}

$courtName = 'Choose a court';
foreach ($courts as $court) {
  if ((int)$court['court_id'] === $courtId) {
    $courtName = $court['court_name'];
  }
}

$hours = range($openHour, $closeHour - 1);
$slotStates = [];
foreach ($hours as $hour) {
  $startTime = sprintf('%02d:00', $hour);
  $endTime = sprintf('%02d:00', $hour + 1);
  $isBusy = false;

  foreach ($reserved as $interval) {
    if ($interval['start_time'] < $endTime . ':00' && ($interval['end_time'] > $startTime . ':00' || $interval['end_time'] === '00:00:00')) {
      $isBusy = true;
    }
  }

  $slotStates[$hour] = [
    'busy' => $isBusy,
    'past' => $selectedDate === date('Y-m-d') && $hour <= (int)date('G'),
  ];
}

require 'includes/header.php';
?>

<div class="app-layout">
  <section class="app-main booking-main">
    <div class="booking-heading">
      <div>
        <span class="eyebrow">MAKE ROOM FOR A GOOD GAME</span>
        <h1>Book your <em>court.</em></h1>
        <p class="muted">Choose any future date and book consecutive hourly slots from 8:00 AM through midnight (₱250/hour).</p>
      </div>
    </div>

    <?php if ($error): ?>
      <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="court-booking-form" id="booking-form">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input id="booking-time-slot" type="hidden" name="time_slot" value="<?= e($selectedTime) ?>">
      <input id="booking-duration" type="hidden" name="duration_hours" value="<?= e($selectedDuration) ?>">

      <section class="schedule-card">
        <div class="booking-form-title">
          <span>01</span>
          <div>
            <h2>Court booking schedule</h2>
            <p>Select a court and date to see live availability.</p>
          </div>
        </div>

        <?php if (!$courts): ?>
          <div class="booking-unavailable">
            <strong>No courts are available right now.</strong>
            <span>Please check back later or contact the facility.</span>
          </div>
        <?php else: ?>
          <label class="booking-field">
            Choose a court
            <select id="booking-court" name="court_id" required>
              <?php foreach ($courts as $c): ?>
                <option value="<?= (int)$c['court_id'] ?>" <?= (int)$c['court_id'] === $courtId ? 'selected' : '' ?>>
                  <?= e($c['court_name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>

          <label class="booking-field">
            Choose a date
            <input id="booking-date" type="date" name="reservation_date" min="<?= e(date('Y-m-d')) ?>" value="<?= e($selectedDate) ?>" required>
          </label>

          <div class="booking-field">
            <span>Select one or more consecutive available hours</span>
            <div class="time-slot-grid">
              <?php
              $selectedStartHour = preg_match('/^(0[8-9]|1[0-9]|2[0-3]):00$/', $selectedTime) ? (int)substr($selectedTime, 0, 2) : null;
              $selectedEndHour = $selectedStartHour === null ? null : $selectedStartHour + max(1, (int)$selectedDuration);

              foreach ($hours as $hour):
                $startTime = sprintf('%02d:00', $hour);
                $isBusy = $slotStates[$hour]['busy'];
                $isPast = $slotStates[$hour]['past'];
                $isSelected = $selectedStartHour !== null && $hour >= $selectedStartHour && $hour < $selectedEndHour;
              ?>
                <button
                  type="button"
                  class="time-slot <?= $isBusy ? 'unavailable' : ($isPast ? 'passed' : 'available') ?> <?= $isSelected ? 'selected' : '' ?>"
                  data-time="<?= $startTime ?>"
                  data-price="<?= (int)$hourlyRate ?>"
                  <?= ($isBusy || $isPast) ? 'disabled' : '' ?>>
                  <span><?= e(date('g:i A', strtotime($startTime))) ?>–<?= e(date('g:i A', strtotime($startTime . ' +1 hour'))) ?></span>
                  <?php if ($isBusy): ?>
                    <small>Reserved</small>
                  <?php elseif ($isPast): ?>
                    <small>Passed</small>
                  <?php else: ?>
                    <small>₱250 / hr</small>
                  <?php endif; ?>
                </button>
              <?php endforeach; ?>
            </div>
            <span class="slot-legend">
              <i class="legend-available"></i> Available
              <i class="legend-selected"></i> Selected
              <i class="legend-unavailable"></i> Reserved / passed
            </span>
            <small>Click adjacent hours to add them to your booking. Click a selected end hour to shorten it.</small>
          </div>
        <?php endif; ?>
      </section>

      <section class="payment-section" id="payment-section" aria-labelledby="payment-title">
        <div class="booking-form-title">
          <span>02</span>
          <div>
            <h2 id="payment-title">Payment</h2>
            <p>Choose your payment method and review the booking before confirming.</p>
          </div>
        </div>

        <div class="payment-review">
          <div>
            <span>COURT</span>
            <strong id="summary-court"><?= e($courtName) ?></strong>
          </div>
          <div>
            <span>DATE</span>
            <strong id="summary-date"><?= $isDateValid ? e(date('D, M j, Y', strtotime($selectedDate))) : 'Choose a date' ?></strong>
          </div>
          <div>
            <span>TIME SLOT</span>
            <strong id="summary-time">Select an available slot</strong>
          </div>
          <div>
            <span>TOTAL</span>
            <strong id="summary-price">Select a slot</strong>
          </div>
        </div>

        <label class="booking-field">
          Payment method
          <select name="payment_method" id="payment-method" required>
            <option value="cash" <?= $selectedMethod === 'cash' ? 'selected' : '' ?>>Pay at venue</option>
            <option value="online" disabled>Online payment (coming soon)</option>
          </select>
        </label>

        <div class="payment-status">
          <span>PAYMENT STATUS</span>
          <strong id="payment-status">Pending selection</strong>
          <small>Online payment is not available yet. No payment is charged by this demo.</small>
        </div>

        <button type="submit" class="btn btn-lime booking-submit" id="confirm-payment" disabled>Confirm booking ↗</button>
      </section>
    </form>
  </section>
</div>

<?php require 'includes/app_nav.php';
require 'includes/footer.php'; ?>