<?php
// Session helpers. Require db.php first, then this file.

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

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
