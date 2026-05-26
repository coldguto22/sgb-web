<?php

declare(strict_types=1);

$tituloPagina = $titulo_pagina ?? 'SGB 2.0';
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$nomeUsuario = $_SESSION['nome'] ?? 'Usuário';
$tipoUsuario = $_SESSION['tipo_usuario'] ?? null;
$scriptAtual = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$breadcrumbMap = [
    'index.php' => ['Dashboard'],
    'livros.php' => ['Livros'],
    'usuarios.php' => ['Usuários'],
    'emprestimos.php' => ['Empréstimos'],
    'categorias.php' => ['Categorias'],
    'autores.php' => ['Autores'],
    'mapas.php' => ['Mapas'],
    'logs.php' => ['Logs'],
    'perfil.php' => ['Meu Perfil'],
    'unidades.php' => ['Unidades, Andares e Estantes'],
    'relatorios.php' => ['Relatórios'],
];
$breadcrumbs = $breadcrumbMap[$scriptAtual] ?? [];
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($tituloPagina, ENT_QUOTES, 'UTF-8') ?></title>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" rel="stylesheet">
    <link href="/assets/css/custom.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container-fluid">
        <a class="navbar-brand fw-semibold" href="/public/index.php">SGB 2.0</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSGB" aria-controls="navbarSGB" aria-expanded="false" aria-label="Alternar navegação">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarSGB">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item"><a class="nav-link" href="/public/index.php">Dashboard</a></li>
                <li class="nav-item"><a class="nav-link" href="/public/livros.php">Livros</a></li>
                <li class="nav-item"><a class="nav-link" href="/public/usuarios.php">Usuários</a></li>
                <li class="nav-item"><a class="nav-link" href="/public/emprestimos.php">Empréstimos</a></li>
                <li class="nav-item"><a class="nav-link" href="/public/categorias.php">Categorias</a></li>
                <li class="nav-item"><a class="nav-link" href="/public/autores.php">Autores</a></li>
                <?php if ($tipoUsuario === 'Bibliotecario'): ?>
                    <li class="nav-item"><a class="nav-link" href="/public/unidades.php">Unidades</a></li>
                    <li class="nav-item"><a class="nav-link" href="/public/relatorios.php">Relatórios</a></li>
                    <li class="nav-item"><a class="nav-link" href="/public/mapas.php">Mapas</a></li>
                    <li class="nav-item"><a class="nav-link" href="/public/logs.php">Logs</a></li>
                <?php endif; ?>
            </ul>
            <div class="dropdown">
                <a class="btn btn-outline-light dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <?= htmlspecialchars($nomeUsuario, ENT_QUOTES, 'UTF-8') ?>
                </a>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="/public/perfil.php">Meu Perfil</a></li>
                    <li><a class="dropdown-item" href="/auth/logout.php">Sair</a></li>
                </ul>
            </div>
        </div>
    </div>
</nav>
<?php if ($breadcrumbs): ?>
<div class="bg-white border-bottom">
    <div class="container py-2">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item"><a href="/public/index.php" class="text-decoration-none">Dashboard</a></li>
                <?php for ($i = 0; $i < count($breadcrumbs) - 1; $i++): ?>
                    <li class="breadcrumb-item"><?= htmlspecialchars($breadcrumbs[$i], ENT_QUOTES, 'UTF-8') ?></li>
                <?php endfor; ?>
                <li class="breadcrumb-item active" aria-current="page"><?= htmlspecialchars($breadcrumbs[count($breadcrumbs) - 1], ENT_QUOTES, 'UTF-8') ?></li>
            </ol>
        </nav>
    </div>
</div>
<?php endif; ?>
<main class="container py-4">