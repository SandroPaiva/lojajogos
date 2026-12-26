<?php

class Carrinho {
    private PDO $conn;
    private string $tabela = 'carrinho';

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function adicionarItem(int $loja_id, int $usuario_id, int $jogo_id, int $quantidade = 1): array {
        if ($quantidade <= 0) {
            return ['sucesso' => false, 'mensagem' => 'Quantidade inválida.'];
        }

        // Garante que o jogo pertence à mesma loja (proteção contra IDOR entre tenants) e verifica estoque
        $stmtJogo = $this->conn->prepare(
            "SELECT id, titulo, estoque FROM jogos WHERE id = :jogo_id AND loja_id = :loja_id LIMIT 1"
        );
        $stmtJogo->execute([
            ':jogo_id' => $jogo_id,
            ':loja_id' => $loja_id,
        ]);
        $jogo = $stmtJogo->fetch(PDO::FETCH_ASSOC);

        if (!$jogo) {
            return ['sucesso' => false, 'mensagem' => 'Jogo não encontrado nesta loja.'];
        }
        if ((int)$jogo['estoque'] <= 0) {
            return ['sucesso' => false, 'mensagem' => "O jogo '{$jogo['titulo']}' está esgotado no momento."];
        }

        $stmtAtual = $this->conn->prepare(
            "SELECT quantidade FROM {$this->tabela}
             WHERE loja_id = :loja_id AND usuario_id = :usuario_id AND jogo_id = :jogo_id
             LIMIT 1"
        );
        $stmtAtual->execute([
            ':loja_id' => $loja_id,
            ':usuario_id' => $usuario_id,
            ':jogo_id' => $jogo_id,
        ]);
        $qtdNoCarrinho = (int)($stmtAtual->fetchColumn() ?: 0);

        if (($qtdNoCarrinho + $quantidade) > (int)$jogo['estoque']) {
            return [
                'sucesso' => false,
                'mensagem' => "Estoque máximo atingido para '{$jogo['titulo']}' ({$jogo['estoque']} disponível(is)).",
            ];
        }

        $query = "INSERT INTO {$this->tabela} (loja_id, usuario_id, jogo_id, quantidade)
                  VALUES (:loja_id, :usuario_id, :jogo_id, :quantidade)
                  ON DUPLICATE KEY UPDATE quantidade = quantidade + :quantidade_upd";

        $stmt = $this->conn->prepare($query);
        $ok = $stmt->execute([
            ':loja_id' => $loja_id,
            ':usuario_id' => $usuario_id,
            ':jogo_id' => $jogo_id,
            ':quantidade' => $quantidade,
            ':quantidade_upd' => $quantidade,
        ]);

        return $ok
            ? ['sucesso' => true, 'mensagem' => "'{$jogo['titulo']}' foi adicionado ao carrinho!"]
            : ['sucesso' => false, 'mensagem' => 'Não foi possível adicionar o item ao carrinho.'];
    }

    public function listarItens(int $loja_id, int $usuario_id): array {
        $query = "SELECT
                    c.quantidade,
                    j.id AS jogo_id,
                    j.titulo AS nome,
                    j.preco,
                    j.estoque
                  FROM {$this->tabela} c
                  INNER JOIN jogos j ON c.jogo_id = j.id AND j.loja_id = c.loja_id
                  WHERE c.loja_id = :loja_id AND c.usuario_id = :usuario_id
                  ORDER BY c.adicionado_em ASC";

        $stmt = $this->conn->prepare($query);
        $stmt->execute([
            ':loja_id' => $loja_id,
            ':usuario_id' => $usuario_id,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function contarItens(int $loja_id, int $usuario_id): int {
        $stmt = $this->conn->prepare(
            "SELECT COALESCE(SUM(quantidade), 0)
             FROM {$this->tabela}
             WHERE loja_id = :loja_id AND usuario_id = :usuario_id"
        );
        $stmt->execute([
            ':loja_id' => $loja_id,
            ':usuario_id' => $usuario_id,
        ]);
        return (int)$stmt->fetchColumn();
    }

    public function atualizarQuantidade(int $loja_id, int $usuario_id, int $jogo_id, int $nova_quantidade): array {
        if ($nova_quantidade <= 0) {
            $this->removerItem($loja_id, $usuario_id, $jogo_id, true);
            return ['sucesso' => true, 'mensagem' => 'Item removido do carrinho.'];
        }

        $stmtJogo = $this->conn->prepare(
            "SELECT titulo, estoque FROM jogos WHERE id = :jogo_id AND loja_id = :loja_id LIMIT 1"
        );
        $stmtJogo->execute([
            ':jogo_id' => $jogo_id,
            ':loja_id' => $loja_id,
        ]);
        $jogo = $stmtJogo->fetch(PDO::FETCH_ASSOC);

        if (!$jogo) {
            return ['sucesso' => false, 'mensagem' => 'Jogo não encontrado nesta loja.'];
        }
        if ($nova_quantidade > (int)$jogo['estoque']) {
            return [
                'sucesso' => false,
                'mensagem' => "Apenas {$jogo['estoque']} unidade(s) disponível(is) para '{$jogo['titulo']}'.",
            ];
        }

        $stmt = $this->conn->prepare(
            "UPDATE {$this->tabela}
             SET quantidade = :quantidade
             WHERE loja_id = :loja_id AND usuario_id = :usuario_id AND jogo_id = :jogo_id"
        );
        $stmt->execute([
            ':quantidade' => $nova_quantidade,
            ':loja_id' => $loja_id,
            ':usuario_id' => $usuario_id,
            ':jogo_id' => $jogo_id,
        ]);

        return ['sucesso' => true, 'mensagem' => 'Quantidade atualizada.'];
    }

    public function removerItem(int $loja_id, int $usuario_id, int $jogo_id, bool $remover_tudo = false): bool {
        if ($remover_tudo) {
            $stmtDel = $this->conn->prepare(
                "DELETE FROM {$this->tabela}
                 WHERE loja_id = :loja_id AND usuario_id = :usuario_id AND jogo_id = :jogo_id"
            );
            return $stmtDel->execute([
                ':loja_id' => $loja_id,
                ':usuario_id' => $usuario_id,
                ':jogo_id' => $jogo_id,
            ]);
        }

        $stmtBusca = $this->conn->prepare(
            "SELECT quantidade FROM {$this->tabela}
             WHERE loja_id = :loja_id AND usuario_id = :usuario_id AND jogo_id = :jogo_id
             LIMIT 1"
        );
        $stmtBusca->execute([
            ':loja_id' => $loja_id,
            ':usuario_id' => $usuario_id,
            ':jogo_id' => $jogo_id,
        ]);
        $item = $stmtBusca->fetch(PDO::FETCH_ASSOC);

        if (!$item) {
            return false;
        }

        if ((int)$item['quantidade'] > 1) {
            $stmtUpdate = $this->conn->prepare(
                "UPDATE {$this->tabela}
                 SET quantidade = quantidade - 1
                 WHERE loja_id = :loja_id AND usuario_id = :usuario_id AND jogo_id = :jogo_id"
            );
            return $stmtUpdate->execute([
                ':loja_id' => $loja_id,
                ':usuario_id' => $usuario_id,
                ':jogo_id' => $jogo_id,
            ]);
        }

        $stmtDelete = $this->conn->prepare(
            "DELETE FROM {$this->tabela}
             WHERE loja_id = :loja_id AND usuario_id = :usuario_id AND jogo_id = :jogo_id"
        );
        return $stmtDelete->execute([
            ':loja_id' => $loja_id,
            ':usuario_id' => $usuario_id,
            ':jogo_id' => $jogo_id,
        ]);
    }

    public function limparCarrinho(int $loja_id, int $usuario_id): bool {
        $stmt = $this->conn->prepare(
            "DELETE FROM {$this->tabela} WHERE loja_id = :loja_id AND usuario_id = :usuario_id"
        );
        return $stmt->execute([
            ':loja_id' => $loja_id,
            ':usuario_id' => $usuario_id,
        ]);
    }
}
