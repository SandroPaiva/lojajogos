# SaaS — Loja de Jogos (Multi-Tenant + RBAC Configurável + Mídia)

Plataforma SaaS Multi-Tenant de e-commerce para lojas de jogos desenvolvida em **PHP 8+ (POO + PDO)** e **MySQL 8 / MariaDB (InnoDB)**.

Cada loja (*tenant*) opera de forma isolada dentro da mesma base de dados (**Shared Database, Shared Schema** com isolamento por `loja_id`), possuindo catálogo próprio, imagens e gameplays, categorias, perfis de acesso configuráveis/clonáveis, controle de cotas de equipe por plano SaaS, bloqueio de login simultâneo e histórico financeiro de pedidos.

---

## 1. Principais Recursos da Plataforma

### 1.1 Cadastro Completo de Jogos com Redimensionamento Automático de Imagens e Gameplay
- **Imagem Principal do Jogo (Capa)**: envio seguro de arquivo (`JPG`, `PNG`, `WEBP`, `GIF` de até 32 MB, validado via `finfo` + `getimagesize()`) ou URL externa.
- **Redimensionamento e Compressão Automática**: imagens enviadas com resolução ou tamanho acima do ideal são reduzidas proporcionalmente antes de concluir o salvamento (pré-otimização `<canvas>` no navegador + redimensionamento definitivo no servidor via GD/Pillow para até `1280×720` / `~450 KB` na capa e até `1600×900` / `~550 KB` nas telas, em formato `.webp` otimizado).
- **Até 4 Imagens Opcionais com as Telas do Game (Screenshots)**: slots independentes (`Tela 1` a `Tela 4`) armazenados na tabela `jogos_imagens`, permitindo envio, substituição individual ou remoção na edição.
- **Link de Gameplay no YouTube**: validação de URLs (`youtube.com/watch?v=...`, `youtu.be/...`, `youtube.com/shorts/...`) e reprodução integrada (`youtube-nocookie.com/embed/...`) na página de detalhes do jogo (`acao=detalhes_jogo`).

### 1.2 Perfis de Acesso Configuráveis, Clonagem e Cotas por Plano SaaS
Cada loja já nasce com 4 categorias base de perfil (**ADM da Loja**, **Gerente da Loja**, **Vendedor da Loja** e **Cliente da Loja**) e pode **configurar item a item** o que cada perfil pode acessar, além de **criar novos perfis** ou **clonar perfis existentes** em 1 clique (`acao=admin_perfis`).

| Tipo Base do Perfil | Plano **FREE** | Plano **PRO** | Plano **ENTERPRISE** |
| :--- | :---: | :---: | :---: |
| **ADM da Loja** (`admin`) | 1 usuário | 1 usuário | 1 usuário |
| **Gerente da Loja** (`gerente`) | 1 usuário | 1 usuário | **Ilimitado** |
| **Vendedor da Loja** (`vendedor`) | 1 usuário | **4 usuários** | **Ilimitado** |
| **Cliente da Loja** (`cliente`) | **Ilimitado** | **Ilimitado** | **Ilimitado** |

> Perfis personalizados ou clonados permanecem vinculados a uma categoria base (`tipo_base`) e compartilham a mesma cota do plano da loja (com bloqueio transacional `SELECT ... FOR UPDATE` para impedir extrapolação concorrente).

#### Itens Configuráveis por Perfil (12 Permissões Granulares)
- **Loja & Compras**: `catalogo.ver`, `carrinho.comprar`, `pedidos.meus`
- **Catálogo & Estoque**: `painel.acessar`, `jogos.cadastrar`, `estoque.ajustar`, `jogos.excluir`, `cadastros.gerenciar`
- **Vendas & Pedidos da Loja**: `pedidos_loja.ver`, `pedidos_loja.gerenciar` (com estorno automático de estoque ao cancelar pedido)
- **Equipe & Perfis**: `usuarios.gerenciar`, `perfis.gerenciar`

### 1.3 Sessão Única Anti-Login Simultâneo e Expiração ao Fechar o Navegador
- **Derrubada automática de login simultâneo (qualquer plano)**: a cada novo login, o sistema gera um novo `sessao_token_ativo` criptográfico e grava o `ultimo_login_ip` no banco. Caso exista outra sessão aberta com o mesmo login em outro local/dispositivo, ela é imediatamente encerrada na próxima requisição e redirecionada para a tela de login exibindo a mensagem com o **IP de onde o novo login foi realizado**.
- **Encerramento ao fechar o navegador**: utiliza cookies estritos de sessão (`session.cookie_lifetime = 0`, `HttpOnly`, `SameSite=Lax`), cabeçalhos HTTP `Cache-Control: no-store` em todas as telas autenticadas e verificação complementar via `sessionStorage` + `BroadcastChannel` (garantindo novo login obrigatório ao fechar e reabrir o navegador mesmo quando a opção *"Continuar de onde parei"* estiver ativada no navegador, sem afetar o uso normal de múltiplas abas abertas).

---

## 2. Estrutura de Diretórios

```text
lojajogos/
├── classes/
│   ├── Carrinho.php      # Carrinho isolado por loja_id com trava de estoque
│   ├── Categoria.php     # CRUD de categorias isolado por loja_id
│   ├── Fabricante.php    # Listagem e cadastro de fabricantes da rede SaaS
│   ├── Jogo.php          # Catálogo, capa, 4 telas (jogos_imagens), YouTube e CRUD transacional
│   ├── Loja.php          # Gestão de tenants, troca de plano com validação de cota e onboarding SaaS
│   ├── Pedido.php        # Checkout transacional (FOR UPDATE), itens_pedido e gestão de status/estorno
│   ├── PerfilAcesso.php  # RBAC configurável, clonagem de perfis e verificação de cotas por plano
│   ├── Plataforma.php    # Listagem e cadastro de plataformas da rede SaaS
│   ├── UploadImagem.php  # Validação MIME/dimensões e armazenamento seguro em public/uploads/jogos
│   └── Usuario.php       # Cadastro com trava de cota do plano e login com token único + IP
├── config/
│   ├── .htaccess            # Bloqueia acesso HTTP externo à pasta de configuração
│   ├── Database.example.php # Modelo versionado sem credenciais reais para novos servidores
│   ├── Database.php         # Credenciais locais do servidor (ignorado pelo .gitignore)
│   └── Security.php         # Sessão sem persistência pós-fechamento, CSRF, sessão única e guards RBAC
├── public/
│   ├── css/style.css     # Tema responsivo da loja, galeria de mídia e painel de gestão
│   ├── img/              # Capas e telas SVG leves dos jogos de demonstração
│   └── uploads/          # Diretório protegido por .htaccess para imagens enviadas pelos lojistas
├── views/
│   ├── admin/
│   │   ├── _subnav.php     # Submenu dinâmico do painel conforme permissões ativas do perfil
│   │   ├── cadastros.php   # Gestão de categorias da loja, fabricantes e plataformas
│   │   ├── jogo_form.php   # Cadastro/edição de jogo com upload de capa, 4 telas e link YouTube
│   │   ├── painel.php      # Dashboard da loja, ajuste rápido de estoque/preço e gestão de pedidos
│   │   ├── perfil_form.php # Criação, edição granular de itens e clonagem editável de perfis
│   │   ├── perfis.php      # Listagem e clonagem em 1 clique de perfis de acesso da loja
│   │   └── usuarios.php    # Gestão de usuários da loja, cotas do plano SaaS e status de sessão/IP
│   ├── partials/
│   │   ├── footer.php      # Rodapé padrão
│   │   └── header.php      # Cabeçalho contextual por permissão + guarda de fechamento do navegador
│   ├── cadastro.php        # Auto-cadastro de clientes por loja
│   ├── carrinho.php        # Gestão do carrinho via POST + botão Finalizar Compra
│   ├── detalhes_jogo.php   # Galeria interativa (capa + 4 telas) + player YouTube de gameplay
│   ├── lista_jogos.php     # Catálogo com miniaturas, indicadores de mídia, busca e filtros
│   ├── login.php           # Login com seletor de loja e alertas de sessão derrubada por IP
│   ├── lojas.php           # Vitrine pública das lojas ativas na plataforma SaaS
│   ├── nova_loja.php       # Onboarding SaaS: cria nova loja + 4 perfis padrão + categorias + ADM
│   └── pedidos.php         # Histórico detalhado de pedidos e itens comprados pelo cliente
├── .gitignore              # Ignora config/Database.php, .env*, uploads dinâmicos, logs e dumps
├── .htaccess               # Proteção HTTP contra acesso a pastas internas/SQL e limite de upload 32M
├── index.php               # Front Controller governado pelas permissões configuráveis
├── setup.sql               # Script idempotente completo (DDL + Seeds para planos Free, Pro e Enterprise)
└── README.md               # Documentação oficial e registro contínuo de alterações
```

---

## 3. Instalação, Credenciais Exclusivas do Servidor e Banco de Dados

### 3.1 Configurar o arquivo de credenciais no servidor (`config/Database.php`)
Por segurança, o arquivo `config/Database.php` **existe somente no servidor** e está bloqueado no `.gitignore` para não ser enviado ao GitHub. Ao implantar o sistema em um novo servidor:

```bash
cp /var/www/html/lojajogos/config/Database.example.php /var/www/html/lojajogos/config/Database.php
```

Em seguida, edite `config/Database.php` apenas no servidor informando o usuário e a senha do MySQL (ou defina as variáveis de ambiente `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`). Caso o arquivo não exista no servidor, o `index.php` intercepta a inicialização com status HTTP `503` e instrui a criação a partir do modelo, sem expor caminhos internos.

### 3.2 Criar ou atualizar o banco MySQL
Para uma instalação limpa em um novo ambiente MySQL 8+ / MariaDB:

```bash
sudo mysql < /var/www/html/lojajogos/setup.sql
```

*(Caso precise recriar o banco completamente do zero em desenvolvimento: `sudo mysql -e "DROP DATABASE IF EXISTS lojajogos;" && sudo mysql < /var/www/html/lojajogos/setup.sql`.)*

> **Compatibilidade Apache / AppArmor (`pcre.jit`)**: O bootstrap (`index.php` e `config/Security.php`) define automaticamente `ini_set('pcre.jit', '0')`, evitando o aviso `Allocation of JIT memory failed` quando o Apache roda sob políticas restritivas de memória executável no Linux.

---

## 4. Contas de Demonstração (Seeds Multi-Tenant)

| Loja (Tenant) | Plano | Perfil Inicial | E-mail | Senha |
| :--- | :---: | :--- | :--- | :--- |
| **Pixel Vault Games** (`pixel-vault`) | **PRO** | ADM da Loja | `admin@lojajogos.local` | `SenhaSegura123` |
| **Pixel Vault Games** (`pixel-vault`) | **PRO** | Gerente da Loja | `gerente@lojajogos.local` | `Cliente123!` |
| **Pixel Vault Games** (`pixel-vault`) | **PRO** | Vendedor da Loja | `vendedor@lojajogos.local` | `Cliente123!` |
| **Pixel Vault Games** (`pixel-vault`) | **PRO** | Cliente da Loja | `cliente@lojajogos.local` | `Cliente123!` |
| **Nintendo & Indie Arena** (`nintendo-indie-arena`) | **ENTERPRISE** | ADM da Loja | `admin@arena.local` | `SenhaSegura123` |
| **Nintendo & Indie Arena** (`nintendo-indie-arena`) | **ENTERPRISE** | Cliente da Loja | `cliente@arena.local` | `Cliente123!` |
| **Retro Arcade Pocket** (`retro-arcade`) | **FREE** | ADM da Loja | `admin@retro.local` | `SenhaSegura123` |

---

## 5. Mapa de Rotas (`index.php?acao=...`)

- **Públicas / SaaS**: `lojas`, `nova_loja`, `criar_loja` (`POST`), `login`, `logar` (`POST`), `cadastro`, `registrar` (`POST`), `logout` (`POST`/`GET`).
- **Catálogo & Compras**: `listar`, `detalhes_jogo`, `ver_carrinho`, `add_carrinho` (`POST`), `atualizar_carrinho` (`POST`), `remover_carrinho` (`POST`), `limpar_carrinho` (`POST`), `finalizar_compra` (`POST`), `meus_pedidos`.
- **Gestão de Catálogo & Pedidos**: `admin`, `admin_jogo_form`, `admin_salvar_jogo` (`POST` multipart), `admin_ajustar_estoque` (`POST`), `admin_excluir_jogo` (`POST`), `admin_status_pedido` (`POST`), `admin_cadastros`, `admin_salvar_categoria` (`POST`), `admin_excluir_categoria` (`POST`), `admin_salvar_fabricante` (`POST`), `admin_salvar_plataforma` (`POST`).
- **Gestão de Usuários, Planos e Perfis RBAC**: `admin_usuarios`, `admin_salvar_usuario` (`POST`), `admin_atualizar_usuario` (`POST`), `admin_excluir_usuario` (`POST`), `admin_alterar_plano` (`POST`), `admin_perfis`, `admin_perfil_form`, `admin_salvar_perfil` (`POST`), `admin_clonar_perfil` (`POST`), `admin_excluir_perfil` (`POST`).

---

## 6. Histórico de Alterações e Processo de Evolução

> *Esta seção documenta todas as análises e alterações estruturais realizadas no projeto e é atualizada a cada nova modificação.*

### [2026-12-26 — Fase 3] — Redimensionamento Automático de Imagens Grandes, Proteção de Credenciais Exclusivas no Servidor e `.gitignore`
1. **Redimensionamento e Compressão Automática de Imagens (`classes/UploadImagem.php`, `views/admin/jogo_form.php`, `.htaccess`)**:
   - Ampliado o limite de recepção de upload para até **32 MB por arquivo** (`64 MB` por requisição) e implementado redimensionamento proporcional automático antes de concluir o salvamento: **Capa** reduzida para até `1280×720 px` (`<= 450 KB`) e **Telas** reduzidas para até `1600×900 px` (`<= 550 KB`) em `.webp` otimizado (suportando tanto extensão GD do PHP quanto Python 3 + Pillow instalado no servidor, além de pré-otimização `<canvas>` no navegador).
2. **Proteção de Credenciais Somente no Servidor e Bloqueio HTTP (`.gitignore`, `config/Database.example.php`, `config/Database.php`, `index.php`, `.htaccess`)**:
   - Criado o `.gitignore` excluindo `config/Database.php`, `config/*.local.php`, `.env*`, uploads dinâmicos (`public/uploads/jogos/*`), logs e dumps SQL do envio ao GitHub, e executado `git rm --cached` em `config/Database.php` e nos uploads já versionados anteriormente (preservando todos os arquivos físicos no servidor).
   - Criado o modelo público `config/Database.example.php` sem segredos e adicionada verificação de segurança em `index.php` (HTTP 503 amigável quando `config/Database.php` ainda não foi configurado no servidor) + bloqueio de execução direta em `Database.php`.
   - Adicionados arquivos `.htaccess` na raiz e em `config/`, `classes/` e `views/` bloqueando listagem de diretórios e qualquer tentativa de acesso HTTP externo direto a `config/Database.php`, `setup.sql`, `.git` e templates internos.

### [2026-12-26 — Correção PCRE JIT no Apache] — Compatibilidade com restrição de memória executável do Apache/AppArmor
1. **Inicialização (`index.php`, `config/Security.php`)**: adicionado `ini_set('pcre.jit', '0')` no bootstrap para impedir o warning `preg_match(): Allocation of JIT memory failed` em ambientes Linux/Apache com proteção contra memória gravável e executável (`W^X` / AppArmor).
2. **Extração de ID do YouTube (`classes/Jogo.php`)**: substituída a expressão regular de `Jogo::extrairYoutubeId()` por parsing nativo com `parse_url()`, `parse_str()` e `strspn()`.
3. **Independência da extensão `mbstring` (`classes/Loja.php`, `classes/PerfilAcesso.php`)**: adicionado mapeamento completo de acentos maiúsculos/minúsculos e fallback nativo para `substr()`, garantindo funcionamento mesmo em ambientes PHP sem `ext-mbstring` habilitada.

### [2026-12-26 — Fase 2] — Mídias de Jogos (Capa + 4 Telas + YouTube), RBAC Configurável com Clonagem, Cotas por Plano e Sessão Única
1. **Mídias e Gameplay no Cadastro de Jogos (`setup.sql`, `classes/UploadImagem.php`, `classes/Jogo.php`, `views/admin/jogo_form.php`, `views/detalhes_jogo.php`)**:
   - Adicionada a coluna `youtube_url` em `jogos` e criada a tabela `jogos_imagens` (`ordem` de `1` a `4` com `CHECK (ordem BETWEEN 1 AND 4)` e `UNIQUE (jogo_id, ordem)`).
   - Criada a classe `UploadImagem` com validação real de MIME (`finfo`), dimensões (`getimagesize`), limite de 2 MB, nomes criptográficos aleatórios em `public/uploads/jogos/` e bloqueio de execução de scripts via `.htaccess`.
   - Criada a página `views/detalhes_jogo.php` com galeria interativa (capa principal + até 4 telas do game) e player embarcado de gameplay do YouTube (`youtube-nocookie.com`).
2. **Perfis de Acesso Configuráveis, Clonagem e Limites de Usuários por Plano (`classes/PerfilAcesso.php`, `views/admin/perfis.php`, `views/admin/perfil_form.php`, `views/admin/usuarios.php`)**:
   - Criadas as tabelas `perfis_acesso` e `perfil_permissoes` com 12 permissões granulares sincronizadas em tempo real a cada requisição.
   - Implementados os 4 tipos base (`ADM da Loja`, `Gerente da Loja`, `Vendedor da Loja` e `Cliente da Loja`) com validação transacional (`FOR UPDATE`) das cotas por plano: **Free** (1 por perfil de equipe, clientes ilimitados), **Pro** (1 ADM, 1 Gerente, 4 Vendedores, clientes ilimitados) e **Enterprise** (1 ADM, Gerentes, Vendedores e Clientes ilimitados).
   - Criadas as interfaces para ativar/desativar itens de acesso por perfil, criar novos perfis personalizados e clonar perfis existentes em 1 clique ou editando antes de salvar.
3. **Bloqueio de Login Simultâneo com Exibição de IP e Expiração ao Fechar o Navegador (`config/Security.php`, `classes/Usuario.php`, `views/partials/header.php`)**:
   - Adicionadas as colunas `sessao_token_ativo`, `ultimo_login_ip` e `ultimo_login_em` em `usuarios`. Ao efetuar login em outro local, o token anterior é invalidado e a sessão derrubada recebe alerta informando o IP do novo acesso.
   - Configurados cookies de sessão sem persistência (`lifetime = 0`, `HttpOnly`, `SameSite=Lax`), cabeçalhos `Cache-Control: no-store` e guarda `sessionStorage` + `BroadcastChannel` para exigir novo login sempre que o navegador for encerrado e reaberto.

### [2026-12-26 — Fase 1] — Auditoria Completa, Modelagem Multi-Tenant SaaS e Fechamento dos Fluxos de Loja e Admin
1. **Banco de Dados (`setup.sql`)**: conversão para script idempotente Multi-Tenant (`lojas`, isolamento por `loja_id`, criação de `itens_pedido` e seeds iniciais).
2. **Camada de Domínio e Segurança (`config/`, `classes/`)**: criação de `Security.php`, `Loja.php`, `Fabricante.php`, `Plataforma.php`, proteção CSRF, correções em `Usuario.php`, `Carrinho.php` e checkout transacional completo em `Pedido.php`.
3. **Views e Painel (`index.php`, `views/`, `public/css/style.css`)**: criação da vitrine SaaS, onboarding de lojas, cadastro de clientes, carrinho via `POST`, histórico de pedidos e painel inicial do lojista.
