<?php
$titulo_pagina = 'Meus Pedidos';
require_once __DIR__ . '/partials/header.php';
?>

<div class="section-header">
    <div>
        <h2>Histórico de Pedidos</h2>
        <p style="color: var(--text-muted); margin: 0.25rem 0 0;">
            Compras realizadas por você na loja <strong><?= Security::e($_SESSION['loja_nome'] ?? '') ?></strong>.
        </p>
    </div>
    <a class="btn btn-secondary btn-sm" href="index.php?acao=listar">Ir para o Catálogo</a>
</div>

<?php if (!empty($historico_pedidos)): ?>
    <?php foreach ($historico_pedidos as $pedido): ?>
        <?php
        $status = (string)($pedido['status'] ?? 'pago');
        $classeBadge = $status === 'pago' ? 'badge-success' : ($status === 'cancelado' ? 'badge-danger' : 'badge-warning');
        ?>
        <div class="card">
            <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:0.75rem; margin-bottom:0.85rem;">
                <div>
                    <strong>Pedido #<?= (int)$pedido['pedido_id'] ?></strong>
                    <span style="color: var(--text-muted); font-size:0.88rem; margin-left:0.5rem;">
                        Data: <?= Security::e($pedido['criado_em']) ?>
                    </span>
                </div>
                <div style="display:flex; align-items:center; gap:0.75rem;">
                    <span class="badge <?= $classeBadge ?>"><?= Security::e(strtoupper($status)) ?></span>
                    <strong style="color:#34d399; font-size:1.1rem;">
                        Total: R$ <?= number_format((float)$pedido['total'], 2, ',', '.') ?>
                    </strong>
                </div>
            </div>

            <?php if (!empty($pedido['itens'])): ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Jogo</th>
                                <th>Preço na Compra</th>
                                <th>Qtd.</th>
                                <th>Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pedido['itens'] as $item): ?>
                                <?php $sub = (float)$item['preco_unitario'] * (int)$item['quantidade']; ?>
                                <tr>
                                    <td><?= Security::e($item['titulo']) ?></td>
                                    <td>R$ <?= number_format((float)$item['preco_unitario'], 2, ',', '.') ?></td>
                                    <td><?= (int)$item['quantidade'] ?></td>
                                    <td>R$ <?= number_format($sub, 2, ',', '.') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
<?php else: ?>
    <div class="card">
        <p style="margin:0;">Você ainda não realizou nenhum pedido nesta loja.</p>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
