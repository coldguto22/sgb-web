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
?>
<div class="row g-3 mb-4">
    <div class="col-12 col-md-6 col-xl-3"><div class="card shadow-sm"><div class="card-body"><div class="text-secondary">Total de Livros</div><div class="h3 mb-0"><?= $totalLivros ?></div></div></div></div>
    <div class="col-12 col-md-6 col-xl-3"><div class="card shadow-sm"><div class="card-body"><div class="text-secondary">Total de Usuários</div><div class="h3 mb-0"><?= $totalUsuarios ?></div></div></div></div>
    <div class="col-12 col-md-6 col-xl-3"><div class="card shadow-sm"><div class="card-body"><div class="text-secondary">Empréstimos Ativos</div><div class="h3 mb-0"><?= $emprestimosAtivos ?></div></div></div></div>
    <div class="col-12 col-md-6 col-xl-3"><div class="card shadow-sm"><div class="card-body"><div class="text-secondary">Multas Pendentes</div><div class="h3 mb-0"><?= formatarMoeda($multasPendentes) ?></div></div></div></div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h5">Empréstimos nos Últimos 6 Meses</h2>
        <canvas id="graficoEmprestimos" height="100"></canvas>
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
                        $dias = max(0, (int) ((new DateTime())->diff(new DateTime((string) $row['data_prevista_devolucao']))->format('%r%a') * -1));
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
                            <a href="/public/mapas.php" class="btn btn-outline-primary btn-sm">Ver Estantes</a>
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
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: [],
            datasets: [{ label: 'Empréstimos', data: [], borderWidth: 2 }]
        },
        options: { responsive: true, maintainAspectRatio: false }
    });
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>