<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['status' => 'erro', 'mensagem' => 'Método não permitido'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$idUsuario = (int) ($_GET['id'] ?? 0);

if ($idUsuario <= 0) {
    echo json_encode(['status' => 'ok', 'data' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$pdo = getPDO();
$stmt = $pdo->prepare("SELECT l.titulo AS livro, e.data_emprestimo, e.data_devolucao_efetiva, e.status, e.valor_multa FROM emprestimo e INNER JOIN livro l ON l.id_livro = e.id_livro WHERE e.id_usuario = :id ORDER BY e.data_emprestimo DESC");
$stmt->execute(['id' => $idUsuario]);

$dados = [];
foreach ($stmt->fetchAll() as $linha) {
    $dados[] = [
        'livro' => $linha['livro'],
        'data_emprestimo' => formatarData($linha['data_emprestimo']),
        'data_devolucao_efetiva' => formatarData($linha['data_devolucao_efetiva']),
        'status' => $linha['status'],
        'valor_multa' => formatarMoeda($linha['valor_multa']),
    ];
}

echo json_encode(['status' => 'ok', 'data' => $dados], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);