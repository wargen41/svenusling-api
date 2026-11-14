<?php
// Database configuration
$projectRoot = __DIR__;
define('DB_PATH', $projectRoot . '/movies.db');

// Site configuration
define('API', array(
    'PUBLIC_SITE_NAME' => 'Site Name',
    'PUBLIC_SITE_URL' => 'http://localhost:8000',
    'ADMIN_SITE_NAME' => 'Admin Site Name',
    'ADMIN_BASE_URL' => 'http://localhost:8000',
    'SUPER_USER_ID' => '1',
    'EXTERNAL_CSS' => ['/css/main.css', '/css/admin.css'],
));

$jwtSecretFile = $projectRoot . '/private/jwt_secret';

if (!is_file($jwtSecretFile) || !is_readable($jwtSecretFile)) {
    throw new RuntimeException('JWT secret file is missing or unreadable.');
}

$jwtSecret = file_get_contents($jwtSecretFile);
if ($jwtSecret === false) {
    throw new RuntimeException('Could not read JWT secret file.');
}

$jwtSecret = rtrim($jwtSecret, "\r\n");
if (strlen($jwtSecret) < 32) {
    throw new RuntimeException('JWT secret must be at least 32 bytes.');
}

define('JWT_SECRET', $jwtSecret);
define('JWT_ALGORITHM', 'HS256');
define('JWT_EXPIRATION', 18000); // 5 hours

// API configuration
define('API_VERSION', '1.0.0');
define('ENVIRONMENT', getenv('ENVIRONMENT') ?: 'development');

// CORS allowed origins
define('ALLOWED_ORIGINS', [
    'http://localhost:3000',
    'http://localhost:8000',
    'https://yourdomain.com'
]);

return [
    'db_path' => DB_PATH,
    'jwt_secret' => JWT_SECRET,
    'jwt_algorithm' => JWT_ALGORITHM,
    'jwt_expiration' => JWT_EXPIRATION,
];
