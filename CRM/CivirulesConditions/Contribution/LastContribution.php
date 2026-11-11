<?php
/**
 * Class for CiviRules condition last contribution xxx days ago
 *
 * @author Jaap Jansma (CiviCooP) <jaap.jansma@civicoop.org>
 * @license AGPL-3.0
 */
class CRM_CivirulesConditions_Contribution_LastContribution extends CRM_CivirulesConditions_Generic_ValueComparison {

  /**
   * Returns value of the field
   *
   * @param CRM_Civirules_TriggerData_TriggerData $triggerData
   * @return mixed
   * @access protected
   */
  protected function getFieldValue(CRM_Civirules_TriggerData_TriggerData $triggerData) {
    $completed_status_id = civicrm_api3('OptionValue', 'getsingle', [
      'option_group_id' => 'contribution_status',
      'name' => 'completed',
      'is_active' => 1,
    ])['value'];
    $contact_id = $triggerData->getContactId();

    $params[1] = [$completed_status_id, 'Integer'];
    $params[2] = [$contact_id, 'Integer'];

    $last_date = CRM_Core_DAO::singleValueQuery("SELECT MAX(`receive_date`) FROM `civicrm_contribution` WHERE `contribution_status_id` = %1 AND `contact_id` = %2", $params);
    if ($last_date) {
      $last_date = new DateTime($last_date);
      return $last_date->diff(new DateTime('now'))->days;
    }
    //undefined contribution date
    return FALSE;
  }

  /**
   * Returns a user friendly text explaining the condition params
   * e.g. 'Older than 65'
   *
   * @return string
   * @access public
   */
  public function userFriendlyConditionParams() {
    $days = $this->getComparisonValue();
    switch ($this->getOperator()) {
      case '=':
        $label = ts('Last contribution is %1 days ago', [1 => $days]);
        break;

      case '>':
        $label = ts('Last contribution is more than %1 days ago', [1 => $days]);
        break;

      case '<':
        $label = ts('Last contribution is less than %1 days ago', [1 => $days]);
        break;

      case '>=':
        $label = ts('Last contribution is more than %1 days ago or is %1 days ago', [1 => $days]);
        break;

      case '<=':
        $label = ts('Last contribution is less than %1 days ago or is %1 days ago', [1 => $days]);
        break;

      case '!=':
        $label = ts('Last contribution is not %1 days ago', [1 => $days]);
        break;

      default:
        return '';
      break;
    }
    return $label;
  }

  /**
   * Returns an array with possible operators
   *
   * @return array
   */
  public function getOperators() {
    return [
      '=' => ts('Last contribution is n days ago'),
      '!=' => ts('Last contribution is not n days ago'),
      '>' => ts('Last contribution is more than n days ago'),
      '<' => ts('Last contribution is less than n days ago'),
      '>=' => ts('Last contribution is more than n days ago or is n days ago'),
      '<=' => ts('Last contribution is less than n days ago or is n days ago'),
    ];
  }

  /**
   * Returns the value for the data comparison
   *
   * @return mixed
   * @access protected
   */
  protected function getComparisonValue() {
    return $this->conditionParams['value'];
  }

}
