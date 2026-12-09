<?php

declare(strict_types=1);

namespace Drupal\stanford_decoupled\Plugin\GraphQLCompose\EntityType;

use Drupal\graphql_compose\Attribute\EntityType;
use Drupal\graphql_compose\Plugin\GraphQLCompose\GraphQLComposeEntityTypeBase;

/**
 * {@inheritdoc}
 */
#[EntityType(
  id: 'citation',
  base_fields: [
    'created' => [],
    'changed' => [],
    'title' => [
      'field_type' => 'entity_label',
    ],
  ],
  prefix: 'Citation',
)]
class Citation extends GraphQLComposeEntityTypeBase {

}
