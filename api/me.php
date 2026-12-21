<?php
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

json_out(['user' => require_login()]);