<?php

require_once __DIR__ . '/vendor/autoload.php';
use Miguel\DespApi\core\Roteador;

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Credentials: true");

$roteador = new Roteador();

$roteador->NovaRota([
    "tipo" => "POST",
    "rota" => "/v1/api/atpv/extrair",
    "funcao" => "Miguel\\DespApi\\controllers\\ATPVController@extrair"
]);

$roteador->NovaRota([
    "tipo" => "POST",
    "rota" => "/v1/api/dut/extrair",
    "funcao" => "Miguel\\DespApi\\controllers\\DUTController@extrair"
]);

$roteador->DespacharRota();