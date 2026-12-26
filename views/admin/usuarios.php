<?php
$titulo_pagina = 'Usuários e Cotas do Plano';
require_once __DIR__ . '/../partials/header.php';
$planoAtual = strtolower((string)($loja_atual['plano'] ?? 'free'));
?>

<div class="section-header">
    <div>
        <h2>Usuários da Loja &amp; Limites do Plano <?= Security::e(strtoupper($planoAtual)) ?></h2>
        <p style="color: var(--text-muted); margin: 0.25rem 0 0;">
            Regras de cota: <strong>Free</strong> (1 por perfil de equipe) &bull;
            <strong>Pro</strong> (1 ADM, 1 Gerente e 4 Vendedores) &bull;
            <strong>Enterprise</strong> (1 ADM, Gerentes e Vendedores ilimitados) &bull;
            <strong>Clientes ilimitados</strong> em todos os planos.
        </p>
    </div>

    <form class="inline-form" action="index.php?acao=admin_alterar_plano" method="POST">
        <?= Security::campoCsrf() ?>
        <label for="plano_select" style="font-size:0.85rem; color:var(--text-muted);">Plano da Loja:</label>
        <select class="form-control" id="plano_select" name="plano" style="width:auto; padding:0.35rem 0.65rem;">
            <option value="free" <?= $planoAtual === 'free' ? 'selected' : '' ?>>FREE</option>
            <option value="pro" <?= $planoAtual === 'pro' ? 'selected' : '' ?>>PRO</option>
            <option value="enterprise" <?= $planoAtual === 'enterprise' ? 'selected' : '' ?>>ENTERPRISE</option>
        </select>
        <button type="submit" class="btn btn-secondary btn-sm">Alterar Plano</button>
    </form>
</div>

<?php require_once __DIR__ . '/_subnav.php'; ?>

<!-- CARTÕES DE COTA DO PLANO SAAS -->
<div class="kpi-grid">
    <?php foreach ($cotas_plano as $cota): ?>
        <?php
        $ilimitado = $cota['limite'] === null;
        $esgotado = !$cota['disponivel'];
        ?>
        <div class="kpi-card">
            <div class="kpi-label"><?= Security::e($cota['rotulo']) ?></div>
            <div class="kpi-value" style="color: <?= $esgotado ? '#fca5a5' : '#6ee7b7' ?>;">
                <?= (int)$cota['usados'] ?> / <?= $ilimitado ? '∞ Ilimitado' : (int)$cota['limite'] ?>
            </div>
            <div style="font-size:0.78rem; color:var(--text-muted); margin-top:0.2rem;">
                <?= $esgotado ? 'Limite do plano atingido' : 'Vagas disponíveis' ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- CADASTRO DE NOVO USUÁRIO DA LOJA -->
<div class="card">
    <h3 style="margin-top:0;">Cadastrar Novo Usuário na Loja</h3>
    <form action="index.php?acao=admin_salvar_usuario" method="POST">
        <?= Security::campoCsrf() ?>

        <div class="form-row">
            <div class="form-group">
                <label for="nome">Nome Completo *</label>
                <input class="form-control" type="text" id="nome" name="nome" required maxlength="100">
            </div>

            <div class="form-group">
                <label for="email">E-mail de Login *</label>
                <input class="form-control" type="email" id="email" name="email" required maxlength="100">
            </div>

            <div class="form-group">
                <label for="senha">Senha Inicial (mín. 6 caracteres) *</label>
                <input class="form-control" type="password" id="senha" name="senha" minlength="6" required>
            </div>

            <div class="form-group">
                <label for="perfil_id">Perfil de Acesso *</label>
                <select class="form-control" id="perfil_id" name="perfil_id" required>
                    <?php foreach ($perfis_loja as $perf): ?>
                        <?php
                        $tipo = $perf['tipo_base'];
                        $cotaTipo = $cotas_plano[$tipo] ?? ['disponivel' => true];
                        $semVaga = !$cotaTipo['disponivel'];
                        $rotuloBase = PerfilAcesso::TIPOS_BASE[$tipo] ?? $tipo;
                        ?>
                        <option value="<?= (int)$perf['id'] ?>" <?= $semVaga ? 'disabled' : '' ?>>
                            <?= Security::e($perf['nome']) ?> [Cota: <?= Security::e($rotuloBase) ?>]<?= $semVaga ? ' — Limite atingido' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <button type="submit" class="btn btn-success">+ Cadastrar Usuário</button>
    </form>
</div>

<!-- LISTAGEM DE USUÁRIOS DA LOJA -->
<div class="card">
    <h3 style="margin-top:0;">Usuários Cadastrados nesta Loja</h3>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Usuário</th>
                    <th>Último Login / Sessão Única</th>
                    <th>Perfil de Acesso &amp; Status</th>
                    <th>Ação</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($usuarios_loja as $u): ?>
                    <?php $ehProprio = (int)$u['id'] === (int)($_SESSION['usuario_id'] ?? 0); ?>
                    <tr>
                        <td>
                            <strong><?= Security::e($u['nome']) ?></strong>
                            <?php if ($ehProprio): ?>
                                <span class="badge badge-primary">Você</span>
                            <?php endif; ?>
                            <br>
                            <small style="color:var(--text-muted);"><?= Security::e($u['email']) ?></small>
                        </td>
                        <td>
                            <?php if ((int)$u['online_agora'] === 1): ?>
                                <span class="badge badge-success">Sessão Ativa</span>
                            <?php else: ?>
                                <span class="badge">Offline</span>
                            <?php endif; ?>
                            <?php if (!empty($u['ultimo_login_ip'])): ?>
                                <div style="font-size:0.8rem; color:var(--text-muted); margin-top:0.2rem;">
                                    IP: <code><?= Security::e($u['ultimo_login_ip']) ?></code>
                                    <?= !empty($u['ultimo_login_em']) ? ' em ' . Security::e($u['ultimo_login_em']) : '' ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form class="inline-form" action="index.php?acao=admin_atualizar_usuario" method="POST">
                                <?= Security::campoCsrf() ?>
                                <input type="hidden" name="usuario_id" value="<?= (int)$u['id'] ?>">

                                <select class="form-control" name="perfil_id" style="width:auto; padding:0.3rem 0.55rem;">
                                    <?php foreach ($perfis_loja as $perf): ?>
                                        <option value="<?= (int)$perf['id'] ?>"
                                            <?= (int)$u['perfil_id'] === (int)$perf['id'] ? 'selected' : '' ?>>
                                            <?= Security::e($perf['nome']) ?> (<?= Security::e($perf['tipo_base']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                                <select class="form-control" name="ativo" style="width:auto; padding:0.3rem 0.55rem;"
                                        <?= $ehProprio ? 'disabled' : '' ?>>
                                    <option value="1" <?= (int)$u['ativo'] === 1 ? 'selected' : '' ?>>Ativo</option>
                                    <option value="0" <?= (int)$u['ativo'] === 0 ? 'selected' : '' ?>>Inativo</option>
                                </select>
                                <?php if ($ehProprio): ?>
                                    <input type="hidden" name="ativo" value="1">
                                <?php endif; ?>

                                <button type="submit" class="btn btn-secondary btn-sm">Salvar</button>
                            </form>
                        </td>
                        <td>
                            <?php if (!$ehProprio): ?>
                                <form class="inline-form" action="index.php?acao=admin_excluir_usuario" method="POST"
                                      onsubmit="return confirm('Confirma a exclusão deste usuário?');">
                                    <?= Security::campoCsrf() ?>
                                    <input type="hidden" name="usuario_id" value="<?= (int)$u['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Excluir</button>
                                </form>
                            <?php else: ?>
                                <span style="color:var(--text-muted); font-size:0.82rem;">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>
