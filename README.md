# SaaS — Loja de Jogos (Multi-Tenant)

Plataforma SaaS Multi-Tenant de e-commerce para lojas de jogos desenvolvida em **PHP 8+ (POO + PDO)** e **MySQL 8 / MariaDB (InnoDB)**.

Cada loja (*tenant*) opera de forma isolada dentro da mesma base de dados (**Shared Database, Shared Schema** com isolamento por `loja_id`), possuindo seu próprio catálogo, categorias, preços, controle de estoque, clientes, carrinhos e histórico financeiro de pedidos.

---

## 1. Arquitetura Multi-Tenant e Modelagem de Dados

- **Tabela Raiz de Tenants (`lojas`)**: armazena nome, `slug` único, descrição, plano SaaS (`free`, `pro`, `enterprise`) e status de ativação.
- **Tabelas Isoladas por Tenant (`loja_id`)**:
  - `categorias` — `UNIQUE (loja_id, nome)`: cada loja organiza suas próprias categorias.
  - `jogos` — `UNIQUE (loja_id, titulo)`: duas lojas diferentes podem vender o mesmo título com preços e estoques independentes.
  - `usuarios` — `UNIQUE (loja_id, email)`: contas de `admin` (lojista) e `cliente` pertencem a cada loja.
  - `carrinho` — `UNIQUE (usuario_id, jogo_id)` + validação de `loja_id` contra ataques IDOR entre tenants.
  - `pedidos` e `itens_pedido` — cabeçalho financeiro por loja + itens comprados com `preco_unitario` histórico preservado.
- **Dicionários Compartilhados da Rede SaaS**:
  - `fabricantes`, `plataformas` e a tabela associativa N:N `jogos_plataforma`.

---

## 2. Estrutura de Diretórios

```text
lojajogos/
├── classes/
│   ├── Carrinho.php      # Carrinho isolado por loja_id com trava de limite de estoque
│   ├── Categoria.php     # CRUD de categorias isolado por loja_id
│   ├── Fabricante.php    # Listagem e cadastro de fabricantes da rede SaaS
│   ├── Jogo.php          # Catálogo, filtros e CRUD transacional com plataformas (N:N)
│   ├── Loja.php          # Gestão de tenants, métricas do painel e onboarding SaaS transacional
│   ├── Pedido.php        # Checkout transacional do carrinho (FOR UPDATE), baixa de estoque e histórico
│   ├── Plataforma.php    # Listagem e cadastro de plataformas da rede SaaS
│   └── Usuario.php       # Registro validado e autenticação Bcrypt por loja_id
├── config/
│   ├── Database.php      # Conexão PDO utf8mb4 com suporte a variáveis de ambiente
│   └── Security.php      # Sessão HttpOnly/SameSite, CSRF, Flash Messages, Guards e escape XSS
├── public/
│   └── css/
│       └── style.css     # Tema responsivo da plataforma SaaS e painel administrativo
├── views/
│   ├── admin/
│   │   ├── cadastros.php # Gestão de categorias da loja, fabricantes e plataformas
│   │   ├── jogo_form.php # Formulário de criação e edição de jogos + plataformas
│   │   └── painel.php    # Dashboard do lojista (KPIs, catálogo e pedidos da loja)
│   ├── partials/
│   │   ├── footer.php    # Rodapé padrão
│   │   └── header.php    # Cabeçalho, barra de navegação contextual e mensagens flash
│   ├── cadastro.php      # Auto-cadastro de clientes por loja
│   ├── carrinho.php      # Gestão do carrinho via POST + botão Finalizar Compra
│   ├── lista_jogos.php   # Catálogo da loja com busca por título e filtro por categoria
│   ├── login.php         # Login com seletor de loja (tenant)
│   ├── lojas.php         # Vitrine pública das lojas ativas na plataforma SaaS
│   ├── nova_loja.php     # Onboarding SaaS: cria nova loja + categorias iniciais + usuário Admin
│   └── pedidos.php       # Histórico detalhado de pedidos e itens comprados pelo cliente
├── index.php             # Front Controller com rotas públicas, de cliente e administrativas
├── setup.sql             # Script idempotente de criação do banco, usuário, tabelas e seeds
└── README.md             # Documentação oficial e registro contínuo de alterações
```

---

## 3. Instalação e Configuração do Banco de Dados

### Pré-requisitos
- PHP 8.1+ com extensão `pdo_mysql` habilitada (testado em PHP 8.5)
- MySQL 8.0+ / 8.4+ ou MariaDB 10.6+
- Servidor Web Apache/Nginx apontando para `/var/www/html/lojajogos` (ou servidor embutido do PHP)

### Passo 1 — Criar e popular o banco MySQL
Execute o script idempotente `setup.sql` com privilégios administrativos do MySQL:

```bash
sudo mysql < /var/www/html/lojajogos/setup.sql
```

> Caso já tenha criado uma versão anterior do banco sem as colunas multi-tenant (`loja_id`) e deseje recriar do zero em ambiente de desenvolvimento:
> ```bash
> sudo mysql -e "DROP DATABASE IF EXISTS lojajogos;" && sudo mysql < /var/www/html/lojajogos/setup.sql
> ```

O script cria automaticamente:
- O banco `lojajogos` (`utf8mb4_unicode_ci`)
- O usuário local `loja_user`@`localhost` (senha padrão: `SenhaForte123!`)
- Todas as 10 tabelas com `ENGINE=InnoDB`, chaves estrangeiras e `CHECK` constraints
- **2 lojas SaaS pré-configuradas** com catálogos, preços e estoques próprios (incluindo 1 título esgotado para teste de bloqueio de estoque)

### Passo 2 — Variáveis de Ambiente (Opcional)
`config/Database.php` e `index.php` funcionam imediatamente com os valores locais do `setup.sql`, mas aceitam sobrescrita via ambiente:

| Variável | Padrão Local | Descrição |
| :--- | :--- | :--- |
| `APP_ENV` | `development` | Define `production` para ocultar `display_errors` na tela |
| `DB_HOST` | `localhost` | Host do servidor MySQL |
| `DB_NAME` | `lojajogos` | Nome do banco de dados |
| `DB_USER` | `loja_user` | Usuário de conexão |
| `DB_PASS` | `SenhaForte123!` | Senha do banco de dados |

### Passo 3 — Acessar a Aplicação
- Via Apache local: `http://localhost/lojajogos/`
- Ou via servidor embutido do PHP:
  ```bash
  php -S localhost:8080 -t /var/www/html/lojajogos
  ```

---

## 4. Contas de Demonstração (Seeds Multi-Tenant)

| Loja (Tenant) | Slug | Perfil | E-mail | Senha |
| :--- | :--- | :--- | :--- | :--- |
| **Pixel Vault Games** | `pixel-vault` | Admin (Lojista) | `admin@lojajogos.local` | `SenhaSegura123` |
| **Pixel Vault Games** | `pixel-vault` | Cliente | `cliente@lojajogos.local` | `Cliente123!` |
| **Nintendo & Indie Arena** | `nintendo-indie-arena` | Admin (Lojista) | `admin@arena.local` | `SenhaSegura123` |
| **Nintendo & Indie Arena** | `nintendo-indie-arena` | Cliente | `cliente@arena.local` | `Cliente123!` |

Além das duas lojas acima, qualquer visitante pode acessar **`+ Criar Minha Loja`** (`index.php?acao=nova_loja`) para criar um novo tenant SaaS instantaneamente.

---

## 5. Práticas de Segurança e Concorrência Implementadas

1. **Prevenção contra SQL Injection**: PDO com `ATTR_EMULATE_PREPARES => false` e *Prepared Statements* em 100% das consultas.
2. **Isolamento Multi-Tenant anti-IDOR**: todas as leituras e escritas validam `loja_id` da sessão ativa contra o registro alvo (impedindo que um usuário da Loja A manipule produtos, categorias ou carrinhos da Loja B).
3. **Senhas Seguras**: `password_hash(..., PASSWORD_DEFAULT)` e `password_verify()`, sem `strip_tags()` ou `trim()` destrutivos na senha.
4. **Proteção de Sessão**: cookies `HttpOnly` + `SameSite=Lax`, `session_regenerate_id(true)` no login (prevenindo *Session Fixation*) e limpeza completa de cookie no logout.
5. **Proteção CSRF e Verbos HTTP**: todas as ações que alteram estado (login, cadastro, onboarding de loja, adicionar/alterar/remover do carrinho, finalizar compra, logout e CRUD admin) exigem método `POST` com validação de token CSRF (`hash_equals`).
6. **Prevenção contra XSS**: escape centralizado via `Security::e()` (`htmlspecialchars` com `ENT_QUOTES` e `UTF-8`) em todas as views.
7. **Controle Transacional e Concorrência de Estoque**: `Pedido::finalizarCarrinho()` utiliza transações ACID (`beginTransaction` / `commit` / `rollBack`) e `SELECT ... FOR UPDATE` ordenado por `jogo_id ASC` (evitando *race conditions* de estoque negativo e *deadlocks*).

---

## 6. Mapa de Rotas (`index.php?acao=...`)

### Rotas Públicas e SaaS
- `lojas` (`GET`): vitrine de todas as lojas ativas na plataforma.
- `nova_loja` (`GET`) / `criar_loja` (`POST`): onboarding transacional de nova loja SaaS + conta Admin.
- `login` (`GET`) / `logar` (`POST`): autenticação em uma loja específica.
- `cadastro` (`GET`) / `registrar` (`POST`): cadastro de cliente vinculado a uma loja.
- `logout` (`POST`): encerramento seguro da sessão.

### Rotas do Cliente Autenticado
- `listar` (`GET`): catálogo da loja atual com busca e filtro por categoria.
- `ver_carrinho` (`GET`): exibição do carrinho e subtotal/total.
- `add_carrinho` (`POST`): adição ao carrinho respeitando o estoque disponível.
- `atualizar_carrinho` (`POST`): incremento/decremento de quantidade no carrinho.
- `remover_carrinho` (`POST`) / `limpar_carrinho` (`POST`): remoção de item ou limpeza do carrinho.
- `finalizar_compra` (`POST`): checkout transacional gerando `pedidos` + `itens_pedido` e baixando estoque.
- `meus_pedidos` (`GET`): histórico de compras do cliente com itens e preços históricos.

### Rotas Administrativas do Lojista (`papel === 'admin'`)
- `admin` (`GET`): dashboard com indicadores financeiros/estoque, catálogo e pedidos recebidos pela loja.
- `admin_jogo_form` (`GET`) / `admin_salvar_jogo` (`POST`) / `admin_excluir_jogo` (`POST`): CRUD de jogos e vínculo N:N com plataformas.
- `admin_cadastros` (`GET`): tela unificada de cadastros auxiliares.
- `admin_salvar_categoria` (`POST`) / `admin_excluir_categoria` (`POST`): gestão de categorias da loja.
- `admin_salvar_fabricante` (`POST`) / `admin_salvar_plataforma` (`POST`): cadastro de fabricantes e plataformas na rede SaaS.

---

## 7. Histórico de Alterações e Processo de Evolução

> *Esta seção documenta todas as análises e alterações estruturais realizadas no projeto e deve ser atualizada a cada nova modificação.*

### [2026-12-26] — Auditoria Completa, Modelagem Multi-Tenant SaaS e Fechamento dos Fluxos de Loja e Admin
1. **Banco de Dados (`setup.sql`)**:
   - Convertido para script 100% idempotente (`IF NOT EXISTS`, `INSERT IGNORE`) com `ENGINE=InnoDB` explícito e `CHECK` constraints (`preco >= 0`, `estoque >= 0`, `quantidade > 0`, `total >= 0`).
   - Criada a tabela `lojas` (tenants) e adicionado isolamento por `loja_id` nas tabelas `categorias`, `jogos`, `usuarios`, `carrinho` e `pedidos`.
   - Criada a tabela `itens_pedido` (ausente anteriormente) para registrar os jogos, quantidades e `preco_unitario` histórico de cada pedido, além da coluna `status` em `pedidos`.
   - Corrigida a FK de `jogos_plataforma.jogo_id` para `ON DELETE CASCADE` (permitindo exclusão de jogos sem histórico de vendas).
   - Adicionados seeds completos para **2 lojas independentes** (*Pixel Vault Games* e *Nintendo & Indie Arena*), plataformas, fabricantes, categorias por loja, jogos com estoque positivo (mais 1 item esgotado para testes) e usuários `admin` e `cliente` com hashes Bcrypt válidos.
2. **Configuração e Segurança (`config/Database.php`, `config/Security.php`)**:
   - Adicionado suporte a variáveis de ambiente em `Database.php` e código HTTP 500 em falhas de conexão.
   - Criada a classe `Security` centralizando sessão segura (`HttpOnly`, `SameSite=Lax`), tokens CSRF, mensagens flash, guards de rota (`exigirLogin`, `exigirAdmin`) e escape anti-XSS (`Security::e`).
3. **Camada de Domínio (`classes/`)**:
   - Criadas as classes `Loja.php` (incluindo onboarding transacional de novas lojas SaaS), `Fabricante.php` e `Plataforma.php`.
   - Atualizadas `Usuario.php`, `Categoria.php`, `Jogo.php`, `Carrinho.php` e `Pedido.php` para operar com isolamento estrito por `loja_id` e tipagem compatível com PHP 8.5.
   - Corrigidos bugs anteriores: `$usuario->email` não preenchido no login, `$_SESSION['usuario_papel']` ausente na sessão, falta de validação de jogo inexistente e `inTransaction()` antes de `rollBack()` em `Pedido.php`, e falta de verificação de estoque ao adicionar itens ao carrinho.
   - Implementado `Pedido::finalizarCarrinho()` integrando `carrinho` &rarr; `pedidos` &rarr; `itens_pedido` &rarr; baixa de `estoque` com `SELECT ... FOR UPDATE` ordenado por `jogo_id`.
4. **Roteamento, Views e Painel Administrativo (`index.php`, `views/`, `public/css/style.css`)**:
   - Refatorado `index.php` com suporte a todas as rotas de vitrine SaaS, onboarding, autenticação, compras e painel do lojista.
   - Corrigidos problemas de HTML/segurança nas views originais (`lista_jogos.php` sem estrutura HTML completa e sem `htmlspecialchars` em categoria/fabricante, erro de login impresso antes do `<!DOCTYPE html>`, `colspan='4'` em tabela de 5 colunas em `carrinho.php`, remoção de itens via `GET` convertida para `POST` com CSRF).
   - Criados layout compartilhado (`header.php` / `footer.php`), tema CSS (`public/css/style.css`), telas `lojas.php`, `nova_loja.php`, `cadastro.php`, `pedidos.php` e o painel administrativo completo (`views/admin/painel.php`, `jogo_form.php`, `cadastros.php`).
