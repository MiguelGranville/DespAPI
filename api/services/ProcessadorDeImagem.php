<?php
namespace Miguel\DespApi\services;

use Miguel\DespApi\model\DUT;
class ProcessadorDeImagem
{
    public function __construct(
        private DUT $dutBruto
    ) {}

    public function processarImagem(): string
    {

        try {
            $imagem = new \Imagick($this->dutBruto->getCaminhoDutBruto());

            // Mantém apenas a correção de orientação EXIF, sem alterar cores ou contraste
            $imagem->autoOrient();
            $imagem->setImageFormat('png');

            $nomeBase = pathinfo($this->dutBruto->getNomeArquivo(), PATHINFO_FILENAME);
            $dutProcessado = __DIR__ . "/../../public/uploads/duts/dut_em_processamento/" . $nomeBase . "_pre.png";

            $imagem->writeImage($dutProcessado);
            $imagem->clear();
            return json_encode([
                "sucesso" => true,
                "mensagem" => "imagem preprocessada",
                "caminho" => $dutProcessado
            ]);
        } 
        
        catch (\Throwable $th) 
        {
            return json_encode([
                "sucesso" => false,
                "mensagem" => $th->getMessage()
            ]);
        }
    }

    private function corrigirOrientacao(\Imagick $imagem): void
    {
        $imagem->autoOrient();
    }

    private function converterEscalaCinza(\Imagick $imagem): void
    {
        $imagem->transformImageColorspace(
            \Imagick::COLORSPACE_LCH
        );
    }

    private function normalizarImagem(\Imagick $imagem): void
    {
        $imagem->normalizeImage();
    }

    private function reduzirRuido(\Imagick $imagem): void
    {
        $imagem->despeckleImage();
    }

    private function melhorarContraste(\Imagick $imagem): void
    {
        $imagem->contrastImage(1);
    }
}