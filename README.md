# PhpHelpers
Helpers em PHP que simplificam algoritmos do cotidiano em funções

## Instalação
```
composer require eliaslazcano/helpers
```

## Dependências opcionais
Alguns recursos dependem de pacotes ou extensões que não são instalados automaticamente.
Instale apenas se for usar o recurso correspondente.

### Imagick — `GdUtils::tratarAssinaturaAdaptativa()`
Requer a extensão `imagick` do PHP. Na imagem Docker oficial do PHP (base Debian), adicione ao Dockerfile:
```
apt-get update
apt-get install -y --no-install-recommends libmagickwand-dev
pecl install imagick
docker-php-ext-enable imagick
```
Confira com `php -m | grep imagick`.

### AWS SDK — `S3Bucket`
```
composer require aws/aws-sdk-php
```
A extensão `intl` é recomendada para `S3Bucket::criarUrlPreAssinada()` normalizar acentos do nome de download.
