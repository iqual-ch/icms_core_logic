<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The install helpers skip quietly when the modules they feed are missing.
 *
 * Icms_core_logic is installed before the modules a site adds later, and a
 * site install with existing config installs it before the webform and texts
 * modules.
 */
#[Group('icms_core_logic')]
class MissingModulesInstallTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';
  }

  /**
   * Without the webform module, the webform install fails softly.
   */
  public function testWebformInstallSkipsWithoutTheModule(): void {
    $this->assertFalse(icms_core_logic_install_webform('webform.webform.contact', 'icms_core_logic'));
    $this->assertSame('Failed to install contact webform. Check logs for details.', (string) icms_core_logic_update_9045(), 'The update reports the failure instead of throwing.');
  }

  /**
   * Without the texts module, the import does nothing and says so.
   */
  public function testDefaultTextsImportSkipsWithoutTheModules(): void {
    $this->assertFalse($this->container->get('module_handler')->moduleExists('texts'), 'Precondition: the texts module is not installed.');
    $this->assertNull(icms_core_logic_import_default_texts());
    $this->assertSame('Did not import the default texts of icms_core_logic, see the log.', icms_core_logic_update_9056(), 'The update does not report an import.');
  }

}
