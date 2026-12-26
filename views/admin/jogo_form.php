<?php
$editando = !empty($jogo_edicao);
$titulo_pagina = $editando ? 'Editar Jogo' : 'Novo Jogo';
require_once __DIR__ . '/../partials/header.php';

$plataformasSelecionadas = $jogo_edicao['plataformas_ids'] ?? [];
$telasSalvas = $jogo_edicao['telas'] ?? [];
?>

<div class="section-header">
    <h2><?= $editando ? 'Editar Jogo #' . (int)$jogo_edicao['id'] : 'Cadastrar Novo Jogo' ?></h2>
    <a class="btn btn-secondary btn-sm" href="index.php?acao=admin">&larr; Voltar ao Painel</a>
</div>

<?php require_once __DIR__ . '/_subnav.php'; ?>

<div class="card" style="max-width: 920px;">
    <form action="index.php?acao=admin_salvar_jogo" method="POST" enctype="multipart/form-data">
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
            <label for="descricao">Sinopse / Descrição</label>
            <textarea class="form-control" id="descricao" name="descricao" rows="3"><?= Security::e($jogo_edicao['descricao'] ?? '') ?></textarea>
        </div>

        <hr style="border-color: var(--border); margin: 1.5rem 0;">
        <h3 style="margin-top:0;">Mídias do Jogo (Imagem Principal, 4 Telas Opcionais e Gameplay YouTube)</h3>

        <!-- 1. IMAGEM PRINCIPAL DO JOGO -->
        <div class="slot-box" style="margin-bottom:1.15rem;">
            <label for="imagem_capa" style="font-weight:700; display:block; margin-bottom:0.45rem;">
                Imagem Principal do Jogo (Capa) *
            </label>

            <?php if (!empty($jogo_edicao['imagem_url'])): ?>
                <div style="margin-bottom:0.65rem;">
                    <img class="thumb-preview" style="max-width:260px;"
                         src="<?= Security::e($jogo_edicao['imagem_url']) ?>" alt="Capa Atual">
                    <div style="font-size:0.8rem; color:var(--text-muted);">
                        Atual: <code><?= Security::e($jogo_edicao['imagem_url']) ?></code>
                    </div>
                </div>
            <?php endif; ?>

            <div class="form-row">
                <div class="form-group" style="margin-bottom:0.4rem;">
                    <label for="imagem_capa" style="font-size:0.83rem; color:var(--text-muted);">
                        Enviar arquivo de imagem (JPG, PNG, WEBP, GIF até 2 MB)
                    </label>
                    <input class="form-control" type="file" id="imagem_capa" name="imagem_capa"
                           accept="image/jpeg,image/png,image/webp,image/gif">
                </div>

                <div class="form-group" style="margin-bottom:0.4rem;">
                    <label for="imagem_url" style="font-size:0.83rem; color:var(--text-muted);">
                        Ou informe URL/caminho da capa
                    </label>
                    <input class="form-control" type="text" id="imagem_url" name="imagem_url"
                           placeholder="https://exemplo.com/capa.jpg"
                           value="<?= Security::e($jogo_edicao['imagem_url'] ?? '') ?>">
                </div>
            </div>
        </div>

        <!-- 2. ATÉ 4 IMAGENS OPCIONAIS COM AS TELAS DO GAME -->
        <div style="margin-bottom:1.25rem;">
            <label style="font-weight:700; display:block; margin-bottom:0.5rem;">
                Telas do Game (até 4 imagens opcionais — Screenshots)
            </label>
            <div class="slot-grid">
                <?php for ($slot = 1; $slot <= 4; $slot++): ?>
                    <?php $telaAtual = $telasSalvas[$slot] ?? ''; ?>
                    <div class="slot-box">
                        <div style="font-weight:600; font-size:0.9rem; margin-bottom:0.45rem;">
                            Tela <?= $slot ?> <span style="color:var(--text-muted); font-weight:400;">(opcional)</span>
                        </div>

                        <?php if ($telaAtual !== ''): ?>
                            <img class="thumb-preview" src="<?= Security::e($telaAtual) ?>" alt="Tela <?= $slot ?>">
                            <label class="checkbox-item" style="margin-bottom:0.55rem; color:#fca5a5; font-size:0.82rem;">
                                <input type="checkbox" name="remover_tela[]" value="<?= $slot ?>">
                                Remover Tela <?= $slot ?>
                            </label>
                        <?php endif; ?>

                        <div style="margin-bottom:0.45rem;">
                            <input class="form-control" type="file" name="tela_arquivo_<?= $slot ?>"
                                   accept="image/jpeg,image/png,image/webp,image/gif">
                        </div>

                        <input class="form-control" type="text" name="telas_url[<?= $slot ?>]"
                               placeholder="Ou URL da Tela <?= $slot ?> (opcional)"
                               value="<?= Security::e($telaAtual) ?>">
                    </div>
                <?php endfor; ?>
            </div>
        </div>

        <!-- 3. LINK COM O GAMEPLAY NO YOUTUBE -->
        <div class="form-group">
            <label for="youtube_url">Link do Gameplay no YouTube (opcional)</label>
            <input class="form-control" type="url" id="youtube_url" name="youtube_url"
                   placeholder="https://www.youtube.com/watch?v=E3Huy2cdih0 ou https://youtu.be/E3Huy2cdih0"
                   value="<?= Security::e($jogo_edicao['youtube_url'] ?? '') ?>">
            <small style="color: var(--text-muted);">
                Aceita links no formato <code>youtube.com/watch?v=...</code>, <code>youtu.be/...</code> ou <code>youtube.com/shorts/...</code>.
            </small>
        </div>

        <div style="display:flex; gap:0.75rem; margin-top:1.25rem;">
            <button type="submit" class="btn btn-success">
                <?= $editando ? 'Salvar Alterações' : 'Cadastrar Jogo' ?>
            </button>
            <a class="btn btn-secondary" href="index.php?acao=admin">Cancelar</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
