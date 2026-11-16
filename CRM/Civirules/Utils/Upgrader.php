<?php

use Civi\Api4\CiviRulesAction;
use Civi\Api4\CiviRulesCondition;
use Civi\Api4\CiviRulesRuleCondition;
use Civi\Api4\CiviRulesTrigger;

/**
 * Util functions for upgrading
 */
class CRM_Civirules_Utils_Upgrader {

  /**
   * Read a json file and insert the action into the database.
   *
   * The file has the format of:
   * [
   *   {
   *     "name": "activity_add",
   *     "label": "Add activity to contact",
   *     "class_name": "CRM_CivirulesActions_Activity_Add",
   *   }
   * ]
   *
   * @param string $jsonFile
   *
   * @throws \Exception
   */
  public static function insertActionsFromJson(string $jsonFile) {
    $actions = json_decode(file_get_contents($jsonFile), TRUE);
    foreach ($actions as $action) {
      $records[] = [
        'name' => $action['name'],
        'label' => $action['label'],
        'class_name' => $action['class_name'],
      ];
    }
    if (!empty($records)) {
      CiviRulesAction::save(FALSE)
        ->setRecords($records)
        ->setMatch(['name'])
        ->execute();
    }
    // class_name may have changed, so which actions need configuring may have too.
    CRM_Civirules_Utils_ConfigurationStatus::flushCache();
  }

  /**
   * Read a json file and insert the conditions into the database.
   *
   * The file has the format of:
   * [
   *   {
   *     "name": "activity_in_campaign",
   *     "label": "Activity is (not) in Campaign(s)",
   *     "class_name": "CRM_CivirulesConditions_Activity_Campaign",
   *   }
   * ]
   *
   * @param string $jsonFile
   *
   * @throws \Exception
   */
  public static function insertConditionsFromJson(string $jsonFile) {
    $conditions = json_decode(file_get_contents($jsonFile), TRUE);
    foreach ($conditions as $condition) {
      $records[] = [
        'name' => $condition['name'],
        'label' => $condition['label'],
        'class_name' => $condition['class_name'],
      ];
    }
    if (!empty($records)) {
      CiviRulesCondition::save(FALSE)
        ->setRecords($records)
        ->setMatch(['name'])
        ->execute();
    }
    // class_name may have changed, so which conditions need configuring may have too.
    CRM_Civirules_Utils_ConfigurationStatus::flushCache();
  }

  /**
   * Read a json file and insert tre triggers to the database.
   *
   * The file has the format of:
   * [
   *   {
   *     "name": "new_activity",
   *     "label": "Activity is added",
   *     "object_name": "Activity",
   *     "op": "create",
   *     "class_name": "CRM_CivirulesPostTrigger_Activity",
   *     "cron": 0
   *   }
   * ]
   *
   * @param string $jsonFile
   *
   * @throws \Exception
   */
  public static function insertTriggersFromJson(string $jsonFile) {
    $triggers = json_decode(file_get_contents($jsonFile), TRUE);
    foreach ($triggers as $trigger) {
      if (!empty($trigger['object_name']) && empty($trigger['op'])) {
        \Civi::log('civirules')->error('CiviRules: Op parameter could not be empty for trigger ' . $trigger['name']);
        continue;
      }
      elseif (empty($trigger['object_name']) && !empty($trigger['op'])) {
        \Civi::log('civirules')->error('CiviRules: Object Name parameter could not be empty for trigger ' . $trigger['name']);
        continue;
      }
      if (empty($trigger['object_name']) && empty($trigger['op']) && empty($trigger['class_name'])) {
        \Civi::log('civirules')->error('CiviRules: Object Name, op and class Name parameter could not be empty for trigger ' . $trigger['name']);
        continue;
      }
      $records[] = [
        'name' => $trigger['name'],
        'label' => $trigger['label'],
        'cron' => (bool) ($trigger['cron'] ?? FALSE),
        'object_name' => $trigger['object_name'] ?? NULL,
        'op' => $trigger['op'] ?? NULL,
        'class_name' => $trigger['class_name'] ?? NULL,
      ];
    }
    if (!empty($records)) {
      CiviRulesTrigger::save(FALSE)
        ->setRecords($records)
        ->setMatch(['name'])
        ->execute();
    }
  }

  /**
   * Store every status condition's params in the current shape.
   *
   * From 3.36.0 setRuleConditionData() saved migrated params as a serialized
   * string through API4, which stores [0 => string] because condition_params is
   * a serialized field. Each later evaluation wrapped that again and added
   * status_id => [NULL], so the condition never matched.
   */
  public static function repairStatusConditionParams(): void {
    $ruleConditions = CiviRulesRuleCondition::get(FALSE)
      ->addSelect('id', 'condition_params', 'condition_id.class_name')
      ->execute();
    foreach ($ruleConditions as $ruleCondition) {
      $className = $ruleCondition['condition_id.class_name'];
      $storedParams = $ruleCondition['condition_params'];
      if (empty($storedParams) || !is_array($storedParams) || empty($className)
        || !is_subclass_of($className, CRM_CivirulesConditions_Generic_Status::class)) {
        continue;
      }
      $params = $storedParams;
      while (self::isWrappedStatusConditionParams($params)) {
        $unwrapped = unserialize($params[0], ['allowed_classes' => FALSE]);
        if (!is_array($unwrapped)) {
          break;
        }
        $params = $unwrapped;
      }
      $params = (new $className())->normaliseConditionParams($params);
      if ($params !== $storedParams) {
        CiviRulesRuleCondition::update(FALSE)
          ->addValue('condition_params', $params)
          ->addWhere('id', '=', $ruleCondition['id'])
          ->execute();
      }
    }
  }

  /**
   * Whether status condition params have the shape described in
   * repairStatusConditionParams(): [0 => string], plus status_id => [NULL]
   * from the second evaluation on.
   *
   * @param array $params
   *
   * @return bool
   */
  private static function isWrappedStatusConditionParams(array $params): bool {
    if (!isset($params[0]) || !is_string($params[0])) {
      return FALSE;
    }
    return count($params) === 1 || (count($params) === 2 && ($params['status_id'] ?? NULL) === [NULL]);
  }

}
