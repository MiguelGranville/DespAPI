<?php
namespace Miguel\DespApi\model;

class Carro
{
    // em formato abreviado RS, SC ...
    private string $estadoVenda;

    // nome em maisculo mais o estado CANOAS / RS
    private string $cidadeVenda;

    // formato dd/mm/aaaa
    private string $dataVenda;
    private int $valorVendaEmCentavos;
    private string $placa;
    private string $numeroRenavam;
    private string $numeroCRV;
    private string $codigoSeguroCRV;
    private int $numeroViaCRV;

    // formato dd/mm/aaaa
    private string $dataEmissaoCRV;

    // em formato abreviado RS, SC ...
    private string $UFEmissaoCRV;

    // ano normal aaaa -> 2026, 2008, 1993...
    private int $anoFabricacao;
    private int $anoModelo;
    private bool $solicitadoPeloComprador = false;

    public function __construct(array $dados)
    {
        $dados = array_is_list($dados)
            ? $dados
            : [
                $dados["estadoVenda"],
                $dados["cidadeVenda"],
                $dados["dataVenda"],
                $dados["valorVendaEmCentavos"],
                $dados["placa"],
                $dados["numeroRenavam"],
                $dados["numeroCRV"],
                $dados["codigoSeguroCRV"],
                $dados["numeroViaCRV"],
                $dados["dataEmissaoCRV"],
                $dados["UFEmissaoCRV"],
                $dados["anoFabricacao"],
                $dados["anoModelo"],
                $dados["solicitadoPeloComprador"] ?? false,
            ];

        [
            $estadoVenda,
            $cidadeVenda,
            $dataVenda,
            $valorVendaEmCentavos,
            $placa,
            $numeroRenavam,
            $numeroCRV,
            $codigoSeguroCRV,
            $numeroViaCRV,
            $dataEmissaoCRV,
            $UFEmissaoCRV,
            $anoFabricacao,
            $anoModelo,
        ] = $dados;

        $this->estadoVenda = $estadoVenda;
        $this->cidadeVenda = $cidadeVenda;
        $this->dataVenda = $dataVenda;
        $this->valorVendaEmCentavos = $valorVendaEmCentavos;
        $this->placa = $placa;
        $this->numeroRenavam = $numeroRenavam;
        $this->numeroCRV = $numeroCRV;
        $this->codigoSeguroCRV = $codigoSeguroCRV;
        $this->numeroViaCRV = $numeroViaCRV;
        $this->dataEmissaoCRV = $dataEmissaoCRV;
        $this->UFEmissaoCRV = $UFEmissaoCRV;
        $this->anoFabricacao = $anoFabricacao;
        $this->anoModelo = $anoModelo;

        if (isset($dados[13])) {
            $this->solicitadoPeloComprador = $dados[13];
        }
    }

    public function getDadosCarro(): string
    {
        return json_encode([
            "estadoVenda" => $this->estadoVenda,
            "cidadeVenda" => $this->cidadeVenda,
            "dataVenda" => $this->dataVenda,
            "valorVendaEmCentavos" => $this->valorVendaEmCentavos,
            "placa" => $this->placa,
            "numeroRenavam" => $this->numeroRenavam,
            "numeroCRV" => $this->numeroCRV,
            "codigoSeguroCRV" => $this->codigoSeguroCRV,
            "numeroViaCRV" => $this->numeroViaCRV,
            "dataEmissaoCRV" => $this->dataEmissaoCRV,
            "UFEmissaoCRV" => $this->UFEmissaoCRV,
            "anoFabricacao" => $this->anoFabricacao,
            "anoModelo" => $this->anoModelo,
            "solicitadoPeloComprador" => $this->solicitadoPeloComprador,
        ]);
    }
}