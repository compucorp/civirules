<?php

use Civi\Api4\CiviRulesCondition;
use Civi\Api4\CiviRulesRule;
use Civi\Api4\CiviRulesRuleCondition;
use Civi\Api4\CiviRulesTrigger;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\FormTrait;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * Test the compare values of CRM_CivirulesConditions_Generic_FieldValueChangeComparison
 * and the form that saves them.
 *
 * @group headless
 */
class CRM_CivirulesConditions_Generic_FieldValueChangeComparisonTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  use FormTrait;

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  private function createRuleCondition(array $params): int {
    $ruleId = CiviRulesRule::create(FALSE)
      ->addValue('name', 'phpunit_change_comparison')
      ->addValue('label', 'PHPUnit Change Comparison')
      ->addValue('trigger_id', CiviRulesTrigger::get(FALSE)
        ->addWhere('name', '=', 'changed_contact')
        ->execute()->single()['id'])
      ->addValue('is_active', TRUE)
      ->execute()->single()['id'];
    $dao = new CRM_Civirules_DAO_CiviRulesRuleCondition();
    $dao->rule_id = $ruleId;
    $dao->condition_id = CiviRulesCondition::get(FALSE)
      ->addWhere('name', '=', 'contact_sub_type_changed')
      ->execute()->single()['id'];
    $dao->condition_params = serialize($params);
    $dao->is_active = 1;
    $dao->save();
    return (int) $dao->id;
  }

  private function isValid(array $params, array $originalSubTypes, array $newSubTypes): bool {
    $condition = new CRM_CivirulesConditions_Contact_SubtypesChanged();
    $condition->setRuleConditionData(['condition_params' => serialize($params)]);
    $triggerData = new CRM_Civirules_TriggerData_Edit('Contact', 1,
      ['id' => 1, 'contact_sub_type' => $newSubTypes],
      ['id' => 1, 'contact_sub_type' => $originalSubTypes]
    );
    return $condition->isConditionValid($triggerData);
  }

  /**
   * The form stores one compare value per line, without line endings.
   */
  public function testFormSavesOneValuePerLine(): void {
    $ruleConditionId = $this->createRuleCondition([]);
    $this->getTestForm('CRM_CivirulesConditions_Form_FieldValueChangeComparison', [
      'rule_condition_id' => $ruleConditionId,
      'original_operator' => 'not contains one of',
      'original_value' => '',
      'original_multi_value' => "Student\r\nParent\r\n",
      'operator' => 'contains one of',
      'value' => '',
      'multi_value' => "Student\r\n Parent \n\nStaff",
    ], ['rule_condition_id' => $ruleConditionId])->processForm();

    $params = CiviRulesRuleCondition::get(FALSE)
      ->addWhere('id', '=', $ruleConditionId)
      ->execute()->single()['condition_params'];
    $this->assertSame(['Student', 'Parent'], $params['original_multi_value']);
    $this->assertSame(['Student', 'Parent', 'Staff'], $params['multi_value']);
  }

  /**
   * Compare values already saved with a trailing "\r" still match.
   */
  public function testValuesSavedWithCarriageReturnMatch(): void {
    $params = [
      'original_operator' => 'not contains one of',
      'original_multi_value' => ["Student\r", 'Parent'],
      'operator' => 'contains one of',
      'multi_value' => ["Student\r", 'Parent'],
    ];
    $this->assertTrue($this->isValid($params, ['Staff'], ['Student']));
    $this->assertFalse($this->isValid($params, ['Student'], ['Student']));
    $this->assertFalse($this->isValid($params, ['Staff'], ['Staff']));
  }

}
