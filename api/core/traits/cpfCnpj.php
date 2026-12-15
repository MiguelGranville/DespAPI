<?php
namespace Miguel\DespApi\core\traits;

trait cpfCnpj
{
    private string $cpfCnpj;

    public function getCpfCnpj (): string
    {
        return $this->cpfCnpj;
    } 
}