<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$acao = (string) ($_POST['acao'] ?? '');
	$idCategoria = (int) ($_POST['id_categoria'] ?? 0);

	try {
		$nome = trim((string) ($_POST['nome'] ?? ''));
		$descricao = trim((string) ($_POST['descricao'] ?? ''));

		if ($acao === 'criar' || $acao === 'editar') {
			if ($nome === '') {
				throw new RuntimeException('O nome é obrigatório.');
			}

			$sqlDuplicado = 'SELECT COUNT(*) FROM categoria WHERE nome = :nome';
			$paramsDuplicado = ['nome' => $nome];
			if ($acao === 'editar') {
				$sqlDuplicado .= ' AND id_categoria <> :id';
				$paramsDuplicado['id'] = $idCategoria;
			}
			$stmtDuplicado = $pdo->prepare($sqlDuplicado);
			$stmtDuplicado->execute($paramsDuplicado);
			if ((int) $stmtDuplicado->fetchColumn() > 0) {
				throw new RuntimeException('Categoria já cadastrada.');
			}

			if ($acao === 'criar') {
				$stmt = $pdo->prepare('INSERT INTO categoria (nome, descricao) VALUES (:nome, :descricao)');
				$stmt->execute(['nome' => $nome, 'descricao' => $descricao !== '' ? $descricao : null]);
				$novoId = (int) $pdo->lastInsertId();
				registrarLog($pdo, 'CADASTRO_CATEGORIA', 'categoria', $novoId, null, ['nome' => $nome, 'descricao' => $descricao]);
				$_SESSION['mensagem'] = 'Categoria cadastrada com sucesso.';
				$_SESSION['tipo_mensagem'] = 'success';
				header('Location: /public/categorias.php');
				exit;
			}

			$stmtAtual = $pdo->prepare('SELECT * FROM categoria WHERE id_categoria = :id LIMIT 1');
			$stmtAtual->execute(['id' => $idCategoria]);
			$categoriaAtual = $stmtAtual->fetch();
			if (!$categoriaAtual) {
				throw new RuntimeException('Categoria não encontrada.');
			}

			$stmt = $pdo->prepare('UPDATE categoria SET nome = :nome, descricao = :descricao WHERE id_categoria = :id');
			$stmt->execute(['nome' => $nome, 'descricao' => $descricao !== '' ? $descricao : null, 'id' => $idCategoria]);
			registrarLog($pdo, 'ATUALIZACAO_CATEGORIA', 'categoria', $idCategoria, $categoriaAtual, ['nome' => $nome, 'descricao' => $descricao]);
			$_SESSION['mensagem'] = 'Categoria atualizada com sucesso.';
			$_SESSION['tipo_mensagem'] = 'success';
			header('Location: /public/categorias.php');
			exit;
		}

		if ($acao === 'excluir') {
			$stmtAtual = $pdo->prepare('SELECT * FROM categoria WHERE id_categoria = :id LIMIT 1');
			$stmtAtual->execute(['id' => $idCategoria]);
			$categoriaAtual = $stmtAtual->fetch();

			if (!$categoriaAtual) {
				throw new RuntimeException('Categoria não encontrada.');
			}

			$stmtLivros = $pdo->prepare('SELECT COUNT(*) FROM livro WHERE id_categoria = :id');
			$stmtLivros->execute(['id' => $idCategoria]);
			if ((int) $stmtLivros->fetchColumn() > 0) {
				throw new RuntimeException('Categoria possui livros vinculados.');
			}

			$pdo->prepare('DELETE FROM categoria WHERE id_categoria = :id')->execute(['id' => $idCategoria]);
			registrarLog($pdo, 'EXCLUSAO_CATEGORIA', 'categoria', $idCategoria, $categoriaAtual, null);
			$_SESSION['mensagem'] = 'Categoria excluída com sucesso.';
			$_SESSION['tipo_mensagem'] = 'success';
			header('Location: /public/categorias.php');
			exit;
		}

		throw new RuntimeException('Ação inválida.');
	} catch (Throwable $e) {
		$_SESSION['mensagem'] = $e->getMessage();
		$_SESSION['tipo_mensagem'] = 'danger';
		header('Location: /public/categorias.php');
		exit;
	}
}

$mensagem = $_SESSION['mensagem'] ?? null;
$tipoMensagem = $_SESSION['tipo_mensagem'] ?? 'success';
unset($_SESSION['mensagem'], $_SESSION['tipo_mensagem']);

$categorias = $pdo->query("SELECT c.id_categoria, c.nome, c.descricao, (SELECT COUNT(*) FROM livro WHERE id_categoria = c.id_categoria) AS qtd_livros FROM categoria c ORDER BY c.nome")->fetchAll();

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
		<h1 class="h3 mb-1">Categorias</h1>
		<p class="text-secondary mb-0">Cadastro simples com proteção contra exclusão de vínculos.</p>
	</div>
	<button class="btn btn-primary" type="button" id="btnNovaCategoria" data-bs-toggle="modal" data-bs-target="#modalCategoria">
		<i class="bi bi-tags me-1"></i>Nova categoria
	</button>
</div>

<div class="card shadow-sm">
	<div class="card-body">
		<div class="table-responsive">
			<table id="tabelaCategorias" class="table table-striped table-hover align-middle w-100">
				<thead>
					<tr><th>ID</th><th>Nome</th><th>Descrição</th><th>Qtd de Livros</th><th>Ações</th></tr>
				</thead>
				<tbody>
					<?php foreach ($categorias as $categoria): ?>
						<?php $categoriaData = ['id_categoria' => (int) $categoria['id_categoria'], 'nome' => $categoria['nome'], 'descricao' => $categoria['descricao']]; ?>
						<tr>
							<td><?= (int) $categoria['id_categoria'] ?></td>
							<td><?= htmlspecialchars($categoria['nome'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars((string) $categoria['descricao'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= (int) $categoria['qtd_livros'] ?></td>
							<td>
								<div class="btn-group btn-group-sm" role="group">
									<button type="button" class="btn btn-outline-primary btn-editar-categoria" data-categoria="<?= htmlspecialchars(json_encode($categoriaData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" data-bs-toggle="modal" data-bs-target="#modalCategoria"><i class="bi bi-pencil-square"></i></button>
									<form method="post" class="d-inline" onsubmit="return confirm('Excluir esta categoria?')">
										<input type="hidden" name="acao" value="excluir">
										<input type="hidden" name="id_categoria" value="<?= (int) $categoria['id_categoria'] ?>">
										<button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash"></i></button>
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

<div class="modal fade" id="modalCategoria" tabindex="-1" aria-labelledby="modalCategoriaLabel" aria-hidden="true">
	<div class="modal-dialog modal-lg modal-dialog-scrollable">
		<div class="modal-content">
			<form method="post" id="formCategoria" class="needs-validation" novalidate>
				<div class="modal-header">
					<h5 class="modal-title" id="modalCategoriaLabel">Nova categoria</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
				</div>
				<div class="modal-body">
					<input type="hidden" name="acao" id="acaoCategoria" value="criar">
					<input type="hidden" name="id_categoria" id="idCategoria" value="">
					<div class="row g-3">
						<div class="col-12"><label for="nomeCategoria" class="form-label">Nome</label><input type="text" class="form-control" id="nomeCategoria" name="nome" required></div>
						<div class="col-12"><label for="descricaoCategoria" class="form-label">Descrição</label><textarea class="form-control" id="descricaoCategoria" name="descricao" rows="4"></textarea></div>
					</div>
				</div>
				<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Salvar</button></div>
			</form>
		</div>
	</div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
	$('#tabelaCategorias').DataTable({ language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/pt-BR.json' }, pageLength: 10, order: [[1, 'asc']] });

	const formCategoria = document.getElementById('formCategoria');
	const acaoCategoria = document.getElementById('acaoCategoria');
	const idCategoria = document.getElementById('idCategoria');
	const nomeCategoria = document.getElementById('nomeCategoria');
	const descricaoCategoria = document.getElementById('descricaoCategoria');
	const modalCategoria = document.getElementById('modalCategoria');
	const modalCategoriaLabel = document.getElementById('modalCategoriaLabel');

	const resetForm = () => {
		formCategoria.reset();
		formCategoria.classList.remove('was-validated');
		acaoCategoria.value = 'criar';
		idCategoria.value = '';
		modalCategoriaLabel.textContent = 'Nova categoria';
	};

	document.getElementById('btnNovaCategoria').addEventListener('click', resetForm);

	document.querySelectorAll('.btn-editar-categoria').forEach((button) => {
		button.addEventListener('click', () => {
			const categoria = JSON.parse(button.dataset.categoria);
			acaoCategoria.value = 'editar';
			idCategoria.value = categoria.id_categoria;
			nomeCategoria.value = categoria.nome || '';
			descricaoCategoria.value = categoria.descricao || '';
			modalCategoriaLabel.textContent = `Editar categoria #${categoria.id_categoria}`;
		});
	});

	modalCategoria.addEventListener('hidden.bs.modal', resetForm);

	formCategoria.addEventListener('submit', (event) => {
		if (!formCategoria.checkValidity()) {
			event.preventDefault();
			event.stopPropagation();
		}
		formCategoria.classList.add('was-validated');
	});
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>