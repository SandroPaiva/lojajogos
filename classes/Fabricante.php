<?php

class Fabricante {
    private PDO $conn;
    private string $tabela = 'fabricantes';

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function listarTodos(): array {
        $stmt = $this->conn->prepare("SELECT id, nome, site_url, criado_em FROM {$this->tabela} ORDER BY nome ASC");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function criar(string $nome, ?string $site_url = null): array {
        $nome = trim(strip_tags($nome));
        $site_url = $site_url !== null ? trim(strip_tags($site_url)) : null;

        if ($nome === '') {
            return ['sucesso' => false, 'mensagem' => 'O nome do fabricante é obrigatório.'];
        }
        if ($site_url !== null && $site_url !== '' && !filter_var($site_url, FILTER_VALIDATE_URL)) {
            return ['sucesso' => false, 'mensagem' => 'Informe uma URL válida (ex: https://www.exemplo.com).'];
        }

        try {
            $stmt = $this->conn->prepare(
                "INSERT INTO {$this->tabela} (nome, site_url) VALUES (:nome, :site_url)"
            );
            $stmt->execute([
                ':nome' => $nome,
                ':site_url' => ($site_url !== '') ? $site_url : null,
            ]);
            return ['sucesso' => true, 'mensagem' => "Fabricante '{$nome}' cadastrado com sucesso."];
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                return ['sucesso' => false, 'mensagem' => "O fabricante '{$nome}' já está cadastrado na plataforma."];
            }
            error_log("Erro ao criar fabricante: " . $e->getMessage());
            return ['sucesso' => false, 'mensagem' => 'Erro ao cadastrar fabricante.'];
        }
    }
}
