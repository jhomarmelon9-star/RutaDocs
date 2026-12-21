<?php
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'POST method required.'], 405);

$in = json_in();
$username = trim((string)($in['username'] ?? ''));
$password = (string)($in['password'] ?? '');
if ($username === '' || $password === '') json_out(['error' => 'Username and password are required.'], 400);

$stmt = db()->prepare('SELECT id, username, password_hash, full_name, role, office_id FROM users WHERE username = ?');
$stmt->execute([$username]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password_hash'])) {
    json_out(['error' => 'Invalid username or password.'], 401);
}

unset($user['password_hash']);
session_regenerate_id(true);
$_SESSION['user'] = $user;
json_out(['user' => $user]);