# API Pública do SGB 2.0

Todos os endpoints desta pasta aceitam apenas `GET`, retornam `Content-Type: application/json` e usam `Access-Control-Allow-Origin: *`.

## `GET /api/livros.php`

Parâmetros opcionais:

- `id`: detalhes de um livro específico.
- `categoria`: filtra livros por categoria.
- `disponiveis=1`: retorna apenas livros com exemplares disponíveis.
- `busca` ou `q`: busca por título ou ISBN.

Exemplo de resposta:

```json
{
  "status": "ok",
  "data": [
    {
      "id_livro": 1,
      "titulo": "Dom Casmurro",
      "isbn": "9780000000001",
      "editora": "Editora SGB",
      "categoria": "Ficção",
      "autores": "Machado de Assis",
      "quantidade_disponivel": 3,
      "quantidade_total": 3,
      "capa_url": "https://covers.openlibrary.org/b/isbn/9780000000001-M.jpg",
      "localizacao": {
        "id_unidade": 1,
        "unidade": "Biblioteca Central Mauá",
        "id_andar": 1,
        "andar": "1º - Térreo",
        "id_estante": 1,
        "estante": "A1"
      }
    }
  ]
}
```

## `GET /api/unidades.php`

Retorna todas as unidades ativas.

Parâmetros opcionais:

- `id`: detalhes de uma unidade com andares e estantes.

## `GET /api/estantes.php`

Parâmetro obrigatório:

- `id_unidade`: id da unidade.

Retorna os andares agrupados com suas estantes.

## `GET /api/livros_estante.php`

Parâmetro obrigatório:

- `id_estante`: id da estante.

Retorna os livros vinculados à estante.

## `GET /api/viacep.php`

Parâmetro obrigatório:

- `cep`: CEP com 8 dígitos.

Retorna o endereço consultado no ViaCEP.

## `GET /api/localizacao.php`

Parâmetro obrigatório:

- `q`: título ou ISBN.

Retorna a localização completa de cada livro encontrado.