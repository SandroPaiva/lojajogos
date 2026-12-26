<?php
$titulo_pagina = 'Gestão da Loja';
require_once __DIR__ . '/../partials/header.php';

$podeCadastrarJogo = Security::temPermissao('jogos.cadastrar');
$podeAjustarEstoque = Security::temPermissao('estoque.ajustar');
$podeExcluirJogo = Security::temPermissao('jogos.excluir');
$podeVerPedidos = Security::temPermissao('pedidos_loja.ver');
$podeGerenciarPedidos = Security::temPermissao('pedidos_loja.gerenciar');
?>

<div class="section-header">
    <div>
        <h2>Gestão da Loja — <?= Security::e($loja_atual['nome'] ?? '') ?></h2>
        <p style="color: var(--text-muted); margin: 0.25rem 0 0;">
            Slug: <code><?= Security::e($loja_atual['slug'] ?? '') ?></code> &bull;
            Plano: <strong><?= Security::e(strtoupper((string)($loja_atual['plano'] ?? 'free'))) ?></strong> &bull;
            Seu perfil: <strong><?= Security::e($_SESSION['perfil_nome'] ?? '') ?></strong>
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/_subnav.php'; ?>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Jogos no Catálogo</div>
        <div class="kpi-value"><?= (int)($metricas['total_jogos'] ?? 0) ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Jogos Esgotados</div>
        <div class="kpi-value" style="color: <?= (int)($metricas['jogos_sem_estoque'] ?? 0) > 0 ? '#fca5a5' : '#6ee7b7' ?>;">
            <?= (int)($metricas['jogos_sem_estoque'] ?? 0) ?>
        </div>
    </div>
    <?php if ($podeVerPedidos): ?>
        <div class="kpi-card">
            <div class="kpi-label">Pedidos da Loja</div>
            <div class="kpi-value"><?= (int)($metricas['total_pedidos'] ?? 0) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Receita Confirmada</div>
            <div class="kpi-value" style="color:#34d399;">
                R$ <?= number_format((float)($metricas['receita_total'] ?? 0), 2, ',', '.') ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="section-header" style="margin-bottom:0.75rem;">
        <h3 style="margin:0;">Catálogo e Estoque da Loja</h3>
        <?php if ($podeCadastrarJogo): ?>
            <a class="btn btn-success btn-sm" href="index.php?acao=admin_jogo_form">+ Adicionar Jogo</a>
        <?php endif; ?>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Jogo</th>
                    <th>Mídias</th>
                    <th>Preço / Estoque</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($jogos_loja)): ?>
                    <?php foreach ($jogos_loja as $j): ?>
                        <tr>
                            <td>
                                <strong><?= Security::e($j['titulo']) ?></strong><br>
                                <small style="color: var(--text-muted);">
                                    <?= Security::e($j['categoria']) ?> &bull; <?= Security::e($j['fabricante']) ?>
                                    <?= !empty($j['plataformas']) ? ' &bull; ' . Security::e($j['plataformas']) : '' ?>
                                </small>
                            </td>
                            <td>
                                <span class="badge <?= !empty($j['imagem_url']) ? 'badge-success' : 'badge-warning' ?>">
                                    Capa: <?= !empty($j['imagem_url']) ? 'Sim' : 'Não' ?>
                                </span>
                                <span class="badge badge-primary">
                                    Telas: <?= (int)($j['total_telas'] ?? 0) ?>/4
                                </span>
                                <?php if (!empty($j['youtube_id'])): ?>
                                    <span class="badge badge-danger">▶ YouTube</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($podeAjustarEstoque): ?>
                                    <form class="inline-form" action="index.php?acao=admin_ajustar_estoque" method="POST">
                                        <?= Security::campoCsrf() ?>
                                        <input type="hidden" name="jogo_id" value="<?= (int)$j['id'] ?>">
                                        <input class="form-control" style="width:105px; padding:0.3rem 0.45rem;"
                                               type="number" name="preco" step="0.01" min="0"
                                               value="<?= Security::e($j['preco']) ?>" title="Preço (R$)">
                                        <input class="form-control" style="width:80px; padding:0.3rem 0.45rem;"
                                               type="number" name="estoque" step="1" min="0"
                                               value="<?= (int)$j['estoque'] ?>" title="Estoque">
                                        <button type="submit" class="btn btn-secondary btn-sm">Salvar</button>
                                    </form>
                                <?php else: ?>
                                    R$ <?= number_format((float)$j['preco'], 2, ',', '.') ?> &bull;
                                    <span class="badge <?= (int)$j['estoque'] > 0 ? 'badge-success' : 'badge-danger' ?>">
                                        Estoque: <?= (int)$j['estoque'] ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display:flex; gap:0.35rem; flex-wrap:wrap;">
                                    <?php if (Security::temPermissao('catalogo.ver')): ?>
                                        <a class="btn btn-secondary btn-sm"
                                           href="index.php?acao=detalhes_jogo&id=<?= (int)$j['id'] ?>">Ver</a>
                                    <?php endif; ?>

                                    <?php if ($podeCadastrarJogo): ?>
                                        <a class="btn btn-secondary btn-sm"
                                           href="index.php?acao=admin_jogo_form&id=<?= (int)$j['id'] ?>">Editar</a>
                                    <?php endif; ?>

                                    <?php if ($podeExcluirJogo): ?>
                                        <form class="inline-form" action="index.php?acao=admin_excluir_jogo" method="POST"
                                              onsubmit="return confirm('Confirma a exclusão deste jogo?');">
                                            <?= Security::campoCsrf() ?>
                                            <input type="hidden" name="jogo_id" value="<?= (int)$j['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">Excluir</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4" style="text-align:center; color: var(--text-muted); padding:1.5rem;">
                            Nenhum jogo cadastrado nesta loja ainda.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($podeVerPedidos): ?>
    <div class="card">
        <h3 style="margin-top:0;">Pedidos dos Clientes da Loja</h3>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Pedido</th>
                        <th>Cliente</th>
                        <th>Itens</th>
                        <th>Data</th>
                        <th>Total</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($pedidos_loja)): ?>
                        <?php foreach ($pedidos_loja as $ped): ?>
                            <?php $st = (string)$ped['status']; ?>
                            <tr>
                                <td><strong>#<?= (int)$ped['pedido_id'] ?></strong></td>
                                <td>
                                    <?= Security::e($ped['cliente_nome']) ?><br>
                                    <small style="color: var(--text-muted);"><?= Security::e($ped['cliente_email']) ?></small>
                                </td>
                                <td>
                                    <?php foreach (($ped['itens'] ?? []) as $it): ?>
                                        <div><?= (int)$it['quantidade'] ?>x <?= Security::e($it['titulo']) ?></div>
                                    <?php endforeach; ?>
                                </td>
                                <td><?= Security::e($ped['criado_em']) ?></td>
                                <td><strong>R$ <?= number_format((float)$ped['total'], 2, ',', '.') ?></strong></td>
                                <td>
                                    <?php if ($podeGerenciarPedidos): ?>
                                        <form class="inline-form" action="index.php?acao=admin_status_pedido" method="POST">
                                            <?= Security::campoCsrf() ?>
                                            <input type="hidden" name="pedido_id" value="<?= (int)$ped['pedido_id'] ?>">
                                            <select class="form-control" name="status" style="width:auto; padding:0.25rem 0.5rem;">
                                                <?php foreach (['pago' => 'PAGO', 'pendente' => 'PENDENTE', 'cancelado' => 'CANCELADO'] as $val => $lbl): ?>
                                                    <option value="<?= $val ?>" <?= $st === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="btn btn-secondary btn-sm">OK</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="badge <?= $st === 'pago' ? 'badge-success' : ($st === 'cancelado' ? 'badge-danger' : 'badge-warning') ?>">
                                            <?= Security::e(strtoupper($st)) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" style="text-align:center; color: var(--text-muted); padding:1.5rem;">
                                Nenhum pedido registrado nesta loja até o momento.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
