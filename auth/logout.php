<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/../includes/functions.php';

if (!empty($_SESSION['usuario_id'])) {
    try {
        $pdo = getPDO();
        registrarLog($pdo, 'LOGOUT', 'usuario', (int) $_SESSION['usuario_id'], null, ['logout' => true]);
    } catch (Throwable $e) {
        // Ignora falha de log no logout para não bloquear a saída.
    }
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}

session_destroy();

header('Location: /auth/login.php');
exit;