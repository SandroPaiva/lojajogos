<?php

require_once __DIR__ . '/UploadImagem.php';

class Jogo {
    private PDO $conn;
    private string $tabela = 'jogos';

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    /**
     * Extrai o ID de 11 caracteres de um vídeo do YouTube (watch?v=, youtu.be/, embed/, shorts/)
     * utilizando parse_url/parse_str nativos do PHP.
     */
    public static function extrairYoutubeId(?string $url): ?string {
        $url = trim((string)($url ?? ''));
        if ($url === '') {
            return null;
        }
        if (!str_contains($url, '://')) {
            $url = 'https://' . $url;
        }

        $partes = parse_url($url);
        if (!is_array($partes) || empty($partes['host'])) {
            return null;
        }

        $host = strtolower($partes['host']);
        $path = trim((string)($partes['path'] ?? ''), '/');
        $candidato = null;

        if ($host === 'youtu.be' || $host === 'www.youtu.be') {
            $segmentos = explode('/', $path);
            $candidato = $segmentos[0] ?? null;
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
            if ($path === 'watch' && !empty($partes['query'])) {
                parse_str($partes['query'], $queryParams);
                $candidato = isset($queryParams['v']) && is_string($queryParams['v']) ? $queryParams['v'] : null;
            } else {
                $segmentos = explode('/', $path);
                if (in_array($segmentos[0] ?? '', ['embed', 'shorts', 'v'], true)) {
                    $candidato = $segmentos[1] ?? null;
                }
            }
        }

        if (is_string($candidato) && strlen($candidato) === 11
            && strspn($candidato, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_') === 11) {
            return $candidato;
        }

        return null;
    }

    public function listarPorLoja(int $loja_id, ?int $categoria_id = null, ?string $busca = null): array {
        $condicoes = ['j.loja_id = :loja_id'];
        $params = [':loja_id' => $loja_id];

        if ($categoria_id !== null && $categoria_id > 0) {
            $condicoes[] = 'j.categoria_id = :categoria_id';
            $params[':categoria_id'] = $categoria_id;
        }

        if ($busca !== null && trim($busca) !== '') {
            $condicoes[] = 'j.titulo LIKE :busca';
            $params[':busca'] = '%' . trim($busca) . '%';
        }

        $whereSql = implode(' AND ', $condicoes);

        $query = "SELECT
                    j.id,
                    j.loja_id,
                    j.titulo,
                    j.descricao,
                    j.preco,
                    j.estoque,
                    j.imagem_url,
                    j.youtube_url,
                    j.categoria_id,
                    j.fabricante_id,
                    c.nome AS categoria,
                    f.nome AS fabricante,
                    GROUP_CONCAT(DISTINCT pl.nome ORDER BY pl.nome SEPARATOR ', ') AS plataformas,
                    COUNT(DISTINCT ji.id) AS total_telas
                  FROM {$this->tabela} j
                  INNER JOIN categorias c ON j.categoria_id = c.id AND c.loja_id = j.loja_id
                  INNER JOIN fabricantes f ON j.fabricante_id = f.id
                  LEFT JOIN jogos_plataforma jp ON j.id = jp.jogo_id
                  LEFT JOIN plataformas pl ON jp.plataforma_id = pl.id
                  LEFT JOIN jogos_imagens ji ON j.id = ji.jogo_id
                  WHERE {$whereSql}
                  GROUP BY j.id, c.nome, f.nome
                  ORDER BY j.titulo ASC";

        $stmt = $this->conn->prepare($query);
        $stmt->execute($params);
        $lista = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($lista as &$item) {
            $item['youtube_id'] = self::extrairYoutubeId($item['youtube_url'] ?? null);
        }
        unset($item);

        return $lista;
    }

    public function buscarPorId(int $loja_id, int $jogo_id): ?array {
        $sql = "SELECT
                    j.*,
                    c.nome AS categoria_nome,
                    f.nome AS fabricante_nome,
                    f.site_url AS fabricante_site
                FROM {$this->tabela} j
                INNER JOIN categorias c ON j.categoria_id = c.id AND c.loja_id = j.loja_id
                INNER JOIN fabricantes f ON j.fabricante_id = f.id
                WHERE j.id = :id AND j.loja_id = :loja_id
                LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([
            ':id' => $jogo_id,
            ':loja_id' => $loja_id,
        ]);
        $jogo = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$jogo) {
            return null;
        }

        $stmtPlat = $this->conn->prepare(
            "SELECT jp.plataforma_id, p.nome
             FROM jogos_plataforma jp
             INNER JOIN plataformas p ON jp.plataforma_id = p.id
             WHERE jp.jogo_id = :jogo_id
             ORDER BY p.nome ASC"
        );
        $stmtPlat->execute([':jogo_id' => $jogo_id]);
        $plats = $stmtPlat->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $jogo['plataformas_ids'] = array_map(fn(array $r) => (int)$r['plataforma_id'], $plats);
        $jogo['plataformas_nomes'] = array_map(fn(array $r) => $r['nome'], $plats);

        // Busca as até 4 telas opcionais indexadas pelo slot (1..4)
        $stmtTelas = $this->conn->prepare(
            "SELECT ordem, imagem_url FROM jogos_imagens WHERE jogo_id = :jogo_id ORDER BY ordem ASC"
        );
        $stmtTelas->execute([':jogo_id' => $jogo_id]);
        $telas = [];
        foreach ($stmtTelas->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $telas[(int)$t['ordem']] = $t['imagem_url'];
        }
        $jogo['telas'] = $telas;
        $jogo['youtube_id'] = self::extrairYoutubeId($jogo['youtube_url'] ?? null);

        return $jogo;
    }

    private function categoriaPertenceALoja(int $loja_id, int $categoria_id): bool {
        $stmt = $this->conn->prepare(
            "SELECT id FROM categorias WHERE id = :id AND loja_id = :loja_id LIMIT 1"
        );
        $stmt->execute([
            ':id' => $categoria_id,
            ':loja_id' => $loja_id,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    public function criar(
        int $loja_id,
        array $dados,
        array $plataformas_ids = [],
        array $arquivos = []
    ): array {
        $midia = $this->processarMidiasFormulario($loja_id, $dados, $arquivos, null);
        if (!$midia['valido']) {
            return ['sucesso' => false, 'mensagem' => $midia['mensagem']];
        }

        $dados['imagem_url_resolvida'] = $midia['imagem_capa'];
        $validacao = $this->validarDados($loja_id, $dados, true);
        if (!$validacao['valido']) {
            $this->limparUploadsRecentes($midia['arquivos_criados']);
            return ['sucesso' => false, 'mensagem' => $validacao['mensagem']];
        }
        $limpos = $validacao['dados'];

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare(
                "INSERT INTO {$this->tabela}
                    (loja_id, titulo, descricao, preco, estoque, imagem_url, youtube_url, categoria_id, fabricante_id)
                 VALUES
                    (:loja_id, :titulo, :descricao, :preco, :estoque, :imagem_url, :youtube_url, :categoria_id, :fabricante_id)"
            );
            $stmt->execute([
                ':loja_id' => $loja_id,
                ':titulo' => $limpos['titulo'],
                ':descricao' => $limpos['descricao'],
                ':preco' => $limpos['preco'],
                ':estoque' => $limpos['estoque'],
                ':imagem_url' => $limpos['imagem_url'],
                ':youtube_url' => $limpos['youtube_url'],
                ':categoria_id' => $limpos['categoria_id'],
                ':fabricante_id' => $limpos['fabricante_id'],
            ]);

            $jogoId = (int)$this->conn->lastInsertId();
            $this->sincronizarPlataformas($jogoId, $plataformas_ids);
            $this->sincronizarTelas($jogoId, $midia['telas_finais']);

            $this->conn->commit();
            return [
                'sucesso' => true,
                'jogo_id' => $jogoId,
                'mensagem' => "Jogo '{$limpos['titulo']}' cadastrado com sucesso.",
            ];
        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            $this->limparUploadsRecentes($midia['arquivos_criados']);
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                return ['sucesso' => false, 'mensagem' => "Já existe um jogo com o título '{$limpos['titulo']}' nesta loja."];
            }
            error_log("Erro ao criar jogo: " . $e->getMessage());
            return ['sucesso' => false, 'mensagem' => 'Erro interno ao cadastrar o jogo.'];
        }
    }

    public function atualizar(
        int $loja_id,
        int $jogo_id,
        array $dados,
        array $plataformas_ids = [],
        array $arquivos = []
    ): array {
        $existente = $this->buscarPorId($loja_id, $jogo_id);
        if ($existente === null) {
            return ['sucesso' => false, 'mensagem' => 'Jogo não encontrado nesta loja.'];
        }

        $midia = $this->processarMidiasFormulario($loja_id, $dados, $arquivos, $existente);
        if (!$midia['valido']) {
            return ['sucesso' => false, 'mensagem' => $midia['mensagem']];
        }

        $dados['imagem_url_resolvida'] = $midia['imagem_capa'];
        $validacao = $this->validarDados($loja_id, $dados, true);
        if (!$validacao['valido']) {
            $this->limparUploadsRecentes($midia['arquivos_criados']);
            return ['sucesso' => false, 'mensagem' => $validacao['mensagem']];
        }
        $limpos = $validacao['dados'];

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare(
                "UPDATE {$this->tabela}
                 SET titulo = :titulo,
                     descricao = :descricao,
                     preco = :preco,
                     estoque = :estoque,
                     imagem_url = :imagem_url,
                     youtube_url = :youtube_url,
                     categoria_id = :categoria_id,
                     fabricante_id = :fabricante_id
                 WHERE id = :id AND loja_id = :loja_id"
            );
            $stmt->execute([
                ':titulo' => $limpos['titulo'],
                ':descricao' => $limpos['descricao'],
                ':preco' => $limpos['preco'],
                ':estoque' => $limpos['estoque'],
                ':imagem_url' => $limpos['imagem_url'],
                ':youtube_url' => $limpos['youtube_url'],
                ':categoria_id' => $limpos['categoria_id'],
                ':fabricante_id' => $limpos['fabricante_id'],
                ':id' => $jogo_id,
                ':loja_id' => $loja_id,
            ]);

            $this->sincronizarPlataformas($jogo_id, $plataformas_ids);
            $this->sincronizarTelas($jogo_id, $midia['telas_finais']);

            $this->conn->commit();

            // Remove do disco arquivos locais antigos que foram substituídos
            foreach ($midia['arquivos_obsoletos'] as $obsoleto) {
                UploadImagem::removerSeUploadLocal($obsoleto);
            }

            return ['sucesso' => true, 'mensagem' => "Jogo '{$limpos['titulo']}' atualizado com sucesso."];
        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            $this->limparUploadsRecentes($midia['arquivos_criados']);
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                return ['sucesso' => false, 'mensagem' => "Já existe outro jogo com o título '{$limpos['titulo']}' nesta loja."];
            }
            error_log("Erro ao atualizar jogo: " . $e->getMessage());
            return ['sucesso' => false, 'mensagem' => 'Erro interno ao atualizar o jogo.'];
        }
    }

    public function ajustarEstoquePreco(int $loja_id, int $jogo_id, int $estoque, float $preco): array {
        if ($estoque < 0 || $preco < 0) {
            return ['sucesso' => false, 'mensagem' => 'Estoque e preço não podem ser negativos.'];
        }

        $stmt = $this->conn->prepare(
            "UPDATE {$this->tabela}
             SET estoque = :estoque, preco = :preco
             WHERE id = :id AND loja_id = :loja_id"
        );
        $stmt->execute([
            ':estoque' => $estoque,
            ':preco' => round($preco, 2),
            ':id' => $jogo_id,
            ':loja_id' => $loja_id,
        ]);

        if ($stmt->rowCount() === 0 && $this->buscarPorId($loja_id, $jogo_id) === null) {
            return ['sucesso' => false, 'mensagem' => 'Jogo não encontrado nesta loja.'];
        }

        return ['sucesso' => true, 'mensagem' => 'Estoque e preço atualizados com sucesso.'];
    }

    public function excluir(int $loja_id, int $jogo_id): array {
        $existente = $this->buscarPorId($loja_id, $jogo_id);
        if (!$existente) {
            return ['sucesso' => false, 'mensagem' => 'Jogo não encontrado nesta loja.'];
        }

        try {
            $stmt = $this->conn->prepare(
                "DELETE FROM {$this->tabela} WHERE id = :id AND loja_id = :loja_id"
            );
            $stmt->execute([
                ':id' => $jogo_id,
                ':loja_id' => $loja_id,
            ]);

            // Remove arquivos locais de imagem do jogo excluído
            UploadImagem::removerSeUploadLocal($existente['imagem_url'] ?? null);
            foreach (($existente['telas'] ?? []) as $urlTela) {
                UploadImagem::removerSeUploadLocal($urlTela);
            }

            return ['sucesso' => true, 'mensagem' => 'Jogo excluído com sucesso.'];
        } catch (PDOException $e) {
            return ['sucesso' => false, 'mensagem' => 'Não é possível excluir um jogo que já possui histórico em pedidos realizados.'];
        }
    }

    /**
     * Resolve upload ou URL da capa principal e das 4 telas opcionais do game.
     */
    private function processarMidiasFormulario(
        int $loja_id,
        array $dados,
        array $arquivos,
        ?array $existente
    ): array {
        $arquivosCriados = [];
        $arquivosObsoletos = [];

        // 1. Capa principal (upload tem prioridade sobre campo de URL/existente)
        $capaAtual = $existente['imagem_url'] ?? '';
        $capaDigitada = trim(strip_tags((string)($dados['imagem_url'] ?? '')));
        $capaFinal = $capaDigitada !== '' ? $capaDigitada : $capaAtual;

        $upCapa = UploadImagem::processarUpload($arquivos['imagem_capa'] ?? null, $loja_id, 'capa');
        if (!$upCapa['sucesso']) {
            return ['valido' => false, 'mensagem' => 'Imagem principal: ' . $upCapa['mensagem']];
        }
        if ($upCapa['enviado'] && $upCapa['caminho'] !== null) {
            $arquivosCriados[] = $upCapa['caminho'];
            if ($capaAtual !== '' && $capaAtual !== $upCapa['caminho']) {
                $arquivosObsoletos[] = $capaAtual;
            }
            $capaFinal = $upCapa['caminho'];
        } elseif ($capaDigitada !== '' && $capaAtual !== '' && $capaDigitada !== $capaAtual) {
            $arquivosObsoletos[] = $capaAtual;
        }

        // 2. Até 4 telas opcionais (slots 1..4)
        $telasExistentes = $existente['telas'] ?? [];
        $removerTelas = isset($dados['remover_tela']) && is_array($dados['remover_tela'])
            ? array_map('intval', $dados['remover_tela'])
            : [];
        $telasUrlsForm = isset($dados['telas_url']) && is_array($dados['telas_url']) ? $dados['telas_url'] : [];
        $telasFinais = [];

        for ($slot = 1; $slot <= 4; $slot++) {
            $anterior = $telasExistentes[$slot] ?? '';
            $marcadoRemover = in_array($slot, $removerTelas, true);
            $urlDigitada = trim(strip_tags((string)($telasUrlsForm[$slot] ?? '')));

            $upTela = UploadImagem::processarUpload($arquivos["tela_arquivo_{$slot}"] ?? null, $loja_id, "tela{$slot}");
            if (!$upTela['sucesso']) {
                $this->limparUploadsRecentes($arquivosCriados);
                return ['valido' => false, 'mensagem' => "Tela {$slot}: " . $upTela['mensagem']];
            }

            if ($upTela['enviado'] && $upTela['caminho'] !== null) {
                $arquivosCriados[] = $upTela['caminho'];
                if ($anterior !== '') {
                    $arquivosObsoletos[] = $anterior;
                }
                $telasFinais[$slot] = $upTela['caminho'];
            } elseif ($marcadoRemover) {
                if ($anterior !== '') {
                    $arquivosObsoletos[] = $anterior;
                }
            } elseif ($urlDigitada !== '') {
                if (!UploadImagem::validarUrlOuCaminhoLocal($urlDigitada)) {
                    $this->limparUploadsRecentes($arquivosCriados);
                    return ['valido' => false, 'mensagem' => "A URL informada para a Tela {$slot} é inválida."];
                }
                if ($anterior !== '' && $anterior !== $urlDigitada) {
                    $arquivosObsoletos[] = $anterior;
                }
                $telasFinais[$slot] = $urlDigitada;
            } elseif ($anterior !== '') {
                $telasFinais[$slot] = $anterior;
            }
        }

        return [
            'valido' => true,
            'imagem_capa' => $capaFinal,
            'telas_finais' => $telasFinais,
            'arquivos_criados' => $arquivosCriados,
            'arquivos_obsoletos' => $arquivosObsoletos,
        ];
    }

    private function validarDados(int $loja_id, array $dados, bool $exigirCapa = true): array {
        $titulo = trim(strip_tags((string)($dados['titulo'] ?? '')));
        $descricao = trim(strip_tags((string)($dados['descricao'] ?? '')));
        $imagemUrl = trim((string)($dados['imagem_url_resolvida'] ?? ($dados['imagem_url'] ?? '')));
        $youtubeUrl = trim(strip_tags((string)($dados['youtube_url'] ?? '')));
        $precoStr = str_replace(',', '.', trim((string)($dados['preco'] ?? '')));
        $estoque = filter_var($dados['estoque'] ?? 0, FILTER_VALIDATE_INT);
        $categoriaId = (int)($dados['categoria_id'] ?? 0);
        $fabricanteId = (int)($dados['fabricante_id'] ?? 0);

        if ($titulo === '') {
            return ['valido' => false, 'mensagem' => 'O título do jogo é obrigatório.'];
        }
        if (!is_numeric($precoStr) || (float)$precoStr < 0) {
            return ['valido' => false, 'mensagem' => 'Informe um preço válido (maior ou igual a zero).'];
        }
        if ($estoque === false || $estoque < 0) {
            return ['valido' => false, 'mensagem' => 'Informe uma quantidade de estoque válida (inteiro >= 0).'];
        }
        if ($categoriaId <= 0 || !$this->categoriaPertenceALoja($loja_id, $categoriaId)) {
            return ['valido' => false, 'mensagem' => 'Selecione uma categoria válida pertencente a esta loja.'];
        }
        if ($fabricanteId <= 0) {
            return ['valido' => false, 'mensagem' => 'Selecione um fabricante válido.'];
        }
        if ($exigirCapa && $imagemUrl === '') {
            return ['valido' => false, 'mensagem' => 'Inclua a imagem principal do jogo (via upload de arquivo ou URL).'];
        }
        if ($imagemUrl !== '' && !UploadImagem::validarUrlOuCaminhoLocal($imagemUrl)) {
            return ['valido' => false, 'mensagem' => 'A imagem principal informada não possui um caminho ou URL válida.'];
        }
        if ($youtubeUrl !== '' && self::extrairYoutubeId($youtubeUrl) === null) {
            return [
                'valido' => false,
                'mensagem' => 'Informe um link válido do YouTube para o gameplay (ex: https://www.youtube.com/watch?v=... ou https://youtu.be/...).',
            ];
        }

        return [
            'valido' => true,
            'dados' => [
                'titulo' => $titulo,
                'descricao' => $descricao !== '' ? $descricao : null,
                'preco' => round((float)$precoStr, 2),
                'estoque' => $estoque,
                'imagem_url' => $imagemUrl !== '' ? $imagemUrl : null,
                'youtube_url' => $youtubeUrl !== '' ? $youtubeUrl : null,
                'categoria_id' => $categoriaId,
                'fabricante_id' => $fabricanteId,
            ],
        ];
    }

    private function sincronizarPlataformas(int $jogo_id, array $plataformas_ids): void {
        $stmtDel = $this->conn->prepare("DELETE FROM jogos_plataforma WHERE jogo_id = :jogo_id");
        $stmtDel->execute([':jogo_id' => $jogo_id]);

        $idsUnicos = array_unique(array_filter(array_map('intval', $plataformas_ids), fn(int $id) => $id > 0));
        if (empty($idsUnicos)) {
            return;
        }

        $stmtIns = $this->conn->prepare(
            "INSERT INTO jogos_plataforma (jogo_id, plataforma_id) VALUES (:jogo_id, :plataforma_id)"
        );
        foreach ($idsUnicos as $platId) {
            $stmtIns->execute([
                ':jogo_id' => $jogo_id,
                ':plataforma_id' => $platId,
            ]);
        }
    }

    private function sincronizarTelas(int $jogo_id, array $telasFinais): void {
        $stmtDel = $this->conn->prepare("DELETE FROM jogos_imagens WHERE jogo_id = :jogo_id");
        $stmtDel->execute([':jogo_id' => $jogo_id]);

        if (empty($telasFinais)) {
            return;
        }

        $stmtIns = $this->conn->prepare(
            "INSERT INTO jogos_imagens (jogo_id, ordem, imagem_url) VALUES (:jogo_id, :ordem, :imagem_url)"
        );
        foreach ($telasFinais as $ordem => $url) {
            $ordemInt = (int)$ordem;
            if ($ordemInt >= 1 && $ordemInt <= 4 && trim((string)$url) !== '') {
                $stmtIns->execute([
                    ':jogo_id' => $jogo_id,
                    ':ordem' => $ordemInt,
                    ':imagem_url' => trim((string)$url),
                ]);
            }
        }
    }

    private function limparUploadsRecentes(array $caminhos): void {
        foreach ($caminhos as $c) {
            UploadImagem::removerSeUploadLocal($c);
        }
    }
}
