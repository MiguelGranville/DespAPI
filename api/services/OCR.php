<?php

namespace Miguel\DespApi\services;

use Miguel\DespApi\model\DUT;
use RuntimeException;

class OCR
{
    public function __construct(
        private DUT $dut
    ) {}

    
    public function gerarOCR(): string
    {
        $diretorioSaida = __DIR__ . "/../../public/uploads/duts/dut_escaneado/";

        $arquivoEntrada = $this->dut->getCaminhoAtual();

        $nomeBase = pathinfo(
            $this->dut->getNomeArquivo(),
            PATHINFO_FILENAME
        );

        $arquivoSaida = $diretorioSaida . $nomeBase;

        try 
        {
            if (!is_file($arquivoEntrada)) 
            {
                throw new \RuntimeException(
                    "Arquivo de entrada não encontrado: " . $arquivoEntrada
                );
            }

            if (!is_dir($diretorioSaida)) 
            {
                if (!mkdir($diretorioSaida, 0775, true) && !is_dir($diretorioSaida)) {
                    throw new \RuntimeException(
                        "Não foi possível criar o diretório de saída."
                    );
                }
            }

            if (!is_writable($diretorioSaida)) 
            {
                throw new \RuntimeException(
                    "O diretório de saída não possui permissão de escrita."
                );
            }

            $comando = [
                "tesseract",
                $arquivoEntrada,
                $arquivoSaida,
                "-l", "por",
                "--psm", "6",
                "--oem", "3",
                "--dpi", "300"
            ];

            $comandoEscapado = implode(" ", array_map("escapeshellarg", $comando));
            $saida = [];
            $codigo = 0;

            exec($comandoEscapado . " 2>&1", $saida, $codigo);

            $arquivoTxt = $arquivoSaida . ".txt";

            if ($codigo !== 0) 
            {
                throw new \RuntimeException(
                    "Tesseract falhou: " . implode("\n", $saida)
                );
            }

            if (!is_file($arquivoTxt)) 
            {
                throw new \RuntimeException(
                    "Tesseract terminou, mas não gerou o arquivo TXT. " .
                    implode("\n", $saida)
                );
            }

            if (filesize($arquivoTxt) === 0) 
            {
                throw new \RuntimeException(
                    "Tesseract gerou um arquivo TXT vazio."
                );
            }

            return json_encode([
                "sucesso" => true,
                "codigo" => $codigo,
                "caminho" => $arquivoTxt,
                "mensagem" => "OCR executado com sucesso."
            ], JSON_UNESCAPED_UNICODE);

        } 
        
        catch (\Throwable $e) 
        {
            return json_encode([
                "sucesso" => false,
                "codigo" => $e->getCode(),
                "mensagem" => $e->getMessage()
            ], JSON_UNESCAPED_UNICODE);
        }
    }


    public function excluirArquivosDeEtapasAnteriores(): void
    {
        $caminhoDutBruto = $this->dut->getCaminhoDutBruto();

        $nomeBase = pathinfo(
            $this->dut->getNomeArquivo(),
            PATHINFO_FILENAME
        );

        $caminhoBase = __DIR__
            . "/../../public/uploads/duts/";

        $caminhoTXT = $caminhoBase
            . "dut_escaneado/"
            . $nomeBase
            . ".txt";

        // Só remove os arquivos se o OCR tiver gerado o TXT.
        if (!is_file($caminhoTXT)) 
        {
            return;
        }

        $arquivos = [
            $caminhoDutBruto,
            $caminhoBase . "dut_em_processamento/" . $nomeBase . "_pre.png",
            $caminhoBase . "dut_em_processamento/" . $nomeBase . "_ocr.png"
        ];

        foreach ($arquivos as $arquivo) 
        {
            if (is_file($arquivo)) 
            {
                unlink($arquivo);
            }
        }
    }
}
