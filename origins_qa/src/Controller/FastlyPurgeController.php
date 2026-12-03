<?php

declare(strict_types=1);

namespace Drupal\origins_qa\Controller;

use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\origins_qa\FastlyPagePurger;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Purges the referring page from the Fastly cache.
 */
final class FastlyPurgeController extends ControllerBase {

  /**
   * Constructs a FastlyPurgeController object.
   *
   * @param \Drupal\origins_qa\FastlyPagePurger $purger
   *   The Fastly page purger service.
   */
  public function __construct(
    protected FastlyPagePurger $purger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('origins_qa.fastly_page_purger'),
    );
  }

  /**
   * Purges the referring page then returns the user to it.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   A redirect back to the referring page, or the front page.
   *
   * @throws \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException
   *   Thrown when Fastly is not enabled or the API token is missing.
   */
  public function purge(Request $request): RedirectResponse {
    if (!$this->purger->isAvailable()) {
      throw new AccessDeniedHttpException('Fastly purging is not available on this environment.');
    }

    $referer = (string) $request->headers->get('referer', '');
    if ($referer === '' || !UrlHelper::externalIsLocal($referer, $request->getSchemeAndHttpHost() . '/')) {
      $this->messenger()->addError($this->t('Unable to determine the page to purge.'));
      return new RedirectResponse(Url::fromRoute('<front>')->toString());
    }

    if ($this->purger->purge($referer)) {
      $this->messenger()->addStatus($this->t('This page has been purged from Fastly.'));
    }
    else {
      $this->messenger()->addError($this->t('Unable to purge this page from Fastly. Check the logs for details.'));
    }

    return new RedirectResponse($referer);
  }

}
