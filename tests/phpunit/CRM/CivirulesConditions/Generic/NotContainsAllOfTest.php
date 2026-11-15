<?php

use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * Test the "not contains all of" operator of
 * CRM_CivirulesConditions_Generic_ValueComparison.
 *
 * @group headless
 */
class CRM_CivirulesConditions_Generic_NotContainsAllOfTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  private function isValid(array $fieldValue, array $compareValues): bool {
    $condition = new class() extends CRM_CivirulesConditions_Generic_ValueComparison {

      public array $fieldValue = [];

      protected function getFieldValue(CRM_Civirules_TriggerData_TriggerData $triggerData) {
        return $this->fieldValue;
      }

    };
    $condition->fieldValue = $fieldValue;
    $condition->setRuleConditionData([
      'condition_params' => [
        'entity' => 'Contact',
        'operator' => 'not contains all of',
        'multi_value' => $compareValues,
      ],
    ]);
    return $condition->isConditionValid(new CRM_Civirules_TriggerData_Post('Contact', 1, ['id' => 1]));
  }

  public function testMatchesWhenACompareValueIsMissing(): void {
    $this->assertTrue($this->isValid(['1'], ['1', '2']));
    $this->assertTrue($this->isValid(['3'], ['1', '2']));
    $this->assertTrue($this->isValid(['2', '3'], ['1', '2']));
  }

  public function testDoesNotMatchWhenEveryCompareValueIsPresent(): void {
    $this->assertFalse($this->isValid(['1', '2'], ['1', '2']));
    $this->assertFalse($this->isValid(['1', '2', '3'], ['1', '2']));
  }

}
