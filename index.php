<?php

require_once __DIR__ . '/vendor/autoload.php';
use Miguel\DespApi\core\Roteador;
use Dotenv\Dotenv;


ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

$dotenv = Dotenv::createImmutable(__DIR__);
$dotenv->load();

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
    "rota" => "/v1/api/documento/{tipo}/extrair",
    "funcao" => "Miguel\\DespApi\\controllers\\DocController@extrair"
]);

$roteador->DespacharRota();