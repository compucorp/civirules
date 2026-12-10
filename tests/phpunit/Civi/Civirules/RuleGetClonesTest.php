<?php
declare(strict_types = 1);

namespace Civi\Civirules;

use Civi\Api4\CiviRulesRule;
use Civi\Api4\CiviRulesTrigger;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * Test the CiviRulesRule.getclones API, which warns before enabling a rule
 * that duplicates another.
 *
 * @group headless
 */
class RuleGetClonesTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  private function createEventDateRule(string $name, string $triggerParams): int {
    return CiviRulesRule::create(FALSE)
      ->addValue('name', $name)
      ->addValue('label', $name)
      ->addValue('trigger_id', CiviRulesTrigger::get(FALSE)
        ->addWhere('name', '=', 'eventdate')
        ->execute()->first()['id'])
      ->addValue('trigger_params', $triggerParams)
      ->addValue('is_active', FALSE)
      ->execute()->first()['id'];
  }

  private function getCloneIds(int $ruleId): array {
    $result = civicrm_api3('CiviRulesRule', 'getclones', ['id' => $ruleId]);
    return array_keys($result['values']);
  }

  /**
   * @see https://lab.civicrm.org/extensions/civirules/-/issues/235
   */
  public function testRulesWithDifferentTriggerParamsAreNotClones(): void {
    $ruleId = $this->createEventDateRule('phpunit_conference', serialize(['event_type_id' => '1', 'date_field' => 'start_date']));
    $this->createEventDateRule('phpunit_meeting', serialize(['event_type_id' => '4', 'date_field' => 'start_date']));

    $this->assertSame([], $this->getCloneIds($ruleId));
  }

  public function testRulesWithTheSameTriggerParamsAreClones(): void {
    $ruleId = $this->createEventDateRule('phpunit_conference', serialize(['event_type_id' => '1', 'date_field' => 'start_date']));
    $cloneId = $this->createEventDateRule('phpunit_conference_clone', serialize(['event_type_id' => '1', 'date_field' => 'start_date']));

    $this->assertSame([$cloneId], $this->getCloneIds($ruleId));
  }

  public function testRulesWithTheSameTriggerParamsInAnotherOrderAreClones(): void {
    $ruleId = $this->createEventDateRule('phpunit_conference', serialize(['event_type_id' => '1', 'date_field' => 'start_date']));
    $cloneId = $this->createEventDateRule('phpunit_conference_clone', serialize(['date_field' => 'start_date', 'event_type_id' => '1']));

    $this->assertSame([$cloneId], $this->getCloneIds($ruleId));
  }

}
