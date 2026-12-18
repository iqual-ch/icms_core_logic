<?php

declare(strict_types=1);

namespace Drupal\icms_core_logic;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\user\UserInterface;

/**
 * Protects the accounts of site administrators from other user managers.
 *
 * An account is protected when it is user 1 or has an admin role. Only
 * protected accounts may change one, whatever permissions others have:
 * "administer users" alone (the client admin role) is not enough.
 */
class ProtectedAccounts {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Whether an account is user 1 or has an admin role.
   */
  public function isProtected(AccountInterface $account): bool {
    if ((int) $account->id() === 1) {
      return TRUE;
    }
    foreach ($this->getRoles($account) as $role) {
      if ($role->isAdmin()) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Checks whether the rule keeps an account from changing another one.
   *
   * @param \Drupal\user\UserInterface $target
   *   The account to change.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account that wants to change it.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Forbidden if it does, neutral otherwise. An own account needs no
   *   exception: if it is protected, so is the account changing it.
   */
  public function checkChange(UserInterface $target, AccountInterface $account): AccessResultInterface {
    $target_protected = $this->isProtected($target);
    $result = AccessResult::forbiddenIf(
      $target_protected && !$this->isProtected($account),
      'Only site administrators may change the account of a site administrator.'
    )->addCacheableDependency($target);
    foreach ($this->getRoles($target) as $role) {
      $result->addCacheableDependency($role);
    }
    if ($target_protected) {
      $result->addCacheContexts(['user.is_super_user', 'user.roles']);
      foreach ($this->getRoles($account) as $role) {
        $result->addCacheableDependency($role);
      }
    }
    return $result;
  }

  /**
   * The role entities of an account.
   *
   * @return \Drupal\user\RoleInterface[]
   *   The roles.
   */
  protected function getRoles(AccountInterface $account): array {
    /** @var \Drupal\user\RoleInterface[] $roles */
    $roles = $this->entityTypeManager->getStorage('user_role')->loadMultiple($account->getRoles());
    return $roles;
  }

}
