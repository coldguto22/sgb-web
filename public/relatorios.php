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
$titulo_pagina = 'Relatórios';

$dataInicio = trim((string) ($_GET['data_inicio'] ?? date('Y-m-d', strtotime('-30 days'))));
$dataFim = trim((string) ($_GET['data_fim'] ?? date('Y-m-d')));
$exportar = (string) ($_GET['exportar'] ?? '');

$validarData = static function (string $data, string $padrao): string {
	$dt = DateTime::createFromFormat('Y-m-d', $data);
	return $dt && $dt->format('Y-m-d') === $data ? $data : $padrao;
};

$dataInicio = $validarData($dataInicio, date('Y-m-d', strtotime('-30 days')));
$dataFim = $validarData($dataFim, date('Y-m-d'));

$stmtPeriodo = $pdo->prepare(
	'SELECT e.id_emprestimo, e.data_emprestimo, e.data_prevista_devolucao, e.data_devolucao_efetiva, e.status, e.valor_multa, u.nome AS usuario_nome, l.titulo AS livro_titulo
	 FROM emprestimo e
	 INNER JOIN usuario u ON u.id_usuario = e.id_usuario
	 INNER JOIN livro l ON l.id_livro = e.id_livro
	 WHERE DATE(e.data_emprestimo) BETWEEN :data_inicio AND :data_fim
	 ORDER BY e.data_emprestimo DESC'
);
$stmtPeriodo->execute(['data_inicio' => $dataInicio, 'data_fim' => $dataFim]);
$emprestimosPeriodo = $stmtPeriodo->fetchAll(PDO::FETCH_ASSOC);

if ($exportar === 'csv') {
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="relatorio_emprestimos_' . $dataInicio . '_a_' . $dataFim . '.csv"');
	$output = fopen('php://output', 'w');
	fwrite($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
	fputcsv($output, ['id_emprestimo', 'data_emprestimo', 'data_prevista_devolucao', 'data_devolucao_efetiva', 'status', 'valor_multa', 'usuario', 'livro'], ';');
	foreach ($emprestimosPeriodo as $emprestimo) {
		fputcsv($output, [
			(string) $emprestimo['id_emprestimo'],
			(string) $emprestimo['data_emprestimo'],
			(string) $emprestimo['data_prevista_devolucao'],
			(string) $emprestimo['data_devolucao_efetiva'],
			(string) $emprestimo['status'],
			(string) $emprestimo['valor_multa'],
			(string) $emprestimo['usuario_nome'],
			(string) $emprestimo['livro_titulo'],
		], ';');
	}
	fclose($output);
	exit;
}

$stmtTopLivros = $pdo->query(
	"SELECT l.titulo, COUNT(*) AS total
	 FROM emprestimo e
	 INNER JOIN livro l ON l.id_livro = e.id_livro
	 GROUP BY l.id_livro, l.titulo
	 ORDER BY total DESC, l.titulo ASC
	 LIMIT 10"
);
$topLivros = $stmtTopLivros->fetchAll(PDO::FETCH_ASSOC);

$stmtMultas = $pdo->query(
	"SELECT u.id_usuario, u.nome, u.email, COALESCE(SUM(e.valor_multa), 0) AS total_multa
	 FROM emprestimo e
	 INNER JOIN usuario u ON u.id_usuario = e.id_usuario
	 GROUP BY u.id_usuario, u.nome, u.email
	 HAVING total_multa > 0
	 ORDER BY total_multa DESC, u.nome ASC"
);
$multasPorUsuario = $stmtMultas->fetchAll(PDO::FETCH_ASSOC);

$labelsTopLivros = json_encode(array_map(static fn(array $row): string => (string) $row['titulo'], $topLivros), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$valuesTopLivros = json_encode(array_map(static fn(array $row): int => (int) $row['total'], $topLivros), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row gap-3 align-items-md-center justify-content-between mb-3">
	<div>
		<h1 class="h3 mb-1">Relatórios</h1>
		<p class="text-secondary mb-0">Indicadores operacionais, empréstimos e multas consolidadas.</p>
	</div>
</div>

<div class="card shadow-sm mb-4">
	<div class="card-body">
		<div class="d-flex flex-column flex-md-row gap-3 align-items-md-end justify-content-between">
			<form method="get" class="row g-3 align-items-end flex-grow-1">
				<div class="col-12 col-md-4">
					<label class="form-label" for="data_inicio">Data inicial</label>
					<input type="date" class="form-control" id="data_inicio" name="data_inicio" value="<?= htmlspecialchars($dataInicio, ENT_QUOTES, 'UTF-8') ?>">
				</div>
				<div class="col-12 col-md-4">
					<label class="form-label" for="data_fim">Data final</label>
					<input type="date" class="form-control" id="data_fim" name="data_fim" value="<?= htmlspecialchars($dataFim, ENT_QUOTES, 'UTF-8') ?>">
				</div>
				<div class="col-12 col-md-4 d-grid">
					<button type="submit" class="btn btn-primary">Filtrar</button>
				</div>
			</form>
			<a class="btn btn-outline-success" href="?<?= htmlspecialchars(http_build_query(['data_inicio' => $dataInicio, 'data_fim' => $dataFim, 'exportar' => 'csv']), ENT_QUOTES, 'UTF-8') ?>">
				<i class="bi bi-download me-1"></i>Exportar CSV
			</a>
		</div>
	</div>
</div>

<div class="card shadow-sm mb-4">
	<div class="card-body">
		<div class="d-flex justify-content-between align-items-center mb-3">
			<h2 class="h5 mb-0">Empréstimos por Período</h2>
			<span class="text-secondary small"><?= htmlspecialchars($dataInicio, ENT_QUOTES, 'UTF-8') ?> até <?= htmlspecialchars($dataFim, ENT_QUOTES, 'UTF-8') ?></span>
		</div>
		<div class="table-responsive">
			<table id="tabelaRelatorioEmprestimos" class="table table-striped table-hover align-middle w-100">
				<thead>
					<tr>
						<th>Data</th>
						<th>Usuário</th>
						<th>Livro</th>
						<th>Prevista</th>
						<th>Devolução</th>
						<th>Status</th>
						<th>Multa</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($emprestimosPeriodo as $emprestimo): ?>
						<tr>
							<td><?= htmlspecialchars(formatarData($emprestimo['data_emprestimo']), ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars($emprestimo['usuario_nome'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars($emprestimo['livro_titulo'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars(formatarData($emprestimo['data_prevista_devolucao']), ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars(formatarData($emprestimo['data_devolucao_efetiva']), ENT_QUOTES, 'UTF-8') ?></td>
							<td><span class="badge <?= $emprestimo['status'] === 'Atrasado' ? 'text-bg-danger' : ($emprestimo['status'] === 'Finalizado' ? 'text-bg-success' : 'text-bg-primary') ?>"><?= htmlspecialchars($emprestimo['status'], ENT_QUOTES, 'UTF-8') ?></span></td>
							<td><?= formatarMoeda($emprestimo['valor_multa']) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<div class="card shadow-sm mb-4">
	<div class="card-body">
		<h2 class="h5">Livros Mais Emprestados</h2>
		<canvas id="graficoTopLivros" height="100"></canvas>
	</div>
</div>

<div class="card shadow-sm">
	<div class="card-body">
		<h2 class="h5 mb-3">Multas por Usuário</h2>
		<div class="table-responsive">
			<table id="tabelaMultasUsuario" class="table table-striped table-hover align-middle w-100">
				<thead>
					<tr>
						<th>Usuário</th>
						<th>Email</th>
						<th>Total de Multas</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($multasPorUsuario as $linha): ?>
						<tr>
							<td><?= htmlspecialchars($linha['nome'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars($linha['email'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= formatarMoeda($linha['total_multa']) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
	$('#tabelaRelatorioEmprestimos').DataTable({
		language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/pt-BR.json' },
		pageLength: 10,
		order: [[0, 'desc']],
	});

	$('#tabelaMultasUsuario').DataTable({
		language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/pt-BR.json' },
		pageLength: 10,
		order: [[2, 'desc']],
	});

	const ctx = document.getElementById('graficoTopLivros');
	if (ctx) {
		new Chart(ctx, {
			type: 'bar',
			data: {
				labels: <?= $labelsTopLivros ?>,
				datasets: [{
					label: 'Empréstimos',
					data: <?= $valuesTopLivros ?>,
					backgroundColor: 'rgba(13, 110, 253, 0.75)',
					borderColor: 'rgba(13, 110, 253, 1)',
					borderWidth: 1,
				}],
			},
			options: {
				responsive: true,
				plugins: {
					legend: { display: false },
				},
				scales: {
					y: { beginAtZero: true, precision: 0 },
				},
			},
		});
	}
});
</script>
