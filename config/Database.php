<?php

class Database {
    private string $host;
    private string $db_name;
    private string $username;
    private string $password;

    public ?PDO $conn = null;

    public function __construct() {
        $this->host = getenv('DB_HOST') ?: 'localhost';
        $this->db_name = getenv('DB_NAME') ?: 'lojajogos';
        $this->username = getenv('DB_USER') ?: 'loja_user';
        $this->password = getenv('DB_PASS') ?: 'SenhaForte123!';
    }

    public function getConnection(): PDO {
        $this->conn = null;

        try {
            $dsn = "mysql:host={$this->host};dbname={$this->db_name};charset=utf8mb4";
            $this->conn = new PDO($dsn, $this->username, $this->password);

            // Configurações de segurança e comportamento do PDO
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $this->conn->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        } catch (PDOException $exception) {
            error_log("Erro de conexão PDO: " . $exception->getMessage());
            http_response_code(500);
            echo "Erro interno: Não foi possível conectar ao banco de dados. Verifique se o setup.sql já foi importado.";
            exit;
        }

        return $this->conn;
    }
}
