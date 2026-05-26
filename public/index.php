<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/header.php';

$pdo = getPDO();
$totalLivros = (int) $pdo->query('SELECT COUNT(*) FROM livro')->fetchColumn();
$totalUsuarios = (int) $pdo->query("SELECT COUNT(*) FROM usuario WHERE status = 'Ativo'")->fetchColumn();
$emprestimosAtivos = (int) $pdo->query("SELECT COUNT(*) FROM emprestimo WHERE status IN ('Ativo', 'Atrasado')")->fetchColumn();
$multasPendentes = (float) $pdo->query("SELECT COALESCE(SUM(valor_multa), 0) FROM emprestimo WHERE status = 'Atrasado'")->fetchColumn();

$meses = [];
$datasChart = [];
for ($i = 5; $i >= 0; $i--) {
    $data = (new DateTime('first day of this month'))->modify("-{$i} months");
    $chave = $data->format('Y-m');
    $meses[] = $data->format('M/Y');
    $datasChart[$chave] = 0;
}

$stmtChart = $pdo->query("SELECT DATE_FORMAT(data_emprestimo, '%Y-%m') AS mes, COUNT(*) AS total FROM emprestimo WHERE data_emprestimo >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) GROUP BY DATE_FORMAT(data_emprestimo, '%Y-%m') ORDER BY mes ASC");
foreach ($stmtChart->fetchAll() as $row) {
    $mes = (string) $row['mes'];
    if (array_key_exists($mes, $datasChart)) {
        $datasChart[$mes] = (int) $row['total'];
    }
}

$chartLabels = json_encode($meses, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$chartValues = json_encode(array_values($datasChart), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>
<div class="row g-3 mb-4">
    <div class="col-12 col-md-6 col-xl-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="fs-2 text-primary"><i class="bi bi-journal-bookmark-fill"></i></div>
                <div>
                    <div class="text-secondary small">Total de Livros</div>
                    <div class="h3 mb-0"><?= $totalLivros ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="fs-2 text-success"><i class="bi bi-people-fill"></i></div>
                <div>
                    <div class="text-secondary small">Total de Usuários</div>
                    <div class="h3 mb-0"><?= $totalUsuarios ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="fs-2 text-warning"><i class="bi bi-arrow-left-right"></i></div>
                <div>
                    <div class="text-secondary small">Empréstimos Ativos</div>
                    <div class="h3 mb-0"><?= $emprestimosAtivos ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl-3">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="fs-2 text-danger"><i class="bi bi-cash-coin"></i></div>
                <div>
                    <div class="text-secondary small">Multas Pendentes</div>
                    <div class="h3 mb-0"><?= formatarMoeda($multasPendentes) ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h5">Empréstimos nos Últimos 6 Meses</h2>
        <div class="dashboard-chart">
            <canvas id="graficoEmprestimos"></canvas>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h5">Empréstimos Atrasados</h2>
        <div class="table-responsive">
            <table class="table table-striped align-middle">
                <thead>
                    <tr><th>Usuário</th><th>Livro</th><th>Data Prevista</th><th>Dias de Atraso</th><th>Multa Acumulada</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php
                    $stmt = $pdo->query("SELECT u.nome AS usuario_nome, l.titulo AS livro_titulo, e.data_prevista_devolucao FROM emprestimo e INNER JOIN usuario u ON u.id_usuario = e.id_usuario INNER JOIN livro l ON l.id_livro = e.id_livro WHERE e.status = 'Atrasado' ORDER BY e.data_prevista_devolucao ASC LIMIT 10");
                    foreach ($stmt->fetchAll() as $row):
                        $dataPrevista = new DateTime((string) $row['data_prevista_devolucao']);
                        $hoje = new DateTime('today');
                        $dias = max(0, (int) $hoje->diff($dataPrevista)->format('%r%a') * -1);
                        $multa = min($dias * 2.0, 50.0);
                    ?>
                        <tr>
                            <td><?= htmlspecialchars($row['usuario_nome'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($row['livro_titulo'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= formatarData($row['data_prevista_devolucao']) ?></td>
                            <td><?= $dias ?></td>
                            <td><?= formatarMoeda($multa) ?></td>
                            <td><span class="badge text-bg-danger">Atrasado</span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <h2 class="h5">Nossas Unidades</h2>
        <div class="row g-3">
            <?php
            $unidades = $pdo->query("SELECT * FROM unidade WHERE status = 'Ativa' ORDER BY nome")->fetchAll();
            foreach ($unidades as $unidade):
            ?>
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="card h-100 border-0 bg-body-tertiary">
                        <div class="card-body">
                            <h3 class="h6"><?= htmlspecialchars($unidade['nome'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <p class="mb-1"><?= htmlspecialchars($unidade['endereco'], ENT_QUOTES, 'UTF-8') ?></p>
                            <p class="mb-1"><?= htmlspecialchars((string) ($unidade['telefone'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                            <p class="mb-3 text-secondary"><?= htmlspecialchars((string) ($unidade['horario_funcionamento'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                            <a href="/sgb-web/public/mapas.php" class="btn btn-outline-primary btn-sm">Ver Estantes</a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<script>
const ctx = document.getElementById('graficoEmprestimos');
if (ctx) {
    new window['Chart'](ctx, {
        type: 'line',
        data: {
            labels: <?= $chartLabels ?>,
            datasets: [{
                label: 'Empréstimos',
                data: <?= $chartValues ?>,
                borderWidth: 2,
                tension: 0.35,
                fill: true,
                borderColor: '#0d6efd',
                backgroundColor: 'rgba(13, 110, 253, 0.12)',
                pointBackgroundColor: '#0d6efd'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 } }
            }
        }
    });
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>