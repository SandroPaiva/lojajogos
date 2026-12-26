<?php
$titulo_pagina = 'Painel Administrativo';
require_once __DIR__ . '/../partials/header.php';
?>

<div class="section-header">
    <div>
        <h2>Painel do Lojista — <?= Security::e($loja_atual['nome'] ?? '') ?></h2>
        <p style="color: var(--text-muted); margin: 0.25rem 0 0;">
            Slug: <code><?= Security::e($loja_atual['slug'] ?? '') ?></code> &bull;
            Plano: <strong><?= Security::e(strtoupper((string)($loja_atual['plano'] ?? 'free'))) ?></strong> &bull;
            Usuários na loja: <?= (int)($metricas['total_usuarios'] ?? 0) ?>
        </p>
    </div>

    <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
        <a class="btn btn-secondary btn-sm" href="index.php?acao=admin_cadastros">Categorias, Fabricantes e Plataformas</a>
        <a class="btn btn-success btn-sm" href="index.php?acao=admin_jogo_form">+ Novo Jogo</a>
    </div>
</div>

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
    <div class="kpi-card">
        <div class="kpi-label">Pedidos Realizados</div>
        <div class="kpi-value"><?= (int)($metricas['total_pedidos'] ?? 0) ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Receita Confirmada</div>
        <div class="kpi-value" style="color:#34d399;">
            R$ <?= number_format((float)($metricas['receita_total'] ?? 0), 2, ',', '.') ?>
        </div>
    </div>
</div>

<div class="card">
    <div class="section-header" style="margin-bottom:0.75rem;">
        <h3 style="margin:0;">Gerenciar Catálogo de Jogos</h3>
        <a class="btn btn-sm" href="index.php?acao=admin_jogo_form">+ Adicionar Jogo</a>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Título</th>
                    <th>Categoria / Fabricante</th>
                    <th>Plataformas</th>
                    <th>Preço</th>
                    <th>Estoque</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($jogos_loja)): ?>
                    <?php foreach ($jogos_loja as $j): ?>
                        <tr>
                            <td>#<?= (int)$j['id'] ?></td>
                            <td><strong><?= Security::e($j['titulo']) ?></strong></td>
                            <td>
                                <?= Security::e($j['categoria']) ?><br>
                                <small style="color: var(--text-muted);"><?= Security::e($j['fabricante']) ?></small>
                            </td>
                            <td><?= Security::e($j['plataformas'] ?: '—') ?></td>
                            <td>R$ <?= number_format((float)$j['preco'], 2, ',', '.') ?></td>
                            <td>
                                <?php if ((int)$j['estoque'] > 0): ?>
                                    <span class="badge badge-success"><?= (int)$j['estoque'] ?></span>
                                <?php else: ?>
                                    <span class="badge badge-danger">0 (Esgotado)</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display:flex; gap:0.35rem; flex-wrap:wrap;">
                                    <a class="btn btn-secondary btn-sm"
                                       href="index.php?acao=admin_jogo_form&id=<?= (int)$j['id'] ?>">Editar</a>
                                    <form class="inline-form" action="index.php?acao=admin_excluir_jogo" method="POST"
                                          onsubmit="return confirm('Confirma a exclusão deste jogo do catálogo?');">
                                        <?= Security::campoCsrf() ?>
                                        <input type="hidden" name="jogo_id" value="<?= (int)$j['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Excluir</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" style="text-align:center; color: var(--text-muted); padding:1.5rem;">
                            Nenhum jogo cadastrado nesta loja ainda.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <h3 style="margin-top:0;">Últimos Pedidos da Loja</h3>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Pedido</th>
                    <th>Cliente</th>
                    <th>Itens Comprados</th>
                    <th>Data</th>
                    <th>Status</th>
                    <th>Total</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($pedidos_loja)): ?>
                    <?php foreach ($pedidos_loja as $ped): ?>
                        <tr>
                            <td><strong>#<?= (int)$ped['pedido_id'] ?></strong></td>
                            <td>
                                <?= Security::e($ped['cliente_nome']) ?><br>
                                <small style="color: var(--text-muted);"><?= Security::e($ped['cliente_email']) ?></small>
                            </td>
                            <td>
                                <?php if (!empty($ped['itens'])): ?>
                                    <?php foreach ($ped['itens'] as $it): ?>
                                        <div><?= (int)$it['quantidade'] ?>x <?= Security::e($it['titulo']) ?></div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td><?= Security::e($ped['criado_em']) ?></td>
                            <td><span class="badge badge-success"><?= Security::e(strtoupper((string)$ped['status'])) ?></span></td>
                            <td><strong>R$ <?= number_format((float)$ped['total'], 2, ',', '.') ?></strong></td>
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

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
