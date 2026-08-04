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
        $query = "SELECT c.quantidade, j.titulo, j.preco 
                  FROM " . $this->tabela . " c
                  INNER JOIN jogos j ON c.jogo_id = j.id 
                  WHERE c.usuario_id = :usuario_id";
//A clausula ON c.jogo_id = j.id dentro do INNER JOIN serve para unir as tabelas carrinho e jogos com base no ID do jogo, permitindo que você obtenha informações detalhadas sobre cada item no carrinho, como nome e preço, além da quantidade.
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":usuario_id", $usuario_id);
        $stmt->execute();

        // Retorna todos os itens encontrados em formato de array associativo
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>