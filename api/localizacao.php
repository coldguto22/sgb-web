<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['status' => 'erro', 'mensagem' => 'Método não permitido'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

require_once __DIR__ . '/../config/db.php';

$pdo = getPDO();
$termo = trim((string) ($_GET['q'] ?? ''));

if ($termo === '') {
    echo json_encode(['status' => 'ok', 'data' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$sql = "SELECT
            l.id_livro,
            l.titulo,
            l.isbn,
            l.quantidade_disponivel,
            l.quantidade_total,
            COALESCE((SELECT GROUP_CONCAT(DISTINCT a.nome ORDER BY a.nome SEPARATOR ', ') FROM livro_autor la INNER JOIN autor a ON a.id_autor = la.id_autor WHERE la.id_livro = l.id_livro), 'Sem autores') AS autores,
            u.id_unidade,
            u.nome AS unidade,
            an.id_andar,
            an.numero_andar,
            an.nome_andar,
            e.id_estante,
            e.codigo_estante
        FROM livro l
        LEFT JOIN livro_estante le ON le.id_livro = l.id_livro
        LEFT JOIN estante e ON e.id_estante = le.id_estante
        LEFT JOIN andar an ON an.id_andar = e.id_andar
        LEFT JOIN unidade u ON u.id_unidade = an.id_unidade
        WHERE l.titulo LIKE :termo OR l.isbn = :isbn
        GROUP BY l.id_livro, l.titulo, l.isbn, l.quantidade_disponivel, l.quantidade_total, u.id_unidade, u.nome, an.id_andar, an.numero_andar, an.nome_andar, e.id_estante, e.codigo_estante
        ORDER BY l.titulo ASC, u.nome ASC, an.numero_andar ASC, e.codigo_estante ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute([
    'termo' => '%' . $termo . '%',
    'isbn' => preg_replace('/\D+/', '', $termo),
]);

$dados = [];

foreach ($stmt->fetchAll() as $linha) {
    $dados[] = [
        'id_livro' => (int) $linha['id_livro'],
        'titulo' => $linha['titulo'],
        'isbn' => $linha['isbn'],
        'autores' => $linha['autores'],
        'quantidade_disponivel' => (int) $linha['quantidade_disponivel'],
        'quantidade_total' => (int) $linha['quantidade_total'],
        'id_unidade' => $linha['id_unidade'] !== null ? (int) $linha['id_unidade'] : null,
        'unidade' => $linha['unidade'],
        'id_andar' => $linha['id_andar'] !== null ? (int) $linha['id_andar'] : null,
        'andar' => $linha['nome_andar'] !== null ? ($linha['numero_andar'] . 'º - ' . $linha['nome_andar']) : '',
        'id_estante' => $linha['id_estante'] !== null ? (int) $linha['id_estante'] : null,
        'estante' => $linha['codigo_estante'],
    ];
}

echo json_encode(['status' => 'ok', 'data' => $dados], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);