<?php

class Security {
    public static function iniciarSessao(): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    public static function gerarTokenCsrf(): string {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function validarTokenCsrf(?string $token): bool {
        if (empty($_SESSION['csrf_token']) || empty($token)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }

    public static function exigirPostComCsrf(string $rotaFallback = 'listar'): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            self::setFlash('erro', 'Método de requisição inválido.');
            header("Location: index.php?acao={$rotaFallback}");
            exit;
        }
        $token = $_POST['csrf_token'] ?? null;
        if (!self::validarTokenCsrf($token)) {
            self::setFlash('erro', 'Sessão expirada ou token de segurança inválido. Tente novamente.');
            header("Location: index.php?acao={$rotaFallback}");
            exit;
        }
    }

    public static function campoCsrf(): string {
        $token = self::e(self::gerarTokenCsrf());
        return '<input type="hidden" name="csrf_token" value="' . $token . '">';
    }

    public static function setFlash(string $tipo, string $mensagem): void {
        $_SESSION['flashes'][] = [
            'tipo' => $tipo,
            'mensagem' => $mensagem,
        ];
    }

    public static function getFlashes(): array {
        $flashes = $_SESSION['flashes'] ?? [];
        unset($_SESSION['flashes']);
        return $flashes;
    }

    public static function exigirLogin(): void {
        if (empty($_SESSION['usuario_logado']) || empty($_SESSION['usuario_id']) || empty($_SESSION['loja_id'])) {
            header("Location: index.php?acao=login");
            exit;
        }
    }

    public static function exigirAdmin(): void {
        self::exigirLogin();
        if (($_SESSION['usuario_papel'] ?? '') !== 'admin') {
            self::setFlash('erro', 'Acesso restrito aos administradores desta loja.');
            header("Location: index.php?acao=listar");
            exit;
        }
    }

    public static function encerrarSessao(): void {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
    }

    public static function e(mixed $valor): string {
        return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
    }
}
