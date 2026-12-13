<?php
// ============================================================
// auth.php – Autentikasi, session, CSRF, role guard
// ============================================================

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

// -------------------------------------------------------
// Session bootstrap
// -------------------------------------------------------
function session_bootstrap(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => isset($_SERVER['HTTPS']),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_name('MDLSESS');
        session_start();
    }
}

// -------------------------------------------------------
// Login
// -------------------------------------------------------
/**
 * Proses login. Mengembalikan true jika berhasil, false jika gagal.
 *
 * @param string $username
 * @param string $password
 * @return bool
 */
function login(string $username, string $password): bool
{
    $stmt = db()->prepare(
        'SELECT id, password_hash, role, los_id FROM users WHERE username = ? LIMIT 1'
    );
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return false;
    }

    // Regenerate session ID untuk mencegah session fixation
    session_regenerate_id(true);

    $_SESSION['user_id']  = $user['id'];
    $_SESSION['username'] = $username;
    $_SESSION['role']     = $user['role'];
    $_SESSION['los_id']   = $user['los_id'];
    $_SESSION['csrf']     = bin2hex(random_bytes(32));

    return true;
}

// -------------------------------------------------------
// Logout
// -------------------------------------------------------
function logout(): void
{
    session_bootstrap();
    $_SESSION = [];
    session_destroy();
}

// -------------------------------------------------------
// Guard: wajib login
// -------------------------------------------------------
/**
 * Hentikan eksekusi dan redirect ke login jika user belum login.
 */
function require_login(): void
{
    session_bootstrap();

    if (empty($_SESSION['user_id'])) {
        redirect(BASE_URL . '/login.php');
    }
}

// -------------------------------------------------------
// Guard: wajib admin
// -------------------------------------------------------
/**
 * Hentikan eksekusi jika user bukan admin.
 */
function require_admin(): void
{
    require_login();

    if ($_SESSION['role'] !== 'admin') {
        http_response_code(403);
        include __DIR__ . '/../public/errors/403.php';
        exit;
    }
}

// -------------------------------------------------------
// Guard los: pedagang hanya boleh akses los miliknya
// -------------------------------------------------------
/**
 * Validasi bahwa user berhak mengakses los_id tertentu.
 * Admin boleh akses semua. Pedagang hanya boleh akses los-nya.
 *
 * @param int $los_id
 * @return bool
 */
function can_access_los(int $los_id): bool
{
    if ($_SESSION['role'] === 'admin') {
        return true;
    }
    return (int) $_SESSION['los_id'] === $los_id;
}

/**
 * Hentikan eksekusi jika user tidak berhak mengakses los_id.
 *
 * @param int $los_id
 */
function require_los_access(int $los_id): void
{
    if (!can_access_los($los_id)) {
        json_out(['ok' => false, 'error' => 'Akses ditolak'], 403);
    }
}

// -------------------------------------------------------
// CSRF
// -------------------------------------------------------
/**
 * Buat atau ambil CSRF token dari session.
 *
 * @return string
 */
function csrf_token(): string
{
    session_bootstrap();

    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/**
 * Verifikasi CSRF token dari POST request.
 * Menghentikan eksekusi jika token tidak cocok.
 */
function csrf_verify(): void
{
    $token = $_POST['csrf_token']
        ?? $_SERVER['HTTP_X_CSRF_TOKEN']
        ?? '';

    if (!hash_equals((string) csrf_token(), (string) $token)) {
        json_out(['ok' => false, 'error' => 'CSRF token tidak valid'], 403);
    }
}

/**
 * Kembalikan hidden input HTML untuk CSRF.
 *
 * @return string
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

// -------------------------------------------------------
// Informasi user saat ini
// -------------------------------------------------------
function current_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

function current_role(): string
{
    return (string) ($_SESSION['role'] ?? '');
}

function is_admin(): bool
{
    return current_role() === 'admin';
}
