<?php
/**
 * Class to check condition tag is
 *
 * @author Erik Hommel (CiviCooP) <erik.hommel@civicoop.org>
 * @date 15 Nov 2017
 * @license http://www.gnu.org/licenses/agpl-3.0.html
 */
class CRM_CivirulesConditions_EntityTag_TagId extends CRM_Civirules_Condition {

  /**
   * Method to test if the condition is valid
   *
   * @param CRM_Civirules_TriggerData_TriggerData $triggerData
   * @return bool
   */
  public function isConditionValid(CRM_Civirules_TriggerData_TriggerData $triggerData) {
    $entityTag = $triggerData->getEntityData('EntityTag');
    if (isset($entityTag['tag_id']) && in_array($entityTag['tag_id'], $this->conditionParams['tag_id'])) {
      return TRUE;
    }
    return FALSE;
  }

  /**
   * Returns a redirect url to extra data input from the user after adding a condition
   *
   * Return false if you do not need extra data input
   *
   * @param int $ruleConditionId
   * @return bool|string
   * @access public
   * @abstract
   */
  public function getExtraDataInputUrl($ruleConditionId) {
    return $this->getFormattedExtraDataInputUrl('civicrm/civirule/form/condition/entitytag/tagid', $ruleConditionId);
  }

  /**
   * Returns a user friendly text explaining the condition params
   * e.g. 'Older than 65'
   *
   * @return string
   * @access public
   */
  public function userFriendlyConditionParams() {
    if (!empty($this->conditionParams['tag_id'])) {
      $tagLabels = [];
      foreach ($this->conditionParams['tag_id'] as $tagId) {
        $tagLabels[] = civicrm_api3('Tag', 'getvalue',
          [
            'return' => 'name',
            'id' => $tagId,
          ]);
      }
      return ts('Tag for Contact is one of selected: %1', [1 => implode(', ', $tagLabels)]);
    }
    return '';
  }

  /**
   * Returns condition data as an array and ready for export.
   * E.g. replace ids for names.
   *
   * @return array
   */
  public function exportConditionParameters() {
    $params = parent::exportConditionParameters();
    if (!empty($params['tag_id']) && is_array($params['tag_id'])) {
      foreach ($params['tag_id'] as $i => $gid) {
        try {
          $params['tag_id'][$i] = civicrm_api3('Tag', 'getvalue', [
            'return' => 'name',
            'id' => $gid,
          ]);
        }
        catch (CRM_Core_Exception $e) {
        }
      }
    }
    return $params;
  }

  /**
   * Returns condition data as an array and ready for import.
   * E.g. replace name for ids.
   *
   * @return string
   */
  public function importConditionParameters($condition_params = NULL) {
    if (!empty($condition_params['tag_id']) && is_array($condition_params['tag_id'])) {
      foreach ($condition_params['tag_id'] as $i => $gid) {
        try {
          $condition_params['tag_id'][$i] = civicrm_api3('Tag', 'getvalue', [
            'return' => 'id',
            'name' => $gid,
          ]);
        }
        catch (CRM_Core_Exception $e) {
        }
      }
    }
    return parent::importConditionParameters($condition_params);
  }

  /**
   * This function validates whether this condition works with the selected trigger.
   *
   * This function could be overriden in child classes to provide additional validation
   * whether a condition is possible in the current setup. E.g. we could have a condition
   * which works on contribution or on contributionRecur then this function could do
   * this kind of validation and return false/true
   *
   * @param CRM_Civirules_Trigger $trigger
   * @param CRM_Civirules_BAO_CiviRulesRule $rule
   * @return bool
   */
  public function doesWorkWithTrigger(CRM_Civirules_Trigger $trigger, CRM_Civirules_BAO_CiviRulesRule $rule) {
    return $trigger->doesProvideEntity('EntityTag');
  }

}
