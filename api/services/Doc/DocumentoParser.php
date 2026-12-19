<?php

namespace Miguel\DespApi\services\Doc;

use RuntimeException;

class DocumentoParser
{
    private const ROTULOS_CRV = [
        'MARCA/MODELO', 'ANO FAB/ANO MOD', 'CAP/POT/TIPO', 'CATEGORIA',
        'COR PREDOMINANTE', 'COMBUSTIVEL', 'OBSERVACOES', 'ESPECIE/TIPO',
        'PLACA', 'PLACA ANT/UF', 'CHASSI', 'DATA', 'VIA', 'LOCAL',
    ];

    private const RE_LOGRADOURO =
        '/^(?:RUA|R\.|AV\.?|AVENIDA|ESTRADA|TRAVESSA|TV\.?|ROD\.?|RODOVIA|ALAMEDA|PRACA|PRAÇA|BECO|LARGO|LOTEAMENTO)\s+/u';

    private const RE_LIXO_CABECALHO =
        '/REPUBLICA|MINISTERIO|DETRAN|CERTIFICADO|COMBUSTIVEL|OBSERVACOES|DOCUMENTO|GUARDE|DIRETOR|FEDERATIVA/';

    public static function CrvParser(string $caminhoCRV): array
    {
        $linhas = self::PrepararLinhas(self::LerArquivo($caminhoCRV, 'CRV'));

        $carro = [
            'renavam' => '',
            'placa' => '',
            'chassi' => '',
            'chassiValido' => false,
            'chassiCorrigido' => false,
            'chassiCandidatos' => [],
            'marcaModelo' => '',
            'cor' => '',
            'anoFabricacao' => 0,
            'anoModelo' => 0
        ];

        $crv = [
            'numero' => '',
            'codigoSeguranca' => '',
            'dataEmissao' => '',
            'valorVendaEmCentavos' => 0,
            'ufDetran' => '',
            'observacoes' => '',
            'alienacaoFiduciaria' => false
        ];

        $comprador = [
            'nome' => '',
            'cpfCnpj' => '',
            'endereco' => '',
            'municipio' => ''
        ];

        $vendedor = ['nome' => ''];

        $idxNumero = $idxRenavam = $idxAno = $idxCpf = $idxMunicipio = null;

        foreach ($linhas as $i => $linha) 
        {
            if ($crv['numero'] === '' && preg_match('/^N[°º.]?\s*(\d{8,})$/u', $linha, $m)) 
            {
                $crv['numero'] = $m[1];
                $idxNumero = $i;
                continue;
            }
            if ($idxRenavam === null && preg_match('/^\d{9,11}$/', $linha)) 
            {
                $carro['renavam'] = $linha;
                $idxRenavam = $i;
                continue;
            }
            if (
                $carro['placa'] === '' &&
                preg_match('/^([A-Z]{3}\d[A-Z0-9]\d{2})(?:\s*\/\s*([A-Z]{2}))?$/', $linha, $m)
            ) 
            {
                $carro['placa'] = $m[1];
                $crv['ufDetran'] = $m[2] ?? '';
                continue;
            }

            if (
                $carro['chassi'] === '' &&
                preg_match('/^[A-Z0-9]{16,17}$/', $linha) &&
                preg_match('/\d/', $linha) &&
                preg_match('/[A-Z]/', $linha)
            ) 
            {
                $carro['chassi'] = strtr($linha, ['I' => '1', 'O' => '0', 'Q' => '0']);
                continue;
            }

            if ($idxAno === null && preg_match('/^(\d{4})\/(\d{4})$/', $linha, $m)) 
            {
                $carro['anoFabricacao'] = (int) $m[1];
                $carro['anoModelo'] = (int) $m[2];
                $idxAno = $i;
                continue;
            }

            // Cor
            if (
                $carro['cor'] === '' &&
                preg_match('/^(VERMELHA|PRETA|BRANCA|PRATA|CINZA|AZUL|VERDE|AMARELA|MARROM|BEGE|DOURADA|LARANJA|VINHO|ROSA|ROXA|FANTASIA)$/u', $linha)
            ) {
                $carro['cor'] = $linha;
                continue;
            }

            if (
                $idxCpf === null &&
                preg_match('/^(?:\d{3}\.?\s*\d{3}\.?\s*\d{3}\s*-\s*\d{2}|\d{2}\.?\d{3}\.?\d{3}\/\d{4}-\d{2})$/', $linha)
            ) {
                $comprador['cpfCnpj'] = self::FormatarDocumento($linha);
                $idxCpf = $i;
                continue;
            }

            // Data de emissão (dd/mm/aa ou dd/mm/aaaa)
            if ($crv['dataEmissao'] === '' && preg_match('/^(\d{2})\/(\d{2})\/(\d{2}|\d{4})$/', $linha, $m)) 
            {
                $ano = strlen($m[3]) === 2 ? ((int) $m[3] < 70 ? "20{$m[3]}" : "19{$m[3]}") : $m[3];
                $crv['dataEmissao'] = "{$m[1]}/{$m[2]}/{$ano}";
                continue;
            }

            // UF do Detran pelo cabeçalho, caso a placa não tenha trazido
            if ($crv['ufDetran'] === '' && preg_match('/^DETRAN\s*[\/-]?\s*([A-Z]{2})$/', $linha, $m)) 
            {
                $crv['ufDetran'] = $m[1];
            }
        }

        if ($carro['chassi'] !== '') 
        {
            $r = self::ResolverChassi($carro['chassi'], $carro['anoModelo'], $carro['anoFabricacao']);
            $carro['chassi'] = $r['chassi'];
            $carro['chassiValido'] = $r['valido'];
            $carro['chassiCorrigido'] = $r['corrigido'];
            $carro['chassiCandidatos'] = $r['candidatos'];
        }

        // Código de segurança: número curto logo abaixo do Nº do CRV (suposição do layout RS)
        if ($idxNumero !== null && preg_match('/^\d{6,8}$/', $linhas[$idxNumero + 1] ?? '')) 
        {
            $crv['codigoSeguranca'] = $linhas[$idxNumero + 1];
        }

        $candidato = $idxAno !== null ? ($linhas[$idxAno - 1] ?? '') : '';
        if (
            $candidato === '' || self::EhRotulo($candidato) 
            || !preg_match('/\p{L}/u', $candidato)
        ) {
            $candidato = self::PrimeiroValorApos($linhas, 'MARCA/MODELO', 4);
        }
        // "I/" = importado; "TYPE/" é o OCR lendo "I/"
        $carro['marcaModelo'] = trim(preg_replace('/^(?:TYPE|I)\//u', '', $candidato));

        // Pessoas
        $total = count($linhas);

        if ($idxRenavam !== null) 
        {
            $prox = $linhas[$idxRenavam + 1] ?? '';
            if (self::PareceNome($prox)) 
            {
                $comprador['nome'] = $prox;
            }

            for ($j = $idxRenavam + 1; $j <= $idxRenavam + 6 && $j < $total; $j++) 
            {
                if (preg_match(self::RE_LOGRADOURO, $linhas[$j])) 
                {
                    $comprador['endereco'] = $linhas[$j];
                    $depois = $linhas[$j + 1] ?? '';
                    if (self::PareceNome($depois)) 
                    {
                        $comprador['municipio'] = $depois;
                        $idxMunicipio = $j + 1;
                    }
                    break;
                }
            }

            $inicio = $idxCpf ?? $idxMunicipio ?? $idxRenavam;
            for ($j = $inicio + 1; $j <= $inicio + 3 && $j < $total; $j++) 
            {
                if (self::PareceNome($linhas[$j]) && $linhas[$j] !== $comprador['nome']) 
                {
                    $vendedor['nome'] = $linhas[$j];
                    break;
                }
            }
        } 
        
        else 
        {
            $nomes = [];
            foreach ($linhas as $linha) 
            {
                if (
                    self::PareceNome($linha) &&
                    str_contains($linha, ' ') &&
                    !preg_match(self::RE_LIXO_CABECALHO, self::SemAcento($linha))
                ) 
                {
                    $nomes[] = $linha;
                }
            }

            $comprador['nome'] = $nomes[0] ?? '';
            $vendedor['nome'] = $nomes[1] ?? '';
        }

        foreach ($linhas as $i => $linha) {
            if (self::SemAcento($linha) !== 'OBSERVACOES') 
            {
                continue;
            }
            $obs = [];
            for ($j = $i + 1; $j <= $i + 4 && $j < $total; $j++)
            {
                if (preg_match('/^(?:DOCUMENTO V|GUARDE|DATA$|DIRETOR)/u', self::SemAcento($linhas[$j]))) 
                {
                    break;
                }
                $obs[] = $linhas[$j];
            }
            $crv['observacoes'] = implode(' ', $obs);
            $crv['alienacaoFiduciaria'] = (bool) preg_match('/\bAL\.?\s*FID|ALIENA/u', $crv['observacoes']);
            break;
        }

        return [
            'comprador' => $comprador,
            'vendedor' => $vendedor,
            'carro' => $carro,
            'crv' => $crv,
            'incongruencias' => self::ValidarCrv($comprador, $vendedor, $carro, $crv)
        ];
    }

    public static function DutParser(string $caminhoDUT): array
    {
        $texto = self::LerArquivo($caminhoDUT, 'DUT');
        $texto = preg_replace('/\r\n|\r/', "\n", $texto);
        $texto = preg_replace('/[ \t]+/', ' ', $texto);

        $comprador = [
            'nome' => '',
            'rg' => '',
            'cpfCnpj' => '',
            'endereco' => '',
            'localData' => ''
        ];

        $vendedor = ['nome' => ''];

        $crv = [
            'valorVendaEmCentavos' => 0,
            'ufDetran' => ''
        ];

        $cartorio = [
            'tabelionato' => '',
            'tabeliao' => '',
            'escrevente' => '',
            'reconhecimentoFirma' => [
                'autenticas' => false,
                'selo' => '',
                'data' => '',
                'hora' => ''
            ],
            'autenticacaoCopia' => [
                'selo' => '',
                'data' => '',
                'hora' => ''
            ]
        ];

        // ---- VALOR -------------------------------------------------------
        if (preg_match('/VALOR\s*(?:R\s*[$S5]\s*)?([\d.]+,\d{2})/iu', $texto, $m)) {
            $crv['valorVendaEmCentavos'] = (int) str_replace(['.', ','], '', $m[1]);
        }

        // ---- COMPRADOR ---------------------------------------------------
        // Bloco entre "NOME DO COMPRADOR" e "LOCAL E DATA": o resto é buscado só aqui dentro.
        $bloco = '';
        if (preg_match('/NOME\s+DO\s+COMPRADOR\s*:?(.*?)LOCAL\s+E\s+DATA/isu', $texto, $m)) {
            $bloco = $m[1];
        }

        if ($bloco !== '') {
            // nome (pode quebrar em 2 linhas) até o "RG"
            if (preg_match('/^(.*?)\bRG\b/isu', $bloco, $m)) {
                $comprador['nome'] = self::NormalizarEspacos($m[1]);
            }

            // RG até o "CPF/CNPJ" (funciona mesmo se o OCR colar os dois)
            if (preg_match('/\bRG\s*:?\s*([\dA-Z.\-\/]+?)\s*(?:CPF|CNPJ)/iu', $bloco, $m)) {
                $comprador['rg'] = trim($m[1]);
            }

            if (preg_match('/CPF\s*\/?\s*CNPJ\s*:?\s*([\d.\/\- ]+)/iu', $bloco, $m)) {
                $comprador['cpfCnpj'] = self::FormatarDocumento($m[1]);
            }

            if (preg_match('/ENDERE[CÇ]O\s*:?\s*(.*)$/isu', $bloco, $m)) {
                $comprador['endereco'] = self::NormalizarEspacos($m[1]);
            }
        }

        if (preg_match('/LOCAL\s+E\s+DATA\s*:?\s*(.*?)\s*ASSINATURA\s+DO\s+PROPRIET/isu', $texto, $m)) {
            $comprador['localData'] = self::NormalizarEspacos($m[1]);
        }

        // ---- VENDEDOR ----------------------------------------------------
        // "firmas de ROBERTO MANTOVANI E GILBERTO GOMES DA SILVEIRA, rubricadas"
        // Remove o nome do comprador (qualquer ordem) e sobra o do vendedor.
        if (preg_match('/firmas\s+de\s+(.+?)\s*,\s*(?:rubricadas|indicadas)/isu', $texto, $m)) {
            $nomes = self::NormalizarEspacos($m[1]);

            if ($comprador['nome'] !== '' && ($pos = mb_stripos($nomes, $comprador['nome'])) !== false) {
                $nomes = mb_substr($nomes, 0, $pos) . ' ' . mb_substr($nomes, $pos + mb_strlen($comprador['nome']));
                $nomes = self::NormalizarEspacos($nomes);
                $nomes = preg_replace('/^E\s+|\s+E$/u', '', $nomes);
                $vendedor['nome'] = trim($nomes);
            } else {
                // Sem nome do comprador: separa no " E " em maiúsculas (não pega "e" minúsculo de nome)
                $partes = preg_split('/\sE\s/u', $nomes, 2);
                $vendedor['nome'] = trim($partes[0]);
            }
        }

        // ---- CARTÓRIO ----------------------------------------------------
        if (preg_match('/(\d+\s*[º°]?\s*TABELIONATO\s+DE)[ \t]*\n?[ \t]*(\p{L}[\p{L} ]*)/iu', $texto, $m)) {
            $cartorio['tabelionato'] = self::NormalizarEspacos("{$m[1]} {$m[2]}");
        }

        // Nome = linha imediatamente acima do cargo
        if (preg_match('/^[ ]*([^\n]+?)[ ]*\n[ ]*TABELI[ÃA]O\s+DESIGNADO/miu', $texto, $m)) {
            $cartorio['tabeliao'] = trim($m[1]);
        }

        if (preg_match('/^[ ]*([^\n]+?)[ ]*\n[ ]*Escr[ie]vente\s+Autorizado/miu', $texto, $m)) {
            $cartorio['escrevente'] = trim($m[1]);
        }

        // Divide o texto em duas seções para que cada selo/data/hora vá para o lugar certo
        $secRec = '';
        if (preg_match('/Reconhe[cç]o.*?(?=AUTENTICA[CÇ][AÃ]O|AUTENTICO\s+a\s+presente|$)/isu', $texto, $m)) {
            $secRec = $m[0];
        }

        $secAut = '';
        if (preg_match('/AUTENTICO\s+a\s+presente.*$/isu', $texto, $m)) {
            $secAut = $m[0];
        }

        if ($secRec !== '') {
            $cartorio['reconhecimentoFirma']['autenticas'] =
                (bool) preg_match('/Reconhe[cç]o\s+AUT[EÊ]NTICAS/iu', $secRec);

            if (preg_match('/Selo\s*:?\s*(\d[\d.]*\d(?:\s*a\s*\d+)?)/iu', $secRec, $m)) {
                $cartorio['reconhecimentoFirma']['selo'] = self::NormalizarEspacos($m[1]);
            }

            [$data, $hora] = self::ExtrairDataHoraCartorio($secRec);
            $cartorio['reconhecimentoFirma']['data'] = $data;
            $cartorio['reconhecimentoFirma']['hora'] = $hora;
        }

        if ($secAut !== '') {
            if (preg_match('/Selo\s*:?\s*(\d[\d.]*\d)/iu', $secAut, $m)) {
                $cartorio['autenticacaoCopia']['selo'] = $m[1];
            }

            [$data, $hora] = self::ExtrairDataHoraCartorio($secAut);
            $cartorio['autenticacaoCopia']['data'] = $data;
            $cartorio['autenticacaoCopia']['hora'] = $hora;
        }

        return [
            'comprador' => $comprador,
            'vendedor' => $vendedor,
            'carro' => [],
            'crv' => $crv,
            'cartorio' => $cartorio,
            'incongruencias' => self::ValidarDut($comprador, $vendedor, $crv, $cartorio)
        ];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Lê "Canoas, segunda-feira, 30 de novembro de 2026 ... 18:38:00" e devolve
     * [data por extenso, hora]. Exige o dia da semana para não confundir com o
     * "Canoas, 30 NOVEMBRO, 2026" escrito à mão pelo comprador.
     */
    private static function ExtrairDataHoraCartorio(string $secao): array
    {
        if (preg_match(
            '/\p{L}[\p{L} ]*,\s*(?:\p{L}+-feira|s[áa]bado|domingo)\s*,\s*(\d{1,2}\s+de\s+\p{L}+\s+de\s+\d{4}).{0,150}?(\d{2}:\d{2}:\d{2})/isu',
            $secao,
            $m
        )) {
            return [self::NormalizarEspacos($m[1]), $m[2]];
        }

        return ['', ''];
    }

    // ------------------------------------------------------------------
    // Chassi
    // ------------------------------------------------------------------

    /**
     * Valida o chassi e, só quando é seguro, corrige confusões típicas de OCR.
     *
     * "Válido" aqui = 17 caracteres, sem I/O/Q, e 10ª posição coerente com o ano
     * modelo/fabricação (ISO 3779 / NBR 6066). Isso detecta lixo de OCR, mas NÃO prova
     * que o chassi é o do veículo.
     *
     * Regras de segurança:
     *  - se tem 16 caracteres (perdeu um), NÃO inventa: testar todas as posições gera
     *    centenas de chassis "válidos" e não há como saber qual é o certo;
     *  - só troca caracteres (B/8, 0/D, S/5, Z/2, G/6) se sobrar EXATAMENTE 1 candidato
     *    coerente; com 2+ devolve a lista em 'candidatos' para revisão humana.
     */
    private static function ResolverChassi(string $lido, int $anoModelo, int $anoFab): array
    {
        $anos = array_values(array_filter([
            self::CodigoAnoChassi($anoModelo),
            self::CodigoAnoChassi($anoFab),
        ]));

        $res = ['chassi' => $lido, 'valido' => false, 'corrigido' => false, 'candidatos' => []];

        if (strlen($lido) !== 17) {
            return $res;
        }

        if (self::ChassiConsistente($lido, $anos)) {
            $res['valido'] = true;
            return $res;
        }

        $ok = array_values(array_filter(
            self::VariantesOcr($lido),
            fn($c) => self::ChassiConsistente($c, $anos)
        ));

        $res['candidatos'] = array_slice($ok, 0, 10);

        if (count($ok) === 1) {
            $res['chassi'] = $ok[0];
            $res['valido'] = true;
            $res['corrigido'] = true;
        }

        return $res;
    }

    private static function ChassiConsistente(string $chassi, array $codigosAno): bool
    {
        if (!preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $chassi)) {
            return false;
        }

        return $codigosAno === [] || in_array($chassi[9], $codigosAno, true);
    }

    /** Código da 10ª posição do chassi para o ano (ciclo de 30 anos: 2010=A, 2011=B ... 2026=T). */
    private static function CodigoAnoChassi(int $ano): string
    {
        if ($ano < 1980) {
            return '';
        }

        return 'ABCDEFGHJKLMNPRSTVWXY123456789'[($ano - 1980) % 30];
    }

    /** Variantes trocando até $maxTrocas caracteres por sósias de OCR. */
    private static function VariantesOcr(string $chassi, int $maxTrocas = 2): array
    {
        $mapa = ['B' => '8', '8' => 'B', '0' => 'D', 'D' => '0', 'S' => '5', '5' => 'S',
                 'Z' => '2', '2' => 'Z', 'G' => '6', '6' => 'G'];

        $posicoes = [];
        foreach (str_split($chassi) as $i => $c) {
            if (isset($mapa[$c])) {
                $posicoes[] = $i;
            }
        }

        $resultado = [$chassi => true];

        $gerar = function (int $de, string $atual, int $trocas) use (&$gerar, &$resultado, $posicoes, $mapa, $maxTrocas) {
            if ($trocas >= $maxTrocas) {
                return;
            }
            for ($k = $de; $k < count($posicoes); $k++) {
                $p = $posicoes[$k];
                $novo = $atual;
                $novo[$p] = $mapa[$atual[$p]];
                $resultado[$novo] = true;
                $gerar($k + 1, $novo, $trocas + 1);
            }
        };
        $gerar(0, $chassi, 0);

        return array_map('strval', array_keys($resultado));
    }

    // ------------------------------------------------------------------
    // Incongruências (o que o usuário precisa revisar)
    // ------------------------------------------------------------------
    //
    // Cada item: ['documento', 'campo', 'valor', 'gravidade', 'motivo'] (+ 'sugestoes' quando houver)
    //   gravidade 'erro'  = não encontrado ou inválido: precisa ser preenchido/corrigido
    //   gravidade 'aviso' = encontrado, mas merece conferência

    /**
     * Junta as incongruências dos dois documentos e acrescenta as de cruzamento entre eles.
     * Use com o retorno de CrvParser() e DutParser().
     */
    public static function CruzarDocumentos(array $crv, array $dut): array
    {
        $lista = array_merge($crv['incongruencias'] ?? [], $dut['incongruencias'] ?? []);

        // Quem vende no ATPV tem que ser o titular (comprador) do CRV.
        // O selo do cartório costuma abreviar o nome, então basta um conter o outro.
        $titularCrv = $crv['comprador']['nome'] ?? '';
        $vendedorAtpv = $dut['vendedor']['nome'] ?? '';

        if ($titularCrv !== '' && $vendedorAtpv !== '') {
            $a = self::TokensNome($titularCrv);
            $b = self::TokensNome($vendedorAtpv);

            if (array_diff($b, $a) !== [] && array_diff($a, $b) !== []) {
                $lista[] = [
                    'documento' => 'CRV x ATPV',
                    'campo' => 'vendedor.nome',
                    'valor' => ['crv' => $titularCrv, 'atpv' => $vendedorAtpv],
                    'gravidade' => 'erro',
                    'motivo' => 'O vendedor do ATPV não confere com o titular do CRV.',
                ];
            }
        }

        return $lista;
    }

    private static function ValidarCrv(array $comprador, array $vendedor, array $carro, array $crv): array
    {
        $l = [];
        $add = function (string $campo, $valor, string $gravidade, string $motivo, array $sugestoes = []) use (&$l) {
            $item = ['documento' => 'CRV', 'campo' => $campo, 'valor' => $valor, 'gravidade' => $gravidade, 'motivo' => $motivo];
            if ($sugestoes !== []) {
                $item['sugestoes'] = $sugestoes;
            }
            $l[] = $item;
        };

        // Nº do CRV / código de segurança
        if ($crv['numero'] === '') {
            $add('crv.numero', '', 'erro', 'Número do CRV não encontrado.');
        }
        if ($crv['codigoSeguranca'] === '') {
            $add('crv.codigoSeguranca', '', 'aviso', 'Código de segurança não encontrado.');
        }
        if ($crv['dataEmissao'] === '') {
            $add('crv.dataEmissao', '', 'aviso', 'Data de emissão não encontrada.');
        }
        if ($crv['ufDetran'] === '') {
            $add('crv.ufDetran', '', 'aviso', 'UF do Detran não encontrada.');
        }

        // Renavam
        if ($carro['renavam'] === '') {
            $add('carro.renavam', '', 'erro', 'Renavam não encontrado.');
        } elseif (!self::RenavamValido($carro['renavam'])) {
            $add(
                'carro.renavam',
                $carro['renavam'],
                'erro',
                strlen($carro['renavam']) < 11
                    ? 'Renavam com ' . strlen($carro['renavam']) . ' dígitos e dígito verificador inválido (provável dígito perdido no OCR).'
                    : 'Dígito verificador do Renavam inválido (provável erro de OCR).'
            );
        }

        // Placa
        if ($carro['placa'] === '') {
            $add('carro.placa', '', 'erro', 'Placa não encontrada.');
        }

        // Chassi
        if ($carro['chassi'] === '') {
            $add('carro.chassi', '', 'erro', 'Chassi não encontrado.');
        } elseif ($carro['chassiCorrigido']) {
            $add('carro.chassi', $carro['chassi'], 'aviso', 'Chassi corrigido automaticamente (troca de caracteres do OCR). Confirme com o documento.');
        } elseif (!$carro['chassiValido']) {
            $motivo = strlen($carro['chassi']) !== 17
                ? 'Chassi lido com ' . strlen($carro['chassi']) . ' caracteres (esperado 17): provável caractere perdido no OCR.'
                : 'Chassi inconsistente: caracteres inválidos ou 10ª posição não bate com o ano do veículo.';
            $add('carro.chassi', $carro['chassi'], 'erro', $motivo, $carro['chassiCandidatos']);
        }

        // Dados do veículo
        if ($carro['marcaModelo'] === '') {
            $add('carro.marcaModelo', '', 'erro', 'Marca/modelo não encontrado.');
        }
        if ($carro['cor'] === '') {
            $add('carro.cor', '', 'aviso', 'Cor não encontrada.');
        }
        if ($carro['anoFabricacao'] === 0 || $carro['anoModelo'] === 0) {
            $add('carro.anoFabricacao', '', 'erro', 'Ano de fabricação/modelo não encontrado.');
        } elseif ($carro['anoModelo'] < $carro['anoFabricacao'] || $carro['anoModelo'] - $carro['anoFabricacao'] > 1) {
            $add(
                'carro.anoModelo',
                "{$carro['anoFabricacao']}/{$carro['anoModelo']}",
                'aviso',
                'Ano modelo incoerente com o ano de fabricação.'
            );
        }

        // Comprador (titular no CRV)
        if ($comprador['nome'] === '') {
            $add('comprador.nome', '', 'erro', 'Nome do comprador não encontrado.');
        }
        if ($comprador['cpfCnpj'] === '') {
            $add('comprador.cpfCnpj', '', 'erro', 'CPF/CNPJ do comprador não encontrado.');
        } elseif (!self::CpfCnpjValido($comprador['cpfCnpj'])) {
            $add('comprador.cpfCnpj', $comprador['cpfCnpj'], 'erro', 'CPF/CNPJ com dígito verificador inválido (provável erro de OCR).');
        }
        if ($comprador['endereco'] === '') {
            $add('comprador.endereco', '', 'aviso', 'Endereço do comprador não encontrado.');
        }
        if ($comprador['municipio'] === '') {
            $add('comprador.municipio', '', 'aviso', 'Município do comprador não encontrado.');
        }

        // Vendedor
        if ($vendedor['nome'] === '') {
            $add('vendedor.nome', '', 'erro', 'Nome do vendedor não encontrado.');
        }

        // Gravame
        if ($crv['alienacaoFiduciaria']) {
            $add('crv.observacoes', $crv['observacoes'], 'aviso', 'Alienação fiduciária: é preciso baixa do gravame antes da transferência.');
        }

        return $l;
    }

    private static function ValidarDut(array $comprador, array $vendedor, array $crv, array $cartorio): array
    {
        $l = [];
        $add = function (string $campo, $valor, string $gravidade, string $motivo) use (&$l) {
            $l[] = ['documento' => 'ATPV', 'campo' => $campo, 'valor' => $valor, 'gravidade' => $gravidade, 'motivo' => $motivo];
        };

        if ($crv['valorVendaEmCentavos'] <= 0) {
            $add('crv.valorVendaEmCentavos', 0, 'erro', 'Valor da venda não encontrado.');
        }

        if ($comprador['nome'] === '') {
            $add('comprador.nome', '', 'erro', 'Nome do comprador não encontrado.');
        }
        if ($comprador['rg'] === '') {
            $add('comprador.rg', '', 'erro', 'RG do comprador não encontrado.');
        }
        if ($comprador['cpfCnpj'] === '') {
            $add('comprador.cpfCnpj', '', 'erro', 'CPF/CNPJ do comprador não encontrado.');
        } elseif (!self::CpfCnpjValido($comprador['cpfCnpj'])) {
            $add('comprador.cpfCnpj', $comprador['cpfCnpj'], 'erro', 'CPF/CNPJ com dígito verificador inválido (provável erro de OCR ou de preenchimento).');
        }
        if ($comprador['endereco'] === '') {
            $add('comprador.endereco', '', 'erro', 'Endereço do comprador não encontrado.');
        }
        if ($comprador['localData'] === '') {
            $add('comprador.localData', '', 'aviso', 'Local e data não encontrados.');
        }

        if ($vendedor['nome'] === '') {
            $add('vendedor.nome', '', 'erro', 'Nome do vendedor não encontrado no reconhecimento de firma.');
        }

        // Cartório
        if ($cartorio['tabelionato'] === '') {
            $add('cartorio.tabelionato', '', 'aviso', 'Tabelionato não encontrado.');
        }
        if ($cartorio['tabeliao'] === '') {
            $add('cartorio.tabeliao', '', 'aviso', 'Tabelião não encontrado.');
        }
        if ($cartorio['escrevente'] === '') {
            $add('cartorio.escrevente', '', 'aviso', 'Escrevente não encontrado.');
        }

        $rec = $cartorio['reconhecimentoFirma'];
        if (!$rec['autenticas']) {
            $add('cartorio.reconhecimentoFirma.autenticas', false, 'erro', 'Reconhecimento de firma por autenticidade não encontrado (obrigatório no ATPV).');
        }
        if ($rec['selo'] === '') {
            $add('cartorio.reconhecimentoFirma.selo', '', 'erro', 'Selo do reconhecimento de firma não encontrado.');
        }
        if ($rec['data'] === '' || $rec['hora'] === '') {
            $add('cartorio.reconhecimentoFirma.data', trim("{$rec['data']} {$rec['hora']}"), 'aviso', 'Data/hora do reconhecimento de firma não encontrada.');
        }

        $aut = $cartorio['autenticacaoCopia'];
        if ($aut['selo'] === '') {
            $add('cartorio.autenticacaoCopia.selo', '', 'aviso', 'Selo da autenticação da cópia não encontrado.');
        }
        if ($aut['data'] === '' || $aut['hora'] === '') {
            $add('cartorio.autenticacaoCopia.data', trim("{$aut['data']} {$aut['hora']}"), 'aviso', 'Data/hora da autenticação da cópia não encontrada.');
        }

        return $l;
    }

    private static function TokensNome(string $nome): array
    {
        $nome = self::SemAcento(mb_strtoupper($nome, 'UTF-8'));
        $tokens = preg_split('/\s+/u', trim($nome)) ?: [];

        // ignora partículas
        return array_values(array_diff($tokens, ['DE', 'DA', 'DO', 'DAS', 'DOS', 'E', '']));
    }

    /** Dígito verificador do Renavam (aceita 9-10 dígitos completando com zeros à esquerda). */
    private static function RenavamValido(string $renavam): bool
    {
        if (!preg_match('/^\d{9,11}$/', $renavam)) {
            return false;
        }

        $r = str_pad($renavam, 11, '0', STR_PAD_LEFT);
        $pesos = [3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $soma = 0;

        for ($i = 0; $i < 10; $i++) {
            $soma += (int) $r[$i] * $pesos[$i];
        }

        $dv = ($soma * 10) % 11;
        if ($dv === 10) {
            $dv = 0;
        }

        return $dv === (int) $r[10];
    }

    private static function CpfCnpjValido(string $valor): bool
    {
        $d = preg_replace('/\D/', '', $valor);

        if (strlen($d) === 11) {
            if (preg_match('/^(\d)\1{10}$/', $d)) {
                return false;
            }
            for ($t = 9; $t < 11; $t++) {
                $soma = 0;
                for ($c = 0; $c < $t; $c++) {
                    $soma += (int) $d[$c] * (($t + 1) - $c);
                }
                if ((int) $d[$t] !== (((10 * $soma) % 11) % 10)) {
                    return false;
                }
            }
            return true;
        }

        if (strlen($d) === 14) {
            $base = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            for ($t = 12; $t < 14; $t++) {
                $pesos = $t === 12 ? $base : array_merge([6], $base);
                $soma = 0;
                for ($c = 0; $c < $t; $c++) {
                    $soma += (int) $d[$c] * $pesos[$c];
                }
                $r = $soma % 11;
                if ((int) $d[$t] !== ($r < 2 ? 0 : 11 - $r)) {
                    return false;
                }
            }
            return true;
        }

        return false;
    }

    // ------------------------------------------------------------------
    // Limpeza do arquivo (rodar ANTES de CrvParser / DutParser)
    // ------------------------------------------------------------------

    /**
     * Remove do PRÓPRIO ARQUIVO (sobrescreve) o que não serve para o parser:
     * texto legal fixo, cabeçalhos institucionais, endereço/telefone de cartório,
     * emolumentos, protocolos, lixo de OCR etc.
     *
     * Não remove nada que os parsers usam como âncora (rótulos, selos, datas/horas,
     * "ASSINATURA DO PROPRIETÁRIO", "DOCUMENTO VÁLIDO...", "DETRAN RS", etc.).
     * É idempotente: rodar duas vezes dá o mesmo resultado.
     *
     * @param string $tipo 'crv' ou 'dut'
     */
    public static function LimparArquivo(string $caminho, string $tipo): void
    {
        $tipo = strtolower($tipo);

        if (!in_array($tipo, ['crv', 'dut'], true)) {
            throw new \InvalidArgumentException("Tipo de documento inválido: {$tipo}");
        }

        $original = self::LerArquivo($caminho, strtoupper($tipo));
        $limpo = self::LimparTexto($original, $tipo);

        if ($limpo === '') {
            throw new RuntimeException("A limpeza deixaria o {$tipo} vazio; arquivo mantido como estava.");
        }

        if ($limpo === $original) {
            return;
        }

        // Grava em arquivo temporário e troca (não deixa o arquivo pela metade se falhar)
        $tmp = tempnam(dirname($caminho), 'lmp');

        if ($tmp === false || file_put_contents($tmp, $limpo, LOCK_EX) === false) {
            if ($tmp !== false) {
                @unlink($tmp);
            }
            throw new RuntimeException("Não foi possível gravar o {$tipo} limpo.");
        }

        @chmod($tmp, (fileperms($caminho) ?: 0644) & 0777);

        if (!rename($tmp, $caminho)) {
            @unlink($tmp);
            throw new RuntimeException("Não foi possível substituir o arquivo do {$tipo}.");
        }
    }

    private static function LimparTexto(string $t, string $tipo): string
    {
        // Codificação, quebras de linha e caracteres invisíveis
        if (!mb_check_encoding($t, 'UTF-8')) {
            $t = mb_convert_encoding($t, 'UTF-8', 'ISO-8859-1');
        }
        $t = preg_replace('/^\xEF\xBB\xBF/', '', $t) ?? $t;
        $t = self::Sub('/\r\n|\r/', "\n", $t);
        $t = self::Sub('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $t);
        $t = self::Sub('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $t);
        $t = self::NormalizarLinhas($t);

        $padroes = $tipo === 'dut'
            ? [
                // Título + "AUTORIZO O DEPARTAMENTO... TRANSFERIR O REGISTRO DESTE VEÍCULO, PARA:"
                '/AUTORIZA[CÇ][AÃ]O\s+PARA\s+TRANSFER[ÊE]NCIA.{0,400}?PARA\s*:\s*/isu',
                // Itens a), b), c) impressos no formulário
                '/^a\)\s*O\s+vendedor\s+tem.{0,900}?POR\s+AUTENTICIDADE\.?[ \t]*\n?/imsu',
                // Lado do comprador (o parser usa só o bloco NOME DO COMPRADOR..LOCAL E DATA)
                '/^DE\s+ACORDO\s*:?[^\n]*\n?/imu',
                '/^ASSINATURA\s+DO\s+COMPRADOR[ \t]*\n?/imu',
                // Rótulo do reconhecimento de firma
                '/^RECONHECIMENTO\s+DE\s+FIRMA\s+DO\s+PROPRI[^\n]*\n?/imu',
                '/^CONFORME\s+ART\.?\s*369[^\n]*\n?/imu',
            ]
            : [
                // Cabeçalho institucional e textos fixos do CRV
                '/^(?:REP[ÚU]BLICA\s+FEDERATIVA\s+DO\s+BRASIL|MINIST[ÉE]RIO\s+D[AOS]+\s+[^\n]+|CERTIFICADO\s+DE\s+REGISTRO\s+DE\s+VE[ÍI]CULO|GUARDE\s+EM\s+LOCAL\s+SEGURO)[ \t]*\n?/imu',
                // Carimbo de autenticação do cartório (do nome do tabelião até "Escrevente Autorizado")
                '/^[^\n]*\n(?:\d+\s*[º°]\s*)?TABELI[^\n]*\n.*?Escr[ie]vente\s+Autorizado[^\n]*\n?/imsu',
            ];

        // Ruído comum aos dois documentos
        $padroes = array_merge($padroes, [
            '/^[^\n]*V[áa]lido\s+somente\s+com[^\n]*\n?/imu',                 // "Válido somente com ..."
            '/^[^\n]*\bFone\b[^\n]*\n?/imu',                                   // endereço/telefone do cartório
            '/Emol\s*:?\s*R\$\s*[\d.,]+\s*\+\s*Selo\s+digital\s*:?\s*R\$\s*[\d.,]+\.?/iu', // emolumentos (mantém a hora)
            '/^[ \t]*EM\s+TESTEMUNHO(?:\s+(?:DA|VERDADE)\b){0,2}[ \t]*\n?/imu',
            '/^[^\p{L}\p{N}\n]+$/mu',                                          // linhas só de símbolos (lixo de QR/OCR)
        ]);

        foreach ($padroes as $padrao) {
            $t = self::Sub($padrao, '', $t);
        }

        // Nº de protocolo colado depois da hora (mantém a hora)
        $t = self::Sub('/(\d{2}:\d{2}:\d{2})[ \t]+\d{6,8}\b/u', '$1', $t);

        $t = self::NormalizarLinhas($t);

        return $t === '' ? '' : $t . "\n";
    }

    /** Espaços únicos, sem espaço nas pontas das linhas, sem linhas em branco, sem bordas. */
    private static function NormalizarLinhas(string $t): string
    {
        $t = self::Sub('/[ \t]+/u', ' ', $t);
        $t = self::Sub('/ ?\n ?/', "\n", $t);
        $t = self::Sub('/\n{2,}/', "\n", $t);

        return trim($t);
    }

    /** preg_replace que, se o PCRE falhar (limite de backtracking), devolve o texto sem alterar. */
    private static function Sub(string $padrao, string $troca, string $texto): string
    {
        return preg_replace($padrao, $troca, $texto) ?? $texto;
    }

    private static function LerArquivo(string $caminho, string $nome): string
    {
        $texto = is_file($caminho) ? @file_get_contents($caminho) : false;

        if ($texto === false) {
            throw new RuntimeException("Não foi possível ler o {$nome}.");
        }

        return $texto;
    }

    private static function PrepararLinhas(string $texto): array
    {
        $texto = mb_strtoupper($texto, 'UTF-8');

        $linhas = array_map(
            fn($l) => trim(preg_replace('/[ \t]+/u', ' ', $l)),
            preg_split('/\R/u', $texto) ?: []
        );

        return array_values(array_filter($linhas, fn($l) => $l !== ''));
    }

    private static function NormalizarEspacos(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    private static function SemAcento(string $s): string
    {
        return strtr($s, [
            'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A',
            'É' => 'E', 'Ê' => 'E', 'Í' => 'I',
            'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O',
            'Ú' => 'U', 'Ç' => 'C',
        ]);
    }

    private static function EhRotulo(string $linha): bool
    {
        return in_array(self::SemAcento($linha), self::ROTULOS_CRV, true);
    }

    private static function PareceNome(string $linha): bool
    {
        return $linha !== ''
            && preg_match('/^[\p{L} ]{3,}$/u', $linha)
            && !self::EhRotulo($linha)
            && !preg_match(self::RE_LOGRADOURO, $linha);
    }

    /** Primeira linha que não seja rótulo nas $janela linhas após o rótulo informado. */
    private static function PrimeiroValorApos(array $linhas, string $rotulo, int $janela): string
    {
        foreach ($linhas as $i => $linha) {
            if (self::SemAcento($linha) !== $rotulo) {
                continue;
            }
            for ($j = $i + 1; $j <= $i + $janela && $j < count($linhas); $j++) {
                if (!self::EhRotulo($linhas[$j])) {
                    return $linhas[$j];
                }
            }
        }

        return '';
    }

    private static function FormatarDocumento(string $valor): string
    {
        $d = preg_replace('/\D/', '', $valor);

        if (strlen($d) === 11) {
            return preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $d);
        }

        if (strlen($d) === 14) {
            return preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $d);
        }

        return trim($valor);
    }
}