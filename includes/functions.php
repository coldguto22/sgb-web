<?php

declare(strict_types=1);

if (is_file(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

require_once __DIR__ . '/../config/db.php';

function registrarLog(PDO $pdo, string $operacao, ?string $tabela, ?int $registroId, $dadosAnteriores, $dadosNovos): bool
{
    $sql = 'INSERT INTO log_operacao (
                id_usuario, operacao, tabela_afetada, registro_id,
                dados_anteriores, dados_novos, ip_usuario, user_agent
            ) VALUES (
                :id_usuario, :operacao, :tabela_afetada, :registro_id,
                :dados_anteriores, :dados_novos, :ip_usuario, :user_agent
            )';

    $stmt = $pdo->prepare($sql);
    return $stmt->execute([
        'id_usuario' => $_SESSION['usuario_id'] ?? null,
        'operacao' => $operacao,
        'tabela_afetada' => $tabela,
        'registro_id' => $registroId,
        'dados_anteriores' => is_string($dadosAnteriores) ? $dadosAnteriores : json_encode($dadosAnteriores, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'dados_novos' => is_string($dadosNovos) ? $dadosNovos : json_encode($dadosNovos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'ip_usuario' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
    ]);
}

function formatarMoeda($valor): string
{
    return 'R$ ' . number_format((float) $valor, 2, ',', '.');
}

function formatarData($data): string
{
    if (empty($data)) {
        return '';
    }

    try {
        return (new DateTime((string) $data))->format('d/m/Y');
    } catch (Throwable $e) {
        $timestamp = strtotime((string) $data);
        return $timestamp ? date('d/m/Y', $timestamp) : '';
    }
}

function sanitize($str): string
{
    return htmlspecialchars(trim((string) $str), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}