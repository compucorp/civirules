<?php
declare(strict_types = 1);

namespace Civi\Civirules;

use Civi\Api4\CiviRulesAction;
use Civi\Api4\CiviRulesRule;
use Civi\Api4\CiviRulesRuleAction;
use Civi\Api4\CiviRulesTrigger;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * Test CRM_Civirules_Upgrader::upgrade_3017(), which stores "send email: Yes"
 * on existing "Assign Activity & email" actions saved with No, so they keep
 * emailing once the option is respected (#277).
 *
 * @group headless
 */
class AssignActivityEmailUpgradeTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  private int $ruleId;

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function setUp(): void {
    parent::setUp();
    $this->ruleId = CiviRulesRule::create(FALSE)
      ->addValue('name', 'phpunit_assign_email_upgrade')
      ->addValue('label', 'PHPUnit Assign Email Upgrade')
      ->addValue('trigger_id', CiviRulesTrigger::get(FALSE)
        ->addWhere('name', '=', 'new_activity')
        ->execute()->first()['id'])
      ->addValue('is_active', TRUE)
      ->execute()->first()['id'];
  }

  private function createRuleAction(string $actionName, array $params): int {
    return CiviRulesRuleAction::create(FALSE)
      ->addValue('rule_id', $this->ruleId)
      ->addValue('action_id', CiviRulesAction::get(FALSE)
        ->addWhere('name', '=', $actionName)
        ->execute()->first()['id'])
      ->addValue('action_params', $params)
      ->addValue('is_active', TRUE)
      ->execute()->first()['id'];
  }

  private function getStoredParams(int $ruleActionId): array {
    return CiviRulesRuleAction::get(FALSE)
      ->addWhere('id', '=', $ruleActionId)
      ->execute()->first()['action_params'];
  }

  private function runUpgradeStep(): void {
    $ctx = new \CRM_Queue_TaskContext();
    $ctx->log = \Civi::log();
    \CRM_Civirules_Upgrader::_queueAdapter($ctx, 'org.civicoop.civirules', 'upgrade_3017');
  }

  public function testSetsSendEmailOnAssignActionsSavedWithNo(): void {
    $savedNo = $this->createRuleAction('activity_assign_email', ['use_contact_trigger' => '1', 'send_email' => '0']);
    $savedYes = $this->createRuleAction('activity_assign_email', ['use_contact_trigger' => '1', 'send_email' => '1']);
    $otherAction = $this->createRuleAction('activity_add', ['activity_type_id' => '1', 'send_email' => '0']);

    $this->runUpgradeStep();

    $this->assertSame(['use_contact_trigger' => '1', 'send_email' => '1'], $this->getStoredParams($savedNo));
    $this->assertSame(['use_contact_trigger' => '1', 'send_email' => '1'], $this->getStoredParams($savedYes));
    $this->assertSame(['activity_type_id' => '1', 'send_email' => '0'], $this->getStoredParams($otherAction));
  }

}
