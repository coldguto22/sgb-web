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
$titulo_pagina = 'Unidades, Andares e Estantes';

$ufs = [
	'AC' => 'Acre',
	'AL' => 'Alagoas',
	'AP' => 'Amapá',
	'AM' => 'Amazonas',
	'BA' => 'Bahia',
	'CE' => 'Ceará',
	'DF' => 'Distrito Federal',
	'ES' => 'Espírito Santo',
	'GO' => 'Goiás',
	'MA' => 'Maranhão',
	'MT' => 'Mato Grosso',
	'MS' => 'Mato Grosso do Sul',
	'MG' => 'Minas Gerais',
	'PA' => 'Pará',
	'PB' => 'Paraíba',
	'PR' => 'Paraná',
	'PE' => 'Pernambuco',
	'PI' => 'Piauí',
	'RJ' => 'Rio de Janeiro',
	'RN' => 'Rio Grande do Norte',
	'RS' => 'Rio Grande do Sul',
	'RO' => 'Rondônia',
	'RR' => 'Roraima',
	'SC' => 'Santa Catarina',
	'SP' => 'São Paulo',
	'SE' => 'Sergipe',
	'TO' => 'Tocantins',
];

$tiposEstante = ['Padrão', 'Prateleira Dupla', 'Prateleira Especial'];

function sgp_str(?string $valor): string
{
	return trim((string) $valor);
}

function sgp_validar_uf(string $uf, array $ufs): string
{
	$uf = strtoupper(trim($uf));
	if (!array_key_exists($uf, $ufs)) {
		throw new RuntimeException('UF inválida.');
	}

	return $uf;
}

function sgp_validar_cep(string $cep): ?string
{
	$cep = preg_replace('/\D+/', '', $cep);
	if ($cep === '') {
		return null;
	}

	if (strlen($cep) !== 8) {
		throw new RuntimeException('CEP inválido.');
	}

	return substr($cep, 0, 5) . '-' . substr($cep, 5, 3);
}

function sgp_validar_decimal(string $valor, string $campo): ?float
{
	$valor = trim($valor);
	if ($valor === '') {
		return null;
	}

	if (filter_var($valor, FILTER_VALIDATE_FLOAT) === false) {
		throw new RuntimeException('O campo ' . $campo . ' deve conter um valor decimal válido.');
	}

	return (float) $valor;
}

function sgp_validar_inteiro(string $valor, string $campo, bool $permitirZero = false): int
{
	$valor = trim($valor);
	if ($valor === '' || filter_var($valor, FILTER_VALIDATE_INT) === false) {
		throw new RuntimeException('O campo ' . $campo . ' deve conter um número inteiro válido.');
	}

	$inteiro = (int) $valor;
	if ($permitirZero) {
		if ($inteiro < 0) {
			throw new RuntimeException('O campo ' . $campo . ' não pode ser negativo.');
		}
	} elseif ($inteiro <= 0) {
		throw new RuntimeException('O campo ' . $campo . ' deve ser maior que zero.');
	}

	return $inteiro;
}

function sgp_payload(array $dados): string
{
	return htmlspecialchars(json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
}

$focoUnidade = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$acao = (string) ($_POST['acao'] ?? '');

	try {
		switch ($acao) {
			case 'salvar_unidade':
				$idUnidade = (int) ($_POST['id_unidade'] ?? 0);
				$nome = sgp_str($_POST['nome'] ?? '');
				$endereco = sgp_str($_POST['endereco'] ?? '');
				$cidade = sgp_str($_POST['cidade'] ?? '');
				$uf = sgp_validar_uf((string) ($_POST['uf'] ?? ''), $ufs);
				$cep = sgp_validar_cep((string) ($_POST['cep'] ?? ''));
				$telefone = sgp_str($_POST['telefone'] ?? '');
				$horario = sgp_str($_POST['horario_funcionamento'] ?? '');
				$status = (string) ($_POST['status'] ?? 'Ativa');
				$latitude = sgp_validar_decimal((string) ($_POST['latitude'] ?? ''), 'latitude');
				$longitude = sgp_validar_decimal((string) ($_POST['longitude'] ?? ''), 'longitude');

				if ($nome === '' || $endereco === '' || $cidade === '' || $horario === '') {
					throw new RuntimeException('Preencha os campos obrigatórios da unidade.');
				}

				if (!in_array($status, ['Ativa', 'Inativa'], true)) {
					throw new RuntimeException('Status de unidade inválido.');
				}

				$dadosNovos = [
					'nome' => $nome,
					'endereco' => $endereco,
					'cidade' => $cidade,
					'uf' => $uf,
					'cep' => $cep,
					'latitude' => $latitude,
					'longitude' => $longitude,
					'telefone' => $telefone !== '' ? $telefone : null,
					'horario_funcionamento' => $horario,
					'status' => $status,
				];

				$pdo->beginTransaction();

				if ($idUnidade > 0) {
					$stmtAtual = $pdo->prepare('SELECT * FROM unidade WHERE id_unidade = :id LIMIT 1');
					$stmtAtual->execute(['id' => $idUnidade]);
					$unidadeAtual = $stmtAtual->fetch(PDO::FETCH_ASSOC);

					if (!$unidadeAtual) {
						throw new RuntimeException('Unidade não encontrada.');
					}

					$stmt = $pdo->prepare('UPDATE unidade SET nome = :nome, endereco = :endereco, cidade = :cidade, uf = :uf, cep = :cep, latitude = :latitude, longitude = :longitude, telefone = :telefone, horario_funcionamento = :horario_funcionamento, status = :status WHERE id_unidade = :id');
					$stmt->execute([
						'nome' => $nome,
						'endereco' => $endereco,
						'cidade' => $cidade,
						'uf' => $uf,
						'cep' => $cep,
						'latitude' => $latitude,
						'longitude' => $longitude,
						'telefone' => $telefone !== '' ? $telefone : null,
						'horario_funcionamento' => $horario,
						'status' => $status,
						'id' => $idUnidade,
					]);

					registrarLog($pdo, 'ATUALIZACAO_UNIDADE', 'unidade', $idUnidade, $unidadeAtual, $dadosNovos);
					$focoUnidade = $idUnidade;
					$_SESSION['mensagem'] = 'Unidade atualizada com sucesso.';
				} else {
					$stmt = $pdo->prepare('INSERT INTO unidade (nome, endereco, cidade, uf, cep, latitude, longitude, telefone, horario_funcionamento, status) VALUES (:nome, :endereco, :cidade, :uf, :cep, :latitude, :longitude, :telefone, :horario_funcionamento, :status)');
					$stmt->execute([
						'nome' => $nome,
						'endereco' => $endereco,
						'cidade' => $cidade,
						'uf' => $uf,
						'cep' => $cep,
						'latitude' => $latitude,
						'longitude' => $longitude,
						'telefone' => $telefone !== '' ? $telefone : null,
						'horario_funcionamento' => $horario,
						'status' => $status,
					]);

					$idUnidade = (int) $pdo->lastInsertId();
					registrarLog($pdo, 'CADASTRO_UNIDADE', 'unidade', $idUnidade, null, $dadosNovos);
					$focoUnidade = $idUnidade;
					$_SESSION['mensagem'] = 'Unidade cadastrada com sucesso.';
				}

				$pdo->commit();
				$_SESSION['tipo_mensagem'] = 'success';
				$_SESSION['foco_unidade'] = $focoUnidade;
				header('Location: /public/unidades.php#unidade-' . $focoUnidade);
				exit;

			case 'alternar_status_unidade':
				$idUnidade = (int) ($_POST['id_unidade'] ?? 0);
				$stmtAtual = $pdo->prepare('SELECT * FROM unidade WHERE id_unidade = :id LIMIT 1');
				$stmtAtual->execute(['id' => $idUnidade]);
				$unidadeAtual = $stmtAtual->fetch(PDO::FETCH_ASSOC);

				if (!$unidadeAtual) {
					throw new RuntimeException('Unidade não encontrada.');
				}

				$novoStatus = ($unidadeAtual['status'] === 'Ativa') ? 'Inativa' : 'Ativa';
				$pdo->beginTransaction();
				$stmt = $pdo->prepare('UPDATE unidade SET status = :status WHERE id_unidade = :id');
				$stmt->execute(['status' => $novoStatus, 'id' => $idUnidade]);
				registrarLog($pdo, 'ATUALIZACAO_UNIDADE', 'unidade', $idUnidade, $unidadeAtual, ['status' => $novoStatus]);
				$pdo->commit();
				$_SESSION['mensagem'] = 'Status da unidade atualizado.';
				$_SESSION['tipo_mensagem'] = 'success';
				$_SESSION['foco_unidade'] = $idUnidade;
				header('Location: /public/unidades.php#unidade-' . $idUnidade);
				exit;

			case 'salvar_andar':
				$idAndar = (int) ($_POST['id_andar'] ?? 0);
				$idUnidade = (int) ($_POST['id_unidade'] ?? 0);
				$numeroAndar = sgp_validar_inteiro((string) ($_POST['numero_andar'] ?? ''), 'número do andar');
				$nomeAndar = sgp_str($_POST['nome_andar'] ?? '');
				$descricao = sgp_str($_POST['descricao'] ?? '');

				if ($idUnidade <= 0) {
					throw new RuntimeException('Selecione uma unidade válida.');
				}

				if ($nomeAndar === '') {
					throw new RuntimeException('Informe o nome do andar.');
				}

				$stmtUnidade = $pdo->prepare('SELECT id_unidade FROM unidade WHERE id_unidade = :id LIMIT 1');
				$stmtUnidade->execute(['id' => $idUnidade]);
				if (!$stmtUnidade->fetchColumn()) {
					throw new RuntimeException('Unidade não encontrada.');
				}

				$dadosNovos = [
					'id_unidade' => $idUnidade,
					'numero_andar' => $numeroAndar,
					'nome_andar' => $nomeAndar,
					'descricao' => $descricao,
				];

				$pdo->beginTransaction();
				if ($idAndar > 0) {
					$stmtAtual = $pdo->prepare('SELECT * FROM andar WHERE id_andar = :id LIMIT 1');
					$stmtAtual->execute(['id' => $idAndar]);
					$andarAtual = $stmtAtual->fetch(PDO::FETCH_ASSOC);

					if (!$andarAtual) {
						throw new RuntimeException('Andar não encontrado.');
					}

					$stmt = $pdo->prepare('UPDATE andar SET id_unidade = :id_unidade, numero_andar = :numero_andar, nome_andar = :nome_andar, descricao = :descricao WHERE id_andar = :id');
					$stmt->execute([
						'id_unidade' => $idUnidade,
						'numero_andar' => $numeroAndar,
						'nome_andar' => $nomeAndar,
						'descricao' => $descricao !== '' ? $descricao : null,
						'id' => $idAndar,
					]);

					registrarLog($pdo, 'ATUALIZACAO_ANDAR', 'andar', $idAndar, $andarAtual, $dadosNovos);
					$focoUnidade = $idUnidade;
					$_SESSION['mensagem'] = 'Andar atualizado com sucesso.';
				} else {
					$stmt = $pdo->prepare('INSERT INTO andar (id_unidade, numero_andar, nome_andar, descricao) VALUES (:id_unidade, :numero_andar, :nome_andar, :descricao)');
					$stmt->execute([
						'id_unidade' => $idUnidade,
						'numero_andar' => $numeroAndar,
						'nome_andar' => $nomeAndar,
						'descricao' => $descricao !== '' ? $descricao : null,
					]);

					$idAndar = (int) $pdo->lastInsertId();
					registrarLog($pdo, 'CADASTRO_ANDAR', 'andar', $idAndar, null, $dadosNovos);
					$focoUnidade = $idUnidade;
					$_SESSION['mensagem'] = 'Andar cadastrado com sucesso.';
				}

				$pdo->commit();
				$_SESSION['tipo_mensagem'] = 'success';
				$_SESSION['foco_unidade'] = $focoUnidade;
				header('Location: /public/unidades.php#unidade-' . $focoUnidade);
				exit;

			case 'excluir_andar':
				$idAndar = (int) ($_POST['id_andar'] ?? 0);
				$stmtAtual = $pdo->prepare('SELECT a.*, u.id_unidade, u.nome AS unidade_nome FROM andar a INNER JOIN unidade u ON u.id_unidade = a.id_unidade WHERE a.id_andar = :id LIMIT 1');
				$stmtAtual->execute(['id' => $idAndar]);
				$andarAtual = $stmtAtual->fetch(PDO::FETCH_ASSOC);

				if (!$andarAtual) {
					throw new RuntimeException('Andar não encontrado.');
				}

				$stmtEstantes = $pdo->prepare('SELECT COUNT(*) FROM estante WHERE id_andar = :id');
				$stmtEstantes->execute(['id' => $idAndar]);
				if ((int) $stmtEstantes->fetchColumn() > 0) {
					throw new RuntimeException('Não é possível excluir um andar com estantes vinculadas.');
				}

				$pdo->beginTransaction();
				$pdo->prepare('DELETE FROM andar WHERE id_andar = :id')->execute(['id' => $idAndar]);
				registrarLog($pdo, 'EXCLUSAO_ANDAR', 'andar', $idAndar, $andarAtual, null);
				$pdo->commit();
				$_SESSION['mensagem'] = 'Andar excluído com sucesso.';
				$_SESSION['tipo_mensagem'] = 'success';
				$_SESSION['foco_unidade'] = (int) $andarAtual['id_unidade'];
				header('Location: /public/unidades.php#unidade-' . (int) $andarAtual['id_unidade']);
				exit;

			case 'salvar_estante':
				$idEstante = (int) ($_POST['id_estante'] ?? 0);
				$idAndar = (int) ($_POST['id_andar'] ?? 0);
				$codigo = sgp_str($_POST['codigo_estante'] ?? '');
				$descricao = sgp_str($_POST['descricao'] ?? '');
				$tipo = (string) ($_POST['tipo'] ?? 'Padrão');
				$coordenadaX = sgp_validar_inteiro((string) ($_POST['coordenada_x'] ?? '0'), 'coordenada X', true);
				$coordenadaY = sgp_validar_inteiro((string) ($_POST['coordenada_y'] ?? '0'), 'coordenada Y', true);
				$largura = sgp_validar_inteiro((string) ($_POST['largura'] ?? '80'), 'largura', true);
				$altura = sgp_validar_inteiro((string) ($_POST['altura'] ?? '40'), 'altura', true);

				if ($idAndar <= 0) {
					throw new RuntimeException('Selecione um andar válido.');
				}

				if ($codigo === '') {
					throw new RuntimeException('Informe o código da estante.');
				}

				if (!in_array($tipo, $tiposEstante, true)) {
					throw new RuntimeException('Tipo de estante inválido.');
				}

				$stmtAndar = $pdo->prepare('SELECT a.id_andar, a.id_unidade, u.nome AS unidade_nome FROM andar a INNER JOIN unidade u ON u.id_unidade = a.id_unidade WHERE a.id_andar = :id LIMIT 1');
				$stmtAndar->execute(['id' => $idAndar]);
				$andarAtual = $stmtAndar->fetch(PDO::FETCH_ASSOC);

				if (!$andarAtual) {
					throw new RuntimeException('Andar não encontrado.');
				}

				$dadosNovos = [
					'id_andar' => $idAndar,
					'codigo_estante' => $codigo,
					'descricao' => $descricao,
					'tipo' => $tipo,
					'coordenada_x' => $coordenadaX,
					'coordenada_y' => $coordenadaY,
					'largura' => $largura,
					'altura' => $altura,
				];

				$pdo->beginTransaction();
				if ($idEstante > 0) {
					$stmtAtual = $pdo->prepare('SELECT * FROM estante WHERE id_estante = :id LIMIT 1');
					$stmtAtual->execute(['id' => $idEstante]);
					$estanteAtual = $stmtAtual->fetch(PDO::FETCH_ASSOC);

					if (!$estanteAtual) {
						throw new RuntimeException('Estante não encontrada.');
					}

					$stmt = $pdo->prepare('UPDATE estante SET id_andar = :id_andar, codigo_estante = :codigo_estante, descricao = :descricao, tipo = :tipo, coordenada_x = :coordenada_x, coordenada_y = :coordenada_y, largura = :largura, altura = :altura WHERE id_estante = :id');
					$stmt->execute([
						'id_andar' => $idAndar,
						'codigo_estante' => $codigo,
						'descricao' => $descricao !== '' ? $descricao : null,
						'tipo' => $tipo,
						'coordenada_x' => $coordenadaX,
						'coordenada_y' => $coordenadaY,
						'largura' => $largura,
						'altura' => $altura,
						'id' => $idEstante,
					]);

					registrarLog($pdo, 'ATUALIZACAO_ESTANTE', 'estante', $idEstante, $estanteAtual, $dadosNovos);
					$focoUnidade = (int) $andarAtual['id_unidade'];
					$_SESSION['mensagem'] = 'Estante atualizada com sucesso.';
				} else {
					$stmt = $pdo->prepare('INSERT INTO estante (id_andar, codigo_estante, descricao, coordenada_x, coordenada_y, largura, altura, tipo) VALUES (:id_andar, :codigo_estante, :descricao, :coordenada_x, :coordenada_y, :largura, :altura, :tipo)');
					$stmt->execute([
						'id_andar' => $idAndar,
						'codigo_estante' => $codigo,
						'descricao' => $descricao !== '' ? $descricao : null,
						'coordenada_x' => $coordenadaX,
						'coordenada_y' => $coordenadaY,
						'largura' => $largura,
						'altura' => $altura,
						'tipo' => $tipo,
					]);

					$idEstante = (int) $pdo->lastInsertId();
					registrarLog($pdo, 'CADASTRO_ESTANTE', 'estante', $idEstante, null, $dadosNovos);
					$focoUnidade = (int) $andarAtual['id_unidade'];
					$_SESSION['mensagem'] = 'Estante cadastrada com sucesso.';
				}

				$pdo->commit();
				$_SESSION['tipo_mensagem'] = 'success';
				$_SESSION['foco_unidade'] = $focoUnidade;
				header('Location: /public/unidades.php#unidade-' . $focoUnidade);
				exit;

			case 'excluir_estante':
				$idEstante = (int) ($_POST['id_estante'] ?? 0);
				$stmtAtual = $pdo->prepare('SELECT e.*, a.id_unidade, a.numero_andar, a.nome_andar, u.nome AS unidade_nome FROM estante e INNER JOIN andar a ON a.id_andar = e.id_andar INNER JOIN unidade u ON u.id_unidade = a.id_unidade WHERE e.id_estante = :id LIMIT 1');
				$stmtAtual->execute(['id' => $idEstante]);
				$estanteAtual = $stmtAtual->fetch(PDO::FETCH_ASSOC);

				if (!$estanteAtual) {
					throw new RuntimeException('Estante não encontrada.');
				}

				$pdo->beginTransaction();
				$pdo->prepare('DELETE FROM estante WHERE id_estante = :id')->execute(['id' => $idEstante]);
				registrarLog($pdo, 'EXCLUSAO_ESTANTE', 'estante', $idEstante, $estanteAtual, null);
				$pdo->commit();
				$_SESSION['mensagem'] = 'Estante excluída com sucesso.';
				$_SESSION['tipo_mensagem'] = 'success';
				$_SESSION['foco_unidade'] = (int) $estanteAtual['id_unidade'];
				header('Location: /public/unidades.php#unidade-' . (int) $estanteAtual['id_unidade']);
				exit;

			case 'associar_livro':
				$idEstante = (int) ($_POST['id_estante'] ?? 0);
				$idLivro = (int) ($_POST['id_livro'] ?? 0);

				if ($idEstante <= 0 || $idLivro <= 0) {
					throw new RuntimeException('Selecione uma estante e um livro válidos.');
				}

				$stmtContexto = $pdo->prepare('SELECT e.id_estante, e.codigo_estante, a.id_unidade, a.numero_andar, a.nome_andar, u.nome AS unidade_nome FROM estante e INNER JOIN andar a ON a.id_andar = e.id_andar INNER JOIN unidade u ON u.id_unidade = a.id_unidade WHERE e.id_estante = :id LIMIT 1');
				$stmtContexto->execute(['id' => $idEstante]);
				$estanteAtual = $stmtContexto->fetch(PDO::FETCH_ASSOC);
				if (!$estanteAtual) {
					throw new RuntimeException('Estante não encontrada.');
				}

				$stmtLivro = $pdo->prepare('SELECT id_livro, titulo, isbn FROM livro WHERE id_livro = :id LIMIT 1');
				$stmtLivro->execute(['id' => $idLivro]);
				$livro = $stmtLivro->fetch(PDO::FETCH_ASSOC);
				if (!$livro) {
					throw new RuntimeException('Livro não encontrado.');
				}

				$stmtExiste = $pdo->prepare('SELECT 1 FROM livro_estante WHERE id_livro = :id_livro AND id_estante = :id_estante LIMIT 1');
				$stmtExiste->execute(['id_livro' => $idLivro, 'id_estante' => $idEstante]);
				if ($stmtExiste->fetchColumn()) {
					throw new RuntimeException('Este livro já está associado a esta estante.');
				}

				$pdo->beginTransaction();
				$pdo->prepare('INSERT INTO livro_estante (id_livro, id_estante) VALUES (:id_livro, :id_estante)')->execute(['id_livro' => $idLivro, 'id_estante' => $idEstante]);
				registrarLog($pdo, 'ASSOCIAR_LIVRO_ESTANTE', 'livro_estante', $idLivro, null, ['id_estante' => $idEstante, 'livro' => $livro]);
				$pdo->commit();
				$_SESSION['mensagem'] = 'Livro associado à estante com sucesso.';
				$_SESSION['tipo_mensagem'] = 'success';
				$_SESSION['foco_unidade'] = (int) $estanteAtual['id_unidade'];
				header('Location: /public/unidades.php#unidade-' . (int) $estanteAtual['id_unidade']);
				exit;

			case 'remover_livro_estante':
				$idEstante = (int) ($_POST['id_estante'] ?? 0);
				$idLivro = (int) ($_POST['id_livro'] ?? 0);

				$stmtContexto = $pdo->prepare('SELECT e.id_estante, e.codigo_estante, a.id_unidade, a.numero_andar, a.nome_andar, u.nome AS unidade_nome FROM estante e INNER JOIN andar a ON a.id_andar = e.id_andar INNER JOIN unidade u ON u.id_unidade = a.id_unidade WHERE e.id_estante = :id LIMIT 1');
				$stmtContexto->execute(['id' => $idEstante]);
				$estanteAtual = $stmtContexto->fetch(PDO::FETCH_ASSOC);
				if (!$estanteAtual) {
					throw new RuntimeException('Estante não encontrada.');
				}

				$stmtLivro = $pdo->prepare('SELECT id_livro, titulo, isbn FROM livro WHERE id_livro = :id LIMIT 1');
				$stmtLivro->execute(['id' => $idLivro]);
				$livro = $stmtLivro->fetch(PDO::FETCH_ASSOC);
				if (!$livro) {
					throw new RuntimeException('Livro não encontrado.');
				}

				$stmtExiste = $pdo->prepare('SELECT 1 FROM livro_estante WHERE id_livro = :id_livro AND id_estante = :id_estante LIMIT 1');
				$stmtExiste->execute(['id_livro' => $idLivro, 'id_estante' => $idEstante]);
				if (!$stmtExiste->fetchColumn()) {
					throw new RuntimeException('Associação não encontrada.');
				}

				$pdo->beginTransaction();
				$pdo->prepare('DELETE FROM livro_estante WHERE id_livro = :id_livro AND id_estante = :id_estante')->execute(['id_livro' => $idLivro, 'id_estante' => $idEstante]);
				registrarLog($pdo, 'EXCLUSAO_ASSOCIACAO_LIVRO_ESTANTE', 'livro_estante', $idLivro, ['id_estante' => $idEstante, 'livro' => $livro], null);
				$pdo->commit();
				$_SESSION['mensagem'] = 'Livro removido da estante.';
				$_SESSION['tipo_mensagem'] = 'success';
				$_SESSION['foco_unidade'] = (int) $estanteAtual['id_unidade'];
				header('Location: /public/unidades.php#unidade-' . (int) $estanteAtual['id_unidade']);
				exit;

			default:
				throw new RuntimeException('Ação inválida.');
		}
	} catch (Throwable $e) {
		if ($pdo->inTransaction()) {
			$pdo->rollBack();
		}

		$_SESSION['mensagem'] = $e->getMessage();
		$_SESSION['tipo_mensagem'] = 'danger';
		header('Location: /public/unidades.php');
		exit;
	}
}

$mensagem = $_SESSION['mensagem'] ?? null;
$tipoMensagem = $_SESSION['tipo_mensagem'] ?? 'success';
$focoUnidade = (int) ($_SESSION['foco_unidade'] ?? 0);
unset($_SESSION['mensagem'], $_SESSION['tipo_mensagem'], $_SESSION['foco_unidade']);

$stmtUnidades = $pdo->query('SELECT id_unidade, nome, endereco, cidade, uf, cep, latitude, longitude, telefone, horario_funcionamento, status FROM unidade ORDER BY nome ASC');
$unidades = $stmtUnidades->fetchAll(PDO::FETCH_ASSOC);

$stmtAndares = $pdo->query('SELECT a.id_andar, a.id_unidade, a.numero_andar, a.nome_andar, a.descricao, COUNT(e.id_estante) AS qtd_estantes FROM andar a LEFT JOIN estante e ON e.id_andar = a.id_andar GROUP BY a.id_andar, a.id_unidade, a.numero_andar, a.nome_andar, a.descricao ORDER BY a.id_unidade ASC, a.numero_andar ASC');
$andaresPorUnidade = [];
foreach ($stmtAndares->fetchAll(PDO::FETCH_ASSOC) as $andar) {
	$and = (int) $andar['id_andar'];
	$ida = (int) $andar['id_unidade'];
	$andaresPorUnidade[$ida][] = [
		'id_andar' => $and,
		'id_unidade' => $ida,
		'numero_andar' => (int) $andar['numero_andar'],
		'nome_andar' => $andar['nome_andar'],
		'descricao' => $andar['descricao'],
		'qtd_estantes' => (int) $andar['qtd_estantes'],
	];
}

$stmtEstantes = $pdo->query('SELECT e.id_estante, e.id_andar, e.codigo_estante, e.descricao, e.coordenada_x, e.coordenada_y, e.largura, e.altura, e.tipo, COUNT(le.id_livro) AS qtd_livros FROM estante e LEFT JOIN livro_estante le ON le.id_estante = e.id_estante GROUP BY e.id_estante, e.id_andar, e.codigo_estante, e.descricao, e.coordenada_x, e.coordenada_y, e.largura, e.altura, e.tipo ORDER BY e.id_andar ASC, e.codigo_estante ASC');
$estantesPorAndar = [];
foreach ($stmtEstantes->fetchAll(PDO::FETCH_ASSOC) as $estante) {
	$estantesPorAndar[(int) $estante['id_andar']][] = [
		'id_estante' => (int) $estante['id_estante'],
		'id_andar' => (int) $estante['id_andar'],
		'codigo_estante' => $estante['codigo_estante'],
		'descricao' => $estante['descricao'],
		'coordenada_x' => $estante['coordenada_x'] !== null ? (int) $estante['coordenada_x'] : 0,
		'coordenada_y' => $estante['coordenada_y'] !== null ? (int) $estante['coordenada_y'] : 0,
		'largura' => $estante['largura'] !== null ? (int) $estante['largura'] : 80,
		'altura' => $estante['altura'] !== null ? (int) $estante['altura'] : 40,
		'tipo' => $estante['tipo'],
		'qtd_livros' => (int) $estante['qtd_livros'],
	];
}

$stmtLivrosEstante = $pdo->query('SELECT le.id_estante, l.id_livro, l.titulo, l.isbn FROM livro_estante le INNER JOIN livro l ON l.id_livro = le.id_livro ORDER BY l.titulo ASC');
$livrosPorEstante = [];
foreach ($stmtLivrosEstante->fetchAll(PDO::FETCH_ASSOC) as $linhaLivro) {
	$livrosPorEstante[(int) $linhaLivro['id_estante']][] = [
		'id_livro' => (int) $linhaLivro['id_livro'],
		'titulo' => $linhaLivro['titulo'],
		'isbn' => $linhaLivro['isbn'],
	];
}

$stmtLivros = $pdo->query('SELECT id_livro, titulo, isbn FROM livro ORDER BY titulo ASC');
$livros = $stmtLivros->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../includes/header.php';

$selectedUnitId = $focoUnidade > 0 ? $focoUnidade : ($unidades[0]['id_unidade'] ?? 0);
?>

<?php if ($mensagem): ?>
	<div class="alert alert-<?= htmlspecialchars($tipoMensagem, ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show" role="alert">
		<?= htmlspecialchars((string) $mensagem, ENT_QUOTES, 'UTF-8') ?>
		<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
	</div>
<?php endif; ?>

<div class="d-flex flex-column flex-md-row gap-3 align-items-md-center justify-content-between mb-3">
	<div>
		<h1 class="h3 mb-1">Unidades, Andares e Estantes</h1>
		<p class="text-secondary mb-0">Gestão completa da estrutura física da biblioteca sem acesso direto ao banco.</p>
	</div>
	<button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#modalUnidade" data-modo="novo">
		<i class="bi bi-building-add me-1"></i>Nova unidade
	</button>
</div>

<div class="card shadow-sm mb-4">
	<div class="card-body">
		<div class="table-responsive">
			<table id="tabelaUnidades" class="table table-striped table-hover align-middle w-100">
				<thead>
					<tr>
						<th>Nome</th>
						<th>Endereço</th>
						<th>Cidade/UF</th>
						<th>Telefone</th>
						<th>Horário</th>
						<th>Status</th>
						<th class="text-nowrap">Ações</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($unidades as $unidade): ?>
						<?php
						$idUnidadeAtual = (int) $unidade['id_unidade'];
						$payloadUnidade = [
							'id_unidade' => $idUnidadeAtual,
							'nome' => $unidade['nome'],
							'endereco' => $unidade['endereco'],
							'cidade' => $unidade['cidade'],
							'uf' => $unidade['uf'],
							'cep' => $unidade['cep'],
							'latitude' => $unidade['latitude'] !== null ? (float) $unidade['latitude'] : null,
							'longitude' => $unidade['longitude'] !== null ? (float) $unidade['longitude'] : null,
							'telefone' => $unidade['telefone'],
							'horario_funcionamento' => $unidade['horario_funcionamento'],
							'status' => $unidade['status'],
						];
						?>
						<tr id="linha-unidade-<?= $idUnidadeAtual ?>">
							<td class="fw-semibold"><?= htmlspecialchars($unidade['nome'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars($unidade['endereco'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars($unidade['cidade'] . '/' . $unidade['uf'], ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars((string) ($unidade['telefone'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
							<td><?= htmlspecialchars((string) ($unidade['horario_funcionamento'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
							<td><span class="badge <?= $unidade['status'] === 'Ativa' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= htmlspecialchars($unidade['status'], ENT_QUOTES, 'UTF-8') ?></span></td>
							<td class="text-nowrap">
								<button type="button" class="btn btn-sm btn-outline-primary btn-editar-unidade" data-payload='<?= sgp_payload($payloadUnidade) ?>' data-bs-toggle="modal" data-bs-target="#modalUnidade">Editar</button>
								<a class="btn btn-sm btn-outline-secondary" href="#unidade-<?= $idUnidadeAtual ?>" data-scroll-unidade="<?= $idUnidadeAtual ?>">Ver Andares/Estantes</a>
								<form method="post" class="d-inline">
									<input type="hidden" name="acao" value="alternar_status_unidade">
									<input type="hidden" name="id_unidade" value="<?= $idUnidadeAtual ?>">
									<button type="submit" class="btn btn-sm btn-outline-warning">Ativar/Inativar</button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<div class="accordion shadow-sm" id="accordionUnidades">
	<?php foreach ($unidades as $unidade): ?>
		<?php
		$idUnidadeAtual = (int) $unidade['id_unidade'];
		$andares = $andaresPorUnidade[$idUnidadeAtual] ?? [];
		?>
		<div class="accordion-item" id="unidade-<?= $idUnidadeAtual ?>">
			<h2 class="accordion-header" id="cabecalho-unidade-<?= $idUnidadeAtual ?>">
				<button class="accordion-button <?= $selectedUnitId === $idUnidadeAtual ? '' : 'collapsed' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#painel-unidade-<?= $idUnidadeAtual ?>" aria-expanded="<?= $selectedUnitId === $idUnidadeAtual ? 'true' : 'false' ?>" aria-controls="painel-unidade-<?= $idUnidadeAtual ?>">
					<?= htmlspecialchars($unidade['nome'], ENT_QUOTES, 'UTF-8') ?>
					<span class="ms-2 badge <?= $unidade['status'] === 'Ativa' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= htmlspecialchars($unidade['status'], ENT_QUOTES, 'UTF-8') ?></span>
				</button>
			</h2>
			<div id="painel-unidade-<?= $idUnidadeAtual ?>" class="accordion-collapse collapse <?= $selectedUnitId === $idUnidadeAtual ? 'show' : '' ?>" aria-labelledby="cabecalho-unidade-<?= $idUnidadeAtual ?>" data-bs-parent="#accordionUnidades">
				<div class="accordion-body">
					<div class="row g-3 mb-3">
						<div class="col-12 col-lg-5">
							<div class="border rounded-3 bg-light p-3 h-100">
								<h2 class="h5 mb-3">Dados da unidade</h2>
								<p class="mb-2"><strong>Endereço:</strong> <?= htmlspecialchars($unidade['endereco'], ENT_QUOTES, 'UTF-8') ?></p>
								<p class="mb-2"><strong>Cidade/UF:</strong> <?= htmlspecialchars($unidade['cidade'] . '/' . $unidade['uf'], ENT_QUOTES, 'UTF-8') ?></p>
								<p class="mb-2"><strong>CEP:</strong> <?= htmlspecialchars((string) ($unidade['cep'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
								<p class="mb-2"><strong>Telefone:</strong> <?= htmlspecialchars((string) ($unidade['telefone'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
								<p class="mb-2"><strong>Horário:</strong> <?= htmlspecialchars((string) ($unidade['horario_funcionamento'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
								<p class="mb-2"><strong>Coordenadas:</strong> <?= $unidade['latitude'] !== null && $unidade['longitude'] !== null ? htmlspecialchars($unidade['latitude'] . ', ' . $unidade['longitude'], ENT_QUOTES, 'UTF-8') : 'Não informadas' ?></p>
								<div class="d-flex flex-wrap gap-2 mt-3">
									<button type="button" class="btn btn-outline-primary btn-sm btn-editar-unidade" data-payload='<?= sgp_payload($payloadUnidade) ?>' data-bs-toggle="modal" data-bs-target="#modalUnidade">Editar unidade</button>
									<button type="button" class="btn btn-outline-success btn-sm btn-adicionar-andar" data-id-unidade="<?= $idUnidadeAtual ?>" data-nome-unidade="<?= htmlspecialchars($unidade['nome'], ENT_QUOTES, 'UTF-8') ?>" data-bs-toggle="modal" data-bs-target="#modalAndar">Adicionar andar</button>
								</div>
							</div>
						</div>
						<div class="col-12 col-lg-7">
							<div class="border rounded-3 p-3 h-100">
								<h2 class="h5 mb-3">Andares e estantes</h2>
								<?php if ($andares): ?>
									<?php foreach ($andares as $andar): ?>
										<?php
										$estantes = $estantesPorAndar[(int) $andar['id_andar']] ?? [];
										$payloadAndar = [
											'id_andar' => (int) $andar['id_andar'],
											'id_unidade' => $idUnidadeAtual,
											'numero_andar' => (int) $andar['numero_andar'],
											'nome_andar' => $andar['nome_andar'],
											'descricao' => $andar['descricao'],
										];
										?>
										<div class="border rounded-3 p-3 mb-3 bg-white">
											<div class="d-flex flex-column flex-md-row gap-2 justify-content-between align-items-md-center">
												<div>
													<h3 class="h6 mb-1"><?= htmlspecialchars((string) $andar['numero_andar'] . 'º - ' . (string) $andar['nome_andar'], ENT_QUOTES, 'UTF-8') ?></h3>
													<p class="text-secondary mb-0"><?= htmlspecialchars((string) ($andar['descricao'] ?? 'Sem descrição'), ENT_QUOTES, 'UTF-8') ?></p>
												</div>
												<div class="d-flex flex-wrap gap-2">
													<button type="button" class="btn btn-sm btn-outline-success btn-adicionar-estante" data-id-andar="<?= (int) $andar['id_andar'] ?>" data-nome-andar="<?= htmlspecialchars((string) $andar['nome_andar'], ENT_QUOTES, 'UTF-8') ?>" data-bs-toggle="modal" data-bs-target="#modalEstante">Adicionar estante</button>
													<button type="button" class="btn btn-sm btn-outline-primary btn-editar-andar" data-payload='<?= sgp_payload($payloadAndar) ?>' data-bs-toggle="modal" data-bs-target="#modalAndar">Editar</button>
													<form method="post" class="d-inline">
														<input type="hidden" name="acao" value="excluir_andar">
														<input type="hidden" name="id_andar" value="<?= (int) $andar['id_andar'] ?>">
														<button type="submit" class="btn btn-sm btn-outline-danger" <?= (int) $andar['qtd_estantes'] > 0 ? 'disabled' : '' ?>>Excluir</button>
													</form>
												</div>
											</div>
											<div class="table-responsive mt-3">
												<table class="table table-sm table-hover align-middle mb-0">
													<thead>
														<tr>
															<th>Código</th>
															<th>Descrição</th>
															<th>Tipo</th>
															<th>Coord X</th>
															<th>Coord Y</th>
															<th>Largura</th>
															<th>Altura</th>
															<th>Livros</th>
															<th class="text-nowrap">Ações</th>
														</tr>
													</thead>
													<tbody>
														<?php if ($estantes): ?>
															<?php foreach ($estantes as $estante): ?>
																<?php
																$livrosAssociados = $livrosPorEstante[$estante['id_estante']] ?? [];
																$payloadEstante = array_merge($estante, ['id_andar' => (int) $andar['id_andar'], 'id_unidade' => $idUnidadeAtual, 'livros' => $livrosAssociados]);
																?>
																<tr>
																	<td class="fw-semibold"><?= htmlspecialchars((string) $estante['codigo_estante'], ENT_QUOTES, 'UTF-8') ?></td>
																	<td><?= htmlspecialchars((string) ($estante['descricao'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
																	<td><?= htmlspecialchars((string) $estante['tipo'], ENT_QUOTES, 'UTF-8') ?></td>
																	<td><?= htmlspecialchars((string) $estante['coordenada_x'], ENT_QUOTES, 'UTF-8') ?></td>
																	<td><?= htmlspecialchars((string) $estante['coordenada_y'], ENT_QUOTES, 'UTF-8') ?></td>
																	<td><?= htmlspecialchars((string) $estante['largura'], ENT_QUOTES, 'UTF-8') ?></td>
																	<td><?= htmlspecialchars((string) $estante['altura'], ENT_QUOTES, 'UTF-8') ?></td>
																	<td><span class="badge text-bg-info"><?= (int) $estante['qtd_livros'] ?></span></td>
																	<td class="text-nowrap">
																		<button type="button" class="btn btn-sm btn-outline-success btn-associar-livro" data-payload='<?= sgp_payload($payloadEstante) ?>' data-bs-toggle="modal" data-bs-target="#modalAssociarLivro">Associar livro</button>
																		<button type="button" class="btn btn-sm btn-outline-secondary btn-ver-livros" data-payload='<?= sgp_payload($payloadEstante) ?>' data-bs-toggle="modal" data-bs-target="#modalAssociarLivro">Ver livros</button>
																		<button type="button" class="btn btn-sm btn-outline-primary btn-editar-estante" data-payload='<?= sgp_payload($payloadEstante) ?>' data-bs-toggle="modal" data-bs-target="#modalEstante">Editar</button>
																		<form method="post" class="d-inline">
																			<input type="hidden" name="acao" value="excluir_estante">
																			<input type="hidden" name="id_estante" value="<?= (int) $estante['id_estante'] ?>">
																			<button type="submit" class="btn btn-sm btn-outline-danger">Excluir</button>
																		</form>
																	</td>
																</tr>
															<?php endforeach; ?>
														<?php else: ?>
															<tr><td colspan="9" class="text-center text-secondary py-4">Nenhuma estante cadastrada neste andar.</td></tr>
														<?php endif; ?>
													</tbody>
												</table>
											</div>
										</div>
									<?php endforeach; ?>
								<?php else: ?>
									<div class="alert alert-info mb-0">Nenhum andar cadastrado para esta unidade. Use o botão <strong>Adicionar andar</strong>.</div>
								<?php endif; ?>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	<?php endforeach; ?>
</div>

<div class="modal fade" id="modalUnidade" tabindex="-1" aria-labelledby="modalUnidadeLabel" aria-hidden="true">
	<div class="modal-dialog modal-xl modal-dialog-scrollable">
		<div class="modal-content">
			<form method="post" id="formUnidade">
				<div class="modal-header">
					<h5 class="modal-title" id="modalUnidadeLabel">Nova unidade</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
				</div>
				<div class="modal-body">
					<input type="hidden" name="acao" value="salvar_unidade">
					<input type="hidden" name="id_unidade" id="unidadeId">
					<div class="row g-3">
						<div class="col-12 col-md-6"><label class="form-label" for="unidadeNome">Nome</label><input type="text" class="form-control" id="unidadeNome" name="nome" required></div>
						<div class="col-12 col-md-6"><label class="form-label" for="unidadeStatus">Status</label><select class="form-select" id="unidadeStatus" name="status"><option value="Ativa">Ativa</option><option value="Inativa">Inativa</option></select></div>
						<div class="col-12"><label class="form-label" for="unidadeCep">CEP</label><input type="text" class="form-control" id="unidadeCep" name="cep" placeholder="00000-000"></div>
						<div class="col-12 col-md-8"><label class="form-label" for="unidadeEndereco">Endereço</label><input type="text" class="form-control" id="unidadeEndereco" name="endereco" required></div>
						<div class="col-12 col-md-4"><label class="form-label" for="unidadeTelefone">Telefone</label><input type="text" class="form-control" id="unidadeTelefone" name="telefone" placeholder="(11) 99999-9999"></div>
						<div class="col-12 col-md-6"><label class="form-label" for="unidadeCidade">Cidade</label><input type="text" class="form-control" id="unidadeCidade" name="cidade" required></div>
						<div class="col-12 col-md-2"><label class="form-label" for="unidadeUf">UF</label><select class="form-select" id="unidadeUf" name="uf" required><option value="">Selecione</option><?php foreach ($ufs as $sigla => $nomeUf): ?><option value="<?= htmlspecialchars($sigla, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($sigla . ' - ' . $nomeUf, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
						<div class="col-12 col-md-4"><label class="form-label" for="unidadeHorario">Horário</label><input type="text" class="form-control" id="unidadeHorario" name="horario_funcionamento" required></div>
						<div class="col-12 col-md-3"><label class="form-label" for="unidadeLatitude">Latitude</label><input type="text" class="form-control" id="unidadeLatitude" name="latitude" placeholder="-23.56150000"></div>
						<div class="col-12 col-md-3"><label class="form-label" for="unidadeLongitude">Longitude</label><input type="text" class="form-control" id="unidadeLongitude" name="longitude" placeholder="-46.65610000"></div>
						<div class="col-12"><div class="form-text">Obtenha as coordenadas em maps.google.com (clique direito → Copiar coord.).</div></div>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
					<button type="submit" class="btn btn-primary">Salvar unidade</button>
				</div>
			</form>
		</div>
	</div>
</div>

<div class="modal fade" id="modalAndar" tabindex="-1" aria-labelledby="modalAndarLabel" aria-hidden="true">
	<div class="modal-dialog modal-lg modal-dialog-scrollable">
		<div class="modal-content">
			<form method="post" id="formAndar">
				<div class="modal-header">
					<h5 class="modal-title" id="modalAndarLabel">Novo andar</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
				</div>
				<div class="modal-body">
					<input type="hidden" name="acao" value="salvar_andar">
					<input type="hidden" name="id_andar" id="andarId">
					<input type="hidden" name="id_unidade" id="andarIdUnidade">
					<div class="alert alert-info">Cadastre o andar dentro da unidade selecionada.</div>
					<div class="row g-3">
						<div class="col-12 col-md-4"><label class="form-label" for="andarNumero">Número do andar</label><input type="number" class="form-control" id="andarNumero" name="numero_andar" min="0" step="1" required></div>
						<div class="col-12 col-md-8"><label class="form-label" for="andarNome">Nome do andar</label><input type="text" class="form-control" id="andarNome" name="nome_andar" required></div>
						<div class="col-12"><label class="form-label" for="andarDescricao">Descrição</label><textarea class="form-control" id="andarDescricao" name="descricao" rows="3"></textarea></div>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
					<button type="submit" class="btn btn-primary">Salvar andar</button>
				</div>
			</form>
		</div>
	</div>
</div>

<div class="modal fade" id="modalEstante" tabindex="-1" aria-labelledby="modalEstanteLabel" aria-hidden="true">
	<div class="modal-dialog modal-xl modal-dialog-scrollable">
		<div class="modal-content">
			<form method="post" id="formEstante">
				<div class="modal-header">
					<h5 class="modal-title" id="modalEstanteLabel">Nova estante</h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
				</div>
				<div class="modal-body">
					<input type="hidden" name="acao" value="salvar_estante">
					<input type="hidden" name="id_estante" id="estanteId">
					<div class="row g-3">
						<div class="col-12 col-md-6"><label class="form-label" for="estanteIdAndar">Andar</label><select class="form-select" id="estanteIdAndar" name="id_andar" required><option value="">Selecione</option><?php foreach ($andaresPorUnidade as $andaresLista): ?><?php foreach ($andaresLista as $andarOp): ?><option value="<?= (int) $andarOp['id_andar'] ?>"><?= htmlspecialchars('Unidade ' . (int) $andarOp['id_unidade'] . ' - ' . $andarOp['numero_andar'] . 'º - ' . $andarOp['nome_andar'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?><?php endforeach; ?></select></div>
						<div class="col-12 col-md-6"><label class="form-label" for="estanteCodigo">Código da estante</label><input type="text" class="form-control" id="estanteCodigo" name="codigo_estante" maxlength="20" required></div>
						<div class="col-12 col-md-6"><label class="form-label" for="estanteTipo">Tipo</label><select class="form-select" id="estanteTipo" name="tipo"><option value="Padrão">Padrão</option><option value="Prateleira Dupla">Prateleira Dupla</option><option value="Prateleira Especial">Prateleira Especial</option></select></div>
						<div class="col-12 col-md-6"><label class="form-label" for="estanteDescricao">Descrição</label><input type="text" class="form-control" id="estanteDescricao" name="descricao"></div>
						<div class="col-12 col-md-3"><label class="form-label" for="estanteX">Coord. X</label><input type="number" class="form-control" id="estanteX" name="coordenada_x" min="0" step="1" value="0"></div>
						<div class="col-12 col-md-3"><label class="form-label" for="estanteY">Coord. Y</label><input type="number" class="form-control" id="estanteY" name="coordenada_y" min="0" step="1" value="0"></div>
						<div class="col-12 col-md-3"><label class="form-label" for="estanteLargura">Largura</label><input type="number" class="form-control" id="estanteLargura" name="largura" min="0" step="1" value="80"></div>
						<div class="col-12 col-md-3"><label class="form-label" for="estanteAltura">Altura</label><input type="number" class="form-control" id="estanteAltura" name="altura" min="0" step="1" value="40"></div>
						<div class="col-12"><div class="form-text">As coordenadas definem a posição no mapa de estantes (em pixels).</div></div>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
					<button type="submit" class="btn btn-primary">Salvar estante</button>
				</div>
			</form>
		</div>
	</div>
</div>

<div class="modal fade" id="modalAssociarLivro" tabindex="-1" aria-labelledby="modalAssociarLivroLabel" aria-hidden="true">
	<div class="modal-dialog modal-xl modal-dialog-scrollable">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title" id="modalAssociarLivroLabel">Associar livros à estante</h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
			</div>
			<div class="modal-body">
				<div class="alert alert-info">Selecione um livro na lista para associar à estante. Use o botão remover para desfazer associações.</div>
				<div class="row g-3">
					<div class="col-12 col-lg-5">
						<form method="post" id="formAssociarLivro" class="border rounded-3 p-3 bg-light h-100">
							<input type="hidden" name="acao" value="associar_livro">
							<input type="hidden" name="id_estante" id="associarIdEstante">
							<input type="hidden" name="id_livro" id="associarIdLivro">
							<label for="buscaLivroAssociar" class="form-label">Buscar livro</label>
							<input type="text" class="form-control" id="buscaLivroAssociar" placeholder="Digite título ou ISBN">
							<select class="form-select mt-2" id="resultadoLivrosAssociar" size="8"></select>
							<div class="d-grid mt-3">
								<button type="submit" class="btn btn-primary" id="btnAdicionarLivro" disabled>Adicionar livro</button>
							</div>
						</form>
					</div>
					<div class="col-12 col-lg-7">
						<div class="border rounded-3 p-3 h-100">
							<h6 class="mb-3">Livros já associados</h6>
							<div id="listaLivrosAssociados" class="vstack gap-2"></div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
	$('#tabelaUnidades').DataTable({
		language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/pt-BR.json' },
		pageLength: 10,
		order: [[0, 'asc']],
	});

	const modalUnidade = document.getElementById('modalUnidade');
	const modalAndar = document.getElementById('modalAndar');
	const modalEstante = document.getElementById('modalEstante');
	const listaLivrosAssociados = document.getElementById('listaLivrosAssociados');
	const resultadoLivrosAssociar = document.getElementById('resultadoLivrosAssociar');
	const buscaLivroAssociar = document.getElementById('buscaLivroAssociar');
	const associarIdLivro = document.getElementById('associarIdLivro');
	const btnAdicionarLivro = document.getElementById('btnAdicionarLivro');
	let debounceBusca = null;

	const preencherUnidade = (payload) => {
		document.getElementById('modalUnidadeLabel').textContent = payload.id_unidade ? 'Editar unidade' : 'Nova unidade';
		document.getElementById('unidadeId').value = payload.id_unidade || '';
		document.getElementById('unidadeNome').value = payload.nome || '';
		document.getElementById('unidadeEndereco').value = payload.endereco || '';
		document.getElementById('unidadeCidade').value = payload.cidade || '';
		document.getElementById('unidadeUf').value = payload.uf || '';
		document.getElementById('unidadeCep').value = payload.cep || '';
		document.getElementById('unidadeTelefone').value = payload.telefone || '';
		document.getElementById('unidadeHorario').value = payload.horario_funcionamento || '';
		document.getElementById('unidadeLatitude').value = payload.latitude ?? '';
		document.getElementById('unidadeLongitude').value = payload.longitude ?? '';
		document.getElementById('unidadeStatus').value = payload.status || 'Ativa';
	};

	document.querySelectorAll('.btn-editar-unidade').forEach((button) => {
		button.addEventListener('click', () => preencherUnidade(JSON.parse(button.dataset.payload || '{}')));
	});

	modalUnidade?.addEventListener('show.bs.modal', (event) => {
		if (event.relatedTarget?.dataset.modo === 'novo') {
			preencherUnidade({ id_unidade: '', nome: '', endereco: '', cidade: '', uf: '', cep: '', telefone: '', horario_funcionamento: '', latitude: '', longitude: '', status: 'Ativa' });
		}
	});

	const preencherAndar = (payload) => {
		document.getElementById('modalAndarLabel').textContent = payload.id_andar ? 'Editar andar' : 'Novo andar';
		document.getElementById('andarId').value = payload.id_andar || '';
		document.getElementById('andarIdUnidade').value = payload.id_unidade || '';
		document.getElementById('andarNumero').value = payload.numero_andar || '';
		document.getElementById('andarNome').value = payload.nome_andar || '';
		document.getElementById('andarDescricao').value = payload.descricao || '';
	};

	document.querySelectorAll('.btn-editar-andar, .btn-adicionar-andar').forEach((button) => {
		button.addEventListener('click', () => {
			if (button.classList.contains('btn-adicionar-andar')) {
				preencherAndar({ id_andar: '', id_unidade: button.dataset.idUnidade || '', numero_andar: '', nome_andar: '', descricao: '' });
			} else {
				preencherAndar(JSON.parse(button.dataset.payload || '{}'));
			}
		});
	});

	const preencherEstante = (payload) => {
		document.getElementById('modalEstanteLabel').textContent = payload.id_estante ? 'Editar estante' : 'Nova estante';
		document.getElementById('estanteId').value = payload.id_estante || '';
		document.getElementById('estanteIdAndar').value = payload.id_andar || '';
		document.getElementById('estanteCodigo').value = payload.codigo_estante || '';
		document.getElementById('estanteDescricao').value = payload.descricao || '';
		document.getElementById('estanteTipo').value = payload.tipo || 'Padrão';
		document.getElementById('estanteX').value = payload.coordenada_x ?? 0;
		document.getElementById('estanteY').value = payload.coordenada_y ?? 0;
		document.getElementById('estanteLargura').value = payload.largura ?? 80;
		document.getElementById('estanteAltura').value = payload.altura ?? 40;
	};

	document.querySelectorAll('.btn-editar-estante, .btn-adicionar-estante').forEach((button) => {
		button.addEventListener('click', () => {
			if (button.classList.contains('btn-adicionar-estante')) {
				preencherEstante({ id_estante: '', id_andar: button.dataset.idAndar || '', codigo_estante: '', descricao: '', tipo: 'Padrão', coordenada_x: 0, coordenada_y: 0, largura: 80, altura: 40, livros: [] });
			} else {
				preencherEstante(JSON.parse(button.dataset.payload || '{}'));
			}
		});
	});

	const renderLivrosAssociados = (livros) => {
		listaLivrosAssociados.innerHTML = '';
		if (!livros || !livros.length) {
			listaLivrosAssociados.innerHTML = '<div class="text-secondary">Nenhum livro associado a esta estante.</div>';
			return;
		}

		livros.forEach((livro) => {
			const item = document.createElement('div');
			item.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center';

			const info = document.createElement('div');
			const titulo = document.createElement('div');
			titulo.className = 'fw-semibold';
			titulo.textContent = livro.titulo ?? '';
			const isbn = document.createElement('div');
			isbn.className = 'small text-secondary';
			isbn.textContent = 'ISBN: ' + (livro.isbn ?? '');
			info.appendChild(titulo);
			info.appendChild(isbn);

			const form = document.createElement('form');
			form.method = 'post';
			form.className = 'ms-3';
			form.innerHTML = '<input type="hidden" name="acao" value="remover_livro_estante"><input type="hidden" name="id_estante" value="' + document.getElementById('associarIdEstante').value + '"><input type="hidden" name="id_livro" value="' + String(livro.id_livro || '') + '">';

			const botao = document.createElement('button');
			botao.type = 'submit';
			botao.className = 'btn btn-sm btn-outline-danger';
			botao.textContent = 'Remover';
			form.appendChild(botao);

			item.appendChild(info);
			item.appendChild(form);
			listaLivrosAssociados.appendChild(item);
		});
	};

	const preencherAssociacao = (payload) => {
		document.getElementById('modalAssociarLivroLabel').textContent = payload.codigo_estante ? `Estante ${payload.codigo_estante}` : 'Associar livros à estante';
		document.getElementById('associarIdEstante').value = payload.id_estante || '';
		buscaLivroAssociar.value = '';
		resultadoLivrosAssociar.innerHTML = '';
		associarIdLivro.value = '';
		btnAdicionarLivro.disabled = true;
		renderLivrosAssociados(payload.livros || []);
	};

	document.querySelectorAll('.btn-associar-livro, .btn-ver-livros').forEach((button) => {
		button.addEventListener('click', () => preencherAssociacao(JSON.parse(button.dataset.payload || '{}')));
	});

	const pesquisarLivros = async (termo) => {
		if (termo.trim().length < 2) {
			resultadoLivrosAssociar.innerHTML = '<option value="">Digite pelo menos 2 caracteres</option>';
			return;
		}

		resultadoLivrosAssociar.innerHTML = '<option value="">Buscando...</option>';

		try {
			const resposta = await fetch('/api/livros.php?busca=' + encodeURIComponent(termo));
			const dados = await resposta.json();
			const livros = Array.isArray(dados.data) ? dados.data : [];
			resultadoLivrosAssociar.innerHTML = '';
			if (!livros.length) {
				resultadoLivrosAssociar.innerHTML = '<option value="">Nenhum livro encontrado</option>';
				return;
			}

			livros.forEach((livro) => {
				const option = document.createElement('option');
				option.value = livro.id_livro;
				option.textContent = `${livro.titulo} ${livro.isbn ? ' - ' + livro.isbn : ''}`;
				resultadoLivrosAssociar.appendChild(option);
			});
		} catch (erro) {
			resultadoLivrosAssociar.innerHTML = '<option value="">Erro ao buscar livros</option>';
		}
	};

	buscaLivroAssociar.addEventListener('input', () => {
		window.clearTimeout(debounceBusca);
		debounceBusca = window.setTimeout(() => pesquisarLivros(buscaLivroAssociar.value), 300);
	});

	resultadoLivrosAssociar.addEventListener('change', () => {
		associarIdLivro.value = resultadoLivrosAssociar.value || '';
		btnAdicionarLivro.disabled = !associarIdLivro.value;
	});

	document.querySelectorAll('[data-scroll-unidade]').forEach((button) => {
		button.addEventListener('click', (event) => {
			event.preventDefault();
			const alvo = document.getElementById('unidade-' + button.dataset.scrollUnidade);
			if (alvo) {
				alvo.scrollIntoView({ behavior: 'smooth', block: 'start' });
				const accordion = alvo.querySelector('.accordion-button');
				if (accordion && accordion.classList.contains('collapsed')) {
					accordion.click();
				}
			}
		});
	});

	const cepInput = document.getElementById('unidadeCep');
	const enderecoInput = document.getElementById('unidadeEndereco');
	const cidadeInput = document.getElementById('unidadeCidade');
	const ufInput = document.getElementById('unidadeUf');

	cepInput.addEventListener('blur', async () => {
		const cep = cepInput.value.replace(/\D+/g, '');
		if (cep.length !== 8) {
			return;
		}

		try {
			const resposta = await fetch('/api/viacep.php?cep=' + cep);
			const dados = await resposta.json();
			if (!dados.erro) {
				if (dados.logradouro) {
					enderecoInput.value = dados.logradouro;
				}
				if (dados.localidade) {
					cidadeInput.value = dados.localidade;
				}
				if (dados.uf) {
					ufInput.value = dados.uf;
				}
			}
		} catch (erro) {
		}
	});

	<?php if ($selectedUnitId > 0): ?>
	const selectedUnit = document.querySelector('#unidade-<?= (int) $selectedUnitId ?>');
	if (selectedUnit) {
		selectedUnit.scrollIntoView({ behavior: 'smooth', block: 'start' });
	}
	<?php endif; ?>
});
</script>