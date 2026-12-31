<?php

use Civi\Api4\CiviRulesAction;
use Civi\Api4\CiviRulesCondition;
use Civi\Api4\CiviRulesRule;
use Civi\Api4\CiviRulesRuleAction;
use Civi\Api4\CiviRulesRuleCondition;
use Civi\Api4\CiviRulesTrigger;

/**
 * Tests cloning a rule, and creating rule conditions and actions by API.
 *
 * @group headless
 */
class api_v3_CiviRulesRuleCloneTest extends BaseHeadlessTest {

  /**
   * The clone has the trigger, conditions and actions of its source rule only.
   */
  public function testCloneCopiesOnlyTheRulesOwnConditionsAndActions(): void {
    $ruleId = $this->createRule('source');
    $conditionIds = $this->getIds(CiviRulesCondition::class, 2);
    $actionIds = $this->getIds(CiviRulesAction::class, 3);
    // Added in descending ID order, so the order of the copies is checked too.
    $this->addCondition($ruleId, $conditionIds[1], NULL, 'second');
    $this->addCondition($ruleId, $conditionIds[0], 'AND', 'first');
    $this->addAction($ruleId, $actionIds[1], 'second');
    $this->addAction($ruleId, $actionIds[0], 'first');

    $otherRuleId = $this->createRule('other');
    $this->addCondition($otherRuleId, $conditionIds[0], NULL, 'other');
    $this->addAction($otherRuleId, $actionIds[2], 'other');

    $result = civicrm_api3('CiviRulesRule', 'clone', ['id' => $ruleId]);
    $cloneId = $result['values']['clone_id'];

    $source = $this->getRule($ruleId);
    $clone = $this->getRule($cloneId);
    $this->assertNotEquals($ruleId, $cloneId);
    $this->assertSame($source['trigger_id'], $clone['trigger_id']);
    $this->assertFalse($clone['is_active'], 'A clone is disabled by default.');
    $this->assertNotEmpty($clone['created_date'], 'A clone has its own created date.');
    $this->assertEqualsWithDelta(time(), strtotime($clone['created_date']), 60);

    $this->assertCount(2, $this->getConditions($cloneId));
    $this->assertSame($this->getConditions($ruleId), $this->getConditions($cloneId));
    $this->assertCount(2, $this->getActions($cloneId));
    $this->assertSame($this->getActions($ruleId), $this->getActions($cloneId));
  }

  /**
   * A rule with no actions does not pick up the actions of other rules.
   */
  public function testCloneOfRuleWithoutActionsHasNoActions(): void {
    $ruleId = $this->createRule('source');
    $otherRuleId = $this->createRule('other');
    $this->addAction($otherRuleId, $this->getIds(CiviRulesAction::class, 1)[0], 'other');

    $result = civicrm_api3('CiviRulesRule', 'clone', ['id' => $ruleId]);

    $this->assertSame([], $this->getActions($result['values']['clone_id']));
  }

  /**
   * @dataProvider getApi3EntityPrefixes
   */
  public function testConditionsAndActionsCanBeCreatedWithApi3(string $prefix): void {
    $ruleId = $this->createRule('api3');
    $conditionId = $this->getIds(CiviRulesCondition::class, 1)[0];
    $actionId = $this->getIds(CiviRulesAction::class, 1)[0];

    civicrm_api3($prefix . 'Condition', 'create', ['rule_id' => $ruleId, 'condition_id' => $conditionId]);
    civicrm_api3($prefix . 'Action', 'create', ['rule_id' => $ruleId, 'action_id' => $actionId]);

    $this->assertSame([$conditionId], array_column($this->getConditions($ruleId), 'condition_id'));
    $this->assertSame([$actionId], array_column($this->getActions($ruleId), 'action_id'));
  }

  public static function getApi3EntityPrefixes(): array {
    return [
      'current name' => ['CiviRulesRule'],
      'old name' => ['CiviRuleRule'],
    ];
  }

  private function createRule(string $name): int {
    return CiviRulesRule::create(FALSE)
      ->setValues([
        'name' => $name . uniqid(),
        'label' => $name,
        'trigger_id' => $this->getIds(CiviRulesTrigger::class, 1)[0],
        'is_active' => TRUE,
      ])
      ->execute()->single()['id'];
  }

  private function addCondition(int $ruleId, int $conditionId, ?string $link, string $params): void {
    CiviRulesRuleCondition::create(FALSE)
      ->setValues([
        'rule_id' => $ruleId,
        'condition_id' => $conditionId,
        'condition_link' => $link,
        'condition_params' => serialize(['test' => $params]),
      ])
      ->execute();
  }

  private function addAction(int $ruleId, int $actionId, string $params): void {
    CiviRulesRuleAction::create(FALSE)
      ->setValues([
        'rule_id' => $ruleId,
        'action_id' => $actionId,
        'action_params' => serialize(['test' => $params]),
      ])
      ->execute();
  }

  private function getIds(string $entity, int $limit): array {
    $ids = $entity::get(FALSE)
      ->addSelect('id')
      ->addOrderBy('id')
      ->setLimit($limit)
      ->execute()->column('id');
    $this->assertCount($limit, $ids);
    return $ids;
  }

  private function getRule(int $ruleId): array {
    return CiviRulesRule::get(FALSE)
      ->addWhere('id', '=', $ruleId)
      ->execute()->single();
  }

  private function getConditions(int $ruleId): array {
    return $this->withoutIds(CiviRulesRuleCondition::get(FALSE)
      ->addSelect('condition_id', 'condition_link', 'condition_params', 'is_active')
      ->addWhere('rule_id', '=', $ruleId)
      ->addOrderBy('id')
      ->execute()->getArrayCopy());
  }

  private function getActions(int $ruleId): array {
    return $this->withoutIds(CiviRulesRuleAction::get(FALSE)
      ->addSelect('action_id', 'action_params', 'delay', 'ignore_condition_with_delay', 'is_active')
      ->addWhere('rule_id', '=', $ruleId)
      ->addOrderBy('id')
      ->execute()->getArrayCopy());
  }

  private function withoutIds(array $rows): array {
    return array_map(function ($row) {
      unset($row['id']);
      return $row;
    }, $rows);
  }

}
