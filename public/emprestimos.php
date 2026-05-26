<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getPDO();
$titulo_pagina = 'Empréstimos';

function obterPrazoEmprestimo(string $tipoUsuario): int
{
	return $tipoUsuario === 'Professor' ? 14 : 7;
}

function obterLimiteEmprestimos(string $tipoUsuario): int
{
	return $tipoUsuario === 'Professor' ? 5 : 3;
}

function gerarDataPrevistaEmprestimo(string $tipoUsuario): string
{
	$dias = obterPrazoEmprestimo($tipoUsuario);
	return (new DateTimeImmutable('today'))->modify('+' . $dias . ' days')->format('Y-m-d');
}

function calcularMultaAtraso(string $dataPrevista): array
{
	$hoje = new DateTimeImmutable('today');
	$dataPrevistaObj = new DateTimeImmutable($dataPrevista);
	$diasAtraso = 0;

	if ($hoje > $dataPrevistaObj) {
		$diasAtraso = (int) $dataPrevistaObj->diff($hoje)->format('%a');
	}

	return [
		'dias_atraso' => $diasAtraso,
		'valor_multa' => min($diasAtraso * 2.0, 50.0),
	];
}

try {
	$stmtAtrasados = $pdo->query("SELECT id_emprestimo, data_emprestimo, data_prevista_devolucao, data_devolucao_efetiva, status, valor_multa, id_usuario, id_livro FROM emprestimo WHERE status = 'Ativo' AND data_prevista_devolucao < CURDATE()");
	$emprestimosAtrasadosParaAtualizar = $stmtAtrasados->fetchAll(PDO::FETCH_ASSOC);

	if (!empty($emprestimosAtrasadosParaAtualizar)) {
		$pdo->beginTransaction();
		$updateAtrasado = $pdo->prepare("UPDATE emprestimo SET status = 'Atrasado' WHERE id_emprestimo = :id");

		foreach ($emprestimosAtrasadosParaAtualizar as $emprestimoAtrasado) {
			$updateAtrasado->execute(['id' => (int) $emprestimoAtrasado['id_emprestimo']]);
			registrarLog($pdo, 'ATUALIZACAO_EMPRESTIMO', 'emprestimo', (int) $emprestimoAtrasado['id_emprestimo'], $emprestimoAtrasado, ['status' => 'Atrasado']);
		}

		$pdo->commit();
	}
} catch (Throwable $e) {
	if ($pdo->inTransaction()) {
		$pdo->rollBack();
	}
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$acao = (string) ($_POST['acao'] ?? '');

	try {
		if ($acao === 'criar') {
			$idUsuario = (int) ($_POST['id_usuario'] ?? 0);
			$idLivro = (int) ($_POST['id_livro'] ?? 0);
			$dataPrevistaInformada = trim((string) ($_POST['data_prevista_devolucao'] ?? ''));

			if ($idUsuario <= 0) {
				throw new RuntimeException('Selecione um usuário válido.');
			}

			if ($idLivro <= 0) {
				throw new RuntimeException('Selecione um livro válido.');
			}

			$dataPrevistaValidada = DateTimeImmutable::createFromFormat('Y-m-d', $dataPrevistaInformada);
			if (!$dataPrevistaValidada || $dataPrevistaValidada->format('Y-m-d') !== $dataPrevistaInformada) {
				throw new RuntimeException('Data prevista de devolução inválida.');
			}

			$pdo->beginTransaction();

			$stmtUsuario = $pdo->prepare("SELECT id_usuario, nome, cpf, email, tipo_usuario, status FROM usuario WHERE id_usuario = :id LIMIT 1 FOR UPDATE");
			$stmtUsuario->execute(['id' => $idUsuario]);
			$usuario = $stmtUsuario->fetch(PDO::FETCH_ASSOC);

			if (!$usuario) {
				throw new RuntimeException('Usuário não encontrado.');
			}

			if ($usuario['status'] !== 'Ativo') {
				throw new RuntimeException('Usuário bloqueado não pode realizar empréstimos.');
			}

			$prazoEsperado = gerarDataPrevistaEmprestimo((string) $usuario['tipo_usuario']);
			if ($dataPrevistaInformada !== $prazoEsperado) {
				throw new RuntimeException('A data prevista de devolução não corresponde ao prazo do tipo de usuário.');
			}

			$stmtLivro = $pdo->prepare("SELECT id_livro, titulo, quantidade_disponivel FROM livro WHERE id_livro = :id LIMIT 1 FOR UPDATE");
			$stmtLivro->execute(['id' => $idLivro]);
			$livro = $stmtLivro->fetch(PDO::FETCH_ASSOC);

			if (!$livro) {
				throw new RuntimeException('Livro não encontrado.');
			}

			if ((int) $livro['quantidade_disponivel'] <= 0) {
				throw new RuntimeException('Este livro não possui exemplares disponíveis.');
			}

			$stmtEmprestimosAtivos = $pdo->prepare("SELECT COUNT(*) FROM emprestimo WHERE id_usuario = :id_usuario AND status IN ('Ativo', 'Atrasado')");
			$stmtEmprestimosAtivos->execute(['id_usuario' => $idUsuario]);
			$emprestimosAtivos = (int) $stmtEmprestimosAtivos->fetchColumn();
			$limiteEmprestimos = obterLimiteEmprestimos((string) $usuario['tipo_usuario']);

			if ($emprestimosAtivos >= $limiteEmprestimos) {
				throw new RuntimeException('Usuário atingiu o limite de empréstimos simultâneos.');
			}

			$stmtMultasPendentes = $pdo->prepare("SELECT COUNT(*) FROM emprestimo WHERE id_usuario = :id_usuario AND valor_multa > 0 AND status <> 'Finalizado'");
			$stmtMultasPendentes->execute(['id_usuario' => $idUsuario]);
			if ((int) $stmtMultasPendentes->fetchColumn() > 0) {
				throw new RuntimeException('Usuário possui multas pendentes.');
			}

			$stmtInserir = $pdo->prepare("INSERT INTO emprestimo (data_prevista_devolucao, status, valor_multa, id_usuario, id_livro) VALUES (:data_prevista_devolucao, 'Ativo', 0, :id_usuario, :id_livro)");
			$stmtInserir->execute([
				'data_prevista_devolucao' => $dataPrevistaInformada,
				'id_usuario' => $idUsuario,
				'id_livro' => $idLivro,
			]);

			$novoIdEmprestimo = (int) $pdo->lastInsertId();
			$stmtAtualizarLivro = $pdo->prepare('UPDATE livro SET quantidade_disponivel = quantidade_disponivel - 1 WHERE id_livro = :id_livro AND quantidade_disponivel > 0');
			$stmtAtualizarLivro->execute(['id_livro' => $idLivro]);

			if ($stmtAtualizarLivro->rowCount() !== 1) {
				throw new RuntimeException('Não foi possível atualizar a disponibilidade do livro.');
			}

			registrarLog($pdo, 'EMPRESTIMO', 'emprestimo', $novoIdEmprestimo, null, [
				'id_usuario' => $idUsuario,
				'id_livro' => $idLivro,
				'data_prevista_devolucao' => $dataPrevistaInformada,
				'tipo_usuario' => $usuario['tipo_usuario'],
			]);

			$pdo->commit();
			$_SESSION['mensagem'] = 'Empréstimo registrado com sucesso.';
			$_SESSION['tipo_mensagem'] = 'success';
			header('Location: /public/emprestimos.php');
			exit;
		}

		if ($acao === 'devolver') {
			$idEmprestimo = (int) ($_POST['id_emprestimo'] ?? 0);

			if ($idEmprestimo <= 0) {
				throw new RuntimeException('Empréstimo inválido.');
			}

			$pdo->beginTransaction();

			$stmtEmprestimo = $pdo->prepare("SELECT e.id_emprestimo, e.data_emprestimo, e.data_prevista_devolucao, e.data_devolucao_efetiva, e.status, e.valor_multa, e.id_usuario, e.id_livro, u.nome AS usuario_nome, u.tipo_usuario, l.titulo AS livro_titulo FROM emprestimo e INNER JOIN usuario u ON u.id_usuario = e.id_usuario INNER JOIN livro l ON l.id_livro = e.id_livro WHERE e.id_emprestimo = :id LIMIT 1 FOR UPDATE");
			$stmtEmprestimo->execute(['id' => $idEmprestimo]);
			$emprestimo = $stmtEmprestimo->fetch(PDO::FETCH_ASSOC);

			if (!$emprestimo) {
				throw new RuntimeException('Empréstimo não encontrado.');
			}

			if ($emprestimo['status'] === 'Finalizado') {
				throw new RuntimeException('Este empréstimo já foi finalizado.');
			}

			$multaInfo = calcularMultaAtraso((string) $emprestimo['data_prevista_devolucao']);
			$diasAtraso = (int) $multaInfo['dias_atraso'];
			$valorMulta = (float) $multaInfo['valor_multa'];
			$hoje = (new DateTimeImmutable('today'))->format('Y-m-d');

			$stmtAtualizarEmprestimo = $pdo->prepare("UPDATE emprestimo SET data_devolucao_efetiva = :data_devolucao_efetiva, status = 'Finalizado', valor_multa = :valor_multa WHERE id_emprestimo = :id_emprestimo");
			$stmtAtualizarEmprestimo->execute([
				'data_devolucao_efetiva' => $hoje,
				'valor_multa' => $valorMulta,
				'id_emprestimo' => $idEmprestimo,
			]);

			$stmtAtualizarLivro = $pdo->prepare('UPDATE livro SET quantidade_disponivel = quantidade_disponivel + 1 WHERE id_livro = :id_livro');
			$stmtAtualizarLivro->execute(['id_livro' => (int) $emprestimo['id_livro']]);

			registrarLog($pdo, 'DEVOLUCAO', 'emprestimo', $idEmprestimo, $emprestimo, [
				'data_devolucao_efetiva' => $hoje,
				'valor_multa' => $valorMulta,
				'status' => 'Finalizado',
			]);

			if ($valorMulta > 0) {
				registrarLog($pdo, 'MULTA', 'emprestimo', $idEmprestimo, $emprestimo, [
					'dias_atraso' => $diasAtraso,
					'valor_multa' => $valorMulta,
				]);
			}

			$pdo->commit();
			$_SESSION['mensagem'] = 'Devolução registrada com sucesso.';
			$_SESSION['tipo_mensagem'] = 'success';
			header('Location: /public/emprestimos.php');
			exit;
		}

		throw new RuntimeException('Ação inválida.');
	} catch (Throwable $e) {
		if ($pdo->inTransaction()) {
			$pdo->rollBack();
		}

		$_SESSION['mensagem'] = $e->getMessage();
		$_SESSION['tipo_mensagem'] = 'danger';
		header('Location: /public/emprestimos.php');
		exit;
	}
}

$mensagem = $_SESSION['mensagem'] ?? null;
$tipoMensagem = $_SESSION['tipo_mensagem'] ?? 'success';
unset($_SESSION['mensagem'], $_SESSION['tipo_mensagem']);

$usuariosAtivos = $pdo->query("SELECT id_usuario, nome, tipo_usuario FROM usuario WHERE status = 'Ativo' ORDER BY nome")->fetchAll(PDO::FETCH_ASSOC);
$livrosDisponiveis = $pdo->query("SELECT id_livro, titulo, isbn, quantidade_disponivel FROM livro WHERE quantidade_disponivel > 0 ORDER BY titulo")->fetchAll(PDO::FETCH_ASSOC);
$emprestimos = $pdo->query("SELECT e.id_emprestimo, e.data_emprestimo, e.data_prevista_devolucao, e.data_devolucao_efetiva, e.status, e.valor_multa, e.id_usuario, e.id_livro, u.nome AS usuario_nome, u.tipo_usuario, l.titulo AS livro_titulo, DATEDIFF(e.data_prevista_devolucao, CURDATE()) AS dias_restantes FROM emprestimo e INNER JOIN usuario u ON u.id_usuario = e.id_usuario INNER JOIN livro l ON l.id_livro = e.id_livro ORDER BY FIELD(e.status, 'Ativo', 'Atrasado', 'Finalizado'), e.data_emprestimo DESC")->fetchAll(PDO::FETCH_ASSOC);
$emprestimosAtrasados = array_values(array_filter($emprestimos, static fn (array $emprestimo): bool => $emprestimo['status'] === 'Atrasado'));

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
		<h1 class="h3 mb-1">Empréstimos e Devoluções</h1>
		<p class="text-secondary mb-0">Registre novos empréstimos, acompanhe atrasos e conclua devoluções.</p>
	</div>
</div>

<div class="card shadow-sm mb-4">
	<div class="card-body">
		<form method="post" id="formNovoEmprestimo" class="row g-3 align-items-end">
			<input type="hidden" name="acao" value="criar">
			<div class="col-12 col-md-4">
				<label for="usuarioEmprestimo" class="form-label fw-semibold">Usuário</label>
				<select class="form-select" id="usuarioEmprestimo" name="id_usuario" required>
					<option value="">Selecione um usuário ativo</option>
					<?php foreach ($usuariosAtivos as $usuario): ?>
						<option value="<?= (int) $usuario['id_usuario'] ?>"><?= htmlspecialchars($usuario['nome'] . ' (' . $usuario['tipo_usuario'] . ')', ENT_QUOTES, 'UTF-8') ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="col-12 col-md-4">
				<label for="livroEmprestimo" class="form-label fw-semibold">Livro</label>
				<select class="form-select" id="livroEmprestimo" name="id_livro" required>
					<option value="">Selecione um livro disponível</option>
					<?php foreach ($livrosDisponiveis as $livroDisponivel): ?>
						<option value="<?= (int) $livroDisponivel['id_livro'] ?>"><?= htmlspecialchars($livroDisponivel['titulo'] . ' (' . $livroDisponivel['quantidade_disponivel'] . ' disponíveis)', ENT_QUOTES, 'UTF-8') ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="col-12 col-md-3">
				<label for="dataPrevistaDevolucao" class="form-label fw-semibold">Data Prevista de Devolução</label>
				<input type="date" class="form-control" id="dataPrevistaDevolucao" name="data_prevista_devolucao" readonly required>
			</div>
			<div class="col-12 col-md-1 d-grid">
				<button class="btn btn-primary" type="submit">
					<i class="bi bi-journal-plus"></i>
				</button>
			</div>
		</form>
		<div class="form-text mt-3">A data prevista é calculada automaticamente conforme o tipo de usuário selecionado.</div>
	</div>
</div>

<ul class="nav nav-tabs" id="emprestimosTabs" role="tablist">
	<li class="nav-item" role="presentation">
		<button class="nav-link active" id="emprestimos-principais-tab" data-bs-toggle="tab" data-bs-target="#emprestimos-principais" type="button" role="tab" aria-controls="emprestimos-principais" aria-selected="true">Empréstimos Ativos</button>
	</li>
	<li class="nav-item" role="presentation">
		<button class="nav-link" id="emprestimos-atrasados-tab" data-bs-toggle="tab" data-bs-target="#emprestimos-atrasados" type="button" role="tab" aria-controls="emprestimos-atrasados" aria-selected="false">Empréstimos Atrasados <span class="badge text-bg-danger ms-1"><?= count($emprestimosAtrasados) ?></span></button>
	</li>
</ul>

<div class="tab-content bg-white border border-top-0 shadow-sm p-3" id="emprestimosTabsContent">
	<div class="tab-pane fade show active" id="emprestimos-principais" role="tabpanel" aria-labelledby="emprestimos-principais-tab" tabindex="0">
		<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
			<div>
				<h2 class="h5 mb-1">Listagem de empréstimos</h2>
				<p class="text-secondary mb-0">Acompanhe o status, o prazo e os retornos registrados.</p>
			</div>
			<div style="min-width: 220px;">
				<label for="filtroStatusEmprestimo" class="form-label mb-1">Filtrar por status</label>
				<select class="form-select" id="filtroStatusEmprestimo">
					<option value="">Todos</option>
					<option value="Ativo">Ativo</option>
					<option value="Atrasado">Atrasado</option>
					<option value="Finalizado">Finalizado</option>
				</select>
			</div>
		</div>
		<div class="table-responsive">
			<table id="tabelaEmprestimos" class="table table-striped table-hover align-middle w-100">
				<thead>
					<tr>
						<th>ID</th>
						<th>Usuário</th>
						<th>Livro</th>
						<th>Data Empréstimo</th>
						<th>Data Prevista</th>
						<th>Dias Restantes</th>
						<th>Status</th>
						<th>Ações</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($emprestimos as $emprestimo): ?>
						<?php
						$emprestimoData = [
							'id_emprestimo' => (int) $emprestimo['id_emprestimo'],
							'usuario_nome' => $emprestimo['usuario_nome'],
							'livro_titulo' => $emprestimo['livro_titulo'],
							'data_prevista_devolucao' => $emprestimo['data_prevista_devolucao'],
							'status' => $emprestimo['status'],
							'dias_restantes' => $emprestimo['dias_restantes'] !== null ? (int) $emprestimo['dias_restantes'] : null,
							'valor_multa' => (float) $emprestimo['valor_multa'],
						];
						$classeStatus = match ($emprestimo['status']) {
							'Finalizado' => 'success',
							'Atrasado' => 'danger',
							default => 'primary',
						};
						if ($emprestimo['status'] === 'Finalizado') {
							$badgeDias = '<span class="badge text-bg-secondary">Finalizado</span>';
						} else {
							$diasRestantes = (int) $emprestimo['dias_restantes'];
							if ($diasRestantes > 0) {
								$badgeDias = '<span class="badge text-bg-primary">' . $diasRestantes . ' dias</span>';
							} elseif ($diasRestantes === 0) {
								$badgeDias = '<span class="badge text-bg-warning text-dark">Vence hoje</span>';
							} else {
								$badgeDias = '<span class="badge text-bg-danger">' . abs($diasRestantes) . ' dias atrasado</span>';
							}
						}
						?>
						<tr>
							<td><?= (int) $emprestimo['id_emprestimo'] ?></td>
							<td><?= htmlspecialchars($emprestimo['usuario_nome'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars($emprestimo['livro_titulo'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= formatarData($emprestimo['data_emprestimo']) ?></td>
							<td><?= formatarData($emprestimo['data_prevista_devolucao']) ?></td>
							<td><?= $badgeDias ?></td>
							<td><span class="badge text-bg-<?= $classeStatus ?>"><?= htmlspecialchars($emprestimo['status'], ENT_QUOTES, 'UTF-8') ?></span></td>
							<td>
								<div class="btn-group btn-group-sm" role="group">
									<?php if ($emprestimo['status'] !== 'Finalizado'): ?>
										<button type="button" class="btn btn-outline-success btn-devolver-emprestimo" data-emprestimo="<?= htmlspecialchars(json_encode($emprestimoData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" data-bs-toggle="modal" data-bs-target="#modalDevolucao">
											<i class="bi bi-arrow-counterclockwise"></i>
										</button>
									<?php endif; ?>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
	<div class="tab-pane fade" id="emprestimos-atrasados" role="tabpanel" aria-labelledby="emprestimos-atrasados-tab" tabindex="0">
		<div class="alert alert-warning">Esta aba destaca apenas os empréstimos atrasados e mantém o mesmo fluxo de devolução.</div>
		<div class="table-responsive">
			<table id="tabelaEmprestimosAtrasados" class="table table-striped table-hover align-middle w-100">
				<thead>
					<tr>
						<th>ID</th>
						<th>Usuário</th>
						<th>Livro</th>
						<th>Data Empréstimo</th>
						<th>Data Prevista</th>
						<th>Dias Restantes</th>
						<th>Status</th>
						<th>Ações</th>
					</tr>
				</thead>
				<tbody>
					<?php if (empty($emprestimosAtrasados)): ?>
						<tr><td colspan="8" class="text-center text-secondary">Nenhum empréstimo atrasado no momento.</td></tr>
					<?php else: ?>
						<?php foreach ($emprestimosAtrasados as $emprestimo): ?>
							<?php
							$emprestimoData = [
								'id_emprestimo' => (int) $emprestimo['id_emprestimo'],
								'usuario_nome' => $emprestimo['usuario_nome'],
								'livro_titulo' => $emprestimo['livro_titulo'],
								'data_prevista_devolucao' => $emprestimo['data_prevista_devolucao'],
								'status' => $emprestimo['status'],
								'dias_restantes' => $emprestimo['dias_restantes'] !== null ? (int) $emprestimo['dias_restantes'] : null,
								'valor_multa' => (float) $emprestimo['valor_multa'],
							];
							$diasRestantes = (int) $emprestimo['dias_restantes'];
							$badgeDias = '<span class="badge text-bg-danger">' . abs($diasRestantes) . ' dias atrasado</span>';
							?>
							<tr>
								<td><?= (int) $emprestimo['id_emprestimo'] ?></td>
								<td><?= htmlspecialchars($emprestimo['usuario_nome'], ENT_QUOTES, 'UTF-8') ?></td>
								<td><?= htmlspecialchars($emprestimo['livro_titulo'], ENT_QUOTES, 'UTF-8') ?></td>
								<td><?= formatarData($emprestimo['data_emprestimo']) ?></td>
								<td><?= formatarData($emprestimo['data_prevista_devolucao']) ?></td>
								<td><?= $badgeDias ?></td>
								<td><span class="badge text-bg-danger">Atrasado</span></td>
								<td>
									<div class="btn-group btn-group-sm" role="group">
										<button type="button" class="btn btn-outline-success btn-devolver-emprestimo" data-emprestimo="<?= htmlspecialchars(json_encode($emprestimoData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" data-bs-toggle="modal" data-bs-target="#modalDevolucao">
											<i class="bi bi-arrow-counterclockwise"></i>
										</button>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<div class="modal fade" id="modalDevolucao" tabindex="-1" aria-labelledby="modalDevolucaoLabel" aria-hidden="true">
	<div class="modal-dialog modal-lg modal-dialog-scrollable">
		<div class="modal-content">
			<form method="post" id="formDevolucao">
				<div class="modal-header">
					<h5 class="modal-title" id="modalDevolucaoLabel">Confirmar devolução</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
				</div>
				<div class="modal-body">
					<input type="hidden" name="acao" value="devolver">
					<input type="hidden" name="id_emprestimo" id="idEmprestimoDevolucao" value="">
					<div class="row g-3">
						<div class="col-12">
							<div class="alert alert-secondary mb-0" id="resumoEmprestimoDevolucao">Selecione um empréstimo para confirmar a devolução.</div>
						</div>
						<div class="col-12 col-md-6">
							<label for="dataDevolucaoEfetiva" class="form-label">Data Devolução</label>
							<input type="date" class="form-control" id="dataDevolucaoEfetiva" value="<?= (new DateTimeImmutable('today'))->format('Y-m-d') ?>" readonly>
						</div>
						<div class="col-12 col-md-6">
							<label for="valorMultaDevolucao" class="form-label">Valor da Multa</label>
							<input type="text" class="form-control" id="valorMultaDevolucao" value="R$ 0,00" readonly>
						</div>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
					<button type="submit" class="btn btn-success">Confirmar Devolução</button>
				</div>
			</form>
		</div>
	</div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
	const formNovoEmprestimo = document.getElementById('formNovoEmprestimo');
	const selectUsuario = document.getElementById('usuarioEmprestimo');
	const dataPrevista = document.getElementById('dataPrevistaDevolucao');
	const filtroStatus = document.getElementById('filtroStatusEmprestimo');
	const idEmprestimoDevolucao = document.getElementById('idEmprestimoDevolucao');
	const resumoEmprestimoDevolucao = document.getElementById('resumoEmprestimoDevolucao');
	const valorMultaDevolucao = document.getElementById('valorMultaDevolucao');
	const dataDevolucaoEfetiva = document.getElementById('dataDevolucaoEfetiva');
	const formDevolucao = document.getElementById('formDevolucao');

	const formatarDataLocal = (data) => {
		const ano = data.getFullYear();
		const mes = String(data.getMonth() + 1).padStart(2, '0');
		const dia = String(data.getDate()).padStart(2, '0');
		return `${ano}-${mes}-${dia}`;
	};

	const calcularDataPrevistaLocal = (dias) => {
		const hoje = new Date();
		hoje.setHours(0, 0, 0, 0);
		hoje.setDate(hoje.getDate() + Number(dias || 0));
		return formatarDataLocal(hoje);
	};

	const atualizarDataPrevista = async () => {
		if (!selectUsuario.value) {
			dataPrevista.value = '';
			return;
		}

		try {
			const resposta = await fetch(`/api/tipo_usuario.php?id=${encodeURIComponent(selectUsuario.value)}`);
			const dados = await resposta.json();
			dataPrevista.value = calcularDataPrevistaLocal(dados.prazo_dias ?? 7);
		} catch (error) {
			dataPrevista.value = calcularDataPrevistaLocal(7);
		}
	};

	selectUsuario.addEventListener('change', atualizarDataPrevista);
	if (selectUsuario.value) {
		atualizarDataPrevista();
	}

	formNovoEmprestimo.addEventListener('submit', (event) => {
		if (!selectUsuario.value || !dataPrevista.value) {
			event.preventDefault();
			window.alert('Selecione um usuário e aguarde o cálculo da data prevista.');
		}
	});

	const tabelaEmprestimos = $('#tabelaEmprestimos').DataTable({
		language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/pt-BR.json' },
		pageLength: 10,
		order: [[3, 'desc']],
	});

	const tabelaEmprestimosAtrasados = $('#tabelaEmprestimosAtrasados').DataTable({
		language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/pt-BR.json' },
		pageLength: 10,
		order: [[3, 'desc']],
	});

	filtroStatus.addEventListener('change', () => {
		if (filtroStatus.value) {
			tabelaEmprestimos.column(6).search(`^${filtroStatus.value}$`, true, false).draw();
		} else {
			tabelaEmprestimos.column(6).search('').draw();
		}
	});

	document.querySelectorAll('[data-bs-toggle="tab"]').forEach((tab) => {
		tab.addEventListener('shown.bs.tab', () => {
			tabelaEmprestimos.columns.adjust();
			tabelaEmprestimosAtrasados.columns.adjust();
		});
	});

	document.querySelectorAll('.btn-devolver-emprestimo').forEach((button) => {
		button.addEventListener('click', () => {
			const emprestimo = JSON.parse(button.dataset.emprestimo);
			const prevista = new Date(`${emprestimo.data_prevista_devolucao}T00:00:00`);
			const hoje = new Date();
			hoje.setHours(0, 0, 0, 0);
			prevista.setHours(0, 0, 0, 0);
			const diasAtraso = Math.max(0, Math.floor((hoje - prevista) / 86400000));
			const multa = Math.min(diasAtraso * 2, 50);

			idEmprestimoDevolucao.value = emprestimo.id_emprestimo;
			resumoEmprestimoDevolucao.innerHTML = `<strong>${emprestimo.usuario_nome}</strong> • ${emprestimo.livro_titulo}<br>Data prevista: ${emprestimo.data_prevista_devolucao}`;
			valorMultaDevolucao.value = multa.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
			dataDevolucaoEfetiva.value = formatarDataLocal(hoje);
		});
	});

	formDevolucao.addEventListener('submit', (event) => {
		if (!idEmprestimoDevolucao.value) {
			event.preventDefault();
			window.alert('Selecione um empréstimo para devolver.');
		}
	});
});
</script>