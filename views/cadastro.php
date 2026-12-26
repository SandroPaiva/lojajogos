<?php
$titulo_pagina = 'Criar Conta de Cliente';
require_once __DIR__ . '/partials/header.php';
?>

<div class="card auth-card">
    <h2 style="margin-top:0;">Criar Conta de Cliente</h2>
    <p style="color: var(--text-muted); font-size:0.9rem;">
        Seu cadastro será vinculado à loja selecionada abaixo.
    </p>

    <?php if (!empty($erro)): ?>
        <div class="alert alert-erro"><?= Security::e($erro) ?></div>
    <?php endif; ?>

    <form action="index.php?acao=registrar" method="POST">
        <?= Security::campoCsrf() ?>

        <div class="form-group">
            <label for="loja_id">Loja (Tenant) *</label>
            <select class="form-control" id="loja_id" name="loja_id" required>
                <?php foreach ($lojas_ativas as $loja): ?>
                    <option value="<?= (int)$loja['id'] ?>"
                        <?= ($loja_selecionada_slug ?? '') === $loja['slug'] ? 'selected' : '' ?>>
                        <?= Security::e($loja['nome']) ?> (<?= Security::e($loja['slug']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="nome">Nome Completo *</label>
            <input class="form-control" type="text" id="nome" name="nome" required
                   value="<?= Security::e($form_cadastro['nome'] ?? '') ?>">
        </div>

        <div class="form-group">
            <label for="email">E-mail *</label>
            <input class="form-control" type="email" id="email" name="email" required
                   value="<?= Security::e($form_cadastro['email'] ?? '') ?>">
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="senha">Senha (mín. 6 caracteres) *</label>
                <input class="form-control" type="password" id="senha" name="senha" minlength="6" required>
            </div>

            <div class="form-group">
                <label for="confirmar_senha">Confirmar Senha *</label>
                <input class="form-control" type="password" id="confirmar_senha" name="confirmar_senha" minlength="6" required>
            </div>
        </div>

        <button type="submit" class="btn btn-success btn-block">Concluir Cadastro</button>
    </form>

    <div style="margin-top:1rem; font-size:0.9rem; text-align:center;">
        Já possui cadastro?
        <a href="index.php?acao=login&loja=<?= urlencode((string)($loja_selecionada_slug ?? '')) ?>">Fazer login</a>
    </div>
</div>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
