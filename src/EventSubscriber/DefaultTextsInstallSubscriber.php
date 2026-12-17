<?php

declare(strict_types=1);

namespace Drupal\icms_core_logic\EventSubscriber;

use Drupal\Core\Config\ConfigEvents;
use Drupal\Core\Config\ConfigImporterEvent;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Installer\InstallerKernel;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Imports the default texts at the end of an install from existing config.
 *
 * "drush site:install --existing-config" installs the logic modules before
 * texts_sync and before the site's languages exist, so the import in their
 * hook_install() is skipped. Once the config import is finished, both are there.
 *
 * Every enabled *_logic module with a MODULE_import_default_texts() function in
 * its .install file takes part. Config imports on an installed site are left
 * alone: they must not bring back texts that were deleted there.
 */
class DefaultTextsInstallSubscriber implements EventSubscriberInterface {

  public function __construct(
    protected ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Run after all other import operations.
    return [ConfigEvents::IMPORT => [['onConfigImport', -100]]];
  }

  /**
   * Imports the default texts when a site install finishes its config import.
   *
   * @param \Drupal\Core\Config\ConfigImporterEvent $event
   *   The config importer event.
   */
  public function onConfigImport(ConfigImporterEvent $event): void {
    if (!InstallerKernel::installationAttempted() || $event->getConfigImporter()->hasUnprocessedConfigurationChanges()) {
      return;
    }

    $modules = array_filter(
      array_keys($this->moduleHandler->getModuleList()),
      fn (string $module): bool => str_ends_with($module, '_logic'),
    );
    // An existing text is never changed, so the core texts go first, like when
    // a bundle is added to a site.
    foreach (array_unique(['icms_core_logic', ...$modules]) as $module) {
      $this->moduleHandler->loadInclude($module, 'install');
      $function = $module . '_import_default_texts';
      if (function_exists($function)) {
        $function();
      }
    }
  }

}
