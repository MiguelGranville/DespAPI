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

    // extrae dados do pdf
    public function extrairDados ()
    {
        // cria novo parser
        $parserPDF = new \Smalot\PdfParser\Parser();

        // resgata o arquivo pdf
        $pdf = $parserPDF->parseFile($this->getCaminho());

        // responde com o texto
        $this->txt = $pdf->getText();
        return;
    } 

    public function reescreverArquivo (): void
    {
        // caminho
        $arquivoTXT = __DIR__ . "/../../public/uploads/text/" . $this->getNome() . ".txt";

        // cria o  arquivo
        if(file_put_contents($arquivoTXT, $this->getTexto()) != false)
        {
            // tenta remover o pdf
            unlink($this->caminhoArquivoATPV);
            return;
        }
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