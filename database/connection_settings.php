<?php
$privateConfigPath = __DIR__ . '/db-config.php';
$privateConfig = [];
$requestHost = parse_url('http://' . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : ''), PHP_URL_HOST);
$isLocalRequest = in_array(strtolower((string) $requestHost), ['localhost', '127.0.0.1', '::1'], true);

if (!$isLocalRequest && is_file($privateConfigPath)) {
    $loadedConfig = require $privateConfigPath;
    if (!is_array($loadedConfig)) {
        error_log('SmartTrack database config must return an array.');
        http_response_code(500);
        exit('Database connection failed. Check the database configuration file.');
    }
    $privateConfig = $loadedConfig;
}

$getSetting = static function ($environmentName, $configName, $defaultValue) use ($privateConfig) {
    $environmentValue = getenv($environmentName);
    if ($environmentValue !== false) {
        return $environmentValue;
    }
    return array_key_exists($configName, $privateConfig) ? (string) $privateConfig[$configName] : $defaultValue;
};

return [
    'host' => $getSetting('SMARTTRACK_DB_HOST', 'host', 'localhost'),
    'name' => $getSetting('SMARTTRACK_DB_NAME', 'name', 'smarttrack_db'),
    'user' => $getSetting('SMARTTRACK_DB_USER', 'user', 'root'),
    'password' => $getSetting('SMARTTRACK_DB_PASSWORD', 'password', ''),
    'port' => $getSetting('SMARTTRACK_DB_PORT', 'port', '3306'),
];
