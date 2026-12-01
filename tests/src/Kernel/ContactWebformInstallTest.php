<?php

declare(strict_types=1);

namespace Drupal\Tests\icms_core_logic\Kernel;

use Drupal\Component\Serialization\Yaml;
use Drupal\KernelTests\KernelTestBase;
use Drupal\webform\Entity\Webform;
use PHPUnit\Framework\Attributes\Group;

/**
 * The contact webform is installed once, from the module's config file.
 *
 * The helper runs on module install and in update 9045. During a site install
 * with existing config the import may replace the webform, so the helper has
 * to cope with a webform that exists already.
 */
#[Group('icms_core_logic')]
class ContactWebformInstallTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'field', 'path', 'path_alias', 'filter', 'file', 'webform'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('path_alias');
    $this->installEntitySchema('webform_submission');
    $this->installSchema('user', ['users_data']);
    $this->installSchema('webform', ['webform']);
    $this->installConfig(['system', 'webform']);
    require_once dirname(__DIR__, 3) . '/icms_core_logic.install';
  }

  /**
   * A webform with the id exists already (the webform module ships one).
   */
  public function testExistingWebformIsLeftAlone(): void {
    $webform = Webform::load('contact');
    $this->assertNotNull($webform, 'The webform module ships a contact webform.');
    $snapshot = $this->container->get('config.storage')->read('webform.webform.contact');

    $this->assertTrue(icms_core_logic_install_webform('webform.webform.contact', 'icms_core_logic'));

    $this->assertSame($snapshot, $this->container->get('config.storage')->read('webform.webform.contact'));
  }

  /**
   * The webform is created from the shipped file, without UUID and _core.
   */
  public function testInstallCreatesTheContactWebform(): void {
    Webform::load('contact')->delete();
    $record = Yaml::decode((string) file_get_contents(dirname(__DIR__, 3) . '/config/install/webform.webform.contact.yml'));
    $this->assertNull(Webform::load('contact'));

    $this->assertTrue(icms_core_logic_install_webform('webform.webform.contact', 'icms_core_logic'));

    $webform = Webform::load('contact');
    $this->assertNotNull($webform);
    $this->assertSame($record['title'], $webform->label());
    $this->assertSame($record['status'], $webform->status() ? 'open' : 'closed');
    $this->assertCount(count(Yaml::decode($record['elements'])), $webform->getElementsDecoded(), 'The elements come from the file.');
    $this->assertNotSame($record['uuid'] ?? NULL, $webform->uuid(), 'The webform gets a UUID of its own.');
    $this->assertNotEmpty($webform->uuid());
  }

  /**
   * A second call keeps the existing webform as it is.
   */
  public function testSecondCallChangesNothing(): void {
    Webform::load('contact')->delete();
    $this->assertTrue(icms_core_logic_install_webform('webform.webform.contact', 'icms_core_logic'));
    $webform = Webform::load('contact');
    $webform->set('title', 'Changed by an editor')->save();
    $uuid = $webform->uuid();
    $snapshot = $this->container->get('config.storage')->read('webform.webform.contact');

    $this->assertTrue(icms_core_logic_install_webform('webform.webform.contact', 'icms_core_logic'));

    $this->assertSame($snapshot, $this->container->get('config.storage')->read('webform.webform.contact'));
    $this->assertSame($uuid, Webform::load('contact')->uuid());
    $this->assertCount(1, Webform::loadMultiple());
  }

  /**
   * Update 9045 installs the webform and reports it.
   */
  public function testUpdateHookInstallsTheWebform(): void {
    Webform::load('contact')->delete();
    $message = icms_core_logic_update_9045();

    $this->assertSame('Installed contact webform.', (string) $message);
    $this->assertNotNull(Webform::load('contact'));
    $this->assertSame('Installed contact webform.', (string) icms_core_logic_update_9045(), 'The second run reports success and keeps the webform.');
    $this->assertCount(1, Webform::loadMultiple());
  }

  /**
   * A missing config file is reported as a failure and creates nothing.
   */
  public function testMissingFileFails(): void {
    $this->assertFalse(icms_core_logic_install_webform('webform.webform.nowhere', 'icms_core_logic'));
    $this->assertNull(Webform::load('nowhere'));
  }

}
