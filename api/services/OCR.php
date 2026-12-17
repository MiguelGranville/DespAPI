<?php
namespace Miguel\DespApi\services;

use Miguel\DespApi\model\DUT;
class OCR
{
    public function __construct(
        private DUT $dut    
    ) {}

    public function gerarOCR (): bool
    {
        // caminho dos processos anteriores
        $caminhoDeDutEscaneado = __DIR__ . "/../../public/dut_escaneado/";
        $caminhoDutEmProcessamento = $this->dut->getCaminhoAtual();
        $nomeBase = pathinfo($this->dut->getNomeArquivo(), PATHINFO_FILENAME);

        // comando do terminal
        $tesseractOcr = "/bin/bash -c 'tesseract " 
            . escapeshellarg($caminhoDutEmProcessamento) . " " 
            . escapeshellarg($caminhoDeDutEscaneado) . escapeshellarg($nomeBase) . " "
            . escapeshellarg("-l por --psm 11 --oem 3 --dpi 70");
        $resultado = [];
        $codigoResultado = 0;

        // executa o comando
        exec($tesseractOcr, $resultado, $codigoResultado);
        return $codigoResultado == 0;
    }

    public function excluirArquivosDeEtapasAnteriores()
    {
        $caminhoDutBruto = $this->dut->getCaminhoDutBruto();
        echo $caminhoDutBruto;
    }
}