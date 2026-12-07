<?php

declare(strict_types=1);

namespace Drupal\stanford_canvas\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Lets the decoupled front end authenticate to Canvas's content API.
 *
 * The front end reads published content with the same basic auth credentials
 * it sends to GraphQL. Canvas's content routes set no `_auth` option, so only
 * the global providers (cookie and Simple OAuth, which carries editor preview
 * tokens) apply and basic auth requests run as anonymous. On an intranet site
 * anonymous users can't view anything, so published Canvas pages would 403.
 */
class RouteSubscriber extends RouteSubscriberBase {

  /**
   * Routes the front end reads Canvas content through.
   *
   * The content API resolves the requested path as its own route and checks
   * the authentication provider against that route too, so the Canvas page
   * route needs the same providers as the API routes.
   */
  const ROUTES = [
    'canvas_headless.content',
    'canvas_headless.entity',
    'entity.canvas_page.canonical',
  ];

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    foreach (self::ROUTES as $route_name) {
      // Same providers as the GraphQL server route.
      $collection->get($route_name)?->setOption('_auth', ['basic_auth', 'oauth2', 'cookie']);
    }
  }

}
