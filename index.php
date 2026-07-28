<?php
require_once 'config/Database.php';
require_once 'classes/Jogo.php';

// 1. O Controller recebe a requisição e define uma ação padrão
// Se não vier nada na URL, a ação padrão é 'listar'
$acao = isset($_GET['acao']) ? $_GET['acao'] : 'listar';

$database = new Database();
$db = $database->getConnection();

// 2. O Gerente de Projetos (Controller) decide o fluxo
if ($acao === 'listar') {
    
    // Aciona o Model
    $jogo = new Jogo($db);
    $lista_jogo = $jogo->listarTodos();
    if (!is_array($lista_jogo)) { $lista_jogo = []; }
    
    // Entrega para a View
    require_once 'views/lista_jogos.php';

} elseif ($acao === 'login') {
    
    // Apenas chama a View de login (não precisa de banco de dados para mostrar o formulário)
    require_once 'views/login.php';

} elseif ($acao === 'logar') {
    
    // 1. Captura os dados enviados pelo formulário com segurança
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $senha = isset($_POST['senha']) ? trim($_POST['senha']) : '';
    
    // 2. Aciona o Model de Usuário (Adapte para o método real que você criou na Fase de Segurança)
    require_once 'classes/Usuario.php';
    $usuario = new Usuario($db);
    
    // Exemplo: assumindo que você tem um método fazerLogin que verifica o password_hash
    $login_sucesso = $usuario->fazerLogin($email, $senha); 
    
    if ($login_sucesso) {
        // Redireciona o usuário para a lista de jogos após o sucesso
        header("Location: index.php?acao=listar");
        exit;
    } else {
        // Falhou? Mostra a tela de login novamente com uma mensagem de erro
        echo "<p style='color:red;'>E-mail ou senha incorretos!</p>";
        require_once 'views/login.php';
    }

} else {
    
    // Ação não reconhecida (Tratamento de erro 404 amigável)
    echo "<h2>Página não encontrada ou ação inválida.</h2>";

}
?>