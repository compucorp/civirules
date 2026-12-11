<?php

class CRM_CivirulesPostTrigger_Case extends CRM_Civirules_Trigger_Post {

  /**
   * Case data, clients and role contacts captured before a case is deleted.
   *
   * Deleting a case cascades to its clients and role relationships, and the
   * rules only run after that, so they cannot be looked up again.
   *
   * Maps case ID to ['case' => array, 'clients' => int[], 'roles' => array].
   *
   * @var array
   */
  private static array $deletedCases = [];

  /**
   * Returns an array of entities on which the trigger reacts
   *
   * @return CRM_Civirules_TriggerData_EntityDefinition
   */
  protected function reactOnEntity() {
    return new CRM_Civirules_TriggerData_EntityDefinition($this->objectName, $this->objectName, $this->getDaoClassName(), 'Case');
  }

  /**
   * Return the name of the DAO Class. If a dao class does not exist return an empty value
   *
   * @return string
   */
  protected function getDaoClassName() {
    return 'CRM_Case_DAO_Case';
  }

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
    $t = $this->getTriggerDataFromPost($op, $objectName, $objectId, $objectRef, $eventID);

    if ($op == 'create') {
      $this->setTriggerData(clone $t);
      parent::triggerTrigger($op, $objectName, $objectId, $objectRef, $eventID);
    }

    $deletedCase = $op === 'delete' ? (self::$deletedCases[$objectId] ?? NULL) : NULL;

    //trigger for each client
    $clients = $deletedCase ? $deletedCase['clients'] : CRM_Case_BAO_Case::getCaseClients($objectId);
    foreach ($clients as $client) {
      $triggerData = clone $t;
      $triggerData->setEntityData('Relationship', NULL);
      $triggerData->setContactId($client);
      $this->setTriggerData($triggerData);
      parent::triggerTrigger($op, $objectName, $objectId, $objectRef, $eventID);
    }

    //trigger for each case role
    $roles = $deletedCase ? $deletedCase['roles'] : self::getCaseRoles($objectId);
    foreach ($roles as $role) {
      $triggerData = clone $t;
      $triggerData->setEntityData('Relationship', $role['relationship']);
      $triggerData->setContactId($role['contact_id']);
      $this->setTriggerData($triggerData);
      parent::triggerTrigger($op, $objectName, $objectId, $objectRef, $eventID);
    }
  }

  /**
   * @param int $caseId
   *
   * @return array
   *   One ['contact_id' => int, 'relationship' => ?array] per case role.
   */
  private static function getCaseRoles($caseId): array {
    $roles = [];
    foreach (CRM_Case_BAO_Case::getRelatedContacts($caseId) as $contact) {
      $relationshipData = NULL;
      $relationship = new CRM_Contact_BAO_Relationship();
      $relationship->contact_id_b = $contact['contact_id'];
      $relationship->case_id = $caseId;
      if ($relationship->find(TRUE)) {
        CRM_Core_DAO::storeValues($relationship, $relationshipData);
      }
      $roles[] = ['contact_id' => $contact['contact_id'], 'relationship' => $relationshipData];
    }
    return $roles;
  }

  /**
   * Captures what the rules need before the case and its contacts are deleted.
   *
   * @inheritDoc
   */
  public function alterPreData($data, $op, $objectName, $objectId, $params, $eventID) {
    if ($op === 'delete' && !empty($objectId)) {
      self::$deletedCases[$objectId] = [
        'case' => $data,
        'clients' => CRM_Case_BAO_Case::getCaseClients($objectId),
        'roles' => self::getCaseRoles($objectId),
      ];
    }
    return parent::alterPreData($data, $op, $objectName, $objectId, $params, $eventID);
  }

  /**
   * Returns an array of additional entities provided in this trigger
   *
   * @return array of CRM_Civirules_TriggerData_EntityDefinition
   */
  protected function getAdditionalEntities() {
    $entities = parent::getAdditionalEntities();
    $entities[] = new CRM_Civirules_TriggerData_EntityDefinition('Relationship', 'Relationship', 'CRM_Contact_DAO_Relationship', 'Relationship');
    return $entities;
  }

  protected function convertObjectRefToDataArray($entity, $objectRef, $id) {
    //set data
    $data = parent::convertObjectRefToDataArray($entity, $objectRef, $id);

    //retrieve extra data from the database because the objectRef does not contain all
    //data from the case
    if ($this->getOp() === 'delete') {
      $case_data = self::$deletedCases[$id]['case'] ?? [];
    }
    else {
      $case_data = civicrm_api3('Case', 'getsingle', ['id' => $id]);
    }
    foreach ($case_data as $key => $value) {
      if (!isset($data[$key])) {
        $data[$key] = $value;
      }
    }

    //unset contact_id
    unset($data['contact_id']);

    return $data;
  }

}
