<?php
$titulo_pagina = 'Meu Carrinho';
require_once __DIR__ . '/partials/header.php';
$total_geral = 0.0;
?>

<div class="section-header">
    <div>
        <h2>Carrinho de Compras</h2>
        <p style="color: var(--text-muted); margin: 0.25rem 0 0;">
            Loja: <strong><?= Security::e($_SESSION['loja_nome'] ?? '') ?></strong>
        </p>
    </div>

    <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
        <a class="btn btn-secondary btn-sm" href="index.php?acao=listar">&larr; Continuar Comprando</a>
        <?php if (!empty($itens_carrinho)): ?>
            <form class="inline-form" action="index.php?acao=limpar_carrinho" method="POST"
                  onsubmit="return confirm('Deseja realmente esvaziar todo o carrinho?');">
                <?= Security::campoCsrf() ?>
                <button type="submit" class="btn btn-danger btn-sm">Esvaziar Carrinho</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card table-wrap">
    <table>
        <thead>
            <tr>
                <th>Jogo</th>
                <th>Preço Unitário</th>
                <th>Quantidade</th>
                <th>Subtotal</th>
                <th>Ações</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($itens_carrinho)): ?>
                <?php foreach ($itens_carrinho as $item): ?>
                    <?php
                    $preco = (float)$item['preco'];
                    $qtd = (int)$item['quantidade'];
                    $estoqueDisp = (int)$item['estoque'];
                    $subtotal = $preco * $qtd;
                    $total_geral += $subtotal;
                    ?>
                    <tr>
                        <td>
                            <strong><?= Security::e($item['nome']) ?></strong><br>
                            <small style="color: var(--text-muted);">Disponível: <?= $estoqueDisp ?></small>
                        </td>
                        <td>R$ <?= number_format($preco, 2, ',', '.') ?></td>
                        <td>
                            <div style="display:flex; align-items:center; gap:0.35rem;">
                                <form class="inline-form" action="index.php?acao=atualizar_carrinho" method="POST">
                                    <?= Security::campoCsrf() ?>
                                    <input type="hidden" name="jogo_id" value="<?= (int)$item['jogo_id'] ?>">
                                    <input type="hidden" name="quantidade" value="<?= $qtd - 1 ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm">-</button>
                                </form>

                                <span style="min-width: 28px; text-align:center; font-weight:600;"><?= $qtd ?></span>

                                <form class="inline-form" action="index.php?acao=atualizar_carrinho" method="POST">
                                    <?= Security::campoCsrf() ?>
                                    <input type="hidden" name="jogo_id" value="<?= (int)$item['jogo_id'] ?>">
                                    <input type="hidden" name="quantidade" value="<?= $qtd + 1 ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm"
                                        <?= $qtd >= $estoqueDisp ? 'disabled' : '' ?>>+</button>
                                </form>
                            </div>
                        </td>
                        <td><strong>R$ <?= number_format($subtotal, 2, ',', '.') ?></strong></td>
                        <td>
                            <form class="inline-form" action="index.php?acao=remover_carrinho" method="POST">
                                <?= Security::campoCsrf() ?>
                                <input type="hidden" name="jogo_id" value="<?= (int)$item['jogo_id'] ?>">
                                <input type="hidden" name="remover_tudo" value="1">
                                <button type="submit" class="btn btn-danger btn-sm">Remover</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="5" style="text-align:center; color: var(--text-muted); padding: 1.75rem;">
                        Seu carrinho está vazio nesta loja.
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php if (!empty($itens_carrinho)): ?>
    <div class="card" style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:1rem;">
        <div>
            <span style="color: var(--text-muted); font-size:0.9rem;">Total do Pedido</span>
            <h3 style="margin: 0.15rem 0 0; font-size: 1.6rem; color: #34d399;">
                R$ <?= number_format($total_geral, 2, ',', '.') ?>
            </h3>
        </div>

        <form action="index.php?acao=finalizar_compra" method="POST">
            <?= Security::campoCsrf() ?>
            <button type="submit" class="btn btn-success" style="font-size:1rem; padding: 0.7rem 1.4rem;">
                Finalizar Compra
            </button>
        </form>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
