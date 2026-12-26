<?php
$acaoAtual = $_GET['acao'] ?? 'admin';
?>
<div class="admin-subnav">
    <?php if (Security::temPermissao('painel.acessar')): ?>
        <a class="btn btn-sm <?= $acaoAtual === 'admin' ? '' : 'btn-secondary' ?>" href="index.php?acao=admin">
            📊 Visão Geral &amp; Estoque
        </a>
    <?php endif; ?>

    <?php if (Security::temPermissao('jogos.cadastrar')): ?>
        <a class="btn btn-sm <?= $acaoAtual === 'admin_jogo_form' ? '' : 'btn-secondary' ?>" href="index.php?acao=admin_jogo_form">
            🎮 + Novo Jogo
        </a>
    <?php endif; ?>

    <?php if (Security::temPermissao('cadastros.gerenciar')): ?>
        <a class="btn btn-sm <?= $acaoAtual === 'admin_cadastros' ? '' : 'btn-secondary' ?>" href="index.php?acao=admin_cadastros">
            🗂 Categorias &amp; Plataformas
        </a>
    <?php endif; ?>

    <?php if (Security::temPermissao('usuarios.gerenciar')): ?>
        <a class="btn btn-sm <?= $acaoAtual === 'admin_usuarios' ? '' : 'btn-secondary' ?>" href="index.php?acao=admin_usuarios">
            👥 Usuários &amp; Cotas do Plano
        </a>
    <?php endif; ?>

    <?php if (Security::temPermissao('perfis.gerenciar')): ?>
        <a class="btn btn-sm <?= in_array($acaoAtual, ['admin_perfis', 'admin_perfil_form'], true) ? '' : 'btn-secondary' ?>" href="index.php?acao=admin_perfis">
            🔐 Perfis de Acesso &amp; Clonagem
        </a>
    <?php endif; ?>
</div>
