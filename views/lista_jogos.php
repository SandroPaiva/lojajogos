<h2>Lista de Jogos</h2>
<ul>
    <?php if (!empty($lista_jogo) && is_array($lista_jogo)): ?>
        <?php foreach ($lista_jogo as $jogos): ?>
            <li>
                
                <div>  
                    <h3><?php echo htmlspecialchars($jogos['titulo']); ?></h3>
                    [<?php echo htmlspecialchars($_SESSION['usuario_nome']); ?>] <?php echo $jogos['categoria']; ?> | <?php echo $jogos['fabricante']; ?>
                    <p>Preço: R$ <?php echo number_format($jogos['preco'], 2, ',', '.'); ?></p>

                    <!-- Formulário POST para proteger a ação -->
                    <form action="index.php?acao=add_carrinho" method="POST">
                        <!-- Input hidden esconde o ID do jogo do usuário, mas envia para o servidor -->
                        <input type="hidden" name="jogo_id" value="<?php echo $jogos['id']; ?>">
                        <button type="submit">Adicionar ao Carrinho</button>
                    </form>
                </div>
            </li>
        <?php endforeach; ?>
    <?php else: ?>
        <p>Nenhum jogo encontrado.</p>
    <?php endif; ?>
</ul>