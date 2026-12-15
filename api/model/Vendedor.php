<?php
namespace Miguel\DespApi\model;

class Vendedor {
    use \Miguel\DespApi\core\traits\nome;
    use \Miguel\DespApi\core\traits\cpfCnpj;
    use \Miguel\DespApi\core\traits\isCpf;

    public function __construct(string $n, string $ccv, bool $icv)
    {
        $this->nome = $n;
        $this->cpfCnpj = $ccv;
        $this->isCpf = $icv;
    }

    public function getDadosVendedor(): array
    {
        return [
            "nome"    => $this->nome,
            "cpfCnpj" => $this->cpfCnpj,
            "isCpf"   => $this->isCpf,
        ];
    }
}