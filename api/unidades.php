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
$idUnidade = (int) ($_GET['id'] ?? 0);

if ($idUnidade > 0) {
    $stmt = $pdo->prepare("SELECT id_unidade, nome, endereco, cidade, uf, cep, latitude, longitude, telefone, horario_funcionamento, status FROM unidade WHERE id_unidade = :id AND status = 'Ativa' LIMIT 1");
    $stmt->execute(['id' => $idUnidade]);
    $unidade = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$unidade) {
        http_response_code(404);
        echo json_encode(['status' => 'erro', 'mensagem' => 'Unidade não encontrada', 'data' => null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $stmtEstrutura = $pdo->prepare("SELECT an.id_andar, an.id_unidade, an.numero_andar, an.nome_andar, an.descricao, e.id_estante, e.codigo_estante, e.descricao AS descricao_estante, e.coordenada_x, e.coordenada_y, e.largura, e.altura, e.tipo FROM andar an LEFT JOIN estante e ON e.id_andar = an.id_andar WHERE an.id_unidade = :id ORDER BY an.numero_andar ASC, e.codigo_estante ASC");
    $stmtEstrutura->execute(['id' => $idUnidade]);

    $agrupado = [];
    foreach ($stmtEstrutura->fetchAll(PDO::FETCH_ASSOC) as $linha) {
        $idAndar = (int) $linha['id_andar'];
        if (!isset($agrupado[$idAndar])) {
            $agrupado[$idAndar] = [
                'id_andar' => $idAndar,
                'id_unidade' => (int) $linha['id_unidade'],
                'numero_andar' => (int) $linha['numero_andar'],
                'nome_andar' => $linha['nome_andar'],
                'descricao' => $linha['descricao'],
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

    echo json_encode(['status' => 'ok', 'data' => [
        'unidade' => [
            'id_unidade' => (int) $unidade['id_unidade'],
            'nome' => $unidade['nome'],
            'endereco' => $unidade['endereco'],
            'cidade' => $unidade['cidade'],
            'uf' => $unidade['uf'],
            'cep' => $unidade['cep'],
            'latitude' => $unidade['latitude'] !== null ? (float) $unidade['latitude'] : null,
            'longitude' => $unidade['longitude'] !== null ? (float) $unidade['longitude'] : null,
            'telefone' => $unidade['telefone'],
            'horario_funcionamento' => $unidade['horario_funcionamento'],
        ],
        'andares' => array_values($agrupado),
    ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$stmt = $pdo->query("SELECT id_unidade, nome, endereco, cidade, uf, cep, latitude, longitude, telefone, horario_funcionamento FROM unidade WHERE status = 'Ativa' ORDER BY nome ASC");
$dados = [];

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
    $dados[] = [
        'id_unidade' => (int) $linha['id_unidade'],
        'nome' => $linha['nome'],
        'endereco' => $linha['endereco'],
        'cidade' => $linha['cidade'],
        'uf' => $linha['uf'],
        'cep' => $linha['cep'],
        'latitude' => $linha['latitude'] !== null ? (float) $linha['latitude'] : null,
        'longitude' => $linha['longitude'] !== null ? (float) $linha['longitude'] : null,
        'telefone' => $linha['telefone'],
        'horario_funcionamento' => $linha['horario_funcionamento'],
    ];
}

echo json_encode(['status' => 'ok', 'data' => $dados], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);