<?php
$titulo_pagina = 'Catálogo de Jogos';
require_once __DIR__ . '/partials/header.php';
?>

<div class="section-header">
    <div>
        <h2>Catálogo — <?= Security::e($_SESSION['loja_nome'] ?? 'Loja') ?></h2>
        <p style="color: var(--text-muted); margin: 0.25rem 0 0;">
            Explore os títulos disponíveis nesta loja e adicione ao seu carrinho.
        </p>
    </div>

    <?php if (($_SESSION['usuario_papel'] ?? '') === 'admin'): ?>
        <a class="btn btn-sm" href="index.php?acao=admin_jogo_form">+ Cadastrar Jogo</a>
    <?php endif; ?>
</div>

<form class="card filter-bar" action="index.php" method="GET">
    <input type="hidden" name="acao" value="listar">

    <div style="flex: 2; min-width: 200px;">
        <label for="q" style="display:block; font-size:0.82rem; color:var(--text-muted); margin-bottom:0.25rem;">Buscar por título</label>
        <input class="form-control" type="text" id="q" name="q"
               placeholder="Ex: Elden Ring, Mario, Zelda..."
               value="<?= Security::e($busca_filtro ?? '') ?>">
    </div>

    <div style="flex: 1; min-width: 180px;">
        <label for="categoria_id" style="display:block; font-size:0.82rem; color:var(--text-muted); margin-bottom:0.25rem;">Categoria</label>
        <select class="form-control" id="categoria_id" name="categoria_id">
            <option value="0">Todas as categorias</option>
            <?php foreach ($categorias_loja as $cat): ?>
                <option value="<?= (int)$cat['id'] ?>" <?= (int)($categoria_filtro ?? 0) === (int)$cat['id'] ? 'selected' : '' ?>>
                    <?= Security::e($cat['nome']) ?> (<?= (int)$cat['total_jogos'] ?>)
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div style="display:flex; gap:0.5rem;">
        <button type="submit" class="btn">Filtrar</button>
        <?php if (!empty($categoria_filtro) || !empty($busca_filtro)): ?>
            <a class="btn btn-secondary" href="index.php?acao=listar">Limpar</a>
        <?php endif; ?>
    </div>
</form>

<?php if (!empty($lista_jogo) && is_array($lista_jogo)): ?>
    <div class="grid">
        <?php foreach ($lista_jogo as $jogo): ?>
            <?php $estoque = (int)$jogo['estoque']; ?>
            <div class="card game-card">
                <div>
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:0.5rem;">
                        <h3 class="game-title"><?= Security::e($jogo['titulo']) ?></h3>
                        <?php if ($estoque > 0): ?>
                            <span class="badge badge-success"><?= $estoque ?> em estoque</span>
                        <?php else: ?>
                            <span class="badge badge-danger">Esgotado</span>
                        <?php endif; ?>
                    </div>

                    <div class="game-meta">
                        <?= Security::e($jogo['categoria']) ?> &bull; <?= Security::e($jogo['fabricante']) ?>
                    </div>

                    <?php if (!empty($jogo['plataformas'])): ?>
                        <div class="platforms-list">
                            <?php foreach (explode(', ', (string)$jogo['plataformas']) as $plat): ?>
                                <span class="badge"><?= Security::e($plat) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($jogo['descricao'])): ?>
                        <p class="game-desc"><?= Security::e($jogo['descricao']) ?></p>
                    <?php endif; ?>
                </div>

                <div>
                    <div class="game-price">
                        R$ <?= number_format((float)$jogo['preco'], 2, ',', '.') ?>
                    </div>

                    <form action="index.php?acao=add_carrinho" method="POST">
                        <?= Security::campoCsrf() ?>
                        <input type="hidden" name="jogo_id" value="<?= (int)$jogo['id'] ?>">
                        <button type="submit" class="btn btn-block" <?= $estoque <= 0 ? 'disabled' : '' ?>>
                            <?= $estoque > 0 ? 'Adicionar ao Carrinho' : 'Indisponível' ?>
                        </button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="card">
        <p style="margin:0;">Nenhum jogo encontrado com os filtros selecionados nesta loja.</p>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
