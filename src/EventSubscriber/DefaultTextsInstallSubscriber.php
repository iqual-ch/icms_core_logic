<?php

declare(strict_types=1);

namespace Drupal\icms_core_logic\EventSubscriber;

use Drupal\Core\Config\ConfigEvents;
use Drupal\Core\Config\ConfigImporterEvent;
use Drupal\Core\Installer\InstallerKernel;
use Drupal\icms_core_logic\DefaultTexts;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Imports the default texts at the end of an install from existing config.
 *
 * "drush site:install --existing-config" installs the logic modules before
 * the texts module and before the site's languages exist, so the import in
 * their hook_install() is skipped. Once the config import is finished, both
 * are there.
 *
 * Every enabled logic module takes part (DefaultTexts::importAll()). Config
 * imports on an installed site are left alone: they must not bring back texts
 * that were deleted there.
 */
class DefaultTextsInstallSubscriber implements EventSubscriberInterface {

  public function __construct(
    protected DefaultTexts $defaultTexts,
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

    $this->defaultTexts->importAll();
  }

}
