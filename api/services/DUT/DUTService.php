<?php
namespace Miguel\DespApi\services\DUT;

use Miguel\DespApi\model\DUT;
use Miguel\DespApi\services\ProcessadorDeImagem;
use Miguel\DespApi\services\OpenCv;
use Miguel\DespApi\services\OCR;
use RuntimeException;

class DUTService
{
    public function __construct(
        private DUT $dut
    ) {}

    public function iniciar (): string
    {
        // array json
        $jsonArray = [];

        try 
        {
            // resgatando erros aninhados
            $processadorDeImagem = new ProcessadorDeImagem($this->dut);
            $jsonRespostaPreprocessamento = json_decode($processadorDeImagem->processarImagem(), true);
            $jsonArray["Preprocessamento"] = $jsonRespostaPreprocessamento;

            if ($jsonRespostaPreprocessamento["sucesso"] != true)
            {
                return json_encode($jsonArray);
            }
            $this->dut->setCaminhoAtual($jsonRespostaPreprocessamento["caminho"]);
            
            // open cv com tratamento pela resposta json
            $openCv = new OpenCv($this->dut);
            $jsonRespostaOpenCV = json_decode($openCv->executar(), true);
            $jsonArray["OpenCV"] = $jsonRespostaOpenCV;

            if ($jsonRespostaOpenCV["sucesso"] != true)
            {
                return json_encode($jsonArray);
            }
            $this->dut->setCaminhoAtual($jsonRespostaOpenCV["caminho"]);

            // ocr com tratamento
            $tesseractOCR = new OCR($this->dut);
            $jsonRespostaTesseract = json_decode($tesseractOCR->gerarOCR(), true);
            $jsonArray["Tesseract"] = $jsonRespostaTesseract;

            if($jsonRespostaTesseract["sucesso"] != true) 
            { 
                return json_encode($jsonArray);
            }

            $tesseractOCR->excluirArquivosDeEtapasAnteriores();
            return json_encode($jsonArray);
        } 
        
        catch (\Throwable $th) {
            return json_encode($th);
        }
    }
}