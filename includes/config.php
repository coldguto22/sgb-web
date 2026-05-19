<?php
// Configuração do banco de dados MySQL
define('DB_HOST', 'localhost');
define('DB_NAME', 'biblioteca_sgb_v2');
define('DB_USER', 'root');      // ajuste conforme seu ambiente
define('DB_PASS', '');          // ajuste

// URL base do sistema (para links)
define('BASE_URL', 'http://localhost/sgb-web');

// Configuração da API (Node.js)
define('API_BASE_URL', 'http://localhost:3000'); // ajuste conforme necessário

// Iniciar sessão
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Conexão PDO
try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8", DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Erro de conexão: " . $e->getMessage());
}
?>