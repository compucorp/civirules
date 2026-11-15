<?php

use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * Test CRM_CivirulesConditions_Generic_ValueComparison::userFriendlyConditionParams().
 *
 * @group headless
 */
class CRM_CivirulesConditions_Generic_ValueComparisonFriendlyParamsTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  private function getText(array $conditionParams): string {
    $condition = new class() extends CRM_CivirulesConditions_Generic_ValueComparison {

      protected function getFieldValue(CRM_Civirules_TriggerData_TriggerData $triggerData) {
        return NULL;
      }

    };
    $condition->setRuleConditionData([
      'condition_params' => ['entity' => 'Contact'] + $conditionParams,
    ]);
    return $condition->userFriendlyConditionParams();
  }

  public function testSingleValue(): void {
    $this->assertSame('= &lt;b&gt;', $this->getText(['operator' => '=', 'value' => '<b>']));
  }

  public function testMultiValue(): void {
    $this->assertSame('is one of &lt;b&gt;, 2', $this->getText(['operator' => 'is one of', 'multi_value' => ['<b>', '2']]));
  }

}
