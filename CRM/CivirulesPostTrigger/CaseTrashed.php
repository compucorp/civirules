<?php

/**
 * Fires when a case is moved to the trash, which is what deleting a case in
 * the UI does. "Case is deleted" only fires when it is deleted permanently.
 */
class CRM_CivirulesPostTrigger_CaseTrashed extends CRM_CivirulesPostTrigger_Case {

  /**
   * Trigger a rule for this trigger
   *
   * @param string $op
   * @param string $objectName
   * @param int $objectId
   * @param object $objectRef
   * @param string $eventID
   */
  public function triggerTrigger($op, $objectName, $objectId, $objectRef, $eventID) {
    if ($op !== 'edit' || empty($objectRef->is_deleted)) {
      return;
    }
    $originalData = CRM_Civirules_Utils_PreData::getPreData('Case', $objectId, $eventID);
    if (!empty($originalData['is_deleted'])) {
      return;
    }
    parent::triggerTrigger($op, $objectName, $objectId, $objectRef, $eventID);
  }

}
