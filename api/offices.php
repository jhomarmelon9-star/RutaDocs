<?php
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

$method = $_SERVER['REQUEST_METHOD'];
$user = require_login($method === 'GET' ? null : 'records_officer');

if ($method === 'GET') {
    // Staff need only the destination list for forwarding.
    $fields = $user['role'] === 'records_officer' ? 'id, office_name, location, contact_number' : 'id, office_name';
    $rows = db()->query("SELECT $fields FROM offices ORDER BY office_name")->fetchAll();
    json_out(['offices' => $rows]);
}

$in = json_in();
$id = (int)($in['id'] ?? 0);

try {
    if ($method === 'DELETE') {
        $stmt = db()->prepare('DELETE FROM offices WHERE id = ?');
        $stmt->execute([$id]);
        if (!$stmt->rowCount()) json_out(['error' => 'Office not found.'], 404);
        json_out(['ok' => true]);
    }

    if ($method !== 'POST' && $method !== 'PUT') json_out(['error' => 'Method not allowed.'], 405);

    $name = trim((string)($in['office_name'] ?? ''));
    $location = trim((string)($in['location'] ?? ''));
    $contact = trim((string)($in['contact_number'] ?? ''));
    if ($name === '' || $location === '' || $contact === '') {
        json_out(['error' => 'Office name, location and contact number are required.'], 400);
    }

    if ($method === 'POST') {
        $stmt = db()->prepare('INSERT INTO offices (office_name, location, contact_number) VALUES (?, ?, ?)');
        $stmt->execute([$name, $location, $contact]);
        json_out(['id' => (int)db()->lastInsertId(getenv('VERCEL') ? 'offices_id_seq' : null)], 201);
    }

    $stmt = db()->prepare('UPDATE offices SET office_name = ?, location = ?, contact_number = ? WHERE id = ?');
    $stmt->execute([$name, $location, $contact, $id]);
    if (!$stmt->rowCount()) json_out(['error' => 'Office not found.'], 404);
    json_out(['ok' => true]);
} catch (PDOException $e) {
    if (substr((string)$e->getCode(), 0, 2) !== '23') throw $e;
    $msg = $method === 'DELETE' ? 'This office is in use and cannot be deleted.' : 'That office name already exists.';
    json_out(['error' => $msg], 409);
}
