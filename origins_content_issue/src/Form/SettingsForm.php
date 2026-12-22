<?php

declare(strict_types=1);

namespace Drupal\origins_content_issue\Form;

use Drupal\Component\Utility\DeprecationHelper;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\file\Upload\FormFileUploader;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configure Origins content issue settings for this site.
 */
final class SettingsForm extends ConfigFormBase implements ContainerInjectionInterface {

  /**
   * The file system path to the module.
   */
  protected string $modulePath;

  /**
   * Class constructor.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $type_config,
    ModuleHandlerInterface $module_handler,
    protected RendererInterface $renderer,
    protected EntityFieldManagerInterface $entityFieldManager,
    protected FileSystemInterface $fileSystem,
    protected ?FormFileUploader $formFileUploader = NULL,
  ) {
    parent::__construct($config_factory, $type_config);
    $this->modulePath = $module_handler->getModule('origins_content_issue')->getPath();
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('module_handler'),
      $container->get('renderer'),
      $container->get('entity_field.manager'),
      $container->get('file_system'),
      // @todo Inject directly once the minimum core version is 11.5.
      $container->has(FormFileUploader::class) ? $container->get(FormFileUploader::class) : NULL,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'origins_content_issue_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['origins_content_issue.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {

    $form['notifications'] = [
      '#type' => 'details',
      '#title' => $this->t('Notifications'),
      '#open' => TRUE,
    ];

    $fields = $this->entityFieldManager->getFieldDefinitions('content_issue', 'content_issue');
    $state_values = $fields['state']->getSetting('allowed_values');

    $form['notifications']['issues'] = [
      '#type' => 'html_tag',
      '#tag' => 'strong',
      '#value' => $this->t('Content issues'),
    ];

    $form['notifications']['notify_on_create'] = [
      '#type' => 'checkbox',
      '#description' => $this->t('Email assigned to when a new issue is created.'),
      '#default_value' => (bool) $this->config('origins_content_issue.settings')->get('notify_on_create') ?? TRUE,
      '#wrapper_attributes' => ['class' => ['container-inline']],
    ];

    $notify_reporter = $this->config('origins_content_issue.settings')->get('notify_reporter') ?? '';

    $form['notifications']['notify_state_change_to_reporter'] = [
      '#type' => 'checkboxes',
      '#description' => $this->t('Email issue reporter when the issue state is changed.'),
      '#options' => $state_values,
      '#default_value' => explode(',', $notify_reporter),
      '#wrapper_attributes' => ['class' => ['container-inline']],
    ];

    $form['notifications']['comments'] = [
      '#type' => 'html_tag',
      '#tag' => 'strong',
      '#value' => $this->t('Content issue comments'),
    ];

    $form['notifications']['notify_on_comment'] = [
      '#type' => 'checkbox',
      '#description' => $this->t('Email assigned to and reported by when comments are created or edited.'),
      '#default_value' => (bool) $this->config('origins_content_issue.settings')->get('notify_on_comment') ?? TRUE,
      '#wrapper_attributes' => ['class' => ['container-inline']],
    ];

    $selected_icon = $this->config('origins_content_issue.settings')->get('report_icon') ?? 'icon_report_1.png';

    for ($i = 1; $i <= 6; $i++) {
      $icon_options['icon_report_' . $i . '.png'] = 'Style ' . $i;
    }

    $icon_options['custom'] = $this->t('Custom');

    $form['report_icon'] = [
      '#type' => 'select',
      '#title' => $this->t('Report icon'),
      '#description' => $this->t('Select either a predefined or custom icon that will be shown to users for submitting content issue reports.'),
      '#default_value' => $this->config('origins_content_issue.settings')->get('report_icon'),
      '#options' => $icon_options,
      '#ajax' => [
        'callback' => '::reportIcon',
        'disable-refocus' => FALSE,
        'event' => 'change',
        'wrapper' => 'icon-preview',
        'progress' => [
          'type' => 'none',
          'message' => $this->t('Previewing icon'),
        ],
      ]
    ];

    $form['custom_icon'] = [
      '#type' => 'file',
      '#description' => $this->t('Allowed file types: gif, png, jpg, jpeg'),
      '#states' => [
        'visible' => [
          ':input[name="report_icon"]' => ['value' => 'custom'],
        ],
      ],
    ];

    $markup = [
      '#theme' => 'image',
      '#width' => 40,
      '#height' => 20,
      '#uri' => $this->modulePath . '/assets/' . $selected_icon,
      '#prefix' => '<div id="icon-preview">',
      '#suffix' => '</div>',
    ];

    if ($selected_icon == 'custom') {
      $custom_icon_url = $this->config('origins_content_issue.settings')->get('custom_icon_url') ?? '';
      $markup['#uri'] = $custom_icon_url;
    }

    $markup = $this->renderer->render($markup);

    $form['report_icon_preview'] = [
      '#type' => 'item',
      '#markup' => $markup,
      '#title' => $this->t('Icon preview'),
    ];

    if ($selected_icon = $form_state->getValue('report_icon')) {
      $form['report_icon_preview']['#markup'] = '<div id="icon-preview">image ' . $selected_icon . '</div>';
    }

    return parent::buildForm($form, $form_state);
  }

  /**
   * AJAX callback for the report icon preview.
   */
  public function reportIcon(array &$form, FormStateInterface $form_state) {
    $selected_icon = $form_state->getValue('report_icon');

    $markup = [
      '#theme' => 'image',
      '#uri' => $this->modulePath . '/assets/' . $selected_icon,
      '#width' => 40,
      '#height' => 20,
      '#prefix' => '<div id="icon-preview">',
      '#suffix' => '</div>',
    ];

    if ($selected_icon === 'custom') {
      $custom_icon_url = $this->config('origins_content_issue.settings')->get('custom_icon_url') ?? '';

      if (empty($custom_icon_url)) {
        $markup = [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#value' => $this->t('No custom icon saved.'),
          '#prefix' => '<div id="icon-preview">',
          '#suffix' => '</div>',
        ];
      }
    }

    return [$markup];
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    $custom_icon = $form_state->getValue('custom_icon');

    if (!empty($custom_icon) && $form_state->getValue('report_icon') == 'custom') {
      if (!in_array($custom_icon['' . "\0" . 'Symfony\\Component\\HttpFoundation\\File\\UploadedFile' . "\0" . 'mimeType'], [
        'image/png',
        'image/gif',
        'image/jpeg'
      ])) {
        $form_state->setErrorByName('custom_icon', $this->t('Custom icon file is not a valid format.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {

    $form_values = $form_state->getValues();

    $notify_reporter = array_filter($form_values['notify_state_change_to_reporter']);

    $report_icon = $form_state->getValue('report_icon');

    if ($form_values['report_icon'] == 'custom') {
      $validators = ['FileExtension' => ['gif png jpg jpeg']];
      $custom_icon_directory = 'public://origins_content_issue/';

      $this->fileSystem->prepareDirectory($custom_icon_directory, FileSystemInterface::CREATE_DIRECTORY);

      // Handle the upload manually.
      $file = DeprecationHelper::backwardsCompatibleCall(
        \Drupal::VERSION,
        '11.5.0',
        fn () => $this->formFileUploader->saveFormUploadedFiles('custom_icon', $validators, $custom_icon_directory, 0, FileExists::Replace),
        fn () => file_save_upload('custom_icon', $validators, $custom_icon_directory, 0, FileExists::Replace),
      );
      if ($file) {
        $file->setPermanent();
        $file->save();

        $this->config('origins_content_issue.settings')
          ->set('custom_icon_url', $file->createFileUrl())
          ->save();
      }
    }

    $this->config('origins_content_issue.settings')
      ->set('report_icon', $report_icon)
      ->set('notify_on_create', $form_values['notify_on_create'])
      ->set('notify_reporter', implode(',', $notify_reporter))
      ->set('notify_on_comment', $form_values['notify_on_comment'])
      ->save();
    parent::submitForm($form, $form_state);
  }

}
