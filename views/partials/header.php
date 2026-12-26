<?php
$tituloCompleto = isset($titulo_pagina) && $titulo_pagina !== ''
    ? Security::e($titulo_pagina) . ' — SaaS Loja de Jogos'
    : 'SaaS Loja de Jogos';
$usuarioLogado = !empty($_SESSION['usuario_logado']);
$acabouDeLogar = !empty($_SESSION['acabou_de_logar']);
if ($acabouDeLogar) {
    unset($_SESSION['acabou_de_logar']);
}
$assinaturaSessao = $usuarioLogado
    ? hash('sha256', (string)($_SESSION['sessao_token'] ?? '') . ':' . (string)($_SESSION['usuario_id'] ?? ''))
    : '';
$flashes = Security::getFlashes();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $tituloCompleto ?></title>
    <link rel="stylesheet" href="public/css/style.css">
    <?php if ($usuarioLogado): ?>
    <script>
    /**
     * Garante encerramento efetivo da sessão ao fechar o navegador (mesmo em navegadores
     * configurados com "Continuar de onde parei", que restauram cookies de sessão).
     * `sessionStorage` é apagado quando o navegador é fechado, enquanto `BroadcastChannel`
     * mantém o suporte normal à abertura de múltiplas abas enquanto o navegador estiver aberto.
     */
    (function () {
        var CHAVE = 'lojajogos_sessao_navegador';
        var tokenEsperado = <?= json_encode($assinaturaSessao) ?>;
        var novoLogin = <?= $acabouDeLogar ? 'true' : 'false' ?>;

        if (novoLogin) {
            sessionStorage.setItem(CHAVE, tokenEsperado);
        }

        var bc = ('BroadcastChannel' in window) ? new BroadcastChannel('lojajogos_abas') : null;
        if (bc) {
            bc.onmessage = function (ev) {
                if (!ev.data) return;
                if (ev.data.tipo === 'PING_ABA' && sessionStorage.getItem(CHAVE) === tokenEsperado) {
                    bc.postMessage({ tipo: 'PONG_ABA', token: tokenEsperado });
                } else if (ev.data.tipo === 'PONG_ABA' && ev.data.token === tokenEsperado) {
                    sessionStorage.setItem(CHAVE, tokenEsperado);
                }
            };
        }

        if (sessionStorage.getItem(CHAVE) !== tokenEsperado) {
            if (bc) {
                bc.postMessage({ tipo: 'PING_ABA' });
                setTimeout(function () {
                    if (sessionStorage.getItem(CHAVE) !== tokenEsperado) {
                        window.location.replace('index.php?acao=logout&motivo=navegador_fechado');
                    }
                }, 140);
            } else {
                window.location.replace('index.php?acao=logout&motivo=navegador_fechado');
            }
        }
    })();
    </script>
    <?php else: ?>
    <script>
    try { sessionStorage.removeItem('lojajogos_sessao_navegador'); } catch (e) {}
    </script>
    <?php endif; ?>
</head>
<body>
    <header class="navbar">
        <div class="container navbar-inner">
            <a class="brand" href="index.php?acao=<?= $usuarioLogado ? (Security::temPermissao('catalogo.ver') ? 'listar' : 'admin') : 'lojas' ?>">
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
                        <strong><?= Security::e($_SESSION['usuario_nome'] ?? '') ?></strong>
                        <span class="badge"><?= Security::e($_SESSION['perfil_nome'] ?? ($_SESSION['usuario_papel'] ?? '')) ?></span>
                    </span>

                    <?php if (Security::temPermissao('catalogo.ver')): ?>
                        <a class="btn btn-secondary btn-sm" href="index.php?acao=listar">Catálogo</a>
                    <?php endif; ?>

                    <?php if (Security::temPermissao('carrinho.comprar')): ?>
                        <a class="btn btn-secondary btn-sm" href="index.php?acao=ver_carrinho">
                            Carrinho (<?= (int)($qtd_carrinho ?? 0) ?>)
                        </a>
                    <?php endif; ?>

                    <?php if (Security::temPermissao('pedidos.meus')): ?>
                        <a class="btn btn-secondary btn-sm" href="index.php?acao=meus_pedidos">Meus Pedidos</a>
                    <?php endif; ?>

                    <?php if (Security::temPermissao('painel.acessar')): ?>
                        <a class="btn btn-sm" href="index.php?acao=admin">Gestão da Loja</a>
                    <?php endif; ?>

                    <a class="btn btn-secondary btn-sm" href="index.php?acao=lojas">Trocar Loja</a>

                    <form class="inline-form" action="index.php?acao=logout" method="POST"
                          onsubmit="try{sessionStorage.removeItem('lojajogos_sessao_navegador');}catch(e){}">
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
