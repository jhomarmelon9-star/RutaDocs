<?php
// Session helpers. Require db.php first, then this file.

// Function instances do not share PHP session files.
if (getenv('VERCEL')) {
    $_SESSION = [];
    $token = $_COOKIE['__Host-rutadocs'] ?? '';
    if (is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token)) {
        $stmt = db()->prepare('SELECT u.id, u.username, u.full_name, u.role, u.office_id
            FROM app_sessions s JOIN users u ON u.id = s.user_id
            WHERE s.token_hash = ? AND s.expires_at > ?');
        $stmt->execute([hash('sha256', $token), time()]);
        $_SESSION['user'] = $stmt->fetch() ?: null;
    }
} else {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function update_login(?array $user): void {
    if (!getenv('VERCEL')) {
        if ($user) {
            session_regenerate_id(true);
            $_SESSION['user'] = $user;
        } else {
            $_SESSION = [];
            session_destroy();
        }
        return;
    }
    $old = $_COOKIE['__Host-rutadocs'] ?? '';
    $stmt = db()->prepare('DELETE FROM app_sessions WHERE token_hash = ? OR expires_at <= ?');
    $stmt->execute([hash('sha256', is_string($old) ? $old : ''), time()]);
    $token = '';
    $expiry = 1;
    if ($user) {
        $token = bin2hex(random_bytes(32));
        $expiry = time() + 28800;
        $stmt = db()->prepare('INSERT INTO app_sessions (token_hash, user_id, expires_at) VALUES (?, ?, ?)');
        $stmt->execute([hash('sha256', $token), $user['id'], $expiry]);
    }
    setcookie('__Host-rutadocs', $token, ['path' => '/', 'expires' => $expiry,
        'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
}

// Returns the logged-in user, or stops with 401/403.
function require_login(?string $role = null): array {
    $user = $_SESSION['user'] ?? null;
    if (!$user) json_out(['error' => 'Please log in.'], 401);
    if (!in_array($user['role'] ?? null, ['records_officer', 'office_staff'], true) || empty($user['office_id'])) {
        json_out(['error' => 'A valid role and office are required.'], 403);
    }
    if ($role && $user['role'] !== $role) json_out(['error' => 'You are not allowed to do this.'], 403);
    return $user;
}
