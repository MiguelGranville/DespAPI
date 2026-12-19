<?php

namespace Miguel\DespApi\services;

use Miguel\DespApi\model\Doc;
use RuntimeException;
class OCR
{
    public function __construct(
        private Doc $doc
    ) {}
    
    public function usarOCRSpace(): array
    {
        $API_KEY = $_ENV['OCR_SPACE_KEY'];
        $url = "https://api.ocr.space/parse/image";
        $lingua = "por";

        $caminhoArquivo = __DIR__ . "/../../public/uploads/tmp/" . $this->doc->getNomeArquivo();
        if (!file_exists($caminhoArquivo)) 
        {
            throw new \RuntimeException("Arquivo não encontrado.");
        }

        $caminhoDoc = __DIR__ . "/../../public/uploads/doc/" . (explode(".", $this->doc->getNomeArquivo()))[0] . ".txt";
        if (file_exists($caminhoDoc)) 
        {
            return [
                "sucesso"=>true,
                "mensagem"=>"O arquivo já existe no sistema",
                "caminhoArquivo"=>$caminhoDoc
            ];
        }

        if (empty($API_KEY)) 
        {
            throw new \RuntimeException("API Key do OCR.space não configurada.");
        }

        $curl = curl_init();

        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                "apikey: $API_KEY"
            ],
            CURLOPT_POSTFIELDS => [
                "file" => new \CURLFile($caminhoArquivo),
                "language" => $lingua,
                "isOverlayRequired" => "true",
                "OCREngine" => "3"
            ],
            CURLOPT_TIMEOUT => 120,
            CURLOPT_CONNECTTIMEOUT => 20
        ]);

        try {
            $resposta = curl_exec($curl);

            if ($resposta === false) 
            {
                throw new \RuntimeException(
                    "Erro cURL: " . curl_error($curl)
                );
            }

            $statusHTTP = curl_getinfo($curl, CURLINFO_HTTP_CODE);

            if ($statusHTTP < 200 || $statusHTTP >= 300) 
            {
                throw new \RuntimeException(
                    "OCR.space retornou HTTP $statusHTTP: $resposta"
                );
            }

            $resultado = json_decode($resposta, true);

            if (json_last_error() !== JSON_ERROR_NONE) 
            {
                throw new \RuntimeException(
                    "JSON inválido: " . json_last_error_msg()
                );
            }

            if (!is_array($resultado)) 
            {
                throw new \RuntimeException("Resposta inesperada da API.");
            }

            if ($resultado['IsErroredOnProcessing'] ?? false) 
            {
                throw new \RuntimeException(
                    json_encode($resultado['ErrorMessage'] ?? $resultado)
                );
            }

            $caminhoDoc = __DIR__ . "/../../public/uploads/doc/" . (explode(".", $this->doc->getNomeArquivo()))[0] . ".txt";
            if (!file_put_contents($caminhoDoc, $resultado["ParsedResults"][0]["ParsedText"]))
            {
                return [
                    "sucesso"=>false,
                    "mensagem"=>"Não foi possivel salvar o arquivo"
                ];
            }

            return [
                "sucesso"=>true,
                "mensagem"=>"Foi criado o arquivo com sucesso",
                "caminhoArquivo"=>$caminhoDoc
            ];
        } 

        catch (\Throwable $th)
        {
            throw $th;
        }
    }
}
