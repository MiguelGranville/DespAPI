<?php
namespace Miguel\DespApi\services\DOC;

use Miguel\DespApi\model\Doc;
use Miguel\DespApi\core\enum\TipoDoc;
use Miguel\DespApi\services\OCR;
use Miguel\DespApi\services\Doc\DocumentoParser;
class DocumentoService
{
    public function __construct(
        private Doc $doc
    ) {}

    public function iniciar (): string
    {
        try 
        {
            // ocr com tratamento
            $OCR = new OCR($this->doc);

            // retorno do ocr [array]
            $resultado  = $OCR->usarOCRSpace();

            // se não tiver sucesso
            if (!$resultado["sucesso"])
            {
                throw new \RuntimeException("Ocorreu um erro no OCR");
            }

            // se tiver sucesso pega o caminho do documento
            $caminhoDocumento = $resultado["caminhoArquivo"];
            $listaResultado = [];

            // saber o tipo de documento
            switch ($this->doc->getTipo())
            {
                case TipoDoc::CRV:
                    DocumentoParser::LimparArquivo($caminhoDocumento, "crv");
                    $listaResultado = DocumentoParser::CrvParser($caminhoDocumento);
                break;

                case TipoDoc::DUT:
                    DocumentoParser::LimparArquivo($caminhoDocumento, "dut");
                    $listaResultado = DocumentoParser::DutParser($caminhoDocumento);
                break;
            }

            return json_encode($listaResultado);
        } 
        
        catch (\Throwable $th) {
            return json_encode([
                "sucesso" => false,
                "erro" => $th->getMessage(),
                "arquivo" => $th->getFile(),
                "linha" => $th->getLine()
            ]);
        }
    }
}