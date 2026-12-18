<?php

declare(strict_types=1);

namespace Drupal\icms_core_logic\Action;

use Drupal\role_delegation\Plugin\Action\RoleDelegationRemoveRoleUser;

/**
 * Removes a role from an account, except for protected accounts and admin roles.
 *
 * Replaces the class of role_delegation, so it is not a plugin of its own.
 *
 * @see icms_core_logic_action_info_alter()
 */
class ProtectedRemoveRoleUser extends RoleDelegationRemoveRoleUser {

  use ProtectedRoleActionTrait;

}
