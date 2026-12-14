<?php

namespace Drupal\stanford_profile_helper\EventSubscriber;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\State\StateInterface;
use Drupal\layout_builder\Event\SectionComponentBuildRenderArrayEvent;
use Drupal\layout_builder\LayoutBuilderEvents;
use Drupal\node\NodeInterface;
use Drupal\stanford_profile_helper\StanfordDefaultContentInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Entity event subscriber service.
 */
class EntityEventSubscriber implements EventSubscriberInterface {

  /**
   * Block ids of the taxonomy menus, once loaded.
   *
   * @var string[]|null
   */
  protected ?array $taxonomyMenuIds = NULL;

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      LayoutBuilderEvents::SECTION_COMPONENT_BUILD_RENDER_ARRAY => 'prepareLayoutBuilderComponent',
    ];
  }

  /**
   * Event subscriber constructor.
   *
   * @param \Drupal\stanford_profile_helper\StanfordDefaultContentInterface $defaultContent
   *   Default content importer service.
   * @param \Drupal\Core\State\StateInterface $state
   *   Core state service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Core entity type manager service.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   Route match service.
   *
   * @codeCoverageIgnore
   */
  public function __construct(
    protected StanfordDefaultContentInterface $defaultContent,
    protected StateInterface $state,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected RouteMatchInterface $routeMatch,
  ) {}

  /**
   * Modify the component build for layout builder.
   *
   * @param \Drupal\layout_builder\Event\SectionComponentBuildRenderArrayEvent $event
   *   Triggered event.
   */
  public function prepareLayoutBuilderComponent(SectionComponentBuildRenderArrayEvent $event) {
    $menus = self::getTaxonomyMenuIds();

    $component_config = $event->getComponent()->get('configuration');
    if ($component_config['id'] == 'printable_links_block:node') {
      $node = $this->routeMatch->getParameter('node');
      if (
        $node instanceof NodeInterface &&
        $node->bundle() == 'stanford_media' &&
        !$node->get('su_media_transcript')->count()
      ) {
        $event->setBuild([]);
      }
    }
    if (in_array($component_config['id'], $menus)) {
      // Always display the label for taxonomy menus due to the twig template.
      $build = $event->getBuild();
      $build['#configuration']['label_display'] = 'visible';
      $event->setBuild($build);
    }
  }

  /**
   * Get the list of all taxonomy menus.
   *
   * @return string[]
   *   Menu id strings.
   */
  protected function getTaxonomyMenuIds(): array {
    if (isset($this->taxonomyMenuIds)) {
      return $this->taxonomyMenuIds;
    }

    $this->taxonomyMenuIds = [];
    $tax_menus = $this->entityTypeManager->getStorage('taxonomy_menu')
      ->loadMultiple();
    foreach ($tax_menus as $menu) {
      $this->taxonomyMenuIds[] = 'system_menu_block:' . $menu->getMenu();
    }
    return $this->taxonomyMenuIds;
  }

}
