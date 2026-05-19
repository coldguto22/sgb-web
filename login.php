<?php require_once 'includes/config.php'; ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Login - SGB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container mt-5" style="max-width: 400px;">
    <h2 class="text-center mb-4">SGB Acadêmico</h2>
    <form method="POST" action="login.php">
        <div class="mb-3">
            <label>Email</label>
            <input type="email" name="email" class="form-control" required>
        </div>
        <div class="mb-3">
            <label>Senha</label>
            <input type="password" name="senha" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-primary w-100">Entrar</button>
    </form>
    <?php
    // Lógica de autenticação será implementada na Sprint 2
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Aqui chamará a API /auth/login
        // Por enquanto apenas redireciona
        $_SESSION['user_id'] = 1;
        $_SESSION['user_name'] = 'Admin';
        header('Location: pages/dashboard.php');
    }
    ?>
</div>
</body>
</html>