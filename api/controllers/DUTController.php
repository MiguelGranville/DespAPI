<?php

namespace Miguel\DespApi\controllers;
use Miguel\DespApi\core\interfaces\OCRInterface;
use Miguel\DespApi\model\DUT;
use Miguel\DespApi\services\DUT\DUTService;

class DUTController implements OCRInterface
{
    public static function extrair ()   :void
    {
        header('Content-Type: application/json; charset=utf-8');

        // se não existir arquivos
        if(!isset($_FILES["arquivoDUT"]))
        {
            http_response_code(400);
            echo json_encode([
                "erro" => "Não foi enviado nenhum arquivo"
            ]);
            return;
        }

        $nomeTemporario = $_FILES["arquivoDUT"]["tmp_name"];
        $nomeArquivo = $_FILES["arquivoDUT"]["name"];
        $erro = $_FILES["arquivoDUT"]["error"];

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
        
        $caminhoUploadDuts = __DIR__ . "/../../public/uploads/duts/dut_bruto";
        $caminhoDutsEscaneados = __DIR__ . "/../../public/uploads/duts/dut_escaneado";

        $nomeNovoArquivo = hash_file('sha256', $nomeTemporario);
        $extencaoArquivo = pathinfo($nomeArquivo, PATHINFO_EXTENSION);
        $caminhoNovoArquivo = "$caminhoUploadDuts/$nomeNovoArquivo.$extencaoArquivo";
        $caminhoDutEscaneado = "$caminhoDutsEscaneados/$nomeNovoArquivo.txt";

        $tamanho = $_FILES["arquivoDUT"]["size"];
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

        $dutModel = new DUT($caminhoNovoArquivo, "$nomeNovoArquivo.$extencaoArquivo");
        $service = new DUTService($dutModel);
        $deuCerto = $service->iniciar();

        echo json_encode([
            "ok" => $deuCerto,
            "processamento_imagem" => "O documento foi processado com sucesso"
        ]);
        return;
    }
}