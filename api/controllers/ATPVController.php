<?php
namespace Miguel\DespApi\controllers;

use Miguel\DespApi\model\ATPV;
use Miguel\DespApi\services\ATPVParser;
use Throwable;

class ATPVController
{
    public static function extrair(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        // 1. Valida envio do arquivo
        if (!isset($_FILES['arquivoATPV'])) {
            http_response_code(400);
            echo json_encode([
                "erro" => "Nenhum arquivo foi enviado."
            ]);
            return;
        }

        $nomeTemporario = $_FILES['arquivoATPV']['tmp_name'];
        $tamanho        = $_FILES['arquivoATPV']['size'];
        $erro           = $_FILES['arquivoATPV']['error'];

        if ($erro !== UPLOAD_ERR_OK) {
            http_response_code(500);
            echo json_encode([
                "erro" => "Erro no upload do arquivo (código: $erro)."
            ]);
            return;
        }

        // 2. Valida tamanho (máx. 2MB) e tipo real do arquivo
        $maxBytes = 2 * 1024 * 1024;
        if ($tamanho > $maxBytes) {
            http_response_code(400);
            echo json_encode([
                "erro" => "Arquivo grande demais (limite de 2MB)."
            ]);
            return;
        }

        $mimeReal = mime_content_type($nomeTemporario);
        if ($mimeReal !== 'application/pdf') {
            http_response_code(400);
            echo json_encode([
                "erro" => "Formato de arquivo inválido ($mimeReal). Envie um PDF."
            ]);
            return;
        }

        // 3. Define caminhos e hash SHA-256 do conteúdo
        $caminhoUploadPdf = __DIR__ . "/../../public/uploads/tmp";
        $caminhoTxts      = __DIR__ . "/../../public/uploads/text";
        $novoArquivo      = hash_file('sha256', $nomeTemporario);
        $arquivoTxtFinal  = "$caminhoTxts/$novoArquivo.txt";

        try {
            // Se o arquivo ainda não foi processado, salva, extrai o texto e gera o .txt
            if (!file_exists($arquivoTxtFinal)) {
                $arquivoPdfTmp = "$caminhoUploadPdf/$novoArquivo.pdf";

                if (!move_uploaded_file($nomeTemporario, $arquivoPdfTmp)) {
                    http_response_code(500);
                    echo json_encode([
                        "erro" => "Não foi possível salvar o arquivo temporário."
                    ]);
                    return;
                }

                $atpv = new ATPV($arquivoPdfTmp, $novoArquivo);
                $atpv->extrairDados();
                $atpv->reescreverArquivo();
                $textoATPV = $atpv->getTexto();
            } else {
                // Reaproveita o .txt já extraído anteriormente (evita reprocessar o PDF)
                $textoATPV = file_get_contents($arquivoTxtFinal);
            }

            // 4. Converte o texto nas instâncias de Vendedor, Comprador e Carro
            $resultado = ATPVParser::parse($textoATPV, [
                'numeroViaCRV'            => $_POST['numeroViaCRV'] ?? 1,
                'dataVenda'               => $_POST['dataVenda'] ?? date('d/m/Y'),
                'cidadeVenda'             => $_POST['cidadeVenda'] ?? null,
                'estadoVenda'             => $_POST['estadoVenda'] ?? null,
                'solicitadoPeloComprador' => filter_var($_POST['solicitadoPeloComprador'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ]);

            $vendedor  = $resultado['vendedor'];
            $comprador = $resultado['comprador'];
            $carro     = $resultado['carro'];

            // 5. Retorna os dados estruturados em JSON
            http_response_code(200);
            echo json_encode([
                "nomeArquivo" => $novoArquivo,
                "vendedor"    => $vendedor->getDadosVendedor(), // Veja observação abaixo sobre Vendedor.php
                "comprador"   => json_decode($comprador->getDadosComprador(), true),
                "carro"       => json_decode($carro->getDadosCarro(), true),
            ], JSON_UNESCAPED_UNICODE);

        } catch (Throwable $e) {
            http_response_code(422);
            echo json_encode([
                "erro" => "Falha ao processar os dados da ATPV-e: " . $e->getMessage()
            ]);
        }
    }
}