<?php
namespace Miguel\DespApi\services\DUT;

use Miguel\DespApi\model\DUT;
use Miguel\DespApi\services\OpenCv;
use Miguel\DespApi\services\ProcessadorDeImagem;
class DUTService
{
    public function __construct(
        private DUT $dut
    ) {}

    public function iniciar (): bool
    {
        try 
        {
            $processadorDeImagem = new ProcessadorDeImagem($this->dut);
            $this->dut->setCaminhoAtual($processadorDeImagem->processarImagem());
            
            $openCv = new OpenCv($this->dut);
            $this->dut->setCaminhoAtual($openCv->executar());
            
            return true;
        } 
        
        catch (\Throwable $th) {
            throw $th;
            return false;
        }
    }
}