<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

require_once __DIR__ . '/../includes/functions.php';

$pdo = getPDO();
$titulo_pagina = 'Mapas';

$unidades = $pdo->query("SELECT id_unidade, nome, endereco, cidade, uf, cep, latitude, longitude, telefone, horario_funcionamento, status FROM unidade WHERE status = 'Ativa' ORDER BY nome")->fetchAll(PDO::FETCH_ASSOC);
$unidadesMapeadas = array_map(static function (array $unidade): array {
	return [
		'id_unidade' => (int) $unidade['id_unidade'],
		'nome' => $unidade['nome'],
		'endereco' => $unidade['endereco'],
		'cidade' => $unidade['cidade'],
		'uf' => $unidade['uf'],
		'cep' => $unidade['cep'],
		'latitude' => $unidade['latitude'] !== null ? (float) $unidade['latitude'] : null,
		'longitude' => $unidade['longitude'] !== null ? (float) $unidade['longitude'] : null,
		'telefone' => $unidade['telefone'],
		'horario_funcionamento' => $unidade['horario_funcionamento'],
	];
}, $unidades);

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row gap-3 align-items-md-center justify-content-between mb-3">
	<div>
		<h1 class="h3 mb-1">Mapas</h1>
		<p class="text-secondary mb-0">Unidades, estantes e busca integrada por localização.</p>
	</div>
</div>

<ul class="nav nav-tabs" id="mapasTabs" role="tablist">
	<li class="nav-item" role="presentation"><button class="nav-link active" id="unidades-tab" data-bs-toggle="tab" data-bs-target="#unidades-pane" type="button" role="tab">Mapa de Unidades</button></li>
	<li class="nav-item" role="presentation"><button class="nav-link" id="estantes-tab" data-bs-toggle="tab" data-bs-target="#estantes-pane" type="button" role="tab">Mapa de Estantes</button></li>
	<li class="nav-item" role="presentation"><button class="nav-link" id="localizacao-tab" data-bs-toggle="tab" data-bs-target="#localizacao-pane" type="button" role="tab">Buscar por Localização</button></li>
</ul>

<div class="tab-content bg-white border border-top-0 shadow-sm p-3">
	<div class="tab-pane fade show active" id="unidades-pane" role="tabpanel" aria-labelledby="unidades-tab">
		<div class="row g-3">
			<div class="col-12 col-lg-8">
				<div id="mapa-unidades" style="height:500px; border-radius: 0.75rem;"></div>
			</div>
			<div class="col-12 col-lg-4">
				<div class="card h-100">
					<div class="card-body">
						<h2 class="h5">Buscar por CEP</h2>
						<div class="input-group mb-3">
							<input type="text" class="form-control" id="cepBusca" placeholder="00000000" maxlength="9">
							<button class="btn btn-primary" type="button" id="btnBuscarCep">Buscar</button>
						</div>
						<div id="resultadoCep" class="small text-secondary"></div>
						<hr>
						<div class="small text-secondary">Clique em “Ver Estantes” nos marcadores para ir direto ao mapa interno da unidade.</div>
					</div>
				</div>
			</div>
		</div>
	</div>
	<div class="tab-pane fade" id="estantes-pane" role="tabpanel" aria-labelledby="estantes-tab">
		<div class="row g-3">
			<div class="col-12 col-lg-3">
				<label for="unidadeMapaEstantes" class="form-label fw-semibold">Unidade</label>
				<select class="form-select mb-3" id="unidadeMapaEstantes">
					<option value="">Selecione uma unidade</option>
					<?php foreach ($unidades as $unidade): ?>
						<option value="<?= (int) $unidade['id_unidade'] ?>"><?= htmlspecialchars($unidade['nome'], ENT_QUOTES, 'UTF-8') ?></option>
					<?php endforeach; ?>
				</select>
				<div id="listaAndaresMapa" class="nav flex-column nav-pills gap-2"></div>
			</div>
			<div class="col-12 col-lg-6">
				<div id="canvasEstantes" class="border rounded bg-light position-relative" style="min-height:500px; overflow:auto;"></div>
			</div>
			<div class="col-12 col-lg-3">
				<div class="card h-100">
					<div class="card-header fw-semibold">Livros da estante</div>
					<div class="card-body">
						<div id="detalhesEstante" class="small text-secondary mb-3">Selecione uma estante para ver os livros cadastrados.</div>
						<div id="livrosEstanteLista" class="vstack gap-2"></div>
					</div>
				</div>
			</div>
		</div>
	</div>
	<div class="tab-pane fade" id="localizacao-pane" role="tabpanel" aria-labelledby="localizacao-tab">
		<div class="row g-3">
			<div class="col-12 col-lg-4">
				<form id="formBuscaLocalizacao" class="card shadow-sm">
					<div class="card-body">
						<label for="termoLocalizacao" class="form-label fw-semibold">Título ou ISBN</label>
						<div class="input-group">
							<input type="text" class="form-control" id="termoLocalizacao" placeholder="Digite o termo de busca">
							<button class="btn btn-primary" type="submit">Buscar</button>
						</div>
					</div>
				</form>
			</div>
			<div class="col-12 col-lg-8">
				<div id="resultadosLocalizacao" class="vstack gap-3"></div>
			</div>
		</div>
	</div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
	const unidades = <?= json_encode($unidadesMapeadas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
	const appBase = window.location.pathname.startsWith('/sgb-web/') ? '/sgb-web' : '';
	const mapa = L.map('mapa-unidades').setView([-23.55, -46.63], 10);
	L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(mapa);
	const marcadoresUnidades = L.layerGroup().addTo(mapa);
	let marcadorCEP = null;
	let unidadeSelecionadaMapa = null;
	let andarSelecionadoMapa = null;
	let estanteSelecionadaMapa = null;
	let dadosAndares = [];

	const abaUnidades = document.getElementById('unidades-tab');
	const abaEstantes = document.getElementById('estantes-tab');
	const listaAndaresMapa = document.getElementById('listaAndaresMapa');
	const canvasEstantes = document.getElementById('canvasEstantes');
	const detalhesEstante = document.getElementById('detalhesEstante');
	const livrosEstanteLista = document.getElementById('livrosEstanteLista');
	const unidadeMapaEstantes = document.getElementById('unidadeMapaEstantes');
	const resultadoCep = document.getElementById('resultadoCep');
	const resultadosLocalizacao = document.getElementById('resultadosLocalizacao');
	const termoLocalizacao = document.getElementById('termoLocalizacao');

	const escapeHtml = (value) => String(value ?? '').replace(/[&<>'"]/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[char]));

	const renderMarcadores = () => {
		marcadoresUnidades.clearLayers();
		const bounds = [];

		unidades.forEach((unidade) => {
			if (unidade.latitude == null || unidade.longitude == null) {
				return;
			}

			const marcador = L.marker([unidade.latitude, unidade.longitude]).addTo(marcadoresUnidades);
			const popup = `
				<div class="small">
					<strong>${escapeHtml(unidade.nome)}</strong><br>
					${escapeHtml(unidade.endereco)}<br>
					${escapeHtml(unidade.cidade)} / ${escapeHtml(unidade.uf)}<br>
					${escapeHtml(unidade.telefone ?? '')}<br>
					${escapeHtml(unidade.horario_funcionamento ?? '')}<br>
					<button class="btn btn-sm btn-primary mt-2 btn-ver-estantes-popup" data-id="${unidade.id_unidade}">Ver Estantes</button>
				</div>`;
			marcadoresUnidades.bindPopup;
			marcador.bindPopup(popup);
			bounds.push([unidade.latitude, unidade.longitude]);
		});

		if (bounds.length) {
			mapa.fitBounds(bounds, { padding: [20, 20] });
		}
	};

	renderMarcadores();

	mapa.on('popupopen', (event) => {
		const button = event.popup.getElement()?.querySelector('.btn-ver-estantes-popup');
		if (button) {
			button.addEventListener('click', () => {
				const idUnidade = button.dataset.id;
				unidadeMapaEstantes.value = idUnidade;
				bootstrap.Tab.getOrCreateInstance(abaEstantes).show();
				carregarEstantes(idUnidade);
			});
		}
	});

	const limparDetalhesEstante = () => {
		detalhesEstante.textContent = 'Selecione uma estante para ver os livros cadastrados.';
		livrosEstanteLista.innerHTML = '';
	};

	const destacarEstante = (idEstante) => {
		estanteSelecionadaMapa = Number(idEstante || 0);
		document.querySelectorAll('[data-estante-id]').forEach((elemento) => {
			const ativo = Number(elemento.dataset.estanteId) === estanteSelecionadaMapa;
			elemento.style.background = ativo ? '#e74c3c' : '#3498db';
		});
	};

	const carregarLivrosEstante = async (idEstante) => {
		if (!idEstante) {
			limparDetalhesEstante();
			return;
		}

		detalhesEstante.textContent = 'Carregando livros da estante...';
		livrosEstanteLista.innerHTML = '';

		try {
			const resposta = await fetch(`${appBase}/api/livros_estante.php?id_estante=${encodeURIComponent(idEstante)}`);
			const dados = await resposta.json();
			const livros = Array.isArray(dados.data) ? dados.data : [];

			if (!livros.length) {
				detalhesEstante.textContent = 'Nenhum livro encontrado nesta estante.';
				return;
			}

			detalhesEstante.textContent = `Estante #${idEstante}`;
			livrosEstanteLista.innerHTML = livros.map((livro) => `
				<div class="border rounded p-2">
					<div class="fw-semibold">${escapeHtml(livro.titulo)}</div>
					<div class="small text-secondary">${escapeHtml(livro.autores)}</div>
					<div class="small">${Number(livro.quantidade_disponivel) > 0 ? '<span class="badge text-bg-success">Disponível</span>' : '<span class="badge text-bg-danger">Esgotado</span>'}</div>
				</div>
			`).join('');
		} catch (error) {
			detalhesEstante.textContent = 'Falha ao carregar livros da estante.';
		}
	};

	const renderizarAndares = (idUnidade) => {
		const andares = dadosAndares.filter((item) => Number(item.andar.id_unidade) === Number(idUnidade));
		listaAndaresMapa.innerHTML = '';
		canvasEstantes.innerHTML = '<div class="text-secondary p-4">Selecione um andar para visualizar as estantes.</div>';

		if (!andares.length) {
			listaAndaresMapa.innerHTML = '<div class="text-secondary small">Nenhum andar cadastrado.</div>';
			return;
		}

		const container = document.createElement('div');
		container.className = 'nav nav-pills flex-column gap-2';

		andares.forEach((item, index) => {
			const botao = document.createElement('button');
			botao.type = 'button';
			botao.className = `nav-link text-start ${index === 0 ? 'active' : ''}`;
			botao.textContent = item.andar.nome_andar ? `${item.andar.numero_andar}º - ${item.andar.nome_andar}` : `${item.andar.numero_andar}º andar`;
			botao.addEventListener('click', () => {
				andarSelecionadoMapa = item.andar.id_andar;
				document.querySelectorAll('#listaAndaresMapa .nav-link').forEach((el) => el.classList.remove('active'));
				botao.classList.add('active');
				renderizarEstantes(item);
			});
			container.appendChild(botao);
		});

		listaAndaresMapa.appendChild(container);
		andarSelecionadoMapa = andares[0].andar.id_andar;
		renderizarEstantes(andares[0]);
	};

	const renderizarEstantes = (itemAndar) => {
		const estantes = Array.isArray(itemAndar.estantes) ? itemAndar.estantes : [];
		const larguraCanvas = 1200;
		const alturaCanvas = 700;
		canvasEstantes.innerHTML = '';
		canvasEstantes.style.minHeight = `${alturaCanvas}px`;
		canvasEstantes.style.width = `${larguraCanvas}px`;

		if (!estantes.length) {
			canvasEstantes.innerHTML = '<div class="text-secondary p-4">Nenhuma estante cadastrada neste andar.</div>';
			return;
		}

		estantes.forEach((estante) => {
			const elemento = document.createElement('div');
			elemento.dataset.estanteId = estante.id_estante;
			elemento.className = 'text-white position-absolute shadow-sm d-flex align-items-center justify-content-center text-center';
			elemento.style.left = `${Number(estante.coordenada_x ?? 0)}px`;
			elemento.style.top = `${Number(estante.coordenada_y ?? 0)}px`;
			elemento.style.width = `${Number(estante.largura ?? 80)}px`;
			elemento.style.height = `${Number(estante.altura ?? 40)}px`;
			elemento.style.borderRadius = '0.75rem';
			elemento.style.background = '#3498db';
		elemento.style.cursor = 'pointer';
			elemento.style.padding = '0.25rem';
			elemento.innerHTML = `<div><div class="fw-semibold small">${escapeHtml(estante.codigo_estante)}</div><div class="small">${escapeHtml(estante.tipo ?? '')}</div></div>`;

			elemento.addEventListener('click', () => {
				destacarEstante(estante.id_estante);
				carregarLivrosEstante(estante.id_estante);
			});

			canvasEstantes.appendChild(elemento);
		});

		if (estanteSelecionadaMapa) {
			destacarEstante(estanteSelecionadaMapa);
		}
	};

	const carregarEstantes = async (idUnidade, idEstanteSelecionada = null) => {
		if (!idUnidade) {
			listaAndaresMapa.innerHTML = '<div class="text-secondary small">Selecione uma unidade.</div>';
			canvasEstantes.innerHTML = '<div class="text-secondary p-4">Selecione uma unidade para visualizar as estantes.</div>';
			limparDetalhesEstante();
			return;
		}

		unidadeSelecionadaMapa = Number(idUnidade);
		limparDetalhesEstante();
		canvasEstantes.innerHTML = '<div class="text-secondary p-4">Carregando estantes...</div>';

		try {
			const resposta = await fetch(`${appBase}/api/estantes.php?id_unidade=${encodeURIComponent(idUnidade)}`);
			const dados = await resposta.json();
			dadosAndares = Array.isArray(dados.data) ? dados.data : [];
			renderizarAndares(idUnidade);

			if (idEstanteSelecionada) {
				const estante = document.querySelector(`[data-estante-id="${idEstanteSelecionada}"]`);
				if (estante) {
					estante.click();
				}
			}
		} catch (error) {
			canvasEstantes.innerHTML = '<div class="alert alert-danger m-3">Falha ao carregar estantes.</div>';
		}
	};

	unidadeMapaEstantes.addEventListener('change', () => carregarEstantes(unidadeMapaEstantes.value));

	document.getElementById('btnBuscarCep').addEventListener('click', async () => {
		const cep = document.getElementById('cepBusca').value.replace(/\D+/g, '');
		if (cep.length !== 8) {
			resultadoCep.innerHTML = '<div class="alert alert-warning mb-0">Informe um CEP com 8 dígitos.</div>';
			return;
		}

		resultadoCep.innerHTML = '<div class="text-secondary">Buscando endereço...</div>';
		try {
			const resposta = await fetch(`${appBase}/api/viacep.php?cep=${encodeURIComponent(cep)}`);
			const dados = await resposta.json();

			if (dados.erro) {
				resultadoCep.innerHTML = '<div class="alert alert-danger mb-0">CEP não encontrado.</div>';
				return;
			}

			resultadoCep.innerHTML = `<div class="alert alert-success mb-0"><strong>${escapeHtml(dados.logradouro ?? '')}</strong><br>${escapeHtml(dados.bairro ?? '')}<br>${escapeHtml(dados.localidade ?? '')} / ${escapeHtml(dados.uf ?? '')}</div>`;
			const endereco = `${dados.logradouro ?? ''}, ${dados.bairro ?? ''}, ${dados.localidade ?? ''} - ${dados.uf ?? ''}`;

			if (marcadorCEP) {
				mapa.removeLayer(marcadorCEP);
			}

			marcadorCEP = L.marker([-23.55, -46.63]).addTo(mapa).bindPopup(endereco).openPopup();
			mapa.setView([-23.55, -46.63], 12);
		} catch (error) {
			resultadoCep.innerHTML = '<div class="alert alert-danger mb-0">Falha ao consultar o CEP.</div>';
		}
	});

	document.getElementById('formBuscaLocalizacao').addEventListener('submit', async (event) => {
		event.preventDefault();
		const termo = termoLocalizacao.value.trim();
		if (!termo) {
			resultadosLocalizacao.innerHTML = '<div class="alert alert-warning mb-0">Informe um título ou ISBN para buscar.</div>';
			return;
		}

		resultadosLocalizacao.innerHTML = '<div class="text-secondary">Buscando localização...</div>';
		try {
			const resposta = await fetch(`${appBase}/api/localizacao.php?q=${encodeURIComponent(termo)}`);
			const dados = await resposta.json();
			const registros = Array.isArray(dados.data) ? dados.data : [];

			if (!registros.length) {
				resultadosLocalizacao.innerHTML = '<div class="alert alert-warning mb-0">Nenhum resultado encontrado.</div>';
				return;
			}

			resultadosLocalizacao.innerHTML = registros.map((item) => `
				<div class="card shadow-sm">
					<div class="card-body">
						<div class="d-flex justify-content-between gap-3 flex-column flex-md-row">
							<div>
								<h3 class="h6 mb-1">${escapeHtml(item.titulo)}</h3>
								<div class="text-secondary small">${escapeHtml(item.autores ?? '')}</div>
								<div class="small">ISBN: ${escapeHtml(item.isbn ?? '')}</div>
								<div class="small mt-2"><strong>Localização:</strong> ${escapeHtml(item.unidade ?? '')} → ${escapeHtml(item.andar ?? '')} → ${escapeHtml(item.estante ?? '')}</div>
							</div>
							<div class="text-md-end">
								<span class="badge text-bg-${Number(item.quantidade_disponivel) > 0 ? 'success' : 'danger'} mb-2">${Number(item.quantidade_disponivel) > 0 ? 'Disponível' : 'Esgotado'}</span><br>
								<button type="button" class="btn btn-outline-primary btn-ver-no-mapa" data-id-unidade="${item.id_unidade ?? ''}" data-id-estante="${item.id_estante ?? ''}">Ver no Mapa</button>
							</div>
						</div>
					</div>
				</div>
			`).join('');

			document.querySelectorAll('.btn-ver-no-mapa').forEach((button) => {
				button.addEventListener('click', () => {
					unidadeMapaEstantes.value = button.dataset.idUnidade || '';
					bootstrap.Tab.getOrCreateInstance(abaEstantes).show();
					carregarEstantes(button.dataset.idUnidade, button.dataset.idEstante);
				});
			});
		} catch (error) {
			resultadosLocalizacao.innerHTML = '<div class="alert alert-danger mb-0">Falha ao buscar a localização.</div>';
		}
	});

	window.abrirMapaEstantes = (idUnidade, idEstante) => {
		unidadeMapaEstantes.value = idUnidade || '';
		bootstrap.Tab.getOrCreateInstance(abaEstantes).show();
		carregarEstantes(idUnidade, idEstante);
	};
});
</script>