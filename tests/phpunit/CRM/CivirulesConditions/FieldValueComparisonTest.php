<?php

use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * Test CRM_CivirulesConditions_FieldValueComparison on date fields.
 *
 * @group headless
 */
class CRM_CivirulesConditions_FieldValueComparisonTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  private function isValid(array $params, CRM_Civirules_TriggerData_TriggerData $triggerData): bool {
    $condition = new CRM_CivirulesConditions_FieldValueComparison();
    $condition->setRuleConditionData([
      'condition_params' => serialize($params + [
        'entity' => 'Contribution',
        'field' => 'thankyou_date',
        'value' => '',
        'multi_value' => [],
      ]),
    ]);
    return $condition->isConditionValid($triggerData);
  }

  public function dateProvider(): array {
    return [
      'empty date is empty' => ['is empty', '', TRUE],
      'empty date is not "not empty"' => ['is not empty', '', FALSE],
      'set date is not empty' => ['is empty', '2023-11-23 10:00:00', FALSE],
      'set date is "not empty"' => ['is not empty', '2023-11-23 10:00:00', TRUE],
    ];
  }

  /**
   * @dataProvider dateProvider
   */
  public function testEmptyOperatorsOnDateField(string $operator, string $date, bool $expected): void {
    $triggerData = new CRM_Civirules_TriggerData_Post('Contribution', 1, ['id' => 1, 'thankyou_date' => $date]);
    $this->assertSame($expected, $this->isValid(['operator' => $operator], $triggerData));
  }

  /**
   * @dataProvider dateProvider
   */
  public function testEmptyOperatorsOnOriginalDateField(string $operator, string $date, bool $expected): void {
    $triggerData = new CRM_Civirules_TriggerData_Edit('Contribution', 1,
      ['id' => 1, 'thankyou_date' => '2024-01-01 00:00:00'],
      ['id' => 1, 'thankyou_date' => $date]
    );
    $this->assertSame($expected, $this->isValid(['operator' => $operator, 'original_data' => 1], $triggerData));
  }

  public function testEqualsComparesDatePart(): void {
    $triggerData = new CRM_Civirules_TriggerData_Post('Contribution', 1, ['id' => 1, 'thankyou_date' => '2023-11-23 10:00:00']);
    $this->assertTrue($this->isValid(['operator' => '=', 'value' => '2023-11-23'], $triggerData));
    $this->assertFalse($this->isValid(['operator' => '=', 'value' => '2023-11-24'], $triggerData));
  }

}
