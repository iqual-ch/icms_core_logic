<?php

declare(strict_types=1);

namespace Drupal\icms_core_logic\Action;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Session\AccountInterface;
use Drupal\user\Entity\Role;

/**
 * Limits the actions that add a role to or remove it from an account.
 *
 * The actions of role_delegation allow whoever may assign the role, even
 * without update access to the account, and allow any role to whoever has
 * "administer users". Here, protected accounts stay protected, and an admin
 * role needs the permission to assign it.
 *
 * @see \Drupal\role_delegation\Plugin\Action\RoleDelegationManagerRoleUserTrait::access()
 */
trait ProtectedRoleActionTrait {

  /**
   * {@inheritdoc}
   */
  public function access($object, ?AccountInterface $account = NULL, $return_as_object = FALSE) {
    $account ??= \Drupal::currentUser();
    // The parent returns an object in some cases even if none is asked for.
    $access = parent::access($object, $account, TRUE)
      ->andIf($this->checkRole($account))
      ->orIf(\Drupal::service('icms_core_logic.protected_accounts')->checkChange($object, $account));

    return $return_as_object ? $access : $access->isAllowed();
  }

  /**
   * Checks whether an account may assign the role of the action.
   */
  protected function checkRole(AccountInterface $account): AccessResult {
    $role = Role::load($this->configuration['rid']);
    if (!$role?->isAdmin()) {
      $access = AccessResult::allowed();
      return $role ? $access->addCacheableDependency($role) : $access;
    }
    return AccessResult::allowedIfHasPermissions($account, [
      sprintf('assign %s role', $role->id()),
      'assign all roles',
      'administer permissions',
    ], 'OR')->addCacheableDependency($role);
  }

}
