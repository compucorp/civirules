<?php

namespace Civi\CiviRules;

use Civi\Afform\Event\AfformSubmitEvent;
use Civi\Core\Service\AutoSubscriber;

/**
 * Records the first record of each form entity as FormBuilder saved it.
 *
 * The stored submission data is whatever the submitter sent, so the
 * FormBuilder submission trigger takes entity types and IDs from here instead.
 *
 * @see \CRM_CivirulesPostTrigger_AfformSubmission::alterTriggerData()
 */
class AfformSubmitSubscriber extends AutoSubscriber {

  public static function getSubscribedEvents(): array {
    return [
      // Low priority: runs after FormBuilder (and other extensions) saved the entity.
      'civi.afform.submit' => ['onAfformSubmit', -1000],
    ];
  }

  public function onAfformSubmit(AfformSubmitEvent $event): void {
    $entityID = $event->getEntityId(0);
    $formName = $event->getAfform()['name'];
    if (empty($entityID)) {
      unset(\Civi::$statics[__CLASS__][$formName][$event->getEntityName()]);
      return;
    }
    \Civi::$statics[__CLASS__][$formName][$event->getEntityName()] = [
      'type' => $event->getEntityType(),
      'id' => $entityID,
    ];
  }

  /**
   * Entities FormBuilder saved for this form in the current request.
   *
   * @param string $formName
   *
   * @return array<string, array{type: string, id: int}>
   *   Keyed by form entity name, e.g. Individual1.
   */
  public static function getSavedEntities(string $formName): array {
    return \Civi::$statics[__CLASS__][$formName] ?? [];
  }

}
