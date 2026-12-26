<?php

class UploadImagem {
    // Aceita envio bruto de até 32 MB por imagem para redimensionar e comprimir automaticamente antes de salvar
    private const MAX_BYTES_ENTRADA = 33554432; // 32 MB

    // Dimensões e pesos ideais finais após otimização
    private const CAPA_MAX_LARGURA = 1280;
    private const CAPA_MAX_ALTURA  = 720;
    private const CAPA_ALVO_BYTES  = 460800; // ~450 KB

    private const TELA_MAX_LARGURA = 1600;
    private const TELA_MAX_ALTURA  = 900;
    private const TELA_ALVO_BYTES  = 563200; // ~550 KB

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
     * Processa um campo de $_FILES validando MIME/dimensões e reduzindo automaticamente
     * imagens grandes (em resolução ou peso em bytes) para o tamanho ideal antes de concluir o salvamento.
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
                'mensagem' => 'A imagem excedeu o limite máximo de transferência do servidor (32 MB).',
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

        if ($tamanho <= 0 || $tamanho > self::MAX_BYTES_ENTRADA) {
            return [
                'enviado' => true,
                'sucesso' => false,
                'caminho' => null,
                'mensagem' => 'O arquivo de imagem deve ter até 32 MB.',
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

        $larguraOrig = (int)$infoImg[0];
        $alturaOrig = (int)$infoImg[1];

        $dir = self::diretorioAbsoluto();
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return [
                'enviado' => true,
                'sucesso' => false,
                'caminho' => null,
                'mensagem' => 'Erro interno: diretório de uploads indisponível.',
            ];
        }

        $ehCapa = str_starts_with($prefixo, 'capa');
        $maxLargura = $ehCapa ? self::CAPA_MAX_LARGURA : self::TELA_MAX_LARGURA;
        $maxAltura = $ehCapa ? self::CAPA_MAX_ALTURA : self::TELA_MAX_ALTURA;
        $alvoBytes = $ehCapa ? self::CAPA_ALVO_BYTES : self::TELA_ALVO_BYTES;

        $prefixoSeguro = preg_replace('/[^a-z0-9_]/i', '', $prefixo) ?: 'img';
        $baseNome = sprintf('%s_loja%d_%s', $prefixoSeguro, $loja_id, bin2hex(random_bytes(10)));

        $precisaReduzir = ($larguraOrig > $maxLargura)
            || ($alturaOrig > $maxAltura)
            || ($tamanho > $alvoBytes);

        // Sempre tenta otimizar/redimensionar quando excede dimensões ou peso ideal (ou para padronizar WebP leve)
        if ($precisaReduzir) {
            $caminhoOtimizado = self::redimensionarEOtimizar(
                $tmpName,
                $mime,
                $dir,
                $baseNome,
                $maxLargura,
                $maxAltura,
                $alvoBytes
            );

            if ($caminhoOtimizado !== null && is_file($caminhoOtimizado)) {
                @chmod($caminhoOtimizado, 0664);
                return [
                    'enviado' => true,
                    'sucesso' => true,
                    'caminho' => 'public/uploads/jogos/' . basename($caminhoOtimizado),
                    'mensagem' => '',
                ];
            }
        }

        // Caso a imagem já esteja dentro do tamanho e peso ideais, salva diretamente
        $ext = self::MIMES_PERMITIDOS[$mime];
        $nomeArquivo = $baseNome . '.' . $ext;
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

    /**
     * Reduz resolução mantendo a proporção original e comprime até atingir o peso ideal.
     * Suporta nativamente extensão GD do PHP ou Python 3 + Pillow instalado no servidor.
     */
    private static function redimensionarEOtimizar(
        string $origemTmp,
        string $mimeOriginal,
        string $diretorioDestino,
        string $baseNome,
        int $maxLargura,
        int $maxAltura,
        int $alvoBytes
    ): ?string {
        if (extension_loaded('gd')) {
            $viaGd = self::otimizarComGd($origemTmp, $mimeOriginal, $diretorioDestino, $baseNome, $maxLargura, $maxAltura, $alvoBytes);
            if ($viaGd !== null) {
                return $viaGd;
            }
        }

        return self::otimizarComPillow($origemTmp, $diretorioDestino, $baseNome, $maxLargura, $maxAltura, $alvoBytes);
    }

    private static function otimizarComGd(
        string $origemTmp,
        string $mime,
        string $dir,
        string $baseNome,
        int $maxW,
        int $maxH,
        int $alvoBytes
    ): ?string {
        $src = match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($origemTmp) : false,
            'image/png'  => function_exists('imagecreatefrompng') ? @imagecreatefrompng($origemTmp) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($origemTmp) : false,
            'image/gif'  => function_exists('imagecreatefromgif') ? @imagecreatefromgif($origemTmp) : false,
            default      => false,
        };
        if (!$src) {
            return null;
        }

        $origW = imagesx($src);
        $origH = imagesy($src);
        $escala = min($maxW / max(1, $origW), $maxH / max(1, $origH), 1.0);
        $novoW = max(1, (int)round($origW * $escala));
        $novoH = max(1, (int)round($origH * $escala));

        $dst = imagecreatetruecolor($novoW, $novoH);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparente = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $novoW, $novoH, $transparente);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $novoW, $novoH, $origW, $origH);
        imagedestroy($src);

        $usaWebp = function_exists('imagewebp');
        $destino = $dir . '/' . $baseNome . ($usaWebp ? '.webp' : '.jpg');

        foreach ([84, 74, 64, 52] as $qualidade) {
            $salvo = $usaWebp
                ? @imagewebp($dst, $destino, $qualidade)
                : @imagejpeg($dst, $destino, $qualidade);
            if ($salvo && is_file($destino)) {
                clearstatcache(true, $destino);
                if (filesize($destino) <= $alvoBytes) {
                    break;
                }
            }
        }

        imagedestroy($dst);
        return is_file($destino) ? $destino : null;
    }

    private static function otimizarComPillow(
        string $origemTmp,
        string $dir,
        string $baseNome,
        int $maxW,
        int $maxH,
        int $alvoBytes
    ): ?string {
        $pythonBin = '/usr/bin/python3';
        if (!is_executable($pythonBin) || !function_exists('proc_open')) {
            return null;
        }

        $script = <<<'PY'
import os, sys
from PIL import Image, ImageOps

src_path, dst_dir, base_name, max_w, max_h, target_bytes = (
    sys.argv[1], sys.argv[2], sys.argv[3], int(sys.argv[4]), int(sys.argv[5]), int(sys.argv[6])
)

with Image.open(src_path) as im:
    im = ImageOps.exif_transpose(im)
    has_alpha = im.mode in ("RGBA", "LA") or (im.mode == "P" and "transparency" in im.info)
    im = im.convert("RGBA" if has_alpha else "RGB")
    im.thumbnail((max_w, max_h), Image.Resampling.LANCZOS)

    out_path = os.path.join(dst_dir, base_name + ".webp")
    try:
        for q in (84, 75, 65, 55, 45):
            im.save(out_path, format="WEBP", quality=q, method=4)
            if os.path.getsize(out_path) <= target_bytes:
                break
    except Exception:
        if has_alpha:
            bg = Image.new("RGB", im.size, (15, 23, 42))
            bg.paste(im, mask=im.split()[3])
            im = bg
        out_path = os.path.join(dst_dir, base_name + ".jpg")
        for q in (85, 75, 65, 55):
            im.save(out_path, format="JPEG", quality=q, optimize=True)
            if os.path.getsize(out_path) <= target_bytes:
                break

print(out_path)
PY;

        // Passa array direto ao proc_open (execve direto sem passar por shell /bin/sh)
        $comando = [$pythonBin, '-c', $script, $origemTmp, $dir, $baseNome, (string)$maxW, (string)$maxH, (string)$alvoBytes];
        $descritores = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $proc = @proc_open($comando, $descritores, $pipes);
        if (!is_resource($proc)) {
            return null;
        }

        fclose($pipes[0]);
        $stdout = trim((string)stream_get_contents($pipes[1]));
        $stderr = trim((string)stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        $codigoSaida = proc_close($proc);

        if ($codigoSaida !== 0 || $stdout === '') {
            if ($stderr !== '') {
                error_log('Falha ao otimizar imagem via Pillow: ' . $stderr);
            }
            return null;
        }

        $linhas = explode("\n", $stdout);
        $caminhoGerado = trim((string)end($linhas));
        return ($caminhoGerado !== '' && is_file($caminhoGerado)) ? $caminhoGerado : null;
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
