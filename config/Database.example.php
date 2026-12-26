<?php
/**
 * ARQUIVO MODELO DE CONEXÃO COM O BANCO DE DADOS (SEM CREDENCIAIS REAIS)
 *
 * Como configurar no servidor:
 *   1. Copie este arquivo para config/Database.php:
 *        cp config/Database.example.php config/Database.php
 *   2. Preencha abaixo as credenciais reais do MySQL exclusivas do servidor.
 *   3. O arquivo config/Database.php está listado no .gitignore e NUNCA deve ser enviado ao GitHub.
 */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acesso direto negado.');
}

class Database {
    private string $host;
    private string $db_name;
    private string $username;
    private string $password;

    public ?PDO $conn = null;

    public function __construct() {
        $this->host = getenv('DB_HOST') ?: 'localhost';
        $this->db_name = getenv('DB_NAME') ?: 'lojajogos';
        $this->username = getenv('DB_USER') ?: 'SEU_USUARIO_MYSQL_AQUI';
        $this->password = getenv('DB_PASS') ?: 'SUA_SENHA_MYSQL_AQUI';
    }

    public function getConnection(): PDO {
        $this->conn = null;

        try {
            $dsn = "mysql:host={$this->host};dbname={$this->db_name};charset=utf8mb4";
            $this->conn = new PDO($dsn, $this->username, $this->password);

            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $this->conn->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        } catch (PDOException $exception) {
            error_log("Erro de conexão PDO: " . $exception->getMessage());
            http_response_code(500);
            echo "Erro interno: Não foi possível conectar ao banco de dados.";
            exit;
        }

        return $this->conn;
    }
}
