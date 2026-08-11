<?php
/**
 * Global helper functions.
 */
require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ---------- Output / security helpers ---------- */

/** HTML-escape a value for safe output. */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Generate / fetch a CSRF token for forms. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Hidden CSRF input for forms. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Validate a submitted CSRF token; aborts on mismatch. */
function csrf_check(): void
{
    $token = $_POST['csrf'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', $token)) {
        http_response_code(419);
        die('Invalid or expired form token. Please go back and try again.');
    }
}

/* ---------- Settings ---------- */

function settings(): array
{
    static $s = null;
    if ($s === null) {
        $s = db()->query('SELECT * FROM settings LIMIT 1')->fetch() ?: [];
    }
    return $s;
}

/** Format a money value with the hotel currency symbol. */
function money($amount): string
{
    $s = settings();
    $sym = $s['currency_sym'] ?? '$';
    return $sym . number_format((float)$amount, 2);
}

/** Current tax rate (percent) as a float. */
function tax_rate(): float
{
    return (float)(settings()['tax_rate'] ?? 0);
}

/* ---------- Flash messages ---------- */

function flash(string $msg, string $type = 'success'): void
{
    $_SESSION['flash'][] = ['msg' => $msg, 'type' => $type];
}

function get_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- Misc ---------- */

/** Nights between two YYYY-MM-DD dates. */
function nights(string $checkIn, string $checkOut): int
{
    $a = new DateTime($checkIn);
    $b = new DateTime($checkOut);
    return max(1, (int)$a->diff($b)->days);
}

/** Generate a reservation code, e.g. RSV-2026-0009 */
function next_reservation_code(): string
{
    $year = date('Y');
    $row  = db()->query("SELECT COUNT(*) AS c FROM reservations")->fetch();
    $seq  = str_pad((string)(((int)$row['c']) + 1), 4, '0', STR_PAD_LEFT);
    return "RSV-{$year}-{$seq}";
}

/** Generate an invoice number, e.g. INV-2026-0004 */
function next_invoice_no(): string
{
    $year = date('Y');
    $row  = db()->query("SELECT COUNT(*) AS c FROM invoices")->fetch();
    $seq  = str_pad((string)(((int)$row['c']) + 1), 4, '0', STR_PAD_LEFT);
    return "INV-{$year}-{$seq}";
}

/** Humanise an enum/slug like 'room_service' -> 'Room Service'. */
function humanise($s): string
{
    return ucwords(str_replace('_', ' ', (string)$s));
}

/** Truncate a string to $len chars with an ellipsis. Works without mbstring. */
function truncate(?string $s, int $len): string
{
    $s = (string)$s;
    if (function_exists('mb_strlen')) {
        return mb_strlen($s) > $len ? mb_substr($s, 0, $len) . '…' : $s;
    }
    return strlen($s) > $len ? substr($s, 0, $len) . '…' : $s;
}

/** Colour class for a status badge. */
function status_class(string $status): string
{
    return [
        'available'    => 'ok',    'occupied'   => 'busy',  'out_of_service' => 'warn',
        'clean'        => 'ok',    'dirty'      => 'warn',  'inspected'      => 'info', 'in_progress' => 'info',
        'confirmed'    => 'info',  'checked_in' => 'ok',    'checked_out'    => 'muted',
        'cancelled'    => 'warn',  'no_show'    => 'warn',
        'paid'         => 'ok',    'partial'    => 'info',  'unpaid'         => 'warn',
    ][$status] ?? 'muted';
}
