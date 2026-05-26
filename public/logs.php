<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if (($_SESSION['tipo_usuario'] ?? '') !== 'Bibliotecario') {
	http_response_code(403);
	echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Acesso negado</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head><body class="bg-light"><div class="container py-5"><div class="alert alert-danger shadow-sm mb-0"><h1 class="h4 mb-2">Acesso negado</h1><p class="mb-0">Este módulo é restrito ao perfil Bibliotecário.</p></div></div></body></html>';
	exit;
}

require_once __DIR__ . '/../includes/functions.php';

$pdo = getPDO();
$titulo_pagina = 'Logs';

$operacoesConhecidas = [
	'LOGIN_SUCESSO', 'LOGIN_FALHA', 'LOGOUT', 'EMPRESTIMO', 'DEVOLUCAO', 'MULTA',
	'CADASTRO_LIVRO', 'ATUALIZACAO_LIVRO', 'EXCLUSAO_LIVRO',
	'CADASTRO_USUARIO', 'ATUALIZACAO_USUARIO', 'EXCLUSAO_USUARIO',
	'CADASTRO_CATEGORIA', 'ATUALIZACAO_CATEGORIA', 'EXCLUSAO_CATEGORIA',
	'CADASTRO_AUTOR', 'ATUALIZACAO_AUTOR', 'EXCLUSAO_AUTOR',
	'MFA_VERIFICADO', 'ATUALIZACAO_EMPRESTIMO',
];

$filtroOperacao = trim((string) ($_GET['operacao'] ?? ''));
$filtroDataInicio = trim((string) ($_GET['data_inicio'] ?? ''));
$filtroDataFim = trim((string) ($_GET['data_fim'] ?? ''));
$filtroIp = trim((string) ($_GET['ip'] ?? ''));
$exportar = (string) ($_GET['exportar'] ?? '');

$condicoes = [];
$params = [];

if ($filtroOperacao !== '') {
	$condicoes[] = 'l.operacao = :operacao';
	$params['operacao'] = $filtroOperacao;
}

if ($filtroDataInicio !== '') {
	$condicoes[] = 'DATE(l.data_hora) >= :data_inicio';
	$params['data_inicio'] = $filtroDataInicio;
}

if ($filtroDataFim !== '') {
	$condicoes[] = 'DATE(l.data_hora) <= :data_fim';
	$params['data_fim'] = $filtroDataFim;
}

if ($filtroIp !== '') {
	$condicoes[] = 'l.ip_usuario LIKE :ip';
	$params['ip'] = '%' . $filtroIp . '%';
}

$sql = 'SELECT l.id_log, l.data_hora, COALESCE(u.nome, "Sistema") AS usuario_nome, l.operacao, l.tabela_afetada, l.registro_id, l.ip_usuario, l.dados_anteriores, l.dados_novos FROM log_operacao l LEFT JOIN usuario u ON u.id_usuario = l.id_usuario';
if ($condicoes) {
	$sql .= ' WHERE ' . implode(' AND ', $condicoes);
}
$sql .= ' ORDER BY l.data_hora DESC, l.id_log DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($exportar === 'csv') {
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="logs_sgb_' . date('Y-m-d') . '.csv"');
	$output = fopen('php://output', 'w');
	fwrite($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
	fputcsv($output, ['id_log', 'data_hora', 'usuario_nome', 'operacao', 'tabela_afetada', 'registro_id', 'ip_usuario'], ';');
	foreach ($logs as $log) {
		fputcsv($output, [(string) $log['id_log'], (string) $log['data_hora'], (string) $log['usuario_nome'], (string) $log['operacao'], (string) $log['tabela_afetada'], (string) $log['registro_id'], (string) $log['ip_usuario']], ';');
	}
	fclose($output);
	exit;
}

$badgeMap = [
	'LOGIN_SUCESSO' => 'success',
	'LOGIN_FALHA' => 'danger',
	'EMPRESTIMO' => 'primary',
	'DEVOLUCAO' => 'primary',
	'MULTA' => 'primary',
	'MFA_VERIFICADO' => 'purple',
	'LOGOUT' => 'secondary',
];

$badgeStyleMap = [
	'purple' => 'background-color:#8e44ad;color:#fff;',
	'orange' => 'background-color:#e67e22;color:#fff;',
];

foreach ($operacoesConhecidas as $operacao) {
	if (str_starts_with($operacao, 'CADASTRO_')) {
		$badgeMap[$operacao] = 'warning';
	} elseif (str_starts_with($operacao, 'EXCLUSAO_')) {
		$badgeMap[$operacao] = 'orange';
	} elseif (str_starts_with($operacao, 'ATUALIZACAO_') && !isset($badgeMap[$operacao])) {
		$badgeMap[$operacao] = 'info';
	}
}

$formatarDetalhes = static function ($valor): string {
	if ($valor === null || $valor === '') {
		return '{}';
	}

	$decodificado = json_decode((string) $valor, true);
	if (json_last_error() === JSON_ERROR_NONE) {
		return json_encode($decodificado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
	}

	return (string) $valor;
};

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row gap-3 align-items-md-center justify-content-between mb-3">
	<div>
		<h1 class="h3 mb-1">Logs de Operações</h1>
		<p class="text-secondary mb-0">Auditoria das ações executadas no sistema.</p>
	</div>
	<a class="btn btn-outline-success" href="?<?= htmlspecialchars(http_build_query(array_filter(['operacao' => $filtroOperacao, 'data_inicio' => $filtroDataInicio, 'data_fim' => $filtroDataFim, 'ip' => $filtroIp, 'exportar' => 'csv'])), ENT_QUOTES, 'UTF-8') ?>">
		<i class="bi bi-download me-1"></i>Exportar CSV
	</a>
</div>

<form method="get" class="card shadow-sm mb-4">
	<div class="card-body">
		<div class="row g-3 align-items-end">
			<div class="col-12 col-md-4">
				<label for="operacao" class="form-label">Operação</label>
				<select name="operacao" id="operacao" class="form-select">
					<option value="">Todas</option>
					<?php foreach ($operacoesConhecidas as $operacao): ?>
						<option value="<?= htmlspecialchars($operacao, ENT_QUOTES, 'UTF-8') ?>" <?= $filtroOperacao === $operacao ? 'selected' : '' ?>><?= htmlspecialchars($operacao, ENT_QUOTES, 'UTF-8') ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="col-12 col-md-2">
				<label for="data_inicio" class="form-label">Data início</label>
				<input type="date" name="data_inicio" id="data_inicio" class="form-control" value="<?= htmlspecialchars($filtroDataInicio, ENT_QUOTES, 'UTF-8') ?>">
			</div>
			<div class="col-12 col-md-2">
				<label for="data_fim" class="form-label">Data fim</label>
				<input type="date" name="data_fim" id="data_fim" class="form-control" value="<?= htmlspecialchars($filtroDataFim, ENT_QUOTES, 'UTF-8') ?>">
			</div>
			<div class="col-12 col-md-2">
				<label for="ip" class="form-label">IP do usuário</label>
				<input type="text" name="ip" id="ip" class="form-control" value="<?= htmlspecialchars($filtroIp, ENT_QUOTES, 'UTF-8') ?>">
			</div>
			<div class="col-12 col-md-2 d-grid">
				<button type="submit" class="btn btn-primary">Filtrar</button>
			</div>
		</div>
	</div>
</form>

<div class="card shadow-sm">
	<div class="card-body">
		<div class="table-responsive">
			<table id="tabelaLogs" class="table table-striped table-hover align-middle w-100">
				<thead>
					<tr>
						<th>Data/Hora</th>
						<th>Usuário</th>
						<th>Tipo de Operação</th>
						<th>Tabela</th>
						<th>Registro ID</th>
						<th>IP</th>
						<th>Detalhes</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($logs as $log): ?>
						<?php
						$badge = $badgeMap[$log['operacao']] ?? 'dark';
						$detalhesAnteriores = $formatarDetalhes($log['dados_anteriores']);
						$detalhesNovos = $formatarDetalhes($log['dados_novos']);
						$dataHora = new DateTimeImmutable((string) $log['data_hora']);
						?>
						<tr>
							<td><?= htmlspecialchars($dataHora->format('d/m/Y H:i'), ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars((string) $log['usuario_nome'], ENT_QUOTES, 'UTF-8') ?></td>
							<td>
								<?php if (isset($badgeStyleMap[$badge])): ?>
									<span class="badge" style="<?= htmlspecialchars($badgeStyleMap[$badge], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $log['operacao'], ENT_QUOTES, 'UTF-8') ?></span>
								<?php else: ?>
									<span class="badge text-bg-<?= htmlspecialchars($badge, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) $log['operacao'], ENT_QUOTES, 'UTF-8') ?></span>
								<?php endif; ?>
							</td>
							<td><?= htmlspecialchars((string) $log['tabela_afetada'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars((string) $log['registro_id'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars((string) $log['ip_usuario'], ENT_QUOTES, 'UTF-8') ?></td>
							<td>
								<button type="button" class="btn btn-sm btn-outline-secondary btn-detalhes-log" data-data-anteriores="<?= htmlspecialchars(base64_encode($detalhesAnteriores), ENT_QUOTES, 'UTF-8') ?>" data-dados-novos="<?= htmlspecialchars(base64_encode($detalhesNovos), ENT_QUOTES, 'UTF-8') ?>" data-operacao="<?= htmlspecialchars((string) $log['operacao'], ENT_QUOTES, 'UTF-8') ?>" data-bs-toggle="modal" data-bs-target="#modalDetalhesLog">Ver</button>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<div class="modal fade" id="modalDetalhesLog" tabindex="-1" aria-labelledby="modalDetalhesLogLabel" aria-hidden="true">
	<div class="modal-dialog modal-lg modal-dialog-scrollable">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title" id="modalDetalhesLogLabel">Detalhes do log</h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
			</div>
			<div class="modal-body">
				<div class="mb-3"><strong>Operação:</strong> <span id="logOperacaoDetalhes"></span></div>
				<div class="row g-3">
					<div class="col-12 col-md-6"><label class="form-label">Dados anteriores</label><pre class="bg-light border rounded p-3 mb-0" id="logDadosAnteriores">{}</pre></div>
					<div class="col-12 col-md-6"><label class="form-label">Dados novos</label><pre class="bg-light border rounded p-3 mb-0" id="logDadosNovos">{}</pre></div>
				</div>
			</div>
		</div>
	</div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
	$('#tabelaLogs').DataTable({
		language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/pt-BR.json' },
		pageLength: 25,
		order: [[0, 'desc']],
	});

	const logOperacaoDetalhes = document.getElementById('logOperacaoDetalhes');
	const logDadosAnteriores = document.getElementById('logDadosAnteriores');
	const logDadosNovos = document.getElementById('logDadosNovos');

	document.querySelectorAll('.btn-detalhes-log').forEach((button) => {
		button.addEventListener('click', () => {
			logOperacaoDetalhes.textContent = button.dataset.operacao || '';
			logDadosAnteriores.textContent = atob(button.dataset.dataAnteriores || '') || '{}';
			logDadosNovos.textContent = atob(button.dataset.dadosNovos || '') || '{}';
		});
	});
});
</script>