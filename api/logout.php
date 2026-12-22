<?php
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'POST method required.'], 405);

update_login(null);
json_out(['ok' => true]);
