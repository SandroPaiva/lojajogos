<?php

ini_set('pcre.jit', '0');

class Security {
    // Inicia sessão com cookie estrito de sessão de navegador (lifetime = 0: expira ao fechar o navegador)
    public static function iniciarSessao(): void {
        if (session_status() === PHP_SESSION_NONE) {
            ini_set('session.cookie_lifetime', '0');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.use_strict_mode', '1');

            session_set_cookie_params([
                'lifetime' => 0, // Cookie sem Expires/Max-Age (descartado ao encerrar o navegador)
                'path' => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    // Impede cache de páginas autenticadas para que reabrir o navegador nunca exiba telas antigas em cache
    public static function enviarHeadersNaoCache(): void {
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Cache-Control: post-check=0, pre-check=0', false);
            header('Pragma: no-cache');
            header('Expires: 0');
        }
    }

    public static function obterIpCliente(): string {
        $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        // Caso esteja atrás de proxy reverso local confiável, lê X-Forwarded-For validado
        if (in_array($remoteAddr, ['127.0.0.1', '::1'], true) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $partes = explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']);
            $candidato = trim($partes[0]);
            if (filter_var($candidato, FILTER_VALIDATE_IP)) {
                return $candidato;
            }
        }

        return filter_var($remoteAddr, FILTER_VALIDATE_IP) ? $remoteAddr : '127.0.0.1';
    }

    /**
     * Valida sessão única (derruba login anterior exibindo o IP do novo login)
     * e sincroniza em tempo real o perfil e as permissões configuráveis da loja.
     */
    public static function sincronizarSessaoAtiva(PDO $db): void {
        if (empty($_SESSION['usuario_logado']) || empty($_SESSION['usuario_id']) || empty($_SESSION['loja_id'])) {
            return;
        }

        self::enviarHeadersNaoCache();

        $usuarioId = (int)$_SESSION['usuario_id'];
        $lojaId = (int)$_SESSION['loja_id'];
        $tokenSessaoAtual = (string)($_SESSION['sessao_token'] ?? '');
        $lojaSlugAnterior = (string)($_SESSION['loja_slug'] ?? '');

        $sql = "SELECT
                    u.id,
                    u.ativo,
                    u.sessao_token_ativo,
                    u.ultimo_login_ip,
                    u.perfil_id,
                    p.nome AS perfil_nome,
                    p.tipo_base,
                    l.nome AS loja_nome,
                    l.slug AS loja_slug,
                    l.plano AS loja_plano
                FROM usuarios u
                INNER JOIN perfis_acesso p ON u.perfil_id = p.id
                INNER JOIN lojas l ON u.loja_id = l.id AND l.ativa = 1
                WHERE u.id = :usuario_id AND u.loja_id = :loja_id
                LIMIT 1";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':usuario_id' => $usuarioId,
            ':loja_id' => $lojaId,
        ]);
        $dados = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$dados || (int)$dados['ativo'] !== 1) {
            self::encerrarSessao();
            self::iniciarSessao();
            self::setFlash('erro', 'Sua sessão foi encerrada porque o usuário ou a loja não está mais ativo.');
            header('Location: index.php?acao=login' . ($lojaSlugAnterior !== '' ? '&loja=' . urlencode($lojaSlugAnterior) : ''));
            exit;
        }

        $tokenBanco = (string)($dados['sessao_token_ativo'] ?? '');

        // Detecta login simultâneo em outro local: o token no banco foi substituído por um novo acesso!
        if ($tokenSessaoAtual === '' || $tokenBanco === '' || !hash_equals($tokenBanco, $tokenSessaoAtual)) {
            $ipNovoAcesso = trim((string)($dados['ultimo_login_ip'] ?? '')) ?: 'IP não identificado';

            self::encerrarSessao();
            self::iniciarSessao();
            self::setFlash(
                'erro',
                "Sua sessão foi encerrada porque este usuário realizou um novo login em outro local (IP do novo acesso: {$ipNovoAcesso})."
            );
            header('Location: index.php?acao=login&loja=' . urlencode($dados['loja_slug']));
            exit;
        }

        // Sincroniza dados do perfil e permissões em tempo real
        $stmtPerms = $db->prepare("SELECT permissao FROM perfil_permissoes WHERE perfil_id = :perfil_id");
        $stmtPerms->execute([':perfil_id' => (int)$dados['perfil_id']]);
        $permissoesAtivas = $stmtPerms->fetchAll(PDO::FETCH_COLUMN) ?: [];

        $_SESSION['perfil_id'] = (int)$dados['perfil_id'];
        $_SESSION['perfil_nome'] = $dados['perfil_nome'];
        $_SESSION['usuario_papel'] = $dados['tipo_base'];
        $_SESSION['loja_nome'] = $dados['loja_nome'];
        $_SESSION['loja_slug'] = $dados['loja_slug'];
        $_SESSION['loja_plano'] = $dados['loja_plano'];
        $_SESSION['permissoes'] = $permissoesAtivas;
    }

    public static function temPermissao(string $permissao): bool {
        if (empty($_SESSION['usuario_logado'])) {
            return false;
        }
        $permissoes = $_SESSION['permissoes'] ?? [];
        return in_array($permissao, $permissoes, true);
    }

    public static function temAlgumaPermissaoPainel(): bool {
        foreach ([
            'painel.acessar', 'jogos.cadastrar', 'estoque.ajustar', 'jogos.excluir',
            'cadastros.gerenciar', 'pedidos_loja.ver', 'pedidos_loja.gerenciar',
            'usuarios.gerenciar', 'perfis.gerenciar',
        ] as $p) {
            if (self::temPermissao($p)) {
                return true;
            }
        }
        return false;
    }

    public static function exigirLogin(): void {
        if (empty($_SESSION['usuario_logado']) || empty($_SESSION['usuario_id']) || empty($_SESSION['loja_id'])) {
            header('Location: index.php?acao=login');
            exit;
        }
    }

    public static function exigirPermissao(string $permissao, string $rotaFallback = 'listar'): void {
        self::exigirLogin();
        if (!self::temPermissao($permissao)) {
            self::setFlash('erro', 'Seu perfil de acesso atual não possui permissão para acessar este recurso.');
            $destino = ($rotaFallback === $permissao || ($rotaFallback === 'listar' && !self::temPermissao('catalogo.ver')))
                ? 'lojas'
                : $rotaFallback;
            header("Location: index.php?acao={$destino}");
            exit;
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
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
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
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function e(mixed $valor): string {
        return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
    }
}
