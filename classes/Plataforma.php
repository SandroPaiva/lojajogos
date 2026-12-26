<?php

class Plataforma {
    private PDO $conn;
    private string $tabela = 'plataformas';

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function listarTodas(): array {
        $stmt = $this->conn->prepare("SELECT id, nome, criado_em FROM {$this->tabela} ORDER BY nome ASC");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function criar(string $nome): array {
        $nome = trim(strip_tags($nome));
        if ($nome === '') {
            return ['sucesso' => false, 'mensagem' => 'O nome da plataforma é obrigatório.'];
        }

        try {
            $stmt = $this->conn->prepare("INSERT INTO {$this->tabela} (nome) VALUES (:nome)");
            $stmt->execute([':nome' => $nome]);
            return ['sucesso' => true, 'mensagem' => "Plataforma '{$nome}' cadastrada com sucesso."];
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                return ['sucesso' => false, 'mensagem' => "A plataforma '{$nome}' já está cadastrada."];
            }
            error_log("Erro ao criar plataforma: " . $e->getMessage());
            return ['sucesso' => false, 'mensagem' => 'Erro ao cadastrar plataforma.'];
        }
    }
}
