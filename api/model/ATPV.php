<?php
namespace Miguel\DespApi\model;

use Exception;

class ATPV
{
    // sistema
    private string $caminhoArquivoATPV;
    private string $txt;
    private string $nomeArquivo;

    // construtor recebe apenas o endereço do arquivo
    public function __construct(string $CAATPV,string $nomeArquivo) 
    {
        $this->nomeArquivo = $nomeArquivo;
        $this->caminhoArquivoATPV = $CAATPV;
    }

    public function getCaminho (): string
    {
        return $this->caminhoArquivoATPV;
    }

    public function setTexto (string $txt): void
    {
        $this->txt = $txt;
    }

    public function getNome (): string
    {
        return $this->nomeArquivo;
    }

    public function getTexto (): string
    {
        return $this->txt;
    }
}