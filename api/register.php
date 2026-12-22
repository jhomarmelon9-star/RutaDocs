<?php
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'POST required.'], 405);
require_login('records_officer');
$in = json_in();
$name = trim($in['full_name'] ?? '');
$username = trim($in['username'] ?? '');
$password = $in['password'] ?? '';
$office = (int)($in['office_id'] ?? 0);
if (!$name || !$username || !$office || strlen($password) < 8 || strlen($password) > 72) {
    json_out(['error' => 'Complete all fields and use an 8 to 72 byte password.'], 400);
}
try {
    $stmt = db()->prepare("INSERT INTO users (full_name, username, password_hash, office_id, role)
        VALUES (?, ?, ?, ?, 'office_staff')");
    $stmt->execute([$name, $username, password_hash($password, PASSWORD_DEFAULT), $office]);
    json_out(['success' => true, 'user_id' => (int)db()->lastInsertId(getenv('VERCEL') ? 'users_id_seq' : null)], 201);
} catch (PDOException $e) {
    if (substr((string)$e->getCode(), 0, 2) !== '23') throw $e;
    json_out(['error' => 'Username already exists or office is invalid.'], 409);
}
