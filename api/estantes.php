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
$idUnidade = (int) ($_GET['id_unidade'] ?? 0);

if ($idUnidade <= 0) {
	echo json_encode(['status' => 'ok', 'data' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

$sql = "SELECT
            an.id_andar,
            an.id_unidade,
            an.numero_andar,
            an.nome_andar,
            an.descricao,
            e.id_estante,
            e.codigo_estante,
            e.descricao AS descricao_estante,
            e.coordenada_x,
            e.coordenada_y,
            e.largura,
            e.altura,
            e.tipo
        FROM andar an
        LEFT JOIN estante e ON e.id_andar = an.id_andar
        WHERE an.id_unidade = :id_unidade
        ORDER BY an.numero_andar ASC, e.codigo_estante ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute(['id_unidade' => $idUnidade]);

$agrupado = [];

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
	$idAndar = (int) $linha['id_andar'];
	if (!isset($agrupado[$idAndar])) {
		$agrupado[$idAndar] = [
			'andar' => [
				'id_andar' => $idAndar,
				'id_unidade' => (int) $linha['id_unidade'],
				'numero_andar' => (int) $linha['numero_andar'],
				'nome_andar' => $linha['nome_andar'],
				'descricao' => $linha['descricao'],
			],
			'estantes' => [],
		];
	}

	if ($linha['id_estante'] !== null) {
		$agrupado[$idAndar]['estantes'][] = [
			'id_estante' => (int) $linha['id_estante'],
			'id_andar' => $idAndar,
			'codigo_estante' => $linha['codigo_estante'],
			'descricao' => $linha['descricao_estante'],
			'coordenada_x' => $linha['coordenada_x'] !== null ? (int) $linha['coordenada_x'] : 0,
			'coordenada_y' => $linha['coordenada_y'] !== null ? (int) $linha['coordenada_y'] : 0,
			'largura' => $linha['largura'] !== null ? (int) $linha['largura'] : 80,
			'altura' => $linha['altura'] !== null ? (int) $linha['altura'] : 40,
			'tipo' => $linha['tipo'],
		];
	}
}

echo json_encode(['status' => 'ok', 'data' => array_values($agrupado)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);