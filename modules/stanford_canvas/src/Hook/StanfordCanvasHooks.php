<?php

declare(strict_types=1);

namespace Drupal\stanford_canvas\Hook;

use Drupal\canvas\Entity\Component;
use Drupal\canvas\Entity\ComponentInterface;
use Drupal\canvas\Entity\Folder;
use Drupal\canvas\Entity\JavaScriptComponent;
use Drupal\canvas\Entity\Page;
use Drupal\canvas\Hook\PageHooks;
use Drupal\canvas\Plugin\Canvas\ComponentSource\JsComponent;
use Drupal\canvas\PropShape\CandidateStorablePropShape;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\Display\EntityFormDisplayInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Attribute\RemoveHook;
use Drupal\Core\Menu\MenuLinkInterface;
use Drupal\Core\Menu\MenuLinkManagerInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Utility\Token;

/**
 * Hook implementations for Drupal Canvas.
 *
 * Canvas unchecks "Generate automatic URL alias" on every Canvas page save.
 * Canvas pages have a Pathauto pattern, like basic pages, so let Pathauto
 * decide: new pages get an automatic alias, and editors can uncheck it.
 */
#[RemoveHook('canvas_page_presave', class: PageHooks::class, method: 'ensurePathautoSkipped')]
class StanfordCanvasHooks {

  use StringTranslationTrait;

  /**
   * Site text formats to use in place of Canvas's locked formats.
   *
   * Keyed by the Canvas format. The first format in each list is the default.
   * Canvas's inline format has no site equivalent: both site formats allow
   * block markup, so `x-formatting-context: inline` props keep the Canvas one.
   */
  const FORMAT_MAP = [
    'canvas_html_block' => ['stanford_html'],
  ];

  /**
   * Menu link field on Canvas pages, matching the one on stanford_page nodes.
   */
  const MENU_LINK_FIELD = 'field_menulink';

  public function __construct(
    protected MenuLinkManagerInterface $menuLinkManager,
    protected Token $token,
    protected ConfigFactoryInterface $configFactory,
    protected EntityTypeBundleInfoInterface $bundleInfo,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_create() for Canvas code components.
   *
   * A content entity reference prop needs `dataDependencies.entityFields` to
   * tell Canvas which entities it references. Headless front ends declare
   * them in each component's component.yml, but the front end SDK doesn't send
   * them to Drupal and Canvas's headless sync doesn't read them, so a new
   * component with such a prop fails validation. Default each such prop to
   * the title of any node. The front end gets each reference's url and title,
   * and loads anything else it needs itself.
   *
   * The headless sync validates a newly created component before it saves or
   * updates the stored one, so this runs on create, and again on save for a
   * stored component that has none.
   */
  #[Hook('js_component_create')]
  #[Hook('js_component_presave')]
  public function jsComponentCreate(JavaScriptComponent $js_component): void {
    if (!$js_component->isExternal() || $js_component->get('dataDependencies')) {
      return;
    }
    $props = array_keys($js_component->getContentEntityReferenceProps());
    $bundles = array_keys($this->bundleInfo->getBundleInfo('node'));
    if (!$props || !$bundles) {
      return;
    }
    sort($bundles);
    // An entity field expression: the `value` of the `title` field of the
    // referenced node. It references every bundle, and the storable prop shape
    // alter below widens the field to every bundle too.
    // @see \Drupal\canvas\PropExpressions\StructuredData\FieldPropExpression::__toString()
    $expression = 'ℹ︎␜entity:node:' . implode('|', $bundles) . '␝title␞␟value';
    $js_component->set('dataDependencies', [
      'entityFields' => array_fill_keys($props, [$expression]),
    ]);
  }

  /**
   * Implements hook_ENTITY_TYPE_insert() and hook_ENTITY_TYPE_update().
   *
   * Canvas puts every new component in the folder its source names, "Other"
   * for JavaScript components, and the headless sync can't name another. Move
   * the front end's components into their own folder instead. Updates count
   * too: the sync can turn an existing component of the same name into the
   * front end's.
   *
   * Components saved by a config import or an install from existing config
   * are skipped: their folder is part of the same import, and creating one
   * here would duplicate it.
   */
  #[Hook('component_insert')]
  #[Hook('component_update')]
  public function componentInsert(ComponentInterface $component): void {
    if ($component->isSyncing()) {
      return;
    }
    $this->moveToFrontendFolder($component);
  }

  /**
   * Moves a headless front end's component into the front end folder.
   *
   * The folder name is the site's `stanford_canvas.settings:frontend_folder`,
   * so each site can name the folder after the front end it uses.
   *
   * @param \Drupal\canvas\Entity\ComponentInterface $component
   *   Canvas component.
   */
  public function moveToFrontendFolder(ComponentInterface $component): void {
    if ($component->get('source') !== JsComponent::SOURCE_PLUGIN_ID) {
      return;
    }
    $js_component = JavaScriptComponent::load($component->get('source_local_id'));
    if (!$js_component?->isExternal()) {
      return;
    }

    $folder_name = $this->configFactory->get('stanford_canvas.settings')->get('frontend_folder') ?: 'Components';
    $current = Folder::loadByItemAndConfigEntityTypeId($component->id(), Component::ENTITY_TYPE_ID);
    if ($current?->label() === $folder_name) {
      return;
    }
    $current?->removeItem($component->id())->save();

    $folder = Folder::loadByNameAndConfigEntityTypeId($folder_name, Component::ENTITY_TYPE_ID) ?? Folder::create([
      'name' => $folder_name,
      'weight' => -10,
      'status' => TRUE,
      'configEntityTypeId' => Component::ENTITY_TYPE_ID,
    ]);
    $folder->addItems([$component->id()])->save();
  }

  /**
   * Implements hook_ENTITY_TYPE_access() for Canvas folders.
   *
   * With a headless front end, the component library only offers components
   * that front end registered, but it still lists every folder. Hide component
   * folders that hold none of them, so editors don't see empty categories.
   * Without a headless front end, every folder stays visible.
   */
  #[Hook('folder_access')]
  public function folderAccess(Folder $folder, string $operation, AccountInterface $account): AccessResultInterface {
    if ($operation !== 'view' || $folder->get('configEntityTypeId') !== 'component') {
      return AccessResult::neutral();
    }

    $settings = $this->configFactory->get('canvas_headless.settings');
    $frontends = $settings->get('frontends') ?? [];
    $result = AccessResult::neutral()->addCacheableDependency($settings)->addCacheableDependency($folder);
    if (!$frontends) {
      return $result;
    }

    $frontend_components = array_merge(...array_map(fn(array $frontend) => $frontend['components'] ?? [], $frontends));
    if (array_intersect($folder->get('items') ?? [], $frontend_components)) {
      return $result;
    }
    return AccessResult::forbidden('The folder has no components the headless front end can render.')
      ->addCacheableDependency($settings)
      ->addCacheableDependency($folder);
  }

  /**
   * Implements hook_canvas_storable_prop_shape_alter().
   *
   * Rich text props (`contentMediaType: text/html`) are edited with the site's
   * own text formats, so editors get the same toolbar, filters, Linkit and
   * media embeds as everywhere else.
   */
  #[Hook('canvas_storable_prop_shape_alter')]
  public function storablePropShapeAlter(CandidateStorablePropShape $storable_prop_shape): void {
    // Canvas limits a content entity reference prop to one bundle, the first
    // its entity fields name. Like the Teaser paragraph, let node references
    // pick any content type: components only read fields every type has.
    if (($storable_prop_shape->fieldStorageSettings['target_type'] ?? NULL) === 'node' && isset($storable_prop_shape->fieldInstanceSettings['handler_settings']['target_bundles'])) {
      $storable_prop_shape->fieldInstanceSettings['handler_settings']['target_bundles'] = NULL;
      return;
    }

    $allowed_formats = $storable_prop_shape->fieldInstanceSettings['allowed_formats'] ?? NULL;
    if (!is_array($allowed_formats) || count($allowed_formats) !== 1) {
      return;
    }

    $canvas_format = reset($allowed_formats);
    if (isset(self::FORMAT_MAP[$canvas_format])) {
      $storable_prop_shape->fieldInstanceSettings['allowed_formats'] = self::FORMAT_MAP[$canvas_format];
    }
  }

  /**
   * Implements hook_entity_form_display_alter().
   *
   * Canvas pages have no stored form display: Canvas builds one from its base
   * field definitions, and saving one fails on the `components` field's
   * placeholder widget. Add the menu widget to the runtime display instead.
   */
  #[Hook('entity_form_display_alter')]
  public function entityFormDisplayAlter(EntityFormDisplayInterface $form_display, array $context): void {
    if ($context['entity_type'] !== 'canvas_page' || $form_display->getComponent(self::MENU_LINK_FIELD)) {
      return;
    }
    $form_display->setComponent(self::MENU_LINK_FIELD, [
      'type' => 'menu_link_default',
      'weight' => 50,
    ]);
  }

  /**
   * Implements hook_token_info().
   */
  #[Hook('token_info')]
  public function tokenInfo(): array {
    $info['tokens']['canvas_page']['menu-link'] = [
      'name' => $this->t('Menu link'),
      'description' => $this->t("The menu link for this page."),
      'type' => 'menu-link',
    ];
    return $info;
  }

  /**
   * Implements hook_tokens().
   *
   * Provides [canvas_page:menu-link] and its chained tokens, the same way the
   * Token module provides [node:menu-link], so Canvas page aliases can follow
   * the menu hierarchy like stanford_page aliases do.
   */
  #[Hook('tokens')]
  public function tokens(string $type, array $tokens, array $data, array $options, BubbleableMetadata $bubbleable_metadata): array {
    $replacements = [];
    if ($type !== 'canvas_page' || !($data['canvas_page'] ?? NULL) instanceof Page) {
      return $replacements;
    }

    $link = $this->getMenuLink($data['canvas_page']);
    if (!$link) {
      return $replacements;
    }

    if (isset($tokens['menu-link'])) {
      $replacements[$tokens['menu-link']] = $link->getTitle();
    }
    if ($menu_tokens = $this->token->findWithPrefix($tokens, 'menu-link')) {
      $replacements += $this->token->generate('menu-link', $menu_tokens, ['menu-link' => $link], $options, $bubbleable_metadata);
    }
    return $replacements;
  }

  /**
   * Gets the menu link for a Canvas page.
   *
   * @param \Drupal\canvas\Entity\Page $page
   *   Canvas page.
   *
   * @return \Drupal\Core\Menu\MenuLinkInterface|null
   *   The page's menu link, if it has one.
   */
  protected function getMenuLink(Page $page): ?MenuLinkInterface {
    // The menu link field's own link, when the page has one.
    if ($page->hasField(self::MENU_LINK_FIELD) && !$page->get(self::MENU_LINK_FIELD)->isEmpty()) {
      /** @var \Drupal\menu_link\Plugin\Field\FieldType\MenuLinkItem $item */
      $item = $page->get(self::MENU_LINK_FIELD)->first();
      $plugin_id = $item->getMenuPluginId();
      if ($this->menuLinkManager->hasDefinition($plugin_id)) {
        return $this->menuLinkManager->createInstance($plugin_id);
      }
    }

    // Otherwise, any menu link that points at the page.
    if ($page->isNew()) {
      return NULL;
    }
    $url = $page->toUrl();
    $links = $this->menuLinkManager->loadLinksByRoute($url->getRouteName(), $url->getRouteParameters());
    return $links ? reset($links) : NULL;
  }

}
