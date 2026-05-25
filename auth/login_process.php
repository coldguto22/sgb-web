<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /auth/login.php');
    exit;
}

$email = sanitize($_POST['email'] ?? '');
$senha = (string) ($_POST['senha'] ?? '');

if ($email === '' || $senha === '') {
    $_SESSION['erro'] = 'Informe email e senha.';
    header('Location: /auth/login.php');
    exit;
}

$pdo = getPDO();
$stmt = $pdo->prepare('SELECT * FROM usuario WHERE email = :email LIMIT 1');
$stmt->execute(['email' => $email]);
$usuario = $stmt->fetch();

if (!$usuario) {
    registrarLog($pdo, 'LOGIN_FALHA', 'usuario', null, null, ['email' => $email, 'motivo' => 'usuario_nao_encontrado']);
    $_SESSION['erro'] = 'Credenciais inválidas.';
    header('Location: /auth/login.php');
    exit;
}

if (($usuario['status'] ?? '') === 'Bloqueado') {
    registrarLog($pdo, 'LOGIN_FALHA', 'usuario', (int) $usuario['id_usuario'], null, ['motivo' => 'conta_bloqueada']);
    $_SESSION['erro'] = 'Conta bloqueada.';
    header('Location: /auth/login.php');
    exit;
}

if (!password_verify($senha, (string) $usuario['senha'])) {
    registrarLog($pdo, 'LOGIN_FALHA', 'usuario', (int) $usuario['id_usuario'], null, ['motivo' => 'senha_invalida']);
    $_SESSION['erro'] = 'Credenciais inválidas.';
    header('Location: /auth/login.php');
    exit;
}

session_regenerate_id(true);

if (!empty($usuario['mfa_ativado'])) {
    $_SESSION['mfa_pendente'] = true;
    $_SESSION['pre_auth_usuario_id'] = (int) $usuario['id_usuario'];
    header('Location: /auth/mfa_verify.php');
    exit;
}

$_SESSION['usuario_id'] = (int) $usuario['id_usuario'];
$_SESSION['nome'] = (string) $usuario['nome'];
$_SESSION['email'] = (string) $usuario['email'];
$_SESSION['tipo_usuario'] = (string) $usuario['tipo_usuario'];
$_SESSION['mfa_validado'] = true;

registrarLog($pdo, 'LOGIN_SUCESSO', 'usuario', (int) $usuario['id_usuario'], null, ['email' => $email]);

header('Location: /public/index.php');
exit;