<?php
/**
 * @author Klaas Eikelboom (klaas@kainuk.it)
 * @date 12-6-18
 * @license AGPL-3.0
 */
class CRM_CivirulesPostTrigger_ContactTrashed extends CRM_CivirulesPostTrigger_Contact {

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
    if (empty($objectRef->is_deleted)) {
      return;
    }
    $triggerData = $this->getTriggerDataFromPost($op, $objectName, $objectId, $objectRef, $eventID);
    $oldIsDeleted = $triggerData instanceof CRM_Civirules_TriggerData_Interface_OriginalData
      ? !empty($triggerData->getOriginalData()['is_deleted'])
      : FALSE;

    // Only fire when is_deleted transitions from falsy (0) to truthy (1).
    if (!$oldIsDeleted) {
      $this->setTriggerData($triggerData);
      parent::triggerTrigger($op, $objectName, $objectId, $objectRef, $eventID);
    }
  }

}
