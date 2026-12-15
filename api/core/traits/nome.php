<?php

namespace Miguel\DespApi\core\traits;

trait nome
{
    private string $nome;

    public function getNome (): string
    {
        return $this->nome;
    } 
}