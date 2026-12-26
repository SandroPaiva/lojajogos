<?php

require_once __DIR__ . '/PerfilAcesso.php';

class Loja {
    private PDO $conn;
    private string $tabela = 'lojas';

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function listarAtivas(): array {
        $query = "SELECT
                    l.id,
                    l.nome,
                    l.slug,
                    l.descricao,
                    l.plano,
                    l.criado_em,
                    COUNT(j.id) AS total_jogos
                  FROM {$this->tabela} l
                  LEFT JOIN jogos j ON j.loja_id = l.id
                  WHERE l.ativa = 1
                  GROUP BY l.id
                  ORDER BY l.id ASC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function buscarPorId(int $id): ?array {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->tabela} WHERE id = :id AND ativa = 1 LIMIT 1");
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function buscarPorSlug(string $slug): ?array {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->tabela} WHERE slug = :slug AND ativa = 1 LIMIT 1");
        $stmt->bindValue(':slug', trim($slug));
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function gerarSlug(string $texto): string {
        $mapa = [
            'á'=>'a','à'=>'a','ã'=>'a','â'=>'a','ä'=>'a','Á'=>'a','À'=>'a','Ã'=>'a','Â'=>'a','Ä'=>'a',
            'é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','É'=>'e','È'=>'e','Ê'=>'e','Ë'=>'e',
            'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','Í'=>'i','Ì'=>'i','Î'=>'i','Ï'=>'i',
            'ó'=>'o','ò'=>'o','õ'=>'o','ô'=>'o','ö'=>'o','Ó'=>'o','Ò'=>'o','Õ'=>'o','Ô'=>'o','Ö'=>'o',
            'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','Ú'=>'u','Ù'=>'u','Û'=>'u','Ü'=>'u',
            'ç'=>'c','Ç'=>'c','ñ'=>'n','Ñ'=>'n'
        ];
        $slug = strtolower(strtr(trim($texto), $mapa));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        return trim($slug, '-');
    }

    // Onboarding SaaS: cria loja, os 4 perfis padrão configuráveis, categorias iniciais e o ADM da loja
    public function criarComAdmin(
        string $nomeLoja,
        string $slugInformado,
        string $descricao,
        string $plano,
        string $nomeAdmin,
        string $emailAdmin,
        string $senhaAdmin,
        string $ipCliente = '127.0.0.1'
    ): array {
        $nomeLoja = trim(strip_tags($nomeLoja));
        $descricao = trim(strip_tags($descricao));
        $nomeAdmin = trim(strip_tags($nomeAdmin));
        $emailAdmin = trim(strip_tags($emailAdmin));
        $slug = self::gerarSlug($slugInformado !== '' ? $slugInformado : $nomeLoja);
        $planosValidos = ['free', 'pro', 'enterprise'];
        if (!in_array($plano, $planosValidos, true)) {
            $plano = 'free';
        }

        if ($nomeLoja === '' || $slug === '') {
            return ['sucesso' => false, 'mensagem' => 'Informe um nome e um identificador (slug) válidos para a loja.'];
        }
        if ($nomeAdmin === '' || !filter_var($emailAdmin, FILTER_VALIDATE_EMAIL)) {
            return ['sucesso' => false, 'mensagem' => 'Informe um nome e um e-mail válidos para o administrador.'];
        }
        if (strlen($senhaAdmin) < 6) {
            return ['sucesso' => false, 'mensagem' => 'A senha do administrador deve ter pelo menos 6 caracteres.'];
        }
        if ($this->buscarPorSlug($slug) !== null) {
            return ['sucesso' => false, 'mensagem' => "Já existe uma loja utilizando o slug '{$slug}'."];
        }

        try {
            $this->conn->beginTransaction();

            $stmtLoja = $this->conn->prepare(
                "INSERT INTO {$this->tabela} (nome, slug, descricao, plano, ativa)
                 VALUES (:nome, :slug, :descricao, :plano, 1)"
            );
            $stmtLoja->execute([
                ':nome' => $nomeLoja,
                ':slug' => $slug,
                ':descricao' => $descricao !== '' ? $descricao : null,
                ':plano' => $plano,
            ]);
            $lojaId = (int)$this->conn->lastInsertId();

            // 1. Cria os 4 perfis padrão (ADM, Gerente, Vendedor e Cliente) e suas permissões
            $perfilModel = new PerfilAcesso($this->conn);
            $idsPerfis = $perfilModel->criarPerfisPadraoParaLoja($lojaId);
            $perfilAdminId = $idsPerfis['admin'];

            // 2. Categorias iniciais do novo tenant
            $categoriasIniciais = ['RPG', 'Ação', 'Aventura', 'Esportes', 'Estratégia', 'Mundo Aberto'];
            $stmtCat = $this->conn->prepare("INSERT INTO categorias (loja_id, nome) VALUES (:loja_id, :nome)");
            foreach ($categoriasIniciais as $catNome) {
                $stmtCat->execute([':loja_id' => $lojaId, ':nome' => $catNome]);
            }

            // 3. Cria o usuário ADM da loja já registrando token de sessão única e IP
            $senhaHash = password_hash($senhaAdmin, PASSWORD_DEFAULT);
            $sessaoToken = bin2hex(random_bytes(32));
            $stmtUsr = $this->conn->prepare(
                "INSERT INTO usuarios
                    (loja_id, perfil_id, nome, email, senha, papel, ativo, sessao_token_ativo, ultimo_login_ip, ultimo_login_em)
                 VALUES
                    (:loja_id, :perfil_id, :nome, :email, :senha, 'admin', 1, :token, :ip, NOW())"
            );
            $stmtUsr->execute([
                ':loja_id' => $lojaId,
                ':perfil_id' => $perfilAdminId,
                ':nome' => $nomeAdmin,
                ':email' => $emailAdmin,
                ':senha' => $senhaHash,
                ':token' => $sessaoToken,
                ':ip' => $ipCliente,
            ]);
            $adminId = (int)$this->conn->lastInsertId();

            $this->conn->commit();

            return [
                'sucesso' => true,
                'loja_id' => $lojaId,
                'loja_nome' => $nomeLoja,
                'loja_slug' => $slug,
                'loja_plano' => $plano,
                'perfil_id' => $perfilAdminId,
                'perfil_nome' => 'ADM da Loja',
                'permissoes' => PerfilAcesso::getPermissoesPadraoPorTipo('admin'),
                'sessao_token' => $sessaoToken,
                'usuario_id' => $adminId,
                'usuario_nome' => $nomeAdmin,
                'usuario_email' => $emailAdmin,
                'mensagem' => "Loja '{$nomeLoja}' criada com sucesso!",
            ];
        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            error_log("Erro ao criar loja SaaS: " . $e->getMessage());
            return ['sucesso' => false, 'mensagem' => 'Não foi possível criar a loja. Verifique se o slug já está em uso.'];
        }
    }

    public function alterarPlano(int $loja_id, string $novo_plano): array {
        $novo_plano = strtolower(trim($novo_plano));
        if (!in_array($novo_plano, ['free', 'pro', 'enterprise'], true)) {
            return ['sucesso' => false, 'mensagem' => 'Plano SaaS inválido.'];
        }

        $perfilModel = new PerfilAcesso($this->conn);
        $usados = $perfilModel->contarUsuariosPorTipoBase($loja_id);
        $limitesAlvo = PerfilAcesso::obterLimitesPlano($novo_plano);

        foreach ($limitesAlvo as $tipo => $limite) {
            if ($limite !== null && ($usados[$tipo] ?? 0) > $limite) {
                $rotulo = PerfilAcesso::TIPOS_BASE[$tipo] ?? $tipo;
                return [
                    'sucesso' => false,
                    'mensagem' => "Não é possível mudar para o plano " . strtoupper($novo_plano)
                        . ": a loja possui {$usados[$tipo]} usuário(s) do tipo '{$rotulo}', mas o plano permite no máximo {$limite}.",
                ];
            }
        }

        $stmt = $this->conn->prepare("UPDATE {$this->tabela} SET plano = :plano WHERE id = :id");
        $stmt->execute([':plano' => $novo_plano, ':id' => $loja_id]);

        return ['sucesso' => true, 'mensagem' => 'Plano da loja atualizado para ' . strtoupper($novo_plano) . '.'];
    }

    public function obterMetricasPainel(int $loja_id): array {
        $stmtJogos = $this->conn->prepare(
            "SELECT
                COUNT(*) AS total_jogos,
                COALESCE(SUM(CASE WHEN estoque = 0 THEN 1 ELSE 0 END), 0) AS jogos_sem_estoque
             FROM jogos WHERE loja_id = :loja_id"
        );
        $stmtJogos->execute([':loja_id' => $loja_id]);
        $dadosJogos = $stmtJogos->fetch(PDO::FETCH_ASSOC) ?: ['total_jogos' => 0, 'jogos_sem_estoque' => 0];

        $stmtPedidos = $this->conn->prepare(
            "SELECT
                COUNT(*) AS total_pedidos,
                COALESCE(SUM(CASE WHEN status = 'pago' THEN total ELSE 0 END), 0) AS receita_total
             FROM pedidos WHERE loja_id = :loja_id"
        );
        $stmtPedidos->execute([':loja_id' => $loja_id]);
        $dadosPedidos = $stmtPedidos->fetch(PDO::FETCH_ASSOC) ?: ['total_pedidos' => 0, 'receita_total' => 0];

        $stmtClientes = $this->conn->prepare(
            "SELECT COUNT(*) AS total_usuarios FROM usuarios WHERE loja_id = :loja_id"
        );
        $stmtClientes->execute([':loja_id' => $loja_id]);
        $dadosClientes = $stmtClientes->fetch(PDO::FETCH_ASSOC) ?: ['total_usuarios' => 0];

        return [
            'total_jogos' => (int)$dadosJogos['total_jogos'],
            'jogos_sem_estoque' => (int)$dadosJogos['jogos_sem_estoque'],
            'total_pedidos' => (int)$dadosPedidos['total_pedidos'],
            'receita_total' => (float)$dadosPedidos['receita_total'],
            'total_usuarios' => (int)$dadosClientes['total_usuarios'],
        ];
    }
}
