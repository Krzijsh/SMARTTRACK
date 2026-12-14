<?php
$dbConfig = require __DIR__ . '/../database/connection_settings.php';
$host = $dbConfig['host'];
$dbname = $dbConfig['name'];
$dbuser = $dbConfig['user'];
$dbpass = $dbConfig['password'];
$dbPortValue = $dbConfig['port'];
$dbPort = $dbPortValue === false || $dbPortValue === '' ? 3306 : filter_var($dbPortValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
if ($dbPort === false) {
    error_log('SmartTrack database port must be an integer from 1 to 65535.');
    http_response_code(500);
    exit('Database connection failed. Check the database port environment setting.');
}
try {
    $pdo = new PDO("mysql:host=$host;port=$dbPort;dbname=$dbname;charset=utf8mb4", $dbuser, $dbpass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    error_log('SmartTrack scanner database connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Cannot connect to the SmartTrack database. Check the database settings and environment configuration.');
}
function h($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}
?>