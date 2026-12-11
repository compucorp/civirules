<?php

use Civi\Api4\Activity;
use Civi\Api4\Contact;
use Civi\Api4\EntityTag;
use Civi\Api4\Tag;
use Civi\Test\CiviEnvBuilder;
use Civi\Test\HeadlessInterface;
use Civi\Test\TransactionalInterface;

/**
 * Test CRM_CivirulesActions_Tag_ActivityTagAdd and ActivityTagRemove.
 *
 * @group headless
 */
class CRM_CivirulesActions_Tag_ActivityTagAddTest extends \PHPUnit\Framework\TestCase implements HeadlessInterface, TransactionalInterface {

  private int $contactId;

  private int $activityId;

  /**
   * An activity whose id is the trigger's main entity id, so tagging by that
   * id tags this activity instead.
   *
   * @var int
   */
  private int $otherActivityId;

  private int $tagId;

  public function setUpHeadless(): CiviEnvBuilder {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      ->apply();
  }

  public function setUp(): void {
    parent::setUp();
    $this->contactId = Contact::create(FALSE)
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', 'ActivityTag')
      ->addValue('last_name', 'PHPUnit')
      ->execute()->first()['id'];
    $this->activityId = $this->createActivity('Tagged activity');
    $this->otherActivityId = $this->createActivity('Other activity');
    $this->tagId = Tag::create(FALSE)
      ->addValue('name', 'PHPUnit Activity Tag')
      ->addValue('used_for', ['civicrm_activity'])
      ->execute()->first()['id'];
  }

  private function createActivity(string $subject): int {
    return Activity::create(FALSE)
      ->addValue('activity_type_id:name', 'Meeting')
      ->addValue('subject', $subject)
      ->addValue('source_contact_id', $this->contactId)
      ->addValue('target_contact_id', [$this->contactId])
      ->execute()->first()['id'];
  }

  private function getActivityData(): array {
    return Activity::get(FALSE)
      ->addWhere('id', '=', $this->activityId)
      ->execute()->first();
  }

  /**
   * Trigger data as an Activity trigger provides it.
   */
  private function getActivityTriggerData(): CRM_Civirules_TriggerData_TriggerData {
    $triggerData = new CRM_Civirules_TriggerData_Post('Activity', $this->activityId, $this->getActivityData());
    $triggerData->setContactId($this->contactId);
    return $triggerData;
  }

  /**
   * Trigger data where the activity is an additional entity, as the FormBuilder
   * submission trigger provides it. The main entity's id is another
   * activity's id.
   */
  private function getAfformSubmissionTriggerData(): CRM_Civirules_TriggerData_TriggerData {
    $triggerData = new CRM_Civirules_TriggerData_Post('AfformSubmission', $this->otherActivityId, ['id' => $this->otherActivityId]);
    $triggerData->setContactId($this->contactId);
    $triggerData->setEntityData('Activity', $this->getActivityData());
    return $triggerData;
  }

  private function runAction(CRM_Civirules_Action $action, CRM_Civirules_TriggerData_TriggerData $triggerData): void {
    $action->setRuleActionData(['action_params' => ['tag_id' => [$this->tagId]]]);
    $action->processAction($triggerData);
  }

  private function getTaggedActivityIds(): array {
    return EntityTag::get(FALSE)
      ->addWhere('entity_table', '=', 'civicrm_activity')
      ->addWhere('tag_id', '=', $this->tagId)
      ->addOrderBy('entity_id')
      ->execute()
      ->column('entity_id');
  }

  public function testTagsActivityFromActivityTrigger(): void {
    $this->runAction(new CRM_CivirulesActions_Tag_ActivityTagAdd(), $this->getActivityTriggerData());

    $this->assertSame([$this->activityId], $this->getTaggedActivityIds());
  }

  /**
   * @see https://lab.civicrm.org/extensions/civirules/-/issues/280
   */
  public function testTagsActivityWhenItIsNotTheTriggerEntity(): void {
    $this->runAction(new CRM_CivirulesActions_Tag_ActivityTagAdd(), $this->getAfformSubmissionTriggerData());

    $this->assertSame([$this->activityId], $this->getTaggedActivityIds());
  }

  /**
   * Activity triggers run the rule once per activity contact.
   *
   * @see https://lab.civicrm.org/extensions/civirules/-/issues/280
   */
  public function testTagsActivityOnceWhenRunAgainForTheSameActivity(): void {
    $this->runAction(new CRM_CivirulesActions_Tag_ActivityTagAdd(), $this->getActivityTriggerData());
    $this->runAction(new CRM_CivirulesActions_Tag_ActivityTagAdd(), $this->getActivityTriggerData());

    $this->assertSame([$this->activityId], $this->getTaggedActivityIds());
  }

  /**
   * @see https://lab.civicrm.org/extensions/civirules/-/issues/280
   */
  public function testRemovesTagFromActivityWhenItIsNotTheTriggerEntity(): void {
    foreach ([$this->activityId, $this->otherActivityId] as $activityId) {
      EntityTag::create(FALSE)
        ->addValue('entity_table', 'civicrm_activity')
        ->addValue('entity_id', $activityId)
        ->addValue('tag_id', $this->tagId)
        ->execute();
    }

    $this->runAction(new CRM_CivirulesActions_Tag_ActivityTagRemove(), $this->getAfformSubmissionTriggerData());

    $this->assertSame([$this->otherActivityId], $this->getTaggedActivityIds());
  }

}
