<?php
declare(strict_types = 1);

namespace Civi\Civirules;

use Civi\Api4\CiviRulesCondition;
use Civi\Api4\CiviRulesRule;
use Civi\Api4\CiviRulesRuleCondition;
use Civi\Api4\CiviRulesTrigger;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * Test CRM_Civirules_Upgrader::upgrade_3012(), which repairs status condition
 * params serialized more than once and stores old params in the current shape.
 *
 * @group headless
 */
class StatusConditionParamsUpgradeTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  private int $ruleId;

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function setUp(): void {
    parent::setUp();
    $triggerId = CiviRulesTrigger::get(FALSE)
      ->addWhere('name', '=', 'changed_contribution')
      ->execute()->first()['id'];
    $this->ruleId = CiviRulesRule::create(FALSE)
      ->addValue('name', 'phpunit_status_params_upgrade')
      ->addValue('label', 'PHPUnit Status Params Upgrade')
      ->addValue('trigger_id', $triggerId)
      ->addValue('is_active', TRUE)
      ->execute()->first()['id'];
  }

  /**
   * Store condition_params exactly as given, bypassing API4 serialization.
   */
  private function createRuleCondition(string $conditionName, string $rawParams): int {
    $dao = new \CRM_Civirules_DAO_CiviRulesRuleCondition();
    $dao->rule_id = $this->ruleId;
    $dao->condition_id = CiviRulesCondition::get(FALSE)
      ->addWhere('name', '=', $conditionName)
      ->execute()->first()['id'];
    $dao->condition_params = $rawParams;
    $dao->is_active = 1;
    $dao->save();
    return (int) $dao->id;
  }

  private function getStoredParams(int $ruleConditionId) {
    return CiviRulesRuleCondition::get(FALSE)
      ->addWhere('id', '=', $ruleConditionId)
      ->execute()->first()['condition_params'];
  }

  private function runUpgradeStep(): void {
    $ctx = new \CRM_Queue_TaskContext();
    $ctx->log = \Civi::log();
    \CRM_Civirules_Upgrader::_queueAdapter($ctx, 'org.civicoop.civirules', 'upgrade_3012');
  }

  /**
   * The shape left after $evaluations evaluations by the code this repairs:
   * each one wrapped the stored value as [0 => serialized string] and, from
   * the second on, added status_id => [NULL].
   */
  private function wrap(array $params, int $evaluations): string {
    $serialized = serialize($params);
    for ($i = 1; $i < $evaluations; $i++) {
      $serialized = serialize([0 => $serialized, 'status_id' => [NULL]]);
    }
    return serialize([0 => $serialized]);
  }

  public function testRepairsParams(): void {
    $wrappedOnce = $this->createRuleCondition('contribution_status', $this->wrap(['status_id' => ['1']], 1));
    $wrappedThrice = $this->createRuleCondition('membership_status', $this->wrap(['status_id' => ['2', '3'], 'operator' => '1'], 3));
    $oldKey = $this->createRuleCondition('participant_status', serialize(['participant_status_id' => ['4']]));
    $singleStatus = $this->createRuleCondition('case_status', serialize(['status_id' => '5', 'operator' => '0']));

    $this->runUpgradeStep();

    $this->assertSame(['status_id' => ['1']], $this->getStoredParams($wrappedOnce));
    $this->assertSame(['status_id' => ['2', '3'], 'operator' => '1'], $this->getStoredParams($wrappedThrice));
    $this->assertSame(['status_id' => ['4']], $this->getStoredParams($oldKey));
    $this->assertSame(['status_id' => ['5'], 'operator' => '0'], $this->getStoredParams($singleStatus));
  }

  public function testLeavesOtherParamsAlone(): void {
    $current = serialize(['status_id' => ['1'], 'operator' => '0']);
    $currentStatus = $this->createRuleCondition('contribution_status', $current);
    // Not a status condition, so a [0 => string] shape is its own business.
    $otherWrapped = serialize([0 => serialize(['foo' => 'bar'])]);
    $otherCondition = $this->createRuleCondition('activity_of_type', $otherWrapped);

    $this->runUpgradeStep();

    $this->assertSame($current, \CRM_Core_DAO::getFieldValue('CRM_Civirules_DAO_CiviRulesRuleCondition', $currentStatus, 'condition_params'));
    $this->assertSame($otherWrapped, \CRM_Core_DAO::getFieldValue('CRM_Civirules_DAO_CiviRulesRuleCondition', $otherCondition, 'condition_params'));
  }

}
