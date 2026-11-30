<?php
/**
 * Hostel Complaint Management — core config & helpers
 * Edit the DB_* constants below to match your MySQL setup.
 */

declare(strict_types=1);

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('DB_NAME') ?: 'hostel_complaints');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('APP_NAME', 'HostelDesk');

date_default_timezone_set('Asia/Karachi');

ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
session_start();

const ROLES    = ['resident', 'staff', 'admin'];
const STATUSES = ['Pending', 'In Progress', 'Resolved'];
const PRIORITIES = ['Low', 'Medium', 'High'];

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = getenv('DB_DSN') ?: 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $ex) {
            http_response_code(500);
            exit('Database connection failed. Check config.php. (' . htmlspecialchars($ex->getMessage()) . ')');
        }
    }
    return $pdo;
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/* ---------- Auth ---------- */

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $st = db()->prepare('SELECT id, name, email, role, room_no, phone, is_active FROM users WHERE id = ?');
            $st->execute([$_SESSION['uid']]);
            $row = $st->fetch();
            if ($row && (int)$row['is_active'] === 1) {
                $user = $row;
            } else {
                unset($_SESSION['uid']);
            }
        }
    }
    return $user;
}

function require_login(array $roles = []): array
{
    $u = current_user();
    if (!$u) {
        flash('Please sign in to continue.', 'warning');
        redirect('login.php');
    }
    if ($roles && !in_array($u['role'], $roles, true)) {
        http_response_code(403);
        flash('You do not have permission to view that page.', 'error');
        redirect('index.php');
    }
    return $u;
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        exit('Invalid or expired form token. Go back and try again.');
    }
}

/* ---------- Flash messages ---------- */

function flash(string $msg, string $type = 'success'): void
{
    $_SESSION['flash'][] = ['msg' => $msg, 'type' => $type];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- UI helpers ---------- */

function status_badge(string $status): string
{
    $map = [
        'Pending'     => 'bg-amber-100 text-amber-800 ring-amber-600/20',
        'In Progress' => 'bg-sky-100 text-sky-800 ring-sky-600/20',
        'Resolved'    => 'bg-emerald-100 text-emerald-800 ring-emerald-600/20',
    ];
    $cls = $map[$status] ?? 'bg-slate-100 text-slate-700 ring-slate-500/20';
    return '<span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ' . $cls . '">' . e($status) . '</span>';
}

function priority_badge(string $p): string
{
    $map = [
        'High'   => 'text-rose-700 bg-rose-50',
        'Medium' => 'text-orange-700 bg-orange-50',
        'Low'    => 'text-slate-600 bg-slate-100',
    ];
    return '<span class="rounded px-2 py-0.5 text-xs font-medium ' . ($map[$p] ?? '') . '">' . e($p) . '</span>';
}

function category_icon(string $slug): string
{
    return [
        'water'       => '💧',
        'wifi'        => '📶',
        'electricity' => '⚡',
        'plumbing'    => '🔧',
        'cleaning'    => '🧹',
        'furniture'   => '🪑',
        'other'       => '📝',
    ][$slug] ?? '📝';
}

function fmt_date(?string $dt): string
{
    return $dt ? date('d M Y, h:i A', strtotime($dt)) : '—';
}

/** Whether a user may view a given complaint row. */
function can_view_complaint(array $u, array $c): bool
{
    return match ($u['role']) {
        'admin'    => true,
        'staff'    => $c['assigned_to'] === null || (int)$c['assigned_to'] === (int)$u['id'],
        'resident' => (int)$c['resident_id'] === (int)$u['id'],
        default    => false,
    };
}
