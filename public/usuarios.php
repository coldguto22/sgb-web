<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$acao = (string) ($_POST['acao'] ?? '');
	$idUsuario = (int) ($_POST['id_usuario'] ?? 0);

	try {
		$nome = trim((string) ($_POST['nome'] ?? ''));
		$cpf = trim((string) ($_POST['cpf'] ?? ''));
		$email = trim((string) ($_POST['email'] ?? ''));
		$telefone = trim((string) ($_POST['telefone'] ?? ''));
		$tipoUsuario = (string) ($_POST['tipo_usuario'] ?? 'Aluno');
		$status = (string) ($_POST['status'] ?? 'Ativo');
		$senha = (string) ($_POST['senha'] ?? '');

		if (in_array($acao, ['criar', 'editar'], true)) {
			if ($nome === '') {
				throw new RuntimeException('O nome é obrigatório.');
			}

			if (!preg_match('/^\d{3}\.\d{3}\.\d{3}-\d{2}$/', $cpf)) {
				throw new RuntimeException('CPF inválido. Use o formato 000.000.000-00.');
			}

			if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
				throw new RuntimeException('Email inválido.');
			}

			if (!in_array($tipoUsuario, ['Aluno', 'Professor', 'Comunidade', 'Bibliotecario'], true)) {
				throw new RuntimeException('Tipo de usuário inválido.');
			}

			if (!in_array($status, ['Ativo', 'Bloqueado'], true)) {
				throw new RuntimeException('Status inválido.');
			}
		}

		if ($acao === 'criar') {
			if (strlen($senha) < 6) {
				throw new RuntimeException('A senha deve ter no mínimo 6 caracteres.');
			}

			$stmtCpf = $pdo->prepare('SELECT COUNT(*) FROM usuario WHERE cpf = :cpf');
			$stmtCpf->execute(['cpf' => $cpf]);
			if ((int) $stmtCpf->fetchColumn() > 0) {
				throw new RuntimeException('CPF já cadastrado.');
			}

			$stmtEmail = $pdo->prepare('SELECT COUNT(*) FROM usuario WHERE email = :email');
			$stmtEmail->execute(['email' => $email]);
			if ((int) $stmtEmail->fetchColumn() > 0) {
				throw new RuntimeException('Email já cadastrado.');
			}

			$stmt = $pdo->prepare('INSERT INTO usuario (nome, cpf, email, senha, telefone, tipo_usuario, status) VALUES (:nome, :cpf, :email, :senha, :telefone, :tipo_usuario, :status)');
			$stmt->execute([
				'nome' => $nome,
				'cpf' => $cpf,
				'email' => $email,
				'senha' => password_hash($senha, PASSWORD_BCRYPT),
				'telefone' => $telefone !== '' ? $telefone : null,
				'tipo_usuario' => $tipoUsuario,
				'status' => $status,
			]);

			$novoId = (int) $pdo->lastInsertId();
			registrarLog($pdo, 'CADASTRO_USUARIO', 'usuario', $novoId, null, [
				'nome' => $nome,
				'cpf' => $cpf,
				'email' => $email,
				'telefone' => $telefone,
				'tipo_usuario' => $tipoUsuario,
				'status' => $status,
			]);

			$_SESSION['mensagem'] = 'Usuário cadastrado com sucesso.';
			$_SESSION['tipo_mensagem'] = 'success';
			header('Location: /public/usuarios.php');
			exit;
		}

		if ($acao === 'editar') {
			$stmtAtual = $pdo->prepare('SELECT * FROM usuario WHERE id_usuario = :id LIMIT 1');
			$stmtAtual->execute(['id' => $idUsuario]);
			$usuarioAtual = $stmtAtual->fetch();

			if (!$usuarioAtual) {
				throw new RuntimeException('Usuário não encontrado.');
			}

			$stmtCpf = $pdo->prepare('SELECT COUNT(*) FROM usuario WHERE cpf = :cpf AND id_usuario <> :id');
			$stmtCpf->execute(['cpf' => $cpf, 'id' => $idUsuario]);
			if ((int) $stmtCpf->fetchColumn() > 0) {
				throw new RuntimeException('CPF já cadastrado.');
			}

			$stmtEmail = $pdo->prepare('SELECT COUNT(*) FROM usuario WHERE email = :email AND id_usuario <> :id');
			$stmtEmail->execute(['email' => $email, 'id' => $idUsuario]);
			if ((int) $stmtEmail->fetchColumn() > 0) {
				throw new RuntimeException('Email já cadastrado.');
			}

			$sql = 'UPDATE usuario SET nome = :nome, cpf = :cpf, email = :email, telefone = :telefone, tipo_usuario = :tipo_usuario, status = :status';
			$params = [
				'nome' => $nome,
				'cpf' => $cpf,
				'email' => $email,
				'telefone' => $telefone !== '' ? $telefone : null,
				'tipo_usuario' => $tipoUsuario,
				'status' => $status,
				'id' => $idUsuario,
			];

			if ($senha !== '') {
				if (strlen($senha) < 6) {
					throw new RuntimeException('A nova senha deve ter no mínimo 6 caracteres.');
				}

				$sql .= ', senha = :senha';
				$params['senha'] = password_hash($senha, PASSWORD_BCRYPT);
			}

			$sql .= ' WHERE id_usuario = :id';
			$stmt = $pdo->prepare($sql);
			$stmt->execute($params);

			registrarLog($pdo, 'ATUALIZACAO_USUARIO', 'usuario', $idUsuario, $usuarioAtual, [
				'nome' => $nome,
				'cpf' => $cpf,
				'email' => $email,
				'telefone' => $telefone,
				'tipo_usuario' => $tipoUsuario,
				'status' => $status,
				'senha' => $senha !== '' ? 'alterada' : 'mantida',
			]);

			$_SESSION['mensagem'] = 'Usuário atualizado com sucesso.';
			$_SESSION['tipo_mensagem'] = 'success';
			header('Location: /public/usuarios.php');
			exit;
		}

		if ($acao === 'bloquear' || $acao === 'desbloquear') {
			$stmtAtual = $pdo->prepare('SELECT * FROM usuario WHERE id_usuario = :id LIMIT 1');
			$stmtAtual->execute(['id' => $idUsuario]);
			$usuarioAtual = $stmtAtual->fetch();

			if (!$usuarioAtual) {
				throw new RuntimeException('Usuário não encontrado.');
			}

			$novoStatus = $acao === 'bloquear' ? 'Bloqueado' : 'Ativo';
			$pdo->prepare('UPDATE usuario SET status = :status WHERE id_usuario = :id')->execute(['status' => $novoStatus, 'id' => $idUsuario]);
			registrarLog($pdo, 'ATUALIZACAO_USUARIO', 'usuario', $idUsuario, $usuarioAtual, ['status' => $novoStatus]);

			$_SESSION['mensagem'] = $acao === 'bloquear' ? 'Usuário bloqueado com sucesso.' : 'Usuário desbloqueado com sucesso.';
			$_SESSION['tipo_mensagem'] = 'success';
			header('Location: /public/usuarios.php');
			exit;
		}

		if ($acao === 'excluir') {
			$stmtAtual = $pdo->prepare('SELECT * FROM usuario WHERE id_usuario = :id LIMIT 1');
			$stmtAtual->execute(['id' => $idUsuario]);
			$usuarioAtual = $stmtAtual->fetch();

			if (!$usuarioAtual) {
				throw new RuntimeException('Usuário não encontrado.');
			}

			$stmtEmprestimos = $pdo->prepare("SELECT COUNT(*) FROM emprestimo WHERE id_usuario = :id AND status IN ('Ativo', 'Atrasado')");
			$stmtEmprestimos->execute(['id' => $idUsuario]);
			if ((int) $stmtEmprestimos->fetchColumn() > 0) {
				throw new RuntimeException('Usuário possui empréstimos ativos.');
			}

			$pdo->prepare('DELETE FROM usuario WHERE id_usuario = :id')->execute(['id' => $idUsuario]);
			registrarLog($pdo, 'EXCLUSAO_USUARIO', 'usuario', $idUsuario, $usuarioAtual, null);

			$_SESSION['mensagem'] = 'Usuário excluído com sucesso.';
			$_SESSION['tipo_mensagem'] = 'success';
			header('Location: /public/usuarios.php');
			exit;
		}

		throw new RuntimeException('Ação inválida.');
	} catch (Throwable $e) {
		$_SESSION['mensagem'] = $e->getMessage();
		$_SESSION['tipo_mensagem'] = 'danger';
		header('Location: /public/usuarios.php');
		exit;
	}
}

$mensagem = $_SESSION['mensagem'] ?? null;
$tipoMensagem = $_SESSION['tipo_mensagem'] ?? 'success';
unset($_SESSION['mensagem'], $_SESSION['tipo_mensagem']);

$usuarios = $pdo->query('SELECT id_usuario, nome, cpf, email, tipo_usuario, status, mfa_ativado, data_cadastro FROM usuario ORDER BY nome')->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<?php if ($mensagem): ?>
	<div class="alert alert-<?= htmlspecialchars($tipoMensagem, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show" role="alert">
		<?= htmlspecialchars((string) $mensagem, ENT_QUOTES, 'UTF-8') ?>
		<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
	</div>
<?php endif; ?>

<div class="d-flex flex-column flex-md-row gap-3 align-items-md-center justify-content-between mb-3">
	<div>
		<h1 class="h3 mb-1">Usuários</h1>
		<p class="text-secondary mb-0">Cadastro, edição, bloqueio e histórico de empréstimos.</p>
	</div>
	<button class="btn btn-primary" type="button" id="btnNovoUsuario" data-bs-toggle="modal" data-bs-target="#modalUsuario">
		<i class="bi bi-person-plus me-1"></i>Novo usuário
	</button>
</div>

<div class="card shadow-sm">
	<div class="card-body">
		<div class="table-responsive">
			<table id="tabelaUsuarios" class="table table-striped table-hover align-middle w-100">
				<thead>
					<tr>
						<th>ID</th>
						<th>Nome</th>
						<th>CPF</th>
						<th>Email</th>
						<th>Tipo</th>
						<th>Status</th>
						<th>MFA</th>
						<th>Data Cadastro</th>
						<th>Ações</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($usuarios as $usuario): ?>
						<?php
						$usuarioData = [
							'id_usuario' => (int) $usuario['id_usuario'],
							'nome' => $usuario['nome'],
							'cpf' => $usuario['cpf'],
							'email' => $usuario['email'],
							'tipo_usuario' => $usuario['tipo_usuario'],
							'status' => $usuario['status'],
						];
						$badgeTipo = match ($usuario['tipo_usuario']) {
							'Bibliotecario' => 'dark',
							'Professor' => 'primary',
							'Comunidade' => 'info',
							default => 'secondary',
						};
						$badgeStatus = $usuario['status'] === 'Ativo' ? 'success' : 'danger';
						$mfaIcon = !empty($usuario['mfa_ativado']) ? 'bi bi-lock-fill text-success' : 'bi bi-lock text-danger';
						?>
						<tr>
							<td><?= (int) $usuario['id_usuario'] ?></td>
							<td><?= htmlspecialchars($usuario['nome'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars(substr($usuario['cpf'], 0, 3) . '.***.***-**', ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars($usuario['email'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><span class="badge text-bg-<?= $badgeTipo ?>"><?= htmlspecialchars($usuario['tipo_usuario'], ENT_QUOTES, 'UTF-8') ?></span></td>
							<td><span class="badge text-bg-<?= $badgeStatus ?>"><?= htmlspecialchars($usuario['status'], ENT_QUOTES, 'UTF-8') ?></span></td>
							<td><i class="<?= $mfaIcon ?> fs-5"></i></td>
							<td><?= formatarData($usuario['data_cadastro']) ?></td>
							<td>
								<div class="btn-group btn-group-sm" role="group">
									<button type="button" class="btn btn-outline-primary btn-editar-usuario" data-usuario="<?= htmlspecialchars(json_encode($usuarioData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" data-bs-toggle="modal" data-bs-target="#modalUsuario">
										<i class="bi bi-pencil-square"></i>
									</button>
									<form method="post" class="d-inline">
										<input type="hidden" name="id_usuario" value="<?= (int) $usuario['id_usuario'] ?>">
										<input type="hidden" name="acao" value="<?= $usuario['status'] === 'Ativo' ? 'bloquear' : 'desbloquear' ?>">
										<button type="submit" class="btn btn-outline-warning" onclick="return confirm('Alterar o status deste usuário?')">
											<i class="bi bi-shield-lock"></i>
										</button>
									</form>
									<button type="button" class="btn btn-outline-secondary btn-historico-usuario" data-id="<?= (int) $usuario['id_usuario'] ?>" data-nome="<?= htmlspecialchars($usuario['nome'], ENT_QUOTES, 'UTF-8') ?>" data-bs-toggle="modal" data-bs-target="#modalHistoricoUsuario">
										<i class="bi bi-clock-history"></i>
									</button>
									<form method="post" class="d-inline" onsubmit="return confirm('Excluir este usuário?')">
										<input type="hidden" name="id_usuario" value="<?= (int) $usuario['id_usuario'] ?>">
										<input type="hidden" name="acao" value="excluir">
										<button type="submit" class="btn btn-outline-danger">
											<i class="bi bi-trash"></i>
										</button>
									</form>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<div class="modal fade" id="modalUsuario" tabindex="-1" aria-labelledby="modalUsuarioLabel" aria-hidden="true">
	<div class="modal-dialog modal-lg modal-dialog-scrollable">
		<div class="modal-content">
			<form method="post" id="formUsuario" class="needs-validation" novalidate>
				<div class="modal-header">
					<h5 class="modal-title" id="modalUsuarioLabel">Novo usuário</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
				</div>
				<div class="modal-body">
					<input type="hidden" name="acao" id="acaoUsuario" value="criar">
					<input type="hidden" name="id_usuario" id="idUsuario" value="">
					<div class="row g-3">
						<div class="col-12"><label for="nomeUsuario" class="form-label">Nome</label><input type="text" class="form-control" id="nomeUsuario" name="nome" required></div>
						<div class="col-12 col-md-4"><label for="cpfUsuario" class="form-label">CPF</label><input type="text" class="form-control" id="cpfUsuario" name="cpf" placeholder="000.000.000-00" maxlength="14" required></div>
						<div class="col-12 col-md-4"><label for="emailUsuario" class="form-label">Email</label><input type="email" class="form-control" id="emailUsuario" name="email" required></div>
						<div class="col-12 col-md-4"><label for="telefoneUsuario" class="form-label">Telefone</label><input type="text" class="form-control" id="telefoneUsuario" name="telefone"></div>
						<div class="col-12 col-md-6"><label for="tipoUsuario" class="form-label">Tipo de usuário</label><select class="form-select" id="tipoUsuario" name="tipo_usuario" required><option value="Aluno">Aluno</option><option value="Professor">Professor</option><option value="Comunidade">Comunidade</option><option value="Bibliotecario">Bibliotecario</option></select></div>
						<div class="col-12 col-md-6"><label for="statusUsuario" class="form-label">Status</label><select class="form-select" id="statusUsuario" name="status" required><option value="Ativo">Ativo</option><option value="Bloqueado">Bloqueado</option></select></div>
						<div class="col-12"><label for="senhaUsuario" class="form-label">Senha</label><input type="password" class="form-control" id="senhaUsuario" name="senha"><div class="form-text" id="senhaUsuarioHint">Obrigatória no cadastro. Na edição, deixe em branco para manter a atual.</div></div>
					</div>
				</div>
				<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Salvar</button></div>
			</form>
		</div>
	</div>
</div>

<div class="modal fade" id="modalHistoricoUsuario" tabindex="-1" aria-labelledby="modalHistoricoUsuarioLabel" aria-hidden="true">
	<div class="modal-dialog modal-lg modal-dialog-scrollable">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title" id="modalHistoricoUsuarioLabel">Histórico de empréstimos</h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
			</div>
			<div class="modal-body">
				<div id="historicoUsuarioNome" class="fw-semibold mb-3"></div>
				<div class="table-responsive">
					<table class="table table-sm table-striped align-middle">
						<thead><tr><th>Livro</th><th>Data empréstimo</th><th>Data devolução</th><th>Status</th><th>Multa</th></tr></thead>
						<tbody id="historicoUsuarioBody"><tr><td colspan="5" class="text-secondary">Selecione um usuário para carregar o histórico.</td></tr></tbody>
					</table>
				</div>
			</div>
		</div>
	</div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
	$('#tabelaUsuarios').DataTable({ language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/pt-BR.json' }, pageLength: 10, order: [[1, 'asc']] });

	const formUsuario = document.getElementById('formUsuario');
	const acaoUsuario = document.getElementById('acaoUsuario');
	const idUsuario = document.getElementById('idUsuario');
	const nomeUsuario = document.getElementById('nomeUsuario');
	const cpfUsuario = document.getElementById('cpfUsuario');
	const emailUsuario = document.getElementById('emailUsuario');
	const telefoneUsuario = document.getElementById('telefoneUsuario');
	const tipoUsuario = document.getElementById('tipoUsuario');
	const statusUsuario = document.getElementById('statusUsuario');
	const senhaUsuario = document.getElementById('senhaUsuario');
	const modalUsuario = document.getElementById('modalUsuario');
	const modalUsuarioLabel = document.getElementById('modalUsuarioLabel');
	const senhaUsuarioHint = document.getElementById('senhaUsuarioHint');
	const historicoUsuarioNome = document.getElementById('historicoUsuarioNome');
	const historicoUsuarioBody = document.getElementById('historicoUsuarioBody');

	const resetForm = () => {
		formUsuario.reset();
		formUsuario.classList.remove('was-validated');
		acaoUsuario.value = 'criar';
		idUsuario.value = '';
		modalUsuarioLabel.textContent = 'Novo usuário';
		senhaUsuario.required = true;
		senhaUsuarioHint.textContent = 'Obrigatória no cadastro. Na edição, deixe em branco para manter a atual.';
	};

	document.getElementById('btnNovoUsuario').addEventListener('click', resetForm);

	document.querySelectorAll('.btn-editar-usuario').forEach((button) => {
		button.addEventListener('click', () => {
			const usuario = JSON.parse(button.dataset.usuario);
			acaoUsuario.value = 'editar';
			idUsuario.value = usuario.id_usuario;
			nomeUsuario.value = usuario.nome || '';
			cpfUsuario.value = usuario.cpf || '';
			emailUsuario.value = usuario.email || '';
			telefoneUsuario.value = '';
			tipoUsuario.value = usuario.tipo_usuario || 'Aluno';
			statusUsuario.value = usuario.status || 'Ativo';
			senhaUsuario.value = '';
			senhaUsuario.required = false;
			modalUsuarioLabel.textContent = `Editar usuário #${usuario.id_usuario}`;
			senhaUsuarioHint.textContent = 'Opcional na edição. Preencha apenas se quiser alterar a senha.';
		});
	});

	cpfUsuario.addEventListener('input', () => {
		cpfUsuario.value = cpfUsuario.value.replace(/\D/g, '').replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d{1,2})$/, '$1-$2').slice(0, 14);
	});

	formUsuario.addEventListener('submit', (event) => {
		cpfUsuario.setCustomValidity(/^\d{3}\.\d{3}\.\d{3}-\d{2}$/.test(cpfUsuario.value) ? '' : 'CPF inválido');
		if (acaoUsuario.value === 'criar' && senhaUsuario.value.trim().length < 6) {
			senhaUsuario.setCustomValidity('Senha inválida');
		} else {
			senhaUsuario.setCustomValidity('');
		}
		if (!formUsuario.checkValidity()) {
			event.preventDefault();
			event.stopPropagation();
		}
		formUsuario.classList.add('was-validated');
	});

	modalUsuario.addEventListener('hidden.bs.modal', resetForm);

	document.querySelectorAll('.btn-historico-usuario').forEach((button) => {
		button.addEventListener('click', async () => {
			const id = button.dataset.id;
			const nome = button.dataset.nome || 'Usuário';
			historicoUsuarioNome.textContent = `Histórico de ${nome}`;
			historicoUsuarioBody.innerHTML = '<tr><td colspan="5" class="text-secondary">Carregando histórico...</td></tr>';

			try {
				const resposta = await fetch(`/api/historico_usuario.php?id=${encodeURIComponent(id)}`);
				const dados = await resposta.json();
				const registros = Array.isArray(dados.data) ? dados.data : [];

				if (!registros.length) {
					historicoUsuarioBody.innerHTML = '<tr><td colspan="5" class="text-secondary">Nenhum empréstimo encontrado.</td></tr>';
					return;
				}

				historicoUsuarioBody.innerHTML = registros.map((item) => `<tr><td>${item.livro ?? ''}</td><td>${item.data_emprestimo ?? ''}</td><td>${item.data_devolucao_efetiva ?? '-'}</td><td><span class="badge text-bg-${item.status === 'Finalizado' ? 'success' : item.status === 'Atrasado' ? 'danger' : 'secondary'}">${item.status ?? ''}</span></td><td>${item.valor_multa ?? ''}</td></tr>`).join('');
			} catch (error) {
				historicoUsuarioBody.innerHTML = '<tr><td colspan="5" class="text-danger">Falha ao carregar histórico.</td></tr>';
			}
		});
	});
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>