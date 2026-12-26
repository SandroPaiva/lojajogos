<?php
$titulo_pagina = $jogo['titulo'] ?? 'Detalhes do Jogo';
require_once __DIR__ . '/partials/header.php';

$estoque = (int)($jogo['estoque'] ?? 0);
$telas = $jogo['telas'] ?? [];
$youtubeId = $jogo['youtube_id'] ?? null;
$podeComprar = Security::temPermissao('carrinho.comprar');
?>

<div class="section-header">
    <div>
        <h2><?= Security::e($jogo['titulo']) ?></h2>
        <div style="color: var(--text-muted); font-size:0.9rem; margin-top:0.2rem;">
            <?= Security::e($jogo['categoria_nome']) ?> &bull;
            <?= Security::e($jogo['fabricante_nome']) ?>
        </div>
    </div>

    <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
        <a class="btn btn-secondary btn-sm" href="index.php?acao=listar">&larr; Voltar ao Catálogo</a>
        <?php if (Security::temPermissao('jogos.cadastrar')): ?>
            <a class="btn btn-sm" href="index.php?acao=admin_jogo_form&id=<?= (int)$jogo['id'] ?>">Editar Jogo / Mídias</a>
        <?php endif; ?>
    </div>
</div>

<div class="card media-showcase">
    <!-- GALERIA: CAPA PRINCIPAL + ATÉ 4 TELAS OPCIONAIS -->
    <div>
        <div class="main-preview-box">
            <?php if (!empty($jogo['imagem_url'])): ?>
                <img id="previewPrincipal"
                     src="<?= Security::e($jogo['imagem_url']) ?>"
                     alt="<?= Security::e($jogo['titulo']) ?>">
            <?php else: ?>
                <span style="color: var(--text-muted);">Sem imagem cadastrada</span>
            <?php endif; ?>
        </div>

        <?php if (!empty($jogo['imagem_url']) || !empty($telas)): ?>
            <div class="screenshots-strip">
                <?php if (!empty($jogo['imagem_url'])): ?>
                    <button type="button" class="screenshot-thumb active"
                            onclick="trocarMidiaPreview(this, '<?= Security::e($jogo['imagem_url']) ?>')"
                            title="Imagem Principal do Jogo">
                        <img src="<?= Security::e($jogo['imagem_url']) ?>" alt="Capa Principal">
                    </button>
                <?php endif; ?>

                <?php foreach ($telas as $ordem => $urlTela): ?>
                    <button type="button" class="screenshot-thumb"
                            onclick="trocarMidiaPreview(this, '<?= Security::e($urlTela) ?>')"
                            title="Tela <?= (int)$ordem ?> do Game">
                        <img src="<?= Security::e($urlTela) ?>" alt="Tela <?= (int)$ordem ?>">
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- INFORMAÇÕES E COMPRA -->
    <div style="display:flex; flex-direction:column; justify-content:space-between;">
        <div>
            <div style="margin-bottom:0.85rem;">
                <?php if ($estoque > 0): ?>
                    <span class="badge badge-success"><?= $estoque ?> unidade(s) em estoque</span>
                <?php else: ?>
                    <span class="badge badge-danger">Produto Esgotado</span>
                <?php endif; ?>
            </div>

            <?php if (!empty($jogo['plataformas_nomes'])): ?>
                <div style="margin-bottom:1rem;">
                    <div style="font-size:0.82rem; color:var(--text-muted); margin-bottom:0.35rem;">Plataformas compatíveis:</div>
                    <div class="platforms-list">
                        <?php foreach ($jogo['plataformas_nomes'] as $platNome): ?>
                            <span class="badge badge-primary"><?= Security::e($platNome) ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <h4 style="margin: 0 0 0.35rem; font-size:0.95rem; color:var(--text-muted);">Sinopse do Game</h4>
            <p style="margin-top:0; color:#e2e8f0; white-space: pre-line;">
                <?= Security::e($jogo['descricao'] ?: 'Nenhuma descrição informada para este título.') ?>
            </p>
        </div>

        <div style="border-top:1px solid var(--border); padding-top:1rem; margin-top:1rem;">
            <div style="font-size:0.85rem; color:var(--text-muted);">Preço na loja <?= Security::e($_SESSION['loja_nome'] ?? '') ?></div>
            <div class="game-price" style="font-size:1.75rem; margin-top:0.15rem;">
                R$ <?= number_format((float)$jogo['preco'], 2, ',', '.') ?>
            </div>

            <?php if ($podeComprar): ?>
                <form action="index.php?acao=add_carrinho" method="POST">
                    <?= Security::campoCsrf() ?>
                    <input type="hidden" name="jogo_id" value="<?= (int)$jogo['id'] ?>">
                    <button type="submit" class="btn btn-success btn-block" style="padding:0.7rem;"
                        <?= $estoque <= 0 ? 'disabled' : '' ?>>
                        <?= $estoque > 0 ? 'Adicionar ao Carrinho' : 'Indisponível no Momento' ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- GAMEPLAY NO YOUTUBE -->
<?php if (!empty($youtubeId)): ?>
    <div class="card">
        <div class="section-header" style="margin-bottom:0.85rem;">
            <h3 style="margin:0;">▶ Vídeo de Gameplay (YouTube)</h3>
            <a class="btn btn-secondary btn-sm"
               href="<?= Security::e($jogo['youtube_url']) ?>"
               target="_blank" rel="noopener noreferrer">
                Assistir direto no YouTube &nearr;
            </a>
        </div>

        <div class="youtube-embed">
            <iframe
                src="https://www.youtube-nocookie.com/embed/<?= Security::e($youtubeId) ?>"
                title="Gameplay de <?= Security::e($jogo['titulo']) ?>"
                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                referrerpolicy="strict-origin-when-cross-origin"
                allowfullscreen>
            </iframe>
        </div>
    </div>
<?php endif; ?>

<script>
function trocarMidiaPreview(botao, novaSrc) {
    var img = document.getElementById('previewPrincipal');
    if (img) {
        img.src = novaSrc;
    }
    var botoes = document.querySelectorAll('.screenshot-thumb');
    for (var i = 0; i < botoes.length; i++) {
        botoes[i].classList.remove('active');
    }
    botao.classList.add('active');
}
</script>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
