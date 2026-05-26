<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
	http_response_code(405);
	echo json_encode(['erro' => true, 'mensagem' => 'Método não permitido'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

$cep = preg_replace('/\D+/', '', (string) ($_GET['cep'] ?? ''));

if (strlen($cep) !== 8) {
	http_response_code(400);
	echo json_encode(['erro' => true, 'mensagem' => 'CEP inválido'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

$conteudo = @file_get_contents("https://viacep.com.br/ws/{$cep}/json/");

if ($conteudo === false) {
	http_response_code(502);
	echo json_encode(['erro' => true, 'mensagem' => 'Falha ao consultar o ViaCEP'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

$dados = json_decode($conteudo, true);

if (!is_array($dados)) {
	http_response_code(502);
	echo json_encode(['erro' => true, 'mensagem' => 'Resposta inválida do ViaCEP'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

if (!empty($dados['erro'])) {
	http_response_code(404);
	echo json_encode(['erro' => true, 'mensagem' => 'CEP não encontrado'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

echo json_encode([
	'erro' => false,
	'logradouro' => $dados['logradouro'] ?? '',
	'bairro' => $dados['bairro'] ?? '',
	'localidade' => $dados['localidade'] ?? '',
	'uf' => $dados['uf'] ?? '',
	'cep' => $dados['cep'] ?? $cep,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['status' => 'erro', 'mensagem' => 'Método não permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode(['status' => 'ok', 'data' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);