<?php
$titulo_pagina = 'Acesso ao Sistema';
require_once __DIR__ . '/partials/header.php';
?>

<div class="card auth-card">
    <h2 style="margin-top:0;">Entrar em uma Loja</h2>
    <p style="color: var(--text-muted); font-size:0.9rem;">
        Selecione a loja desejada e informe suas credenciais. Apenas uma sessão simultânea por usuário é permitida.
    </p>

    <?php if (!empty($erro)): ?>
        <div class="alert alert-erro"><?= Security::e($erro) ?></div>
    <?php endif; ?>

    <form action="index.php?acao=logar" method="POST">
        <?= Security::campoCsrf() ?>

        <div class="form-group">
            <label for="loja_id">Loja (Tenant) *</label>
            <select class="form-control" id="loja_id" name="loja_id" required>
                <?php foreach ($lojas_ativas as $loja): ?>
                    <option value="<?= (int)$loja['id'] ?>"
                        <?= ($loja_selecionada_slug ?? '') === $loja['slug'] ? 'selected' : '' ?>>
                        <?= Security::e($loja['nome']) ?> — Plano <?= Security::e(strtoupper($loja['plano'])) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="email">E-mail *</label>
            <input class="form-control" type="email" id="email" name="email" required
                   placeholder="seu@email.com">
        </div>

        <div class="form-group">
            <label for="senha">Senha *</label>
            <input class="form-control" type="password" id="senha" name="senha" required>
        </div>

        <button type="submit" class="btn btn-block">Entrar</button>
    </form>

    <div style="margin-top:1rem; font-size:0.9rem; text-align:center;">
        Ainda não tem conta nesta loja?
        <a href="index.php?acao=cadastro&loja=<?= urlencode((string)($loja_selecionada_slug ?? '')) ?>">Criar conta de cliente</a>
        <br>
        Quer vender seus jogos?
        <a href="index.php?acao=nova_loja">Criar nova loja SaaS</a>
    </div>

    <div class="hint-box">
        <strong>Contas de demonstração por Plano SaaS:</strong><br>
        &bull; <strong>Pixel Vault Games (PRO):</strong><br>
        &nbsp;&nbsp;ADM: <code>admin@lojajogos.local</code> / <code>SenhaSegura123</code><br>
        &nbsp;&nbsp;Gerente: <code>gerente@lojajogos.local</code> / <code>Cliente123!</code><br>
        &nbsp;&nbsp;Vendedor: <code>vendedor@lojajogos.local</code> / <code>Cliente123!</code><br>
        &nbsp;&nbsp;Cliente: <code>cliente@lojajogos.local</code> / <code>Cliente123!</code><br>
        &bull; <strong>Nintendo &amp; Indie Arena (ENTERPRISE):</strong>
        ADM <code>admin@arena.local</code> / <code>SenhaSegura123</code> | Cliente <code>cliente@arena.local</code> / <code>Cliente123!</code><br>
        &bull; <strong>Retro Arcade Pocket (FREE):</strong>
        ADM <code>admin@retro.local</code> / <code>SenhaSegura123</code>
    </div>
</div>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
