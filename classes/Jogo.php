<?php

class Jogo {
    private PDO $conn;
    private string $tabela = 'jogos';

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function listarPorLoja(int $loja_id, ?int $categoria_id = null, ?string $busca = null): array {
        $condicoes = ['j.loja_id = :loja_id'];
        $params = [':loja_id' => $loja_id];

        if ($categoria_id !== null && $categoria_id > 0) {
            $condicoes[] = 'j.categoria_id = :categoria_id';
            $params[':categoria_id'] = $categoria_id;
        }

        if ($busca !== null && trim($busca) !== '') {
            $condicoes[] = 'j.titulo LIKE :busca';
            $params[':busca'] = '%' . trim($busca) . '%';
        }

        $whereSql = implode(' AND ', $condicoes);

        $query = "SELECT
                    j.id,
                    j.loja_id,
                    j.titulo,
                    j.descricao,
                    j.preco,
                    j.estoque,
                    j.imagem_url,
                    j.categoria_id,
                    j.fabricante_id,
                    c.nome AS categoria,
                    f.nome AS fabricante,
                    GROUP_CONCAT(pl.nome ORDER BY pl.nome SEPARATOR ', ') AS plataformas
                  FROM {$this->tabela} j
                  INNER JOIN categorias c ON j.categoria_id = c.id AND c.loja_id = j.loja_id
                  INNER JOIN fabricantes f ON j.fabricante_id = f.id
                  LEFT JOIN jogos_plataforma jp ON j.id = jp.jogo_id
                  LEFT JOIN plataformas pl ON jp.plataforma_id = pl.id
                  WHERE {$whereSql}
                  GROUP BY j.id, c.nome, f.nome
                  ORDER BY j.titulo ASC";

        $stmt = $this->conn->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function buscarPorId(int $loja_id, int $jogo_id): ?array {
        $stmt = $this->conn->prepare(
            "SELECT * FROM {$this->tabela} WHERE id = :id AND loja_id = :loja_id LIMIT 1"
        );
        $stmt->execute([
            ':id' => $jogo_id,
            ':loja_id' => $loja_id,
        ]);
        $jogo = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$jogo) {
            return null;
        }

        $stmtPlat = $this->conn->prepare(
            "SELECT plataforma_id FROM jogos_plataforma WHERE jogo_id = :jogo_id"
        );
        $stmtPlat->execute([':jogo_id' => $jogo_id]);
        $jogo['plataformas_ids'] = array_map('intval', $stmtPlat->fetchAll(PDO::FETCH_COLUMN) ?: []);

        return $jogo;
    }

    private function categoriaPertenceALoja(int $loja_id, int $categoria_id): bool {
        $stmt = $this->conn->prepare(
            "SELECT id FROM categorias WHERE id = :id AND loja_id = :loja_id LIMIT 1"
        );
        $stmt->execute([
            ':id' => $categoria_id,
            ':loja_id' => $loja_id,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    public function criar(int $loja_id, array $dados, array $plataformas_ids = []): array {
        $validacao = $this->validarDados($loja_id, $dados);
        if (!$validacao['valido']) {
            return ['sucesso' => false, 'mensagem' => $validacao['mensagem']];
        }
        $limpos = $validacao['dados'];

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare(
                "INSERT INTO {$this->tabela}
                    (loja_id, titulo, descricao, preco, estoque, imagem_url, categoria_id, fabricante_id)
                 VALUES
                    (:loja_id, :titulo, :descricao, :preco, :estoque, :imagem_url, :categoria_id, :fabricante_id)"
            );
            $stmt->execute([
                ':loja_id' => $loja_id,
                ':titulo' => $limpos['titulo'],
                ':descricao' => $limpos['descricao'],
                ':preco' => $limpos['preco'],
                ':estoque' => $limpos['estoque'],
                ':imagem_url' => $limpos['imagem_url'],
                ':categoria_id' => $limpos['categoria_id'],
                ':fabricante_id' => $limpos['fabricante_id'],
            ]);

            $jogoId = (int)$this->conn->lastInsertId();
            $this->sincronizarPlataformas($jogoId, $plataformas_ids);

            $this->conn->commit();
            return ['sucesso' => true, 'mensagem' => "Jogo '{$limpos['titulo']}' cadastrado com sucesso."];
        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                return ['sucesso' => false, 'mensagem' => "Já existe um jogo com o título '{$limpos['titulo']}' nesta loja."];
            }
            error_log("Erro ao criar jogo: " . $e->getMessage());
            return ['sucesso' => false, 'mensagem' => 'Erro interno ao cadastrar o jogo.'];
        }
    }

    public function atualizar(int $loja_id, int $jogo_id, array $dados, array $plataformas_ids = []): array {
        if ($this->buscarPorId($loja_id, $jogo_id) === null) {
            return ['sucesso' => false, 'mensagem' => 'Jogo não encontrado nesta loja.'];
        }

        $validacao = $this->validarDados($loja_id, $dados);
        if (!$validacao['valido']) {
            return ['sucesso' => false, 'mensagem' => $validacao['mensagem']];
        }
        $limpos = $validacao['dados'];

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare(
                "UPDATE {$this->tabela}
                 SET titulo = :titulo,
                     descricao = :descricao,
                     preco = :preco,
                     estoque = :estoque,
                     imagem_url = :imagem_url,
                     categoria_id = :categoria_id,
                     fabricante_id = :fabricante_id
                 WHERE id = :id AND loja_id = :loja_id"
            );
            $stmt->execute([
                ':titulo' => $limpos['titulo'],
                ':descricao' => $limpos['descricao'],
                ':preco' => $limpos['preco'],
                ':estoque' => $limpos['estoque'],
                ':imagem_url' => $limpos['imagem_url'],
                ':categoria_id' => $limpos['categoria_id'],
                ':fabricante_id' => $limpos['fabricante_id'],
                ':id' => $jogo_id,
                ':loja_id' => $loja_id,
            ]);

            $this->sincronizarPlataformas($jogo_id, $plataformas_ids);

            $this->conn->commit();
            return ['sucesso' => true, 'mensagem' => "Jogo '{$limpos['titulo']}' atualizado com sucesso."];
        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                return ['sucesso' => false, 'mensagem' => "Já existe outro jogo com o título '{$limpos['titulo']}' nesta loja."];
            }
            error_log("Erro ao atualizar jogo: " . $e->getMessage());
            return ['sucesso' => false, 'mensagem' => 'Erro interno ao atualizar o jogo.'];
        }
    }

    public function excluir(int $loja_id, int $jogo_id): array {
        try {
            $stmt = $this->conn->prepare(
                "DELETE FROM {$this->tabela} WHERE id = :id AND loja_id = :loja_id"
            );
            $stmt->execute([
                ':id' => $jogo_id,
                ':loja_id' => $loja_id,
            ]);
            if ($stmt->rowCount() === 0) {
                return ['sucesso' => false, 'mensagem' => 'Jogo não encontrado nesta loja.'];
            }
            return ['sucesso' => true, 'mensagem' => 'Jogo excluído com sucesso.'];
        } catch (PDOException $e) {
            return ['sucesso' => false, 'mensagem' => 'Não é possível excluir um jogo que já possui histórico em pedidos realizados.'];
        }
    }

    private function validarDados(int $loja_id, array $dados): array {
        $titulo = trim(strip_tags((string)($dados['titulo'] ?? '')));
        $descricao = trim(strip_tags((string)($dados['descricao'] ?? '')));
        $imagemUrl = trim(strip_tags((string)($dados['imagem_url'] ?? '')));
        $precoStr = str_replace(',', '.', trim((string)($dados['preco'] ?? '')));
        $estoque = filter_var($dados['estoque'] ?? 0, FILTER_VALIDATE_INT);
        $categoriaId = (int)($dados['categoria_id'] ?? 0);
        $fabricanteId = (int)($dados['fabricante_id'] ?? 0);

        if ($titulo === '') {
            return ['valido' => false, 'mensagem' => 'O título do jogo é obrigatório.'];
        }
        if (!is_numeric($precoStr) || (float)$precoStr < 0) {
            return ['valido' => false, 'mensagem' => 'Informe um preço válido (maior ou igual a zero).'];
        }
        if ($estoque === false || $estoque < 0) {
            return ['valido' => false, 'mensagem' => 'Informe uma quantidade de estoque válida (inteiro >= 0).'];
        }
        if ($categoriaId <= 0 || !$this->categoriaPertenceALoja($loja_id, $categoriaId)) {
            return ['valido' => false, 'mensagem' => 'Selecione uma categoria válida pertencente a esta loja.'];
        }
        if ($fabricanteId <= 0) {
            return ['valido' => false, 'mensagem' => 'Selecione um fabricante válido.'];
        }
        if ($imagemUrl !== '' && !filter_var($imagemUrl, FILTER_VALIDATE_URL)) {
            return ['valido' => false, 'mensagem' => 'A URL da imagem informada não é válida.'];
        }

        return [
            'valido' => true,
            'dados' => [
                'titulo' => $titulo,
                'descricao' => $descricao !== '' ? $descricao : null,
                'preco' => round((float)$precoStr, 2),
                'estoque' => $estoque,
                'imagem_url' => $imagemUrl !== '' ? $imagemUrl : null,
                'categoria_id' => $categoriaId,
                'fabricante_id' => $fabricanteId,
            ],
        ];
    }

    private function sincronizarPlataformas(int $jogo_id, array $plataformas_ids): void {
        $stmtDel = $this->conn->prepare("DELETE FROM jogos_plataforma WHERE jogo_id = :jogo_id");
        $stmtDel->execute([':jogo_id' => $jogo_id]);

        $idsUnicos = array_unique(array_filter(array_map('intval', $plataformas_ids), fn(int $id) => $id > 0));
        if (empty($idsUnicos)) {
            return;
        }

        $stmtIns = $this->conn->prepare(
            "INSERT INTO jogos_plataforma (jogo_id, plataforma_id) VALUES (:jogo_id, :plataforma_id)"
        );
        foreach ($idsUnicos as $platId) {
            $stmtIns->execute([
                ':jogo_id' => $jogo_id,
                ':plataforma_id' => $platId,
            ]);
        }
    }
}
