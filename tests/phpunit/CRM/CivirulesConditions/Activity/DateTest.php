<?php

use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * Test the "between" operator of CRM_CivirulesConditions_Activity_Date.
 *
 * @group headless
 */
class CRM_CivirulesConditions_Activity_DateTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  private function isValid(string $activityDate, string $fromDate = '2026-03-01', string $toDate = '2026-03-31'): bool {
    $condition = new CRM_CivirulesConditions_Activity_Date();
    $condition->setRuleConditionData([
      'condition_params' => [
        'operator' => 6,
        'activity_from_date' => $fromDate,
        'activity_to_date' => $toDate,
      ],
    ]);
    $triggerData = new CRM_Civirules_TriggerData_Post('Activity', 1, ['id' => 1, 'activity_date_time' => $activityDate]);
    return $condition->isConditionValid($triggerData);
  }

  public function testBetweenMatchesDateInsideInterval(): void {
    $this->assertTrue($this->isValid('2026-03-01 00:00:00'));
    $this->assertTrue($this->isValid('2026-03-15 10:00:00'));
    // The form stores dates without a time, so the whole last day counts.
    $this->assertTrue($this->isValid('2026-03-31 00:00:00'));
    $this->assertTrue($this->isValid('2026-03-31 23:59:00'));
  }

  public function testBetweenDoesNotMatchDateOutsideInterval(): void {
    $this->assertFalse($this->isValid('2026-02-28 23:59:00'));
    $this->assertFalse($this->isValid('2026-04-01 00:00:00'));
    // A to date with a time still ends the interval with that day.
    $this->assertFalse($this->isValid('2026-04-01 06:00:00', '2026-03-01', '2026-03-31 12:00:00'));
  }

  public function testBetweenOneDay(): void {
    $this->assertTrue($this->isValid('2026-03-15 10:00:00', '2026-03-15', '2026-03-15'));
    $this->assertFalse($this->isValid('2026-03-16 00:00:00', '2026-03-15', '2026-03-15'));
  }

}
