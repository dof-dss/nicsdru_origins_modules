<?php

declare(strict_types=1);

namespace Drupal\origins_qa;

use Drupal\fastly\Api as FastlyApi;
use Psr\Log\LoggerInterface;

/**
 * Purges individual pages from the Fastly cache.
 */
class FastlyPagePurger {

  /**
   * Environment variable holding the Fastly API token.
   */
  public const TOKEN_ENV_VAR = 'FASTLY_API_TOKEN';

  /**
   * Constructs a FastlyPagePurger object.
   *
   * @param \Psr\Log\LoggerInterface $logger
   *   The origins_qa logger channel.
   * @param \Drupal\fastly\Api|null $fastlyApi
   *   The Fastly API service, if the Fastly module is enabled.
   */
  public function __construct(
    protected LoggerInterface $logger,
    protected ?FastlyApi $fastlyApi = NULL,
  ) {}

  /**
   * Whether page purging is available.
   *
   * @return bool
   *   TRUE if the Fastly module is enabled and the API token is set.
   */
  public function isAvailable(): bool {
    return $this->fastlyApi !== NULL && !empty(getenv(self::TOKEN_ENV_VAR));
  }

  /**
   * Purges a single URL from Fastly.
   *
   * @param string $url
   *   The absolute URL to purge.
   *
   * @return bool
   *   TRUE if the purge succeeded, FALSE otherwise.
   */
  public function purge(string $url): bool {
    if (!$this->isAvailable()) {
      return FALSE;
    }

    try {
      $result = (bool) $this->fastlyApi->purgeUrl($url);
    }
    catch (\Throwable $error) {
      $this->logger->error('Unable to purge @url from Fastly: @error', [
        '@url' => $url,
        '@error' => $error->getMessage(),
      ]);
      return FALSE;
    }

    if ($result) {
      $this->logger->notice('Purged @url from Fastly.', ['@url' => $url]);
    }
    return $result;
  }

}
