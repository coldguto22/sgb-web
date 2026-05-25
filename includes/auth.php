<?php

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!headers_sent()) {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
}

$usuarioLogado = !empty($_SESSION['usuario_id']);
$mfaValidado = !empty($_SESSION['mfa_validado']);

if (!$usuarioLogado) {
    header('Location: /auth/login.php');
    exit;
}

if (!$mfaValidado) {
    if (!empty($_SESSION['mfa_pendente'])) {
        header('Location: /auth/mfa_verify.php');
    } else {
        header('Location: /auth/login.php');
    }

    exit;
}