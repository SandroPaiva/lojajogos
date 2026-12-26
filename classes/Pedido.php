<?php

class Pedido {
    private PDO $conn;

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    // Finaliza a compra completa de todos os itens presentes no carrinho do usuário (com transação e row lock)
    public function finalizarCarrinho(int $loja_id, int $usuario_id): array {
        try {
            $this->conn->beginTransaction();

            // Ordena por jogo_id ASC para adquirir locks sempre na mesma ordem e evitar deadlocks concorrentes
            $stmtCarrinho = $this->conn->prepare(
                "SELECT jogo_id, quantidade
                 FROM carrinho
                 WHERE loja_id = :loja_id AND usuario_id = :usuario_id
                 ORDER BY jogo_id ASC"
            );
            $stmtCarrinho->execute([
                ':loja_id' => $loja_id,
                ':usuario_id' => $usuario_id,
            ]);
            $itensCarrinho = $stmtCarrinho->fetchAll(PDO::FETCH_ASSOC);

            if (empty($itensCarrinho)) {
                throw new RuntimeException('Seu carrinho está vazio.');
            }

            $stmtLockJogo = $this->conn->prepare(
                "SELECT id, titulo, preco, estoque
                 FROM jogos
                 WHERE id = :jogo_id AND loja_id = :loja_id
                 FOR UPDATE"
            );

            $itensValidados = [];
            $totalPedido = 0.0;

            foreach ($itensCarrinho as $item) {
                $jogoId = (int)$item['jogo_id'];
                $qtd = (int)$item['quantidade'];

                if ($qtd <= 0) {
                    throw new RuntimeException('Quantidade inválida detectada no carrinho.');
                }

                $stmtLockJogo->execute([
                    ':jogo_id' => $jogoId,
                    ':loja_id' => $loja_id,
                ]);
                $jogo = $stmtLockJogo->fetch(PDO::FETCH_ASSOC);

                if (!$jogo) {
                    throw new RuntimeException('Um dos jogos do carrinho não está mais disponível nesta loja.');
                }

                if ((int)$jogo['estoque'] < $qtd) {
                    throw new RuntimeException(
                        "Estoque insuficiente para '{$jogo['titulo']}' (disponível: {$jogo['estoque']}, solicitado: {$qtd})."
                    );
                }

                $precoUnitario = (float)$jogo['preco'];
                $totalPedido += $precoUnitario * $qtd;

                $itensValidados[] = [
                    'jogo_id' => $jogoId,
                    'quantidade' => $qtd,
                    'preco_unitario' => $precoUnitario,
                ];
            }

            // 1. Cria o cabeçalho do pedido financeiro vinculado à loja
            $stmtPedido = $this->conn->prepare(
                "INSERT INTO pedidos (loja_id, usuario_id, total, status)
                 VALUES (:loja_id, :usuario_id, :total, 'pago')"
            );
            $stmtPedido->execute([
                ':loja_id' => $loja_id,
                ':usuario_id' => $usuario_id,
                ':total' => round($totalPedido, 2),
            ]);
            $pedidoId = (int)$this->conn->lastInsertId();

            // 2. Deduz o estoque e registra cada item em itens_pedido preservando o preço histórico
            $stmtBaixa = $this->conn->prepare(
                "UPDATE jogos SET estoque = estoque - :qtd WHERE id = :jogo_id AND loja_id = :loja_id"
            );
            $stmtItem = $this->conn->prepare(
                "INSERT INTO itens_pedido (pedido_id, jogo_id, quantidade, preco_unitario)
                 VALUES (:pedido_id, :jogo_id, :quantidade, :preco_unitario)"
            );

            foreach ($itensValidados as $iv) {
                $stmtBaixa->execute([
                    ':qtd' => $iv['quantidade'],
                    ':jogo_id' => $iv['jogo_id'],
                    ':loja_id' => $loja_id,
                ]);
                $stmtItem->execute([
                    ':pedido_id' => $pedidoId,
                    ':jogo_id' => $iv['jogo_id'],
                    ':quantidade' => $iv['quantidade'],
                    ':preco_unitario' => $iv['preco_unitario'],
                ]);
            }

            // 3. Esvazia o carrinho do usuário na loja após confirmar o pedido
            $stmtLimpar = $this->conn->prepare(
                "DELETE FROM carrinho WHERE loja_id = :loja_id AND usuario_id = :usuario_id"
            );
            $stmtLimpar->execute([
                ':loja_id' => $loja_id,
                ':usuario_id' => $usuario_id,
            ]);

            $this->conn->commit();

            return [
                'sucesso' => true,
                'pedido_id' => $pedidoId,
                'mensagem' => "Pedido #{$pedidoId} finalizado com sucesso!",
            ];
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            error_log("Falha no checkout do carrinho: " . $e->getMessage());
            $msgUsuario = ($e instanceof RuntimeException)
                ? $e->getMessage()
                : 'Não foi possível concluir a compra no momento. Tente novamente.';
            return ['sucesso' => false, 'mensagem' => $msgUsuario];
        }
    }

    // Compra direta de 1 item isolado (preservado e atualizado para multi-tenant e itens_pedido)
    public function finalizarCompraSimples(int $loja_id, int $usuario_id, int $jogo_id, int $quantidade_comprada): bool {
        if ($quantidade_comprada <= 0) {
            return false;
        }

        try {
            $this->conn->beginTransaction();

            $stmtEstoque = $this->conn->prepare(
                "SELECT estoque, preco FROM jogos WHERE id = :jogo_id AND loja_id = :loja_id FOR UPDATE"
            );
            $stmtEstoque->execute([
                ':jogo_id' => $jogo_id,
                ':loja_id' => $loja_id,
            ]);
            $jogo = $stmtEstoque->fetch(PDO::FETCH_ASSOC);

            if (!$jogo || (int)$jogo['estoque'] < $quantidade_comprada) {
                throw new RuntimeException('Jogo inexistente ou estoque insuficiente para a compra.');
            }

            $stmtBaixa = $this->conn->prepare(
                "UPDATE jogos SET estoque = estoque - :qtd WHERE id = :jogo_id AND loja_id = :loja_id"
            );
            $stmtBaixa->execute([
                ':qtd' => $quantidade_comprada,
                ':jogo_id' => $jogo_id,
                ':loja_id' => $loja_id,
            ]);

            $precoUnitario = (float)$jogo['preco'];
            $total = round($precoUnitario * $quantidade_comprada, 2);

            $stmtPedido = $this->conn->prepare(
                "INSERT INTO pedidos (loja_id, usuario_id, total, status) VALUES (:loja_id, :usr, :tot, 'pago')"
            );
            $stmtPedido->execute([
                ':loja_id' => $loja_id,
                ':usr' => $usuario_id,
                ':tot' => $total,
            ]);
            $pedidoId = (int)$this->conn->lastInsertId();

            $stmtItem = $this->conn->prepare(
                "INSERT INTO itens_pedido (pedido_id, jogo_id, quantidade, preco_unitario)
                 VALUES (:pedido_id, :jogo_id, :quantidade, :preco_unitario)"
            );
            $stmtItem->execute([
                ':pedido_id' => $pedidoId,
                ':jogo_id' => $jogo_id,
                ':quantidade' => $quantidade_comprada,
                ':preco_unitario' => $precoUnitario,
            ]);

            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            error_log("Falha na compra simples: " . $e->getMessage());
            return false;
        }
    }

    public function listaHistorico(int $loja_id, int $usuario_id): array {
        $query = "SELECT
                    p.id AS pedido_id,
                    p.total,
                    p.status,
                    p.criado_em,
                    u.nome AS cliente_nome,
                    u.email AS cliente_email
                  FROM pedidos p
                  INNER JOIN usuarios u ON p.usuario_id = u.id AND u.loja_id = p.loja_id
                  WHERE p.loja_id = :loja_id AND p.usuario_id = :usuario_id
                  ORDER BY p.criado_em DESC, p.id DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([
            ':loja_id' => $loja_id,
            ':usuario_id' => $usuario_id,
        ]);
        $pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return $this->anexarItensAosPedidos($pedidos);
    }

    public function listarPedidosLoja(int $loja_id): array {
        $query = "SELECT
                    p.id AS pedido_id,
                    p.total,
                    p.status,
                    p.criado_em,
                    u.nome AS cliente_nome,
                    u.email AS cliente_email
                  FROM pedidos p
                  INNER JOIN usuarios u ON p.usuario_id = u.id AND u.loja_id = p.loja_id
                  WHERE p.loja_id = :loja_id
                  ORDER BY p.criado_em DESC, p.id DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([':loja_id' => $loja_id]);
        $pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return $this->anexarItensAosPedidos($pedidos);
    }

    private function anexarItensAosPedidos(array $pedidos): array {
        if (empty($pedidos)) {
            return [];
        }

        $ids = array_map(fn(array $p) => (int)$p['pedido_id'], $pedidos);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $queryItens = "SELECT
                        ip.pedido_id,
                        ip.jogo_id,
                        ip.quantidade,
                        ip.preco_unitario,
                        j.titulo
                       FROM itens_pedido ip
                       INNER JOIN jogos j ON ip.jogo_id = j.id
                       WHERE ip.pedido_id IN ({$placeholders})
                       ORDER BY ip.id ASC";
        $stmtItens = $this->conn->prepare($queryItens);
        $stmtItens->execute($ids);
        $todosItens = $stmtItens->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $mapaItens = [];
        foreach ($todosItens as $item) {
            $mapaItens[(int)$item['pedido_id']][] = $item;
        }

        foreach ($pedidos as &$pedido) {
            $pid = (int)$pedido['pedido_id'];
            $pedido['itens'] = $mapaItens[$pid] ?? [];
        }
        unset($pedido);

        return $pedidos;
    }
}
