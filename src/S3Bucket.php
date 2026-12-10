<?php

namespace Eliaslazcano\Helpers;

use Aws\CommandInterface;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use Exception;
use LogicException;
use Normalizer;
use Psr\Http\Message\StreamInterface;

/**
 * Base para acesso a um bucket S3. Crie uma classe filha sobrepondo apenas as constantes:
 *
 * class MeuBucket extends S3Bucket {
 *   protected const REGIAO = 'us-east-1';
 *   protected const BUCKET = 'meu-bucket';
 *   protected const CHAVE_ACESSO = '...';
 *   protected const CHAVE_SECRETA = '...';
 * }
 *
 * As constantes precisam ser declaradas como protected (ou public) na classe filha.
 */
abstract class S3Bucket
{
  protected const REGIAO = ''; //us-east-1
  protected const BUCKET = '';
  protected const CLASSE_PADRAO = 'STANDARD'; //STANDARD|REDUCED_REDUNDANCY|STANDARD_IA|ONEZONE_IA|INTELLIGENT_TIERING|GLACIER|DEEP_ARCHIVE|OUTPOSTS|GLACIER_IR|SNOW|EXPRESS_ONEZONE|FSX_OPENZFS
  protected const CHAVE_ACESSO = ''; //IAM key
  protected const CHAVE_SECRETA = ''; //IAM secret
  private S3Client $client;

  public function __construct()
  {
    if (!class_exists(S3Client::class)) {
      throw new LogicException('S3Bucket requer o pacote aws/aws-sdk-php. Instale com: composer require aws/aws-sdk-php');
    }
    if (static::REGIAO === '' || static::BUCKET === '') {
      throw new LogicException(static::class . ' precisa definir as constantes REGIAO e BUCKET.');
    }
    $this->client = new S3Client([
      'version' => 'latest',
      'region'  => static::REGIAO,
      'credentials' => [
        'key'    => static::CHAVE_ACESSO,
        'secret' => static::CHAVE_SECRETA,
      ],
    ]);
  }

  /**
   * @param string $caminhoOrigem Caminho até o arquivo que deseja upar, incluindo o nome do arquivo.
   * @param string $caminhoBucket Caminho para o arquivo no bucket, incluindo o nome do arquivo. Se já existir será sobrescrito.
   * @param string|null $classe Classe de armazenamento do arquivo. Se omitida, usa CLASSE_PADRAO.
   * @return string URL do arquivo no bucket. Ex: https://meu-bucket.s3.amazonaws.com/pasta/arquivo.pdf
   * @throws Exception Falha para realizar o upload do arquivo.
   */
  public function uploadArquivo(string $caminhoOrigem, string $caminhoBucket, ?string $classe = null): string
  {
    try {
      $r = $this->client->execute($this->comandoUpload($caminhoOrigem, $caminhoBucket, $classe));
      return $r['ObjectURL'];
    } catch (S3Exception $e) {
      throw self::converterExcecao($e);
    }
  }

  /**
   * Monta (sem executar) o comando de upload. Serve para disparar muitos uploads em paralelo com
   * Aws\CommandPool (ex: scripts de migração em massa), já que executar um a um satura o tempo de
   * execução com a latência de rede de cada requisição.
   * @param string|null $classe Classe de armazenamento do arquivo. Se omitida, usa CLASSE_PADRAO.
   */
  public function comandoUpload(string $caminhoOrigem, string $caminhoBucket, ?string $classe = null): CommandInterface
  {
    return $this->client->getCommand('PutObject', [
      'Bucket' => static::BUCKET,
      'Key' => $caminhoBucket,
      'SourceFile' => $caminhoOrigem,
      'StorageClass' => $classe ?? static::CLASSE_PADRAO,
    ]);
  }

  /** Nome do bucket S3. */
  public static function nome(): string
  {
    return static::BUCKET;
  }

  /** Classe de armazenamento usada quando nenhuma é especificada explicitamente. */
  public static function classePadrao(): string
  {
    return static::CLASSE_PADRAO;
  }

  /** Cliente S3 cru, para uso avançado fora desta classe (ex: Aws\CommandPool). */
  public function client(): S3Client
  {
    return $this->client;
  }

  /**
   * Obtem uma URL pre-assinada (temporaria) para baixar um arquivo no bucket.
   * @param string $caminhoBucket Caminho para o arquivo no bucket, incluindo o nome do arquivo.
   * @param string $tempoExpiracao Tempo de vida da URL, Ex: "+10 minutes" ou "+1 hour".
   * @param string|null $nomeDownload Se informado, sobrescreve o nome com que o navegador salva o arquivo
   * (sem isso, usaria o nome cru do objeto no bucket).
   * @param string|null $contentType Se informado, sobrescreve o Content-Type da resposta.
   * @return string URL pre-assinada com tempo para expirar.
   */
  public function criarUrlPreAssinada(string $caminhoBucket, string $tempoExpiracao = '+10 minutes', ?string $nomeDownload = null, ?string $contentType = null): string
  {
    $params = ['Bucket' => static::BUCKET, 'Key' => $caminhoBucket];
    if ($nomeDownload) {
      $nomeNfc = class_exists('Normalizer') ? Normalizer::normalize($nomeDownload, Normalizer::FORM_C) : $nomeDownload;
      $nomeAscii = StringHelper::removeAccents($nomeNfc ?: $nomeDownload);
      $nomeAscii = preg_replace('/[^\x20-\x7E]|["\\\\]/', '', $nomeAscii); // remove não-ASCII, aspas e barra invertida (quebrariam o header)
      $params['ResponseContentDisposition'] = "inline; filename=\"$nomeAscii\"; filename*=UTF-8''" . rawurlencode($nomeDownload);
    }
    if ($contentType) $params['ResponseContentType'] = $contentType;

    $r = $this->client->createPresignedRequest(
      $this->client->getCommand('GetObject', $params),
      $tempoExpiracao
    );
    return (string) $r->getUri();
  }

  /**
   * Confere se as credenciais do bucket estão configuradas. Usado para decidir se o armazenamento em nuvem
   * está habilitado ou se o sistema deve continuar salvando arquivos localmente.
   * @return bool
   */
  public static function ativo(): bool
  {
    return static::CHAVE_ACESSO !== '' && static::CHAVE_SECRETA !== '';
  }

  /**
   * Baixa o conteúdo de um arquivo do bucket.
   * @param string $caminhoBucket Caminho para o arquivo no bucket, incluindo o nome do arquivo.
   * @return string Conteúdo binário do arquivo.
   * @throws Exception Falha ao baixar o arquivo.
   */
  public function baixarConteudo(string $caminhoBucket): string
  {
    return (string) $this->baixarStream($caminhoBucket);
  }

  /**
   * Obtem um stream (leitura sob demanda, sem carregar tudo na memória de uma vez) do conteúdo de um arquivo
   * do bucket. Útil para incluir o arquivo num ZIP em streaming, por exemplo.
   * @param string $caminhoBucket Caminho para o arquivo no bucket, incluindo o nome do arquivo.
   * @return StreamInterface
   * @throws Exception Falha ao baixar o arquivo.
   */
  public function baixarStream(string $caminhoBucket): StreamInterface
  {
    try {
      $r = $this->client->getObject(['Bucket' => static::BUCKET, 'Key' => $caminhoBucket]);
      return $r['Body'];
    } catch (S3Exception $e) {
      throw self::converterExcecao($e);
    }
  }

  /**
   * Exclui um arquivo do bucket.
   * @param string $caminhoBucket Caminho para o arquivo no bucket, incluindo o nome do arquivo.
   * @throws Exception Falha ao excluir o arquivo.
   */
  public function excluir(string $caminhoBucket): void
  {
    try {
      $this->client->deleteObject(['Bucket' => static::BUCKET, 'Key' => $caminhoBucket]);
    } catch (S3Exception $e) {
      throw self::converterExcecao($e);
    }
  }

  /**
   * Copia um arquivo de um caminho para outro dentro do mesmo bucket.
   * @param string $caminhoBucketOrigem Caminho de origem, incluindo o nome do arquivo.
   * @param string $caminhoBucketDestino Caminho de destino, incluindo o nome do arquivo. Se já existir será sobrescrito.
   * @throws Exception Falha ao copiar o arquivo.
   */
  public function copiar(string $caminhoBucketOrigem, string $caminhoBucketDestino): void
  {
    try {
      $this->client->copyObject([
        'Bucket' => static::BUCKET,
        // CopySource precisa estar URL-encoded (o SDK não faz isso); mantém as barras do caminho.
        'CopySource' => static::BUCKET . '/' . str_replace('%2F', '/', rawurlencode($caminhoBucketOrigem)),
        'Key' => $caminhoBucketDestino,
      ]);
    } catch (S3Exception $e) {
      throw self::converterExcecao($e);
    }
  }

  private static function converterExcecao(S3Exception $e): Exception
  {
    return new Exception($e->getAwsErrorMessage() ?? $e->getMessage(), (int) $e->getStatusCode(), $e);
  }
}
