<?php

namespace Miguel\DespApi\controllers;
use Miguel\DespApi\core\interfaces\OCRInterface;
use Miguel\DespApi\model\Doc;
use Miguel\DespApi\core\enum\TipoDoc;
use Miguel\DespApi\services\Doc\DocumentoService;

class DocController
{
    public static function extrair (string $tipo)   :void
    {
        $listaTipoDocumento = ["crv", "dut"];
        if (!in_array($tipo, $listaTipoDocumento))
        {
            $tipo = "crv";
        }

        header('Content-Type: application/json; charset=utf-8');

        // se não existir arquivos
        if(!isset($_FILES["arquivoDoc"]))
        {
            http_response_code(400);
            echo json_encode([
                "erro" => "Não foi enviado nenhum arquivo"
            ]);
            return;
        }

        $nomeTemporario = $_FILES["arquivoDoc"]["tmp_name"];
        $nomeArquivo = $_FILES["arquivoDoc"]["name"];
        $erro = $_FILES["arquivoDoc"]["error"];

        if ($erro !== UPLOAD_ERR_OK) {
            http_response_code(500);
            echo json_encode([
                "erro" => "Erro no upload do arquivo (código: $erro)."
            ]);
            return;
        }

        $mimeReal = mime_content_type($nomeTemporario);
        $tiposPermitidos = ["image/jpeg", "image/png", "image/webp"];
        if(!in_array($mimeReal, $tiposPermitidos))
        {
            http_response_code(400);
            echo json_encode([
                "erro" => "Formato de arquivo inválido",
                "formato" => $mimeReal
            ]);
            return;
        }
        
        $caminhoUploadDuts = __DIR__ . "/../../public/uploads/tmp/";
        $caminhoDutsEscaneados = __DIR__ . "/../../public/uploads/doc/";

        $nomeNovoArquivo = hash_file('sha256', $nomeTemporario);
        $extencaoArquivo = pathinfo($nomeArquivo, PATHINFO_EXTENSION);
        $caminhoNovoArquivo = "$caminhoUploadDuts/$nomeNovoArquivo.$extencaoArquivo";
        $caminhoDutEscaneado = "$caminhoDutsEscaneados/$nomeNovoArquivo.txt";

        $tamanho = $_FILES["arquivoDoc"]["size"];
        $maxBytes = 10 * 1024 * 1024;
        if ($tamanho > $maxBytes) {
            http_response_code(400);
            echo json_encode([
                "erro" => "Arquivo grande demais (limite de 2MB)."
            ]);
            return;
        }

        // Evita salvar arquivos duplicados
        if (!file_exists($caminhoDutEscaneado)) 
        {
            if (!move_uploaded_file($nomeTemporario, $caminhoNovoArquivo)) 
            {
                http_response_code(500);
                echo json_encode([
                    "erro" => "Não foi possível salvar o arquivo"
                ]);
                return;
            }
        }

        $tipo = strtolower($tipo);
        $dutModel = new Doc(
            $caminhoNovoArquivo, 
            "$nomeNovoArquivo.$extencaoArquivo", 
            TipoDoc::from($tipo)
        );

        $dutModel->setCaminhoAtual($caminhoNovoArquivo);
        $service = new DocumentoService($dutModel);
        echo $service->iniciar();
        return;
    }
}