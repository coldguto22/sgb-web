<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = getPDO();
$titulo_pagina = 'Livros';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$acao = (string) ($_POST['acao'] ?? '');
	$idLivro = (int) ($_POST['id_livro'] ?? 0);

	try {
		$titulo = trim((string) ($_POST['titulo'] ?? ''));
		$isbn = trim((string) ($_POST['isbn'] ?? ''));
		$anoPublicacao = trim((string) ($_POST['ano_publicacao'] ?? ''));
		$editora = trim((string) ($_POST['editora'] ?? ''));
		$quantidadeTotal = (int) ($_POST['quantidade_total'] ?? 1);
		$idCategoria = (int) ($_POST['id_categoria'] ?? 0);
		$autores = array_values(array_filter(array_map('intval', $_POST['autores'] ?? [])));

		if ($titulo === '') {
			throw new RuntimeException('O título é obrigatório.');
		}

		if ($quantidadeTotal < 1) {
			throw new RuntimeException('A quantidade total deve ser pelo menos 1.');
		}

		if (empty($autores)) {
			throw new RuntimeException('Selecione ao menos um autor.');
		}

		$isbn = $isbn !== '' ? $isbn : null;
		$anoPublicacao = $anoPublicacao !== '' ? (int) $anoPublicacao : null;
		$idCategoria = $idCategoria > 0 ? $idCategoria : null;

		if ($acao === 'criar') {
			$pdo->beginTransaction();

			$stmt = $pdo->prepare('INSERT INTO livro (titulo, isbn, ano_publicacao, editora, quantidade_total, quantidade_disponivel, id_categoria) VALUES (:titulo, :isbn, :ano_publicacao, :editora, :quantidade_total, :quantidade_disponivel, :id_categoria)');
			$stmt->execute([
				'titulo' => $titulo,
				'isbn' => $isbn,
				'ano_publicacao' => $anoPublicacao,
				'editora' => $editora !== '' ? $editora : null,
				'quantidade_total' => $quantidadeTotal,
				'quantidade_disponivel' => $quantidadeTotal,
				'id_categoria' => $idCategoria,
			]);

			$novoId = (int) $pdo->lastInsertId();
			$stmtLivroAutor = $pdo->prepare('INSERT INTO livro_autor (id_livro, id_autor) VALUES (:id_livro, :id_autor)');

			foreach ($autores as $idAutor) {
				$stmtLivroAutor->execute([
					'id_livro' => $novoId,
					'id_autor' => $idAutor,
				]);
			}

			registrarLog($pdo, 'CADASTRO_LIVRO', 'livro', $novoId, null, [
				'titulo' => $titulo,
				'isbn' => $isbn,
				'ano_publicacao' => $anoPublicacao,
				'editora' => $editora,
				'quantidade_total' => $quantidadeTotal,
				'id_categoria' => $idCategoria,
				'autores' => $autores,
			]);

			$pdo->commit();
			$_SESSION['mensagem'] = 'Livro cadastrado com sucesso.';
			$_SESSION['tipo_mensagem'] = 'success';
			header('Location: /public/livros.php');
			exit;
		}

		if ($acao === 'editar') {
			$stmtAtual = $pdo->prepare('SELECT * FROM livro WHERE id_livro = :id LIMIT 1');
			$stmtAtual->execute(['id' => $idLivro]);
			$livroAtual = $stmtAtual->fetch();

			if (!$livroAtual) {
				throw new RuntimeException('Livro não encontrado.');
			}

			$pdo->beginTransaction();

			$quantidadeDisponivel = min((int) $livroAtual['quantidade_disponivel'], $quantidadeTotal);
			$stmt = $pdo->prepare('UPDATE livro SET titulo = :titulo, isbn = :isbn, ano_publicacao = :ano_publicacao, editora = :editora, quantidade_total = :quantidade_total, quantidade_disponivel = :quantidade_disponivel, id_categoria = :id_categoria WHERE id_livro = :id');
			$stmt->execute([
				'titulo' => $titulo,
				'isbn' => $isbn,
				'ano_publicacao' => $anoPublicacao,
				'editora' => $editora !== '' ? $editora : null,
				'quantidade_total' => $quantidadeTotal,
				'quantidade_disponivel' => $quantidadeDisponivel,
				'id_categoria' => $idCategoria,
				'id' => $idLivro,
			]);

			$pdo->prepare('DELETE FROM livro_autor WHERE id_livro = :id')->execute(['id' => $idLivro]);
			$stmtLivroAutor = $pdo->prepare('INSERT INTO livro_autor (id_livro, id_autor) VALUES (:id_livro, :id_autor)');

			foreach ($autores as $idAutor) {
				$stmtLivroAutor->execute([
					'id_livro' => $idLivro,
					'id_autor' => $idAutor,
				]);
			}

			registrarLog($pdo, 'ATUALIZACAO_LIVRO', 'livro', $idLivro, $livroAtual, [
				'titulo' => $titulo,
				'isbn' => $isbn,
				'ano_publicacao' => $anoPublicacao,
				'editora' => $editora,
				'quantidade_total' => $quantidadeTotal,
				'id_categoria' => $idCategoria,
				'autores' => $autores,
			]);

			$pdo->commit();
			$_SESSION['mensagem'] = 'Livro atualizado com sucesso.';
			$_SESSION['tipo_mensagem'] = 'success';
			header('Location: /public/livros.php');
			exit;
		}

		if ($acao === 'excluir') {
			$stmtAtual = $pdo->prepare('SELECT * FROM livro WHERE id_livro = :id LIMIT 1');
			$stmtAtual->execute(['id' => $idLivro]);
			$livroAtual = $stmtAtual->fetch();

			if (!$livroAtual) {
				throw new RuntimeException('Livro não encontrado.');
			}

			$stmtEmprestimos = $pdo->prepare("SELECT COUNT(*) FROM emprestimo WHERE id_livro = :id AND status IN ('Ativo', 'Atrasado')");
			$stmtEmprestimos->execute(['id' => $idLivro]);
			if ((int) $stmtEmprestimos->fetchColumn() > 0) {
				throw new RuntimeException('Livro possui empréstimos ativos.');
			}

			$pdo->beginTransaction();
			$pdo->prepare('DELETE FROM livro WHERE id_livro = :id')->execute(['id' => $idLivro]);

			registrarLog($pdo, 'EXCLUSAO_LIVRO', 'livro', $idLivro, $livroAtual, null);

			$pdo->commit();
			$_SESSION['mensagem'] = 'Livro excluído com sucesso.';
			$_SESSION['tipo_mensagem'] = 'success';
			header('Location: /public/livros.php');
			exit;
		}

		throw new RuntimeException('Ação inválida.');
	} catch (Throwable $e) {
		if ($pdo->inTransaction()) {
			$pdo->rollBack();
		}

		$_SESSION['mensagem'] = $e->getMessage();
		$_SESSION['tipo_mensagem'] = 'danger';
		header('Location: /public/livros.php');
		exit;
	}
}

$mensagem = $_SESSION['mensagem'] ?? null;
$tipoMensagem = $_SESSION['tipo_mensagem'] ?? 'success';
unset($_SESSION['mensagem'], $_SESSION['tipo_mensagem']);

$categorias = $pdo->query('SELECT id_categoria, nome FROM categoria ORDER BY nome')->fetchAll();
$autores = $pdo->query('SELECT id_autor, nome FROM autor ORDER BY nome')->fetchAll();

$stmtLivros = $pdo->query("SELECT l.id_livro, l.titulo, l.isbn, l.ano_publicacao, l.editora, l.quantidade_total, l.quantidade_disponivel, l.id_categoria, c.nome AS categoria_nome, COALESCE((SELECT GROUP_CONCAT(DISTINCT a.nome ORDER BY a.nome SEPARATOR ', ') FROM livro_autor la INNER JOIN autor a ON a.id_autor = la.id_autor WHERE la.id_livro = l.id_livro), 'Sem autores') AS autores FROM livro l LEFT JOIN categoria c ON c.id_categoria = l.id_categoria ORDER BY l.titulo");
$livros = $stmtLivros->fetchAll();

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
		<h1 class="h3 mb-1">Livros</h1>
		<p class="text-secondary mb-0">Cadastro, edição, exclusão e busca por localização.</p>
	</div>
	<button class="btn btn-primary" type="button" id="btnNovoLivro" data-bs-toggle="modal" data-bs-target="#modalLivro">
		<i class="bi bi-plus-lg me-1"></i>Novo livro
	</button>
</div>

<div class="card shadow-sm mb-4">
	<div class="card-body">
		<label for="buscaLocalizacao" class="form-label fw-semibold">Buscar por localização</label>
		<input type="text" class="form-control" id="buscaLocalizacao" placeholder="Digite título ou ISBN para localizar o livro na biblioteca">
		<div id="resultadoLocalizacao" class="mt-3"></div>
	</div>
</div>

<div class="card shadow-sm">
	<div class="card-body">
		<div class="table-responsive">
			<table id="tabelaLivros" class="table table-striped table-hover align-middle w-100">
				<thead>
					<tr>
						<th>ID</th>
						<th>Capa</th>
						<th>Título</th>
						<th>Autores</th>
						<th>Categoria</th>
						<th>Disponível/Total</th>
						<th>Status</th>
						<th>Ações</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($livros as $livro): ?>
						<?php
						$livroData = [
							'id_livro' => (int) $livro['id_livro'],
							'titulo' => $livro['titulo'],
							'isbn' => $livro['isbn'],
							'ano_publicacao' => $livro['ano_publicacao'],
							'editora' => $livro['editora'],
							'quantidade_total' => (int) $livro['quantidade_total'],
							'id_categoria' => $livro['id_categoria'] !== null ? (int) $livro['id_categoria'] : '',
							'autores' => array_map('intval', array_filter(array_map('trim', explode(',', (string) $livro['autores'])))),
						];
						$isbnImagem = !empty($livro['isbn']) ? htmlspecialchars((string) $livro['isbn'], ENT_QUOTES, 'UTF-8') : '';
						$capaUrl = $isbnImagem !== '' ? 'https://covers.openlibrary.org/b/isbn/' . $isbnImagem . '-S.jpg' : '/assets/img/sem_capa.png';
						$statusDisponibilidade = ((int) $livro['quantidade_disponivel'] > 0) ? 'Disponível' : 'Esgotado';
						$statusClasse = ((int) $livro['quantidade_disponivel'] > 0) ? 'success' : 'danger';
						?>
						<tr>
							<td><?= (int) $livro['id_livro'] ?></td>
							<td>
								<img src="<?= $capaUrl ?>" alt="Capa do livro" width="40" height="60" class="rounded border"
									 onerror="this.src='/assets/img/sem_capa.png'">
							</td>
							<td><?= htmlspecialchars($livro['titulo'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars((string) $livro['autores'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars((string) ($livro['categoria_nome'] ?? 'Sem categoria'), ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= (int) $livro['quantidade_disponivel'] ?>/<?= (int) $livro['quantidade_total'] ?></td>
							<td><span class="badge text-bg-<?= $statusClasse ?>"><?= $statusDisponibilidade ?></span></td>
							<td>
								<div class="btn-group btn-group-sm" role="group">
									<button type="button" class="btn btn-outline-primary btn-editar-livro" data-livro="<?= htmlspecialchars(json_encode($livroData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>" data-bs-toggle="modal" data-bs-target="#modalLivro">
										<i class="bi bi-pencil-square"></i>
									</button>
									<form method="post" class="d-inline" onsubmit="return confirm('Excluir este livro?')">
										<input type="hidden" name="acao" value="excluir">
										<input type="hidden" name="id_livro" value="<?= (int) $livro['id_livro'] ?>">
										<button type="submit" class="btn btn-outline-danger">
											<i class="bi bi-trash"></i>
										</button>
									</form>
									<button type="button" class="btn btn-outline-secondary btn-ver-localizacao" data-termo="<?= htmlspecialchars($livro['isbn'] ?: $livro['titulo'], ENT_QUOTES, 'UTF-8') ?>">
										<i class="bi bi-geo-alt"></i>
									</button>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<div class="modal fade" id="modalLivro" tabindex="-1" aria-labelledby="modalLivroLabel" aria-hidden="true">
	<div class="modal-dialog modal-lg modal-dialog-scrollable">
		<div class="modal-content">
			<form method="post" id="formLivro" class="needs-validation" novalidate>
				<div class="modal-header">
					<h5 class="modal-title" id="modalLivroLabel">Novo livro</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
				</div>
				<div class="modal-body">
					<input type="hidden" name="acao" id="acaoLivro" value="criar">
					<input type="hidden" name="id_livro" id="idLivro" value="">

					<div class="row g-3">
						<div class="col-12">
							<label for="titulo" class="form-label">Título</label>
							<input type="text" class="form-control" id="titulo" name="titulo" required>
						</div>
						<div class="col-12 col-md-4">
							<label for="isbn" class="form-label">ISBN</label>
							<input type="text" class="form-control" id="isbn" name="isbn" maxlength="13">
						</div>
						<div class="col-12 col-md-4">
							<label for="ano_publicacao" class="form-label">Ano de publicação</label>
							<input type="number" class="form-control" id="ano_publicacao" name="ano_publicacao" min="1000" max="9999">
						</div>
						<div class="col-12 col-md-4">
							<label for="quantidade_total" class="form-label">Quantidade total</label>
							<input type="number" class="form-control" id="quantidade_total" name="quantidade_total" min="1" value="1" required>
						</div>
						<div class="col-12 col-md-6">
							<label for="editora" class="form-label">Editora</label>
							<input type="text" class="form-control" id="editora" name="editora">
						</div>
						<div class="col-12 col-md-6">
							<label for="id_categoria" class="form-label">Categoria</label>
							<select class="form-select" id="id_categoria" name="id_categoria">
								<option value="">Sem categoria</option>
								<?php foreach ($categorias as $categoria): ?>
									<option value="<?= (int) $categoria['id_categoria'] ?>"><?= htmlspecialchars($categoria['nome'], ENT_QUOTES, 'UTF-8') ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="col-12">
							<label for="autores" class="form-label">Autores</label>
							<select class="form-select" id="autores" name="autores[]" multiple size="5" required>
								<?php foreach ($autores as $autor): ?>
									<option value="<?= (int) $autor['id_autor'] ?>"><?= htmlspecialchars($autor['nome'], ENT_QUOTES, 'UTF-8') ?></option>
								<?php endforeach; ?>
							</select>
							<div class="form-text">Segure Ctrl ou Cmd para selecionar múltiplos autores.</div>
						</div>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
					<button type="submit" class="btn btn-primary">Salvar</button>
				</div>
			</form>
		</div>
	</div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
	$('#tabelaLivros').DataTable({
		language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/pt-BR.json' },
		pageLength: 10,
		order: [[2, 'asc']]
	});

	const modalLivro = document.getElementById('modalLivro');
	const formLivro = document.getElementById('formLivro');
	const acaoLivro = document.getElementById('acaoLivro');
	const idLivro = document.getElementById('idLivro');
	const titulo = document.getElementById('titulo');
	const isbn = document.getElementById('isbn');
	const anoPublicacao = document.getElementById('ano_publicacao');
	const editora = document.getElementById('editora');
	const quantidadeTotal = document.getElementById('quantidade_total');
	const idCategoria = document.getElementById('id_categoria');
	const autoresSelect = document.getElementById('autores');
	const resultadoLocalizacao = document.getElementById('resultadoLocalizacao');
	const buscaLocalizacao = document.getElementById('buscaLocalizacao');
	const modalTitle = document.getElementById('modalLivroLabel');

	const limparFormulario = () => {
		formLivro.reset();
		formLivro.classList.remove('was-validated');
		acaoLivro.value = 'criar';
		idLivro.value = '';
		modalTitle.textContent = 'Novo livro';
		quantidadeTotal.value = 1;
		Array.from(autoresSelect.options).forEach((option) => { option.selected = false; });
	};

	document.getElementById('btnNovoLivro').addEventListener('click', limparFormulario);

	document.querySelectorAll('.btn-editar-livro').forEach((button) => {
		button.addEventListener('click', () => {
			const livro = JSON.parse(button.dataset.livro);
			acaoLivro.value = 'editar';
			idLivro.value = livro.id_livro;
			titulo.value = livro.titulo || '';
			isbn.value = livro.isbn || '';
			anoPublicacao.value = livro.ano_publicacao || '';
			editora.value = livro.editora || '';
			quantidadeTotal.value = livro.quantidade_total || 1;
			idCategoria.value = livro.id_categoria || '';
			modalTitle.textContent = `Editar livro #${livro.id_livro}`;

			const selecionados = Array.isArray(livro.autores) ? livro.autores.map(String) : [];
			Array.from(autoresSelect.options).forEach((option) => {
				option.selected = selecionados.includes(option.value);
			});
		});
	});

	isbn.addEventListener('blur', async () => {
		const valor = isbn.value.replace(/\D/g, '');
		if (!valor) {
			return;
		}

		try {
			const resposta = await fetch(`/api/openlibrary.php?isbn=${encodeURIComponent(valor)}`);
			const dados = await resposta.json();

			if (dados.erro) {
				return;
			}

			if (dados.titulo && (!titulo.value || acaoLivro.value === 'criar')) {
				titulo.value = dados.titulo;
			}

			if (Array.isArray(dados.autores) && dados.autores.length && acaoLivro.value === 'criar') {
				const autoresExtraidos = dados.autores.map((nomeAutor) => nomeAutor.toLowerCase());
				Array.from(autoresSelect.options).forEach((option) => {
					if (autoresExtraidos.some((nomeAutor) => option.textContent.toLowerCase().includes(nomeAutor))) {
						option.selected = true;
					}
				});
			}
		} catch (error) {
			console.error(error);
		}
	});

	const mostrarLocalizacao = async (termo) => {
		if (!termo) {
			resultadoLocalizacao.innerHTML = '';
			return;
		}

		resultadoLocalizacao.innerHTML = '<div class="text-secondary">Buscando localização...</div>';

		try {
			const resposta = await fetch(`/api/localizacao.php?q=${encodeURIComponent(termo)}`);
			const dados = await resposta.json();
			const registros = Array.isArray(dados.data) ? dados.data : [];

			if (!registros.length) {
				resultadoLocalizacao.innerHTML = '<div class="alert alert-warning mb-0">Nenhuma localização encontrada.</div>';
				return;
			}

			resultadoLocalizacao.innerHTML = registros.map((item) => `
				<div class="card border-0 bg-body-tertiary mb-2">
					<div class="card-body py-3">
						<div class="d-flex flex-column flex-md-row justify-content-between gap-2">
							<div>
								<div class="fw-semibold">${item.titulo ?? ''}</div>
								<div class="text-secondary small">${item.autores ?? ''}</div>
							</div>
							<div class="text-md-end">
								<span class="badge text-bg-primary mb-2">Localização</span>
								<div class="small">${item.unidade ?? ''} • ${item.andar ?? ''} • ${item.estante ?? ''}</div>
							</div>
						</div>
					</div>
				</div>
			`).join('');
		} catch (error) {
			resultadoLocalizacao.innerHTML = '<div class="alert alert-danger mb-0">Falha ao buscar localização.</div>';
		}
	};

	let timerBusca = null;
	buscaLocalizacao.addEventListener('input', () => {
		clearTimeout(timerBusca);
		timerBusca = setTimeout(() => mostrarLocalizacao(buscaLocalizacao.value.trim()), 350);
	});

	document.querySelectorAll('.btn-ver-localizacao').forEach((button) => {
		button.addEventListener('click', () => {
			buscaLocalizacao.value = button.dataset.termo || '';
			mostrarLocalizacao(buscaLocalizacao.value.trim());
			buscaLocalizacao.scrollIntoView({ behavior: 'smooth', block: 'center' });
		});
	});

	modalLivro.addEventListener('hidden.bs.modal', limparFormulario);

	formLivro.addEventListener('submit', (event) => {
		if (!formLivro.checkValidity()) {
			event.preventDefault();
			event.stopPropagation();
		}
		formLivro.classList.add('was-validated');
	});
});
</script>