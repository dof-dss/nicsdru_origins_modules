<?php

declare(strict_types=1);

namespace Drupal\origins_qa;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Toolbar integration handler for the QA tools menu.
 */
final class ToolbarHandler implements ContainerInjectionInterface {

  use StringTranslationTrait;

  /**
   * Constructs a ToolbarHandler object.
   *
   * @param \Drupal\Core\Session\AccountProxyInterface $account
   *   The current user.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $string_translation
   *   The string translation service.
   * @param \Drupal\origins_qa\CacheToggle $cacheToggle
   *   The cache toggle service.
   * @param \Drupal\origins_qa\FastlyPagePurger $fastlyPagePurger
   *   The Fastly page purger service.
   */
  public function __construct(
    protected AccountProxyInterface $account,
    TranslationInterface $string_translation,
    protected CacheToggle $cacheToggle,
    protected FastlyPagePurger $fastlyPagePurger,
  ) {
    $this->stringTranslation = $string_translation;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('current_user'),
      $container->get('string_translation'),
      $container->get('origins_qa.cache_toggle'),
      $container->get('origins_qa.fastly_page_purger'),
    );
  }

  /**
   * Builds the QA toolbar tab and tray.
   *
   * @return array<string, mixed>
   *   A render array of toolbar items, keyed by item name.
   *
   * @see hook_toolbar()
   */
  public function toolbar(): array {
    $items['origins_qa'] = [
      '#cache' => [
        'contexts' => ['user.permissions'],
        'tags' => [CacheToggle::CACHE_TAG],
      ],
    ];

    if (!$this->account->hasPermission('view qa toolbar')) {
      return $items;
    }

    $is_production = !$this->cacheToggle->isAvailable();
    $caching_disabled = $this->cacheToggle->isDisabled();

    $links = [
      'qa_accounts' => [
        'title' => $this->t('QA accounts'),
        'url' => Url::fromRoute('origins_qa.manager.list'),
      ],
      'enable_all' => [
        'title' => $this->t('Enable QA accounts'),
        'url' => Url::fromRoute('origins_qa.manager.toggleAll', ['action' => 'enable']),
      ],
      'disable_all' => [
        'title' => $this->t('Disable QA accounts'),
        'url' => Url::fromRoute('origins_qa.manager.toggleAll', ['action' => 'disable']),
      ],
      'toggle_caching' => [
        'title' => $caching_disabled ? $this->t('Enable caching') : $this->t('Disable caching'),
        'url' => Url::fromRoute('origins_qa.caching.toggle', ['status' => $caching_disabled ? 'enable' : 'disable']),
      ],
    ];

    // These options are shown but cannot be used on production. A link
    // without a URL is rendered as plain text by the links theme.
    if ($is_production) {
      foreach (['enable_all', 'disable_all', 'toggle_caching'] as $key) {
        unset($links[$key]['url']);
        $links[$key]['attributes'] = [
          'class' => ['origins-qa-link--disabled'],
          'aria-disabled' => 'true',
          'title' => $this->t('Not available on the production environment.'),
        ];
      }
    }

    if ($this->fastlyPagePurger->isAvailable()) {
      $links['fastly_purge_page'] = [
        'title' => $this->t('Purge this page from Fastly'),
        'url' => Url::fromRoute('origins_qa.fastly.purge_page'),
      ];
    }

    if (!$is_production) {
      $links['delete_test_nodes'] = [
        'title' => $this->t('Delete automated test nodes'),
        'url' => Url::fromRoute('origins_qa.delete_test_nodes'),
      ];
      $links['delete_test_media'] = [
        'title' => $this->t('Delete automated test media'),
        'url' => Url::fromRoute('origins_qa.delete_test_media'),
      ];
    }

    $items['origins_qa'] += [
      '#type' => 'toolbar_item',
      '#weight' => 1001,
      'tab' => [
        '#type' => 'link',
        '#title' => $caching_disabled ? $this->t('QA (caching off)') : $this->t('QA'),
        '#url' => Url::fromRoute('origins_qa.manager.list'),
        '#attributes' => [
          'title' => $this->t('Quality Assurance menu'),
          'class' => ['toolbar-icon', 'toolbar-icon-origins-qa'],
        ],
      ],
      'tray' => [
        '#heading' => $this->t('Quality Assurance menu'),
        'origins_qa_menu' => [
          '#theme' => 'links__toolbar_origins_qa',
          '#links' => $links,
          '#attributes' => [
            'class' => ['toolbar-menu'],
          ],
        ],
      ],
      '#attached' => [
        'library' => ['origins_qa/origins_qa.toolbar'],
      ],
    ];

    return $items;
  }

}
