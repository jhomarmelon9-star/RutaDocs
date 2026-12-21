
<?php

header("Content-Type: application/json");

require __DIR__ . '/db.php';
db()->query('SELECT 1');

echo json_encode([
    "success" => true,
    "message" => "RutaDocs database connected successfully!"
]);

?>

