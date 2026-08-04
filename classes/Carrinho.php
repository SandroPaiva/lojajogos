<?php
class Carrinho {
    private $conn;
    private $tabela = "carrinho";

    public $usuario_id;
    public $jogo_id;

    public function __construct($db) {
        $this->conn = $db;
    }

    // Método para adicionar ao carrinho com lógica de "Upsert"
    public function adicionarItem($usuario_id, $jogo_id, $quantidade) {
        // INSERT ... ON DUPLICATE KEY UPDATE: Se tentar inserir o mesmo jogo para o mesmo usuário,
        // em vez de dar erro, ele apenas soma 1 na quantidade existente.
        $query = "INSERT INTO " . $this->tabela . " (usuario_id, jogo_id, quantidade) 
                  VALUES (:usuario_id, :jogo_id, :quantidade) 
                  ON DUPLICATE KEY UPDATE quantidade = quantidade + :quantidade_upd";

        $stmt = $this->conn->prepare($query);

        $stmt->bindParam(":usuario_id", $usuario_id);
        $stmt->bindParam(":jogo_id", $jogo_id);
        $stmt->bindParam(":quantidade", $quantidade);
        $stmt->bindParam(":quantidade_upd", $quantidade); // Novo bind para o UPDATE

        if($stmt->execute()) {
            return true;
        }
        return false;
    }
    public function listarItens($usuario_id) { 
        $query = "SELECT c.quantidade, j.id AS jogo_id, j.titulo AS nome, j.preco 
                  FROM " . $this->tabela . " c
                  INNER JOIN jogos j ON c.jogo_id = j.id 
                  WHERE c.usuario_id = :usuario_id";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":usuario_id", $usuario_id);
        $stmt->execute();

        // Retorna todos os itens encontrados em formato de array associativo
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function removerItem($usuario_id, $jogo_id) {
        // Passo 1: Verifica a quantidade atual do item no carrinho
        $queryBusca = "SELECT quantidade FROM " . $this->tabela . " 
                       WHERE usuario_id = :usuario_id AND jogo_id = :jogo_id";
        $stmtBusca = $this->conn->prepare($queryBusca);
        $stmtBusca->bindParam(":usuario_id", $usuario_id);
        $stmtBusca->bindParam(":jogo_id", $jogo_id);
        $stmtBusca->execute();
        
        $item = $stmtBusca->fetch(PDO::FETCH_ASSOC);

        if ($item) {
            if ($item['quantidade'] > 1) {
                // Passo 2a: Se tem mais de 1, diminui a quantidade
                $queryUpdate = "UPDATE " . $this->tabela . " 
                                SET quantidade = quantidade - 1 
                                WHERE usuario_id = :usuario_id AND jogo_id = :jogo_id";
                $stmtUpdate = $this->conn->prepare($queryUpdate);
                $stmtUpdate->bindParam(":usuario_id", $usuario_id);
                $stmtUpdate->bindParam(":jogo_id", $jogo_id);
                return $stmtUpdate->execute();
            } else {
                // Passo 2b: Se tem apenas 1, remove o registro completamente
                $queryDelete = "DELETE FROM " . $this->tabela . " 
                                WHERE usuario_id = :usuario_id AND jogo_id = :jogo_id";
                $stmtDelete = $this->conn->prepare($queryDelete);
                $stmtDelete->bindParam(":usuario_id", $usuario_id);
                $stmtDelete->bindParam(":jogo_id", $jogo_id);
                return $stmtDelete->execute();
            }
        }
        return false;
    }
}
?>