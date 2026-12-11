<?php

namespace Drupal\Tests\stanford_paragraph_card\Unit\Plugin\paragraphs\Behavior;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Form\FormState;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\stanford_paragraph_card\Plugin\paragraphs\Behavior\CardBehavior;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Unit tests for the card paragraph behavior.
 */
#[Group('stanford_paragraph_card')]
class CardBehaviorTest extends UnitTestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);
  }

  /**
   * Test the link style behavior applicability and form.
   */
  public function testLinkStyleBehavior() {
    $paragraph_type = $this->createMock(ParagraphsType::class);
    $paragraph_type->method('id')->willReturn($this->randomMachineName());
    $this->assertFalse(CardBehavior::isApplicable($paragraph_type));

    $paragraph_type = $this->createMock(ParagraphsType::class);
    $paragraph_type->method('id')->willReturn('stanford_card');
    $this->assertTrue(CardBehavior::isApplicable($paragraph_type));

    $field_manager = $this->createMock(EntityFieldManagerInterface::class);
    $behavior = new CardBehavior([], '', [], $field_manager);

    $paragraph = $this->createMock(ParagraphInterface::class);

    $form = [];
    $form_State = new FormState();
    $element = $behavior->buildBehaviorForm($paragraph, $form, $form_State);
    $this->assertNull($element['link_style']['#default_value']);

    $paragraph->method('getBehaviorSetting')->willReturn('action');
    $element = $behavior->buildBehaviorForm($paragraph, $form, $form_State);
    $this->assertEquals('action', $element['link_style']['#default_value']);

    $display = $this->createMock(EntityViewDisplayInterface::class);
    $build = [];
    $build['#ds_configuration']['regions']['card_button_label'] = 'label';
    $behavior->view($build, $paragraph, $display, 'default');
  }

  /**
   * Test the default and saved description size in the form and output.
   */
  public function testDescriptionTextSize(): void {
    $behavior = new CardBehavior([], 'su_card_styles', [], $this->createMock(EntityFieldManagerInterface::class));
    $display = $this->createMock(EntityViewDisplayInterface::class);
    $paragraph = $this->createMock(ParagraphInterface::class);
    $paragraph->method('getBehaviorSetting')->willReturnCallback(
      static fn ($plugin_id, $key, $default = NULL) => $default,
    );

    $form = [];
    $form_state = new FormState();
    $element = $behavior->buildBehaviorForm($paragraph, $form, $form_state);
    $this->assertSame('small', $behavior->defaultConfiguration()['description_text_size']);
    $this->assertSame('Description text size', (string) $element['description_text_size']['#title']);
    $this->assertSame(['small' => 'Small', 'large' => 'Large'], array_map('strval', $element['description_text_size']['#options']));
    $this->assertSame('small', $element['description_text_size']['#default_value']);

    $description = ['#type' => 'processed_text', '#text' => '<p>Card description</p>'];
    $build = ['su_card_body' => [$description]];
    $behavior->view($build, $paragraph, $display, 'default');
    $this->assertSame(['su_card_body' => [$description]], $build);

    $paragraph = $this->createMock(ParagraphInterface::class);
    $paragraph->method('getBehaviorSetting')->willReturnMap([
      ['su_card_styles', 'description_text_size', 'small', 'large'],
    ]);
    $element = $behavior->buildBehaviorForm($paragraph, $form, $form_state);
    $this->assertSame('large', $element['description_text_size']['#default_value']);
    $behavior->view($build, $paragraph, $display, 'default');
    $this->assertSame(['su-card__description--large'], $build['su_card_body'][0]['#attributes']['class']);
    $this->assertSame(['stanford_paragraph_card/description_text_size'], $build['su_card_body'][0]['#attached']['library']);
    $this->assertSame($description, $build['su_card_body'][0]['description']);

    $build = [];
    $behavior->view($build, $paragraph, $display, 'default');
    $this->assertSame([], $build);
  }

}
