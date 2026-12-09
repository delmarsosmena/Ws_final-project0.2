<?php

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function admin_logged_in(): bool
{
    return !empty($_SESSION['admin_id']);
}

function require_login(): void
{
    if (!logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function app_access(): bool
{
    return (logged_in() && ($_SESSION['role'] ?? '') !== 'admin') || !empty($_SESSION['guest_mode']);
}

function require_app_access(): void
{
    if (!app_access()) {
        header('Location: landing.php');
        exit;
    }
}

function app_name(): string
{
    return $_SESSION['full_name'] ?? 'Guest player';
}

function booking_price_for_period($startTime, $durationHours): float
{
    return max(1, (int)$durationHours) * 250.00;
}

function reservation_owner_sql(): string
{
    return logged_in() ? 'r.user_id=?' : 'r.user_id IS NULL AND r.guest_email=?';
}

function reservation_owner_value()
{
    return logged_in() ? $_SESSION['user_id'] : ($_SESSION['guest_email'] ?? '');
}

function require_admin(): void
{
    if (!admin_logged_in()) {
        header('Location: admin_login.php');
        exit;
    }

    $pdo = $GLOBALS['pdo'];
    $stmt = $pdo->prepare("SELECT user_id, full_name, email FROM users WHERE user_id = ? AND role = 'admin' AND email LIKE '%@admin.com'");
    $stmt->execute([$_SESSION['admin_id']]);
    $admin = $stmt->fetch();

    if (!$admin) {
        unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_email']);
        http_response_code(403);
        exit('Administrator access is no longer authorized.');
    }

    $_SESSION['admin_name'] = $admin['full_name'];
    $_SESSION['admin_email'] = $admin['email'];
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function verify_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Your session token expired. Please refresh and try again.']);
            exit;
        }
        exit('Invalid form token. Please go back and try again.');
    }
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = [$message, $type];
}

function take_flash(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

/* ==========================================================================
   REUSABLE STRICT INPUT VALIDATION HELPERS
   ========================================================================== */

function validate_email(string $email): ?string
{
    if ($email === '') {
        return 'Email address is required.';
    }
    if (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Please enter a valid email address.';
    }
    return null;
}

function validate_person_name(string $name, string $label = 'Full name'): ?string
{
    $len = mb_strlen($name);
    if ($len < 2 || $len > 100) {
        return "{$label} must be between 2 and 100 characters.";
    }
    if (!preg_match("/^[\p{L}\s.'-]+$/u", $name)) {
        return "{$label} may only contain letters, spaces, hyphens, apostrophes, and periods.";
    }
    return null;
}

function validate_password(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (strlen($password) > 128) {
        return 'Password must not exceed 128 characters.';
    }
    return null;
}

function validate_booking_date(string $date, bool $allowPast = false): ?string
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$parsed || $parsed->format('Y-m-d') !== $date) {
        return 'Please select a valid date.';
    }
    if (!$allowPast) {
        $today = new DateTimeImmutable('today');
        if ($parsed < $today) {
            return 'Booking date cannot be in the past.';
        }
    }
    return null;
}

function validate_time_slot(string $timeSlot, int $durationHours, int $openHour = 6, int $closeHour = 22): ?string
{
    if (!preg_match('/^(?:[01]\d|2[0-3]):00$/', $timeSlot)) {
        return 'Please choose a valid hourly time slot.';
    }
    $startHour = (int)substr($timeSlot, 0, 2);
    if ($durationHours < 1 || $durationHours > ($closeHour - $openHour)) {
        return 'Please select a valid booking duration.';
    }
    if ($startHour < $openHour || ($startHour + $durationHours) > $closeHour) {
        return sprintf('Bookings must fall within operating hours (%02d:00–%02d:00).', $openHour, $closeHour);
    }
    return null;
}
