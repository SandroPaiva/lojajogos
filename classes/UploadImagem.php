<?php

class UploadImagem {
    private const MAX_BYTES = 2097152; // 2 MB
    private const MIMES_PERMITIDOS = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    public static function diretorioAbsoluto(): string {
        return dirname(__DIR__) . '/public/uploads/jogos';
    }

    /**
     * Processa um campo de $_FILES com validação real de MIME, dimensões e nome aleatório seguro.
     * Retorna ['enviado' => false] quando nenhum arquivo foi selecionado.
     */
    public static function processarUpload(?array $arquivo, int $loja_id, string $prefixo = 'jogo'): array {
        if (empty($arquivo) || !isset($arquivo['error']) || (int)$arquivo['error'] === UPLOAD_ERR_NO_FILE) {
            return ['enviado' => false, 'sucesso' => true, 'caminho' => null, 'mensagem' => ''];
        }

        $erroCode = (int)$arquivo['error'];
        if ($erroCode === UPLOAD_ERR_INI_SIZE || $erroCode === UPLOAD_ERR_FORM_SIZE) {
            return [
                'enviado' => true,
                'sucesso' => false,
                'caminho' => null,
                'mensagem' => 'A imagem excede o limite máximo de 2 MB.',
            ];
        }
        if ($erroCode !== UPLOAD_ERR_OK) {
            return [
                'enviado' => true,
                'sucesso' => false,
                'caminho' => null,
                'mensagem' => 'Falha no envio do arquivo de imagem (código ' . $erroCode . ').',
            ];
        }

        $tmpName = (string)($arquivo['tmp_name'] ?? '');
        $tamanho = (int)($arquivo['size'] ?? 0);

        if ($tamanho <= 0 || $tamanho > self::MAX_BYTES) {
            return [
                'enviado' => true,
                'sucesso' => false,
                'caminho' => null,
                'mensagem' => 'A imagem deve ter no máximo 2 MB.',
            ];
        }

        if ($tmpName === '' || !is_file($tmpName)) {
            return [
                'enviado' => true,
                'sucesso' => false,
                'caminho' => null,
                'mensagem' => 'Arquivo temporário de upload inválido.',
            ];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($tmpName);
        if (!isset(self::MIMES_PERMITIDOS[$mime])) {
            return [
                'enviado' => true,
                'sucesso' => false,
                'caminho' => null,
                'mensagem' => 'Formato de imagem não suportado. Utilize JPG, PNG, WEBP ou GIF.',
            ];
        }

        $infoImg = @getimagesize($tmpName);
        if ($infoImg === false || (int)$infoImg[0] <= 0 || (int)$infoImg[1] <= 0) {
            return [
                'enviado' => true,
                'sucesso' => false,
                'caminho' => null,
                'mensagem' => 'O arquivo enviado não é uma imagem válida.',
            ];
        }

        $dir = self::diretorioAbsoluto();
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return [
                'enviado' => true,
                'sucesso' => false,
                'caminho' => null,
                'mensagem' => 'Erro interno: diretório de uploads indisponível.',
            ];
        }

        $ext = self::MIMES_PERMITIDOS[$mime];
        $prefixoSeguro = preg_replace('/[^a-z0-9_]/i', '', $prefixo) ?: 'img';
        $nomeArquivo = sprintf('%s_loja%d_%s.%s', $prefixoSeguro, $loja_id, bin2hex(random_bytes(10)), $ext);
        $destinoAbsoluto = $dir . '/' . $nomeArquivo;

        $movido = is_uploaded_file($tmpName)
            ? move_uploaded_file($tmpName, $destinoAbsoluto)
            : copy($tmpName, $destinoAbsoluto);

        if (!$movido) {
            return [
                'enviado' => true,
                'sucesso' => false,
                'caminho' => null,
                'mensagem' => 'Não foi possível salvar a imagem enviada no servidor.',
            ];
        }

        @chmod($destinoAbsoluto, 0664);

        return [
            'enviado' => true,
            'sucesso' => true,
            'caminho' => 'public/uploads/jogos/' . $nomeArquivo,
            'mensagem' => '',
        ];
    }

    public static function removerSeUploadLocal(?string $caminhoRelativo): void {
        if ($caminhoRelativo === null || $caminhoRelativo === '') {
            return;
        }
        if (!str_starts_with($caminhoRelativo, 'public/uploads/jogos/')) {
            return;
        }
        $nomeBase = basename($caminhoRelativo);
        $absoluto = self::diretorioAbsoluto() . '/' . $nomeBase;
        if (is_file($absoluto)) {
            @unlink($absoluto);
        }
    }

    public static function validarUrlOuCaminhoLocal(string $url): bool {
        if ($url === '') {
            return true;
        }
        if (str_starts_with($url, 'public/uploads/jogos/') || str_starts_with($url, 'public/img/')) {
            return !str_contains($url, '..');
        }
        return (bool)filter_var($url, FILTER_VALIDATE_URL);
    }
}
