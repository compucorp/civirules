<?php
declare(strict_types = 1);

namespace Civi\Civirules;

use Civi\Api4\OptionGroup;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;

/**
 * Test CRM_Civirules_Upgrader::upgrade_3013(), which drops the legacy
 * civirule_rule_tag table and its option group once upgrade_3007 has
 * migrated any data to real CiviCRM Tags.
 *
 * Deliberately NOT TransactionalInterface: this test runs DDL (CREATE/DROP
 * TABLE), which causes an implicit commit and would break the automatic
 * per-test rollback that interface relies on. It cleans up after itself
 * instead.
 *
 * @group headless
 */
class CiviRulesTagsCleanupTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface {

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  private function createLegacyTagSystem(): void {
    \CRM_Core_DAO::executeQuery(
      'CREATE TABLE IF NOT EXISTS civirule_rule_tag (
        `id` int unsigned NOT NULL AUTO_INCREMENT,
        `rule_id` int unsigned DEFAULT NULL,
        `rule_tag_id` int unsigned DEFAULT NULL,
        PRIMARY KEY (`id`),
        KEY `FK_civirule_rule_tag_rule_id` (`rule_id`),
        CONSTRAINT `FK_civirule_rule_tag_rule_id` FOREIGN KEY (`rule_id`)
          REFERENCES `civirule_rule` (`id`) ON DELETE CASCADE
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $exists = OptionGroup::get(FALSE)
      ->addWhere('name', '=', 'civirule_rule_tag')
      ->execute()->count();
    if (!$exists) {
      OptionGroup::create(FALSE)
        ->addValue('name', 'civirule_rule_tag')
        ->addValue('title', 'Tags for CiviRules')
        ->execute();
    }
  }

  private function runUpgradeStep(): void {
    $ctx = new \CRM_Queue_TaskContext();
    $ctx->log = \Civi::log();
    \CRM_Civirules_Upgrader::_queueAdapter($ctx, 'org.civicoop.civirules', 'upgrade_3013');
  }

  public function testDropsLegacyTableAndOptionGroup(): void {
    $this->createLegacyTagSystem();
    $this->assertTrue(\CRM_Core_DAO::checkTableExists('civirule_rule_tag'));

    $this->runUpgradeStep();

    $this->assertFalse(\CRM_Core_DAO::checkTableExists('civirule_rule_tag'));
    $remainingGroup = OptionGroup::get(FALSE)
      ->addWhere('name', '=', 'civirule_rule_tag')
      ->execute();
    $this->assertCount(0, $remainingGroup);
  }

  public function testIsIdempotentWhenAlreadyCleanedUp(): void {
    // Table/group may already be gone from a prior test or a prior run of
    // this step - the upgrade step must not error either way.
    $this->runUpgradeStep();
    $this->runUpgradeStep();

    $this->assertFalse(\CRM_Core_DAO::checkTableExists('civirule_rule_tag'));
    $remainingGroup = OptionGroup::get(FALSE)
      ->addWhere('name', '=', 'civirule_rule_tag')
      ->execute();
    $this->assertCount(0, $remainingGroup);
  }

}
