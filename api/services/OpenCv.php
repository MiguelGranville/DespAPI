<?php
namespace Miguel\DespApi\services;

use Miguel\DespApi\model\DUT;
use RuntimeException;

class OpenCv
{
    public function __construct(
        private DUT $dutProcessado
    ) {}

    public function executar(): string
    {
        $entrada = $this->dutProcessado->getCaminhoAtual();
        $nomeBase = pathinfo($this->dutProcessado->getNomeArquivo(), PATHINFO_FILENAME);
        $saida = __DIR__ . "/../../public/uploads/duts/dut_em_processamento/" . $nomeBase . "_ocr.png";
        $script = __DIR__."/../../python/processarComOpenCV.py";
        $python = "/usr/bin/python3";

        if (!file_exists($entrada)) 
        {
            return json_encode([
                "sucesso" => false,
                "mensagem" => "Imagem de entrada não encontrada."
            ]);
        }

        if (!file_exists($script)) 
        {
            return json_encode([
                "sucesso" => false,
                "mensagem" => "Script OpenCV não encontrado."
            ]);
        }

        if (!file_exists($python)) 
        {
            return json_encode([
                "sucesso" => false,
                "mensagem" => "Interpretador Python não encontrado."
            ]);
        }

        $diretorio = dirname($saida);
        if (!is_dir($diretorio)) 
        {
            mkdir($diretorio, 0755, true);
        }

        $comando = escapeshellarg($python)." ".escapeshellarg($script)." ".escapeshellarg($entrada)." ".escapeshellarg($saida)." 2>&1";
        exec($comando, $resultado, $codigo);

        if ($codigo !== 0) 
        {
            return json_encode([
                "sucesso" => false,
                "mensagem" => implode("\n", $resultado)
            ]);
        }

        if (!file_exists($saida)) 
        {
            return json_encode([
                "sucesso" => false,
                "mensagem" => "Não foi possivel gerar imagem"
            ]);
        }

        return json_encode([
            "sucesso" => true,
            "mensagem" => "foi possivel processar a imagem",
            "caminho" => $saida
        ]);
    }
}
