<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
	http_response_code(405);
	echo json_encode(['status' => 'erro', 'mensagem' => 'Método não permitido'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

require_once __DIR__ . '/../config/db.php';

$pdo = getPDO();
$idEstante = (int) ($_GET['id_estante'] ?? 0);

if ($idEstante <= 0) {
	echo json_encode(['status' => 'ok', 'data' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

$sql = "SELECT
            l.id_livro,
            l.titulo,
            l.isbn,
            l.quantidade_disponivel,
            l.quantidade_total,
            COALESCE((SELECT GROUP_CONCAT(DISTINCT a.nome ORDER BY a.nome SEPARATOR ', ') FROM livro_autor la INNER JOIN autor a ON a.id_autor = la.id_autor WHERE la.id_livro = l.id_livro), 'Sem autores') AS autores
        FROM livro l
        INNER JOIN livro_estante le ON le.id_livro = l.id_livro
        WHERE le.id_estante = :id_estante
        ORDER BY l.titulo ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute(['id_estante' => $idEstante]);

$dados = [];

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
	$dados[] = [
		'id_livro' => (int) $linha['id_livro'],
		'titulo' => $linha['titulo'],
		'isbn' => $linha['isbn'],
		'autores' => $linha['autores'],
		'quantidade_disponivel' => (int) $linha['quantidade_disponivel'],
		'quantidade_total' => (int) $linha['quantidade_total'],
	];
}

echo json_encode(['status' => 'ok', 'data' => $dados], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);