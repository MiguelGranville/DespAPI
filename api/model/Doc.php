<?php
namespace Miguel\DespApi\model;

use Miguel\DespApi\core\enum\TipoDoc;
class Doc
{
    private string $caminhoArquivoDutBruto;
    private string $nomeArquivo;
    private string $caminhoAtual;
    private TipoDoc $tipo = TipoDoc::CRV;

    public function __construct(string $CADB, string $N, TipoDoc $td) {
        $this->caminhoArquivoDutBruto = $CADB;
        $this->nomeArquivo = $N;
        $this->tipo = $td;
    }

    public function getTipo (): TipoDoc
    {   
        return $this->tipo;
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
    
    public function getCaminhoDutBruto (): string
    {
        return $this->caminhoArquivoDutBruto;
    }
}