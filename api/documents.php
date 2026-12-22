<?php
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

date_default_timezone_set('Asia/Manila');
$method = $_SERVER['REQUEST_METHOD'];
$user = require_login($method === 'GET' ? null : 'records_officer');

if ($method === 'GET') {
    $sql = 'SELECT d.id, d.tracking_number, d.title, d.sender, d.received_date,
                   d.current_office_id, d.status, o.office_name
            FROM documents d JOIN offices o ON o.id = d.current_office_id';
    $params = [];
    if ($user['role'] === 'office_staff') {
        $sql .= ' WHERE d.current_office_id = ?';
        $params[] = $user['office_id'];
    }
    $stmt = db()->prepare($sql . ' ORDER BY d.id DESC');
    $stmt->execute($params);
    json_out(['documents' => $stmt->fetchAll()]);
}

$in = json_in();
$id = (int)($in['id'] ?? 0);

if ($method === 'DELETE') {
    // Only documents that were never forwarded can be deleted, so history is kept.
    $stmt = db()->prepare('DELETE FROM documents WHERE id = ? AND NOT EXISTS
        (SELECT 1 FROM routing_logs WHERE document_id = ? AND from_office_id IS NOT NULL)');
    $stmt->execute([$id, $id]);
    if (!$stmt->rowCount()) json_out(['error' => 'Document not found or already routed.'], 409);
    json_out(['ok' => true]);
}

if ($method !== 'POST' && $method !== 'PUT') json_out(['error' => 'Method not allowed.'], 405);

$title = trim((string)($in['title'] ?? ''));
$sender = trim((string)($in['sender'] ?? ''));
$date = (string)($in['received_date'] ?? '');
$parsed = DateTime::createFromFormat('Y-m-d', $date);
if ($title === '' || $sender === '' || !$parsed || $parsed->format('Y-m-d') !== $date) {
    json_out(['error' => 'Title, sender and a valid received date are required.'], 400);
}

if ($method === 'PUT') {
    $stmt = db()->prepare('UPDATE documents SET title = ?, sender = ?, received_date = ? WHERE id = ?');
    $stmt->execute([$title, $sender, $date, $id]);
    if (!$stmt->rowCount()) json_out(['error' => 'Document not found.'], 404);
    json_out(['ok' => true]);
}

// Register: the document starts at the Records Officer's office.
$tracking = 'RD-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
db()->beginTransaction();
$stmt = db()->prepare("INSERT INTO documents (tracking_number, title, sender, received_date, current_office_id, status)
    VALUES (?, ?, ?, ?, ?, 'received')");
$stmt->execute([$tracking, $title, $sender, $date, $user['office_id']]);
$newId = (int)db()->lastInsertId(getenv('VERCEL') ? 'documents_id_seq' : null);
$stmt = db()->prepare('INSERT INTO routing_logs (document_id, to_office_id, received_at) VALUES (?, ?, ?)');
$stmt->execute([$newId, $user['office_id'], date('Y-m-d H:i:s')]);
db()->commit();
json_out(['id' => $newId, 'tracking_number' => $tracking], 201);
