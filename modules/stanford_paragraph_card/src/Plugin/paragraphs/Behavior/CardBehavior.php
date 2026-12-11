<?php

namespace Drupal\stanford_paragraph_card\Plugin\paragraphs\Behavior;

use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\paragraphs\Attribute\ParagraphsBehavior;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\paragraphs\ParagraphsBehaviorBase;

/**
 * Teaser paragraph behaviors.
 */
#[ParagraphsBehavior(
  id: 'su_card_styles',
  label: new TranslatableMarkup('Card Styles'),
  description: new TranslatableMarkup('Style options for card paragraph.')
)]
class CardBehavior extends ParagraphsBehaviorBase {

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(ParagraphsType $paragraphs_type): bool {
    return $paragraphs_type->id() == 'stanford_card';
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'heading' => 'h2',
      'hide_heading' => FALSE,
      'link_style' => NULL,
      'description_text_size' => 'small',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildBehaviorForm(ParagraphInterface $paragraph, array &$form, FormStateInterface $form_state): array {
    $element = parent::buildBehaviorForm($paragraph, $form, $form_state);
    $element['heading'] = [
      '#type' => 'select',
      '#title' => $this->t('Heading Level'),
      '#options' => [
        'h2' => 'H2',
        'h3' => 'H3',
        'h4' => 'H4',
        'div.su-font-splash' => $this->t('Splash Text'),
      ],
      '#default_value' => $paragraph->getBehaviorSetting('su_card_styles', 'heading', 'h2'),
    ];
    $element['hide_heading'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Visually Hide Heading'),
      '#default_value' => $paragraph->getBehaviorSetting('su_card_styles', 'hide_heading', FALSE),
    ];
    $element['link_style'] = [
      '#title' => $this->t('Link Style'),
      '#description' => $this->t('Choose how you would like the link to display.'),
      '#type' => 'select',
      '#empty_option' => $this->t('Button'),
      '#options' => [
        'action' => $this->t('Action Link'),
      ],
      '#default_value' => $paragraph->getBehaviorSetting('su_card_styles', 'link_style'),
    ];
    $element['description_text_size'] = [
      '#type' => 'select',
      '#title' => $this->t('Description text size'),
      '#options' => [
        'small' => $this->t('Small'),
        'large' => $this->t('Large'),
      ],
      '#default_value' => $paragraph->getBehaviorSetting('su_card_styles', 'description_text_size', 'small'),
    ];
    return $element;
  }

  /**
   * {@inheritdoc}
   */
  public function view(array &$build, ParagraphInterface $paragraph, EntityViewDisplayInterface $display, $view_mode): void {
    // The link style no longer alters the build. When it was set to "action",
    // the DS card_button_label region was moved to the card_cta_label region.
    if ($paragraph->getBehaviorSetting('su_card_styles', 'description_text_size', 'small') === 'large' && isset($build['su_card_body'][0])) {
      // Some themes render the description item without its field wrapper.
      $build['su_card_body'][0] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['su-card__description--large']],
        '#attached' => ['library' => ['stanford_paragraph_card/description_text_size']],
        'description' => $build['su_card_body'][0],
      ];
    }
  }

}
