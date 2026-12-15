<?php

namespace Miguel\DespApi\core;

class Roteador
{

    private array $rotas = [];

    public function NovaRota(array $Argumentos): void
    {
        $tipoDeRota = $Argumentos["tipo"];
        $rota = $Argumentos["rota"];

        // receber nome da classe e método como string, ex: "helloworld@index"
        $funcaoDaRota = $Argumentos["funcao"]; 
        $funcaoDaRota = explode("@", $funcaoDaRota);

        // Indexa o callback pelo método HTTP e pelo caminho para localizar a rota ao despachar.
        $this->rotas[$tipoDeRota][$rota] = $funcaoDaRota;
    }

    // despachar para uma rota
    public function DespacharRota(): void
    {
        $metodo = $_SERVER["REQUEST_METHOD"];

        $caminho = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);

        $funcaoDaRota = null;
        $rotaEncontrada = null;
        $parametros = [];

        // Percorre as rotas do método HTTP solicitado
        foreach ($this->rotas[$metodo] ?? [] as $rota => $funcao) {

            $regex = preg_replace('/\{\w+\}/', '([^/]+)', $rota);

            // Garante correspondência com o caminho completo
            $regex = '#^' . $regex . '$#';

            if (preg_match($regex, $caminho, $matches)) {
                $rotaEncontrada = $rota;

                // Remove a correspondência completa
                array_shift($matches);

                $parametros = array_values($matches);

                break;
            }
        }
        
        // rota não encontrada 404
        if ($rotaEncontrada === null) {
            http_response_code(404);
            echo json_encode(["erro" => "Rota não encontrada"]);
            return;
        }

        call_user_func_array($funcao, $parametros);
    }
}