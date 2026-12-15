<?php

namespace Miguel\DespApi\core\traits;

trait isCpf
{
    private bool $isCpf;

    public function getEstadoCpf (): bool
    {
        return $this->isCpf;
    }
}