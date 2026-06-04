<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Vectorface\GoogleAuthenticator;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;

$pdo = getPDO();
$usuarioId = (int) ($_SESSION['usuario_id'] ?? 0);

$stmt = $pdo->prepare('SELECT id_usuario, nome, email, tipo_usuario, senha, mfa_secret, mfa_ativado FROM usuario WHERE id_usuario = :id LIMIT 1');
$stmt->execute(['id' => $usuarioId]);
$usuario = $stmt->fetch();

if (!$usuario) {
    header('Location: /auth/logout.php');
    exit;
}

$mensagem = $_SESSION['mensagem'] ?? null;
$tipoMensagem = $_SESSION['tipo_mensagem'] ?? 'success';
unset($_SESSION['mensagem'], $_SESSION['tipo_mensagem']);

$mfaSecretVisualizacao = null;
$mfaQrCodeDataUri = null;
$mfaConfirmacaoPendente = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = (string) ($_POST['acao'] ?? '');

    try {
        if ($acao === 'alterar_senha') {
            $senhaAtual = (string) ($_POST['senha_atual'] ?? '');
            $novaSenha = (string) ($_POST['nova_senha'] ?? '');
            $confirmarSenha = (string) ($_POST['confirmar_senha'] ?? '');

            if (!password_verify($senhaAtual, (string) $usuario['senha'])) {
                throw new RuntimeException('Senha atual inválida.');
            }

            if ($novaSenha === '' || strlen($novaSenha) < 6) {
                throw new RuntimeException('A nova senha deve ter ao menos 6 caracteres.');
            }

            if ($novaSenha !== $confirmarSenha) {
                throw new RuntimeException('A confirmação de senha não confere.');
            }

            $novaSenhaHash = password_hash($novaSenha, PASSWORD_BCRYPT);
            $update = $pdo->prepare('UPDATE usuario SET senha = :senha WHERE id_usuario = :id');
            $update->execute(['senha' => $novaSenhaHash, 'id' => $usuarioId]);

            registrarLog($pdo, 'ATUALIZACAO_USUARIO', 'usuario', $usuarioId, ['senha' => 'alterada'], ['senha' => 'alterada']);
            $_SESSION['mensagem'] = 'Senha alterada com sucesso.';
            $_SESSION['tipo_mensagem'] = 'success';
            header('Location: /public/perfil.php');
            exit;
        }

        if ($acao === 'ativar_mfa') {
            $ga = new GoogleAuthenticator();
            $novoSecret = $ga->createSecret();

            $update = $pdo->prepare('UPDATE usuario SET mfa_secret = :secret, mfa_ativado = 0 WHERE id_usuario = :id');
            $update->execute(['secret' => $novoSecret, 'id' => $usuarioId]);

            registrarLog($pdo, 'ATUALIZACAO_USUARIO', 'usuario', $usuarioId, ['mfa_ativado' => false], ['mfa_ativado' => false, 'mfa_secret' => 'gerado']);

            $usuario['mfa_secret'] = $novoSecret;
            $usuario['mfa_ativado'] = 0;
            $mfaSecretVisualizacao = $novoSecret;

            // Gera a URI do QR Code (chave TOTP)
            $issuer = env('MFA_ISSUER', 'SGB 2.0') ?? 'SGB 2.0';
            $label = rawurlencode($issuer . ':' . $usuario['email']);
            $otpUri = "otpauth://totp/{$label}?secret={$novoSecret}&issuer=" . rawurlencode($issuer);

            // Cria a imagem QR Code em memória (data URI)
            $qrCode = Builder::create()
                ->writer(new PngWriter())
                ->data($otpUri)
                ->encoding(new Encoding('UTF-8'))
                ->errorCorrectionLevel(ErrorCorrectionLevel::Medium)
                ->size(200)
                ->build();

            $mfaQrCodeDataUri = $qrCode->getDataUri();
            $mfaConfirmacaoPendente = true;
        }

        if ($acao === 'confirmar_mfa') {
            $codigo = preg_replace('/\D+/', '', (string) ($_POST['codigo_confirmacao'] ?? ''));
            $secret = (string) ($usuario['mfa_secret'] ?? '');

            if ($secret === '') {
                throw new RuntimeException('Nenhum segredo MFA está disponível para confirmação.');
            }

            $ga = new GoogleAuthenticator();
            if (!$ga->verifyCode($secret, $codigo, 2)) {
                throw new RuntimeException('Código inválido. Tente novamente.');
            }

            $update = $pdo->prepare('UPDATE usuario SET mfa_ativado = 1 WHERE id_usuario = :id');
            $update->execute(['id' => $usuarioId]);

            registrarLog($pdo, 'MFA_VERIFICADO', 'usuario', $usuarioId, ['mfa_ativado' => false], ['mfa_ativado' => true]);
            $_SESSION['mensagem'] = 'MFA ativado com sucesso.';
            $_SESSION['tipo_mensagem'] = 'success';
            header('Location: /public/perfil.php');
            exit;
        }

        if ($acao === 'desativar_mfa') {
            $senhaAtual = (string) ($_POST['senha_atual_mfa'] ?? '');

            if (!password_verify($senhaAtual, (string) $usuario['senha'])) {
                throw new RuntimeException('Senha atual inválida.');
            }

            $update = $pdo->prepare('UPDATE usuario SET mfa_ativado = 0, mfa_secret = NULL WHERE id_usuario = :id');
            $update->execute(['id' => $usuarioId]);

            registrarLog($pdo, 'ATUALIZACAO_USUARIO', 'usuario', $usuarioId, ['mfa_ativado' => true], ['mfa_ativado' => false, 'mfa_secret' => null]);
            $_SESSION['mensagem'] = 'MFA desativado com sucesso.';
            $_SESSION['tipo_mensagem'] = 'success';
            header('Location: /public/perfil.php');
            exit;
        }
    } catch (Throwable $e) {
        $mensagem = $e->getMessage();
        $tipoMensagem = 'danger';
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<?php if ($mensagem): ?>
    <div class="alert alert-<?= htmlspecialchars($tipoMensagem, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show" role="alert">
        <?= htmlspecialchars((string) $mensagem, ENT_QUOTES, 'UTF-8') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-12 col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <h1 class="h4 mb-3">Alterar Senha</h1>
                <form method="post" class="needs-validation" novalidate>
                    <input type="hidden" name="acao" value="alterar_senha">
                    <div class="mb-3">
                        <label for="senha_atual" class="form-label">Senha atual</label>
                        <input type="password" class="form-control" id="senha_atual" name="senha_atual" required>
                    </div>
                    <div class="mb-3">
                        <label for="nova_senha" class="form-label">Nova senha</label>
                        <input type="password" class="form-control" id="nova_senha" name="nova_senha" minlength="6" required>
                    </div>
                    <div class="mb-3">
                        <label for="confirmar_senha" class="form-label">Confirmar nova senha</label>
                        <input type="password" class="form-control" id="confirmar_senha" name="confirmar_senha" minlength="6" required>
                    </div>
                    <button class="btn btn-primary" type="submit">Salvar nova senha</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-body">
                <h2 class="h4 mb-3">MFA</h2>

                <?php if (empty($usuario['mfa_ativado'])): ?>
                    <p class="text-secondary">MFA está desativado para esta conta.</p>
                    <form method="post" class="mb-4">
                        <input type="hidden" name="acao" value="ativar_mfa">
                        <button class="btn btn-success" type="submit">Ativar MFA</button>
                    </form>

                    <?php if ($mfaSecretVisualizacao && $mfaQrCodeDataUri): ?>
                        <div class="border rounded-3 p-3 bg-body-tertiary">
                            <p class="mb-2">Escaneie o QR Code com o Google Authenticator.</p>
                            <div class="text-center mb-3">
                                <img src="<?= htmlspecialchars($mfaQrCodeDataUri, ENT_QUOTES, 'UTF-8') ?>" alt="QR Code MFA" class="img-fluid">
                            </div>
                            <p class="small text-secondary mb-2">Secret: <strong><?= htmlspecialchars($mfaSecretVisualizacao, ENT_QUOTES, 'UTF-8') ?></strong></p>

                            <?php if ($mfaConfirmacaoPendente): ?>
                                <form method="post" class="needs-validation" novalidate>
                                    <input type="hidden" name="acao" value="confirmar_mfa">
                                    <div class="mb-3">
                                        <label for="codigo_confirmacao" class="form-label">Código de confirmação</label>
                                        <input type="text" class="form-control" id="codigo_confirmacao" name="codigo_confirmacao" maxlength="6" pattern="[0-9]{6}" required>
                                    </div>
                                    <button class="btn btn-primary" type="submit">Confirmar MFA</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="text-success">MFA está ativado para esta conta.</p>
                    <form method="post" class="needs-validation" novalidate>
                        <input type="hidden" name="acao" value="desativar_mfa">
                        <div class="mb-3">
                            <label for="senha_atual_mfa" class="form-label">Senha atual</label>
                            <input type="password" class="form-control" id="senha_atual_mfa" name="senha_atual_mfa" required>
                        </div>
                        <button class="btn btn-outline-danger" type="submit">Desativar MFA</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>