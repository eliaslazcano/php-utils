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

### Intl — `S3Bucket::criarUrlPreAssinada()` (recomendada)
Normaliza acentos do nome de download. Sem ela o método funciona, mas nomes com acentos em forma decomposta
(comum em arquivos vindos de Mac) podem perder letras no nome sem acentos.

Na imagem Docker oficial do PHP (base Debian), adicione ao Dockerfile:
```
apt-get update
apt-get install -y --no-install-recommends libicu-dev
docker-php-ext-install intl
```
Em imagens Alpine, troque o `apt-get` por `apk add --no-cache icu-dev`.

No XAMPP (Windows), remova o `;` da linha `;extension=intl` no `php.ini` e reinicie o Apache.

Confira com `php -m | grep intl`.
