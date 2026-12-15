<?php
namespace Miguel\DespApi\model;

class Comprador {
    use \Miguel\DespApi\core\traits\nome;
    use \Miguel\DespApi\core\traits\cpfCnpj;
    use \Miguel\DespApi\core\traits\isCpf;

    private string $cep;
    private string $endereco;
    private int $numeroCasa;
    private string $bairro;
    private string $complemento = "";

    // formato abreviado
    private string $estado;
    private string $cidade;

    public function __construct(array $dados)
    {
        [   
            $nome, $cpfCnpj, $isCpf, $cep, 
            $endereco, $numeroCasa, $bairro, $complemento,
            $estado, $cidade
        ] = $dados;

        $this->nome = $nome;
        $this->cpfCnpj = $cpfCnpj;
        $this->isCpf = $isCpf;
        $this->cep = $cep;
        $this->endereco = $endereco;
        $this->numeroCasa = $numeroCasa;
        $this->bairro = $bairro;
        $this->complemento = $complemento;
        $this->estado = $estado;
        $this->cidade = $cidade;
    }

    public function getDadosComprador (): string
    {
        return json_encode([
            "nome" => $this->nome,
            "cpfCnpj" => $this->cpfCnpj, 
            "isCpf" => $this->isCpf,
            "cep" => $this->cep,
            "endereco" => $this->endereco,
            "numeroCasa" => $this->numeroCasa,
            "bairro" => $this->bairro,
            "complemento" => $this->complemento,
            "estado" => $this->estado, 
            "cidade" => $this->cidade,
        ]);
    }
}