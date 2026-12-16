<?php

namespace Miguel\DespApi\controllers;
use Miguel\DespApi\core\interfaces\OCRInterface;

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

        $nomeArquivo = $_FILES["arquivoDUT"]["name"];
        $nomeTemporario = $_FILES["arquivoDUT"]["tmp_name"];
        $tipo = $_FILES["arquivoDUT"]["type"];

        if($tipo != "image/jpeg" && $tipo != "image/png")
        {
            http_response_code(400);
            echo json_encode([
                "erro" => "Formato de arquivo inválido",
                "formato" => $tipo
            ]);
            return;
        }

        echo json_encode([
            "nome" => $nomeArquivo,
            "temp" => $nomeTemporario,
            "tipo" => $tipo
        ]);
        return;
    }
}