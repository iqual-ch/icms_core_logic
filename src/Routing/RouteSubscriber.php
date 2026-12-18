<?php

declare(strict_types=1);

namespace Drupal\icms_core_logic\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Applies the protection of administrator accounts to the role form.
 *
 * The role_delegation module only checks whether the current user may assign
 * any role, not whose roles the form changes.
 */
class RouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    $collection->get('role_delegation.edit_form')?->setRequirement('_icms_protected_account', 'TRUE');
  }

}
