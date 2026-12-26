<?php
$editando = !empty($perfil_edicao);
$clonando = !$editando && !empty($origem_clone);

$titulo_pagina = $editando
    ? 'Configurar Perfil: ' . $perfil_edicao['nome']
    : ($clonando ? 'Clonar Perfil: ' . $origem_clone['nome'] : 'Criar Novo Perfil');

require_once __DIR__ . '/../partials/header.php';

$nomeInicial = $editando
    ? $perfil_edicao['nome']
    : ($clonando ? 'Cópia de ' . $origem_clone['nome'] : '');

$tipoBaseInicial = $editando
    ? $perfil_edicao['tipo_base']
    : ($clonando ? $origem_clone['tipo_base'] : 'vendedor');

$descricaoInicial = $editando
    ? ($perfil_edicao['descricao'] ?? '')
    : ($clonando ? ($origem_clone['descricao'] ?? '') : '');

$permissoesMarcadas = $editando
    ? ($perfil_edicao['permissoes'] ?? [])
    : ($clonando ? ($origem_clone['permissoes'] ?? []) : PerfilAcesso::getPermissoesPadraoPorTipo('vendedor'));

$ehSistema = $editando && (int)$perfil_edicao['sistema'] === 1;
$ehAdminSistema = $ehSistema && $perfil_edicao['tipo_base'] === 'admin';
?>

<div class="section-header">
    <div>
        <h2><?= Security::e($titulo_pagina) ?></h2>
        <p style="color: var(--text-muted); margin: 0.25rem 0 0;">
            Marque ou desmarque os itens abaixo para ativar/desativar os acessos deste perfil em tempo real.
        </p>
    </div>
    <a class="btn btn-secondary btn-sm" href="index.php?acao=admin_perfis">&larr; Voltar aos Perfis</a>
</div>

<?php require_once __DIR__ . '/_subnav.php'; ?>

<div class="card" style="max-width: 960px;">
    <form action="index.php?acao=admin_salvar_perfil" method="POST">
        <?= Security::campoCsrf() ?>
        <?php if ($editando): ?>
            <input type="hidden" name="id" value="<?= (int)$perfil_edicao['id'] ?>">
        <?php endif; ?>

        <div class="form-row">
            <div class="form-group">
                <label for="nome">Nome do Perfil *</label>
                <input class="form-control" type="text" id="nome" name="nome" required maxlength="80"
                       placeholder="Ex: Vendedor Noturno, Gerente de Catálogo..."
                       value="<?= Security::e($nomeInicial) ?>">
            </div>

            <div class="form-group">
                <label for="tipo_base">Categoria Base (Cota do Plano SaaS) *</label>
                <select class="form-control" id="tipo_base" name="tipo_base" <?= $ehSistema ? 'disabled' : '' ?>>
                    <?php foreach (PerfilAcesso::TIPOS_BASE as $chaveTipo => $rotuloTipo): ?>
                        <option value="<?= $chaveTipo ?>" <?= $tipoBaseInicial === $chaveTipo ? 'selected' : '' ?>>
                            <?= Security::e($rotuloTipo) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($ehSistema): ?>
                    <input type="hidden" name="tipo_base" value="<?= Security::e($tipoBaseInicial) ?>">
                    <small style="color:var(--text-muted);">Perfis base do sistema mantêm sua categoria de cota original.</small>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <label for="descricao">Descrição do Perfil</label>
            <input class="form-control" type="text" id="descricao" name="descricao" maxlength="255"
                   placeholder="Descreva a finalidade deste perfil na loja..."
                   value="<?= Security::e($descricaoInicial) ?>">
        </div>

        <div class="section-header" style="margin: 1.25rem 0 0.75rem;">
            <h3 style="margin:0; font-size:1.05rem;">Itens e Funcionalidades Liberadas</h3>
            <div style="display:flex; gap:0.4rem;">
                <button type="button" class="btn btn-secondary btn-sm" onclick="alternarTodasPermissoes(true)">
                    Marcar Todos
                </button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="alternarTodasPermissoes(false)">
                    Desmarcar Todos
                </button>
            </div>
        </div>

        <?php foreach ($catalogo_permissoes as $nomeGrupo => $itensGrupo): ?>
            <div class="perm-group">
                <h4><?= Security::e($nomeGrupo) ?></h4>
                <div class="perm-grid">
                    <?php foreach ($itensGrupo as $chaveItem => $descricaoItem): ?>
                        <?php
                        $marcado = in_array($chaveItem, $permissoesMarcadas, true);
                        $travadoAdmin = $ehAdminSistema && in_array($chaveItem, ['painel.acessar', 'perfis.gerenciar', 'usuarios.gerenciar'], true);
                        ?>
                        <label class="perm-item">
                            <input type="checkbox" class="chk-permissao" name="permissoes[]"
                                   value="<?= Security::e($chaveItem) ?>"
                                   <?= ($marcado || $travadoAdmin) ? 'checked' : '' ?>
                                   <?= $travadoAdmin ? 'disabled' : '' ?>>
                            <?php if ($travadoAdmin): ?>
                                <input type="hidden" name="permissoes[]" value="<?= Security::e($chaveItem) ?>">
                            <?php endif; ?>
                            <div>
                                <div style="font-weight:600;"><?= Security::e($descricaoItem) ?></div>
                                <code style="font-size:0.76rem; color:var(--text-muted);"><?= Security::e($chaveItem) ?></code>
                            </div>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <div style="display:flex; gap:0.75rem; margin-top:1.25rem;">
            <button type="submit" class="btn btn-success">
                <?= $editando ? 'Salvar Configuração do Perfil' : ($clonando ? 'Criar Perfil Clonado' : 'Criar Perfil') ?>
            </button>
            <a class="btn btn-secondary" href="index.php?acao=admin_perfis">Cancelar</a>
        </div>
    </form>
</div>

<script>
function alternarTodasPermissoes(estado) {
    var caixas = document.querySelectorAll('.chk-permissao');
    for (var i = 0; i < caixas.length; i++) {
        if (!caixas[i].disabled) {
            caixas[i].checked = estado;
        }
    }
}
</script>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
