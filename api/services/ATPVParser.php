<?php
namespace Miguel\DespApi\services;

use Exception;
use Miguel\DespApi\model\Carro;
use Miguel\DespApi\model\Comprador;
use Miguel\DespApi\model\Vendedor;

class ATPVParser
{
    /**
     * @param string $textoATPV Conteúdo retornado por $atpv->getTexto()
     * @param array  $dadosExtras Dados não presentes ou em branco na ATPV-e:
     *                            ['numeroViaCRV' => int, 'dataVenda' => string, 'cidadeVenda' => string, 'estadoVenda' => string, 'solicitadoPeloComprador' => bool]
     * @return array{vendedor: Vendedor, comprador: Comprador, carro: Carro}
     */
    public static function parse(string $textoATPV, array $dadosExtras = []): array
    {
        // 1. Isola apenas o bloco de valores após os rótulos do formulário
        $partes = preg_split('/Contran\./u', $textoATPV);
        $blocoValores = trim(end($partes));

        $linhas = array_values(array_filter(
            array_map('trim', explode("\n", $blocoValores)),
            fn($linha) => $linha !== ''
        ));

        // 2. Extrai dados do veículo e CRV no início do bloco
        $renavam = '';
        $placa = '';
        $anoFabricacao = 0;
        $anoModelo = 0;
        $numeroCRV = '';
        $codigoSeguroCRV = '';
        $dataEmissaoCRV = '';
        $valorVendaEmCentavos = 0;
        $ufDetran = '';

        foreach ($linhas as $linha) {
            if ($renavam === '' && preg_match('/^\d{9,11}$/', $linha)) {
                $renavam = $linha;
            } elseif ($placa === '' && preg_match('/^[A-Z]{3}[0-9][A-Z0-9][0-9]{2}$/', $linha)) {
                $placa = $linha;
            } elseif ($anoFabricacao === 0 && preg_match('/^(\d{4})\s+(\d{4})$/', $linha, $m)) {
                $anoFabricacao = (int) $m[1];
                $anoModelo = (int) $m[2];
            } elseif ($numeroCRV === '' && preg_match('/^(\d{10,12})\s+(\d{11})$/', $linha, $m)) {
                $numeroCRV = $m[1];
                $codigoSeguroCRV = $m[2];
            } elseif ($dataEmissaoCRV === '' && preg_match('/^\d+\s+(\d{2}\/\d{2}\/\d{4})$/', $linha, $m)) {
                $dataEmissaoCRV = $m[1];
            } elseif (preg_match('/^(\d{1,3}(?:\.\d{3})*,\d{2})$/', $linha, $m)) {
                $valorVendaEmCentavos = (int) str_replace(['.', ','], '', $m[1]);
            } elseif (preg_match('/^[A-Z]{2}$/', $linha)) {
                $ufDetran = $linha;
            }
        }

        // 3. Localiza os dois CPFs/CNPJs (1º = Vendedor, 2º = Comprador)
        $indicesDoc = [];
        foreach ($linhas as $i => $linha) {
            if (preg_match('/^(\d{3}\.\d{3}\.\d{3}-\d{2}|\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2})$/', $linha)) {
                $indicesDoc[] = $i;
            }
        }

        if (count($indicesDoc) < 2) {
            throw new Exception("Não foi possível identificar vendedor e comprador no texto da ATPV-e.");
        }

        [$idxDocVendedor, $idxDocComprador] = $indicesDoc;

        // --- VENDEDOR ---
        $nomeVendedor = $linhas[$idxDocVendedor - 1];
        $cpfCnpjVendedor = $linhas[$idxDocVendedor];
        $isCpfVendedor = strlen(preg_replace('/\D/', '', $cpfCnpjVendedor)) === 11;

        $vendedor = new Vendedor($nomeVendedor, $cpfCnpjVendedor, $isCpfVendedor);

        // Localiza Cidade/UF do vendedor (primeira linha "CIDADE\tUF" após o CPF do vendedor)
        $cidadeVendedor = '';
        $ufVendedor = $ufDetran;
        for ($i = $idxDocVendedor + 1; $i < $idxDocComprador; $i++) {
            if (preg_match('/^(.+?)\s+([A-Z]{2})$/', $linhas[$i], $m)) {
                $cidadeVendedor = trim($m[1]);
                $ufVendedor = $m[2];
                break;
            }
        }

        // --- COMPRADOR ---
        $nomeComprador = $linhas[$idxDocComprador - 1];
        $cpfCnpjComprador = $linhas[$idxDocComprador];
        $isCpfComprador = strlen(preg_replace('/\D/', '', $cpfCnpjComprador)) === 11;

        // Localiza Cidade/UF do comprador (ignora quebra de linha do e-mail)
        $idxCidadeComprador = null;
        $cidadeComprador = '';
        $ufComprador = '';
        for ($i = $idxDocComprador + 1; $i < count($linhas); $i++) {
            if (preg_match('/^(.+?)\s+([A-Z]{2})$/', $linhas[$i], $m)) {
                $idxCidadeComprador = $i;
                $cidadeComprador = trim($m[1]);
                $ufComprador = $m[2];
                break;
            }
        }

        // As duas linhas logo após Cidade/UF do comprador são Endereço e Bairro/CEP
        $linhaEndereco = $linhas[$idxCidadeComprador + 1] ?? '';
        $linhaBairroCep = $linhas[$idxCidadeComprador + 2] ?? '';

        [$endereco, $numeroCasa, $complemento] = self::parseEndereco($linhaEndereco);
        [$bairro, $cep] = self::parseBairroCep($linhaBairroCep);

        $comprador = new Comprador([
            $nomeComprador,
            $cpfCnpjComprador,
            $isCpfComprador,
            $cep,
            $endereco,
            $numeroCasa,
            $bairro,
            $complemento,
            $ufComprador,
            $cidadeComprador,
        ]);

        // --- CARRO ---
        $estadoVenda = $dadosExtras['estadoVenda'] ?? $ufVendedor;
        $cidadeVenda = $dadosExtras['cidadeVenda'] ?? ($cidadeVendedor !== '' ? "{$cidadeVendedor} / {$ufVendedor}" : '');

        $carro = new Carro([
            'estadoVenda'            => $estadoVenda,
            'cidadeVenda'            => $cidadeVenda,
            'dataVenda'              => $dadosExtras['dataVenda'] ?? '',
            'valorVendaEmCentavos'   => $valorVendaEmCentavos,
            'placa'                  => $placa,
            'numeroRenavam'          => $renavam,
            'numeroCRV'              => $numeroCRV,
            'codigoSeguroCRV'        => $codigoSeguroCRV,
            'numeroViaCRV'           => (int) ($dadosExtras['numeroViaCRV'] ?? 1),
            'dataEmissaoCRV'         => $dataEmissaoCRV,
            'UFEmissaoCRV'           => $ufDetran,
            'anoFabricacao'          => $anoFabricacao,
            'anoModelo'              => $anoModelo,
            'solicitadoPeloComprador'=> (bool) ($dadosExtras['solicitadoPeloComprador'] ?? false),
        ]);

        return [
            'vendedor'  => $vendedor,
            'comprador' => $comprador,
            'carro'     => $carro,
        ];
    }

    private static function parseEndereco(string $linha): array
    {
        // Remove sequências isoladas de zeros usadas como preenchimento pelo DETRAN (ex: "00000")
        $limpa = preg_replace('/\b0+\b/', '', $linha);
        $limpa = trim(preg_replace('/\s+/', ' ', $limpa));

        // Captura: [Logradouro] [Número] [Complemento opcional]
        if (preg_match('/^(.*?)\s+(\d+)(?:\s+(.*))?$/', $limpa, $m)) {
            return [
                trim($m[1]),
                (int) $m[2],
                trim($m[3] ?? ''),
            ];
        }

        return [$limpa, 0, ''];
    }

    private static function parseBairroCep(string $linha): array
    {
        if (preg_match('/^(.*?)\s*CEP:\s*(\d{5}-?\d{3})$/i', $linha, $m)) {
            return [trim($m[1]), trim($m[2])];
        }

        return [trim($linha), ''];
    }
}