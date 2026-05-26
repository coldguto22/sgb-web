<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

$pdo = getPDO();

function tabelaExiste(PDO $pdo, string $tabela): bool
{
	$stmt = $pdo->prepare('SHOW TABLES LIKE :tabela');
	$stmt->execute(['tabela' => $tabela]);
	return (bool) $stmt->fetchColumn();
}

function executarSqlBase(PDO $pdo, string $arquivoSql): void
{
	if (!is_file($arquivoSql)) {
		throw new RuntimeException('Arquivo SQL base não encontrado.');
	}

	$sql = (string) file_get_contents($arquivoSql);
	$sql = preg_replace('/^\s*(--|#).*$\n?/m', '', $sql) ?? $sql;
	$statements = array_filter(array_map('trim', preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: []));

	foreach ($statements as $statement) {
		$pdo->exec($statement);
	}
}

function senhaForte(string $senha): bool
{
	return strlen($senha) >= 8 && preg_match('/[A-Z]/', $senha) && preg_match('/[a-z]/', $senha) && preg_match('/\d/', $senha) && preg_match('/[^A-Za-z0-9]/', $senha);
}

$arquivoSqlBase = __DIR__ . '/../banco/sgb_v2_final.sql';

if (!tabelaExiste($pdo, 'usuario')) {
	executarSqlBase($pdo, $arquivoSqlBase);
}

if (tabelaExiste($pdo, 'usuario')) {
	$temUsuarios = (int) $pdo->query('SELECT COUNT(*) FROM usuario')->fetchColumn();
	if ($temUsuarios > 0) {
		header('Location: /auth/login.php');
		exit;
	}
}

$mensagem = null;
$tipoMensagem = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$nome = trim((string) ($_POST['nome'] ?? ''));
	$email = trim((string) ($_POST['email'] ?? ''));
	$senha = (string) ($_POST['senha'] ?? '');

	try {
		if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !senhaForte($senha)) {
			throw new RuntimeException('Preencha os campos corretamente e use uma senha forte.');
		}

		if (!tabelaExiste($pdo, 'usuario')) {
			executarSqlBase($pdo, $arquivoSqlBase);
		}

		$temUsuarios = (int) $pdo->query('SELECT COUNT(*) FROM usuario')->fetchColumn();
		if ($temUsuarios > 0) {
			throw new RuntimeException('O sistema já possui usuários cadastrados.');
		}

		$stmt = $pdo->prepare('INSERT INTO usuario (nome, cpf, email, senha, telefone, tipo_usuario, mfa_secret, mfa_ativado, data_cadastro, status) VALUES (:nome, :cpf, :email, :senha, NULL, :tipo_usuario, NULL, FALSE, CURRENT_DATE, :status)');
		$stmt->execute([
			'nome' => $nome,
			'cpf' => '000.000.000-00',
			'email' => $email,
			'senha' => password_hash($senha, PASSWORD_BCRYPT),
			'tipo_usuario' => 'Bibliotecario',
			'status' => 'Ativo',
		]);

		header('Location: /auth/login.php?setup=ok');
		exit;
	} catch (Throwable $e) {
		$mensagem = $e->getMessage();
		$tipoMensagem = 'danger';
	}
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Instalação do SGB 2.0</title>
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
	<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<main class="container py-5" style="max-width: 760px;">
	<div class="text-center mb-4">
		<div class="display-6 fw-semibold mb-2">SGB 2.0</div>
		<p class="text-secondary mb-0">Primeiro acesso e preparação automática do banco de dados.</p>
	</div>

	<?php if ($mensagem): ?>
		<div class="alert alert-<?= htmlspecialchars($tipoMensagem, ENT_QUOTES, 'UTF-8') ?> shadow-sm" role="alert">
			<?= htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') ?>
		</div>
	<?php endif; ?>

	<div class="card shadow-sm">
		<div class="card-body p-4">
			<h1 class="h4 mb-3">Criar primeiro administrador</h1>
			<p class="text-secondary">Se o banco estiver vazio, preencha os dados abaixo para criar o primeiro acesso administrativo.</p>
			<form method="post" class="row g-3 needs-validation" novalidate>
				<div class="col-12">
					<label class="form-label" for="nome">Nome</label>
					<input type="text" class="form-control" id="nome" name="nome" required>
					<div class="invalid-feedback">Informe o nome.</div>
				</div>
				<div class="col-12">
					<label class="form-label" for="email">Email</label>
					<input type="email" class="form-control" id="email" name="email" required>
					<div class="invalid-feedback">Informe um email válido.</div>
				</div>
				<div class="col-12">
					<label class="form-label" for="senha">Senha forte</label>
					<input type="password" class="form-control" id="senha" name="senha" required>
					<div class="form-text">Use pelo menos 8 caracteres, com maiúscula, minúscula, número e símbolo.</div>
				</div>
				<div class="col-12 d-grid">
					<button type="submit" class="btn btn-primary">
						<i class="bi bi-shield-check me-1"></i>Criar admin e entrar
					</button>
				</div>
			</form>
		</div>
	</div>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.needs-validation').forEach((form) => {
	form.addEventListener('submit', (event) => {
		if (!form.checkValidity()) {
			event.preventDefault();
			event.stopPropagation();
		}
		form.classList.add('was-validated');
	});
});
</script>
</body>
</html>
