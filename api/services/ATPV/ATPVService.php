<?php 

namespace Miguel\DespApi\services\ATPV;
use Miguel\DespApi\model\ATPV;
use Miguel\DespApi\services\ATPV\ATPVParser;
class ATPVService
{
    public function __construct(
        private ATPVParser $atpvParser,
        private ATPV $atpv
    ) {}

    // extrae dados do pdf
    public function extrairDadosDoPDF ():void
    {
        // cria novo parser
        $parserPDF = new \Smalot\PdfParser\Parser();

        // resgata o arquivo pdf
        $pdf = $parserPDF->parseFile($this->atpv->getCaminho());
        $this->atpv->setTexto($pdf->getText());

        return;        
    } 

    public function extrairDadosParser (): array
    {
        return $this->atpvParser::parse($this->atpv->getTexto(), [
            'numeroViaCRV' => $_POST['numeroViaCRV'] ?? 1,
            'dataVenda' => $_POST['dataVenda'] ?? date('d/m/Y'),
            'cidadeVenda' => $_POST['cidadeVenda'] ?? null,
            'estadoVenda' => $_POST['estadoVenda'] ?? null,
            'solicitadoPeloComprador' => filter_var($_POST['solicitadoPeloComprador'] ?? false, FILTER_VALIDATE_BOOLEAN)
        ]);
    }

    public function reescreverArquivo (): void
    {
        // caminho
        $arquivoTXT = __DIR__ . "/../../public/uploads/text/" . $this->atpv->getNome() . ".txt";

        // cria o  arquivo
        if(file_put_contents($arquivoTXT, $this->atpv->getTexto()) != false)
        {
            // tenta remover o pdf
            unlink($this->atpv->getCaminho());
            return;
        }
    }
}