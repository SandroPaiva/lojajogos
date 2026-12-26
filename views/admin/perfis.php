<?php
$titulo_pagina = 'Perfis de Acesso e Clonagem';
require_once __DIR__ . '/../partials/header.php';
$totalItensPossiveis = count(PerfilAcesso::listarTodasChavesPermissao());
?>

<div class="section-header">
    <div>
        <h2>Perfis de Acesso Configuráveis &amp; Clonagem</h2>
        <p style="color: var(--text-muted); margin: 0.25rem 0 0;">
            Ative ou desative acessos a itens conforme a necessidade da loja, crie novos perfis do zero ou clone perfis existentes.
        </p>
    </div>

    <a class="btn btn-success" href="index.php?acao=admin_perfil_form">+ Criar Novo Perfil</a>
</div>

<?php require_once __DIR__ . '/_subnav.php'; ?>

<div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));">
    <?php foreach ($perfis_loja as $perf): ?>
        <?php
        $ehSistema = (int)$perf['sistema'] === 1;
        $rotuloTipo = PerfilAcesso::TIPOS_BASE[$perf['tipo_base']] ?? $perf['tipo_base'];
        $qtdPerms = count($perf['permissoes'] ?? []);
        ?>
        <div class="card" style="display:flex; flex-direction:column; justify-content:space-between;">
            <div>
                <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:0.5rem; margin-bottom:0.4rem;">
                    <h3 style="margin:0; font-size:1.12rem;"><?= Security::e($perf['nome']) ?></h3>
                    <span class="badge <?= $ehSistema ? 'badge-primary' : 'badge-warning' ?>">
                        <?= $ehSistema ? 'Padrão Sistema' : 'Personalizado / Clone' ?>
                    </span>
                </div>

                <div class="game-meta">
                    Cota do Plano: <strong><?= Security::e($rotuloTipo) ?></strong> &bull;
                    Usuários vinculados: <strong><?= (int)$perf['total_usuarios'] ?></strong> &bull;
                    Acessos ativos: <strong><?= $qtdPerms ?>/<?= $totalItensPossiveis ?></strong>
                </div>

                <?php if (!empty($perf['descricao'])): ?>
                    <p style="font-size:0.88rem; color:#cbd5e1; margin:0.4rem 0 0.8rem;">
                        <?= Security::e($perf['descricao']) ?>
                    </p>
                <?php endif; ?>

                <div class="platforms-list" style="margin-bottom:1rem;">
                    <?php if (!empty($perf['permissoes'])): ?>
                        <?php foreach ($perf['permissoes'] as $chavePerm): ?>
                            <span class="badge"><?= Security::e($chavePerm) ?></span>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <span class="badge badge-danger">Nenhum item habilitado</span>
                    <?php endif; ?>
                </div>
            </div>

            <div style="border-top:1px solid var(--border); padding-top:0.85rem;">
                <div style="display:flex; gap:0.5rem; flex-wrap:wrap; margin-bottom:0.65rem;">
                    <a class="btn btn-sm" href="index.php?acao=admin_perfil_form&id=<?= (int)$perf['id'] ?>">
                        ⚙ Configurar Acessos
                    </a>
                    <a class="btn btn-secondary btn-sm" href="index.php?acao=admin_perfil_form&clonar_de=<?= (int)$perf['id'] ?>">
                        Clonar Editando
                    </a>

                    <?php if (!$ehSistema): ?>
                        <form class="inline-form" action="index.php?acao=admin_excluir_perfil" method="POST"
                              onsubmit="return confirm('Deseja excluir este perfil personalizado?');">
                            <?= Security::campoCsrf() ?>
                            <input type="hidden" name="perfil_id" value="<?= (int)$perf['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm"
                                <?= (int)$perf['total_usuarios'] > 0 ? 'disabled title="Possui usuários vinculados"' : '' ?>>
                                Excluir
                            </button>
                        </form>
                    <?php endif; ?>
                </div>

                <!-- CLONAGEM RÁPIDA EM 1 CLIQUE -->
                <form action="index.php?acao=admin_clonar_perfil" method="POST" style="display:flex; gap:0.4rem;">
                    <?= Security::campoCsrf() ?>
                    <input type="hidden" name="perfil_origem_id" value="<?= (int)$perf['id'] ?>">
                    <input class="form-control" style="padding:0.32rem 0.6rem; font-size:0.84rem;"
                           type="text" name="novo_nome" maxlength="80"
                           placeholder="Nome do clone (ex: <?= Security::e($perf['nome']) ?> Turno 2)">
                    <button type="submit" class="btn btn-secondary btn-sm">Clonar Agora</button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
