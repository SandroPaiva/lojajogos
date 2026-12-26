<?php

// Controla exibição de erros por variável de ambiente (ativo apenas fora de produção)
$appEnv = getenv('APP_ENV') ?: 'development';
if ($appEnv !== 'production') {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED);
}

require_once __DIR__ . '/config/Database.php';
require_once __DIR__ . '/config/Security.php';
require_once __DIR__ . '/classes/Loja.php';
require_once __DIR__ . '/classes/Usuario.php';
require_once __DIR__ . '/classes/Categoria.php';
require_once __DIR__ . '/classes/Fabricante.php';
require_once __DIR__ . '/classes/Plataforma.php';
require_once __DIR__ . '/classes/Jogo.php';
require_once __DIR__ . '/classes/Carrinho.php';
require_once __DIR__ . '/classes/Pedido.php';

Security::iniciarSessao();
Security::gerarTokenCsrf();

$database = new Database();
$db = $database->getConnection();

$lojaModel = new Loja($db);
$lojas_ativas = $lojaModel->listarAtivas();

$acao = $_GET['acao'] ?? 'listar';

// Contador global do carrinho para o cabeçalho quando o usuário está autenticado
$qtd_carrinho = 0;
if (!empty($_SESSION['usuario_logado']) && !empty($_SESSION['loja_id']) && !empty($_SESSION['usuario_id'])) {
    $carrinhoHeader = new Carrinho($db);
    $qtd_carrinho = $carrinhoHeader->contarItens((int)$_SESSION['loja_id'], (int)$_SESSION['usuario_id']);
}

switch ($acao) {
    // =========================================================================
    // VITRINE SAAS E ONBOARDING DE NOVAS LOJAS (TENANTS)
    // =========================================================================
    case 'lojas':
        require_once __DIR__ . '/views/lojas.php';
        break;

    case 'nova_loja':
        $erro = null;
        $form_dados = [
            'nome_loja' => '',
            'slug' => '',
            'descricao' => '',
            'plano' => 'pro',
            'nome_admin' => '',
            'email_admin' => '',
        ];
        require_once __DIR__ . '/views/nova_loja.php';
        break;

    case 'criar_loja':
        Security::exigirPostComCsrf('nova_loja');

        $form_dados = [
            'nome_loja' => trim((string)($_POST['nome_loja'] ?? '')),
            'slug' => trim((string)($_POST['slug'] ?? '')),
            'descricao' => trim((string)($_POST['descricao'] ?? '')),
            'plano' => trim((string)($_POST['plano'] ?? 'pro')),
            'nome_admin' => trim((string)($_POST['nome_admin'] ?? '')),
            'email_admin' => trim((string)($_POST['email_admin'] ?? '')),
        ];
        $senhaAdmin = (string)($_POST['senha_admin'] ?? '');

        $res = $lojaModel->criarComAdmin(
            $form_dados['nome_loja'],
            $form_dados['slug'],
            $form_dados['descricao'],
            $form_dados['plano'],
            $form_dados['nome_admin'],
            $form_dados['email_admin'],
            $senhaAdmin
        );

        if ($res['sucesso']) {
            session_regenerate_id(true);
            $_SESSION['usuario_logado'] = true;
            $_SESSION['loja_id'] = $res['loja_id'];
            $_SESSION['loja_nome'] = $res['loja_nome'];
            $_SESSION['loja_slug'] = $res['loja_slug'];
            $_SESSION['loja_plano'] = $form_dados['plano'];
            $_SESSION['usuario_id'] = $res['usuario_id'];
            $_SESSION['usuario_nome'] = $res['usuario_nome'];
            $_SESSION['usuario_email'] = $res['usuario_email'];
            $_SESSION['usuario_papel'] = 'admin';

            Security::setFlash('sucesso', $res['mensagem'] . ' Bem-vindo ao seu painel administrativo.');
            header('Location: index.php?acao=admin');
            exit;
        }

        $erro = $res['mensagem'];
        require_once __DIR__ . '/views/nova_loja.php';
        break;

    // =========================================================================
    // AUTENTICAÇÃO E AUTO-CADASTRO POR LOJA
    // =========================================================================
    case 'login':
        if (!empty($_SESSION['usuario_logado']) && empty($_GET['loja']) && empty($_GET['trocar'])) {
            header('Location: index.php?acao=listar');
            exit;
        }
        $erro = null;
        $loja_selecionada_slug = $_GET['loja'] ?? ($_SESSION['loja_slug'] ?? ($lojas_ativas[0]['slug'] ?? ''));
        require_once __DIR__ . '/views/login.php';
        break;

    case 'logar':
        Security::exigirPostComCsrf('login');

        $loja_id = (int)($_POST['loja_id'] ?? 0);
        $email = trim((string)($_POST['email'] ?? ''));
        $senha = (string)($_POST['senha'] ?? '');

        $lojaEscolhida = $lojaModel->buscarPorId($loja_id);
        $usuario = new Usuario($db);

        if ($lojaEscolhida && $usuario->fazerLogin($loja_id, $email, $senha)) {
            session_regenerate_id(true);
            $_SESSION['usuario_logado'] = true;
            $_SESSION['loja_id'] = (int)$lojaEscolhida['id'];
            $_SESSION['loja_nome'] = $lojaEscolhida['nome'];
            $_SESSION['loja_slug'] = $lojaEscolhida['slug'];
            $_SESSION['loja_plano'] = $lojaEscolhida['plano'];
            $_SESSION['usuario_id'] = $usuario->id;
            $_SESSION['usuario_nome'] = $usuario->nome;
            $_SESSION['usuario_email'] = $usuario->email;
            $_SESSION['usuario_papel'] = $usuario->papel;

            Security::setFlash('sucesso', "Bem-vindo(a), {$usuario->nome}! Você está na loja {$lojaEscolhida['nome']}.");
            header('Location: index.php?acao=listar');
            exit;
        }

        $erro = 'E-mail ou senha incorretos para a loja selecionada.';
        $loja_selecionada_slug = $lojaEscolhida['slug'] ?? ($lojas_ativas[0]['slug'] ?? '');
        require_once __DIR__ . '/views/login.php';
        break;

    case 'cadastro':
        $erro = null;
        $loja_selecionada_slug = $_GET['loja'] ?? ($_SESSION['loja_slug'] ?? ($lojas_ativas[0]['slug'] ?? ''));
        $form_cadastro = ['nome' => '', 'email' => ''];
        require_once __DIR__ . '/views/cadastro.php';
        break;

    case 'registrar':
        Security::exigirPostComCsrf('cadastro');

        $loja_id = (int)($_POST['loja_id'] ?? 0);
        $nome = trim((string)($_POST['nome'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $senha = (string)($_POST['senha'] ?? '');
        $confirmar_senha = (string)($_POST['confirmar_senha'] ?? '');

        $form_cadastro = ['nome' => $nome, 'email' => $email];
        $lojaEscolhida = $lojaModel->buscarPorId($loja_id);
        $loja_selecionada_slug = $lojaEscolhida['slug'] ?? ($lojas_ativas[0]['slug'] ?? '');

        if (!$lojaEscolhida) {
            $erro = 'Selecione uma loja válida para criar sua conta.';
            require_once __DIR__ . '/views/cadastro.php';
            break;
        }

        if ($senha !== $confirmar_senha) {
            $erro = 'A confirmação de senha não confere.';
            require_once __DIR__ . '/views/cadastro.php';
            break;
        }

        $usuario = new Usuario($db);
        $usuario->loja_id = $loja_id;
        $usuario->nome = $nome;
        $usuario->email = $email;
        $usuario->senha = $senha;
        $usuario->papel = 'cliente'; // Auto-cadastro público cria sempre perfil de cliente

        if ($usuario->registrar()) {
            Security::setFlash('sucesso', 'Conta criada com sucesso! Faça seu login para começar a comprar.');
            header('Location: index.php?acao=login&loja=' . urlencode($lojaEscolhida['slug']));
            exit;
        }

        $erro = $usuario->erro ?: 'Não foi possível concluir seu cadastro.';
        require_once __DIR__ . '/views/cadastro.php';
        break;

    case 'logout':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Security::exigirPostComCsrf('login');
        }
        Security::encerrarSessao();
        header('Location: index.php?acao=login');
        exit;

    // =========================================================================
    // ÁREA DO CLIENTE (CATÁLOGO, CARRINHO, CHECKOUT E PEDIDOS DA LOJA ATUAL)
    // =========================================================================
    case 'listar':
        Security::exigirLogin();

        $loja_id = (int)$_SESSION['loja_id'];
        $categoria_filtro = isset($_GET['categoria_id']) && (int)$_GET['categoria_id'] > 0
            ? (int)$_GET['categoria_id']
            : null;
        $busca_filtro = isset($_GET['q']) && trim((string)$_GET['q']) !== ''
            ? trim((string)$_GET['q'])
            : null;

        $categoriaModel = new Categoria($db);
        $categorias_loja = $categoriaModel->listarPorLoja($loja_id);

        $jogoModel = new Jogo($db);
        $lista_jogo = $jogoModel->listarPorLoja($loja_id, $categoria_filtro, $busca_filtro);

        require_once __DIR__ . '/views/lista_jogos.php';
        break;

    case 'add_carrinho':
        Security::exigirLogin();
        Security::exigirPostComCsrf('listar');

        $loja_id = (int)$_SESSION['loja_id'];
        $usuario_id = (int)$_SESSION['usuario_id'];
        $jogo_id = (int)($_POST['jogo_id'] ?? 0);
        $quantidade = max(1, (int)($_POST['quantidade'] ?? 1));

        if ($jogo_id <= 0) {
            Security::setFlash('erro', 'Jogo inválido.');
            header('Location: index.php?acao=listar');
            exit;
        }

        $carrinho = new Carrinho($db);
        $res = $carrinho->adicionarItem($loja_id, $usuario_id, $jogo_id, $quantidade);

        if ($res['sucesso']) {
            Security::setFlash('sucesso', $res['mensagem']);
            header('Location: index.php?acao=ver_carrinho');
            exit;
        }

        Security::setFlash('erro', $res['mensagem']);
        header('Location: index.php?acao=listar');
        exit;

    case 'ver_carrinho':
        Security::exigirLogin();

        $loja_id = (int)$_SESSION['loja_id'];
        $usuario_id = (int)$_SESSION['usuario_id'];

        $carrinho = new Carrinho($db);
        $itens_carrinho = $carrinho->listarItens($loja_id, $usuario_id);

        require_once __DIR__ . '/views/carrinho.php';
        break;

    case 'atualizar_carrinho':
        Security::exigirLogin();
        Security::exigirPostComCsrf('ver_carrinho');

        $loja_id = (int)$_SESSION['loja_id'];
        $usuario_id = (int)$_SESSION['usuario_id'];
        $jogo_id = (int)($_POST['jogo_id'] ?? 0);
        $quantidade = (int)($_POST['quantidade'] ?? 0);

        $carrinho = new Carrinho($db);
        $res = $carrinho->atualizarQuantidade($loja_id, $usuario_id, $jogo_id, $quantidade);
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);

        header('Location: index.php?acao=ver_carrinho');
        exit;

    case 'remover_carrinho':
        Security::exigirLogin();
        Security::exigirPostComCsrf('ver_carrinho');

        $loja_id = (int)$_SESSION['loja_id'];
        $usuario_id = (int)$_SESSION['usuario_id'];
        $jogo_id = (int)($_POST['jogo_id'] ?? 0);
        $remover_tudo = !empty($_POST['remover_tudo']);

        if ($jogo_id > 0) {
            $carrinho = new Carrinho($db);
            $carrinho->removerItem($loja_id, $usuario_id, $jogo_id, $remover_tudo);
            Security::setFlash('sucesso', 'Carrinho atualizado.');
        }

        header('Location: index.php?acao=ver_carrinho');
        exit;

    case 'limpar_carrinho':
        Security::exigirLogin();
        Security::exigirPostComCsrf('ver_carrinho');

        $carrinho = new Carrinho($db);
        $carrinho->limparCarrinho((int)$_SESSION['loja_id'], (int)$_SESSION['usuario_id']);
        Security::setFlash('sucesso', 'Seu carrinho foi esvaziado.');

        header('Location: index.php?acao=ver_carrinho');
        exit;

    case 'finalizar_compra':
        Security::exigirLogin();
        Security::exigirPostComCsrf('ver_carrinho');

        $pedido = new Pedido($db);
        $res = $pedido->finalizarCarrinho((int)$_SESSION['loja_id'], (int)$_SESSION['usuario_id']);

        if ($res['sucesso']) {
            Security::setFlash('sucesso', $res['mensagem']);
            header('Location: index.php?acao=meus_pedidos');
            exit;
        }

        Security::setFlash('erro', $res['mensagem']);
        header('Location: index.php?acao=ver_carrinho');
        exit;

    case 'meus_pedidos':
        Security::exigirLogin();

        $pedido = new Pedido($db);
        $historico_pedidos = $pedido->listaHistorico((int)$_SESSION['loja_id'], (int)$_SESSION['usuario_id']);

        require_once __DIR__ . '/views/pedidos.php';
        break;

    // =========================================================================
    // PAINEL ADMINISTRATIVO DO LOJISTA (ISOLADO POR TENANT / LOJA_ID)
    // =========================================================================
    case 'admin':
        Security::exigirAdmin();

        $loja_id = (int)$_SESSION['loja_id'];
        $loja_atual = $lojaModel->buscarPorId($loja_id);
        $metricas = $lojaModel->obterMetricasPainel($loja_id);
        $jogos_loja = (new Jogo($db))->listarPorLoja($loja_id);
        $pedidos_loja = (new Pedido($db))->listarPedidosLoja($loja_id);

        require_once __DIR__ . '/views/admin/painel.php';
        break;

    case 'admin_jogo_form':
        Security::exigirAdmin();

        $loja_id = (int)$_SESSION['loja_id'];
        $jogo_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $jogo_edicao = null;

        if ($jogo_id > 0) {
            $jogo_edicao = (new Jogo($db))->buscarPorId($loja_id, $jogo_id);
            if (!$jogo_edicao) {
                Security::setFlash('erro', 'Jogo não encontrado nesta loja.');
                header('Location: index.php?acao=admin');
                exit;
            }
        }

        $categorias_loja = (new Categoria($db))->listarPorLoja($loja_id);
        $fabricantes = (new Fabricante($db))->listarTodos();
        $plataformas = (new Plataforma($db))->listarTodas();

        require_once __DIR__ . '/views/admin/jogo_form.php';
        break;

    case 'admin_salvar_jogo':
        Security::exigirAdmin();
        Security::exigirPostComCsrf('admin');

        $loja_id = (int)$_SESSION['loja_id'];
        $jogo_id = (int)($_POST['id'] ?? 0);
        $plataformas_ids = isset($_POST['plataformas']) && is_array($_POST['plataformas'])
            ? $_POST['plataformas']
            : [];

        $jogoModel = new Jogo($db);
        if ($jogo_id > 0) {
            $res = $jogoModel->atualizar($loja_id, $jogo_id, $_POST, $plataformas_ids);
        } else {
            $res = $jogoModel->criar($loja_id, $_POST, $plataformas_ids);
        }

        if ($res['sucesso']) {
            Security::setFlash('sucesso', $res['mensagem']);
            header('Location: index.php?acao=admin');
            exit;
        }

        Security::setFlash('erro', $res['mensagem']);
        $redirectUrl = 'index.php?acao=admin_jogo_form' . ($jogo_id > 0 ? '&id=' . $jogo_id : '');
        header('Location: ' . $redirectUrl);
        exit;

    case 'admin_excluir_jogo':
        Security::exigirAdmin();
        Security::exigirPostComCsrf('admin');

        $loja_id = (int)$_SESSION['loja_id'];
        $jogo_id = (int)($_POST['jogo_id'] ?? 0);

        $res = (new Jogo($db))->excluir($loja_id, $jogo_id);
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);

        header('Location: index.php?acao=admin');
        exit;

    case 'admin_cadastros':
        Security::exigirAdmin();

        $loja_id = (int)$_SESSION['loja_id'];
        $categorias_loja = (new Categoria($db))->listarPorLoja($loja_id);
        $fabricantes = (new Fabricante($db))->listarTodos();
        $plataformas = (new Plataforma($db))->listarTodas();

        require_once __DIR__ . '/views/admin/cadastros.php';
        break;

    case 'admin_salvar_categoria':
        Security::exigirAdmin();
        Security::exigirPostComCsrf('admin_cadastros');

        $res = (new Categoria($db))->criar((int)$_SESSION['loja_id'], (string)($_POST['nome'] ?? ''));
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);

        header('Location: index.php?acao=admin_cadastros');
        exit;

    case 'admin_excluir_categoria':
        Security::exigirAdmin();
        Security::exigirPostComCsrf('admin_cadastros');

        $res = (new Categoria($db))->excluir((int)$_SESSION['loja_id'], (int)($_POST['categoria_id'] ?? 0));
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);

        header('Location: index.php?acao=admin_cadastros');
        exit;

    case 'admin_salvar_fabricante':
        Security::exigirAdmin();
        Security::exigirPostComCsrf('admin_cadastros');

        $res = (new Fabricante($db))->criar(
            (string)($_POST['nome'] ?? ''),
            isset($_POST['site_url']) ? (string)$_POST['site_url'] : null
        );
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);

        header('Location: index.php?acao=admin_cadastros');
        exit;

    case 'admin_salvar_plataforma':
        Security::exigirAdmin();
        Security::exigirPostComCsrf('admin_cadastros');

        $res = (new Plataforma($db))->criar((string)($_POST['nome'] ?? ''));
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);

        header('Location: index.php?acao=admin_cadastros');
        exit;

    default:
        http_response_code(404);
        $titulo_pagina = 'Página não encontrada';
        require_once __DIR__ . '/views/partials/header.php';
        echo '<div class="card"><h2>404 — Página não encontrada</h2><p>A ação solicitada não existe.</p><a class="btn" href="index.php?acao=listar">Voltar ao início</a></div>';
        require_once __DIR__ . '/views/partials/footer.php';
        break;
}
