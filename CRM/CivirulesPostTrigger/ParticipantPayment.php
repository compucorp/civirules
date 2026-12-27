<?php

use Civi\Api4\Contact;
use Civi\Api4\Contribution;
use Civi\Api4\Participant;

class CRM_CivirulesPostTrigger_ParticipantPayment extends CRM_Civirules_Trigger_Post {

  /**
   * Returns an array of additional entities provided in this trigger
   *
   * @return array of CRM_Civirules_TriggerData_EntityDefinition
   */
  protected function getAdditionalEntities() {
    $entities = parent::getAdditionalEntities();
    $entities[] = new CRM_Civirules_TriggerData_EntityDefinition('Participant', 'Participant', 'CRM_Event_DAO_Participant', 'Participant');
    $entities[] = new CRM_Civirules_TriggerData_EntityDefinition('Contact', 'Contact', 'CRM_Contact_DAO_Contact', 'Contact');
    $entities[] = new CRM_Civirules_TriggerData_EntityDefinition('Contribution', 'Contribution', 'CRM_Contribute_DAO_Contribution', 'Contribution');
    return $entities;
  }

  /**
   * Alter the trigger data with extra data
   *
   * @param \CRM_Civirules_TriggerData_TriggerData $triggerData
   */
  public function alterTriggerData(CRM_Civirules_TriggerData_TriggerData &$triggerData) {
    $participantPayment = $triggerData->getEntityData('ParticipantPayment');
    try {
      $participant = Participant::get(FALSE)
        ->addWhere('id', '=', $participantPayment['participant_id'])
        ->execute()
        ->single();
      // Date conditions and actions know this field by its unique name.
      $participant['participant_register_date'] = $participant['register_date'];
      $triggerData->setEntityData('Participant', $participant);
      $contact_id = $participant['contact_id'];
      $triggerData->setContactId($contact_id);
      $contact = Contact::get(FALSE)
        ->addWhere('id', '=', $contact_id)
        ->execute()
        ->single();
      $triggerData->setEntityData('Contact', $contact);
      $contribution = Contribution::get(FALSE)
        ->addWhere('id', '=', $participantPayment['contribution_id'])
        ->execute()
        ->single();
      $triggerData->setEntityData('Contribution', $contribution);
    }
    catch (\Exception $e) {
      \Civi::log('civirules')->error('Error occurred loading additional entity data for participant payment trigger: ' . $e->getMessage());
    }

    parent::alterTriggerData($triggerData);
  }

}
