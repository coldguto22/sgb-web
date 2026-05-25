<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['status' => 'erro', 'mensagem' => 'Método não permitido'], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode(['status' => 'ok', 'data' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);