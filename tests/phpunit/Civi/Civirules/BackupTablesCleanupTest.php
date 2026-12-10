<?php
declare(strict_types = 1);

namespace Civi\Civirules;

use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;

/**
 * Test CRM_Civirules_Upgrader::upgrade_3015(), which drops the backup tables
 * left behind by the 1.x to 2.x upgrade (#231).
 *
 * Not TransactionalInterface: CREATE/DROP TABLE commit implicitly.
 *
 * @group headless
 */
class BackupTablesCleanupTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface {

  private const TABLES = ['civirule_rule_action_backup', 'civirule_rule_condition_backup'];

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function tearDown(): void {
    foreach (self::TABLES as $table) {
      \CRM_Core_DAO::executeQuery("DROP TABLE IF EXISTS `{$table}`");
    }
    parent::tearDown();
  }

  private function runUpgradeStep(): void {
    $ctx = new \CRM_Queue_TaskContext();
    $ctx->log = \Civi::log();
    \CRM_Civirules_Upgrader::_queueAdapter($ctx, 'org.civicoop.civirules', 'upgrade_3015');
  }

  public function testDropsBackupTables(): void {
    // Created as the 1.x to 2.x upgrade created them, without a primary key.
    \CRM_Core_DAO::executeQuery('CREATE TABLE `civirule_rule_action_backup` SELECT * FROM `civirule_rule_action`');
    \CRM_Core_DAO::executeQuery('CREATE TABLE `civirule_rule_condition_backup` SELECT * FROM `civirule_rule_condition`');

    $this->runUpgradeStep();

    foreach (self::TABLES as $table) {
      $this->assertFalse(\CRM_Core_DAO::checkTableExists($table), $table);
    }
  }

  public function testSucceedsWhenThereAreNoBackupTables(): void {
    $this->runUpgradeStep();

    foreach (self::TABLES as $table) {
      $this->assertFalse(\CRM_Core_DAO::checkTableExists($table), $table);
    }
  }

}
