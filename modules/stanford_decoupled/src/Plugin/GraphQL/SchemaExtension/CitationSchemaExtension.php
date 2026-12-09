<?php

declare(strict_types=1);

namespace Drupal\stanford_decoupled\Plugin\GraphQL\SchemaExtension;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graphql\Attribute\SchemaExtension;
use Drupal\graphql\GraphQL\ResolverBuilder;
use Drupal\graphql\GraphQL\ResolverRegistryInterface;
use Drupal\graphql_compose\Plugin\GraphQL\SchemaExtension\ResolverOnlySchemaExtensionPluginBase;
use Drupal\stanford_publication\Entity\CitationInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Layout Schema Extension.
 *
 * @codeCoverageIgnore
 */
#[SchemaExtension(
  id: 'stanford_citation_bibliography',
  name: 'Stanford Decoupled Bibliography',
  schema: 'graphql_compose',
  description: new TranslatableMarkup('Layout entities'),
)]
class CitationSchemaExtension extends ResolverOnlySchemaExtensionPluginBase {

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create(
      $container,
      $configuration,
      $plugin_id,
      $plugin_definition
    );
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function registerResolvers(ResolverRegistryInterface $registry): void {
    $builder = new ResolverBuilder();

    $registry->addFieldResolver('CitationInterface', 'apa',
      $builder->produce('stanford_citation_bibliography')
        ->map('citation', $builder->fromParent())
        ->map('style', $builder->fromValue(CitationInterface::APA)),
    );
    $registry->addFieldResolver('CitationInterface', 'chicago',
      $builder->produce('stanford_citation_bibliography')
        ->map('citation', $builder->fromParent())
        ->map('style', $builder->fromValue(CitationInterface::CHICAGO)),
    );
  }

}
