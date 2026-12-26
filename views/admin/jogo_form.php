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
    <form id="formJogo" action="index.php?acao=admin_salvar_jogo" method="POST" enctype="multipart/form-data">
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
        <h3 style="margin-top:0;">Mídias do Jogo (Redimensionamento Automático + Gameplay YouTube)</h3>
        <p style="font-size:0.86rem; color:var(--text-muted); margin-top:-0.4rem; margin-bottom:1rem;">
            Imagens enviadas acima do tamanho ideal são reduzidas e otimizadas automaticamente antes de concluir o salvamento (Capa: até <code>1280×720</code> &bull; Telas: até <code>1600×900</code>).
        </p>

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
                        Enviar arquivo de imagem (JPG, PNG, WEBP ou GIF — otimização automática)
                    </label>
                    <input class="form-control input-imagem-otimizavel" type="file" id="imagem_capa" name="imagem_capa"
                           data-max-w="1280" data-max-h="720" data-alvo-kb="450"
                           accept="image/jpeg,image/png,image/webp,image/gif">
                    <small class="status-otimizacao" style="display:block; margin-top:0.3rem; color:#6ee7b7; font-size:0.8rem;"></small>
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
                            <input class="form-control input-imagem-otimizavel" type="file" name="tela_arquivo_<?= $slot ?>"
                                   data-max-w="1600" data-max-h="900" data-alvo-kb="550"
                                   accept="image/jpeg,image/png,image/webp,image/gif">
                            <small class="status-otimizacao" style="display:block; margin-top:0.25rem; color:#6ee7b7; font-size:0.78rem;"></small>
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
            <button type="submit" id="btnSalvarJogo" class="btn btn-success">
                <?= $editando ? 'Salvar Alterações' : 'Cadastrar Jogo' ?>
            </button>
            <a class="btn btn-secondary" href="index.php?acao=admin">Cancelar</a>
        </div>
    </form>
</div>

<script>
/**
 * Redimensiona e comprime automaticamente imagens grandes no navegador antes do upload
 * (complementando o redimensionamento definitivo realizado no servidor em UploadImagem.php).
 */
(function () {
    if (!('DataTransfer' in window) || !('HTMLCanvasElement' in window)) return;

    var btnSubmit = document.getElementById('btnSalvarJogo');
    var pendentes = 0;

    function formatarTamanho(bytes) {
        if (bytes >= 1048576) return (bytes / 1048576).toFixed(2).replace('.', ',') + ' MB';
        return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    function atualizarBotao() {
        if (!btnSubmit) return;
        btnSubmit.disabled = pendentes > 0;
    }

    function otimizarArquivoInput(input) {
        var arquivo = input.files && input.files[0];
        var statusEl = input.parentElement ? input.parentElement.querySelector('.status-otimizacao') : null;
        if (statusEl) statusEl.textContent = '';
        if (!arquivo || arquivo.type === 'image/gif' || arquivo.type.indexOf('image/') !== 0) return;

        var maxW = parseInt(input.getAttribute('data-max-w') || '1600', 10);
        var maxH = parseInt(input.getAttribute('data-max-h') || '900', 10);
        var alvoBytes = parseInt(input.getAttribute('data-alvo-kb') || '500', 10) * 1024;

        pendentes++;
        atualizarBotao();
        if (statusEl) statusEl.textContent = 'Verificando dimensões da imagem...';

        var urlObj = URL.createObjectURL(arquivo);
        var img = new Image();

        img.onload = function () {
            URL.revokeObjectURL(urlObj);
            var origW = img.naturalWidth || img.width;
            var origH = img.naturalHeight || img.height;

            if (origW <= maxW && origH <= maxH && arquivo.size <= alvoBytes) {
                if (statusEl) {
                    statusEl.textContent = '✓ Imagem já está em tamanho ideal (' + origW + '×' + origH + ' px • ' + formatarTamanho(arquivo.size) + ').';
                }
                pendentes = Math.max(0, pendentes - 1);
                atualizarBotao();
                return;
            }

            var escala = Math.min(maxW / origW, maxH / origH, 1);
            var novoW = Math.max(1, Math.round(origW * escala));
            var novoH = Math.max(1, Math.round(origH * escala));

            var canvas = document.createElement('canvas');
            canvas.width = novoW;
            canvas.height = novoH;
            var ctx = canvas.getContext('2d');
            ctx.drawImage(img, 0, 0, novoW, novoH);

            canvas.toBlob(function (blob) {
                if (blob && (blob.size < arquivo.size || escala < 1)) {
                    var nomeBase = arquivo.name.replace(/\.[^.]+$/, '') || 'imagem';
                    var ext = blob.type === 'image/webp' ? '.webp' : '.jpg';
                    var novoArquivo = new File([blob], nomeBase + ext, {
                        type: blob.type,
                        lastModified: Date.now()
                    });
                    var dt = new DataTransfer();
                    dt.items.add(novoArquivo);
                    input.files = dt.files;

                    if (statusEl) {
                        statusEl.textContent = '✓ Reduzida para tamanho ideal: '
                            + formatarTamanho(arquivo.size) + ' → ' + formatarTamanho(novoArquivo.size)
                            + ' (' + novoW + '×' + novoH + ' px).';
                    }
                } else if (statusEl) {
                    statusEl.textContent = '';
                }
                pendentes = Math.max(0, pendentes - 1);
                atualizarBotao();
            }, 'image/webp', 0.84);
        };

        img.onerror = function () {
            URL.revokeObjectURL(urlObj);
            if (statusEl) statusEl.textContent = '';
            pendentes = Math.max(0, pendentes - 1);
            atualizarBotao();
        };

        img.src = urlObj;
    }

    var inputs = document.querySelectorAll('.input-imagem-otimizavel');
    for (var i = 0; i < inputs.length; i++) {
        inputs[i].addEventListener('change', function () {
            otimizarArquivoInput(this);
        });
    }
})();
</script>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
