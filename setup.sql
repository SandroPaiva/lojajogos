-- ============================================================================
-- SETUP DO BANCO DE DADOS - SAAS LOJA DE JOGOS (MULTI-TENANT)
-- Arquitetura: Shared Database, Shared Schema (Isolamento por loja_id)
-- Compatível com MySQL 8.x / MariaDB (Script idempotente: pode ser reexecutado)
-- ============================================================================

-- 1. Cria o banco de dados com suporte completo a caracteres especiais e emojis
CREATE DATABASE IF NOT EXISTS lojajogos
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

-- 2. Cria um usuário dedicado apenas para acesso local
CREATE USER IF NOT EXISTS 'loja_user'@'localhost' IDENTIFIED BY 'SenhaForte123!';

-- 3. Concede permissões TOTAIS apenas para o banco do projeto lojajogos
GRANT ALL PRIVILEGES ON lojajogos.* TO 'loja_user'@'localhost';

-- 4. Aplica as mudanças de privilégios imediatamente
FLUSH PRIVILEGES;

USE lojajogos;

-- ============================================================================
-- ESTRUTURA DAS TABELAS (DDL MULTI-TENANT)
-- Engine InnoDB explícita para suporte a transações ACID, FKs e Row Locking
-- ============================================================================

-- Tabela raiz do SaaS (Tenants): cada registro representa uma loja independente
CREATE TABLE IF NOT EXISTS lojas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    slug VARCHAR(60) NOT NULL UNIQUE, -- Identificador amigável na URL (ex: pixel-vault)
    descricao VARCHAR(255) NULL,
    plano ENUM('free', 'pro', 'enterprise') NOT NULL DEFAULT 'free',
    ativa TINYINT(1) NOT NULL DEFAULT 1,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dicionários globais compartilhados na plataforma SaaS (Fabricantes e Plataformas)
CREATE TABLE IF NOT EXISTS fabricantes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL UNIQUE,
    site_url VARCHAR(250) NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS plataformas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(50) NOT NULL UNIQUE,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Categorias isoladas por loja (cada tenant organiza seu próprio catálogo)
CREATE TABLE IF NOT EXISTS categorias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loja_id INT NOT NULL,
    nome VARCHAR(50) NOT NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_categorias_loja_nome UNIQUE (loja_id, nome),
    CONSTRAINT fk_categorias_loja FOREIGN KEY (loja_id) REFERENCES lojas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catálogo de jogos isolado por loja (preço e estoque independentes por tenant)
CREATE TABLE IF NOT EXISTS jogos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loja_id INT NOT NULL,
    titulo VARCHAR(150) NOT NULL,
    descricao TEXT NULL,
    preco DECIMAL(10,2) NOT NULL,
    estoque INT NOT NULL DEFAULT 0,
    imagem_url VARCHAR(255) NULL,
    categoria_id INT NOT NULL,
    fabricante_id INT NOT NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_jogos_preco CHECK (preco >= 0),
    CONSTRAINT chk_jogos_estoque CHECK (estoque >= 0),
    CONSTRAINT uq_jogos_loja_titulo UNIQUE (loja_id, titulo),
    CONSTRAINT fk_jogos_loja FOREIGN KEY (loja_id) REFERENCES lojas(id) ON DELETE CASCADE,
    CONSTRAINT fk_jogos_categoria FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE RESTRICT,
    CONSTRAINT fk_jogos_fabricante FOREIGN KEY (fabricante_id) REFERENCES fabricantes(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Relação N:N entre os jogos de uma loja e as plataformas compatíveis
CREATE TABLE IF NOT EXISTS jogos_plataforma (
    jogo_id INT NOT NULL,
    plataforma_id INT NOT NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (jogo_id, plataforma_id),
    CONSTRAINT fk_jp_jogo FOREIGN KEY (jogo_id) REFERENCES jogos(id) ON DELETE CASCADE,
    CONSTRAINT fk_jp_plataforma FOREIGN KEY (plataforma_id) REFERENCES plataformas(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Usuários isolados por loja (o mesmo e-mail pode ser cliente em lojas distintas)
CREATE TABLE IF NOT EXISTS usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loja_id INT NOT NULL,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    senha VARCHAR(255) NOT NULL, -- Tamanho recomendado para hashes Bcrypt/Argon2
    papel ENUM('cliente', 'admin') NOT NULL DEFAULT 'cliente',
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_usuarios_loja_email UNIQUE (loja_id, email),
    CONSTRAINT fk_usuarios_loja FOREIGN KEY (loja_id) REFERENCES lojas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Carrinho de compras isolado por loja e usuário
CREATE TABLE IF NOT EXISTS carrinho (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loja_id INT NOT NULL,
    usuario_id INT NOT NULL,
    jogo_id INT NOT NULL,
    quantidade INT NOT NULL DEFAULT 1,
    adicionado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_carrinho_qtd CHECK (quantidade > 0),
    CONSTRAINT uq_carrinho_usuario_jogo UNIQUE (usuario_id, jogo_id),
    CONSTRAINT fk_carrinho_loja FOREIGN KEY (loja_id) REFERENCES lojas(id) ON DELETE CASCADE,
    CONSTRAINT fk_carrinho_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_carrinho_jogo FOREIGN KEY (jogo_id) REFERENCES jogos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pedidos financeiros isolados por loja
CREATE TABLE IF NOT EXISTS pedidos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loja_id INT NOT NULL,
    usuario_id INT NOT NULL,
    total DECIMAL(10,2) NOT NULL,
    status ENUM('pendente', 'pago', 'cancelado') NOT NULL DEFAULT 'pago',
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_pedidos_total CHECK (total >= 0),
    CONSTRAINT fk_pedidos_loja FOREIGN KEY (loja_id) REFERENCES lojas(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pedidos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Itens históricos que compõem cada pedido
CREATE TABLE IF NOT EXISTS itens_pedido (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT NOT NULL,
    jogo_id INT NOT NULL,
    quantidade INT NOT NULL,
    preco_unitario DECIMAL(10,2) NOT NULL, -- Preserva o valor pago na época da compra
    CONSTRAINT chk_itens_pedido_qtd CHECK (quantidade > 0),
    CONSTRAINT chk_itens_pedido_preco CHECK (preco_unitario >= 0),
    CONSTRAINT uq_itens_pedido_jogo UNIQUE (pedido_id, jogo_id),
    CONSTRAINT fk_itens_pedido_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos(id) ON DELETE CASCADE,
    CONSTRAINT fk_itens_pedido_jogo FOREIGN KEY (jogo_id) REFERENCES jogos(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- CARGA INICIAL DE DADOS (SEEDS MULTI-TENANT)
-- ============================================================================

-- 1. Lojas (Tenants) iniciais para demonstração de isolamento multi-tenant
INSERT IGNORE INTO lojas (nome, slug, descricao, plano, ativa) VALUES
    (
        'Pixel Vault Games',
        'pixel-vault',
        'Especialista em RPGs, grandes lançamentos AAA e mundos abertos.',
        'pro',
        1
    ),
    (
        'Nintendo & Indie Arena',
        'nintendo-indie-arena',
        'A casa dos clássicos de console, aventuras para família e esportes.',
        'enterprise',
        1
    );

-- 2. Fabricantes globais
INSERT IGNORE INTO fabricantes (nome, site_url) VALUES
    ('Blizzard Entertainment', 'https://www.blizzard.com'),
    ('Electronic Arts', 'https://www.ea.com'),
    ('Xbox Game Studios', 'https://www.xbox.com'),
    ('Sony Interactive Entertainment', 'https://www.playstation.com'),
    ('Nintendo', 'https://www.nintendo.com'),
    ('Ubisoft', 'https://www.ubisoft.com'),
    ('Square Enix', 'https://square-enix-games.com'),
    ('Valve Corporation', 'https://www.valvesoftware.com'),
    ('Rockstar Games', 'https://www.rockstargames.com'),
    ('Epic Games', 'https://www.epicgames.com'),
    ('Bandai Namco Entertainment', 'https://www.bandainamcoent.com'),
    ('FromSoftware', 'https://www.fromsoftware.jp');

-- 3. Plataformas globais
INSERT IGNORE INTO plataformas (nome) VALUES
    ('PC'),
    ('PlayStation 5'),
    ('Xbox Series X/S'),
    ('Nintendo Switch'),
    ('PlayStation 4'),
    ('Xbox One');

-- 4. Categorias da Loja 1 (Pixel Vault Games)
INSERT IGNORE INTO categorias (loja_id, nome) VALUES
    ((SELECT id FROM lojas WHERE slug = 'pixel-vault'), 'RPG'),
    ((SELECT id FROM lojas WHERE slug = 'pixel-vault'), 'Ação'),
    ((SELECT id FROM lojas WHERE slug = 'pixel-vault'), 'Aventura'),
    ((SELECT id FROM lojas WHERE slug = 'pixel-vault'), 'Mundo Aberto'),
    ((SELECT id FROM lojas WHERE slug = 'pixel-vault'), 'Corrida'),
    ((SELECT id FROM lojas WHERE slug = 'pixel-vault'), 'Terror'),
    ((SELECT id FROM lojas WHERE slug = 'pixel-vault'), 'Estratégia');

-- 5. Categorias da Loja 2 (Nintendo & Indie Arena)
INSERT IGNORE INTO categorias (loja_id, nome) VALUES
    ((SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'), 'Aventura'),
    ((SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'), 'Plataforma'),
    ((SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'), 'Esportes'),
    ((SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'), 'RPG'),
    ((SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'), 'Luta'),
    ((SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'), 'Simulação');

-- 6. Usuários iniciais por loja:
-- Loja 1 (pixel-vault):
--   Admin   -> admin@lojajogos.local   | Senha: SenhaSegura123
--   Cliente -> cliente@lojajogos.local | Senha: Cliente123!
-- Loja 2 (nintendo-indie-arena):
--   Admin   -> admin@arena.local       | Senha: SenhaSegura123
--   Cliente -> cliente@arena.local     | Senha: Cliente123!
INSERT IGNORE INTO usuarios (loja_id, nome, email, senha, papel) VALUES
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        'Admin Pixel Vault',
        'admin@lojajogos.local',
        '$2y$12$QGxEdGbP3rlaXL0IsECis.kyHt.rYDrdksy6cp8nTEe3lP2GlkRo.',
        'admin'
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        'Cliente Pixel Vault',
        'cliente@lojajogos.local',
        '$2y$12$CPAIATgdUmfR4cTyURMSZO9C5IkKfp6.ADcx.YchJIXj0iz9EfML2',
        'cliente'
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'),
        'Admin Arena',
        'admin@arena.local',
        '$2y$12$QGxEdGbP3rlaXL0IsECis.kyHt.rYDrdksy6cp8nTEe3lP2GlkRo.',
        'admin'
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'),
        'Cliente Arena',
        'cliente@arena.local',
        '$2y$12$CPAIATgdUmfR4cTyURMSZO9C5IkKfp6.ADcx.YchJIXj0iz9EfML2',
        'cliente'
    );

-- 7. Jogos da Loja 1 (Pixel Vault Games)
INSERT IGNORE INTO jogos (loja_id, titulo, descricao, preco, estoque, categoria_id, fabricante_id) VALUES
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        'Elden Ring',
        'RPG de ação em mundo aberto ambientado nas Terras Intermédias, criado por Hidetaka Miyazaki e George R. R. Martin.',
        250.00,
        15,
        (SELECT id FROM categorias WHERE nome = 'RPG' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')),
        (SELECT id FROM fabricantes WHERE nome = 'FromSoftware')
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        'God of War Ragnarök',
        'Kratos e Atreus embarcam em uma jornada mítica pelos Nove Reinos antes da chegada do Ragnarök.',
        299.90,
        20,
        (SELECT id FROM categorias WHERE nome = 'Ação' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')),
        (SELECT id FROM fabricantes WHERE nome = 'Sony Interactive Entertainment')
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        'Grand Theft Auto V',
        'Explore o mundo aberto de Los Santos e Blaine County em três histórias interligadas.',
        149.90,
        30,
        (SELECT id FROM categorias WHERE nome = 'Mundo Aberto' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')),
        (SELECT id FROM fabricantes WHERE nome = 'Rockstar Games')
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        'Forza Horizon 5',
        'Lidere expedições pelas paisagens vibrantes e em constante evolução do México.',
        249.00,
        18,
        (SELECT id FROM categorias WHERE nome = 'Corrida' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')),
        (SELECT id FROM fabricantes WHERE nome = 'Xbox Game Studios')
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        'Final Fantasy VII Rebirth',
        'Cloud e seus aliados escapam de Midgar em busca de Sephiroth (item sem estoque para teste de bloqueio).',
        319.90,
        0,
        (SELECT id FROM categorias WHERE nome = 'RPG' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')),
        (SELECT id FROM fabricantes WHERE nome = 'Square Enix')
    );

-- 8. Jogos da Loja 2 (Nintendo & Indie Arena) — Note Elden Ring com preço e estoque próprios deste tenant!
INSERT IGNORE INTO jogos (loja_id, titulo, descricao, preco, estoque, categoria_id, fabricante_id) VALUES
    (
        (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'),
        'The Legend of Zelda: Tears of the Kingdom',
        'Explore as terras e os céus imensos de Hyrule nesta sequência épica de aventura.',
        349.90,
        12,
        (SELECT id FROM categorias WHERE nome = 'Aventura' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')),
        (SELECT id FROM fabricantes WHERE nome = 'Nintendo')
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'),
        'Super Mario Bros. Wonder',
        'Jogabilidade clássica lateral do Mario virada de cabeça para baixo com as Flores Fenomenais.',
        299.00,
        25,
        (SELECT id FROM categorias WHERE nome = 'Plataforma' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')),
        (SELECT id FROM fabricantes WHERE nome = 'Nintendo')
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'),
        'Elden Ring',
        'Edição promocional da Arena para o premiado RPG de ação da FromSoftware.',
        229.90,
        5,
        (SELECT id FROM categorias WHERE nome = 'RPG' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')),
        (SELECT id FROM fabricantes WHERE nome = 'FromSoftware')
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'),
        'EA SPORTS FC 25',
        'Mais maneiras de vencer pelo clube com o novo Rush 5x5 e o sistema tático FC IQ.',
        279.90,
        22,
        (SELECT id FROM categorias WHERE nome = 'Esportes' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')),
        (SELECT id FROM fabricantes WHERE nome = 'Electronic Arts')
    );

-- 9. Vínculo de plataformas dos jogos da Loja 1 (pixel-vault)
INSERT IGNORE INTO jogos_plataforma (jogo_id, plataforma_id) VALUES
    ((SELECT id FROM jogos WHERE titulo = 'Elden Ring' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), (SELECT id FROM plataformas WHERE nome = 'PC')),
    ((SELECT id FROM jogos WHERE titulo = 'Elden Ring' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), (SELECT id FROM plataformas WHERE nome = 'PlayStation 5')),
    ((SELECT id FROM jogos WHERE titulo = 'Elden Ring' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), (SELECT id FROM plataformas WHERE nome = 'Xbox Series X/S')),
    ((SELECT id FROM jogos WHERE titulo = 'God of War Ragnarök' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), (SELECT id FROM plataformas WHERE nome = 'PC')),
    ((SELECT id FROM jogos WHERE titulo = 'God of War Ragnarök' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), (SELECT id FROM plataformas WHERE nome = 'PlayStation 5')),
    ((SELECT id FROM jogos WHERE titulo = 'God of War Ragnarök' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), (SELECT id FROM plataformas WHERE nome = 'PlayStation 4')),
    ((SELECT id FROM jogos WHERE titulo = 'Grand Theft Auto V' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), (SELECT id FROM plataformas WHERE nome = 'PC')),
    ((SELECT id FROM jogos WHERE titulo = 'Grand Theft Auto V' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), (SELECT id FROM plataformas WHERE nome = 'PlayStation 5')),
    ((SELECT id FROM jogos WHERE titulo = 'Grand Theft Auto V' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), (SELECT id FROM plataformas WHERE nome = 'Xbox Series X/S')),
    ((SELECT id FROM jogos WHERE titulo = 'Forza Horizon 5' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), (SELECT id FROM plataformas WHERE nome = 'PC')),
    ((SELECT id FROM jogos WHERE titulo = 'Forza Horizon 5' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), (SELECT id FROM plataformas WHERE nome = 'Xbox Series X/S')),
    ((SELECT id FROM jogos WHERE titulo = 'Final Fantasy VII Rebirth' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), (SELECT id FROM plataformas WHERE nome = 'PlayStation 5')),
    ((SELECT id FROM jogos WHERE titulo = 'Final Fantasy VII Rebirth' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), (SELECT id FROM plataformas WHERE nome = 'PC'));

-- 10. Vínculo de plataformas dos jogos da Loja 2 (nintendo-indie-arena)
INSERT IGNORE INTO jogos_plataforma (jogo_id, plataforma_id) VALUES
    ((SELECT id FROM jogos WHERE titulo = 'The Legend of Zelda: Tears of the Kingdom' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'Nintendo Switch')),
    ((SELECT id FROM jogos WHERE titulo = 'Super Mario Bros. Wonder' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'Nintendo Switch')),
    ((SELECT id FROM jogos WHERE titulo = 'Elden Ring' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'PC')),
    ((SELECT id FROM jogos WHERE titulo = 'Elden Ring' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'PlayStation 5')),
    ((SELECT id FROM jogos WHERE titulo = 'Elden Ring' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'Xbox Series X/S')),
    ((SELECT id FROM jogos WHERE titulo = 'EA SPORTS FC 25' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'Nintendo Switch')),
    ((SELECT id FROM jogos WHERE titulo = 'EA SPORTS FC 25' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'PlayStation 5')),
    ((SELECT id FROM jogos WHERE titulo = 'EA SPORTS FC 25' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'PC'));
