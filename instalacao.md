# DespAPI — Guia de instalação

Este documento apresenta os requisitos, procedimentos de instalação, configuração e inicialização do DespAPI.

Repositório: https://github.com/MiguelGranville/DespAPI

## 1. Requisitos do sistema

Antes de instalar o DespAPI, é necessário possuir:

| Dependência | Finalidade |
|---|---|
| PHP CLI | Executar a API |
| Composer 2 | Gerenciar bibliotecas PHP |
| Git | Baixar e atualizar o projeto |
| cURL | Realizar requisições HTTP e downloads |
| Tesseract OCR | Reconhecimento de texto em imagens |
| Tesseract Português | Reconhecimento de documentos em português |

A versão mínima do PHP deve respeitar o requisito declarado no `composer.json` do projeto.

## 2. Sistemas operacionais compatíveis

O projeto pode ser executado em:

- Ubuntu
- Debian
- Linux Mint
- Fedora
- Arch Linux
- Manjaro
- openSUSE
- macOS
- Windows (PowerShell ou WSL)

Os comandos de instalação variam conforme o sistema operacional.

## 3. Instalação no Linux

### Ubuntu, Debian e Linux Mint

Atualize os repositórios:

```bash
sudo apt update
```

Instale o PHP e suas extensões:

```bash
sudo apt install php-cli php-curl php-mbstring php-xml php-zip php-gd php-common curl git
```

Instale o Tesseract OCR:

```bash
sudo apt install tesseract-ocr tesseract-ocr-por
```

### Fedora

```bash
sudo dnf install php-cli php-curl php-mbstring php-xml php-zip php-gd curl git
```

Instale o Tesseract:

```bash
sudo dnf install tesseract tesseract-langpack-por
```

### Arch Linux e Manjaro

```bash
sudo pacman -Syu php curl git tesseract
```

Instale também os dados de idioma português do Tesseract, caso ainda não estejam disponíveis.

### macOS

Instale o Homebrew:

https://brew.sh/

Depois execute:

```bash
brew install php curl git tesseract
```

## 4. Instalação no Windows

O Windows pode executar o DespAPI utilizando PHP CLI.

É necessário instalar:

- PHP para Windows.
- Composer.
- Git.
- Tesseract OCR.

Adicione os diretórios dos executáveis PHP, Composer e Tesseract à variável de ambiente `PATH`.

Documentação:

- PHP: https://windows.php.net/download/
- Composer: https://getcomposer.org/download/
- Git: https://git-scm.com/downloads
- Tesseract: https://github.com/UB-Mannheim/tesseract/wiki

Outra possibilidade é utilizar WSL com Ubuntu, seguindo as instruções de instalação para Linux.

## 5. Instalação do Composer

O Composer é responsável por instalar e gerenciar as bibliotecas PHP utilizadas pelo DespAPI.

Documentação oficial:

https://getcomposer.org/doc/00-intro.md

Depois da instalação, verifique:

```bash
composer --version
```

## 6. Baixando o DespAPI

Clone o repositório:

```bash
git clone https://github.com/MiguelGranville/DespAPI.git
```

Entre na pasta:

```bash
cd DespAPI
```

## 7. Instalando as dependências PHP

Na raiz do projeto, onde está localizado o `composer.json`, execute:

```bash
composer install
```

Esse comando instala todas as bibliotecas declaradas no projeto e cria a pasta `vendor/`.

O arquivo `composer.lock` registra as versões das dependências para garantir instalações consistentes.

Não é necessário instalar manualmente cada biblioteca PHP.

Para verificar se os requisitos estão atendidos:

```bash
composer check-platform-reqs
```

## 8. Tesseract OCR

O DespAPI utiliza recursos de reconhecimento de texto em documentos.

O Tesseract é uma dependência externa e precisa estar instalado no sistema operacional.

Para verificar a instalação:

```bash
tesseract --version
```

Para verificar os idiomas disponíveis:

```bash
tesseract --list-langs
```

Certifique-se de que o idioma `por` esteja disponível para reconhecimento de documentos em português.

## 9. Configuração do projeto

Antes de iniciar o sistema:

1. Verifique se existem arquivos de configuração necessários.
2. Configure as variáveis de ambiente exigidas pela aplicação, caso existam.
3. Configure o banco de dados, caso utilizado pela versão instalada.
4. Verifique se as pastas de documentos temporários e logs existem.
5. Confira as permissões de leitura e escrita necessárias.

Não compartilhe credenciais, senhas ou tokens no repositório.

## 10. Inicializando o servidor

Na raiz do projeto, execute o comando correspondente à estrutura da aplicação.

Se o ponto de entrada for `index.php` na raiz:

```bash
php -S 127.0.0.1:3000 index.php
```

Se o ponto de entrada público estiver em `public/`:

```bash
php -S 127.0.0.1:3000 -t public
```

Acesse:

http://127.0.0.1:3000

Para encerrar o servidor, pressione `CTRL + C`.

**Observação:** o servidor integrado do PHP é destinado a desenvolvimento e testes, não à produção.

## 11. Atualizando o sistema

Para atualizar o código:

```bash
git pull
```

Depois, sincronize as dependências:

```bash
composer install
```

O Composer utilizará as versões registradas no `composer.lock`, quando disponível.

## 12. Problemas comuns

### PHP não encontrado

Verifique se o PHP está instalado e disponível no `PATH`.

```bash
php -v
```

### Composer não encontrado

Verifique a instalação e a variável de ambiente `PATH`.

```bash
composer --version
```

### Extensões PHP ausentes

Consulte as extensões instaladas:

```bash
php -m
```

Compare com os requisitos do Composer:

```bash
composer check-platform-reqs
```

### Pasta vendor inexistente

Execute:

```bash
composer install
```

### Tesseract não encontrado

Verifique se o executável está instalado e disponível no `PATH`.

```bash
tesseract --version
```

### Idioma português indisponível

Verifique os idiomas instalados:

```bash
tesseract --list-langs
```

Instale os dados de idioma português caso necessário.

### Erro de permissão

Verifique as permissões das pastas utilizadas pela aplicação. Evite utilizar permissões irrestritas, como `777`, em todo o projeto.

### Erro de CORS

Confira a configuração de CORS da API e se a origem utilizada pelo frontend está autorizada.

## 13. Estrutura do projeto

Uma instalação com Composer normalmente apresenta a seguinte estrutura:

```text
DespAPI/
├── api/
├── public/
├── vendor/
├── composer.json
├── composer.lock
└── ...
```

A estrutura real pode variar conforme a versão do projeto.

### Arquivos importantes

- `composer.json`: declara as dependências e requisitos.
- `composer.lock`: registra as versões exatas das bibliotecas.
- `vendor/`: armazena as dependências instaladas.
- `vendor/autoload.php`: disponibiliza o carregamento automático das classes.

A pasta `vendor/` não precisa ser versionada no Git, pois pode ser reconstruída executando `composer install`.

Os arquivos `composer.json` e `composer.lock` devem permanecer no repositório.

## 14. Documentação oficial

- PHP: https://www.php.net/
- Composer: https://getcomposer.org/
- Git: https://git-scm.com/
- Tesseract OCR: https://github.com/tesseract-ocr/tesseract
- Homebrew: https://brew.sh/
- PHP para Windows: https://windows.php.net/download/

---

**DespAPI — Miguel Granville**
Repositório oficial: https://github.com/MiguelGranville/DespAPI