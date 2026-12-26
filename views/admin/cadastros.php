<?php
$titulo_pagina = 'Cadastros Auxiliares';
require_once __DIR__ . '/../partials/header.php';
?>

<div class="section-header">
    <div>
        <h2>Categorias, Fabricantes e Plataformas</h2>
        <p style="color: var(--text-muted); margin: 0.25rem 0 0;">
            As categorias são exclusivas da loja <strong><?= Security::e($_SESSION['loja_nome'] ?? '') ?></strong>; fabricantes e plataformas são compartilhados na rede SaaS.
        </p>
    </div>
    <a class="btn btn-secondary btn-sm" href="index.php?acao=admin">&larr; Voltar ao Painel</a>
</div>

<?php require_once __DIR__ . '/_subnav.php'; ?>

<div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));">
    <!-- CATEGORIAS DO TENANT -->
    <div class="card">
        <h3 style="margin-top:0;">Categorias desta Loja</h3>
        <form action="index.php?acao=admin_salvar_categoria" method="POST" style="margin-bottom:1rem;">
            <?= Security::campoCsrf() ?>
            <div style="display:flex; gap:0.5rem;">
                <input class="form-control" type="text" name="nome" placeholder="Nova categoria (ex: Indie)" required maxlength="50">
                <button type="submit" class="btn btn-success">Adicionar</button>
            </div>
        </form>

        <table>
            <thead>
                <tr>
                    <th>Categoria</th>
                    <th>Jogos</th>
                    <th>Ação</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categorias_loja as $cat): ?>
                    <tr>
                        <td><?= Security::e($cat['nome']) ?></td>
                        <td><?= (int)$cat['total_jogos'] ?></td>
                        <td>
                            <form class="inline-form" action="index.php?acao=admin_excluir_categoria" method="POST">
                                <?= Security::campoCsrf() ?>
                                <input type="hidden" name="categoria_id" value="<?= (int)$cat['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm"
                                    <?= (int)$cat['total_jogos'] > 0 ? 'disabled title="Possui jogos vinculados"' : '' ?>>
                                    Excluir
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- FABRICANTES GLOBAIS -->
    <div class="card">
        <h3 style="margin-top:0;">Fabricantes (Rede SaaS)</h3>
        <form action="index.php?acao=admin_salvar_fabricante" method="POST" style="margin-bottom:1rem;">
            <?= Security::campoCsrf() ?>
            <div class="form-group" style="margin-bottom:0.5rem;">
                <input class="form-control" type="text" name="nome" placeholder="Nome do fabricante (ex: Capcom)" required maxlength="100">
            </div>
            <div style="display:flex; gap:0.5rem;">
                <input class="form-control" type="url" name="site_url" placeholder="https://site-oficial.com (opcional)">
                <button type="submit" class="btn btn-success">Adicionar</button>
            </div>
        </form>

        <div style="max-height: 290px; overflow-y:auto;">
            <table>
                <thead>
                    <tr>
                        <th>Fabricante</th>
                        <th>Site</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($fabricantes as $fab): ?>
                        <tr>
                            <td><?= Security::e($fab['nome']) ?></td>
                            <td>
                                <?php if (!empty($fab['site_url'])): ?>
                                    <a href="<?= Security::e($fab['site_url']) ?>" target="_blank" rel="noopener noreferrer">Abrir</a>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- PLATAFORMAS GLOBAIS -->
    <div class="card">
        <h3 style="margin-top:0;">Plataformas (Rede SaaS)</h3>
        <form action="index.php?acao=admin_salvar_plataforma" method="POST" style="margin-bottom:1rem;">
            <?= Security::campoCsrf() ?>
            <div style="display:flex; gap:0.5rem;">
                <input class="form-control" type="text" name="nome" placeholder="Nova plataforma (ex: Steam Deck)" required maxlength="50">
                <button type="submit" class="btn btn-success">Adicionar</button>
            </div>
        </form>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Plataforma</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($plataformas as $plat): ?>
                    <tr>
                        <td>#<?= (int)$plat['id'] ?></td>
                        <td><?= Security::e($plat['nome']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
