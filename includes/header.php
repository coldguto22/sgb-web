<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SGB Acadêmico - Portal de Gestão</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Leaflet CSS (para mapas) -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/custom.css">
</head>
<body>
<div class="container-fluid">
    <div class="row">
        <!-- Sidebar (menu lateral) -->
        <nav class="col-md-2 d-md-block bg-dark sidebar" style="min-height: 100vh;">
            <div class="position-sticky pt-3">
                <ul class="nav flex-column">
                    <li class="nav-item"><a class="nav-link text-white" href="<?php echo BASE_URL; ?>/pages/dashboard.php"><i class="fas fa-chart-line"></i> Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link text-white" href="<?php echo BASE_URL; ?>/pages/unidades.php"><i class="fas fa-map-marked-alt"></i> Unidades</a></li>
                    <li class="nav-item"><a class="nav-link text-white" href="<?php echo BASE_URL; ?>/pages/estantes.php"><i class="fas fa-warehouse"></i> Mapa de Estantes</a></li>
                    <li class="nav-item"><a class="nav-link text-white" href="<?php echo BASE_URL; ?>/pages/busca.php"><i class="fas fa-search-location"></i> Busca</a></li>
                    <li class="nav-item"><a class="nav-link text-white" href="<?php echo BASE_URL; ?>/pages/emprestimos.php"><i class="fas fa-exchange-alt"></i> Empréstimos</a></li>
                    <li class="nav-item"><a class="nav-link text-white" href="<?php echo BASE_URL; ?>/pages/logs.php"><i class="fas fa-clipboard-list"></i> Logs</a></li>
                    <li class="nav-item"><a class="nav-link text-white" href="<?php echo BASE_URL; ?>/logout.php"><i class="fas fa-sign-out-alt"></i> Sair</a></li>
                </ul>
            </div>
        </nav>

        <!-- Main content -->
        <main class="col-md-10 ms-sm-auto px-md-4">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><?php echo $pageTitle ?? 'SGB Acadêmico'; ?></h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <div class="user-info d-flex align-items-center">
                        <span class="me-2">Olá, <?php echo $_SESSION['user_name'] ?? 'Visitante'; ?></span>
                        <i class="fas fa-user-circle fa-2x"></i>
                    </div>
                </div>
            </div>