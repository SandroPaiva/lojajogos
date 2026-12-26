<?php
$tituloCompleto = isset($titulo_pagina) && $titulo_pagina !== ''
    ? Security::e($titulo_pagina) . ' — SaaS Loja de Jogos'
    : 'SaaS Loja de Jogos';
$usuarioLogado = !empty($_SESSION['usuario_logado']);
$ehAdmin = $usuarioLogado && (($_SESSION['usuario_papel'] ?? '') === 'admin');
$flashes = Security::getFlashes();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $tituloCompleto ?></title>
    <link rel="stylesheet" href="public/css/style.css">
</head>
<body>
    <header class="navbar">
        <div class="container navbar-inner">
            <a class="brand" href="index.php?acao=<?= $usuarioLogado ? 'listar' : 'lojas' ?>">
                <?php if ($usuarioLogado): ?>
                    <span>🎮 <?= Security::e($_SESSION['loja_nome'] ?? 'Loja') ?></span>
                    <span class="badge badge-primary">Plano <?= Security::e(strtoupper((string)($_SESSION['loja_plano'] ?? 'FREE'))) ?></span>
                <?php else: ?>
                    <span>🎮 SaaS — Loja de Jogos</span>
                    <span class="badge badge-primary">Multi-Tenant</span>
                <?php endif; ?>
            </a>

            <nav class="nav-links">
                <?php if ($usuarioLogado): ?>
                    <span class="nav-user">
                        Olá, <strong><?= Security::e($_SESSION['usuario_nome'] ?? '') ?></strong>
                        (<?= $ehAdmin ? 'Admin' : 'Cliente' ?>)
                    </span>
                    <a class="btn btn-secondary btn-sm" href="index.php?acao=listar">Catálogo</a>
                    <a class="btn btn-secondary btn-sm" href="index.php?acao=ver_carrinho">
                        Carrinho (<?= (int)($qtd_carrinho ?? 0) ?>)
                    </a>
                    <a class="btn btn-secondary btn-sm" href="index.php?acao=meus_pedidos">Meus Pedidos</a>
                    <?php if ($ehAdmin): ?>
                        <a class="btn btn-sm" href="index.php?acao=admin">Painel Lojista</a>
                    <?php endif; ?>
                    <a class="btn btn-secondary btn-sm" href="index.php?acao=lojas">Trocar Loja</a>
                    <form class="inline-form" action="index.php?acao=logout" method="POST">
                        <?= Security::campoCsrf() ?>
                        <button type="submit" class="btn btn-danger btn-sm">Sair</button>
                    </form>
                <?php else: ?>
                    <a class="btn btn-secondary btn-sm" href="index.php?acao=lojas">Vitrine de Lojas</a>
                    <a class="btn btn-secondary btn-sm" href="index.php?acao=login">Entrar</a>
                    <a class="btn btn-secondary btn-sm" href="index.php?acao=cadastro">Criar Conta</a>
                    <a class="btn btn-sm" href="index.php?acao=nova_loja">+ Criar Minha Loja</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="container">
        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?= Security::e($flash['tipo']) ?>">
                <?= Security::e($flash['mensagem']) ?>
            </div>
        <?php endforeach; ?>
