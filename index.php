<?php
// 1. INICIA A SESSÃO (Deve ser a primeira linha executável após a abertura da tag do PHP)
session_start();

// Revela erros ocultos na tela para facilitar o desenvolvimento
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'config/Database.php';
require_once 'classes/Jogo.php';
require_once 'classes/Usuario.php';
require_once 'classes/Carrinho.php';

$acao = isset($_GET['acao']) ? $_GET['acao'] : 'listar';

$database = new Database();
$db = $database->getConnection();

// 2. PROTEGENDO AS ROTAS COM O "CRACHÁ"
if ($acao === 'listar') {
    
    // Verifica se o usuário NÃO tem o crachá (não está logado), essa verificação serve também para quando o usuário, por algum motivo, sair da pagina sem deslogar, poder voltar sem a necessidade de realizar um novo login.
    if (!isset($_SESSION['usuario_logado'])) {
        // Redireciona para o login e para a execução
        header("Location: index.php?acao=login");
        exit;
    }

    // Se passou, exibe a lista normalmente
    $jogo = new Jogo($db);
    $lista_jogo = $jogo->listarTodos();
    require_once 'views/lista_jogos.php';

} elseif ($acao === 'login') {
    require_once 'views/login.php';

} elseif ($acao === 'logar') {
    
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $senha = isset($_POST['senha']) ? trim($_POST['senha']) : '';
    
    $usuario = new Usuario($db);
    $login_sucesso = $usuario->fazerLogin($email, $senha); 
    $dados_usuario = [
        'id' => $usuario->id,
        'nome' => $usuario->nome,
        'email' => $usuario->email
    ];
    
    if ($login_sucesso) {
        // LOGIN BEM-SUCEDIDO: Entrega o "crachá" ao usuário
        $_SESSION['usuario_logado'] = true;
        $_SESSION['usuario_email'] = $email;
        $_SESSION['usuario_id'] = $dados_usuario['id'];
        $_SESSION['usuario_nome'] = $dados_usuario['nome'];
        
        // Redireciona para a área protegida
        header("Location: index.php?acao=listar");
        exit;
    } else {
        echo "<p style='color:red;'>E-mail ou senha incorretos!</p>";
        require_once 'views/login.php';
    }

// 3. ROTA DE LOGOUT (Devolve o crachá e sai do prédio)
} elseif ($acao === 'logout') {
    
    session_destroy(); // Destrói todas as informações da sessão
    header("Location: index.php?acao=login");
    exit;

} elseif ($acao === 'add_carrinho') {
    
    // 1. Proteção de rota (apenas logados)
    if (!isset($_SESSION['usuario_logado'])) {
        header("Location: index.php?acao=login");
        exit;
    }

    // 2. Captura os dados
    // O ID do usuário vem da Sessão (seguro, não pode ser forjado pelo navegador)
    $usuario_id = $_SESSION['usuario_id']; 
    // O ID do jogo vem do formulário POST
    $jogo_id = isset($_POST['jogo_id']) ? (int)$_POST['jogo_id'] : 0;

    if ($jogo_id > 0) {
        require_once 'classes/Carrinho.php';
        $carrinho = new Carrinho($db);
        
        // 3. Executa a lógica de banco de dados
        // Adapte o nome do método para o que você criou na sua classe Carrinho
        $carrinho->adicionarItem($usuario_id, $jogo_id, 1);
        
        // 4. Redireciona para ver o carrinho
        header("Location: index.php?acao=ver_carrinho");
        exit;
    } else {
        echo "Erro: Jogo inválido.";
    }

} elseif ($acao === 'ver_carrinho') {
    
    // Proteção de rota
    if (!isset($_SESSION['usuario_logado'])) {
        header("Location: index.php?acao=login");
        exit;
    }

    require_once 'classes/Carrinho.php';
    $carrinho = new Carrinho($db);
    
    // Busca os itens passando o ID da sessão
    $itens_carrinho = $carrinho->listarItens($_SESSION['usuario_id']);
    
    // Chama a View para renderizar a tela
    require_once 'views/carrinho.php'; 
    
    } elseif ($acao === 'remover_carrinho') {
    
    if (!isset($_SESSION['usuario_logado'])) {
        header("Location: index.php?acao=login");
        exit;
    }

    // Captura o ID do jogo passado na URL
    $jogo_id = $_GET['id'] ?? null;
    
    if ($jogo_id) {
        require_once 'classes/Carrinho.php';
        $carrinho = new Carrinho($db);
        $carrinho->removerItem($_SESSION['usuario_id'], $jogo_id);
    }

    // Redireciona de volta para a tela do carrinho atualizada
    header("Location: index.php?acao=ver_carrinho");
    exit;

    } else {
    echo "<h2>Página não encontrada ou ação inválida.</h2>";
}
?>