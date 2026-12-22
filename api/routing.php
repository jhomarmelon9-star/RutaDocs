<?php
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

date_default_timezone_set('Asia/Manila');
$method = $_SERVER['REQUEST_METHOD'];
$user = require_login();

// Stop with an error and undo any half-finished database changes.
function fail(string $msg, int $code): void {
    if (db()->inTransaction()) db()->rollBack();
    json_out(['error' => $msg], $code);
}

// '' -> null, '2026-11-02T09:00' -> '2026-11-02 09:00:00', anything else invalid -> false.
function parse_dt($v) {
    $v = trim((string)$v);
    if ($v === '') return null;
    $v = str_replace('T', ' ', $v);
    if (strlen($v) === 16) $v .= ':00';
    $d = DateTime::createFromFormat('Y-m-d H:i:s', $v);
    return ($d && $d->format('Y-m-d H:i:s') === $v) ? $v : false;
}

if ($method === 'GET') {
    // GET routing.php : every log (Records Officer only)
    if (!isset($_GET['document_id'])) {
        if ($user['role'] !== 'records_officer') json_out(['error' => 'You are not allowed to do this.'], 403);
        $rows = db()->query('SELECT r.id, r.document_id, d.tracking_number, r.from_office_id, r.to_office_id,
                f.office_name AS from_office, t.office_name AS to_office, r.forwarded_at, r.received_at
            FROM routing_logs r
            JOIN documents d ON d.id = r.document_id
            JOIN offices t ON t.id = r.to_office_id
            LEFT JOIN offices f ON f.id = r.from_office_id
            ORDER BY r.id DESC')->fetchAll();
        json_out(['logs' => $rows]);
    }

    // GET routing.php?document_id=1 : full history with days spent in each office
    $id = (int)$_GET['document_id'];
    $stmt = db()->prepare('SELECT current_office_id FROM documents WHERE id = ?');
    $stmt->execute([$id]);
    $doc = $stmt->fetch();
    if (!$doc) json_out(['error' => 'Document not found.'], 404);
    if ($user['role'] === 'office_staff' && (int)$doc['current_office_id'] !== (int)$user['office_id']) {
        json_out(['error' => 'This document is not assigned to your office.'], 403);
    }

    $stmt = db()->prepare('SELECT r.id, f.office_name AS from_office, t.office_name AS to_office,
            r.forwarded_at, r.received_at
        FROM routing_logs r
        JOIN offices t ON t.id = r.to_office_id
        LEFT JOIN offices f ON f.id = r.from_office_id
        WHERE r.document_id = ? ORDER BY r.id');
    $stmt->execute([$id]);
    $rows = $stmt->fetchAll();

    foreach ($rows as $i => &$row) {
        $row['days_in_office'] = null; // still in transit
        if ($row['received_at']) {
            $end = $rows[$i + 1]['forwarded_at'] ?? date('Y-m-d H:i:s');
            $row['days_in_office'] = round(max(0, strtotime($end) - strtotime($row['received_at'])) / 86400, 1);
        }
    }
    unset($row);
    json_out(['history' => $rows]);
}

$in = json_in();

// Validate the whole route under the document lock before committing a correction.
function finish_route(int $docId, array $result, int $status = 200): void {
    $stmt = db()->prepare('SELECT * FROM routing_logs WHERE document_id = ? ORDER BY id FOR UPDATE');
    $stmt->execute([$docId]);
    $last = null;
    foreach ($stmt as $row) {
        if (!$last) {
            if ($row['from_office_id'] !== null || $row['forwarded_at'] || !$row['received_at']) {
                fail('Keep the initial registration with a receipt time and no origin.', 409);
            }
        } elseif (!$last['received_at'] || $row['from_office_id'] != $last['to_office_id']
            || $row['from_office_id'] == $row['to_office_id']
            || $row['forwarded_at'] < $last['received_at']
            || ($row['received_at'] && $row['received_at'] < $row['forwarded_at'])) {
            fail('Check the office sequence and the order of forwarding and receipt times.', 409);
        }
        if (max($row['received_at'], $row['forwarded_at']) > date('Y-m-d H:i:s')) {
            fail('Routing times cannot be in the future.', 400);
        }
        $last = $row;
    }
    if (!$last) fail('The initial registration cannot be deleted.', 409);
    $stmt = db()->prepare('UPDATE documents SET current_office_id = ?, status = ? WHERE id = ?');
    $stmt->execute([$last['to_office_id'], $last['received_at'] ? 'received' : 'in_transit', $docId]);
    db()->commit();
    json_out($result, $status);
}

// Records Officer: create, update and delete routing logs.
if ($method === 'DELETE' || $method === 'PUT' || ($method === 'POST' && ($in['action'] ?? '') === 'create')) {
    if ($user['role'] !== 'records_officer') json_out(['error' => 'You are not allowed to do this.'], 403);
    $id = (int)($in['id'] ?? 0);

    $docId = (int)($in['document_id'] ?? 0);
    if ($method !== 'POST') {
        $stmt = db()->prepare('SELECT document_id FROM routing_logs WHERE id = ?');
        $stmt->execute([$id]);
        $original = (int)$stmt->fetchColumn();
        if (!$original) json_out(['error' => 'Routing log not found.'], 404);
        if ($method === 'PUT' && $original !== $docId) json_out(['error' => 'Cannot move logs between documents.'], 409);
        $docId = $original;
    }
    db()->beginTransaction();
    $stmt = db()->prepare('SELECT id FROM documents WHERE id = ? FOR UPDATE');
    $stmt->execute([$docId]);
    if (!$stmt->fetch()) fail('Document not found.', 404);
    try {
        if ($method === 'DELETE') {
            $stmt = db()->prepare('DELETE FROM routing_logs WHERE id = ?');
            $stmt->execute([$id]);
            if (!$stmt->rowCount()) json_out(['error' => 'Routing log not found.'], 404);
            finish_route($docId, ['ok' => true]);
        }

        $from = empty($in['from_office_id']) ? null : (int)$in['from_office_id'];
        $to = (int)($in['to_office_id'] ?? 0);
        $forwarded = parse_dt($in['forwarded_at'] ?? '');
        $received = parse_dt($in['received_at'] ?? '');
        if (!$docId || !$to) json_out(['error' => 'Document and destination office are required.'], 400);
        if ($forwarded === false || $received === false) json_out(['error' => 'Enter valid dates and times.'], 400);

        if ($method === 'POST') {
            $stmt = db()->prepare('INSERT INTO routing_logs (document_id, from_office_id, to_office_id, forwarded_at, received_at)
                VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$docId, $from, $to, $forwarded, $received]);
            finish_route($docId, ['id' => (int)db()->lastInsertId(getenv('VERCEL') ? 'routing_logs_id_seq' : null)], 201);
        }

        $stmt = db()->prepare('UPDATE routing_logs SET document_id = ?, from_office_id = ?, to_office_id = ?,
            forwarded_at = ?, received_at = ? WHERE id = ?');
        $stmt->execute([$docId, $from, $to, $forwarded, $received, $id]);
        if (!$stmt->rowCount()) fail('Routing log not found.', 404);
        finish_route($docId, ['ok' => true]);
    } catch (PDOException $e) {
        if (substr((string)$e->getCode(), 0, 2) !== '23') throw $e;
        fail('Choose a valid document and office.', 409);
    }
}

if ($method !== 'POST') json_out(['error' => 'Method not allowed.'], 405);

// Receive or forward: only for the office the document is currently assigned to.
$action = (string)($in['action'] ?? '');
$id = (int)($in['document_id'] ?? 0);
if ($action !== 'receive' && $action !== 'forward') json_out(['error' => 'Unknown action.'], 400);

db()->beginTransaction();
// Lock the row so two people cannot move the same document at once.
$stmt = db()->prepare('SELECT current_office_id, status FROM documents WHERE id = ? FOR UPDATE');
$stmt->execute([$id]);
$doc = $stmt->fetch();
if (!$doc) fail('Document not found.', 404);
if ((int)$doc['current_office_id'] !== (int)$user['office_id']) {
    fail('This document is not assigned to your office.', 403);
}
$now = date('Y-m-d H:i:s');

if ($action === 'receive') {
    if ($doc['status'] !== 'in_transit') fail('This document was already received.', 409);
    $stmt = db()->prepare('UPDATE routing_logs SET received_at = ? WHERE document_id = ? AND received_at IS NULL');
    $stmt->execute([$now, $id]);
    if ($stmt->rowCount() !== 1) fail('Check the pending routing log before receiving.', 409);
    $stmt = db()->prepare("UPDATE documents SET status = 'received' WHERE id = ?");
    $stmt->execute([$id]);
} else {
    if ($doc['status'] !== 'received') fail('Receive the document before forwarding it.', 409);
    $to = (int)($in['to_office_id'] ?? 0);
    $stmt = db()->prepare('SELECT id FROM offices WHERE id = ?');
    $stmt->execute([$to]);
    if (!$stmt->fetch() || $to === (int)$user['office_id']) fail('Choose a different office.', 400);
    $stmt = db()->prepare('INSERT INTO routing_logs (document_id, from_office_id, to_office_id, forwarded_at) VALUES (?, ?, ?, ?)');
    $stmt->execute([$id, $user['office_id'], $to, $now]);
    $stmt = db()->prepare("UPDATE documents SET current_office_id = ?, status = 'in_transit' WHERE id = ?");
    $stmt->execute([$to, $id]);
}

db()->commit();
json_out(['ok' => true]);
