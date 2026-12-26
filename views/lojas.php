<?php
$titulo_pagina = 'Vitrine de Lojas SaaS';
require_once __DIR__ . '/partials/header.php';
?>

<div class="section-header">
    <div>
        <h2>Lojas Ativas na Plataforma SaaS</h2>
        <p style="color: var(--text-muted); margin: 0.25rem 0 0;">
            Cada loja possui seu próprio catálogo, estoque, preços, clientes e pedidos isolados.
        </p>
    </div>
    <a class="btn btn-success" href="index.php?acao=nova_loja">+ Criar Nova Loja SaaS</a>
</div>

<?php if (!empty($lojas_ativas)): ?>
    <div class="grid">
        <?php foreach ($lojas_ativas as $loja): ?>
            <div class="card game-card">
                <div>
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:0.5rem; margin-bottom:0.5rem;">
                        <h3 class="game-title" style="margin:0;"><?= Security::e($loja['nome']) ?></h3>
                        <span class="badge badge-primary"><?= Security::e(strtoupper($loja['plano'])) ?></span>
                    </div>
                    <div class="game-meta">
                        Slug: <code><?= Security::e($loja['slug']) ?></code> &bull;
                        <?= (int)$loja['total_jogos'] ?> jogo(s) no catálogo
                    </div>
                    <p class="game-desc">
                        <?= Security::e($loja['descricao'] ?: 'Loja parceira da plataforma SaaS Loja de Jogos.') ?>
                    </p>
                </div>

                <div style="display:flex; gap:0.5rem; flex-wrap:wrap; margin-top:0.75rem;">
                    <?php if (!empty($_SESSION['usuario_logado']) && (int)($_SESSION['loja_id'] ?? 0) === (int)$loja['id']): ?>
                        <a class="btn btn-success btn-sm" href="index.php?acao=listar">Loja Atual — Ver Catálogo</a>
                    <?php else: ?>
                        <a class="btn btn-sm" href="index.php?acao=login&loja=<?= urlencode($loja['slug']) ?>&trocar=1">
                            Entrar nesta Loja
                        </a>
                        <a class="btn btn-secondary btn-sm" href="index.php?acao=cadastro&loja=<?= urlencode($loja['slug']) ?>">
                            Cadastrar-se como Cliente
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="card">
        <p>Nenhuma loja ativa encontrada. Crie a primeira loja da plataforma!</p>
        <a class="btn" href="index.php?acao=nova_loja">Criar Primeira Loja</a>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
