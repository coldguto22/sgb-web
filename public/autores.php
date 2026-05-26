<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$acao = (string) ($_POST['acao'] ?? '');
	$idAutor = (int) ($_POST['id_autor'] ?? 0);

	try {
		$nome = trim((string) ($_POST['nome'] ?? ''));
		$nacionalidade = trim((string) ($_POST['nacionalidade'] ?? ''));

		if ($acao === 'criar' || $acao === 'editar') {
			if ($nome === '') {
				throw new RuntimeException('O nome é obrigatório.');
			}

			if ($acao === 'criar') {
				$stmt = $pdo->prepare('INSERT INTO autor (nome, nacionalidade) VALUES (:nome, :nacionalidade)');
				$stmt->execute(['nome' => $nome, 'nacionalidade' => $nacionalidade !== '' ? $nacionalidade : null]);
				$novoId = (int) $pdo->lastInsertId();
				registrarLog($pdo, 'CADASTRO_AUTOR', 'autor', $novoId, null, ['nome' => $nome, 'nacionalidade' => $nacionalidade]);
				$_SESSION['mensagem'] = 'Autor cadastrado com sucesso.';
				$_SESSION['tipo_mensagem'] = 'success';
				header('Location: /public/autores.php');
				exit;
			}

			$stmtAtual = $pdo->prepare('SELECT * FROM autor WHERE id_autor = :id LIMIT 1');
			$stmtAtual->execute(['id' => $idAutor]);
			$autorAtual = $stmtAtual->fetch();
			if (!$autorAtual) {
				throw new RuntimeException('Autor não encontrado.');
			}

			$stmt = $pdo->prepare('UPDATE autor SET nome = :nome, nacionalidade = :nacionalidade WHERE id_autor = :id');
			$stmt->execute(['nome' => $nome, 'nacionalidade' => $nacionalidade !== '' ? $nacionalidade : null, 'id' => $idAutor]);
			registrarLog($pdo, 'ATUALIZACAO_AUTOR', 'autor', $idAutor, $autorAtual, ['nome' => $nome, 'nacionalidade' => $nacionalidade]);
			$_SESSION['mensagem'] = 'Autor atualizado com sucesso.';
			$_SESSION['tipo_mensagem'] = 'success';
			header('Location: /public/autores.php');
			exit;
		}

		if ($acao === 'excluir') {
			$stmtAtual = $pdo->prepare('SELECT * FROM autor WHERE id_autor = :id LIMIT 1');
			$stmtAtual->execute(['id' => $idAutor]);
			$autorAtual = $stmtAtual->fetch();

			if (!$autorAtual) {
				throw new RuntimeException('Autor não encontrado.');
			}

			$stmtLivros = $pdo->prepare('SELECT COUNT(*) FROM livro_autor WHERE id_autor = :id');
			$stmtLivros->execute(['id' => $idAutor]);
			if ((int) $stmtLivros->fetchColumn() > 0) {
				throw new RuntimeException('Autor possui livros vinculados.');
			}

			$pdo->prepare('DELETE FROM autor WHERE id_autor = :id')->execute(['id' => $idAutor]);
			registrarLog($pdo, 'EXCLUSAO_AUTOR', 'autor', $idAutor, $autorAtual, null);
			$_SESSION['mensagem'] = 'Autor excluído com sucesso.';
			$_SESSION['tipo_mensagem'] = 'success';
			header('Location: /public/autores.php');
			exit;
		}

		throw new RuntimeException('Ação inválida.');
	} catch (Throwable $e) {
		$_SESSION['mensagem'] = $e->getMessage();
		$_SESSION['tipo_mensagem'] = 'danger';
		header('Location: /public/autores.php');
		exit;
	}
}

$mensagem = $_SESSION['mensagem'] ?? null;
$tipoMensagem = $_SESSION['tipo_mensagem'] ?? 'success';
unset($_SESSION['mensagem'], $_SESSION['tipo_mensagem']);

$autores = $pdo->query("SELECT a.id_autor, a.nome, a.nacionalidade, (SELECT COUNT(*) FROM livro_autor WHERE id_autor = a.id_autor) AS qtd_livros FROM autor a ORDER BY a.nome")->fetchAll();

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
		<h1 class="h3 mb-1">Autores</h1>
		<p class="text-secondary mb-0">Cadastro com bloqueio de exclusão quando houver livros associados.</p>
	</div>
	<button class="btn btn-primary" type="button" id="btnNovoAutor" data-bs-toggle="modal" data-bs-target="#modalAutor">
		<i class="bi bi-person-vcard me-1"></i>Novo autor
	</button>
</div>

<div class="card shadow-sm">
	<div class="card-body">
		<div class="table-responsive">
			<table id="tabelaAutores" class="table table-striped table-hover align-middle w-100">
				<thead>
					<tr><th>ID</th><th>Nome</th><th>Nacionalidade</th><th>Qtd de Livros</th><th>Ações</th></tr>
				</thead>
				<tbody>
					<?php foreach ($autores as $autor): ?>
						<?php $autorData = ['id_autor' => (int) $autor['id_autor'], 'nome' => $autor['nome'], 'nacionalidade' => $autor['nacionalidade']]; ?>
						<tr>
							<td><?= (int) $autor['id_autor'] ?></td>
							<td><?= htmlspecialchars($autor['nome'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars((string) $autor['nacionalidade'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= (int) $autor['qtd_livros'] ?></td>
							<td>
								<div class="btn-group btn-group-sm" role="group">
									<button type="button" class="btn btn-outline-primary btn-editar-autor" data-autor="<?= htmlspecialchars(json_encode($autorData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" data-bs-toggle="modal" data-bs-target="#modalAutor"><i class="bi bi-pencil-square"></i></button>
									<form method="post" class="d-inline" onsubmit="return confirm('Excluir este autor?')">
										<input type="hidden" name="acao" value="excluir">
										<input type="hidden" name="id_autor" value="<?= (int) $autor['id_autor'] ?>">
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

<div class="modal fade" id="modalAutor" tabindex="-1" aria-labelledby="modalAutorLabel" aria-hidden="true">
	<div class="modal-dialog modal-lg modal-dialog-scrollable">
		<div class="modal-content">
			<form method="post" id="formAutor" class="needs-validation" novalidate>
				<div class="modal-header">
					<h5 class="modal-title" id="modalAutorLabel">Novo autor</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
				</div>
				<div class="modal-body">
					<input type="hidden" name="acao" id="acaoAutor" value="criar">
					<input type="hidden" name="id_autor" id="idAutor" value="">
					<div class="row g-3">
						<div class="col-12"><label for="nomeAutor" class="form-label">Nome</label><input type="text" class="form-control" id="nomeAutor" name="nome" required></div>
						<div class="col-12"><label for="nacionalidadeAutor" class="form-label">Nacionalidade</label><input type="text" class="form-control" id="nacionalidadeAutor" name="nacionalidade"></div>
					</div>
				</div>
				<div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary">Salvar</button></div>
			</form>
		</div>
	</div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
	$('#tabelaAutores').DataTable({ language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/pt-BR.json' }, pageLength: 10, order: [[1, 'asc']] });

	const formAutor = document.getElementById('formAutor');
	const acaoAutor = document.getElementById('acaoAutor');
	const idAutor = document.getElementById('idAutor');
	const nomeAutor = document.getElementById('nomeAutor');
	const nacionalidadeAutor = document.getElementById('nacionalidadeAutor');
	const modalAutor = document.getElementById('modalAutor');
	const modalAutorLabel = document.getElementById('modalAutorLabel');

	const resetForm = () => {
		formAutor.reset();
		formAutor.classList.remove('was-validated');
		acaoAutor.value = 'criar';
		idAutor.value = '';
		modalAutorLabel.textContent = 'Novo autor';
	};

	document.getElementById('btnNovoAutor').addEventListener('click', resetForm);

	document.querySelectorAll('.btn-editar-autor').forEach((button) => {
		button.addEventListener('click', () => {
			const autor = JSON.parse(button.dataset.autor);
			acaoAutor.value = 'editar';
			idAutor.value = autor.id_autor;
			nomeAutor.value = autor.nome || '';
			nacionalidadeAutor.value = autor.nacionalidade || '';
			modalAutorLabel.textContent = `Editar autor #${autor.id_autor}`;
		});
	});

	modalAutor.addEventListener('hidden.bs.modal', resetForm);

	formAutor.addEventListener('submit', (event) => {
		if (!formAutor.checkValidity()) {
			event.preventDefault();
			event.stopPropagation();
		}
		formAutor.classList.add('was-validated');
	});
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>