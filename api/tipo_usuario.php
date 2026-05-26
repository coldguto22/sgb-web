<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

$pdo = getPDO();
$idUsuario = (int) ($_GET['id'] ?? 0);

if ($idUsuario <= 0) {
	http_response_code(400);
	echo json_encode(['erro' => 'ID inválido'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

$stmt = $pdo->prepare('SELECT tipo_usuario FROM usuario WHERE id_usuario = :id LIMIT 1');
$stmt->execute(['id' => $idUsuario]);
$usuario = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$usuario) {
	http_response_code(404);
	echo json_encode(['erro' => 'Usuário não encontrado'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

$tipoUsuario = (string) $usuario['tipo_usuario'];
$prazoDias = $tipoUsuario === 'Professor' ? 14 : 7;

echo json_encode([
	'tipo_usuario' => $tipoUsuario,
	'prazo_dias' => $prazoDias,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);