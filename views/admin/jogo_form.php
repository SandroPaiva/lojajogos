<?php
$editando = !empty($jogo_edicao);
$titulo_pagina = $editando ? 'Editar Jogo' : 'Novo Jogo';
require_once __DIR__ . '/../partials/header.php';
$plataformasSelecionadas = $jogo_edicao['plataformas_ids'] ?? [];
?>

<div class="section-header">
    <h2><?= $editando ? 'Editar Jogo #' . (int)$jogo_edicao['id'] : 'Cadastrar Novo Jogo' ?></h2>
    <a class="btn btn-secondary btn-sm" href="index.php?acao=admin">&larr; Voltar ao Painel</a>
</div>

<div class="card" style="max-width: 780px;">
    <form action="index.php?acao=admin_salvar_jogo" method="POST">
        <?= Security::campoCsrf() ?>
        <?php if ($editando): ?>
            <input type="hidden" name="id" value="<?= (int)$jogo_edicao['id'] ?>">
        <?php endif; ?>

        <div class="form-group">
            <label for="titulo">Título do Jogo *</label>
            <input class="form-control" type="text" id="titulo" name="titulo" required maxlength="150"
                   value="<?= Security::e($jogo_edicao['titulo'] ?? '') ?>">
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="categoria_id">Categoria (desta Loja) *</label>
                <select class="form-control" id="categoria_id" name="categoria_id" required>
                    <option value="">Selecione...</option>
                    <?php foreach ($categorias_loja as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>"
                            <?= (int)($jogo_edicao['categoria_id'] ?? 0) === (int)$cat['id'] ? 'selected' : '' ?>>
                            <?= Security::e($cat['nome']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="fabricante_id">Fabricante *</label>
                <select class="form-control" id="fabricante_id" name="fabricante_id" required>
                    <option value="">Selecione...</option>
                    <?php foreach ($fabricantes as $fab): ?>
                        <option value="<?= (int)$fab['id'] ?>"
                            <?= (int)($jogo_edicao['fabricante_id'] ?? 0) === (int)$fab['id'] ? 'selected' : '' ?>>
                            <?= Security::e($fab['nome']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="preco">Preço (R$) *</label>
                <input class="form-control" type="number" id="preco" name="preco" step="0.01" min="0" required
                       value="<?= Security::e($jogo_edicao['preco'] ?? '0.00') ?>">
            </div>

            <div class="form-group">
                <label for="estoque">Quantidade em Estoque *</label>
                <input class="form-control" type="number" id="estoque" name="estoque" step="1" min="0" required
                       value="<?= Security::e($jogo_edicao['estoque'] ?? '0') ?>">
            </div>
        </div>

        <div class="form-group">
            <label>Plataformas Compatíveis</label>
            <div class="checkbox-grid">
                <?php foreach ($plataformas as $plat): ?>
                    <?php $platId = (int)$plat['id']; ?>
                    <label class="checkbox-item">
                        <input type="checkbox" name="plataformas[]" value="<?= $platId ?>"
                            <?= in_array($platId, $plataformasSelecionadas, true) ? 'checked' : '' ?>>
                        <?= Security::e($plat['nome']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-group">
            <label for="imagem_url">URL da Capa (opcional)</label>
            <input class="form-control" type="url" id="imagem_url" name="imagem_url"
                   placeholder="https://exemplo.com/capa.jpg"
                   value="<?= Security::e($jogo_edicao['imagem_url'] ?? '') ?>">
        </div>

        <div class="form-group">
            <label for="descricao">Sinopse / Descrição</label>
            <textarea class="form-control" id="descricao" name="descricao" rows="4"><?= Security::e($jogo_edicao['descricao'] ?? '') ?></textarea>
        </div>

        <div style="display:flex; gap:0.75rem;">
            <button type="submit" class="btn btn-success">
                <?= $editando ? 'Salvar Alterações' : 'Cadastrar Jogo' ?>
            </button>
            <a class="btn btn-secondary" href="index.php?acao=admin">Cancelar</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
