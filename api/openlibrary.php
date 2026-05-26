<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['erro' => 'Método não permitido'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$isbn = preg_replace('/[^0-9Xx]/', '', (string) ($_GET['isbn'] ?? ''));

if ($isbn === '') {
    echo json_encode(['erro' => 'Livro não encontrado'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$url = 'https://openlibrary.org/api/books?bibkeys=ISBN:' . rawurlencode($isbn) . '&format=json&jscmd=data';
$conteudo = @file_get_contents($url);

if ($conteudo === false) {
    echo json_encode(['erro' => 'Livro não encontrado'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$dados = json_decode($conteudo, true);
$chave = 'ISBN:' . $isbn;

if (!is_array($dados) || empty($dados[$chave])) {
    echo json_encode(['erro' => 'Livro não encontrado'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$livro = $dados[$chave];
$autores = [];

foreach (($livro['authors'] ?? []) as $autor) {
    if (!empty($autor['name'])) {
        $autores[] = $autor['name'];
    }
}

echo json_encode([
    'titulo' => $livro['title'] ?? '',
    'autores' => $autores,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);