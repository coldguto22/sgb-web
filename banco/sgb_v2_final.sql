-- SGB 2.0 - dump final comentado para instalação e deploy
CREATE DATABASE IF NOT EXISTS biblioteca_sgb_v2
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE biblioteca_sgb_v2;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- Tabela de categorias: agrupa os temas dos livros.
CREATE TABLE categoria (
  id_categoria INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(50) NOT NULL UNIQUE,
  descricao TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de autores: mantém o cadastro de escritores vinculados aos livros.
CREATE TABLE autor (
  id_autor INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(100) NOT NULL,
  nacionalidade VARCHAR(50)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de usuários: armazena perfis, credenciais e status de acesso.
CREATE TABLE usuario (
  id_usuario INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(100) NOT NULL,
  cpf VARCHAR(14) NOT NULL UNIQUE,
  email VARCHAR(100) NOT NULL UNIQUE,
  senha VARCHAR(255) NOT NULL,
  telefone VARCHAR(15),
  tipo_usuario ENUM('Aluno','Professor','Comunidade','Bibliotecario') DEFAULT 'Aluno',
  mfa_secret VARCHAR(255),
  mfa_ativado BOOLEAN DEFAULT FALSE,
  data_cadastro DATE DEFAULT (CURRENT_DATE),
  status ENUM('Ativo','Bloqueado') DEFAULT 'Ativo'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de livros: guarda o catálogo principal da biblioteca.
CREATE TABLE livro (
  id_livro INT AUTO_INCREMENT PRIMARY KEY,
  titulo VARCHAR(200) NOT NULL,
  isbn VARCHAR(13) UNIQUE,
  ano_publicacao YEAR,
  editora VARCHAR(100),
  quantidade_total INT DEFAULT 1,
  quantidade_disponivel INT DEFAULT 1,
  id_categoria INT,
  CONSTRAINT fk_livro_categoria
    FOREIGN KEY (id_categoria) REFERENCES categoria(id_categoria)
    ON UPDATE CASCADE
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de associação entre livros e autores.
CREATE TABLE livro_autor (
  id_livro INT NOT NULL,
  id_autor INT NOT NULL,
  PRIMARY KEY (id_livro, id_autor),
  CONSTRAINT fk_livro_autor_livro
    FOREIGN KEY (id_livro) REFERENCES livro(id_livro)
    ON UPDATE CASCADE
    ON DELETE CASCADE,
  CONSTRAINT fk_livro_autor_autor
    FOREIGN KEY (id_autor) REFERENCES autor(id_autor)
    ON UPDATE CASCADE
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de empréstimos: registra saídas, devoluções e multas.
CREATE TABLE emprestimo (
  id_emprestimo INT AUTO_INCREMENT PRIMARY KEY,
  data_emprestimo DATETIME DEFAULT CURRENT_TIMESTAMP,
  data_prevista_devolucao DATE NOT NULL,
  data_devolucao_efetiva DATE,
  status ENUM('Ativo','Finalizado','Atrasado') DEFAULT 'Ativo',
  valor_multa DECIMAL(10,2) DEFAULT 0.00,
  id_usuario INT NOT NULL,
  id_livro INT NOT NULL,
  CONSTRAINT fk_emprestimo_usuario
    FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_emprestimo_livro
    FOREIGN KEY (id_livro) REFERENCES livro(id_livro)
    ON UPDATE CASCADE
    ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de unidades: representa cada endereço físico da biblioteca.
CREATE TABLE unidade (
  id_unidade INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(100) NOT NULL,
  endereco VARCHAR(255) NOT NULL,
  cidade VARCHAR(100) NOT NULL,
  uf CHAR(2) NOT NULL,
  cep VARCHAR(10),
  latitude DECIMAL(10,8),
  longitude DECIMAL(11,8),
  telefone VARCHAR(20),
  horario_funcionamento VARCHAR(200),
  status ENUM('Ativa','Inativa') DEFAULT 'Ativa'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de andares: organiza a estrutura interna das unidades.
CREATE TABLE andar (
  id_andar INT AUTO_INCREMENT PRIMARY KEY,
  id_unidade INT NOT NULL,
  numero_andar INT NOT NULL,
  nome_andar VARCHAR(50),
  descricao TEXT,
  CONSTRAINT fk_andar_unidade
    FOREIGN KEY (id_unidade) REFERENCES unidade(id_unidade)
    ON UPDATE CASCADE
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de estantes: posiciona fisicamente os acervos por andar.
CREATE TABLE estante (
  id_estante INT AUTO_INCREMENT PRIMARY KEY,
  id_andar INT NOT NULL,
  codigo_estante VARCHAR(20) NOT NULL,
  descricao VARCHAR(200),
  coordenada_x INT,
  coordenada_y INT,
  largura INT DEFAULT 80,
  altura INT DEFAULT 40,
  tipo ENUM('Padrão','Prateleira Dupla','Prateleira Especial') DEFAULT 'Padrão',
  CONSTRAINT fk_estante_andar
    FOREIGN KEY (id_andar) REFERENCES andar(id_andar)
    ON UPDATE CASCADE
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de associação entre livros e estantes.
CREATE TABLE livro_estante (
  id_livro INT NOT NULL,
  id_estante INT NOT NULL,
  PRIMARY KEY (id_livro, id_estante),
  CONSTRAINT fk_livro_estante_livro
    FOREIGN KEY (id_livro) REFERENCES livro(id_livro)
    ON UPDATE CASCADE
    ON DELETE CASCADE,
  CONSTRAINT fk_livro_estante_estante
    FOREIGN KEY (id_estante) REFERENCES estante(id_estante)
    ON UPDATE CASCADE
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela de logs: auditoria central das operações do sistema.
CREATE TABLE log_operacao (
  id_log INT AUTO_INCREMENT PRIMARY KEY,
  id_usuario INT NULL,
  operacao VARCHAR(50) NOT NULL,
  tabela_afetada VARCHAR(50),
  registro_id INT,
  dados_anteriores TEXT,
  dados_novos TEXT,
  ip_usuario VARCHAR(45) NOT NULL,
  user_agent VARCHAR(255),
  data_hora DATETIME DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_log_usuario
    FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario)
    ON UPDATE CASCADE
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO categoria (nome, descricao) VALUES
  ('Ficção', 'Obras de narrativa imaginativa.'),
  ('Não-Ficção', 'Obras baseadas em fatos, pesquisa ou relato.'),
  ('Tecnologia', 'Livros sobre tecnologia, desenvolvimento e inovação.'),
  ('Ciência', 'Livros científicos e de divulgação científica.');

INSERT INTO autor (nome, nacionalidade) VALUES
  ('Machado de Assis', 'Brasileira'),
  ('J.K. Rowling', 'Britânica'),
  ('George Orwell', 'Britânica');

INSERT INTO usuario (
  nome, cpf, email, senha, telefone, tipo_usuario, mfa_secret, mfa_ativado, data_cadastro, status
) VALUES (
  'Admin SGB',
  '000.000.000-00',
  'admin@biblioteca.com',
  '$2b$12$ai0luaClG.30anQYBfbKuOun.X7xJPABb3rej.G8TF1HVrYUAkr5m',
  NULL,
  'Bibliotecario',
  NULL,
  FALSE,
  CURRENT_DATE,
  'Ativo'
);

INSERT INTO livro (titulo, isbn, ano_publicacao, editora, quantidade_total, quantidade_disponivel, id_categoria) VALUES
  ('Dom Casmurro', '9780000000001', 1899, 'Editora SGB', 3, 3, 1),
  ('1984', '9780000000002', 1949, 'Editora SGB', 2, 2, 1),
  ('Clean Code', '9780000000003', 2008, 'Prentice Hall', 4, 4, 3);

INSERT INTO livro_autor (id_livro, id_autor) VALUES
  (1, 1),
  (2, 3),
  (3, 2);

INSERT INTO unidade (
  nome, endereco, cidade, uf, cep, latitude, longitude, telefone, horario_funcionamento, status
) VALUES
  ('Biblioteca Central Mauá', 'Rua da Biblioteca, 100', 'Mauá', 'SP', '09300-000', -23.66850000, -46.46150000, '(11) 4000-1000', 'Seg a Sex 08:00 às 22:00', 'Ativa'),
  ('Campus São Paulo', 'Av. Paulista, 1000', 'São Paulo', 'SP', '01310-100', -23.56150000, -46.65610000, '(11) 4000-2000', 'Seg a Sex 07:00 às 21:00', 'Ativa'),
  ('Campus Santo André', 'Rua Industrial, 200', 'Santo André', 'SP', '09080-000', -23.66360000, -46.53830000, '(11) 4000-3000', 'Seg a Sex 08:00 às 20:00', 'Ativa');

INSERT INTO andar (id_unidade, numero_andar, nome_andar, descricao) VALUES
  (1, 1, 'Térreo', 'Atendimento e acervo geral'),
  (1, 2, 'Superior', 'Estudos e área silenciosa');

INSERT INTO estante (
  id_andar, codigo_estante, descricao, coordenada_x, coordenada_y, largura, altura, tipo
) VALUES
  (1, 'A1', 'Estante principal A1', 40, 60, 80, 40, 'Padrão'),
  (1, 'A2', 'Estante principal A2', 160, 60, 80, 40, 'Prateleira Dupla'),
  (2, 'B1', 'Estante superior B1', 40, 160, 80, 40, 'Padrão'),
  (2, 'B2', 'Estante superior B2', 160, 160, 80, 40, 'Prateleira Especial');

INSERT INTO livro_estante (id_livro, id_estante) VALUES
  (1, 1),
  (2, 2),
  (3, 3);

SET FOREIGN_KEY_CHECKS = 1;
