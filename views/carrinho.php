<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Meu Carrinho</title>
</head>
<body>
    <h2>Carrinho de Compras de <?php echo htmlspecialchars($_SESSION['usuario_nome']); ?></h2>
    
    <table border="1">
        <tr>
            <th>Jogo</th>
            <th>Preço Unitário</th>
            <th>Quantidade</th>
            <th>Subtotal</th>
            <th>Ação</th>
        </tr>
        
        <?php 
        $total_geral = 0;
        if (!empty($itens_carrinho)) {
            foreach ($itens_carrinho as $item) { 
                $subtotal = $item['preco'] * $item['quantidade'];
                $total_geral += $subtotal;
        ?>
            <tr>
                <td><?php echo htmlspecialchars($item['nome']); ?></td>
                <td>R$ <?php echo number_format($item['preco'], 2, ',', '.'); ?></td>
                <td><?php echo $item['quantidade']; ?></td>
                <td>R$ <?php echo number_format($subtotal, 2, ',', '.'); ?></td>
                <td><a href="index.php?acao=remover_carrinho&id=<?php echo $item['jogo_id']; ?>">Remover</a></td>
            </tr>
        <?php 
            } 
        } else {
            echo "<tr><td colspan='4'>Seu carrinho está vazio.</td></tr>";
        }
        ?>
    </table>
    
    <h3>Total: R$ <?php echo number_format($total_geral, 2, ',', '.'); ?></h3>
    
    <br>
    <a href="index.php?acao=listar">Continuar Comprando</a>
</body>
</html>