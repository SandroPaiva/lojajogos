<?php

require_once __DIR__ . '/PerfilAcesso.php';

class Usuario {
    private PDO $conn;
    private string $tabela = 'usuarios';

    public ?int $id = null;
    public ?int $loja_id = null;
    public ?int $perfil_id = null;
    public string $perfil_nome = '';
    public string $nome = '';
    public string $email = '';
    public string $senha = '';
    public string $papel = 'cliente';
    public string $sessao_token = '';
    public array $permissoes = [];
    public string $erro = '';

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    // Auto-cadastro público de clientes (sempre perfil Cliente, ilimitado em todos os planos)
    public function registrar(): bool {
        if (empty($this->loja_id) || $this->loja_id <= 0) {
            $this->erro = 'Selecione uma loja válida para realizar o cadastro.';
            return false;
        }

        $perfilModel = new PerfilAcesso($this->conn);
        $perfilCliente = $perfilModel->buscarPerfilPadraoCliente($this->loja_id);
        if (!$perfilCliente) {
            $this->erro = 'Perfil padrão de cliente não encontrado nesta loja.';
            return false;
        }

        $res = $this->criarNaLoja(
            $this->loja_id,
            (int)$perfilCliente['id'],
            $this->nome,
            $this->email,
            $this->senha
        );

        if (!$res['sucesso']) {
            $this->erro = $res['mensagem'];
            return false;
        }

        $this->id = $res['usuario_id'];
        $this->perfil_id = (int)$perfilCliente['id'];
        $this->papel = 'cliente';
        return true;
    }

    // Criação de usuário (cliente ou membro da equipe) validando transacionalmente a cota do plano SaaS
    public function criarNaLoja(
        int $loja_id,
        int $perfil_id,
        string $nome,
        string $email,
        string $senha
    ): array {
        $nome = trim(strip_tags($nome));
        $email = trim(strip_tags($email));

        if ($nome === '') {
            return ['sucesso' => false, 'mensagem' => 'Informe o nome completo do usuário.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['sucesso' => false, 'mensagem' => 'Informe um endereço de e-mail válido.'];
        }
        if (strlen($senha) < 6) {
            return ['sucesso' => false, 'mensagem' => 'A senha deve ter no mínimo 6 caracteres.'];
        }

        try {
            $this->conn->beginTransaction();

            // Trava a linha da loja para serializar cadastros simultâneos e garantir respeito estrito à cota do plano
            $stmtLoja = $this->conn->prepare("SELECT id, plano FROM lojas WHERE id = :id AND ativa = 1 FOR UPDATE");
            $stmtLoja->execute([':id' => $loja_id]);
            $loja = $stmtLoja->fetch(PDO::FETCH_ASSOC);
            if (!$loja) {
                $this->conn->rollBack();
                return ['sucesso' => false, 'mensagem' => 'Loja inválida ou inativa.'];
            }

            $perfilModel = new PerfilAcesso($this->conn);
            $perfil = $perfilModel->buscarPorId($loja_id, $perfil_id);
            if (!$perfil) {
                $this->conn->rollBack();
                return ['sucesso' => false, 'mensagem' => 'Selecione um perfil de acesso válido desta loja.'];
            }

            // Verifica cota do plano SaaS para o tipo_base do perfil escolhido
            $cota = $perfilModel->verificarDisponibilidadeCota($loja_id, $loja['plano'], $perfil['tipo_base']);
            if (!$cota['permitido']) {
                $this->conn->rollBack();
                return ['sucesso' => false, 'mensagem' => $cota['mensagem']];
            }

            // Verifica duplicidade de e-mail dentro da loja
            $stmtDup = $this->conn->prepare(
                "SELECT id FROM {$this->tabela} WHERE loja_id = :loja_id AND email = :email LIMIT 1"
            );
            $stmtDup->execute([':loja_id' => $loja_id, ':email' => $email]);
            if ($stmtDup->fetch()) {
                $this->conn->rollBack();
                return ['sucesso' => false, 'mensagem' => 'Este e-mail já está cadastrado nesta loja.'];
            }

            $senhaHash = password_hash($senha, PASSWORD_DEFAULT);
            $stmtIns = $this->conn->prepare(
                "INSERT INTO {$this->tabela} (loja_id, perfil_id, nome, email, senha, papel, ativo)
                 VALUES (:loja_id, :perfil_id, :nome, :email, :senha, :papel, 1)"
            );
            $stmtIns->execute([
                ':loja_id' => $loja_id,
                ':perfil_id' => $perfil_id,
                ':nome' => $nome,
                ':email' => $email,
                ':senha' => $senhaHash,
                ':papel' => $perfil['tipo_base'],
            ]);
            $novoId = (int)$this->conn->lastInsertId();

            $this->conn->commit();
            return [
                'sucesso' => true,
                'usuario_id' => $novoId,
                'mensagem' => "Usuário '{$nome}' cadastrado com o perfil '{$perfil['nome']}'.",
            ];
        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            error_log("Erro ao criar usuário na loja: " . $e->getMessage());
            return ['sucesso' => false, 'mensagem' => 'Erro interno ao cadastrar usuário.'];
        }
    }

    /**
     * Autentica o usuário, gera um novo token exclusivo de sessão e grava o IP atual,
     * derrubando automaticamente qualquer sessão anterior ativa com o mesmo login.
     */
    public function fazerLogin(int $loja_id, string $email_digitado, string $senha_digitada, string $ip_cliente = '127.0.0.1'): bool {
        $email_limpo = trim(strip_tags($email_digitado));

        $query = "SELECT
                    u.id,
                    u.loja_id,
                    u.perfil_id,
                    u.nome,
                    u.email,
                    u.senha,
                    u.ativo,
                    p.nome AS perfil_nome,
                    p.tipo_base
                  FROM {$this->tabela} u
                  INNER JOIN perfis_acesso p ON u.perfil_id = p.id
                  WHERE u.loja_id = :loja_id AND u.email = :email
                  LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([
            ':loja_id' => $loja_id,
            ':email' => $email_limpo,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int)$row['ativo'] !== 1) {
            return false;
        }

        if (!password_verify($senha_digitada, $row['senha'])) {
            return false;
        }

        // Gera novo token criptográfico de sessão única e registra o IP deste login
        $novoToken = bin2hex(random_bytes(32));
        $stmtSessao = $this->conn->prepare(
            "UPDATE {$this->tabela}
             SET sessao_token_ativo = :token,
                 ultimo_login_ip = :ip,
                 ultimo_login_em = NOW()
             WHERE id = :id"
        );
        $stmtSessao->execute([
            ':token' => $novoToken,
            ':ip' => $ip_cliente,
            ':id' => (int)$row['id'],
        ]);

        $perfilModel = new PerfilAcesso($this->conn);

        $this->id = (int)$row['id'];
        $this->loja_id = (int)$row['loja_id'];
        $this->perfil_id = (int)$row['perfil_id'];
        $this->perfil_nome = $row['perfil_nome'];
        $this->nome = $row['nome'];
        $this->email = $row['email'];
        $this->papel = $row['tipo_base'];
        $this->sessao_token = $novoToken;
        $this->permissoes = $perfilModel->obterPermissoesDoPerfil($this->perfil_id);

        return true;
    }

    public function registrarSessaoInicial(int $usuario_id, string $ip_cliente): string {
        $token = bin2hex(random_bytes(32));
        $stmt = $this->conn->prepare(
            "UPDATE {$this->tabela}
             SET sessao_token_ativo = :token,
                 ultimo_login_ip = :ip,
                 ultimo_login_em = NOW()
             WHERE id = :id"
        );
        $stmt->execute([
            ':token' => $token,
            ':ip' => $ip_cliente,
            ':id' => $usuario_id,
        ]);
        return $token;
    }

    // Limpa o token no logout voluntário apenas se o token ainda pertencer a esta sessão
    public function encerrarSessaoNoBanco(int $usuario_id, string $token_sessao): void {
        if ($usuario_id <= 0 || $token_sessao === '') {
            return;
        }
        $stmt = $this->conn->prepare(
            "UPDATE {$this->tabela}
             SET sessao_token_ativo = NULL
             WHERE id = :id AND sessao_token_ativo = :token"
        );
        $stmt->execute([
            ':id' => $usuario_id,
            ':token' => $token_sessao,
        ]);
    }

    public function listarPorLoja(int $loja_id): array {
        $sql = "SELECT
                    u.id,
                    u.nome,
                    u.email,
                    u.papel,
                    u.perfil_id,
                    u.ativo,
                    u.ultimo_login_ip,
                    u.ultimo_login_em,
                    u.criado_em,
                    (u.sessao_token_ativo IS NOT NULL) AS online_agora,
                    p.nome AS perfil_nome,
                    p.tipo_base
                FROM {$this->tabela} u
                INNER JOIN perfis_acesso p ON u.perfil_id = p.id
                WHERE u.loja_id = :loja_id
                ORDER BY FIELD(p.tipo_base, 'admin', 'gerente', 'vendedor', 'cliente'), u.nome ASC";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':loja_id' => $loja_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function atualizarPerfilUsuario(
        int $loja_id,
        int $usuario_alvo_id,
        int $novo_perfil_id,
        int $ativo,
        int $usuario_operador_id
    ): array {
        try {
            $this->conn->beginTransaction();

            $stmtLoja = $this->conn->prepare("SELECT plano FROM lojas WHERE id = :id FOR UPDATE");
            $stmtLoja->execute([':id' => $loja_id]);
            $loja = $stmtLoja->fetch(PDO::FETCH_ASSOC);
            if (!$loja) {
                $this->conn->rollBack();
                return ['sucesso' => false, 'mensagem' => 'Loja não encontrada.'];
            }

            $stmtUsr = $this->conn->prepare(
                "SELECT u.*, p.tipo_base AS tipo_atual
                 FROM {$this->tabela} u
                 INNER JOIN perfis_acesso p ON u.perfil_id = p.id
                 WHERE u.id = :id AND u.loja_id = :loja_id
                 LIMIT 1"
            );
            $stmtUsr->execute([':id' => $usuario_alvo_id, ':loja_id' => $loja_id]);
            $alvo = $stmtUsr->fetch(PDO::FETCH_ASSOC);
            if (!$alvo) {
                $this->conn->rollBack();
                return ['sucesso' => false, 'mensagem' => 'Usuário não encontrado nesta loja.'];
            }

            $perfilModel = new PerfilAcesso($this->conn);
            $novoPerfil = $perfilModel->buscarPorId($loja_id, $novo_perfil_id);
            if (!$novoPerfil) {
                $this->conn->rollBack();
                return ['sucesso' => false, 'mensagem' => 'Perfil selecionado inválido.'];
            }

            if ($usuario_alvo_id === $usuario_operador_id && ($ativo !== 1 || $novoPerfil['tipo_base'] !== 'admin' && $alvo['tipo_atual'] === 'admin')) {
                $this->conn->rollBack();
                return ['sucesso' => false, 'mensagem' => 'Você não pode desativar sua própria conta ou remover seu próprio perfil de ADM.'];
            }

            // Verifica se a mudança de tipo_base respeita o limite do plano (ignorando o próprio usuário na contagem)
            if ($novoPerfil['tipo_base'] !== $alvo['tipo_atual']) {
                $cota = $perfilModel->verificarDisponibilidadeCota(
                    $loja_id,
                    $loja['plano'],
                    $novoPerfil['tipo_base'],
                    $usuario_alvo_id
                );
                if (!$cota['permitido']) {
                    $this->conn->rollBack();
                    return ['sucesso' => false, 'mensagem' => $cota['mensagem']];
                }
            }

            $stmtUpd = $this->conn->prepare(
                "UPDATE {$this->tabela}
                 SET perfil_id = :perfil_id,
                     papel = :papel,
                     ativo = :ativo,
                     sessao_token_ativo = CASE WHEN :ativo_check = 0 THEN NULL ELSE sessao_token_ativo END
                 WHERE id = :id AND loja_id = :loja_id"
            );
            $stmtUpd->execute([
                ':perfil_id' => $novo_perfil_id,
                ':papel' => $novoPerfil['tipo_base'],
                ':ativo' => $ativo ? 1 : 0,
                ':ativo_check' => $ativo ? 1 : 0,
                ':id' => $usuario_alvo_id,
                ':loja_id' => $loja_id,
            ]);

            $this->conn->commit();
            return ['sucesso' => true, 'mensagem' => "Usuário '{$alvo['nome']}' atualizado com sucesso."];
        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            error_log("Erro ao atualizar usuário: " . $e->getMessage());
            return ['sucesso' => false, 'mensagem' => 'Erro interno ao atualizar o usuário.'];
        }
    }

    public function excluirDaLoja(int $loja_id, int $usuario_alvo_id, int $usuario_operador_id): array {
        if ($usuario_alvo_id === $usuario_operador_id) {
            return ['sucesso' => false, 'mensagem' => 'Você não pode excluir sua própria conta logada.'];
        }

        try {
            $stmt = $this->conn->prepare("DELETE FROM {$this->tabela} WHERE id = :id AND loja_id = :loja_id");
            $stmt->execute([':id' => $usuario_alvo_id, ':loja_id' => $loja_id]);
            if ($stmt->rowCount() === 0) {
                return ['sucesso' => false, 'mensagem' => 'Usuário não encontrado nesta loja.'];
            }
            return ['sucesso' => true, 'mensagem' => 'Usuário excluído com sucesso.'];
        } catch (PDOException $e) {
            return ['sucesso' => false, 'mensagem' => 'Não é possível excluir um usuário que possui pedidos registrados. Você pode desativá-lo.'];
        }
    }
}
