<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../vendor/autoload.php';

if (empty($_SESSION['mfa_pendente']) || empty($_SESSION['pre_auth_usuario_id'])) {
    header('Location: /auth/login.php');
    exit;
}

$erro = null;
$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $codigo = preg_replace('/\D+/', '', (string) ($_POST['codigo'] ?? ''));

    $stmt = $pdo->prepare('SELECT id_usuario, nome, email, tipo_usuario, mfa_secret, mfa_ativado FROM usuario WHERE id_usuario = :id LIMIT 1');
    $stmt->execute(['id' => (int) $_SESSION['pre_auth_usuario_id']]);
    $usuario = $stmt->fetch();

    if ($usuario && !empty($usuario['mfa_secret'])) {
        $valido = false;

        if (class_exists('PHPGangsta_GoogleAuthenticator')) {
            $ga = new \PHPGangsta_GoogleAuthenticator();
            $valido = $ga->verifyCode((string) $usuario['mfa_secret'], $codigo, 2);
        }

        if ($valido) {
            session_regenerate_id(true);
            $_SESSION['usuario_id'] = (int) $usuario['id_usuario'];
            $_SESSION['nome'] = (string) $usuario['nome'];
            $_SESSION['email'] = (string) $usuario['email'];
            $_SESSION['tipo_usuario'] = (string) $usuario['tipo_usuario'];
            $_SESSION['mfa_validado'] = true;
            unset($_SESSION['mfa_pendente'], $_SESSION['pre_auth_usuario_id']);

            registrarLog($pdo, 'MFA_VERIFICADO', 'usuario', (int) $usuario['id_usuario'], null, ['mfa' => true]);
            header('Location: /public/index.php');
            exit;
        }
    }

    $erro = 'Código inválido. Tente novamente.';
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verificação MFA | SGB 2.0</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="/assets/css/custom.css" rel="stylesheet">
</head>
<body class="bg-body-tertiary d-flex align-items-center min-vh-100">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-12 col-md-7 col-lg-4">
                <div class="card shadow-sm border-0">
                    <div class="card-body p-4 p-md-5">
                        <h1 class="h4 text-center mb-3">Verificação MFA</h1>
                        <p class="text-center text-secondary">Insira o código do Google Authenticator</p>

                        <?php if ($erro): ?>
                            <div class="alert alert-danger"> <?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?> </div>
                        <?php endif; ?>

                        <form method="post">
                            <div class="mb-3">
                                <label for="codigo" class="form-label">Código de 6 dígitos</label>
                                <input type="text" class="form-control" id="codigo" name="codigo" maxlength="6" pattern="[0-9]{6}" required>
                            </div>
                            <button class="btn btn-primary w-100" type="submit">Validar código</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>