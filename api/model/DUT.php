<?php
namespace Miguel\DespApi\model;

class DUT
{
    private string $caminhoArquivoDutBruto;
    private string $nomeArquivo;
    private string $caminhoAtual;
    private string $status = "bruto";

    public function __construct(string $CADB, string $NA) {
        $this->caminhoArquivoDutBruto = $CADB;
        $this->nomeArquivo = $NA;
    }

    public function getNomeArquivo (): string
    {
        return $this->nomeArquivo;
    }

    public function setCaminhoAtual (string $ca): void
    {
        $this->caminhoAtual = $ca;
    }

    public function getCaminhoAtual (): string
    {
        return $this->caminhoAtual;
    }

    public function setStatus (string $statusNovo): void
    {
        $this->status = $statusNovo;
    }

    public function getStatus (): string
    {
        return $this->status;
    }

    public function getCaminhoDutBruto (): string
    {
        return $this->caminhoArquivoDutBruto;
    }
}