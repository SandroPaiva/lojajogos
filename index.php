<?php

define('APP_INIT', true);

// Desativa o compilador JIT do PCRE para compatibilidade com políticas de segurança do Apache/AppArmor (MemoryDenyWriteExecute)
ini_set('pcre.jit', '0');

$appEnv = getenv('APP_ENV') ?: 'development';
if ($appEnv !== 'production') {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED);
}

// Garante que o arquivo exclusivo do servidor com as credenciais do banco exista antes de inicializar o sistema
$caminhoDatabaseConfig = __DIR__ . '/config/Database.php';
if (!is_file($caminhoDatabaseConfig)) {
    http_response_code(503);
    exit(
        '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><title>Configuração Pendente</title></head>'
        . '<body style="font-family:system-ui,sans-serif;background:#0f172a;color:#f1f5f9;padding:2rem;">'
        . '<div style="max-width:640px;margin:2rem auto;background:#1e293b;border:1px solid #334155;border-radius:10px;padding:1.5rem;">'
        . '<h2 style="margin-top:0;color:#fca5a5;">Configuração de Credenciais Ausente no Servidor</h2>'
        . '<p>O arquivo <code>config/Database.php</code> não está presente neste servidor (ele é ignorado pelo Git por segurança).</p>'
        . '<p>No servidor, copie o modelo <code>config/Database.example.php</code> para <code>config/Database.php</code> e informe as credenciais locais do MySQL.</p>'
        . '</div></body></html>'
    );
}

require_once $caminhoDatabaseConfig;
require_once __DIR__ . '/config/Security.php';
require_once __DIR__ . '/classes/PerfilAcesso.php';
require_once __DIR__ . '/classes/Loja.php';
require_once __DIR__ . '/classes/Usuario.php';
require_once __DIR__ . '/classes/Categoria.php';
require_once __DIR__ . '/classes/Fabricante.php';
require_once __DIR__ . '/classes/Plataforma.php';
require_once __DIR__ . '/classes/UploadImagem.php';
require_once __DIR__ . '/classes/Jogo.php';
require_once __DIR__ . '/classes/Carrinho.php';
require_once __DIR__ . '/classes/Pedido.php';

Security::iniciarSessao();
Security::gerarTokenCsrf();

$database = new Database();
$db = $database->getConnection();

$acao = $_GET['acao'] ?? 'listar';

// Valida sessão única (derrubando login simultâneo com aviso do IP) e recarrega permissões do perfil em tempo real
if ($acao !== 'logout') {
    Security::sincronizarSessaoAtiva($db);
}

$lojaModel = new Loja($db);
$lojas_ativas = $lojaModel->listarAtivas();

// Contador global do carrinho no cabeçalho
$qtd_carrinho = 0;
if (!empty($_SESSION['usuario_logado']) && Security::temPermissao('carrinho.comprar')) {
    $carrinhoHeader = new Carrinho($db);
    $qtd_carrinho = $carrinhoHeader->contarItens((int)$_SESSION['loja_id'], (int)$_SESSION['usuario_id']);
}

switch ($acao) {
    // =========================================================================
    // VITRINE SAAS E ONBOARDING DE NOVAS LOJAS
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
        $ipCliente = Security::obterIpCliente();

        $res = $lojaModel->criarComAdmin(
            $form_dados['nome_loja'],
            $form_dados['slug'],
            $form_dados['descricao'],
            $form_dados['plano'],
            $form_dados['nome_admin'],
            $form_dados['email_admin'],
            $senhaAdmin,
            $ipCliente
        );

        if ($res['sucesso']) {
            session_regenerate_id(true);
            $_SESSION['usuario_logado'] = true;
            $_SESSION['loja_id'] = $res['loja_id'];
            $_SESSION['loja_nome'] = $res['loja_nome'];
            $_SESSION['loja_slug'] = $res['loja_slug'];
            $_SESSION['loja_plano'] = $res['loja_plano'];
            $_SESSION['perfil_id'] = $res['perfil_id'];
            $_SESSION['perfil_nome'] = $res['perfil_nome'];
            $_SESSION['permissoes'] = $res['permissoes'];
            $_SESSION['sessao_token'] = $res['sessao_token'];
            $_SESSION['usuario_id'] = $res['usuario_id'];
            $_SESSION['usuario_nome'] = $res['usuario_nome'];
            $_SESSION['usuario_email'] = $res['usuario_email'];
            $_SESSION['usuario_papel'] = 'admin';
            $_SESSION['acabou_de_logar'] = true;

            Security::setFlash('sucesso', $res['mensagem'] . ' Bem-vindo ao seu painel de gestão.');
            header('Location: index.php?acao=admin');
            exit;
        }

        $erro = $res['mensagem'];
        require_once __DIR__ . '/views/nova_loja.php';
        break;

    // =========================================================================
    // AUTENTICAÇÃO, SESSÃO ÚNICA E AUTO-CADASTRO DE CLIENTES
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
        $ipCliente = Security::obterIpCliente();

        $lojaEscolhida = $lojaModel->buscarPorId($loja_id);
        $usuario = new Usuario($db);

        if ($lojaEscolhida && $usuario->fazerLogin($loja_id, $email, $senha, $ipCliente)) {
            session_regenerate_id(true);
            $_SESSION['usuario_logado'] = true;
            $_SESSION['loja_id'] = (int)$lojaEscolhida['id'];
            $_SESSION['loja_nome'] = $lojaEscolhida['nome'];
            $_SESSION['loja_slug'] = $lojaEscolhida['slug'];
            $_SESSION['loja_plano'] = $lojaEscolhida['plano'];
            $_SESSION['perfil_id'] = $usuario->perfil_id;
            $_SESSION['perfil_nome'] = $usuario->perfil_nome;
            $_SESSION['permissoes'] = $usuario->permissoes;
            $_SESSION['sessao_token'] = $usuario->sessao_token;
            $_SESSION['usuario_id'] = $usuario->id;
            $_SESSION['usuario_nome'] = $usuario->nome;
            $_SESSION['usuario_email'] = $usuario->email;
            $_SESSION['usuario_papel'] = $usuario->papel;
            $_SESSION['acabou_de_logar'] = true;

            Security::setFlash(
                'sucesso',
                "Bem-vindo(a), {$usuario->nome}! Perfil ativo: {$usuario->perfil_nome} ({$lojaEscolhida['nome']})."
            );

            $destinoInicial = in_array('catalogo.ver', $usuario->permissoes, true)
                ? 'listar'
                : (in_array('painel.acessar', $usuario->permissoes, true) ? 'admin' : 'lojas');
            header("Location: index.php?acao={$destinoInicial}");
            exit;
        }

        $erro = 'E-mail ou senha incorretos (ou conta desativada) para a loja selecionada.';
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

        if ($usuario->registrar()) {
            Security::setFlash('sucesso', 'Conta de cliente criada com sucesso! Faça seu login para acessar a loja.');
            header('Location: index.php?acao=login&loja=' . urlencode($lojaEscolhida['slug']));
            exit;
        }

        $erro = $usuario->erro ?: 'Não foi possível concluir seu cadastro.';
        require_once __DIR__ . '/views/cadastro.php';
        break;

    case 'logout':
        $motivo = $_GET['motivo'] ?? '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Security::exigirPostComCsrf('login');
        }

        $lojaSlugAnterior = (string)($_SESSION['loja_slug'] ?? '');
        if (!empty($_SESSION['usuario_id']) && !empty($_SESSION['sessao_token'])) {
            (new Usuario($db))->encerrarSessaoNoBanco(
                (int)$_SESSION['usuario_id'],
                (string)$_SESSION['sessao_token']
            );
        }

        Security::encerrarSessao();

        if ($motivo === 'navegador_fechado') {
            Security::iniciarSessao();
            Security::setFlash('aviso', 'Sua sessão anterior foi encerrada ao fechar o navegador. Faça login novamente.');
        }

        header('Location: index.php?acao=login' . ($lojaSlugAnterior !== '' ? '&loja=' . urlencode($lojaSlugAnterior) : ''));
        exit;

    // =========================================================================
    // CATÁLOGO, DETALHES COM GALERIA + YOUTUBE, CARRINHO E PEDIDOS
    // =========================================================================
    case 'listar':
        Security::exigirLogin();
        if (!Security::temPermissao('catalogo.ver')) {
            if (Security::temPermissao('painel.acessar')) {
                header('Location: index.php?acao=admin');
                exit;
            }
            Security::exigirPermissao('catalogo.ver', 'lojas');
        }

        $loja_id = (int)$_SESSION['loja_id'];
        $categoria_filtro = isset($_GET['categoria_id']) && (int)$_GET['categoria_id'] > 0
            ? (int)$_GET['categoria_id']
            : null;
        $busca_filtro = isset($_GET['q']) && trim((string)$_GET['q']) !== ''
            ? trim((string)$_GET['q'])
            : null;

        $categorias_loja = (new Categoria($db))->listarPorLoja($loja_id);
        $lista_jogo = (new Jogo($db))->listarPorLoja($loja_id, $categoria_filtro, $busca_filtro);

        require_once __DIR__ . '/views/lista_jogos.php';
        break;

    case 'detalhes_jogo':
        Security::exigirPermissao('catalogo.ver', 'lojas');

        $loja_id = (int)$_SESSION['loja_id'];
        $jogo_id = (int)($_GET['id'] ?? 0);
        $jogo = (new Jogo($db))->buscarPorId($loja_id, $jogo_id);

        if (!$jogo) {
            Security::setFlash('erro', 'Jogo não encontrado nesta loja.');
            header('Location: index.php?acao=listar');
            exit;
        }

        require_once __DIR__ . '/views/detalhes_jogo.php';
        break;

    case 'add_carrinho':
        Security::exigirPermissao('carrinho.comprar');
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
        Security::exigirPermissao('carrinho.comprar');

        $itens_carrinho = (new Carrinho($db))->listarItens((int)$_SESSION['loja_id'], (int)$_SESSION['usuario_id']);
        require_once __DIR__ . '/views/carrinho.php';
        break;

    case 'atualizar_carrinho':
        Security::exigirPermissao('carrinho.comprar');
        Security::exigirPostComCsrf('ver_carrinho');

        $res = (new Carrinho($db))->atualizarQuantidade(
            (int)$_SESSION['loja_id'],
            (int)$_SESSION['usuario_id'],
            (int)($_POST['jogo_id'] ?? 0),
            (int)($_POST['quantidade'] ?? 0)
        );
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);
        header('Location: index.php?acao=ver_carrinho');
        exit;

    case 'remover_carrinho':
        Security::exigirPermissao('carrinho.comprar');
        Security::exigirPostComCsrf('ver_carrinho');

        $jogo_id = (int)($_POST['jogo_id'] ?? 0);
        if ($jogo_id > 0) {
            (new Carrinho($db))->removerItem(
                (int)$_SESSION['loja_id'],
                (int)$_SESSION['usuario_id'],
                $jogo_id,
                !empty($_POST['remover_tudo'])
            );
            Security::setFlash('sucesso', 'Carrinho atualizado.');
        }
        header('Location: index.php?acao=ver_carrinho');
        exit;

    case 'limpar_carrinho':
        Security::exigirPermissao('carrinho.comprar');
        Security::exigirPostComCsrf('ver_carrinho');

        (new Carrinho($db))->limparCarrinho((int)$_SESSION['loja_id'], (int)$_SESSION['usuario_id']);
        Security::setFlash('sucesso', 'Seu carrinho foi esvaziado.');
        header('Location: index.php?acao=ver_carrinho');
        exit;

    case 'finalizar_compra':
        Security::exigirPermissao('carrinho.comprar');
        Security::exigirPostComCsrf('ver_carrinho');

        $res = (new Pedido($db))->finalizarCarrinho((int)$_SESSION['loja_id'], (int)$_SESSION['usuario_id']);
        if ($res['sucesso']) {
            Security::setFlash('sucesso', $res['mensagem']);
            $destino = Security::temPermissao('pedidos.meus') ? 'meus_pedidos' : 'listar';
            header("Location: index.php?acao={$destino}");
            exit;
        }

        Security::setFlash('erro', $res['mensagem']);
        header('Location: index.php?acao=ver_carrinho');
        exit;

    case 'meus_pedidos':
        Security::exigirPermissao('pedidos.meus');

        $historico_pedidos = (new Pedido($db))->listaHistorico((int)$_SESSION['loja_id'], (int)$_SESSION['usuario_id']);
        require_once __DIR__ . '/views/pedidos.php';
        break;

    // =========================================================================
    // PAINEL DE GESTÃO DA LOJA (GOVERNADO POR PERMISSÕES CONFIGURÁVEIS)
    // =========================================================================
    case 'admin':
        Security::exigirPermissao('painel.acessar');

        $loja_id = (int)$_SESSION['loja_id'];
        $loja_atual = $lojaModel->buscarPorId($loja_id);
        $metricas = $lojaModel->obterMetricasPainel($loja_id);
        $jogos_loja = (new Jogo($db))->listarPorLoja($loja_id);
        $pedidos_loja = Security::temPermissao('pedidos_loja.ver')
            ? (new Pedido($db))->listarPedidosLoja($loja_id)
            : [];

        require_once __DIR__ . '/views/admin/painel.php';
        break;

    case 'admin_jogo_form':
        Security::exigirPermissao('jogos.cadastrar', 'admin');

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
        Security::exigirPermissao('jogos.cadastrar', 'admin');
        Security::exigirPostComCsrf('admin');

        $loja_id = (int)$_SESSION['loja_id'];
        $jogo_id = (int)($_POST['id'] ?? 0);
        $plataformas_ids = isset($_POST['plataformas']) && is_array($_POST['plataformas'])
            ? $_POST['plataformas']
            : [];

        $jogoModel = new Jogo($db);
        if ($jogo_id > 0) {
            $res = $jogoModel->atualizar($loja_id, $jogo_id, $_POST, $plataformas_ids, $_FILES);
        } else {
            $res = $jogoModel->criar($loja_id, $_POST, $plataformas_ids, $_FILES);
        }

        if ($res['sucesso']) {
            Security::setFlash('sucesso', $res['mensagem']);
            header('Location: index.php?acao=admin');
            exit;
        }

        Security::setFlash('erro', $res['mensagem']);
        header('Location: index.php?acao=admin_jogo_form' . ($jogo_id > 0 ? '&id=' . $jogo_id : ''));
        exit;

    case 'admin_ajustar_estoque':
        Security::exigirPermissao('estoque.ajustar', 'admin');
        Security::exigirPostComCsrf('admin');

        $loja_id = (int)$_SESSION['loja_id'];
        $jogo_id = (int)($_POST['jogo_id'] ?? 0);
        $estoque = (int)($_POST['estoque'] ?? 0);
        $preco = (float)str_replace(',', '.', (string)($_POST['preco'] ?? '0'));

        $res = (new Jogo($db))->ajustarEstoquePreco($loja_id, $jogo_id, $estoque, $preco);
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);
        header('Location: index.php?acao=admin');
        exit;

    case 'admin_excluir_jogo':
        Security::exigirPermissao('jogos.excluir', 'admin');
        Security::exigirPostComCsrf('admin');

        $res = (new Jogo($db))->excluir((int)$_SESSION['loja_id'], (int)($_POST['jogo_id'] ?? 0));
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);
        header('Location: index.php?acao=admin');
        exit;

    case 'admin_status_pedido':
        Security::exigirPermissao('pedidos_loja.gerenciar', 'admin');
        Security::exigirPostComCsrf('admin');

        $res = (new Pedido($db))->atualizarStatus(
            (int)$_SESSION['loja_id'],
            (int)($_POST['pedido_id'] ?? 0),
            (string)($_POST['status'] ?? '')
        );
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);
        header('Location: index.php?acao=admin');
        exit;

    case 'admin_cadastros':
        Security::exigirPermissao('cadastros.gerenciar', 'admin');

        $loja_id = (int)$_SESSION['loja_id'];
        $categorias_loja = (new Categoria($db))->listarPorLoja($loja_id);
        $fabricantes = (new Fabricante($db))->listarTodos();
        $plataformas = (new Plataforma($db))->listarTodas();

        require_once __DIR__ . '/views/admin/cadastros.php';
        break;

    case 'admin_salvar_categoria':
        Security::exigirPermissao('cadastros.gerenciar', 'admin');
        Security::exigirPostComCsrf('admin_cadastros');

        $res = (new Categoria($db))->criar((int)$_SESSION['loja_id'], (string)($_POST['nome'] ?? ''));
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);
        header('Location: index.php?acao=admin_cadastros');
        exit;

    case 'admin_excluir_categoria':
        Security::exigirPermissao('cadastros.gerenciar', 'admin');
        Security::exigirPostComCsrf('admin_cadastros');

        $res = (new Categoria($db))->excluir((int)$_SESSION['loja_id'], (int)($_POST['categoria_id'] ?? 0));
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);
        header('Location: index.php?acao=admin_cadastros');
        exit;

    case 'admin_salvar_fabricante':
        Security::exigirPermissao('cadastros.gerenciar', 'admin');
        Security::exigirPostComCsrf('admin_cadastros');

        $res = (new Fabricante($db))->criar(
            (string)($_POST['nome'] ?? ''),
            isset($_POST['site_url']) ? (string)$_POST['site_url'] : null
        );
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);
        header('Location: index.php?acao=admin_cadastros');
        exit;

    case 'admin_salvar_plataforma':
        Security::exigirPermissao('cadastros.gerenciar', 'admin');
        Security::exigirPostComCsrf('admin_cadastros');

        $res = (new Plataforma($db))->criar((string)($_POST['nome'] ?? ''));
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);
        header('Location: index.php?acao=admin_cadastros');
        exit;

    // =========================================================================
    // GESTÃO DE USUÁRIOS DA LOJA E COTAS POR PLANO SAAS
    // =========================================================================
    case 'admin_usuarios':
        Security::exigirPermissao('usuarios.gerenciar', 'admin');

        $loja_id = (int)$_SESSION['loja_id'];
        $loja_atual = $lojaModel->buscarPorId($loja_id);
        $perfilModel = new PerfilAcesso($db);
        $perfis_loja = $perfilModel->listarPorLoja($loja_id);
        $cotas_plano = $perfilModel->obterResumoCotasLoja($loja_id, $loja_atual['plano'] ?? 'free');
        $usuarios_loja = (new Usuario($db))->listarPorLoja($loja_id);

        require_once __DIR__ . '/views/admin/usuarios.php';
        break;

    case 'admin_salvar_usuario':
        Security::exigirPermissao('usuarios.gerenciar', 'admin');
        Security::exigirPostComCsrf('admin_usuarios');

        $res = (new Usuario($db))->criarNaLoja(
            (int)$_SESSION['loja_id'],
            (int)($_POST['perfil_id'] ?? 0),
            (string)($_POST['nome'] ?? ''),
            (string)($_POST['email'] ?? ''),
            (string)($_POST['senha'] ?? '')
        );
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);
        header('Location: index.php?acao=admin_usuarios');
        exit;

    case 'admin_atualizar_usuario':
        Security::exigirPermissao('usuarios.gerenciar', 'admin');
        Security::exigirPostComCsrf('admin_usuarios');

        $res = (new Usuario($db))->atualizarPerfilUsuario(
            (int)$_SESSION['loja_id'],
            (int)($_POST['usuario_id'] ?? 0),
            (int)($_POST['perfil_id'] ?? 0),
            (int)($_POST['ativo'] ?? 1),
            (int)$_SESSION['usuario_id']
        );
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);
        header('Location: index.php?acao=admin_usuarios');
        exit;

    case 'admin_excluir_usuario':
        Security::exigirPermissao('usuarios.gerenciar', 'admin');
        Security::exigirPostComCsrf('admin_usuarios');

        $res = (new Usuario($db))->excluirDaLoja(
            (int)$_SESSION['loja_id'],
            (int)($_POST['usuario_id'] ?? 0),
            (int)$_SESSION['usuario_id']
        );
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);
        header('Location: index.php?acao=admin_usuarios');
        exit;

    case 'admin_alterar_plano':
        Security::exigirPermissao('usuarios.gerenciar', 'admin');
        Security::exigirPostComCsrf('admin_usuarios');

        $res = $lojaModel->alterarPlano((int)$_SESSION['loja_id'], (string)($_POST['plano'] ?? ''));
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);
        header('Location: index.php?acao=admin_usuarios');
        exit;

    // =========================================================================
    // GESTÃO, CONFIGURAÇÃO E CLONAGEM DE PERFIS DE ACESSO (RBAC)
    // =========================================================================
    case 'admin_perfis':
        Security::exigirPermissao('perfis.gerenciar', 'admin');

        $loja_id = (int)$_SESSION['loja_id'];
        $perfilModel = new PerfilAcesso($db);
        $perfis_loja = $perfilModel->listarPorLoja($loja_id);
        $catalogo_permissoes = PerfilAcesso::getCatalogoPermissoes();

        require_once __DIR__ . '/views/admin/perfis.php';
        break;

    case 'admin_perfil_form':
        Security::exigirPermissao('perfis.gerenciar', 'admin');

        $loja_id = (int)$_SESSION['loja_id'];
        $perfilModel = new PerfilAcesso($db);
        $catalogo_permissoes = PerfilAcesso::getCatalogoPermissoes();
        $perfil_edicao = null;
        $origem_clone = null;

        $perfil_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $clonar_de = isset($_GET['clonar_de']) ? (int)$_GET['clonar_de'] : 0;

        if ($perfil_id > 0) {
            $perfil_edicao = $perfilModel->buscarPorId($loja_id, $perfil_id);
            if (!$perfil_edicao) {
                Security::setFlash('erro', 'Perfil não encontrado nesta loja.');
                header('Location: index.php?acao=admin_perfis');
                exit;
            }
        } elseif ($clonar_de > 0) {
            $origem_clone = $perfilModel->buscarPorId($loja_id, $clonar_de);
            if (!$origem_clone) {
                Security::setFlash('erro', 'Perfil de origem para clonagem não encontrado.');
                header('Location: index.php?acao=admin_perfis');
                exit;
            }
        }

        require_once __DIR__ . '/views/admin/perfil_form.php';
        break;

    case 'admin_salvar_perfil':
        Security::exigirPermissao('perfis.gerenciar', 'admin');
        Security::exigirPostComCsrf('admin_perfis');

        $loja_id = (int)$_SESSION['loja_id'];
        $perfil_id = (int)($_POST['id'] ?? 0);
        $nome = (string)($_POST['nome'] ?? '');
        $tipo_base = (string)($_POST['tipo_base'] ?? 'vendedor');
        $descricao = (string)($_POST['descricao'] ?? '');
        $permissoes = isset($_POST['permissoes']) && is_array($_POST['permissoes']) ? $_POST['permissoes'] : [];

        $perfilModel = new PerfilAcesso($db);
        if ($perfil_id > 0) {
            $lojaAtual = $lojaModel->buscarPorId($loja_id);
            $res = $perfilModel->atualizar(
                $loja_id,
                $lojaAtual['plano'] ?? 'free',
                $perfil_id,
                $nome,
                $tipo_base,
                $descricao,
                $permissoes
            );
        } else {
            $res = $perfilModel->criar($loja_id, $nome, $tipo_base, $descricao, $permissoes);
        }

        if ($res['sucesso']) {
            Security::setFlash('sucesso', $res['mensagem']);
            header('Location: index.php?acao=admin_perfis');
            exit;
        }

        Security::setFlash('erro', $res['mensagem']);
        header('Location: index.php?acao=admin_perfil_form' . ($perfil_id > 0 ? '&id=' . $perfil_id : ''));
        exit;

    case 'admin_clonar_perfil':
        Security::exigirPermissao('perfis.gerenciar', 'admin');
        Security::exigirPostComCsrf('admin_perfis');

        $loja_id = (int)$_SESSION['loja_id'];
        $origem_id = (int)($_POST['perfil_origem_id'] ?? 0);
        $novo_nome = isset($_POST['novo_nome']) ? (string)$_POST['novo_nome'] : null;

        $res = (new PerfilAcesso($db))->clonar($loja_id, $origem_id, $novo_nome);
        if ($res['sucesso']) {
            Security::setFlash('sucesso', $res['mensagem'] . ' Você já pode personalizar os acessos do perfil clonado.');
            header('Location: index.php?acao=admin_perfil_form&id=' . (int)$res['perfil_id']);
            exit;
        }

        Security::setFlash('erro', $res['mensagem']);
        header('Location: index.php?acao=admin_perfis');
        exit;

    case 'admin_excluir_perfil':
        Security::exigirPermissao('perfis.gerenciar', 'admin');
        Security::exigirPostComCsrf('admin_perfis');

        $res = (new PerfilAcesso($db))->excluir((int)$_SESSION['loja_id'], (int)($_POST['perfil_id'] ?? 0));
        Security::setFlash($res['sucesso'] ? 'sucesso' : 'erro', $res['mensagem']);
        header('Location: index.php?acao=admin_perfis');
        exit;

    default:
        http_response_code(404);
        $titulo_pagina = 'Página não encontrada';
        require_once __DIR__ . '/views/partials/header.php';
        echo '<div class="card"><h2>404 — Página não encontrada</h2><p>A ação solicitada não existe.</p><a class="btn" href="index.php?acao=listar">Voltar ao início</a></div>';
        require_once __DIR__ . '/views/partials/footer.php';
        break;
}
