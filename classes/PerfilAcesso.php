<?php

class PerfilAcesso {
    private PDO $conn;

    public const TIPOS_BASE = [
        'admin' => 'ADM da Loja',
        'gerente' => 'Gerente da Loja',
        'vendedor' => 'Vendedor da Loja',
        'cliente' => 'Cliente da Loja',
    ];

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    // Catálogo completo de itens/funcionalidades ativáveis por perfil
    public static function getCatalogoPermissoes(): array {
        return [
            'Loja & Compras (Cliente)' => [
                'catalogo.ver' => 'Visualizar catálogo, galeria de telas e gameplay dos jogos',
                'carrinho.comprar' => 'Usar carrinho de compras e finalizar pedidos próprios',
                'pedidos.meus' => 'Consultar histórico dos próprios pedidos',
            ],
            'Catálogo & Estoque' => [
                'painel.acessar' => 'Acessar o Painel de Gestão da Loja (Dashboard)',
                'jogos.cadastrar' => 'Cadastrar e editar jogos, imagem principal, 4 telas e link YouTube',
                'estoque.ajustar' => 'Ajustar rapidamente estoque e preço dos jogos',
                'jogos.excluir' => 'Excluir jogos do catálogo da loja',
                'cadastros.gerenciar' => 'Gerenciar categorias da loja, fabricantes e plataformas',
            ],
            'Vendas & Pedidos da Loja' => [
                'pedidos_loja.ver' => 'Visualizar todos os pedidos e receita da loja',
                'pedidos_loja.gerenciar' => 'Atualizar status de pedidos dos clientes (pago, pendente, cancelado)',
            ],
            'Equipe & Perfis de Acesso' => [
                'usuarios.gerenciar' => 'Cadastrar, editar e remover usuários da loja (respeitando limite do plano)',
                'perfis.gerenciar' => 'Criar, clonar, configurar acessos e excluir perfis da loja',
            ],
        ];
    }

    public static function listarTodasChavesPermissao(): array {
        $chaves = [];
        foreach (self::getCatalogoPermissoes() as $grupo) {
            foreach (array_keys($grupo) as $chave) {
                $chaves[] = $chave;
            }
        }
        return $chaves;
    }

    public static function getPermissoesPadraoPorTipo(string $tipo_base): array {
        return match ($tipo_base) {
            'admin' => self::listarTodasChavesPermissao(),
            'gerente' => [
                'catalogo.ver', 'carrinho.comprar', 'pedidos.meus',
                'painel.acessar', 'jogos.cadastrar', 'estoque.ajustar', 'jogos.excluir',
                'cadastros.gerenciar', 'pedidos_loja.ver', 'pedidos_loja.gerenciar', 'usuarios.gerenciar',
            ],
            'vendedor' => [
                'catalogo.ver', 'carrinho.comprar', 'pedidos.meus',
                'painel.acessar', 'jogos.cadastrar', 'estoque.ajustar',
                'pedidos_loja.ver', 'pedidos_loja.gerenciar',
            ],
            default => [
                'catalogo.ver', 'carrinho.comprar', 'pedidos.meus',
            ],
        };
    }

    /**
     * Regras de limite de cadastro por plano SaaS:
     * - FREE: 1 usuário para cada perfil de equipe (1 ADM, 1 Gerente, 1 Vendedor) e Clientes ilimitados (null)
     * - PRO: 1 ADM, 1 Gerente, 4 Vendedores e Clientes ilimitados (null)
     * - ENTERPRISE: 1 ADM, Gerentes ilimitados (null), Vendedores ilimitados (null) e Clientes ilimitados (null)
     */
    public static function obterLimitesPlano(string $plano): array {
        return match (strtolower($plano)) {
            'pro' => [
                'admin' => 1,
                'gerente' => 1,
                'vendedor' => 4,
                'cliente' => null,
            ],
            'enterprise' => [
                'admin' => 1,
                'gerente' => null,
                'vendedor' => null,
                'cliente' => null,
            ],
            default => [ // free
                'admin' => 1,
                'gerente' => 1,
                'vendedor' => 1,
                'cliente' => null,
            ],
        };
    }

    public function contarUsuariosPorTipoBase(int $loja_id, ?int $ignorar_usuario_id = null): array {
        $sql = "SELECT p.tipo_base, COUNT(u.id) AS total
                FROM usuarios u
                INNER JOIN perfis_acesso p ON u.perfil_id = p.id
                WHERE u.loja_id = :loja_id";
        $params = [':loja_id' => $loja_id];

        if ($ignorar_usuario_id !== null && $ignorar_usuario_id > 0) {
            $sql .= " AND u.id <> :ignorar_id";
            $params[':ignorar_id'] = $ignorar_usuario_id;
        }
        $sql .= " GROUP BY p.tipo_base";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);

        $contagem = ['admin' => 0, 'gerente' => 0, 'vendedor' => 0, 'cliente' => 0];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $tipo = $row['tipo_base'];
            if (isset($contagem[$tipo])) {
                $contagem[$tipo] = (int)$row['total'];
            }
        }
        return $contagem;
    }

    public function obterResumoCotasLoja(int $loja_id, string $plano): array {
        $limites = self::obterLimitesPlano($plano);
        $usados = $this->contarUsuariosPorTipoBase($loja_id);
        $resumo = [];

        foreach (self::TIPOS_BASE as $tipo => $rotulo) {
            $limite = $limites[$tipo];
            $qtdUsada = $usados[$tipo] ?? 0;
            $resumo[$tipo] = [
                'tipo' => $tipo,
                'rotulo' => $rotulo,
                'usados' => $qtdUsada,
                'limite' => $limite, // null = ilimitado
                'disponivel' => $limite === null ? true : ($qtdUsada < $limite),
            ];
        }
        return $resumo;
    }

    public function verificarDisponibilidadeCota(
        int $loja_id,
        string $plano,
        string $tipo_base,
        ?int $ignorar_usuario_id = null,
        int $quantidade_necessaria = 1
    ): array {
        $limites = self::obterLimitesPlano($plano);
        if (!array_key_exists($tipo_base, $limites)) {
            return ['permitido' => false, 'mensagem' => 'Categoria base de perfil inválida.'];
        }
        $limite = $limites[$tipo_base];

        if ($limite === null) {
            return ['permitido' => true, 'mensagem' => ''];
        }

        $usados = $this->contarUsuariosPorTipoBase($loja_id, $ignorar_usuario_id);
        $atual = $usados[$tipo_base] ?? 0;

        if (($atual + $quantidade_necessaria) > $limite) {
            $nomeTipo = self::TIPOS_BASE[$tipo_base] ?? strtoupper($tipo_base);
            $nomePlano = strtoupper($plano);
            return [
                'permitido' => false,
                'mensagem' => "Limite do plano {$nomePlano} atingido para '{$nomeTipo}': máximo de {$limite} usuário(s) permitido(s) (atual: {$atual}).",
            ];
        }

        return ['permitido' => true, 'mensagem' => ''];
    }

    public function criarPerfisPadraoParaLoja(int $loja_id): array {
        $perfisPadrao = [
            [
                'nome' => 'ADM da Loja',
                'descricao' => 'Acesso total à administração, equipe, perfis e catálogo da loja.',
                'tipo_base' => 'admin',
                'sistema' => 1,
                'padrao_cliente' => 0,
            ],
            [
                'nome' => 'Gerente da Loja',
                'descricao' => 'Gerencia catálogo, estoque, pedidos e cadastro de usuários da loja.',
                'tipo_base' => 'gerente',
                'sistema' => 1,
                'padrao_cliente' => 0,
            ],
            [
                'nome' => 'Vendedor da Loja',
                'descricao' => 'Atua no atendimento, consulta/gestão de pedidos e ajuste de estoque.',
                'tipo_base' => 'vendedor',
                'sistema' => 1,
                'padrao_cliente' => 0,
            ],
            [
                'nome' => 'Cliente da Loja',
                'descricao' => 'Navega pelo catálogo, assiste gameplays, gerencia carrinho e realiza compras.',
                'tipo_base' => 'cliente',
                'sistema' => 1,
                'padrao_cliente' => 1,
            ],
        ];

        $stmtPerfil = $this->conn->prepare(
            "INSERT INTO perfis_acesso (loja_id, nome, descricao, tipo_base, sistema, padrao_cliente)
             VALUES (:loja_id, :nome, :descricao, :tipo_base, :sistema, :padrao_cliente)"
        );
        $stmtPerm = $this->conn->prepare(
            "INSERT INTO perfil_permissoes (perfil_id, permissao) VALUES (:perfil_id, :permissao)"
        );

        $idsPorTipo = [];
        foreach ($perfisPadrao as $p) {
            $stmtPerfil->execute([
                ':loja_id' => $loja_id,
                ':nome' => $p['nome'],
                ':descricao' => $p['descricao'],
                ':tipo_base' => $p['tipo_base'],
                ':sistema' => $p['sistema'],
                ':padrao_cliente' => $p['padrao_cliente'],
            ]);
            $perfilId = (int)$this->conn->lastInsertId();
            $idsPorTipo[$p['tipo_base']] = $perfilId;

            foreach (self::getPermissoesPadraoPorTipo($p['tipo_base']) as $chave) {
                $stmtPerm->execute([
                    ':perfil_id' => $perfilId,
                    ':permissao' => $chave,
                ]);
            }
        }

        return $idsPorTipo;
    }

    public function listarPorLoja(int $loja_id): array {
        $sql = "SELECT
                    p.id,
                    p.loja_id,
                    p.nome,
                    p.descricao,
                    p.tipo_base,
                    p.sistema,
                    p.padrao_cliente,
                    p.criado_em,
                    COUNT(u.id) AS total_usuarios
                FROM perfis_acesso p
                LEFT JOIN usuarios u ON u.perfil_id = p.id AND u.loja_id = p.loja_id
                WHERE p.loja_id = :loja_id
                GROUP BY p.id
                ORDER BY FIELD(p.tipo_base, 'admin', 'gerente', 'vendedor', 'cliente'), p.sistema DESC, p.nome ASC";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':loja_id' => $loja_id]);
        $perfis = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if (empty($perfis)) {
            return [];
        }

        $ids = array_map(fn(array $p) => (int)$p['id'], $perfis);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmtPerms = $this->conn->prepare(
            "SELECT perfil_id, permissao FROM perfil_permissoes WHERE perfil_id IN ({$placeholders})"
        );
        $stmtPerms->execute($ids);

        $mapa = [];
        foreach ($stmtPerms->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $mapa[(int)$row['perfil_id']][] = $row['permissao'];
        }

        foreach ($perfis as &$perfil) {
            $perfil['permissoes'] = $mapa[(int)$perfil['id']] ?? [];
        }
        unset($perfil);

        return $perfis;
    }

    public function buscarPorId(int $loja_id, int $perfil_id): ?array {
        $stmt = $this->conn->prepare(
            "SELECT * FROM perfis_acesso WHERE id = :id AND loja_id = :loja_id LIMIT 1"
        );
        $stmt->execute([
            ':id' => $perfil_id,
            ':loja_id' => $loja_id,
        ]);
        $perfil = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$perfil) {
            return null;
        }

        $perfil['permissoes'] = $this->obterPermissoesDoPerfil($perfil_id);
        return $perfil;
    }

    public function buscarPerfilPadraoCliente(int $loja_id): ?array {
        $stmt = $this->conn->prepare(
            "SELECT * FROM perfis_acesso
             WHERE loja_id = :loja_id AND tipo_base = 'cliente'
             ORDER BY padrao_cliente DESC, sistema DESC, id ASC
             LIMIT 1"
        );
        $stmt->execute([':loja_id' => $loja_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function obterPermissoesDoPerfil(int $perfil_id): array {
        $stmt = $this->conn->prepare(
            "SELECT permissao FROM perfil_permissoes WHERE perfil_id = :perfil_id"
        );
        $stmt->execute([':perfil_id' => $perfil_id]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    }

    public function criar(
        int $loja_id,
        string $nome,
        string $tipo_base,
        string $descricao,
        array $permissoes
    ): array {
        $nome = trim(strip_tags($nome));
        $descricao = trim(strip_tags($descricao));

        if ($nome === '') {
            return ['sucesso' => false, 'mensagem' => 'Informe um nome para o perfil de acesso.'];
        }
        if (!array_key_exists($tipo_base, self::TIPOS_BASE)) {
            return ['sucesso' => false, 'mensagem' => 'Selecione um tipo base válido (ADM, Gerente, Vendedor ou Cliente).'];
        }

        $chavesValidas = self::listarTodasChavesPermissao();
        $permissoesLimpas = array_values(array_intersect($chavesValidas, array_map('strval', $permissoes)));

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare(
                "INSERT INTO perfis_acesso (loja_id, nome, descricao, tipo_base, sistema, padrao_cliente)
                 VALUES (:loja_id, :nome, :descricao, :tipo_base, 0, 0)"
            );
            $stmt->execute([
                ':loja_id' => $loja_id,
                ':nome' => $nome,
                ':descricao' => $descricao !== '' ? $descricao : null,
                ':tipo_base' => $tipo_base,
            ]);
            $perfilId = (int)$this->conn->lastInsertId();

            $this->salvarPermissoesInterno($perfilId, $permissoesLimpas);

            $this->conn->commit();
            return [
                'sucesso' => true,
                'perfil_id' => $perfilId,
                'mensagem' => "Perfil '{$nome}' criado com sucesso.",
            ];
        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                return ['sucesso' => false, 'mensagem' => "Já existe um perfil chamado '{$nome}' nesta loja."];
            }
            error_log("Erro ao criar perfil: " . $e->getMessage());
            return ['sucesso' => false, 'mensagem' => 'Erro interno ao criar o perfil de acesso.'];
        }
    }

    public function atualizar(
        int $loja_id,
        string $plano_loja,
        int $perfil_id,
        string $nome,
        string $tipo_base,
        string $descricao,
        array $permissoes
    ): array {
        $atual = $this->buscarPorId($loja_id, $perfil_id);
        if (!$atual) {
            return ['sucesso' => false, 'mensagem' => 'Perfil não encontrado nesta loja.'];
        }

        $nome = trim(strip_tags($nome));
        $descricao = trim(strip_tags($descricao));

        if ($nome === '') {
            return ['sucesso' => false, 'mensagem' => 'O nome do perfil não pode ficar vazio.'];
        }
        if (!array_key_exists($tipo_base, self::TIPOS_BASE)) {
            return ['sucesso' => false, 'mensagem' => 'Tipo base inválido.'];
        }

        // Perfis nativos do sistema mantêm seu tipo_base original para garantir integridade da estrutura
        if ((int)$atual['sistema'] === 1) {
            $tipo_base = $atual['tipo_base'];
        } elseif ($tipo_base !== $atual['tipo_base']) {
            // Se mudou o tipo_base de um perfil customizado que já tem usuários, valida a cota do plano!
            $stmtQtd = $this->conn->prepare("SELECT COUNT(*) FROM usuarios WHERE loja_id = :loja_id AND perfil_id = :perfil_id");
            $stmtQtd->execute([':loja_id' => $loja_id, ':perfil_id' => $perfil_id]);
            $qtdUsuariosNoPerfil = (int)$stmtQtd->fetchColumn();

            if ($qtdUsuariosNoPerfil > 0) {
                $check = $this->verificarDisponibilidadeCota($loja_id, $plano_loja, $tipo_base, null, $qtdUsuariosNoPerfil);
                if (!$check['permitido']) {
                    return ['sucesso' => false, 'mensagem' => $check['mensagem']];
                }
            }
        }

        $chavesValidas = self::listarTodasChavesPermissao();
        $permissoesLimpas = array_values(array_intersect($chavesValidas, array_map('strval', $permissoes)));

        // Protege o perfil ADM principal contra auto-bloqueio acidental do painel/perfis
        if ((int)$atual['sistema'] === 1 && $atual['tipo_base'] === 'admin') {
            foreach (['painel.acessar', 'perfis.gerenciar', 'usuarios.gerenciar'] as $obrigatoria) {
                if (!in_array($obrigatoria, $permissoesLimpas, true)) {
                    $permissoesLimpas[] = $obrigatoria;
                }
            }
        }

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare(
                "UPDATE perfis_acesso
                 SET nome = :nome, descricao = :descricao, tipo_base = :tipo_base
                 WHERE id = :id AND loja_id = :loja_id"
            );
            $stmt->execute([
                ':nome' => $nome,
                ':descricao' => $descricao !== '' ? $descricao : null,
                ':tipo_base' => $tipo_base,
                ':id' => $perfil_id,
                ':loja_id' => $loja_id,
            ]);

            if ($tipo_base !== $atual['tipo_base']) {
                $stmtSync = $this->conn->prepare(
                    "UPDATE usuarios SET papel = :papel WHERE loja_id = :loja_id AND perfil_id = :perfil_id"
                );
                $stmtSync->execute([
                    ':papel' => $tipo_base,
                    ':loja_id' => $loja_id,
                    ':perfil_id' => $perfil_id,
                ]);
            }

            $this->salvarPermissoesInterno($perfil_id, $permissoesLimpas);

            $this->conn->commit();
            return ['sucesso' => true, 'mensagem' => "Perfil '{$nome}' atualizado com sucesso."];
        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                return ['sucesso' => false, 'mensagem' => "Já existe outro perfil com o nome '{$nome}' nesta loja."];
            }
            error_log("Erro ao atualizar perfil: " . $e->getMessage());
            return ['sucesso' => false, 'mensagem' => 'Erro interno ao atualizar o perfil.'];
        }
    }

    // Clona um perfil existente (copiando tipo_base, descrição e todas as permissões ativas)
    public function clonar(int $loja_id, int $perfil_origem_id, ?string $novo_nome = null): array {
        $origem = $this->buscarPorId($loja_id, $perfil_origem_id);
        if (!$origem) {
            return ['sucesso' => false, 'mensagem' => 'Perfil de origem não encontrado nesta loja.'];
        }

        $nomeFinal = trim(strip_tags((string)($novo_nome ?? '')));
        if ($nomeFinal === '') {
            $base = 'Cópia de ' . $origem['nome'];
            $cortar = static fn(string $s, int $tam): string => function_exists('mb_substr')
                ? mb_substr($s, 0, $tam, 'UTF-8')
                : substr($s, 0, $tam);
            $nomeFinal = $cortar($base, 75);
            $sufixo = 2;
            while ($this->nomeExiste($loja_id, $nomeFinal)) {
                $nomeFinal = $cortar($base, 70) . " ({$sufixo})";
                $sufixo++;
            }
        }

        return $this->criar(
            $loja_id,
            $nomeFinal,
            $origem['tipo_base'],
            (string)($origem['descricao'] ?? ''),
            $origem['permissoes']
        );
    }

    public function excluir(int $loja_id, int $perfil_id): array {
        $perfil = $this->buscarPorId($loja_id, $perfil_id);
        if (!$perfil) {
            return ['sucesso' => false, 'mensagem' => 'Perfil não encontrado nesta loja.'];
        }
        if ((int)$perfil['sistema'] === 1) {
            return ['sucesso' => false, 'mensagem' => 'Os 4 perfis base do sistema não podem ser excluídos (mas você pode editar suas permissões ou cloná-los).'];
        }

        try {
            $stmt = $this->conn->prepare("DELETE FROM perfis_acesso WHERE id = :id AND loja_id = :loja_id AND sistema = 0");
            $stmt->execute([':id' => $perfil_id, ':loja_id' => $loja_id]);
            return ['sucesso' => true, 'mensagem' => "Perfil '{$perfil['nome']}' excluído com sucesso."];
        } catch (PDOException $e) {
            return ['sucesso' => false, 'mensagem' => 'Não é possível excluir um perfil que possui usuários vinculados. Reatribua os usuários antes.'];
        }
    }

    private function nomeExiste(int $loja_id, string $nome): bool {
        $stmt = $this->conn->prepare("SELECT 1 FROM perfis_acesso WHERE loja_id = :loja_id AND nome = :nome LIMIT 1");
        $stmt->execute([':loja_id' => $loja_id, ':nome' => $nome]);
        return (bool)$stmt->fetchColumn();
    }

    private function salvarPermissoesInterno(int $perfil_id, array $permissoes): void {
        $stmtDel = $this->conn->prepare("DELETE FROM perfil_permissoes WHERE perfil_id = :perfil_id");
        $stmtDel->execute([':perfil_id' => $perfil_id]);

        if (empty($permissoes)) {
            return;
        }

        $stmtIns = $this->conn->prepare(
            "INSERT INTO perfil_permissoes (perfil_id, permissao) VALUES (:perfil_id, :permissao)"
        );
        foreach (array_unique($permissoes) as $chave) {
            $stmtIns->execute([
                ':perfil_id' => $perfil_id,
                ':permissao' => $chave,
            ]);
        }
    }
}
