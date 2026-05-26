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
$id = (int) ($_GET['id'] ?? 0);
$categoria = (int) ($_GET['categoria'] ?? 0);
$disponiveis = (string) ($_GET['disponiveis'] ?? '');
$busca = trim((string) ($_GET['busca'] ?? ($_GET['q'] ?? '')));

$where = [];
$params = [];

if ($id > 0) {
    $where[] = 'l.id_livro = :id';
    $params['id'] = $id;
}

if ($categoria > 0) {
    $where[] = 'l.id_categoria = :categoria';
    $params['categoria'] = $categoria;
}

if ($disponiveis === '1') {
    $where[] = 'l.quantidade_disponivel > 0';
}

if ($busca !== '') {
    $where[] = '(l.titulo LIKE :busca OR l.isbn = :isbn_busca)';
    $params['busca'] = '%' . $busca . '%';
    $params['isbn_busca'] = preg_replace('/\D+/', '', $busca);
}

$sql = "SELECT l.id_livro, l.titulo, l.isbn, l.editora, l.quantidade_disponivel, l.quantidade_total, c.nome AS categoria, COALESCE((SELECT GROUP_CONCAT(DISTINCT a.nome ORDER BY a.nome SEPARATOR ', ') FROM livro_autor la INNER JOIN autor a ON a.id_autor = la.id_autor WHERE la.id_livro = l.id_livro), 'Sem autores') AS autores, u.id_unidade, u.nome AS unidade, an.id_andar, an.numero_andar, an.nome_andar, e.id_estante, e.codigo_estante, CONCAT('https://covers.openlibrary.org/b/isbn/', COALESCE(l.isbn, ''), '-M.jpg') AS capa_url FROM livro l LEFT JOIN categoria c ON c.id_categoria = l.id_categoria LEFT JOIN livro_estante le ON le.id_livro = l.id_livro LEFT JOIN estante e ON e.id_estante = le.id_estante LEFT JOIN andar an ON an.id_andar = e.id_andar LEFT JOIN unidade u ON u.id_unidade = an.id_unidade";

if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' GROUP BY l.id_livro, l.titulo, l.isbn, l.editora, l.quantidade_disponivel, l.quantidade_total, c.nome, u.id_unidade, u.nome, an.id_andar, an.numero_andar, an.nome_andar, e.id_estante, e.codigo_estante ORDER BY l.titulo ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$mapRow = static function (array $linha): array {
    return [
        'id_livro' => (int) $linha['id_livro'],
        'titulo' => $linha['titulo'],
        'isbn' => $linha['isbn'],
        'editora' => $linha['editora'],
        'categoria' => $linha['categoria'],
        'autores' => $linha['autores'],
        'quantidade_disponivel' => (int) $linha['quantidade_disponivel'],
        'quantidade_total' => (int) $linha['quantidade_total'],
        'capa_url' => $linha['capa_url'],
        'localizacao' => [
            'id_unidade' => $linha['id_unidade'] !== null ? (int) $linha['id_unidade'] : null,
            'unidade' => $linha['unidade'],
            'id_andar' => $linha['id_andar'] !== null ? (int) $linha['id_andar'] : null,
            'andar' => $linha['nome_andar'] !== null ? ($linha['numero_andar'] . 'º - ' . $linha['nome_andar']) : null,
            'id_estante' => $linha['id_estante'] !== null ? (int) $linha['id_estante'] : null,
            'estante' => $linha['codigo_estante'],
        ],
    ];
};

if ($id > 0) {
    if (!$rows) {
        http_response_code(404);
        echo json_encode(['status' => 'erro', 'mensagem' => 'Livro não encontrado', 'data' => null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    echo json_encode(['status' => 'ok', 'data' => $mapRow($rows[0])], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

echo json_encode(['status' => 'ok', 'data' => array_map($mapRow, $rows)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);