-- ============================================================================
-- SETUP DO BANCO DE DADOS - SAAS LOJA DE JOGOS (MULTI-TENANT + RBAC + MÍDIA)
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
-- ============================================================================

-- Tabela raiz do SaaS (Tenants): cada registro representa uma loja independente
CREATE TABLE IF NOT EXISTS lojas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    slug VARCHAR(60) NOT NULL UNIQUE,
    descricao VARCHAR(255) NULL,
    plano ENUM('free', 'pro', 'enterprise') NOT NULL DEFAULT 'free',
    ativa TINYINT(1) NOT NULL DEFAULT 1,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dicionários globais compartilhados na plataforma SaaS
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

-- Perfis de acesso configuráveis e clonáveis por loja (RBAC Multi-Tenant)
-- tipo_base define em qual cota do plano SaaS o usuário vinculado é contabilizado
CREATE TABLE IF NOT EXISTS perfis_acesso (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loja_id INT NOT NULL,
    nome VARCHAR(80) NOT NULL,
    descricao VARCHAR(255) NULL,
    tipo_base ENUM('admin', 'gerente', 'vendedor', 'cliente') NOT NULL,
    sistema TINYINT(1) NOT NULL DEFAULT 0,
    padrao_cliente TINYINT(1) NOT NULL DEFAULT 0,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_perfis_loja_nome UNIQUE (loja_id, nome),
    CONSTRAINT fk_perfis_loja FOREIGN KEY (loja_id) REFERENCES lojas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Permissões granulares ativas em cada perfil de acesso
CREATE TABLE IF NOT EXISTS perfil_permissoes (
    perfil_id INT NOT NULL,
    permissao VARCHAR(60) NOT NULL,
    PRIMARY KEY (perfil_id, permissao),
    CONSTRAINT fk_pp_perfil FOREIGN KEY (perfil_id) REFERENCES perfis_acesso(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Categorias isoladas por loja
CREATE TABLE IF NOT EXISTS categorias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loja_id INT NOT NULL,
    nome VARCHAR(50) NOT NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_categorias_loja_nome UNIQUE (loja_id, nome),
    CONSTRAINT fk_categorias_loja FOREIGN KEY (loja_id) REFERENCES lojas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catálogo de jogos isolado por loja (inclui capa principal e link de gameplay no YouTube)
CREATE TABLE IF NOT EXISTS jogos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loja_id INT NOT NULL,
    titulo VARCHAR(150) NOT NULL,
    descricao TEXT NULL,
    preco DECIMAL(10,2) NOT NULL,
    estoque INT NOT NULL DEFAULT 0,
    imagem_url VARCHAR(255) NULL,
    youtube_url VARCHAR(255) NULL,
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

-- Até 4 imagens opcionais com as telas (screenshots) do game
CREATE TABLE IF NOT EXISTS jogos_imagens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    jogo_id INT NOT NULL,
    ordem TINYINT NOT NULL,
    imagem_url VARCHAR(255) NOT NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_jogos_imagens_ordem CHECK (ordem BETWEEN 1 AND 4),
    CONSTRAINT uq_jogos_imagens_slot UNIQUE (jogo_id, ordem),
    CONSTRAINT fk_jogos_imagens_jogo FOREIGN KEY (jogo_id) REFERENCES jogos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Relação N:N entre os jogos e plataformas
CREATE TABLE IF NOT EXISTS jogos_plataforma (
    jogo_id INT NOT NULL,
    plataforma_id INT NOT NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (jogo_id, plataforma_id),
    CONSTRAINT fk_jp_jogo FOREIGN KEY (jogo_id) REFERENCES jogos(id) ON DELETE CASCADE,
    CONSTRAINT fk_jp_plataforma FOREIGN KEY (plataforma_id) REFERENCES plataformas(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Usuários isolados por loja, vinculados a um perfil configurável e com controle de sessão única
CREATE TABLE IF NOT EXISTS usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loja_id INT NOT NULL,
    perfil_id INT NOT NULL,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    senha VARCHAR(255) NOT NULL,
    papel ENUM('cliente', 'vendedor', 'gerente', 'admin') NOT NULL DEFAULT 'cliente',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    sessao_token_ativo VARCHAR(128) NULL DEFAULT NULL,
    ultimo_login_ip VARCHAR(45) NULL DEFAULT NULL,
    ultimo_login_em DATETIME NULL DEFAULT NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_usuarios_loja_email UNIQUE (loja_id, email),
    CONSTRAINT fk_usuarios_loja FOREIGN KEY (loja_id) REFERENCES lojas(id) ON DELETE CASCADE,
    CONSTRAINT fk_usuarios_perfil FOREIGN KEY (perfil_id) REFERENCES perfis_acesso(id) ON DELETE RESTRICT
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
    preco_unitario DECIMAL(10,2) NOT NULL,
    CONSTRAINT chk_itens_pedido_qtd CHECK (quantidade > 0),
    CONSTRAINT chk_itens_pedido_preco CHECK (preco_unitario >= 0),
    CONSTRAINT uq_itens_pedido_jogo UNIQUE (pedido_id, jogo_id),
    CONSTRAINT fk_itens_pedido_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos(id) ON DELETE CASCADE,
    CONSTRAINT fk_itens_pedido_jogo FOREIGN KEY (jogo_id) REFERENCES jogos(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- CARGA INICIAL DE DADOS (SEEDS MULTI-TENANT — PLANOS FREE, PRO E ENTERPRISE)
-- ============================================================================

-- 1. Três Lojas demonstrando os 3 planos SaaS (PRO, ENTERPRISE e FREE)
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
    ),
    (
        'Retro Arcade Pocket',
        'retro-arcade',
        'Loja compacta no plano Free focada em clássicos retrô e indies.',
        'free',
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

-- 4. Perfis de acesso padrão para cada loja (ADM, Gerente, Vendedor e Cliente)
INSERT IGNORE INTO perfis_acesso (loja_id, nome, descricao, tipo_base, sistema, padrao_cliente)
SELECT l.id, 'ADM da Loja', 'Acesso total à administração, equipe, perfis e catálogo da loja.', 'admin', 1, 0 FROM lojas l;

INSERT IGNORE INTO perfis_acesso (loja_id, nome, descricao, tipo_base, sistema, padrao_cliente)
SELECT l.id, 'Gerente da Loja', 'Gerencia catálogo, estoque, pedidos e cadastro de usuários da loja.', 'gerente', 1, 0 FROM lojas l;

INSERT IGNORE INTO perfis_acesso (loja_id, nome, descricao, tipo_base, sistema, padrao_cliente)
SELECT l.id, 'Vendedor da Loja', 'Atua no atendimento, consulta/gestão de pedidos e ajuste de estoque.', 'vendedor', 1, 0 FROM lojas l;

INSERT IGNORE INTO perfis_acesso (loja_id, nome, descricao, tipo_base, sistema, padrao_cliente)
SELECT l.id, 'Cliente da Loja', 'Navega pelo catálogo, assiste gameplays, gerencia carrinho e realiza compras.', 'cliente', 1, 1 FROM lojas l;

-- 5. Permissões iniciais dos perfis padrão
-- 5.1 ADM da Loja: todas as permissões
INSERT IGNORE INTO perfil_permissoes (perfil_id, permissao)
SELECT p.id, perm.chave
FROM perfis_acesso p
CROSS JOIN (
    SELECT 'catalogo.ver' AS chave UNION ALL
    SELECT 'carrinho.comprar' UNION ALL
    SELECT 'pedidos.meus' UNION ALL
    SELECT 'painel.acessar' UNION ALL
    SELECT 'jogos.cadastrar' UNION ALL
    SELECT 'jogos.excluir' UNION ALL
    SELECT 'estoque.ajustar' UNION ALL
    SELECT 'cadastros.gerenciar' UNION ALL
    SELECT 'pedidos_loja.ver' UNION ALL
    SELECT 'pedidos_loja.gerenciar' UNION ALL
    SELECT 'usuarios.gerenciar' UNION ALL
    SELECT 'perfis.gerenciar'
) perm
WHERE p.tipo_base = 'admin' AND p.sistema = 1;

-- 5.2 Gerente da Loja
INSERT IGNORE INTO perfil_permissoes (perfil_id, permissao)
SELECT p.id, perm.chave
FROM perfis_acesso p
CROSS JOIN (
    SELECT 'catalogo.ver' AS chave UNION ALL
    SELECT 'carrinho.comprar' UNION ALL
    SELECT 'pedidos.meus' UNION ALL
    SELECT 'painel.acessar' UNION ALL
    SELECT 'jogos.cadastrar' UNION ALL
    SELECT 'jogos.excluir' UNION ALL
    SELECT 'estoque.ajustar' UNION ALL
    SELECT 'cadastros.gerenciar' UNION ALL
    SELECT 'pedidos_loja.ver' UNION ALL
    SELECT 'pedidos_loja.gerenciar' UNION ALL
    SELECT 'usuarios.gerenciar'
) perm
WHERE p.tipo_base = 'gerente' AND p.sistema = 1;

-- 5.3 Vendedor da Loja
INSERT IGNORE INTO perfil_permissoes (perfil_id, permissao)
SELECT p.id, perm.chave
FROM perfis_acesso p
CROSS JOIN (
    SELECT 'catalogo.ver' AS chave UNION ALL
    SELECT 'carrinho.comprar' UNION ALL
    SELECT 'pedidos.meus' UNION ALL
    SELECT 'painel.acessar' UNION ALL
    SELECT 'jogos.cadastrar' UNION ALL
    SELECT 'estoque.ajustar' UNION ALL
    SELECT 'pedidos_loja.ver' UNION ALL
    SELECT 'pedidos_loja.gerenciar'
) perm
WHERE p.tipo_base = 'vendedor' AND p.sistema = 1;

-- 5.4 Cliente da Loja
INSERT IGNORE INTO perfil_permissoes (perfil_id, permissao)
SELECT p.id, perm.chave
FROM perfis_acesso p
CROSS JOIN (
    SELECT 'catalogo.ver' AS chave UNION ALL
    SELECT 'carrinho.comprar' UNION ALL
    SELECT 'pedidos.meus'
) perm
WHERE p.tipo_base = 'cliente' AND p.sistema = 1;

-- 6. Categorias por loja
INSERT IGNORE INTO categorias (loja_id, nome) VALUES
    ((SELECT id FROM lojas WHERE slug = 'pixel-vault'), 'RPG'),
    ((SELECT id FROM lojas WHERE slug = 'pixel-vault'), 'Ação'),
    ((SELECT id FROM lojas WHERE slug = 'pixel-vault'), 'Aventura'),
    ((SELECT id FROM lojas WHERE slug = 'pixel-vault'), 'Mundo Aberto'),
    ((SELECT id FROM lojas WHERE slug = 'pixel-vault'), 'Corrida'),
    ((SELECT id FROM lojas WHERE slug = 'pixel-vault'), 'Terror'),
    ((SELECT id FROM lojas WHERE slug = 'pixel-vault'), 'Estratégia'),
    ((SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'), 'Aventura'),
    ((SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'), 'Plataforma'),
    ((SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'), 'Esportes'),
    ((SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'), 'RPG'),
    ((SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'), 'Luta'),
    ((SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'), 'Simulação'),
    ((SELECT id FROM lojas WHERE slug = 'retro-arcade'), 'Plataforma'),
    ((SELECT id FROM lojas WHERE slug = 'retro-arcade'), 'RPG'),
    ((SELECT id FROM lojas WHERE slug = 'retro-arcade'), 'Aventura');

-- 7. Usuários iniciais por loja (Admin: SenhaSegura123 | Equipe/Cliente: Cliente123!)
INSERT IGNORE INTO usuarios (loja_id, perfil_id, nome, email, senha, papel) VALUES
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        (SELECT id FROM perfis_acesso WHERE nome = 'ADM da Loja' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')),
        'Admin Pixel Vault',
        'admin@lojajogos.local',
        '$2y$12$QGxEdGbP3rlaXL0IsECis.kyHt.rYDrdksy6cp8nTEe3lP2GlkRo.',
        'admin'
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        (SELECT id FROM perfis_acesso WHERE nome = 'Gerente da Loja' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')),
        'Gerente Pixel Vault',
        'gerente@lojajogos.local',
        '$2y$12$CPAIATgdUmfR4cTyURMSZO9C5IkKfp6.ADcx.YchJIXj0iz9EfML2',
        'gerente'
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        (SELECT id FROM perfis_acesso WHERE nome = 'Vendedor da Loja' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')),
        'Vendedor Pixel Vault',
        'vendedor@lojajogos.local',
        '$2y$12$CPAIATgdUmfR4cTyURMSZO9C5IkKfp6.ADcx.YchJIXj0iz9EfML2',
        'vendedor'
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        (SELECT id FROM perfis_acesso WHERE nome = 'Cliente da Loja' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')),
        'Cliente Pixel Vault',
        'cliente@lojajogos.local',
        '$2y$12$CPAIATgdUmfR4cTyURMSZO9C5IkKfp6.ADcx.YchJIXj0iz9EfML2',
        'cliente'
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'),
        (SELECT id FROM perfis_acesso WHERE nome = 'ADM da Loja' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')),
        'Admin Arena',
        'admin@arena.local',
        '$2y$12$QGxEdGbP3rlaXL0IsECis.kyHt.rYDrdksy6cp8nTEe3lP2GlkRo.',
        'admin'
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'),
        (SELECT id FROM perfis_acesso WHERE nome = 'Cliente da Loja' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')),
        'Cliente Arena',
        'cliente@arena.local',
        '$2y$12$CPAIATgdUmfR4cTyURMSZO9C5IkKfp6.ADcx.YchJIXj0iz9EfML2',
        'cliente'
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'retro-arcade'),
        (SELECT id FROM perfis_acesso WHERE nome = 'ADM da Loja' AND loja_id = (SELECT id FROM lojas WHERE slug = 'retro-arcade')),
        'Admin Retro Free',
        'admin@retro.local',
        '$2y$12$QGxEdGbP3rlaXL0IsECis.kyHt.rYDrdksy6cp8nTEe3lP2GlkRo.',
        'admin'
    );

-- 8. Jogos iniciais com capas SVG locais e links de gameplay no YouTube
INSERT IGNORE INTO jogos (loja_id, titulo, descricao, preco, estoque, imagem_url, youtube_url, categoria_id, fabricante_id) VALUES
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        'Elden Ring',
        'RPG de ação em mundo aberto ambientado nas Terras Intermédias, criado por Hidetaka Miyazaki e George R. R. Martin.',
        250.00,
        15,
        'public/img/cover_elden_ring.svg',
        'https://www.youtube.com/watch?v=E3Huy2cdih0',
        (SELECT id FROM categorias WHERE nome = 'RPG' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')),
        (SELECT id FROM fabricantes WHERE nome = 'FromSoftware')
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        'God of War Ragnarök',
        'Kratos e Atreus embarcam em uma jornada mítica pelos Nove Reinos antes da chegada do Ragnarök.',
        299.90,
        20,
        'public/img/cover_gow.svg',
        'https://www.youtube.com/watch?v=EE-4GvjKcfs',
        (SELECT id FROM categorias WHERE nome = 'Ação' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')),
        (SELECT id FROM fabricantes WHERE nome = 'Sony Interactive Entertainment')
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        'Grand Theft Auto V',
        'Explore o mundo aberto de Los Santos e Blaine County em três histórias interligadas.',
        149.90,
        30,
        'public/img/cover_gtav.svg',
        'https://www.youtube.com/watch?v=QkkoHAzjnUs',
        (SELECT id FROM categorias WHERE nome = 'Mundo Aberto' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')),
        (SELECT id FROM fabricantes WHERE nome = 'Rockstar Games')
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        'Forza Horizon 5',
        'Lidere expedições pelas paisagens vibrantes e em constante evolução do México.',
        249.00,
        18,
        'public/img/cover_forza5.svg',
        'https://www.youtube.com/watch?v=FYH9n37B7Yw',
        (SELECT id FROM categorias WHERE nome = 'Corrida' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')),
        (SELECT id FROM fabricantes WHERE nome = 'Xbox Game Studios')
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'pixel-vault'),
        'Final Fantasy VII Rebirth',
        'Cloud e seus aliados escapam de Midgar em busca de Sephiroth (item sem estoque para teste de bloqueio).',
        319.90,
        0,
        'public/img/cover_ff7.svg',
        'https://www.youtube.com/watch?v=Q56cRDseTGQ',
        (SELECT id FROM categorias WHERE nome = 'RPG' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')),
        (SELECT id FROM fabricantes WHERE nome = 'Square Enix')
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'),
        'The Legend of Zelda: Tears of the Kingdom',
        'Explore as terras e os céus imensos de Hyrule nesta sequência épica de aventura.',
        349.90,
        12,
        'public/img/cover_zelda.svg',
        'https://www.youtube.com/watch?v=uHGShqcAHlQ',
        (SELECT id FROM categorias WHERE nome = 'Aventura' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')),
        (SELECT id FROM fabricantes WHERE nome = 'Nintendo')
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'),
        'Super Mario Bros. Wonder',
        'Jogabilidade clássica lateral do Mario virada de cabeça para baixo com as Flores Fenomenais.',
        299.00,
        25,
        'public/img/cover_mario.svg',
        'https://www.youtube.com/watch?v=XvQNlGKNC6o',
        (SELECT id FROM categorias WHERE nome = 'Plataforma' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')),
        (SELECT id FROM fabricantes WHERE nome = 'Nintendo')
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'),
        'Elden Ring',
        'Edição promocional da Arena para o premiado RPG de ação da FromSoftware.',
        229.90,
        5,
        'public/img/cover_elden_ring.svg',
        'https://www.youtube.com/watch?v=E3Huy2cdih0',
        (SELECT id FROM categorias WHERE nome = 'RPG' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')),
        (SELECT id FROM fabricantes WHERE nome = 'FromSoftware')
    ),
    (
        (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena'),
        'EA SPORTS FC 25',
        'Mais maneiras de vencer pelo clube com o novo Rush 5x5 e o sistema tático FC IQ.',
        279.90,
        22,
        'public/img/cover_fc25.svg',
        'https://www.youtube.com/watch?v=pBM2xyco_Kg',
        (SELECT id FROM categorias WHERE nome = 'Esportes' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')),
        (SELECT id FROM fabricantes WHERE nome = 'Electronic Arts')
    );

-- 9. Telas de exemplo (screenshots 1..4) para Elden Ring na Loja 1
INSERT IGNORE INTO jogos_imagens (jogo_id, ordem, imagem_url) VALUES
    ((SELECT id FROM jogos WHERE titulo = 'Elden Ring' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), 1, 'public/img/screen_1.svg'),
    ((SELECT id FROM jogos WHERE titulo = 'Elden Ring' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), 2, 'public/img/screen_2.svg'),
    ((SELECT id FROM jogos WHERE titulo = 'Elden Ring' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), 3, 'public/img/screen_3.svg'),
    ((SELECT id FROM jogos WHERE titulo = 'Elden Ring' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), 4, 'public/img/screen_4.svg');

-- 10. Vínculo de plataformas dos jogos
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
    ((SELECT id FROM jogos WHERE titulo = 'Final Fantasy VII Rebirth' AND loja_id = (SELECT id FROM lojas WHERE slug = 'pixel-vault')), (SELECT id FROM plataformas WHERE nome = 'PC')),
    ((SELECT id FROM jogos WHERE titulo = 'The Legend of Zelda: Tears of the Kingdom' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'Nintendo Switch')),
    ((SELECT id FROM jogos WHERE titulo = 'Super Mario Bros. Wonder' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'Nintendo Switch')),
    ((SELECT id FROM jogos WHERE titulo = 'Elden Ring' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'PC')),
    ((SELECT id FROM jogos WHERE titulo = 'Elden Ring' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'PlayStation 5')),
    ((SELECT id FROM jogos WHERE titulo = 'Elden Ring' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'Xbox Series X/S')),
    ((SELECT id FROM jogos WHERE titulo = 'EA SPORTS FC 25' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'Nintendo Switch')),
    ((SELECT id FROM jogos WHERE titulo = 'EA SPORTS FC 25' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'PlayStation 5')),
    ((SELECT id FROM jogos WHERE titulo = 'EA SPORTS FC 25' AND loja_id = (SELECT id FROM lojas WHERE slug = 'nintendo-indie-arena')), (SELECT id FROM plataformas WHERE nome = 'PC'));
