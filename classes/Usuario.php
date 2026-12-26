<?php

class Usuario {
    private PDO $conn;
    private string $tabela = 'usuarios';

    public ?int $id = null;
    public ?int $loja_id = null;
    public string $nome = '';
    public string $email = '';
    public string $senha = '';
    public string $papel = 'cliente';
    public string $erro = '';

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function registrar(): bool {
        $this->nome = trim(strip_tags($this->nome));
        $this->email = trim(strip_tags($this->email));

        if (empty($this->loja_id) || $this->loja_id <= 0) {
            $this->erro = 'Selecione uma loja válida para realizar o cadastro.';
            return false;
        }
        if ($this->nome === '') {
            $this->erro = 'Informe seu nome completo.';
            return false;
        }
        if (!filter_var($this->email, FILTER_VALIDATE_EMAIL)) {
            $this->erro = 'Informe um endereço de e-mail válido.';
            return false;
        }
        if (strlen($this->senha) < 6) {
            $this->erro = 'A senha deve ter no mínimo 6 caracteres.';
            return false;
        }
        if (!in_array($this->papel, ['cliente', 'admin'], true)) {
            $this->papel = 'cliente';
        }

        // Verifica duplicidade de e-mail dentro do mesmo tenant (loja_id)
        $stmtCheck = $this->conn->prepare(
            "SELECT id FROM {$this->tabela} WHERE loja_id = :loja_id AND email = :email LIMIT 1"
        );
        $stmtCheck->execute([
            ':loja_id' => $this->loja_id,
            ':email' => $this->email,
        ]);
        if ($stmtCheck->fetch()) {
            $this->erro = 'Este e-mail já está cadastrado nesta loja.';
            return false;
        }

        // NUNCA aplicamos strip_tags na senha para preservar caracteres especiais legítimos
        $senha_hash = password_hash($this->senha, PASSWORD_DEFAULT);

        $query = "INSERT INTO {$this->tabela} (loja_id, nome, email, senha, papel)
                  VALUES (:loja_id, :nome, :email, :senha, :papel)";
        $stmt = $this->conn->prepare($query);

        try {
            if ($stmt->execute([
                ':loja_id' => $this->loja_id,
                ':nome' => $this->nome,
                ':email' => $this->email,
                ':senha' => $senha_hash,
                ':papel' => $this->papel,
            ])) {
                $this->id = (int)$this->conn->lastInsertId();
                return true;
            }
        } catch (PDOException $e) {
            error_log("Erro ao registrar usuário: " . $e->getMessage());
            $this->erro = 'Erro interno ao concluir o cadastro.';
        }

        return false;
    }

    public function fazerLogin(int $loja_id, string $email_digitado, string $senha_digitada): bool {
        $email_limpo = trim(strip_tags($email_digitado));

        $query = "SELECT id, loja_id, nome, email, senha, papel
                  FROM {$this->tabela}
                  WHERE loja_id = :loja_id AND email = :email
                  LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([
            ':loja_id' => $loja_id,
            ':email' => $email_limpo,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row && password_verify($senha_digitada, $row['senha'])) {
            $this->id = (int)$row['id'];
            $this->loja_id = (int)$row['loja_id'];
            $this->nome = $row['nome'];
            $this->email = $row['email'];
            $this->papel = $row['papel'];
            return true;
        }

        return false;
    }
}
