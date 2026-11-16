<?php

use Civi\Api4\CiviRulesCondition;
use Civi\Api4\CiviRulesRule;
use Civi\Api4\CiviRulesRuleCondition;
use Civi\Api4\CiviRulesTrigger;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * Test how CRM_CivirulesConditions_Generic_Status reads stored params.
 *
 * @group headless
 */
class CRM_CivirulesConditions_Generic_StatusTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  private int $ruleId;

  private int $conditionId;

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
      ->addValue('name', 'phpunit_generic_status')
      ->addValue('label', 'PHPUnit Generic Status')
      ->addValue('trigger_id', $triggerId)
      ->addValue('is_active', TRUE)
      ->execute()->first()['id'];
    $this->conditionId = CiviRulesCondition::get(FALSE)
      ->addWhere('name', '=', 'contribution_status')
      ->execute()->first()['id'];
  }

  private function createRuleCondition(array $params): int {
    return CiviRulesRuleCondition::create(FALSE)
      ->addValue('rule_id', $this->ruleId)
      ->addValue('condition_id', $this->conditionId)
      ->addValue('condition_params', $params)
      ->execute()->first()['id'];
  }

  private function getRuleCondition(int $ruleConditionId): array {
    return CiviRulesRuleCondition::get(FALSE)
      ->addWhere('id', '=', $ruleConditionId)
      ->execute()->first();
  }

  /**
   * Load the rule condition the way CRM_Civirules_Engine does, then check it
   * against a contribution with the given status.
   */
  private function evaluate(int $ruleConditionId, int $contributionStatusId): bool {
    $condition = new CRM_CivirulesConditions_Contribution_Status();
    $condition->setRuleConditionData($this->getRuleCondition($ruleConditionId));
    $triggerData = new CRM_Civirules_TriggerData_Post('Contribution', 1, ['id' => 1, 'contribution_status_id' => $contributionStatusId]);
    return $condition->isConditionValid($triggerData);
  }

  public function provideOldParams(): array {
    return [
      'entity specific key' => [['contribution_status_id' => '1']],
      'single status' => [['status_id' => '1']],
      'entity specific key with a single status and operator' => [['contribution_status_id' => '1', 'operator' => '0']],
    ];
  }

  /**
   * @dataProvider provideOldParams
   */
  public function testOldParamsMatchWithoutBeingRewritten(array $params): void {
    $ruleConditionId = $this->createRuleCondition($params);

    $this->assertTrue($this->evaluate($ruleConditionId, 1));
    $this->assertFalse($this->evaluate($ruleConditionId, 2));
    $this->assertSame($params, $this->getRuleCondition($ruleConditionId)['condition_params']);
  }

  public function testNotOneOfOperator(): void {
    $ruleConditionId = $this->createRuleCondition(['status_id' => ['1', '3'], 'operator' => '1']);

    $this->assertFalse($this->evaluate($ruleConditionId, 1));
    $this->assertTrue($this->evaluate($ruleConditionId, 2));
  }

}
