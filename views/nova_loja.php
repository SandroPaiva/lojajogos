<?php
$titulo_pagina = 'Criar Nova Loja SaaS';
require_once __DIR__ . '/partials/header.php';
?>

<div class="card auth-card" style="max-width: 620px;">
    <h2 style="margin-top:0;">Criar Minha Loja (Onboarding SaaS)</h2>
    <p style="color: var(--text-muted); font-size:0.92rem;">
        Lance uma nova loja independente na plataforma com categorias iniciais e sua conta de Administrador Lojista.
    </p>

    <?php if (!empty($erro)): ?>
        <div class="alert alert-erro"><?= Security::e($erro) ?></div>
    <?php endif; ?>

    <form action="index.php?acao=criar_loja" method="POST">
        <?= Security::campoCsrf() ?>

        <div class="form-row">
            <div class="form-group">
                <label for="nome_loja">Nome da Loja *</label>
                <input class="form-control" type="text" id="nome_loja" name="nome_loja" required
                       placeholder="Ex: Cyber Games Brasil"
                       value="<?= Security::e($form_dados['nome_loja'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label for="slug">Slug da URL (opcional)</label>
                <input class="form-control" type="text" id="slug" name="slug"
                       placeholder="Ex: cyber-games"
                       value="<?= Security::e($form_dados['slug'] ?? '') ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="plano">Plano SaaS *</label>
                <select class="form-control" id="plano" name="plano">
                    <?php
                    $planoAtual = $form_dados['plano'] ?? 'pro';
                    foreach (['free' => 'Free (Iniciante)', 'pro' => 'Pro (Recomendado)', 'enterprise' => 'Enterprise (Ilimitado)'] as $valor => $rotulo):
                    ?>
                        <option value="<?= $valor ?>" <?= $planoAtual === $valor ? 'selected' : '' ?>>
                            <?= Security::e($rotulo) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="descricao">Descrição Curta da Loja</label>
            <input class="form-control" type="text" id="descricao" name="descricao" maxlength="255"
                   placeholder="Especialidade da sua loja de jogos..."
                   value="<?= Security::e($form_dados['descricao'] ?? '') ?>">
        </div>

        <hr style="border-color: var(--border); margin: 1.25rem 0;">
        <h3 style="margin-top:0; font-size:1.05rem;">Dados do Administrador da Loja</h3>

        <div class="form-row">
            <div class="form-group">
                <label for="nome_admin">Seu Nome *</label>
                <input class="form-control" type="text" id="nome_admin" name="nome_admin" required
                       value="<?= Security::e($form_dados['nome_admin'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label for="email_admin">E-mail de Acesso *</label>
                <input class="form-control" type="email" id="email_admin" name="email_admin" required
                       value="<?= Security::e($form_dados['email_admin'] ?? '') ?>">
            </div>
        </div>

        <div class="form-group">
            <label for="senha_admin">Senha (mínimo 6 caracteres) *</label>
            <input class="form-control" type="password" id="senha_admin" name="senha_admin" minlength="6" required>
        </div>

        <button type="submit" class="btn btn-success btn-block">Criar Loja e Acessar Painel</button>
    </form>
</div>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
