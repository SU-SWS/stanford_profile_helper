<?php

namespace Drupal\Tests\stanford_policy\Kernel\EventSubscriber;

use Drupal\config_pages\Entity\ConfigPages;
use Drupal\config_pages\Entity\ConfigPagesType;
use Drupal\Core\Form\FormState;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Session\AccountInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\stanford_fields\Form\StanfordFieldBookAdminEditForm;
use Drupal\stanford_policy\Hook\StanfordPolicyHooks;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;

/**
 * Kernel tests for policy title prefixes in the book outline.
 */
#[RunTestsInSeparateProcesses]
#[Group('stanford_policy')]
class StanfordPolicySubscriberTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'user',
    'system',
    'field',
    'text',
    'book',
    'stanford_policy',
    'config_pages',
  ];

  /**
   * Top level policy book node.
   *
   * @var \Drupal\node\NodeInterface
   */
  protected $book;

  /**
   * Policy node in the book.
   *
   * @var \Drupal\node\NodeInterface
   */
  protected $node;

  /**
   * Policy node nested under another policy node in the book.
   *
   * @var \Drupal\node\NodeInterface
   */
  protected $childNode;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installEntitySchema('user');
    $this->installEntitySchema('config_pages');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('book', 'book');

    ConfigPagesType::create([
      'id' => 'policy_settings',
      'menu' => ['path' => '/foo'],
      'context' => [],
    ])->save();

    $fields = [
      'su_policy_prefix_first',
      'su_policy_prefix_sec',
      'su_policy_prefix_third',
    ];
    foreach ($fields as $field_name) {
      FieldStorageConfig::create([
        'entity_type' => 'config_pages',
        'field_name' => $field_name,
        'type' => 'string',
        'cardinality' => 1,
      ])->save();
      FieldConfig::create([
        'field_name' => $field_name,
        'entity_type' => 'config_pages',
        'bundle' => 'policy_settings',
      ])->save();
    }

    Role::create(['id' => AccountInterface::ANONYMOUS_ROLE])->save();
    Role::load(RoleInterface::ANONYMOUS_ID)->grantPermission('access content')->save();
    NodeType::create(['type' => 'stanford_policy'])->save();

    \Drupal::configFactory()->getEditable('book.settings')
      ->set('allowed_types', [
        ['content_type' => 'stanford_policy', 'child_type' => 'stanford_policy'],
      ])
      ->save();

    $fields = [
      'su_policy_title' => 'string',
      'su_policy_chapter' => 'string',
      'su_policy_subchapter' => 'string',
      'su_policy_policy_num' => 'string',
      'su_policy_auto_prefix' => 'boolean',
    ];
    foreach ($fields as $field_name => $field_type) {
      FieldStorageConfig::create([
        'entity_type' => 'node',
        'field_name' => $field_name,
        'type' => $field_type,
        'cardinality' => 1,
      ])->save();
      FieldConfig::create([
        'field_name' => $field_name,
        'entity_type' => 'node',
        'bundle' => 'stanford_policy',
      ])->save();
    }

    $this->book = Node::create([
      'type' => 'stanford_policy',
      'title' => 'book foo_bar',
      'su_policy_title' => 'book FOO_BAR',
      'su_policy_auto_prefix' => 1,
    ]);
    $this->book->book = [
      'nid' => NULL,
      'bid' => 'new',
      'pid' => -1,
      'parent_depth_limit' => '9',
    ];
    $this->book->save();

    $this->node = Node::create([
      'type' => 'stanford_policy',
      'title' => 'chapter bar_foo',
      'su_policy_title' => 'chapter BAR_FOO',
      'su_policy_auto_prefix' => 1,
    ]);
    $this->node->book = [
      'nid' => NULL,
      'bid' => $this->book->id(),
      'pid' => $this->book->id(),
      'parent_depth_limit' => 9,
      'has_children' => 0,
      'weight' => 0,
    ];
    $this->node->save();

    $this->childNode = Node::create([
      'type' => 'stanford_policy',
      'title' => 'article foo_bar_baz',
      'su_policy_title' => 'article FOO_BAR_BAZ',
      'su_policy_auto_prefix' => 1,
    ]);
    $this->childNode->book = [
      'nid' => NULL,
      'bid' => $this->book->id(),
      'pid' => $this->node->id(),
      'parent_depth_limit' => 9,
      'has_children' => 0,
      'weight' => 0,
    ];
    $this->childNode->save();
  }

  /**
   * Test policy titles get numeric prefixes from their book position.
   */
  public function testNumberPrefix() {
    /** @var \Drupal\book\BookManagerInterface $book_manager */
    $book_manager = \Drupal::service('book.manager');
    $book_tree_data = $book_manager->bookSubtreeData($book_manager->loadBookLink($this->book->id()));
    $this->assertNotEmpty(reset($book_tree_data)['below']);

    $book_tree_data = $book_manager->bookSubtreeData($book_manager->loadBookLink($this->node->id()));
    $this->assertNotEmpty(reset($book_tree_data)['below']);

    \Drupal::service('module_installer')->install(['stanford_fields']);
    $this->childNode->save();

    $this->assertStringStartsWith('1. ', Node::load($this->node->id())
      ->label());
    $this->assertStringStartsWith('1.1 ', Node::load($this->childNode->id())
      ->label());
  }

  /**
   * Test the uppercase alphabetic prefix setting.
   */
  public function testUpperCaseAlpha() {
    ConfigPages::create([
      'type' => 'policy_settings',
      'su_policy_prefix_first' => 'alpha_uppercase',
      'su_policy_prefix_sec' => 'roman_numeral_lowercase',
      'context' => 'a:0:{}',
    ])->save();

    \Drupal::service('module_installer')->install(['stanford_fields']);
    $this->node->save();

    $reloaded_node = Node::load($this->node->id());
    $this->assertStringStartsWith('A. ', $reloaded_node->label());

    $reloaded_node = Node::load($this->childNode->id());
    $this->assertStringStartsWith('A.i ', $reloaded_node->label());
  }

  /**
   * Test the lowercase alphabetic prefix setting.
   */
  public function testLowerCaseAlpha() {
    ConfigPages::create([
      'type' => 'policy_settings',
      'su_policy_prefix_first' => 'alpha_lowercase',
      'su_policy_prefix_sec' => 'roman_numeral_uppercase',
      'context' => 'a:0:{}',
    ])->save();

    \Drupal::service('module_installer')->install(['stanford_fields']);
    $this->node->save();

    $reloaded_node = Node::load($this->node->id());
    $this->assertStringStartsWith('a. ', $reloaded_node->label());

    $reloaded_node = Node::load($this->childNode->id());
    $this->assertStringStartsWith('a.I ', $reloaded_node->label());
  }

  /**
   * Test the uppercase roman numeral prefix setting.
   */
  public function testUpperCaseRomanNumeral() {
    ConfigPages::create([
      'type' => 'policy_settings',
      'su_policy_prefix_first' => 'roman_numeral_uppercase',
      'su_policy_prefix_sec' => 'alpha_uppercase',
      'context' => 'a:0:{}',
    ])->save();

    \Drupal::service('module_installer')->install(['stanford_fields']);
    $this->node->save();

    $reloaded_node = Node::load($this->node->id());
    $this->assertStringStartsWith('I. ', $reloaded_node->label());

    $reloaded_node = Node::load($this->childNode->id());
    $this->assertStringStartsWith('I.A ', $reloaded_node->label());
  }

  /**
   * Test the lowercase roman numeral prefix setting.
   */
  public function testLowerCaseRomanNumeral() {
    ConfigPages::create([
      'type' => 'policy_settings',
      'su_policy_prefix_first' => 'roman_numeral_lowercase',
      'su_policy_prefix_sec' => 'alpha_lowercase',
      'context' => 'a:0:{}',
    ])->save();

    \Drupal::service('module_installer')->install(['stanford_fields']);
    $this->node->save();

    $reloaded_node = Node::load($this->node->id());
    $this->assertStringStartsWith('i. ', $reloaded_node->label());

    $reloaded_node = Node::load($this->childNode->id());
    $this->assertStringStartsWith('i.a', $reloaded_node->label());
  }

  /**
   * Test the book admin edit form adds the title prefixes on submit.
   */
  public function testFormAlter() {
    $renderer = \Drupal::service('renderer');
    /** @var \Drupal\Core\Form\FormBuilderInterface $form_builder */
    $form_builder = \Drupal::service('form_builder');
    $form_state = new FormState();
    $form_state->setBuildInfo(['args' => [Node::load($this->book->id())]]);

    $context = new RenderContext();
    $form = $renderer->executeInRenderContext($context, function () use ($form_builder, $form_state) {
      return $form_builder->buildForm(StanfordFieldBookAdminEditForm::class, $form_state);
    });
    $this->assertNotEmpty($form);

    $this->assertEquals([
      StanfordPolicyHooks::class,
      'onBookAdminEditSubmit',
    ], end($form['#submit']));

    $this->assertStringNotcontainsString('1.1 ', $form['table']['book-admin-' . $this->childNode->id()]['title']['#default_value']);

    $form = $renderer->executeInRenderContext($context, function () use ($form_builder, $form_state) {
      $form_builder->submitForm(StanfordFieldBookAdminEditForm::class, $form_state);
      return $form_builder->buildForm(StanfordFieldBookAdminEditForm::class, $form_state);
    });
    $this->assertStringStartsWith('1.1 ', $form['table']['book-admin-' . $this->childNode->id()]['title']['#default_value']);
  }

}
