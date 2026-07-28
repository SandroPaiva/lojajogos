<?php
// 1. INICIA A SESSÃO (Deve ser a primeira linha executável após a abertura da tag do PHP)
session_start();

require_once 'config/Database.php';
require_once 'classes/Jogo.php';
require_once 'classes/Usuario.php';

$acao = isset($_GET['acao']) ? $_GET['acao'] : 'listar';

$database = new Database();
$db = $database->getConnection();

// 2. PROTEGENDO AS ROTAS COM O "CRACHÁ"
if ($acao === 'listar') {
    
    // Verifica se o usuário NÃO tem o crachá (não está logado)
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
    
    if ($login_sucesso) {
        // LOGIN BEM-SUCEDIDO: Entrega o "crachá" ao usuário
        $_SESSION['usuario_logado'] = true;
        $_SESSION['usuario_email'] = $email;
        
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

} else {
    echo "<h2>Página não encontrada ou ação inválida.</h2>";
}
?>