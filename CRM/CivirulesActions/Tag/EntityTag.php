<?php

use Civi\Api4\EntityTag;
use Civi\Api4\Tag;
use CRM_Civirules_ExtensionUtil as E;

class CRM_CivirulesActions_Tag_EntityTag {

  /**
   * Method to get all contact tags with API4
   *
   * @param $table
   *
   * @return array
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public static function getApi4Tags($table) {
    $tags = [];
    $apiTags = Tag::get(FALSE)
      ->addSelect('name')
      ->addWhere('used_for', 'LIKE', '%' . $table . '%')
      ->execute();
    foreach ($apiTags as $apiTag) {
      if (!isset($tags[$apiTag['id']])) {
        $tags[$apiTag['id']] = $apiTag['name'];
      }
    }
    return $tags;
  }

  /**
   * Method to add entity tag with API4
   *
   * @param $entityTable
   * @param $entityId
   * @param $tagId
   *
   * @return void
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public static function createApi4EntityTag($entityTable, $entityId, $tagId) {
    if (empty($entityTable) || empty($entityId) || empty($tagId)) {
      return;
    }
    // Matching makes this a no-op when the entity already has the tag: Activity
    // triggers run the rule once per activity contact, and a second create
    // would violate the unique index on civicrm_entity_tag.
    EntityTag::save(FALSE)
      ->addRecord([
        'entity_table' => $entityTable,
        'entity_id' => $entityId,
        'tag_id' => $tagId,
      ])
      ->setMatch(['entity_table', 'entity_id', 'tag_id'])
      ->execute();
  }

  /**
   * Method to get the id of an entity from the trigger data, which is not
   * always the trigger's main entity
   *
   * @param \CRM_Civirules_TriggerData_TriggerData $triggerData
   * @param string $entity
   *
   * @return int|null
   */
  public static function getEntityIdFromTriggerData(CRM_Civirules_TriggerData_TriggerData $triggerData, string $entity): ?int {
    $entityId = $triggerData->getEntityData($entity)['id'] ?? NULL;
    if (!$entityId && $triggerData->getEntity() === $entity) {
      $entityId = $triggerData->getEntityId();
    }
    return $entityId ? (int) $entityId : NULL;
  }

  /**
   * Method to remove entity tag with API4
   *
   * @param $entityTable
   * @param $entityId
   * @param $tagId
   *
   * @return void
   * @throws \CRM_Core_Exception
   * @throws \Civi\API\Exception\UnauthorizedException
   */
  public static function deleteApi4EntityTag($entityTable, $entityId, $tagId) {
    if (empty($entityTable) || empty($entityId) || empty($tagId)) {
      return;
    }
    EntityTag::delete(FALSE)
      ->addWhere('entity_table', '=', $entityTable)
      ->addWhere('entity_id', '=', $entityId)
      ->addWhere('tag_id', '=', $tagId)
      ->execute();
  }

}
