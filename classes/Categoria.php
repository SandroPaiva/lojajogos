<?php

class Categoria {
    private PDO $conn;
    private string $tabela = 'categorias';

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function listarPorLoja(int $loja_id): array {
        $query = "SELECT
                    c.id,
                    c.nome,
                    c.criado_em,
                    COUNT(j.id) AS total_jogos
                  FROM {$this->tabela} c
                  LEFT JOIN jogos j ON j.categoria_id = c.id AND j.loja_id = c.loja_id
                  WHERE c.loja_id = :loja_id
                  GROUP BY c.id
                  ORDER BY c.nome ASC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':loja_id', $loja_id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function criar(int $loja_id, string $nome): array {
        $nome = trim(strip_tags($nome));
        if ($nome === '') {
            return ['sucesso' => false, 'mensagem' => 'O nome da categoria não pode ser vazio.'];
        }

        try {
            $stmt = $this->conn->prepare(
                "INSERT INTO {$this->tabela} (loja_id, nome) VALUES (:loja_id, :nome)"
            );
            $stmt->execute([
                ':loja_id' => $loja_id,
                ':nome' => $nome,
            ]);
            return ['sucesso' => true, 'mensagem' => "Categoria '{$nome}' criada com sucesso."];
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                return ['sucesso' => false, 'mensagem' => "A categoria '{$nome}' já existe nesta loja."];
            }
            error_log("Erro ao criar categoria: " . $e->getMessage());
            return ['sucesso' => false, 'mensagem' => 'Erro ao cadastrar categoria.'];
        }
    }

    public function excluir(int $loja_id, int $categoria_id): array {
        try {
            $stmt = $this->conn->prepare(
                "DELETE FROM {$this->tabela} WHERE id = :id AND loja_id = :loja_id"
            );
            $stmt->execute([
                ':id' => $categoria_id,
                ':loja_id' => $loja_id,
            ]);
            if ($stmt->rowCount() === 0) {
                return ['sucesso' => false, 'mensagem' => 'Categoria não encontrada nesta loja.'];
            }
            return ['sucesso' => true, 'mensagem' => 'Categoria excluída com sucesso.'];
        } catch (PDOException $e) {
            return ['sucesso' => false, 'mensagem' => 'Não é possível excluir uma categoria que possui jogos vinculados.'];
        }
    }
}
